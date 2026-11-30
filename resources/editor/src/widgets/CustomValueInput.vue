<script setup lang="ts">
/**
 * The exact-value input of a group that takes custom values (I3b, docs/figma/I3B-EXACT-VALUES.md): a compact
 * number input followed by the unit of the group's kind (`display.groups.<g>.custom`), for a size, a line height,
 * a letter spacing, an opacity, a duration or a place that no value of the group gives. A kind of several units (a
 * place, in px or in % of the parent, P15) offers them in a select beside the number; the value keeps its own.
 * - It shows the scope's own value when that is a custom value, and an inherited custom value as a dimmed
 *   placeholder (E40); otherwise it is empty.
 * - Typing never writes through (Q14): the draft is committed on Enter or blur as the canonical value
 *   (`547.50` → `547.5px`) through `change`, the widget's normal change path, so the panel applies it as one
 *   command with undo. Emptying it clears a custom value set at the scope; an invalid number is marked and,
 *   on blur or Escape, gives way to the shown value again.
 * - It renders nothing for a group without custom values or with gradients (no number to type), and is disabled
 *   with its widget or in read-only mode.
 */
import { computed, ref, useId, watch } from 'vue';
import { CUSTOM_KINDS, canonicalCustom, isCustomValue } from '../core/normalize';
import type { NumberKind } from '../core/types';
import { useBootStore } from '../store/boot';
import SelectMenu from '../presets/ui/SelectMenu.vue';

const props = withDefaults(
  defineProps<{
    group: string;
    value: string | null;
    inherited?: string | null;
    label: string;
    disabled: boolean;
  }>(),
  { inherited: null },
);
const emit = defineEmits<{ (event: 'change', value: string | null): void }>();

/** What the input needs to know about the group's custom kind. */
interface CustomInput {
  readonly kind: NumberKind;
  readonly unit: string;
  readonly units: ReadonlyArray<string>;
  readonly step: number | 'any';
  readonly min: number | undefined;
  readonly max: number | undefined;
}

const KIND_TEXT: Readonly<Record<NumberKind, string>> = {
  length: 'exact size',
  ratio: 'exact ratio',
  em: 'exact spacing',
  cqw: 'exact share of the component width',
  percent: 'exact opacity',
  ms: 'exact duration',
  s: 'exact loop duration',
  offset: 'exact move',
  place: 'exact place',
};

const boot = useBootStore();
const id = useId();
const def = computed(() => boot.registry.groups[props.group] ?? null);
const input = computed<CustomInput | null>(() => {
  const kind = def.value?.custom?.kind ?? null;
  // A gradient, a shadow or a stroke is no number to type: its group's own widget shows it.
  if (kind === null || kind === 'gradient' || kind === 'shadow' || kind === 'stroke') {
    return null;
  }
  const shown = boot.display.groups[props.group]?.custom;
  const typed = shown !== undefined && 'unit' in shown ? shown : null;
  const unit = typed?.unit ?? CUSTOM_KINDS[kind].unit ?? '';
  return { kind, unit, units: CUSTOM_KINDS[kind].units ?? [unit], step: typed?.step ?? 'any', min: typed?.min, max: typed?.max };
});
const isDisabled = computed(() => props.disabled || !boot.canEdit);

/**
 * @pre none.
 * @post Returns the unit value ends in, among the kind's units, when value is a custom value of the group; null
 *       otherwise.
 */
function unitOf(value: string | null): string | null {
  const shown = input.value;
  if (value === null || shown === null || def.value === null || !isCustomValue(def.value, value)) {
    return null;
  }
  return shown.units.find((candidate) => candidate !== '' && value.endsWith(candidate)) ?? '';
}

/**
 * @pre none.
 * @post Returns the number of value without its unit when value is a custom value of the group in canonical form;
 *       '' for null, a value key or anything else.
 */
function numberOf(value: string | null): string {
  const suffix = unitOf(value);
  return value === null || suffix === null ? '' : value.slice(0, value.length - suffix.length);
}

const own = computed(() => numberOf(props.value));
const placeholder = computed(() => (props.value === null ? numberOf(props.inherited) : ''));
/** The unit the draft is in: the shown value's, else the kind's first. */
const shownUnit = computed(() => unitOf(props.value) ?? unitOf(props.inherited) ?? input.value?.unit ?? '');
const unit = ref(shownUnit.value);
const name = computed(() => {
  const shown = input.value;
  return shown === null ? props.label : `${props.label}: ${KIND_TEXT[shown.kind]}${unit.value === '' ? '' : ` in ${unit.value}`}`;
});
const draft = ref(own.value);
const focused = ref(false);
const invalid = ref(false);
const unreadable = ref(false);

watch(own, (next) => {
  if (!focused.value) {
    draft.value = next;
    unit.value = shownUnit.value;
    invalid.value = false;
  }
});

/**
 * @pre none.
 * @post A readable number within the input's max becomes the canonical custom value: change emits it when it differs
 *       from value, and the draft shows its number (none when it names a value key). An empty draft emits
 *       change(null) when the scope holds a custom value. Anything else marks the input invalid and emits nothing.
 *       Nothing is emitted while the input is disabled.
 */
function commit(): void {
  const shown = input.value;
  if (shown === null || isDisabled.value) {
    return;
  }
  const text = draft.value.trim();
  if (text === '' && !unreadable.value) {
    invalid.value = false;
    if (own.value !== '') {
      emit('change', null);
    }
    return;
  }
  const canonical = unreadable.value ? null : canonicalCustom(shown.kind, text + unit.value);
  if (canonical === null || (shown.max !== undefined && Number(text) > shown.max)) {
    invalid.value = true;
    return;
  }
  invalid.value = false;
  if (canonical !== props.value) {
    emit('change', canonical);
  }
  draft.value = numberOf(canonical);
}

/**
 * @pre event comes from the input.
 * @post The draft holds the typed text; a text the browser cannot read as a number is remembered as unreadable.
 */
function onInput(event: Event): void {
  const target = event.target as HTMLInputElement;
  draft.value = target.value;
  unreadable.value = target.validity?.badInput === true;
  invalid.value = false;
}

/**
 * @pre none.
 * @post Enter commits; Escape restores the shown value.
 */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Enter') {
    event.preventDefault();
    commit();
  } else if (event.key === 'Escape') {
    restore();
  }
}

/**
 * @pre next is one of the kind's units, from the unit select.
 * @post The draft is in the chosen unit, and a draft number is committed in it.
 */
function onUnit(next: string | null): void {
  unit.value = next ?? '';
  if (draft.value.trim() !== '') {
    commit();
  }
}

/**
 * @pre none.
 * @post The draft shows the scope's own custom value again and is valid.
 */
function restore(): void {
  draft.value = own.value;
  unit.value = shownUnit.value;
  invalid.value = false;
  unreadable.value = false;
}

/**
 * @pre none.
 * @post The input is no longer focused and the draft is committed; an invalid draft gives way to the shown value.
 */
function onBlur(): void {
  focused.value = false;
  commit();
  if (invalid.value) {
    restore();
  }
}
</script>

<template>
  <span
    v-if="input !== null"
    class="fl-cv"
    :class="{ 'is-set': own !== '', 'is-inherited': own === '' && placeholder !== '', 'is-invalid': invalid, 'is-disabled': isDisabled }"
    data-widget="customValue"
    :data-group="group"
  >
    <label :for="id" class="fl-ed-visually-hidden">{{ name }}</label>
    <input
      :id="id"
      class="fl-cv__input"
      type="number"
      inputmode="decimal"
      :step="input.step"
      :min="input.min"
      :max="input.max"
      :value="draft"
      :placeholder="placeholder === '' ? 'Exact' : placeholder"
      :title="name"
      :disabled="isDisabled"
      :aria-invalid="invalid ? 'true' : undefined"
      data-control="custom-value"
      @focus="focused = true"
      @blur="onBlur"
      @input="onInput"
      @keydown="onKeydown"
    />
    <SelectMenu
      v-if="input.units.length > 1"
      class="fl-cv__units"
      compact
      :model-value="unit"
      :options="input.units.map((choice) => ({ value: choice, label: choice }))"
      :label="`${label}: unit`"
      :disabled="isDisabled"
      data-control="custom-unit"
      @update:model-value="onUnit"
    />
    <span v-else-if="input.unit !== ''" class="fl-cv__unit" aria-hidden="true">{{ input.unit }}</span>
  </span>
</template>

<style scoped>
.fl-cv {
  display: inline-flex;
  align-items: center;
  box-sizing: border-box;
  min-height: 28px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
}

.fl-cv.is-set {
  border-color: var(--fl-ed-accent);
}

.fl-cv.is-inherited {
  border-style: dashed;
}

.fl-cv.is-invalid {
  border-color: var(--fl-ed-error);
}

.fl-cv:focus-within {
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-cv.is-disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-cv__input {
  box-sizing: border-box;
  width: 4.75em;
  min-width: 0;
  padding: 0 2px 0 6px;
  border: 0;
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 12px;
  font-variant-numeric: tabular-nums;
}

.fl-cv__input:focus {
  outline: none;
}

.fl-cv__input::placeholder {
  color: var(--fl-ed-fg-muted);
}

.fl-cv__input:disabled {
  cursor: not-allowed;
}

.fl-cv__unit {
  padding-right: 6px;
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
}

.fl-cv__units {
  margin-right: 2px;
  font-size: 11px;
}

.fl-cv__units :deep(.fl-sm__trigger) {
  min-height: 0;
  padding: 0 2px;
  border: 0;
  background: transparent;
  color: var(--fl-ed-fg-muted);
}

.fl-cv__units :deep(.fl-sm__trigger:focus-visible) {
  color: var(--fl-ed-fg);
}
</style>
