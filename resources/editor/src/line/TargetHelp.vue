<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import './line.css';
import type { ProblemTarget } from './types';

/**
 * The help of «Fixed in» (docs/figma/ASSEMBLY-LINE.md §2): an information button that opens what each place means,
 * who fixes a problem there and how it reaches them, beside every «Fixed in» choice (a problem's, and a new
 * problem's). The help opens in the flow, a full-width row at the end of the row holding the button (its parent is
 * a wrapping flex row), so it fits a narrow panel. Escape, the button again or a click outside closes it; the focus
 * goes back to the button. It explains only the targets the site offers (`targets`). Pure display.
 */
const props = withDefaults(defineProps<{ targets?: ReadonlyArray<ProblemTarget> }>(), { targets: () => ['figma', 'preset', 'importer'] });
const id = `fl-ln-target-help-${useId()}`;
const open = ref(false);
const root = ref<HTMLElement | null>(null);
const button = ref<HTMLButtonElement | null>(null);

const PLACES: ReadonlyArray<{ readonly key: ProblemTarget; readonly label: string; readonly who: string; readonly how: string }> = [
  { key: 'figma', label: 'Figma', who: 'The designer fixes the design.', how: '«Send to Figma» posts it as a comment on the component.' },
  { key: 'preset', label: 'The preset editor', who: 'You fix it in the preset’s editor, without touching Figma.', how: 'Fix it there, then resolve it.' },
  { key: 'importer', label: 'The importer', who: 'Claude Code changes the importer, which translates something wrong.', how: '«Copy report» gives it the problems.' },
];

/** The places the site offers, in their order. */
const offered = computed(() => PLACES.filter((place) => props.targets.includes(place.key)));

/**
 * @pre none.
 * @post The help is closed; with focus, the button takes it back.
 */
function close(focus = false): void {
  open.value = false;
  if (focus) {
    void nextTick(() => button.value?.focus());
  }
}

/**
 * @pre event is a pointer down anywhere in the document.
 * @post A press outside the help closes it.
 */
function outside(event: PointerEvent): void {
  if (root.value !== null && !root.value.contains(event.target as Node)) {
    close();
  }
}

watch(open, (isOpen) => {
  if (isOpen) {
    document.addEventListener('pointerdown', outside);
  } else {
    document.removeEventListener('pointerdown', outside);
  }
});
onBeforeUnmount(() => document.removeEventListener('pointerdown', outside));
</script>

<template>
  <span ref="root" class="fl-ln-target-help" data-fl-target-help @keydown.esc.stop="close(true)">
    <button
      ref="button"
      type="button"
      class="fl-ln-target-help__button"
      :aria-expanded="open"
      :aria-controls="id"
      aria-label="What «Fixed in» means"
      title="What «Fixed in» means"
      data-action="target-help"
      @click="open = !open"
    >
      i
    </button>
    <span v-if="open" :id="id" class="fl-ln-target-help__panel" role="note" data-fl-target-help-panel>
      <span class="fl-ln-target-help__lead">Where the problem is fixed, and who fixes it:</span>
      <span v-for="place in offered" :key="place.key" class="fl-ln-target-help__row" :data-target="place.key">
        <strong>{{ place.label }}</strong>
        <span>{{ place.who }} {{ place.how }}</span>
      </span>
      <span class="fl-ln-target-help__lead">«Move» sends a problem to where it is really fixed.</span>
    </span>
  </span>
</template>

<style scoped>
/* The button and the help are the parent row's own items, so the help takes a row of its own at its end. */
.fl-ln-target-help {
  display: contents;
}

.fl-ln-target-help__button {
  display: inline-grid;
  place-items: center;
  width: 0.875rem;
  height: 0.875rem;
  padding: 0;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 50%;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.5625rem;
  font-weight: 700;
  font-style: italic;
  line-height: 1;
  cursor: pointer;
}

.fl-ln-target-help__button:hover,
.fl-ln-target-help__button[aria-expanded='true'] {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-ln-target-help__button:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-ln-target-help__panel {
  order: 99;
  flex: 1 1 100%;
  display: grid;
  gap: 0.5rem;
  box-sizing: border-box;
  max-width: 40rem;
  padding: 0.625rem 0.75rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg);
  font-size: 0.75rem;
  font-weight: 400;
  line-height: 1.4;
  text-align: left;
  white-space: normal;
}

.fl-ln-target-help__lead {
  color: var(--fl-ed-fg-muted);
}

.fl-ln-target-help__row {
  display: grid;
  gap: 0.125rem;
}
</style>
