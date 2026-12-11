<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { ZOOM_STEPS, steppedZoom } from './viewport';
import { useViewStore, ZOOM_MAX, ZOOM_MIN } from '../store/view';
import SelectMenu from '../presets/ui/SelectMenu.vue';

/**
 * The preview toolbar: the viewport readout (the breakpoint tabs live with the tree, B), the hand tool and
 * zoom (E65, P7), the repeat count (E68, N13), the canvas tone of a style specimen (P7), annotations
 * (E69), the spacing overlay (E70), the source view (E73) and "open in new window" (E74). The preview
 * states have no buttons: they follow the selection (P7). Everything here is view state: none of it
 * touches the edited preset or makes it dirty (Q15b), so it stays usable when the preset is read-only.
 */
const props = defineProps<{
  /** The zoom percentage 'fit' currently stands for. */
  fitPercent: number;
  /** The zoom percentage in effect. */
  percent: number;
  /** A server render is on its way. */
  pending: boolean;
  /** The preview shows a style specimen on the canvas (P7). */
  specimen?: boolean;
}>();

const emit = defineEmits<{
  (event: 'open-window'): void;
}>();

const view = useViewStore();

const zoomValue = computed<string>(() => (view.zoom === 'fit' ? 'fit' : String(view.zoom)));
const zoomOptions = computed<ReadonlyArray<number>>(() => {
  const current = view.zoom === 'fit' ? null : view.zoom;
  return current === null || ZOOM_STEPS.includes(current) ? ZOOM_STEPS : [...ZOOM_STEPS, current].sort((a, b) => a - b);
});

/**
 * @pre value is 'fit' or a percentage.
 * @post The view zoom is value.
 */
function onZoomSelect(value: string): void {
  view.setZoom(value === 'fit' ? 'fit' : Number(value));
}

/**
 * @pre none.
 * @post The view zoom is the next zoom step in direction from the current percentage.
 */
function stepZoom(direction: 1 | -1): void {
  view.setZoom(steppedZoom(props.percent, direction));
}

const repeatDraft = ref<string>(view.effectiveRepeat === null ? '' : String(view.effectiveRepeat));
watch(
  () => view.effectiveRepeat,
  (value) => {
    repeatDraft.value = value === null ? '' : String(value);
  },
);

/**
 * @pre none.
 * @post A valid whole number in the draft becomes the repeat count (clamped by the view store); an empty
 *       or invalid draft is reset to the current count.
 */
function commitRepeat(): void {
  const parsed = Number.parseInt(repeatDraft.value, 10);
  if (Number.isFinite(parsed)) {
    view.setRepeat(parsed);
  }
  repeatDraft.value = view.effectiveRepeat === null ? '' : String(view.effectiveRepeat);
}

/**
 * @pre none.
 * @post While typing, a value inside the bounds is committed at once (the field keeps focus and its text).
 */
function onRepeatInput(value: string): void {
  repeatDraft.value = value;
  const def = view.repeatDef;
  const parsed = Number(value);
  if (def !== null && value.trim() !== '' && Number.isInteger(parsed) && parsed >= def.min && parsed <= def.max) {
    view.setRepeat(parsed);
  }
}

const tabLabel = computed<string>(() => view.tab?.label ?? view.breakpoint);
</script>

<template>
  <div class="fl-pv-bar" role="group" aria-label="Preview tools">
    <div class="fl-pv-bar__group">
      <span class="fl-pv-bar__viewport" data-fl-viewport>
        <span class="fl-pv-bar__bp">{{ tabLabel }}</span>
        <span class="fl-pv-bar__width">{{ view.previewWidth }} px</span>
      </span>
      <span v-if="pending" class="fl-pv-bar__pending" role="status">Updating…</span>
    </div>

    <div class="fl-pv-bar__group">
      <button
        type="button"
        class="fl-pv-btn fl-pv-btn--icon"
        :aria-pressed="view.hand ? 'true' : 'false'"
        aria-label="Hand tool"
        title="Hand tool (H): drag to move the preview. Or hold Space, or drag with the middle button."
        data-action="hand"
        @click="view.setHand(!view.hand)"
      >
        <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true">
          <path
            d="M5.5 8.5V3.25a1 1 0 0 1 2 0V7.5m0-.5V2.5a1 1 0 0 1 2 0V7m0-.25V3.5a1 1 0 0 1 2 0v5.25c0 3-1.75 4.75-4.25 4.75-1.6 0-2.6-.7-3.4-1.9L2.3 8.7a1 1 0 0 1 1.6-1.2l1.6 1.9"
            fill="none"
            stroke="currentColor"
            stroke-width="1.3"
            stroke-linecap="round"
            stroke-linejoin="round"
          />
        </svg>
      </button>
      <button type="button" class="fl-pv-btn fl-pv-btn--icon" aria-label="Zoom out" title="Zoom out" :disabled="percent <= ZOOM_MIN" data-action="zoom-out" @click="stepZoom(-1)">
        <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M3 8h10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" /></svg>
      </button>
      <span id="fl-pv-zoom-label" class="fl-ed-visually-hidden">Zoom</span>
      <SelectMenu
        id="fl-pv-zoom"
        compact
        :model-value="zoomValue"
        :options="[{ value: 'fit', label: `Fit (${fitPercent}%)` }, ...zoomOptions.map((step) => ({ value: String(step), label: `${step}%` }))]"
        labelledby="fl-pv-zoom-label"
        data-control="zoom"
        @update:model-value="onZoomSelect($event ?? 'fit')"
      />
      <button type="button" class="fl-pv-btn fl-pv-btn--icon" aria-label="Zoom in" title="Zoom in" :disabled="percent >= ZOOM_MAX" data-action="zoom-in" @click="stepZoom(1)">
        <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><path d="M3 8h10M8 3v10" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" /></svg>
      </button>
    </div>

    <div v-if="view.repeatDef !== null" class="fl-pv-bar__group">
      <label class="fl-pv-bar__label" for="fl-pv-repeat">Items</label>
      <input
        id="fl-pv-repeat"
        class="fl-pv-number"
        type="number"
        inputmode="numeric"
        :min="view.repeatDef.min"
        :max="view.repeatDef.max"
        step="1"
        :value="repeatDraft"
        data-control="repeat"
        @input="onRepeatInput(($event.target as HTMLInputElement).value)"
        @change="commitRepeat"
        @blur="commitRepeat"
        @keydown.enter.prevent="commitRepeat"
      />
    </div>

    <div v-if="props.specimen" class="fl-pv-bar__group" role="group" aria-label="Canvas">
      <button
        v-for="tone in (['light', 'dark'] as const)"
        :key="tone"
        type="button"
        class="fl-pv-btn fl-pv-btn--icon"
        :aria-pressed="view.canvasTone === tone ? 'true' : 'false'"
        :aria-label="tone === 'light' ? 'Light canvas' : 'Dark canvas'"
        :title="tone === 'light' ? 'Light canvas' : 'Dark canvas'"
        :data-canvas-tone="tone"
        @click="view.setCanvasTone(tone)"
      >
        <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true">
          <circle cx="8" cy="8" r="5.5" fill="none" stroke="currentColor" stroke-width="1.4" />
          <path v-if="tone === 'dark'" d="M8 2.5a5.5 5.5 0 0 1 0 11Z" fill="currentColor" />
        </svg>
      </button>
    </div>

    <div class="fl-pv-bar__group fl-pv-bar__group--end">
      <button
        type="button"
        class="fl-pv-btn"
        :aria-pressed="view.annotations ? 'true' : 'false'"
        title="Outline and label every element"
        data-action="annotations"
        @click="view.setAnnotations(!view.annotations)"
      >
        Outlines
      </button>
      <button
        type="button"
        class="fl-pv-btn"
        :aria-pressed="view.spacing ? 'true' : 'false'"
        title="Show the margin and padding of the hovered or selected element"
        data-action="spacing"
        @click="view.setSpacing(!view.spacing)"
      >
        Spacing
      </button>
      <button
        type="button"
        class="fl-pv-btn"
        :aria-pressed="view.sourceView ? 'true' : 'false'"
        title="Show the HTML of the last render"
        data-action="source"
        @click="view.setSourceView(!view.sourceView)"
      >
        &lt;/&gt;
        <span class="fl-ed-visually-hidden">HTML source</span>
      </button>
      <button type="button" class="fl-pv-btn fl-pv-btn--icon" aria-label="Open in a new window" title="Open in a new window" data-action="open-window" @click="emit('open-window')">
        <svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true">
          <path d="M9 2.5h4.5V7M13.5 2.5 7.5 8.5M12 9.5V13a.5.5 0 0 1-.5.5h-8A.5.5 0 0 1 3 13V5a.5.5 0 0 1 .5-.5H7" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
      </button>
    </div>
  </div>
</template>

<style scoped>
.fl-pv-bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem 0.75rem;
  padding: 0.375rem 0.625rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg);
}

.fl-pv-bar__group {
  display: flex;
  align-items: center;
  gap: 0.25rem;
}

.fl-pv-bar__group--end {
  margin-left: auto;
}

.fl-pv-bar__viewport {
  display: inline-flex;
  align-items: baseline;
  gap: 0.375rem;
  white-space: nowrap;
}

.fl-pv-bar__bp {
  font-weight: 600;
}

.fl-pv-bar__width,
.fl-pv-bar__pending,
.fl-pv-bar__label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-pv-bar__pending {
  font-style: italic;
}

.fl-pv-btn,
.fl-pv-number {
  box-sizing: border-box;
  min-height: 1.75rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.75rem;
}

.fl-pv-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.25rem;
  padding: 0 0.5rem;
  cursor: pointer;
  white-space: nowrap;
}

.fl-pv-btn--icon {
  width: 1.75rem;
  padding: 0;
}

.fl-pv-btn:hover:not(:disabled, [aria-pressed='true']) {
  background: var(--fl-ed-bg-muted);
}

.fl-pv-btn[aria-pressed='true'] {
  border-color: var(--fl-ed-accent);
  background: var(--fl-ed-accent);
  color: var(--fl-ed-bg);
}

.fl-pv-btn:disabled {
  opacity: 0.45;
  cursor: default;
}


.fl-pv-number {
  width: 3.75rem;
  padding: 0 0.375rem;
}
</style>
