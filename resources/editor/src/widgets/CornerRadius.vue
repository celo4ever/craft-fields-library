<script setup lang="ts">
/**
 * The corner radius widget (P7): the radius domain of a node, as Figma edits it.
 * - One value: the all-corners value as a strip of named values (and a select for the rest), with a
 *   button to set the corners separately when the node has corner groups.
 * - Independent corners: one select per corner, laid out like the corners they round.
 * - Splitting writes the all-corners value to each corner; joining writes the top-left value (the first
 *   set corner) to all corners and clears the others.
 * - Values in effect but not set at the scope show dimmed (E40).
 * - The radius groups take exact pixel radii (I3b): the one value and every corner have an exact-value input
 *   next to their select, which writes like the select does.
 * It emits `change(edits)`, a list of `{group, value}` at the scope; the panel applies them as one change.
 */
import { computed, ref, useId, watch } from 'vue';
import type { StyleValue } from '../core/types';
import { useBootStore } from '../store/boot';
import ChoiceButton from './ChoiceButton.vue';
import CustomValueInput from './CustomValueInput.vue';
import Icon from './Icon.vue';
import ListSelect from './ListSelect.vue';
import type { BoxModelEdit } from './boxModel';
import { groupLabel } from './labels';
import { CORNERS, type Corner, type CornerGroups, type CornerSlot, cornerState, cornersUniform, joinCornerEdits, splitCornerEdits } from './corners';
import { optionText, splitOptions } from './layout';
import type { WidgetOption, WidgetScope } from './types';
import { groupOptions } from './useWidgetGroup';

const props = defineProps<{
  groups: CornerGroups;
  /** The node's whole style (every group), whose radius values the widget reads. */
  nodeStyle: Readonly<Record<string, StyleValue>> | null;
  scope: WidgetScope;
  disabled: boolean;
}>();
const emit = defineEmits<{ (event: 'change', edits: BoxModelEdit[]): void }>();

const boot = useBootStore();
const id = useId();
const forcedSplit = ref(false);

const CORNER_LABELS: Readonly<Record<Corner, string>> = { tl: 'Top left', tr: 'Top right', br: 'Bottom right', bl: 'Bottom left' };

const isDisabled = computed(() => props.disabled || !boot.canEdit);
const hasCorners = computed(() => CORNERS.some((corner) => props.groups[corner] !== undefined));
const hasAll = computed(() => props.groups.all !== undefined);
const anyValue = computed(() => CORNERS.some((corner) => cornerState(props.groups, corner, props.nodeStyle, props.scope, boot.registry).value !== null));
const joined = computed(() => {
  if (!hasAll.value) {
    return false;
  }
  if (!hasCorners.value) {
    return true;
  }
  if (!anyValue.value && cornerState(props.groups, 'all', props.nodeStyle, props.scope, boot.registry).value === null) {
    return !forcedSplit.value;
  }
  return cornersUniform(props.groups, props.nodeStyle, props.scope, boot.registry);
});

watch(anyValue, (has) => {
  if (has) {
    forcedSplit.value = false;
  }
});

const label = computed(() => {
  const group = props.groups.all ?? Object.values(props.groups)[0] ?? null;
  return group === null ? 'Radius' : groupLabel(group, boot.registry, boot.display, 'Radius');
});

/**
 * @pre none.
 * @post Returns the options of group (registry order, display labels), [] for null or undefined.
 */
function optionsOf(group: string | undefined): WidgetOption[] {
  return group === undefined ? [] : groupOptions(boot.registry.groups[group] ?? null, boot.display.values[group], boot.brand.vars);
}

const allState = computed(() => cornerState(props.groups, 'all', props.nodeStyle, props.scope, boot.registry));
const allSplit = computed(() => splitOptions(optionsOf(props.groups.all)));
const allOwn = computed(() => (allState.value.own ? allState.value.value : null));
const allInheritedValue = computed(() => (!allState.value.own ? allState.value.value : null));

/** What the independent view shows for one corner: the inherited value as an option and as a value key. */
interface CornerView {
  readonly corner: Corner;
  readonly group: string;
  readonly own: string | null;
  readonly inherited: WidgetOption | null;
  readonly inheritedValue: string | null;
}

const corners = computed<CornerView[]>(() =>
  CORNERS.flatMap((corner) => {
    const group = props.groups[corner];
    if (group === undefined) {
      return [];
    }
    const state = cornerState(props.groups, corner, props.nodeStyle, props.scope, boot.registry);
    const inheritedValue = !state.own ? state.value : null;
    const inherited = inheritedValue !== null ? (optionsOf(group).find((option) => option.value === inheritedValue) ?? null) : null;
    return [{ corner, group, own: state.own ? state.value : null, inherited, inheritedValue }];
  }),
);

/**
 * @pre none.
 * @post Emits change with edits when there are any.
 */
function send(edits: BoxModelEdit[]): void {
  if (!isDisabled.value && edits.length > 0) {
    emit('change', edits);
  }
}

/**
 * @pre the node has the all-corners group.
 * @post Emits the all-corners value (null clears it); with corners, they are cleared so the value shows.
 */
function setAll(value: string | null): void {
  send(hasCorners.value && value !== null ? joinCornerEdits(props.groups, value) : [{ group: props.groups.all!, value }]);
}

/**
 * @pre none.
 * @post A pressed named value toggles off (clears) when it is the own value, else sets it.
 */
function pickAll(value: string): void {
  setAll(allOwn.value === value ? null : value);
}

/**
 * @pre slot is a corner the node allows.
 * @post Emits the corner's value at the scope (null clears it).
 */
function setCorner(slot: CornerSlot, value: string | null): void {
  const group = props.groups[slot];
  if (group !== undefined) {
    send([{ group, value }]);
  }
}

/**
 * @pre the node has the all-corners group and corner groups.
 * @post One value: emits the split edits (each corner gets the value in effect), or shows the corners
 *       when nothing is set; independent: emits the join edits with the first corner value in effect.
 */
function toggleSplit(): void {
  if (joined.value) {
    const value = allState.value.value;
    if (value === null) {
      forcedSplit.value = true;
      return;
    }
    send(splitCornerEdits(props.groups, value));
    return;
  }
  const first = CORNERS.map((corner) => cornerState(props.groups, corner, props.nodeStyle, props.scope, boot.registry).value).find((value) => value !== null) ?? null;
  forcedSplit.value = false;
  send(joinCornerEdits(props.groups, first));
}
</script>

<template>
  <div class="fl-corners" :class="{ 'is-joined': joined, 'is-disabled': isDisabled }" data-widget="corners" role="group" :aria-labelledby="`${id}-label`">
    <div class="fl-corners__head">
      <span :id="`${id}-label`" class="fl-corners__label">{{ label }}</span>
      <button
        v-if="hasAll && hasCorners"
        type="button"
        class="fl-corners__toggle"
        :aria-pressed="!joined"
        :aria-label="joined ? 'Set the corners separately' : 'Use one radius for every corner'"
        :title="joined ? 'Independent corners' : 'One radius for every corner'"
        :disabled="isDisabled"
        data-action="corners"
        @click="toggleSplit"
      >
        <Icon :name="joined ? 'corners-split' : 'corners-linked'" :size="14" />
      </button>
    </div>

    <div v-if="joined" class="fl-corners__joined">
      <div v-if="allSplit.buttons.length > 0" class="fl-corners__strip" role="group" :aria-label="label">
        <ChoiceButton
          v-for="option in allSplit.buttons"
          :key="option.value"
          :value="option.value"
          :pressed="allOwn === option.value"
          :inherited="allInheritedValue === option.value"
          :disabled="isDisabled"
          :title="optionText(option)"
          @pick="pickAll(option.value)"
        >
          {{ option.label }}
        </ChoiceButton>
      </div>
      <div class="fl-corners__more">
        <ListSelect
          v-if="allSplit.listed.length > 0"
          :options="allSplit.listed"
          :value="allOwn"
          :inherited="null"
          :label="`${label} (more)`"
          :disabled="isDisabled"
          @pick="setAll"
        />
        <CustomValueInput v-if="groups.all !== undefined" :group="groups.all" :value="allOwn" :inherited="allInheritedValue" :label="label" :disabled="isDisabled" @change="setAll" />
      </div>
    </div>

    <div v-else class="fl-corners__grid">
      <div v-for="view in corners" :key="view.corner" class="fl-corners__corner" :class="`is-${view.corner}`" :data-corner="view.corner">
        <span class="fl-corners__mark" aria-hidden="true" />
        <ListSelect
          :inherited-suffix="false"
          :options="optionsOf(view.group)"
          :value="view.own"
          :inherited="view.inherited"
          :label="`${CORNER_LABELS[view.corner]} radius`"
          :disabled="isDisabled"
          @pick="(next) => setCorner(view.corner, next)"
        />
        <CustomValueInput
          class="fl-corners__custom"
          :group="view.group"
          :value="view.own"
          :inherited="view.inheritedValue"
          :label="`${CORNER_LABELS[view.corner]} radius`"
          :disabled="isDisabled"
          @change="(next) => setCorner(view.corner, next)"
        />
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-corners {
  display: grid;
  gap: 6px;
}

.fl-corners__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 6px;
}

.fl-corners__label {
  font-size: 12px;
  font-weight: 600;
  color: var(--fl-ed-fg);
}

.fl-corners__toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  padding: 0;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-corners__toggle[aria-pressed='true'] {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-corners__toggle:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-corners__joined {
  display: grid;
  gap: 6px;
}

.fl-corners__more {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.fl-corners__more:empty {
  display: none;
}

.fl-corners__more > select {
  flex: 1 1 auto;
  min-width: 0;
}

.fl-corners__strip {
  display: flex;
  flex-wrap: wrap;
  gap: 2px;
}

.fl-corners__grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 6px;
}

.fl-corners__corner {
  display: grid;
  grid-template-columns: 10px minmax(0, 1fr);
  align-items: center;
  gap: 4px 6px;
  min-width: 0;
}

.fl-corners__corner :deep(select) {
  min-width: 0;
}

.fl-corners__custom {
  grid-column: 2;
  justify-self: start;
}

.fl-corners__mark {
  flex: none;
  width: 10px;
  height: 10px;
  border: 0 solid var(--fl-ed-fg-muted);
}

.fl-corners__corner.is-tl .fl-corners__mark {
  border-top-width: 2px;
  border-left-width: 2px;
  border-top-left-radius: 5px;
}

.fl-corners__corner.is-tr .fl-corners__mark {
  border-top-width: 2px;
  border-right-width: 2px;
  border-top-right-radius: 5px;
}

.fl-corners__corner.is-br .fl-corners__mark {
  border-bottom-width: 2px;
  border-right-width: 2px;
  border-bottom-right-radius: 5px;
}

.fl-corners__corner.is-bl .fl-corners__mark {
  border-bottom-width: 2px;
  border-left-width: 2px;
  border-bottom-left-radius: 5px;
}
</style>
