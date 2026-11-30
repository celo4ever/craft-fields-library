<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import ProvenanceBadge from './ProvenanceBadge.vue';
import ScaleChips from './ScaleChips.vue';
import { colorScale, normalizeHex } from '../scale';

/**
 * A colour input: a native colour picker plus a hex text box, and the ten stops of its group (`stops`, else the
 * scale generated from the colour; E97–E100). The text box keeps its own text while it is not a valid hex, so typing
 * never loses focus or jumps (Q14); valid values are emitted at once, and an invalid text reverts on blur. The badge
 * of the token it edits (`provenance`) sits beside its label; `hideLabel` keeps the label for assistive technology
 * only (a table row whose column names it).
 */
const props = withDefaults(
  defineProps<{
    id: string;
    label: string;
    modelValue: string;
    stops?: Readonly<Record<string, string>> | null;
    disabled?: boolean;
    error?: string | null;
    chips?: boolean;
    provenance?: string;
    hideLabel?: boolean;
  }>(),
  {
    stops: null,
    disabled: false,
    error: null,
    chips: true,
    provenance: undefined,
    hideLabel: false,
  },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const text = ref(props.modelValue.replace(/^#/, ''));
watch(
  () => props.modelValue,
  (value) => {
    if (normalizeHex(text.value) !== normalizeHex(value)) {
      text.value = value.replace(/^#/, '');
    }
  },
);

const valid = computed(() => normalizeHex(text.value) !== null);
const swatch = computed(() => normalizeHex(props.modelValue) ?? '#000000');
const scale = computed(() => props.stops ?? colorScale(props.modelValue));

/**
 * @pre event comes from the hex text box.
 * @post text holds the typed text; when it is a valid hex, update:modelValue was emitted with it normalized.
 */
function onText(event: Event): void {
  text.value = (event.target as HTMLInputElement).value;
  const hex = normalizeHex(text.value);
  if (hex !== null) {
    emit('update:modelValue', hex);
  }
}

/**
 * @pre none.
 * @post An invalid text is replaced by the current value.
 */
function onBlur(): void {
  if (!valid.value) {
    text.value = props.modelValue.replace(/^#/, '');
  }
}

/**
 * @pre event comes from the native colour picker.
 * @post update:modelValue was emitted with the picked colour.
 */
function onPick(event: Event): void {
  const hex = normalizeHex((event.target as HTMLInputElement).value);
  if (hex !== null) {
    text.value = hex.slice(1);
    emit('update:modelValue', hex);
  }
}
</script>

<template>
  <div class="fl-brand-color" :class="{ 'fl-brand-color--error': error || !valid }">
    <div v-if="!hideLabel" class="fl-brand-color__head">
      <label class="fl-brand-color__label" :for="`${id}-hex`">{{ label }}</label>
      <ProvenanceBadge v-if="provenance" :of="provenance" />
    </div>
    <label v-else class="fl-ed-visually-hidden" :for="`${id}-hex`">{{ label }}</label>
    <div class="fl-brand-color__row">
      <input
        :id="`${id}-picker`"
        class="fl-brand-color__picker"
        type="color"
        :value="swatch"
        :disabled="disabled"
        :aria-label="`${label}: colour picker`"
        @input="onPick"
      />
      <span class="fl-brand-color__hash" aria-hidden="true">#</span>
      <input
        :id="`${id}-hex`"
        class="fl-brand-color__hex"
        type="text"
        inputmode="text"
        maxlength="7"
        spellcheck="false"
        autocomplete="off"
        :value="text"
        :disabled="disabled"
        :aria-invalid="error || !valid ? 'true' : undefined"
        :aria-describedby="error || !valid ? `${id}-err` : undefined"
        @input="onText"
        @blur="onBlur"
      />
      <ScaleChips v-if="chips" class="fl-brand-color__chips" :scale="scale" />
    </div>
    <p v-if="error || !valid" :id="`${id}-err`" class="fl-brand-color__error">{{ error ?? 'Use a 6-digit hex colour, e.g. 4000ff.' }}</p>
  </div>
</template>

<style scoped>
.fl-brand-color {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-color__head {
  display: flex;
  align-items: center;
  gap: 0.375rem;
}

.fl-brand-color__label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-color__row {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-width: 0;
}

.fl-brand-color__picker {
  flex: none;
  width: 2.125rem;
  height: var(--fl-ed-control-height);
  padding: 0.125rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  cursor: pointer;
}

.fl-brand-color__picker:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.fl-brand-color__hash {
  flex: none;
  font-family: var(--fl-ed-font-mono);
  color: var(--fl-ed-fg-muted);
}

.fl-brand-color__hex {
  flex: none;
  width: 5.5rem;
  height: var(--fl-ed-control-height);
  padding: 0 0.5rem;
  box-sizing: border-box;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.8125rem;
}

.fl-brand-color__hex:disabled {
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
}

.fl-brand-color--error .fl-brand-color__hex {
  border-color: var(--fl-ed-error);
}

.fl-brand-color__chips {
  flex: 1 1 auto;
}

.fl-brand-color__error {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-error);
}
</style>
