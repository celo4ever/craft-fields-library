<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, useId } from 'vue';
import './controls.css';

/**
 * A disclosure button with a non-modal popover panel (WAI-ARIA disclosure pattern): the trigger has
 * `aria-expanded` and `aria-controls`; opening focuses the panel's first field, or the panel itself when it holds
 * none enabled (read-only), so focus is always inside and Escape reaches it: Safari never focuses the trigger a click
 * presses. Escape closes and returns focus to the trigger, and a press outside closes it. Emits `open` each time it
 * opens.
 */
const props = withDefaults(defineProps<{ label: string; title?: string; panelLabel?: string; align?: 'start' | 'end' }>(), { align: 'end' });
const emit = defineEmits<{ open: [] }>();
defineSlots<{ trigger?: () => unknown; default?: (scope: { close: () => void }) => unknown }>();

const expanded = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const panelId = `fl-pl-popover-${useId()}`;

/**
 * @pre none.
 * @post The panel is open, its first focusable element focused, else the panel itself; `open` emitted.
 */
async function show(): Promise<void> {
  expanded.value = true;
  document.addEventListener('mousedown', onOutside, true);
  emit('open');
  await nextTick();
  (panel.value?.querySelector<HTMLElement>('[data-autofocus], input:not([disabled]), textarea:not([disabled]), select:not([disabled]), button:not([disabled])') ?? panel.value)?.focus();
}

/**
 * @pre none.
 * @post The panel is closed; focus returns to the trigger when refocus.
 */
function close(refocus = true): void {
  expanded.value = false;
  document.removeEventListener('mousedown', onOutside, true);
  if (refocus) {
    trigger.value?.focus();
  }
}

/**
 * @pre a mousedown while open.
 * @post Closes the panel when the press is outside the component.
 */
function onOutside(event: MouseEvent): void {
  if (root.value !== null && event.target instanceof Node && root.value.contains(event.target)) {
    return;
  }
  close(false);
}

/**
 * @pre a keydown inside the component.
 * @post Escape closes the open panel and refocuses the trigger.
 */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && expanded.value) {
    event.preventDefault();
    event.stopPropagation();
    close();
  }
}

onBeforeUnmount(() => document.removeEventListener('mousedown', onOutside, true));

defineExpose({ close, show });
</script>

<template>
  <div ref="root" class="fl-pl-popover" @keydown="onKeydown">
    <button
      ref="trigger"
      type="button"
      class="fl-pl-btn fl-pl-btn--small fl-pl-popover__trigger"
      :aria-expanded="expanded"
      :aria-controls="panelId"
      :title="props.title ?? label"
      @click="expanded ? close() : show()"
    >
      <slot name="trigger">{{ label }}</slot>
    </button>
    <div
      v-show="expanded"
      :id="panelId"
      ref="panel"
      class="fl-pl-popover__panel"
      :class="`fl-pl-popover__panel--${align}`"
      role="group"
      :aria-label="panelLabel ?? label"
      tabindex="-1"
    >
      <slot :close="close" />
    </div>
  </div>
</template>

<style scoped>
.fl-pl-popover {
  position: relative;
}

.fl-pl-popover__panel {
  position: absolute;
  top: calc(100% + 0.375rem);
  z-index: 30;
  box-sizing: border-box;
  width: 22rem;
  max-width: calc(100vw - 2rem);
  padding: 0.875rem 1rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: var(--fl-ed-shadow);
  text-align: left;
}
/* The panel takes focus only when it holds nothing to focus; a pointer opened it, so it shows no ring. */
.fl-pl-popover__panel:focus:not(:focus-visible) {
  outline: none;
}

.fl-pl-popover__panel--end {
  right: 0;
}

.fl-pl-popover__panel--start {
  left: 0;
}
</style>
