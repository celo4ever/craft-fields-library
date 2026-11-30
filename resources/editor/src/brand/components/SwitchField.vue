<script setup lang="ts">
/**
 * A labelled on/off switch (role="switch", aria-checked), the v2 twin of Craft's lightswitch.
 */
defineProps<{ id: string; label: string; modelValue: boolean; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();
</script>

<template>
  <div class="fl-brand-switch">
    <button
      :id="id"
      type="button"
      role="switch"
      class="fl-brand-switch__control"
      :class="{ 'fl-brand-switch__control--on': modelValue }"
      :aria-checked="modelValue ? 'true' : 'false'"
      :aria-labelledby="`${id}-label`"
      :disabled="disabled"
      @click="emit('update:modelValue', !modelValue)"
    >
      <span class="fl-brand-switch__handle" aria-hidden="true"></span>
    </button>
    <span :id="`${id}-label`" class="fl-brand-switch__label" @click="!disabled && emit('update:modelValue', !modelValue)">{{ label }}</span>
  </div>
</template>

<style scoped>
.fl-brand-switch {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.fl-brand-switch__control {
  position: relative;
  flex: none;
  width: 2.125rem;
  height: 1.25rem;
  padding: 0;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  background: var(--fl-ed-bg-muted);
  cursor: pointer;
  transition: background-color 120ms ease;
}

.fl-brand-switch__control--on {
  border-color: var(--fl-ed-success);
  background: var(--fl-ed-success);
}

.fl-brand-switch__control:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.fl-brand-switch__handle {
  position: absolute;
  top: 50%;
  left: 0.125rem;
  width: 0.875rem;
  height: 0.875rem;
  border-radius: 50%;
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow-knob);
  transform: translateY(-50%);
  transition: left 120ms ease;
}

.fl-brand-switch__control--on .fl-brand-switch__handle {
  left: calc(100% - 1rem);
}

.fl-brand-switch__label {
  font-size: 0.8125rem;
  font-weight: 600;
  cursor: default;
}

@media (prefers-reduced-motion: reduce) {
  .fl-brand-switch__control,
  .fl-brand-switch__handle {
    transition: none;
  }
}
</style>
