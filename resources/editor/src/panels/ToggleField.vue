<script setup lang="ts">
/**
 * A manifest toggle (E50): an on/off switch with its label. It emits the new state; the panel runs the
 * `setToggle` command.
 */
defineProps<{ name: string; label: string; on: boolean; disabled: boolean }>();
const emit = defineEmits<{ (event: 'change', on: boolean): void }>();
</script>

<template>
  <button
    type="button"
    class="fl-switch"
    role="switch"
    :aria-checked="on"
    :disabled="disabled"
    :data-toggle="name"
    @click="emit('change', !on)"
  >
    <span class="fl-switch__track" aria-hidden="true"><span class="fl-switch__thumb" /></span>
    <span class="fl-switch__label">{{ label }}</span>
  </button>
</template>

<style scoped>
.fl-switch {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.125rem 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.fl-switch:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.fl-switch__track {
  position: relative;
  flex: none;
  width: 1.875rem;
  height: 1.0625rem;
  border-radius: 999px;
  background: var(--fl-ed-border-strong);
  transition: background-color 0.15s;
}

.fl-switch__thumb {
  position: absolute;
  top: 0.125rem;
  left: 0.125rem;
  width: 0.8125rem;
  height: 0.8125rem;
  border-radius: 50%;
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow-knob);
  transition: transform 0.15s;
}

.fl-switch[aria-checked='true'] .fl-switch__track {
  background: var(--fl-ed-accent);
}

.fl-switch[aria-checked='true'] .fl-switch__thumb {
  transform: translateX(0.8125rem);
}

.fl-switch__label {
  font-size: 0.8125rem;
}
</style>
