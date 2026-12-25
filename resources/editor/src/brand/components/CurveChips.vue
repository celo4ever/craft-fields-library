<script setup lang="ts">
import { CURVE_PRESETS, sameCurve } from '../motionTab';

/**
 * The curves a curve field offers by name (docs/specs/MOTION-SYSTEM.md §8): a radio group of chips above the field,
 * the one the value matches checked; a chip picks its curve, which the field then shows, and a curve typed by hand
 * checks none.
 */
defineProps<{ value: unknown; label: string; disabled?: boolean }>();
const emit = defineEmits<{ pick: [curve: string] }>();
</script>

<template>
  <div class="fl-curve-chips" role="radiogroup" :aria-label="`${label}: a named curve`" data-curve-chips>
    <button
      v-for="preset in CURVE_PRESETS"
      :key="preset.curve"
      type="button"
      role="radio"
      class="fl-curve-chips__chip"
      :aria-checked="sameCurve(value, preset.curve) ? 'true' : 'false'"
      :disabled="disabled"
      :title="preset.curve"
      :data-curve="preset.label"
      @click="emit('pick', preset.curve)"
    >
      {{ preset.label }}
    </button>
  </div>
</template>

<style scoped>
.fl-curve-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
}

.fl-curve-chips__chip {
  padding: 0.1875rem 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.6875rem;
  line-height: 1.3;
  cursor: pointer;
}

.fl-curve-chips__chip:hover:not(:disabled) {
  border-color: var(--fl-ed-fg);
}

.fl-curve-chips__chip[aria-checked='true'] {
  border-color: var(--fl-ed-fg);
  background: var(--fl-ed-fg);
  color: var(--fl-ed-bg);
}

.fl-curve-chips__chip:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-curve-chips__chip:disabled {
  cursor: default;
}

.fl-curve-chips__chip:disabled:not([aria-checked='true']) {
  opacity: 0.55;
}
</style>
