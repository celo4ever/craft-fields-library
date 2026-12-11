<script setup lang="ts">
/**
 * A toggle button of a single-choice widget: `aria-pressed` for the scope's own value (Q33), a dimmed
 * outline for the inherited value (E40). The content slot draws the value (text, icon, preview).
 */
withDefaults(defineProps<{ pressed: boolean; inherited?: boolean; disabled: boolean; title?: string | null; label?: string | null; value: string; ring?: boolean }>(), {
  inherited: false,
  ring: false,
  title: null,
  label: null,
});
defineEmits<{ (event: 'pick'): void }>();
</script>

<template>
  <button
    type="button"
    class="fl-cb"
    :class="{ 'is-pressed': pressed, 'is-inherited': inherited, 'is-ring': ring }"
    :aria-pressed="pressed ? 'true' : 'false'"
    :aria-label="label ?? undefined"
    :title="title ?? undefined"
    :disabled="disabled"
    :data-value="value"
    @click="$emit('pick')"
  >
    <slot />
  </button>
</template>

<style scoped>
.fl-cb {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  min-width: 28px;
  min-height: 28px;
  padding: 2px 8px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 12px;
  line-height: 1.2;
  cursor: pointer;
}

.fl-cb:hover:not(:disabled, .is-pressed) {
  background: var(--fl-ed-bg-subtle);
}

.fl-cb.is-pressed {
  border-color: var(--fl-ed-accent);
  background: var(--fl-ed-accent);
  color: var(--fl-ed-bg);
}

.fl-cb.is-ring.is-pressed {
  border-color: var(--fl-ed-accent);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: 0 0 0 2px var(--fl-ed-accent);
}

.fl-cb.is-inherited {
  border-style: dashed;
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-fg-muted);
  opacity: 0.75;
}

.fl-cb:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-cb:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}
</style>
