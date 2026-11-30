<script setup lang="ts">
/**
 * A choice among a few options in the editor's segmented look (panels/BreakpointTabs.vue): radios of one group, the
 * checked one raised; the arrows move between them as radios do. Each input carries data-<hook>="<value>".
 */
withDefaults(
  defineProps<{
    name: string;
    label: string;
    options: ReadonlyArray<{ value: string; label: string }>;
    modelValue: string | null;
    disabled?: boolean;
    hook?: string;
  }>(),
  { disabled: false, hook: 'choice' },
);
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();
</script>

<template>
  <fieldset class="fl-brand-seg" :disabled="disabled">
    <legend class="fl-ed-visually-hidden">{{ label }}</legend>
    <label v-for="option in options" :key="option.value" class="fl-brand-seg__option">
      <input
        class="fl-brand-seg__input"
        type="radio"
        :name="name"
        :value="option.value"
        :checked="modelValue === option.value"
        v-bind="{ [`data-${hook}`]: option.value }"
        @change="emit('update:modelValue', option.value)"
      />
      <span class="fl-brand-seg__label">{{ option.label }}</span>
    </label>
  </fieldset>
</template>

<style scoped>
.fl-brand-seg {
  display: inline-flex;
  flex: none;
  min-inline-size: 0;
  margin: 0;
  padding: 0.125rem;
  border: 0;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-muted);
}

.fl-brand-seg__option {
  position: relative;
  display: flex;
}

.fl-brand-seg__input {
  position: absolute;
  inset: 0;
  margin: 0;
  opacity: 0;
  cursor: pointer;
}

.fl-brand-seg__label {
  display: inline-flex;
  align-items: center;
  min-height: 1.5rem;
  padding: 0 0.625rem;
  border-radius: var(--fl-ed-radius-sm);
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  white-space: nowrap;
}

.fl-brand-seg__option:hover .fl-brand-seg__label {
  color: var(--fl-ed-fg);
}

.fl-brand-seg__input:checked + .fl-brand-seg__label {
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: var(--fl-ed-shadow-sm);
}

.fl-brand-seg__input:focus-visible + .fl-brand-seg__label {
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-brand-seg:disabled .fl-brand-seg__input {
  cursor: not-allowed;
}

.fl-brand-seg:disabled .fl-brand-seg__label {
  opacity: 0.6;
}
</style>
