<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * A preset thumbnail: the `GET preview/<uid>` document in an iframe, loaded only once the box is near the
 * viewport (E88, E94). The presets listing, the PresetField picker and the editor's style picker all use it.
 * - `page` mode renders the frame at frameWidth × frameHeight CSS pixels and scales it down to the box
 *   width: `width` px when the caller fixes it (the style picker's rows), else the box's own width, which a
 *   ResizeObserver follows; the frame is 1280×720 unless the caller sets it.
 * - `element` mode shows the frame unscaled in a small box, for single-node styles (button and link
 *   styles, E89), whose markup sits at the top left of the document; the caller asks the frame for its
 *   transparent, padded page (`transparent=1`, E75).
 * The iframe is decorative: hidden from assistive technology, out of the tab order and click-through, so
 * the surrounding card's link takes the click.
 */
const props = withDefaults(defineProps<{ src: string; label: string; mode?: 'page' | 'element'; frameWidth?: number; frameHeight?: number; width?: number | null }>(), {
  mode: 'page',
  frameWidth: 1280,
  frameHeight: 720,
  width: null,
});

const box = ref<HTMLElement | null>(null);
const visible = ref(false);
const loaded = ref(false);
const measured = ref(0);
let resize: ResizeObserver | null = null;
let intersect: IntersectionObserver | null = null;

const boxWidth = computed(() => props.width ?? measured.value);
const scale = computed(() => (boxWidth.value > 0 ? boxWidth.value / props.frameWidth : 0));
const frameStyle = computed(() =>
  props.mode === 'page'
    ? { width: `${props.frameWidth}px`, height: `${props.frameHeight}px`, transform: `scale(${scale.value})` }
    : { width: '100%', height: '100%' },
);

onMounted(() => {
  const el = box.value;
  if (el === null) {
    return;
  }
  measured.value = el.clientWidth;
  if (typeof ResizeObserver !== 'undefined') {
    resize = new ResizeObserver((entries) => {
      measured.value = entries[0]?.contentRect.width ?? el.clientWidth;
    });
    resize.observe(el);
  }
  if (typeof IntersectionObserver === 'undefined') {
    visible.value = true;
    return;
  }
  intersect = new IntersectionObserver(
    (entries) => {
      if (entries.some((entry) => entry.isIntersecting)) {
        visible.value = true;
        intersect?.disconnect();
        intersect = null;
      }
    },
    { rootMargin: '200px' },
  );
  intersect.observe(el);
});

onBeforeUnmount(() => {
  resize?.disconnect();
  intersect?.disconnect();
});
</script>

<template>
  <div
    ref="box"
    class="fl-pl-thumb"
    :class="[`fl-pl-thumb--${mode}`, { 'fl-pl-thumb--loaded': loaded }]"
    :style="mode === 'page' ? { aspectRatio: `${frameWidth} / ${frameHeight}`, ...(width === null ? {} : { width: `${width}px` }) } : undefined"
    data-fl-thumb
  >
    <iframe
      v-if="visible"
      class="fl-pl-thumb__frame"
      :src="src"
      :title="label"
      :style="frameStyle"
      loading="lazy"
      tabindex="-1"
      aria-hidden="true"
      @load="loaded = true"
    />
  </div>
</template>

<style scoped>
.fl-pl-thumb {
  position: relative;
  overflow: hidden;
  background: var(--fl-ed-canvas);
}

.fl-pl-thumb--page {
  width: 100%;
}

.fl-pl-thumb--element {
  box-sizing: border-box;
  width: 13.5rem;
  height: 4.5rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-subtle);
}

.fl-pl-thumb__frame {
  display: block;
  border: 0;
  pointer-events: none;
  opacity: 0;
  transition: opacity 0.2s ease;
}

.fl-pl-thumb--page .fl-pl-thumb__frame {
  position: absolute;
  top: 0;
  left: 0;
  transform-origin: 0 0;
}

.fl-pl-thumb--loaded .fl-pl-thumb__frame {
  opacity: 1;
}

@media (prefers-reduced-motion: reduce) {
  .fl-pl-thumb__frame {
    transition: none;
  }
}
</style>
