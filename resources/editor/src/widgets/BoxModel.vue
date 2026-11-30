<script setup lang="ts">
/**
 * The box model widget (E35): one padding, margin, border width or inset domain of a node.
 * - Linked view: the all-sides value as a strip of named values plus a scale select, and a link button.
 * - Unlinked view: one select per side in a spatial layout (or per axis, for a domain without sides).
 * - A domain whose groups take exact lengths (padding, J4b; border widths, J8 S4) adds the exact-value input
 *   after each select.
 * - Linking collapses the sides to the first side value; unlinking writes the all-sides value to each side;
 *   setting a side first gives the opposite side its own value when it relied on the axis value.
 * - An empty domain can be switched to the unlinked view.
 * - Values in effect but not set at the scope show dimmed, "inherited from <bp>" (E40). Chips list the
 *   other breakpoints whose values differ.
 * It emits `change(edits)`, a list of `{group, value}` at the scope; the panel applies them as one change.
 */
import { computed, ref, useId, watch } from 'vue';
import { scopeKey } from '../commands/factories';
import type { StyleValue } from '../core/types';
import { useBootStore } from '../store/boot';
import ChoiceButton from './ChoiceButton.vue';
import CustomValueInput from './CustomValueInput.vue';
import Icon from './Icon.vue';
import ListSelect from './ListSelect.vue';
import { type BoxDomain, type BoxModelEdit, type BoxSlot, type Side, axisSlots, boxState, boxSummary, canLink, collapseEdits, explodeEdits, sideEdits, sideSlots } from './boxModel';
import { inheritedText, scopeLabel } from './cascade';
import { groupLabel } from './labels';
import { optionText, splitOptions } from './layout';
import type { WidgetOption, WidgetScope } from './types';
import { brandStyleOf, groupOptions } from './useWidgetGroup';

const props = withDefaults(
  defineProps<{
    domain: BoxDomain;
    /** The node's whole style (every group), whose domain values the widget reads. */
    nodeStyle: Readonly<Record<string, StyleValue>> | null;
    scope: WidgetScope;
    disabled: boolean;
    showLabel?: boolean;
  }>(),
  { showLabel: false },
);
const emit = defineEmits<{ (event: 'change', edits: BoxModelEdit[]): void }>();

const boot = useBootStore();
const id = useId();
const forcedUnlinked = ref(false);

const isDisabled = computed(() => props.disabled || !boot.canEdit);
const state = computed(() => boxState(props.domain, props.nodeStyle, props.scope, boot.registry));
const linkable = computed(() => canLink(props.domain));
const sides = computed(() => sideSlots(props.domain));
const axes = computed(() => axisSlots(props.domain));
const hasAll = computed(() => props.domain.groups.all !== undefined);
const linked = computed(() => {
  if (!hasAll.value) {
    return false;
  }
  if (sides.value.length === 0 && axes.value.length === 0) {
    return true;
  }
  if (!state.value.hasValue) {
    return !forcedUnlinked.value;
  }
  return state.value.uniform;
});

watch(
  () => state.value.hasValue,
  (has) => {
    if (has) {
      forcedUnlinked.value = false;
    }
  },
);

/**
 * @pre none.
 * @post Returns the group of slot in the domain, or null.
 */
function groupOf(slot: BoxSlot): string | null {
  return props.domain.groups[slot] ?? null;
}

/**
 * @pre none.
 * @post Returns the options of group (registry order, display labels), [] for null.
 */
function optionsOf(group: string | null): WidgetOption[] {
  if (group === null) {
    return [];
  }
  return groupOptions(boot.registry.groups[group] ?? null, boot.display.values[group], boot.brand.vars);
}

/**
 * @pre none.
 * @post Returns the option of value among group's options, or a bare option naming it (a value set through
 *       another group of the domain may be missing from this one).
 */
function optionFor(group: string | null, value: string): WidgetOption {
  return (
    optionsOf(group).find((option) => option.value === value) ?? {
      value,
      class: '',
      label: value,
      icon: null,
      swatch: null,
      px: null,
      provenance: null,
      preview: null,
      var: null,
      group: null,
      breakpoint: null,
    }
  );
}

const label = computed(() => {
  const group = groupOf('all') ?? Object.values(props.domain.groups)[0] ?? null;
  return group === null ? props.domain.domain : groupLabel(group, boot.registry, boot.display, props.domain.domain);
});

const allGroup = computed(() => groupOf('all'));
const allState = computed(() => state.value.slots.all ?? null);
const allSplit = computed(() => splitOptions(optionsOf(allGroup.value)));
const allOwn = computed(() => (allState.value?.own === true ? allState.value.value : null));
const allInherited = computed(() => (allState.value !== null && !allState.value.own && allState.value.value !== null ? allState.value : null));

const caption = computed(() => {
  const inherited = linked.value ? allInherited.value : null;
  return inherited?.key ? inheritedText(scopeLabel(inherited.key, boot.registry)) : null;
});

/** The slots the unlinked view shows: the sides, or the axes for a domain without sides. */
const edgeSlots = computed<BoxSlot[]>(() => (sides.value.length > 0 ? sides.value : axes.value));

const slotTitles: Readonly<Record<BoxSlot, string>> = { top: 'Top', right: 'Right', bottom: 'Bottom', left: 'Left', x: 'Left and right', y: 'Top and bottom', all: 'All sides' };

/** What the unlinked view shows for one slot. */
interface EdgeView {
  readonly slot: BoxSlot;
  readonly group: string | null;
  readonly label: string;
  readonly own: string | null;
  readonly inherited: WidgetOption | null;
  readonly inheritedValue: string | null;
  readonly caption: string | null;
}

/**
 * @pre none.
 * @post Returns the label of group (groupLabel), or fallback without one.
 */
function slotLabel(group: string | null, fallback: string): string {
  return group === null ? fallback : groupLabel(group, boot.registry, boot.display, fallback);
}

const edges = computed<EdgeView[]>(() =>
  edgeSlots.value.map((slot) => {
    const slotState = state.value.slots[slot] ?? null;
    const group = groupOf(slot);
    const own = slotState?.own === true ? slotState.value : null;
    const shown = slotState !== null && !slotState.own && slotState.value !== null ? slotState : null;
    let caption: string | null = null;
    if (shown !== null && shown.key !== null) {
      const via = shown.group !== group ? `from ${slotLabel(shown.group, '')}` : null;
      const where = shown.key !== scopeKey(props.scope) ? inheritedText(scopeLabel(shown.key, boot.registry)) : null;
      caption = [via, where].filter((part) => part !== null).join(', ');
    }
    return {
      slot,
      group,
      label: slotLabel(group, slotTitles[slot]),
      own,
      inherited: shown === null || shown.value === null ? null : optionFor(group, shown.value),
      inheritedValue: shown?.value ?? null,
      caption: caption === '' ? null : caption,
    };
  }),
);

const others = computed(() => {
  const current = boxSummary(props.domain, state.value);
  return boot.registry.breakpoints
    .filter((bp) => bp.key !== (props.scope.bp === '' ? 'base' : props.scope.bp))
    .map((bp) => {
      const other = boxState(props.domain, props.nodeStyle, { bp: bp.key, state: props.scope.state }, boot.registry);
      return { key: bp.key, label: scopeLabel(bp.key, boot.registry), summary: boxSummary(props.domain, other), has: other.hasValue };
    })
    .filter((item) => item.has && item.summary !== current);
});

/**
 * @pre none.
 * @post Emits change with edits unless the widget is disabled or edits is empty.
 */
function send(edits: BoxModelEdit[]): void {
  if (!isDisabled.value && edits.length > 0) {
    emit('change', edits);
  }
}

/**
 * @pre the domain has an all-sides group.
 * @post Emits the all-sides value: cleared when value is the scope's own value, else set.
 */
function pickAll(value: string | null): void {
  const group = allGroup.value;
  if (group === null) {
    return;
  }
  send([{ group, value: value !== null && value === allOwn.value ? null : value }]);
}

/**
 * @pre the domain has an all-sides group.
 * @post Emits the all-sides value from the scale select (null clears the own value).
 */
function setAll(value: string | null): void {
  const group = allGroup.value;
  if (group !== null && value !== allOwn.value) {
    send([{ group, value }]);
  }
}

/**
 * @pre slot is shown by the unlinked view.
 * @post Emits the edits of setting slot to value (sideEdits for a side, a plain edit for an axis).
 */
function setEdge(slot: BoxSlot, value: string | null): void {
  if (slot === 'x' || slot === 'y' || slot === 'all') {
    const group = groupOf(slot);
    if (group !== null) {
      send([{ group, value }]);
    }
    return;
  }
  send(sideEdits(props.domain, slot as Side, value, props.nodeStyle, props.scope));
}

/**
 * @pre linkable.
 * @post Linked with a value: emits the explode edits; unlinked with a value: the collapse edits; with no
 *       value anywhere: switches which view the empty domain shows.
 */
function toggleLink(): void {
  if (isDisabled.value) {
    return;
  }
  if (!state.value.hasValue) {
    forcedUnlinked.value = !forcedUnlinked.value;
    return;
  }
  send(linked.value ? explodeEdits(props.domain, state.value) : collapseEdits(props.domain, state.value, props.nodeStyle, props.scope));
}

const linkLabel = 'Same value on all sides';
</script>

<template>
  <div
    class="fl-box"
    :class="{ 'is-linked': linked, 'is-disabled': isDisabled }"
    :style="brandStyleOf(boot.brand.vars)"
    data-widget="boxModel"
    :data-domain="domain.domain"
    role="group"
    :aria-labelledby="`${id}-label`"
  >
    <div class="fl-box__head">
      <span :id="`${id}-label`" :class="showLabel ? 'fl-box__label' : 'fl-ed-visually-hidden'">{{ label }}</span>
      <span v-for="chip in others" :key="chip.key" class="fl-box__chip" :data-bp="chip.key" :title="`${chip.label}: ${chip.summary}`">{{ chip.label }} {{ chip.summary }}</span>
    </div>

    <div v-if="linked" class="fl-box__linked">
      <div v-if="allSplit.buttons.length > 0" class="fl-box__strip" role="group" :aria-label="label" :aria-describedby="caption ? `${id}-caption` : undefined">
        <ChoiceButton
          v-for="option in allSplit.buttons"
          :key="option.value"
          :value="option.value"
          :pressed="allOwn === option.value"
          :inherited="allInherited?.value === option.value"
          :disabled="isDisabled"
          :title="optionText(option)"
          @pick="pickAll(option.value)"
        >
          {{ option.label }}
        </ChoiceButton>
      </div>
      <ListSelect
        v-if="allSplit.listed.length > 0"
        :options="allSplit.listed"
        :value="allOwn"
        :inherited="allInherited && allInherited.value !== null && allSplit.listed.some((o) => o.value === allInherited?.value) ? optionFor(allGroup, allInherited.value) : null"
        :label="`${label} (scale)`"
        :disabled="isDisabled"
        @pick="setAll"
      />
      <CustomValueInput v-if="allGroup !== null" :group="allGroup" :value="allOwn" :inherited="allInherited?.value ?? null" :label="label" :disabled="isDisabled" @change="setAll" />
      <button
        v-if="linkable"
        type="button"
        class="fl-box__link"
        aria-pressed="true"
        :aria-label="linkLabel"
        title="Linked: one value for all sides. Press to set the sides separately."
        :disabled="isDisabled"
        data-action="link"
        @click="toggleLink"
      >
        <Icon name="link" :size="14" />
      </button>
    </div>

    <div v-else class="fl-box__sides" :class="{ 'is-axes': sides.length === 0 }">
      <div v-for="edge in edges" :key="edge.slot" class="fl-box__side" :class="`is-${edge.slot}`" :data-slot="edge.slot" :title="edge.caption ?? undefined">
        <ListSelect
          :inherited-suffix="false"
          class="fl-box__select"
          :options="optionsOf(edge.group)"
          :value="edge.own"
          :inherited="edge.inherited"
          :label="edge.label"
          :disabled="isDisabled"
          :describedby="edge.caption ? `${id}-${edge.slot}-caption` : null"
          @pick="(next) => setEdge(edge.slot, next)"
        />
        <CustomValueInput
          v-if="edge.group !== null"
          class="fl-box__custom"
          :group="edge.group"
          :value="edge.own"
          :inherited="edge.inheritedValue"
          :label="edge.label"
          :disabled="isDisabled"
          @change="(next) => setEdge(edge.slot, next)"
        />
        <span v-if="edge.caption" :id="`${id}-${edge.slot}-caption`" class="fl-ed-visually-hidden">{{ edge.caption }}</span>
      </div>
      <button
        v-if="linkable"
        type="button"
        class="fl-box__link is-center"
        aria-pressed="false"
        :aria-label="linkLabel"
        title="Sides set separately. Press to use one value for all sides."
        :disabled="isDisabled"
        data-action="link"
        @click="toggleLink"
      >
        <Icon name="unlink" :size="14" />
      </button>
    </div>

    <p v-if="caption" :id="`${id}-caption`" class="fl-box__caption" data-inherited-caption>{{ caption }}</p>
  </div>
</template>

<style scoped>
.fl-box {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.fl-box__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
}

.fl-box__label {
  font-size: 12px;
  font-weight: 600;
  margin-right: auto;
}

.fl-box__chip {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  padding: 0 6px;
  border-radius: 999px;
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
  font-size: 10px;
  line-height: 18px;
  font-variant-numeric: tabular-nums;
}

.fl-box__linked {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.fl-box__strip {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 2px;
}

.fl-box__sides {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
  grid-template-areas:
    'top top top'
    'left link right'
    'bottom bottom bottom';
  align-items: center;
  justify-items: center;
  gap: 4px;
  padding: 6px;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
}

.fl-box__sides.is-axes {
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  grid-template-areas: 'y x';
}

.fl-box__side {
  display: grid;
  width: 100%;
  min-width: 0;
}

.fl-box__select {
  width: 100%;
  min-width: 0;
}

.fl-box__custom {
  justify-self: center;
}

.fl-box__side.is-top {
  grid-area: top;
}

.fl-box__side.is-top,
.fl-box__side.is-bottom {
  width: min(100%, 9rem);
}

.fl-box__side.is-right {
  grid-area: right;
}

.fl-box__side.is-bottom {
  grid-area: bottom;
}

.fl-box__side.is-left {
  grid-area: left;
}

.fl-box__side.is-x {
  grid-area: x;
}

.fl-box__side.is-y {
  grid-area: y;
}

.fl-box__link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 28px;
  height: 28px;
  padding: 0;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  cursor: pointer;
}

.fl-box__link.is-center {
  grid-area: link;
}

.fl-box.is-linked .fl-box__link {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-box__link:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-box__link:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-box__caption {
  margin: 0;
  font-size: 11px;
  font-style: italic;
  color: var(--fl-ed-fg-muted);
}

.fl-ed-visually-hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  padding: 0;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
  border: 0;
}
</style>
