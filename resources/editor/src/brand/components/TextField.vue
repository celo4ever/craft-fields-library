<script setup lang="ts">
import ProvenanceBadge from './ProvenanceBadge.vue';

/**
 * A labelled text or number input: emits every edit, shows help text and a server error under it, and the badge of
 * the token it edits (`provenance`, a provenance key) beside its label; `hideLabel` keeps the label for assistive
 * technology only (a table row whose column names it).
 */
withDefaults(
  defineProps<{
    id: string;
    label: string;
    modelValue: string | number;
    type?: 'text' | 'number' | 'url';
    help?: string;
    error?: string | null;
    disabled?: boolean;
    placeholder?: string;
    min?: number;
    max?: number;
    step?: number;
    compact?: boolean;
    provenance?: string;
    hideLabel?: boolean;
  }>(),
  { type: 'text', help: '', error: null, disabled: false, placeholder: '', min: undefined, max: undefined, step: undefined, compact: false, provenance: undefined, hideLabel: false },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

/**
 * @pre event comes from the input.
 * @post update:modelValue was emitted with the input's text.
 */
function onInput(event: Event): void {
  emit('update:modelValue', (event.target as HTMLInputElement).value);
}
</script>

<template>
  <div class="fl-brand-field" :class="{ 'fl-brand-field--compact': compact, 'fl-brand-field--error': error }">
    <div v-if="!hideLabel" class="fl-brand-field__head">
      <label class="fl-brand-field__label" :for="id">{{ label }}</label>
      <ProvenanceBadge v-if="provenance" :of="provenance" />
    </div>
    <label v-else class="fl-ed-visually-hidden" :for="id">{{ label }}</label>
    <input
      :id="id"
      class="fl-brand-field__input"
      :type="type"
      :value="modelValue"
      :disabled="disabled"
      :placeholder="placeholder"
      :min="min"
      :max="max"
      :step="step"
      :aria-invalid="error ? 'true' : undefined"
      :aria-describedby="error || help ? `${id}-desc` : undefined"
      @input="onInput"
    />
    <p v-if="error || help" :id="`${id}-desc`" class="fl-brand-field__desc" :class="{ 'fl-brand-field__desc--error': error }">{{ error ?? help }}</p>
  </div>
</template>

<style scoped>
.fl-brand-field {
  display: grid;
  gap: 0.25rem;
  min-width: 0;
}

.fl-brand-field__head {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-width: 0;
}

.fl-brand-field__label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-field--compact .fl-brand-field__label {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  font-weight: 400;
}

.fl-brand-field__input {
  width: 100%;
  min-width: 0;
  box-sizing: border-box;
  height: var(--fl-ed-control-height);
  padding: 0 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
}

.fl-brand-field--compact .fl-brand-field__input {
  height: 1.875rem;
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

.fl-brand-field__input:disabled {
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
  cursor: not-allowed;
}

.fl-brand-field--error .fl-brand-field__input {
  border-color: var(--fl-ed-error);
}

.fl-brand-field__desc {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-field__desc--error {
  color: var(--fl-ed-error);
}
</style>
