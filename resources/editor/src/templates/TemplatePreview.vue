<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import type { ApiMessage } from '../types/api';

/**
 * A template's whole page (docs/specs/PAGE-TEMPLATES.md §4.2): the document the preview answers for the draft, in an iframe
 * at a desktop, tablet or phone width, scaled to fit the column, its scroll kept when a new document replaces it. The
 * draft's errors show instead while it does not validate.
 */
const props = defineProps<{ html: string | null; errors: ReadonlyArray<ApiMessage>; loading: boolean }>();

const DEVICES = [
  { key: 'desktop', label: 'Desktop', width: 1280 },
  { key: 'tablet', label: 'Tablet', width: 768 },
  { key: 'phone', label: 'Phone', width: 390 },
] as const;

const device = ref<(typeof DEVICES)[number]['key']>('desktop');
const stage = ref<HTMLElement | null>(null);
const frame = ref<HTMLIFrameElement | null>(null);
const size = ref({ width: 0, height: 0 });
const width = computed(() => DEVICES.find((d) => d.key === device.value)?.width ?? 1280);
const scale = computed(() => (size.value.width > 0 ? Math.min(1, size.value.width / width.value) : 1));
let scroll = 0;
let observer: ResizeObserver | null = null;

/**
 * @pre the frame's document has loaded.
 * @post It is scrolled where the document it replaced was.
 */
function restoreScroll(): void {
  frame.value?.contentWindow?.scrollTo(0, scroll);
}

watch(
  () => props.html,
  () => {
    scroll = frame.value?.contentWindow?.scrollY ?? scroll;
  },
  { flush: 'pre' },
);

onMounted(() => {
  if (stage.value !== null && typeof ResizeObserver !== 'undefined') {
    observer = new ResizeObserver(([entry]) => {
      size.value = { width: entry?.contentRect.width ?? 0, height: entry?.contentRect.height ?? 0 };
    });
    observer.observe(stage.value);
  }
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
  <section class="fl-tp" aria-label="Preview" data-fl-template-preview>
    <div class="fl-tp__bar">
      <div class="fl-tp__devices" role="group" aria-label="Preview width">
        <button
          v-for="d in DEVICES"
          :key="d.key"
          type="button"
          class="fl-pl-btn fl-pl-btn--small"
          :aria-pressed="device === d.key ? 'true' : 'false'"
          :data-device="d.key"
          @click="device = d.key"
        >
          {{ d.label }} <span class="fl-tp__px">{{ d.width }}</span>
        </button>
      </div>
      <span class="fl-pl-hint" aria-live="polite">{{ loading ? 'Updating…' : '' }}</span>
    </div>
    <ul v-if="errors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert" data-fl-preview-errors>
      <li v-for="(error, i) in errors" :key="i">{{ error.message }}</li>
    </ul>
    <div ref="stage" class="fl-tp__stage">
      <iframe
        v-if="html !== null"
        ref="frame"
        class="fl-tp__frame"
        title="The template's page"
        :srcdoc="html"
        :style="{ width: `${width}px`, height: `${scale > 0 ? size.height / scale : size.height}px`, transform: `scale(${scale})` }"
        @load="restoreScroll"
      ></iframe>
    </div>
  </section>
</template>

<style scoped>
.fl-tp {
  display: flex;
  flex-direction: column;
  min-width: 0;
  gap: 0.5rem;
}

.fl-tp__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
}

.fl-tp__devices {
  display: inline-flex;
  gap: 0.25rem;
}

.fl-tp__devices [aria-pressed='true'] {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent-fg);
  background: color-mix(in srgb, var(--fl-ed-accent) 8%, var(--fl-ed-bg));
}

.fl-tp__px {
  color: var(--fl-ed-fg-muted);
  font-variant-numeric: tabular-nums;
}

.fl-tp__stage {
  position: relative;
  overflow: hidden;
  height: calc(100vh - 13rem);
  min-height: 24rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-canvas);
  box-shadow: var(--fl-ed-shadow-page);
}

.fl-tp__frame {
  display: block;
  margin-inline: auto;
  border: 0;
  background: var(--fl-ed-bg);
  transform-origin: top left;
}
</style>
