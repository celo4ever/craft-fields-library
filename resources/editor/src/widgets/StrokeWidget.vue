<script setup lang="ts">
/**
 * `stroke` (P14): a Figma stroke drawn inside the box, taking no room. The widget offers:
 * - None;
 * - the sides' widths, one for all or each side apart, linked as BoxModel links them;
 * - the brand colour of the stroke, chosen in the colour list (colourMenu.ts, P7-EDITOR-UX §6g), and its opacity.
 *
 * It edits the scope's own value, else starts from the one the scope inherits, and writes the whole stroke back
 * (stroke.ts). A first width with no stroke yet takes the first brand colour; a first colour or opacity draws 1 px on
 * every side.
 */
import { computed, ref, watch } from 'vue';
import ChoiceButton from './ChoiceButton.vue';
import CommitInput from './CommitInput.vue';
import Icon from './Icon.vue';
import WidgetFrame from './WidgetFrame.vue';
import { SIDES, type Side } from './boxModel';
import { colourOptions } from './colourMenu';
import { parseStroke, serializeStroke, type Stroke, uniformWidth, withWidth } from './stroke';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';
import { useWidgetGroup } from './useWidgetGroup';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import { useBootStore } from '../store/boot';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);
const boot = useBootStore();
const borders = useWidgetGroup(
  () => 'borderColor',
  () => props.disabled,
);

/** The brand colours a stroke takes: the border colours that are a brand variable. */
const colours = computed(() => borders.options.value.filter((option) => option.swatch !== null && /^var\(--fl-[a-z0-9-]+\)$/.test(option.swatch)));
/** The stroke the scope shows: its own, else the one it inherits; null for none. */
const shown = computed(() => parseStroke(props.value) ?? (props.value === null ? parseStroke(props.inherited?.value ?? null) : null));
/** What an edit starts from. */
const base = computed<Stroke>(() => shown.value ?? { widths: { top: 0, right: 0, bottom: 0, left: 0 }, colour: colours.value[0]?.swatch ?? '', opacity: 100 });
const linked = ref(true);
watch(
  shown,
  (stroke) => {
    linked.value = stroke === null || uniformWidth(stroke) !== null;
  },
  { immediate: true },
);
const sideLabels: Readonly<Record<Side, string>> = { top: 'Top', right: 'Right', bottom: 'Bottom', left: 'Left' };
/** The colour the stroke shows, as its border colour's value; null for none. */
const colourValue = computed(() => colours.value.find((option) => option.swatch === shown.value?.colour)?.value ?? null);
const colourMenu = computed(() => colourOptions(colours.value, boot.brand.vars, colourValue.value));

/**
 * @pre none.
 * @post Returns whether text is a width or an opacity the widget takes: a number, not negative.
 */
function isAmount(text: string): boolean {
  return text.trim() !== '' && Number.isFinite(Number(text)) && Number(text) >= 0;
}

/**
 * @pre stroke's colour is a brand variable.
 * @post The scope takes stroke (none when no side has a width).
 */
function write(stroke: Stroke): void {
  c.set(serializeStroke(stroke));
}

/**
 * @pre text passes isAmount().
 * @post side (every side, for null) takes that width.
 */
function setWidth(side: Side | null, text: string): void {
  write(withWidth(base.value, side, Number(text)));
}

/**
 * @pre none.
 * @post Returns the stroke an edit of its paint starts from: 1 px on every side when it has no width yet.
 */
function painted(): Stroke {
  return uniformWidth(base.value) === 0 ? withWidth(base.value, null, 1) : base.value;
}

/**
 * @pre value is one of the border colours the stroke takes, or null (nothing changes).
 * @post The stroke takes that colour's brand variable.
 */
function setColour(value: string | null): void {
  const colour = colours.value.find((option) => option.value === value)?.swatch;
  if (colour !== undefined && colour !== null) {
    write({ ...painted(), colour });
  }
}

/**
 * @pre text passes isAmount().
 * @post The stroke's colour takes that opacity, 100 at most.
 */
function setOpacity(text: string): void {
  write({ ...painted(), opacity: Math.min(100, Number(text)) });
}

/**
 * @pre none.
 * @post Unlinked, the sides show apart; linked again, every side takes the widest one.
 */
function toggleLink(): void {
  if (!linked.value) {
    write(withWidth(base.value, null, Math.max(...SIDES.map((side) => base.value.widths[side]))));
  }
  linked.value = !linked.value;
}
</script>

<template>
  <WidgetFrame
    kind="stroke"
    :group="group"
    :label-id="`${c.id}-label`"
    :caption-id="`${c.id}-caption`"
    :label="c.label.value"
    :help="c.help.value"
    :show-label="showLabel"
    :caption="c.caption.value"
    :unknown-value="c.unknown.value ? value : null"
    :brand-style="c.brandStyle.value"
    :disabled="c.isDisabled.value"
  >
    <div class="fl-stroke" role="group" :aria-labelledby="`${c.id}-label`" :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined">
      <div class="fl-stroke__row">
        <ChoiceButton value="none" :pressed="value === 'none'" :inherited="value === null && inherited?.value === 'none'" :disabled="c.isDisabled.value" title="No stroke" @pick="c.pick('none')">None</ChoiceButton>
        <CommitInput
          v-if="linked"
          class="fl-stroke__width"
          type="number"
          :min="0"
          :model-value="String(uniformWidth(base) ?? 0)"
          :label="`${c.label.value} width, px`"
          :show-label="false"
          :validate="isAmount"
          :disabled="c.isDisabled.value"
          data-side="all"
          @commit="(text) => setWidth(null, text)"
        />
        <button
          type="button"
          class="fl-stroke__link"
          :class="{ 'is-linked': linked }"
          :aria-pressed="linked ? 'true' : 'false'"
          :aria-label="`${c.label.value}: one width for all sides`"
          :title="linked ? 'Linked: one width for all sides. Press to set the sides separately.' : 'Sides set separately. Press to use one width for all sides.'"
          :disabled="c.isDisabled.value"
          data-action="link"
          @click="toggleLink"
        >
          <Icon :name="linked ? 'link' : 'unlink'" :size="14" />
        </button>
      </div>
      <div v-if="!linked" class="fl-stroke__sides">
        <CommitInput
          v-for="side in SIDES"
          :key="side"
          class="fl-stroke__side"
          :class="`is-${side}`"
          type="number"
          :min="0"
          :model-value="String(base.widths[side])"
          :label="sideLabels[side]"
          :validate="isAmount"
          :disabled="c.isDisabled.value"
          :data-side="side"
          @commit="(text) => setWidth(side, text)"
        />
      </div>
      <div class="fl-stroke__paint">
        <SelectMenu
          class="fl-stroke__colour"
          compact
          :model-value="colourValue"
          :options="colourMenu"
          placeholder="Choose a colour"
          :label="`${c.label.value} colour`"
          :disabled="c.isDisabled.value"
          search-label="Search colours"
          :max-height="420"
          data-field="colour"
          @update:model-value="setColour"
        />
        <CommitInput
          class="fl-stroke__opacity"
          type="number"
          :min="0"
          :max="100"
          :model-value="String(base.opacity)"
          label="Opacity, %"
          :validate="isAmount"
          :disabled="c.isDisabled.value"
          data-field="opacity"
          @commit="setOpacity"
        />
      </div>
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-stroke {
  display: grid;
  gap: 8px;
}

.fl-stroke__row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.fl-stroke__width {
  width: 5rem;
}

.fl-stroke__link {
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

.fl-stroke__link.is-linked {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-stroke__link:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-stroke__link:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-stroke__sides {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 4px;
}

.fl-stroke__side {
  min-width: 0;
}

.fl-stroke__side :deep(input) {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
}

.fl-stroke__colour {
  flex: 1 1 auto;
  min-width: 0;
}

.fl-stroke__paint {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-end;
  gap: 8px;
}

.fl-stroke__opacity {
  width: 5.5rem;
}
</style>
