<script setup lang="ts">
import { computed, ref } from 'vue';
import { PANE_WIDTHS, type PaneId, useViewStore } from '../store/view';

const props = defineProps<{ pane: PaneId }>();
const view = useViewStore();

const STEP = 16;
const label = computed(() => (props.pane === 'tree' ? 'Resize the element tree' : 'Resize the settings panel'));
const controls = computed(() => (props.pane === 'tree' ? 'fl-ed-tree' : 'fl-ed-panel'));
// The tree sits left of its handle (dragging right widens it); the panel sits right of its handle.
const direction = computed(() => (props.pane === 'tree' ? 1 : -1));
const width = computed(() => view.panes[props.pane].width);
const limits = computed(() => PANE_WIDTHS[props.pane]);

const dragging = ref(false);
let startX = 0;
let startWidth = 0;

/**
 * @pre a primary-button pointerdown on the handle.
 * @post The drag starts: the pointer is captured and the start position and width are kept.
 */
function onPointerDown(event: PointerEvent): void {
  if (event.button !== 0) {
    return;
  }
  dragging.value = true;
  startX = event.clientX;
  startWidth = width.value;
  (event.currentTarget as Element | null)?.setPointerCapture?.(event.pointerId);
  event.preventDefault();
}

/**
 * @pre none.
 * @post While dragging, the pane width follows the pointer (clamped by the view store).
 */
function onPointerMove(event: PointerEvent): void {
  if (dragging.value) {
    view.setPaneWidth(props.pane, startWidth + direction.value * (event.clientX - startX));
  }
}

/**
 * @pre none.
 * @post The drag ends and the pointer is released.
 */
function onPointerUp(event: PointerEvent): void {
  if (dragging.value) {
    dragging.value = false;
    (event.currentTarget as Element | null)?.releasePointerCapture?.(event.pointerId);
  }
}

/**
 * @pre none.
 * @post Arrow keys move the handle by STEP px, Home/End jump to the narrowest/widest width, Enter
 *       collapses the pane (window-splitter pattern).
 */
function onKeydown(event: KeyboardEvent): void {
  const { min, max } = limits.value;
  let next: number | null = null;
  if (event.key === 'ArrowLeft') {
    next = width.value - STEP * direction.value;
  } else if (event.key === 'ArrowRight') {
    next = width.value + STEP * direction.value;
  } else if (event.key === 'Home') {
    next = min;
  } else if (event.key === 'End') {
    next = max;
  } else if (event.key === 'Enter') {
    view.togglePane(props.pane, true);
    event.preventDefault();
    return;
  }
  if (next !== null) {
    view.setPaneWidth(props.pane, next);
    event.preventDefault();
  }
}
</script>

<template>
  <div
    class="fl-ed-resizer"
    :class="{ 'fl-ed-resizer--active': dragging }"
    role="separator"
    tabindex="0"
    aria-orientation="vertical"
    :aria-label="label"
    :aria-controls="controls"
    :aria-valuenow="width"
    :aria-valuemin="limits.min"
    :aria-valuemax="limits.max"
    :data-pane="pane"
    @pointerdown="onPointerDown"
    @pointermove="onPointerMove"
    @pointerup="onPointerUp"
    @pointercancel="onPointerUp"
    @keydown="onKeydown"
  />
</template>

<style scoped>
.fl-ed-resizer {
  position: relative;
  flex: none;
  width: 5px;
  margin: 0 -2px;
  z-index: 2;
  cursor: col-resize;
  touch-action: none;
}

.fl-ed-resizer::after {
  content: '';
  position: absolute;
  inset: 0 2px;
  background: var(--fl-ed-border);
  transition: background-color 120ms;
}

.fl-ed-resizer:hover::after,
.fl-ed-resizer--active::after,
.fl-ed-resizer:focus-visible::after {
  inset: 0 1px;
  background: var(--fl-ed-accent);
}
</style>
