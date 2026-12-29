<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { applyDraft } from '../liveFrame';
import { fontVariantsVersion } from '../css';
import { createCamera, type Camera } from '../motionCamera';
import { motionColourUses } from '../motionSystem';
import { mockDocument, pageCss, paletteCss, sampleTexts, systemCss } from '../motionMock';
import { motionValues } from '../motionValues';
import { COLOUR_KEYS, VALUE_LABELS, ZONE_NAMES, formula, pickSwatch, type Zone } from '../motionTab';
import { useBrandStore } from '../store';
import type { BrandModel, MotionSample } from '../types';

/**
 * The Motion tab's stage (docs/specs/MOTION-SYSTEM.md §8): a miniature browser holding a mock of the site, drawn with
 * the draft's Brand and its motion system's CSS, which a camera spotlights part by part and plays each part's demo
 * on; the bar names the part in focus and offers the whole page and a replay, the strip below sums up the choices in
 * force and the colours they draw with. The focus and the overview are the tab's (v-model).
 */
const props = defineProps<{ focus: Zone; locked: boolean }>();
const emit = defineEmits<{ 'update:focus': [zone: Zone]; 'update:locked': [locked: boolean] }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const frame = ref<HTMLIFrameElement | null>(null);
const camera = shallowRef<Camera | null>(null);
const texts = ref<MotionSample>(sampleTexts(null, window.location.hostname));
const SOURCE = mockDocument();

const name = computed(() => (props.locked ? ZONE_NAMES.overview : ZONE_NAMES[props.focus]));
const strip = computed(() => formula(d.value));
const swatches = computed(() => {
  const values = motionValues(d.value);
  const drawn = motionColourUses(d.value);
  return COLOUR_KEYS.filter((key) => key in drawn).map((key) => ({ key, label: VALUE_LABELS[key], pick: String(values[key]), swatch: pickSwatch(d.value, String(values[key])) }));
});

/** @post Returns the zone the camera shows: the overview while it is locked there, else the focus. */
function shown(): Zone {
  return props.locked ? 'overview' : props.focus;
}

/**
 * @pre none.
 * @post When the mock is loaded, it carries the draft's palette, motion system CSS, page transition, Brand values and
 *       fonts, and its texts and the markup the choices change.
 */
function update(): void {
  const doc = frame.value?.contentDocument ?? null;
  if (doc === null || camera.value === null) {
    return;
  }
  const write = (id: string, css: string): void => {
    const style = doc.getElementById(id);
    if (style !== null && style.textContent !== css) {
      style.textContent = css;
    }
  };
  write('fl-mock-palette', paletteCss(d.value));
  write('fl-mock-system', systemCss(d.value));
  write('fl-mock-page', pageCss(d.value));
  applyDraft(doc, brand);
  camera.value.render(texts.value);
}

/**
 * @pre the frame fired load.
 * @post The camera runs on the frame's document, which shows the draft, aimed at the zone shown.
 */
function ready(): void {
  camera.value?.destroy();
  const doc = frame.value?.contentDocument ?? null;
  const win = frame.value?.contentWindow ?? null;
  if (doc === null || win === null) {
    camera.value = null;
    return;
  }
  camera.value = createCamera(doc, win as Window & typeof globalThis, { model: () => d.value, onPart });
  update();
  camera.value.aim(shown(), false);
}

/**
 * @pre zone is the zone of the part of the mock clicked, or null for a part no group aims at.
 * @post While the camera is on the overview, it comes back to focus: on that part, playing its demo.
 */
function onPart(zone: Zone | null): void {
  if (!props.locked) {
    return;
  }
  emit('update:locked', false);
  if (zone !== null) {
    emit('update:focus', zone);
    void play(zone);
  }
}

/**
 * @pre zone is the zone just chosen (the tab set it as the focus).
 * @post Once the mock shows the draft, the camera aims at the zone and plays its demo; for the overview it scrolls to
 *       the top and the headline enters again.
 */
async function play(zone: Zone): Promise<void> {
  await nextTick();
  camera.value?.aim(props.locked ? 'overview' : zone, zone !== 'overview');
  camera.value?.play(zone);
}

/** @post The demo of the part in focus plays again; on the overview, the headline's entrance. */
function replay(): void {
  camera.value?.play(props.locked ? 'overview' : props.focus);
}

watch(() => [brand.draft, brand.pendingFiles, texts.value, fontVariantsVersion.value], update, { deep: true });
watch(
  () => [props.focus, props.locked],
  () => camera.value?.aim(shown(), false),
);

onMounted(async () => {
  const result = await brand.client()?.motionSample();
  texts.value = sampleTexts(result?.ok === true ? result.data : null, window.location.hostname);
});
onBeforeUnmount(() => camera.value?.destroy());

defineExpose({ play });
</script>

<template>
  <section class="fl-motion-stage" aria-label="Motion preview" data-motion-stage>
    <div class="fl-motion-stage__top">
      <p class="fl-motion-stage__readout">
        <span class="fl-motion-stage__kicker">Focus</span>
        <span class="fl-motion-stage__name" data-motion-focus>{{ name }}</span>
      </p>
      <div class="fl-motion-stage__controls">
        <button type="button" class="fl-motion-stage__button" :aria-pressed="locked ? 'true' : 'false'" data-action="motion-overview" @click="emit('update:locked', !locked)">
          {{ locked ? 'Back to focus' : 'Overview' }}
        </button>
        <button type="button" class="fl-motion-stage__button" data-action="motion-replay" @click="replay">Replay</button>
      </div>
    </div>
    <div class="fl-motion-stage__viewport">
      <div class="fl-motion-stage__browser">
        <div class="fl-motion-stage__chrome" aria-hidden="true">
          <span class="fl-motion-stage__dots"><i></i><i></i><i></i></span>
          <span class="fl-motion-stage__host" data-motion-host>{{ texts.host }}</span>
        </div>
        <iframe ref="frame" class="fl-motion-stage__frame" title="The site with this motion" :srcdoc="SOURCE" data-motion-frame @load="ready" />
      </div>
    </div>
    <div class="fl-motion-stage__bottom">
      <p class="fl-motion-stage__formula" :title="strip" data-motion-formula>{{ strip }}</p>
      <ul v-if="swatches.length > 0" class="fl-motion-stage__swatches" aria-label="Colours">
        <li v-for="item in swatches" :key="item.key" class="fl-motion-stage__swatch" :data-motion-swatch="item.key">
          <i :style="{ background: item.swatch ?? 'transparent' }" aria-hidden="true"></i>{{ item.label }} <b>{{ item.pick }}</b>
        </li>
      </ul>
    </div>
  </section>
</template>

<style scoped>
.fl-motion-stage {
  display: flex;
  flex-direction: column;
  min-width: 0;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background-color: var(--fl-ed-bg-muted);
  background-image: radial-gradient(var(--fl-ed-border) 1px, transparent 1px);
  background-size: 22px 22px;
  overflow: hidden;
}

.fl-motion-stage__top {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.875rem 1.5rem;
}

.fl-motion-stage__readout {
  display: flex;
  align-items: baseline;
  gap: 0.625rem;
  min-width: 0;
  margin: 0;
}

.fl-motion-stage__kicker {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  white-space: nowrap;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-stage__name {
  overflow: hidden;
  font-size: 0.875rem;
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--fl-ed-fg);
}

.fl-motion-stage__controls {
  display: flex;
  flex-shrink: 0;
  align-items: center;
  gap: 1rem;
}

.fl-motion-stage__button {
  padding: 0.1875rem 0;
  border: 0;
  background: linear-gradient(currentcolor, currentcolor) no-repeat 0 100% / 0% 1px;
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 500;
  white-space: nowrap;
  cursor: pointer;
  transition: background-size 220ms cubic-bezier(0.22, 1, 0.36, 1);
}

.fl-motion-stage__button:hover,
.fl-motion-stage__button[aria-pressed='true'] {
  background-size: 100% 1px;
}

.fl-motion-stage__button:focus-visible {
  border-radius: var(--fl-ed-radius-sm);
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-motion-stage__viewport {
  display: flex;
  justify-content: center;
  padding: 1rem 2rem;
}

.fl-motion-stage__browser {
  width: min(620px, 100%);
  overflow: hidden;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-stage);
  box-shadow: var(--fl-ed-shadow-raised);
}

.fl-motion-stage__chrome {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  height: 28px;
  padding: 0 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg-subtle);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.625rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-stage__dots {
  display: inline-flex;
  gap: 5px;
}

.fl-motion-stage__dots i {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: var(--fl-ed-border-strong);
}

.fl-motion-stage__host {
  overflow: hidden;
  letter-spacing: 0.02em;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-motion-stage__frame {
  display: block;
  width: 100%;
  height: min(560px, calc(100vh - 196px));
  min-height: 360px;
  border: 0;
  background: var(--fl-ed-stage);
}

.fl-motion-stage__bottom {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  padding: 0.75rem 1.5rem;
  border-top: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg-subtle);
}

.fl-motion-stage__formula {
  flex: 1 1 16rem;
  min-width: 0;
  margin: 0;
  overflow: hidden;
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  font-variant-numeric: tabular-nums;
  text-overflow: ellipsis;
  white-space: nowrap;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-stage__swatches {
  display: flex;
  flex: 0 1 auto;
  flex-wrap: wrap;
  min-width: 0;
  justify-content: flex-end;
  gap: 0.375rem 0.875rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-motion-stage__swatch {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  font-size: 0.6875rem;
  white-space: nowrap;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-stage__swatch i {
  width: 12px;
  height: 12px;
  border-radius: 2px;
  box-shadow: var(--fl-ed-swatch-ring);
}

.fl-motion-stage__swatch b {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.65625rem;
  font-weight: 500;
  color: var(--fl-ed-fg);
}

@media (prefers-reduced-motion: reduce) {
  .fl-motion-stage__button {
    transition: none;
  }
}
</style>
