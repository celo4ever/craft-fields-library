<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';

/**
 * A modal dialog (WAI-ARIA dialog pattern): `role="dialog"` (or `alertdialog`), `aria-modal`, labelled by
 * its title and described by `describedBy` when given; on open the first field (or `[data-autofocus]`)
 * takes focus, Tab stays inside, Escape and the backdrop close it (not while busy), and focus returns to the
 * element that had it. The content stays inside the app root, so the --fl-ed-* tokens apply. Every page
 * uses it: the presets listing's dialogs and the editor's conflict dialog.
 */
const props = withDefaults(
  defineProps<{
    open: boolean;
    title: string;
    role?: 'dialog' | 'alertdialog';
    wide?: boolean;
    busy?: boolean;
    /** The id of the element that describes the dialog (an alertdialog's message), or null. */
    describedBy?: string | null;
  }>(),
  { role: 'dialog', wide: false, busy: false, describedBy: null },
);

const emit = defineEmits<{ close: [] }>();

defineSlots<{ default?: () => unknown; footer?: () => unknown }>();

const titleId = `fl-pl-dialog-${useId()}`;
const panel = ref<HTMLElement | null>(null);
let restore: HTMLElement | null = null;

const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

/**
 * @pre the panel is rendered.
 * @post Returns the focusable elements inside the panel, in DOM order.
 */
function focusables(): HTMLElement[] {
  return panel.value === null ? [] : [...panel.value.querySelectorAll<HTMLElement>(FOCUSABLE)];
}

watch(
  () => props.open,
  async (open) => {
    if (open) {
      restore = document.activeElement instanceof HTMLElement ? document.activeElement : null;
      await nextTick();
      const target = panel.value?.querySelector<HTMLElement>('[data-autofocus]') ?? focusables().find((el) => el.tagName !== 'A') ?? panel.value;
      target?.focus();
    } else if (restore !== null) {
      const back = restore;
      restore = null;
      await nextTick();
      if (back.isConnected) {
        back.focus();
      }
    }
  },
  { immediate: true },
);

onBeforeUnmount(() => {
  if (restore?.isConnected) {
    restore.focus();
  }
});

/**
 * @pre a keydown inside the panel.
 * @post Escape closes the dialog (unless busy); Tab and Shift+Tab move the focus to the next or previous focusable
 *       element, wrapping around. The trap moves it on every press: Safari's Tab skips links and buttons by default,
 *       so a press left to the browser between the ends could leave the dialog.
 */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    event.stopPropagation();
    if (!props.busy) {
      emit('close');
    }
    return;
  }
  if (event.key !== 'Tab') {
    return;
  }
  event.preventDefault();
  const items = focusables();
  if (items.length === 0) {
    return;
  }
  const at = items.indexOf(document.activeElement as HTMLElement);
  const next = event.shiftKey ? (at <= 0 ? items.length - 1 : at - 1) : (at === -1 || at === items.length - 1 ? 0 : at + 1);
  items[next]!.focus();
}
</script>

<template>
  <div v-if="open" class="fl-pl-modal" data-fl-modal @mousedown.self="!busy && emit('close')">
    <div
      ref="panel"
      class="fl-pl-modal__panel"
      :class="{ 'fl-pl-modal__panel--wide': wide }"
      :role="role"
      aria-modal="true"
      :aria-labelledby="titleId"
      :aria-describedby="describedBy ?? undefined"
      :aria-busy="busy"
      tabindex="-1"
      @keydown="onKeydown"
    >
      <header class="fl-pl-modal__header">
        <h2 :id="titleId" class="fl-pl-modal__title">{{ title }}</h2>
        <button type="button" class="fl-pl-modal__close" :disabled="busy" aria-label="Close" data-action="close-dialog" @click="emit('close')">
          <svg viewBox="0 0 20 20" width="16" height="16" aria-hidden="true"><path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" /></svg>
        </button>
      </header>
      <div class="fl-pl-modal__body">
        <slot />
      </div>
      <footer v-if="$slots.footer" class="fl-pl-modal__footer">
        <slot name="footer" />
      </footer>
    </div>
  </div>
</template>

<style scoped>
.fl-pl-modal {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: grid;
  place-items: center;
  padding: 1.5rem;
  background: var(--fl-ed-backdrop);
}

.fl-pl-modal__panel {
  display: flex;
  flex-direction: column;
  width: min(32rem, 100%);
  max-height: calc(100vh - 3rem);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: var(--fl-ed-shadow);
  outline: none;
}

.fl-pl-modal__panel--wide {
  width: min(52rem, 100%);
}

.fl-pl-modal__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.875rem 1.125rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-pl-modal__title {
  margin: 0;
  font-size: 1rem;
  font-weight: 600;
}

.fl-pl-modal__close {
  display: inline-grid;
  place-items: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-pl-modal__close:hover {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
}

.fl-pl-modal__body {
  overflow: auto;
  padding: 1rem 1.125rem;
}

.fl-pl-modal__footer {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 0.5rem;
  padding: 0.75rem 1.125rem;
  border-top: 1px solid var(--fl-ed-border);
}
</style>
