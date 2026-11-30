<script setup lang="ts">
/**
 * `textSizeList` (E29): one row per size or text style, with its label, its size in px and a bar proportional to the
 * largest size of the group. Sizes come from `display` (`px`) or from the brand variable the value reads (`var`, or
 * the one its preview's font size names, through the bootstrap `brand.vars`, REG5), so brand edits show up here; a
 * Brand text style's at the edited breakpoint (typeStyle.ts). A Brand text style also shows the weight and line
 * height it applies with its size (resources/css/type-scale.css). The list folds to the value the scope shows, own or
 * inherited, the others behind «Show all»; while it shows none, to a «No text style» line and «Show all», so an
 * element with no style draws as compactly as one with a style. When the group takes exact values (I3b), a last row
 * holds the exact px input.
 */
import { computed, ref, useId } from 'vue';
import CustomValueInput from './CustomValueInput.vue';
import WidgetFrame from './WidgetFrame.vue';
import type { WidgetEmits, WidgetOption, WidgetProps } from './types';
import { useChoice } from './useChoice';
import { useBootStore } from '../store/boot';
import { styleValue } from './typeStyle';
import { cssLengthPx } from './units';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);
const boot = useBootStore();
const listId = `fl-ts-${useId()}`;
const allOpen = ref(false);
const breakpoints = computed(() => boot.registry.breakpoints.map((bp) => bp.key));

/**
 * @pre none.
 * @post Returns the brand variable the option's size reads: its `var`, else the one its preview's font size names
 *       (a text style's, `var(--fl-text-h1)`), else null.
 */
function sizeVar(option: WidgetOption): string | null {
  if (option.var !== null) {
    return option.var;
  }
  return /^var\((--[a-z0-9-]+)\)$/.exec(option.preview?.fontSize ?? '')?.[1] ?? null;
}

/**
 * @pre none.
 * @post Returns the slug a brand size variable names (`--fl-text-h1` → `h1`, an override's `--fl-text-h1--base` →
 *       `h1--base`), or null.
 */
function slugOf(variable: string | null): string | null {
  return /^--fl-text-([a-z0-9-]+)$/.exec(variable ?? '')?.[1] ?? null;
}

/**
 * @pre variable is the option's sizeVar().
 * @post Returns the option's size in px: its brand variable's length at the edited breakpoint (styleValue()), else
 *       display `px`, else null.
 */
function sizeOf(option: WidgetOption, variable: string | null): number | null {
  const slug = slugOf(variable);
  return (slug === null ? null : cssLengthPx(styleValue(slug, 'size', props.scope.bp, boot.brand.vars, breakpoints.value))) ?? option.px;
}

/**
 * @pre variable is the option's sizeVar().
 * @post Returns «weight · line height» at the edited breakpoint of the Brand text style the option reads, or null for
 *       any other size.
 */
function styleOf(variable: string | null): string | null {
  const slug = slugOf(variable);
  if (slug === null) {
    return null;
  }
  const weight = styleValue(slug, 'weight', props.scope.bp, boot.brand.vars, breakpoints.value);
  const leading = styleValue(slug, 'leading', props.scope.bp, boot.brand.vars, breakpoints.value);
  return weight === null || leading === null ? null : `${weight} · ${leading}`;
}

const rows = computed(() => {
  const sized = c.options.value.map((option) => {
    const variable = sizeVar(option);
    return { option, px: sizeOf(option, variable), style: styleOf(variable) };
  });
  const max = Math.max(1, ...sized.map((row) => row.px ?? 0));
  return sized.map((row) => ({ ...row, width: row.px === null ? 30 : Math.max(6, Math.round((row.px / max) * 100)) }));
});
/** The rows the scope shows: its own value's or the one it inherits; none for a value the list does not offer. */
const shownRows = computed(() => rows.value.filter((row) => c.isActive(row.option.value) || c.isInherited(row.option.value)));
const folds = computed(() => rows.value.length > 1 && shownRows.value.length < rows.value.length);
const listed = computed(() => (folds.value && !allOpen.value ? shownRows.value : rows.value));
</script>

<template>
  <WidgetFrame
    kind="textSizeList"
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
    <div
      :id="listId"
      class="fl-ts"
      role="group"
      :aria-label="showLabel ? undefined : c.label.value"
      :aria-labelledby="showLabel ? `${c.id}-label` : undefined"
      :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined"
    >
      <button
        v-for="row in listed"
        :key="row.option.value"
        type="button"
        class="fl-ts__row"
        :class="{ 'is-pressed': c.isActive(row.option.value), 'is-inherited': c.isInherited(row.option.value) }"
        :aria-pressed="c.isActive(row.option.value) ? 'true' : 'false'"
        :disabled="c.isDisabled.value"
        :data-value="row.option.value"
        @click="c.pick(row.option.value)"
      >
        <span class="fl-ts__name">{{ row.option.label }}<span v-if="row.style !== null" class="fl-ts__style">{{ row.style }}</span></span>
        <span class="fl-ts__px">{{ row.px === null ? '' : `${row.px}px` }}</span>
        <span class="fl-ts__track" aria-hidden="true"><span class="fl-ts__bar" :style="{ width: `${row.width}%` }" /></span>
      </button>
      <p v-if="folds && !allOpen && shownRows.length === 0" class="fl-ts__none" data-ts-none>No text style</p>
      <button
        v-if="folds"
        type="button"
        class="fl-ts__more"
        :aria-expanded="allOpen ? 'true' : 'false'"
        :aria-controls="listId"
        data-action="all-styles"
        @click="allOpen = !allOpen"
      >
        {{ allOpen ? 'Show fewer' : `Show all (${rows.length})` }}
      </button>
      <div v-if="c.takesCustom.value" class="fl-ts__custom" :class="{ 'is-pressed': c.custom.value }">
        <span class="fl-ts__name" aria-hidden="true">Exact</span>
        <CustomValueInput :group="group" :value="value" :inherited="inherited?.value ?? null" :label="c.label.value" :disabled="c.isDisabled.value" @change="c.set" />
      </div>
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-ts {
  display: grid;
  gap: 2px;
}

.fl-ts__row {
  display: grid;
  grid-template-columns: minmax(0, 7.5em) 3.5em minmax(0, 1fr);
  align-items: center;
  gap: 8px;
  padding: 4px 6px;
  border: 1px solid transparent;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 12px;
  text-align: left;
  cursor: pointer;
}

.fl-ts__row:hover:not(:disabled) {
  background: var(--fl-ed-bg-subtle);
}

.fl-ts__row.is-pressed {
  border-color: var(--fl-ed-accent);
  background: var(--fl-ed-bg-subtle);
  font-weight: 600;
}

.fl-ts__row.is-inherited {
  border-style: dashed;
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-fg-muted);
}

.fl-ts__row:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-ts__row:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-ts__none {
  margin: 0;
  padding: 4px 6px;
  color: var(--fl-ed-fg-muted);
}

.fl-ts__more {
  justify-self: start;
  margin-top: 2px;
  padding: 0 6px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 11px;
  line-height: 20px;
  cursor: pointer;
}

.fl-ts__more:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-ts__custom {
  display: grid;
  grid-template-columns: minmax(0, 7.5em) auto;
  justify-content: start;
  align-items: center;
  gap: 8px;
  padding: 4px 7px;
  font-size: 12px;
  color: var(--fl-ed-fg-muted);
}

.fl-ts__custom.is-pressed {
  color: var(--fl-ed-fg);
  font-weight: 600;
}

.fl-ts__style {
  display: block;
  color: var(--fl-ed-fg-muted);
  font-size: 10px;
  font-weight: 400;
  font-variant-numeric: tabular-nums;
}

.fl-ts__px {
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
  font-variant-numeric: tabular-nums;
}

.fl-ts__track {
  display: block;
  height: 6px;
  border-radius: 3px;
  background: var(--fl-ed-bg-muted);
}

.fl-ts__bar {
  display: block;
  height: 100%;
  border-radius: 3px;
  background: var(--fl-ed-fg-muted);
}

.fl-ts__row.is-pressed .fl-ts__bar {
  background: var(--fl-ed-accent);
}
</style>
