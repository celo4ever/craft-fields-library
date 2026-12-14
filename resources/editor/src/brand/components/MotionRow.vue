<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import TextField from './TextField.vue';
import SelectMenu from '../../presets/ui/SelectMenu.vue';
import { LIBRARY_MOTIONS, MOTION_DURATION_TOKENS, MOTION_EASINGS, MOTION_PROPERTIES, motionTiming, parseKeyframes, writeKeyframes } from '../motions';
import { useBrandStore } from '../store';
import type { BrandModel, BrandMotion, MotionDurationToken, MotionKeyframe } from '../types';

/**
 * One Brand motion on the Motion tab (docs/specs/MOTION.md): its name, its specimen, which plays it with the Web Animations
 * API (so nothing it holds reaches the page's style sheet), its duration, easing and repeats, and its keyframes as CSS.
 * The duration and the easing may follow the Brand's timing (fast, base, slow; brand-out, brand-in-out), so a change to
 * the Timing card reaches the motion; the number then shows the Brand's and typing one makes it the motion's own.
 * Keyframes the parser refuses stay in the box with the reason and leave the draft as it was. A library motion is
 * edited but never removed.
 */
const props = defineProps<{ index: number }>();

const REPEATS = [
  { value: '1', label: 'Once' },
  { value: '2', label: 'Twice' },
  { value: '3', label: '3 times' },
  { value: '5', label: '5 times' },
  { value: '10', label: '10 times' },
  { value: 'infinite', label: 'Forever' },
];

/** The CSS properties a keyframe names, as the Web Animations API spells them. */
const camel = (property: string): string => property.replace(/-([a-z])/g, (_, c: string) => c.toUpperCase());

const brand = useBrandStore();
const motion = computed(() => (brand.draft as BrandModel).motions[props.index] as BrandMotion);
const disabled = computed(() => !brand.editable);
const library = computed(() => LIBRARY_MOTIONS.includes(motion.value.slug));
const id = (name: string): string => `fl-brand-motion-${props.index}-${name}`;
const specimen = ref<HTMLElement | null>(null);

const text = ref(writeKeyframes(motion.value.keyframes));
const invalid = ref(false);
watch(() => motion.value.keyframes, (keyframes) => {
  if (!invalid.value) {
    text.value = writeKeyframes(keyframes);
  }
});

const timing = computed(() => (brand.draft as BrandModel).timing);
const played = computed(() => motionTiming(motion.value, timing.value));
const BRAND_EASINGS = [
  { value: 'brand-out', label: 'Brand ease out' },
  { value: 'brand-in-out', label: 'Brand ease in and out' },
];
const easings = computed(() => [
  ...BRAND_EASINGS,
  ...(MOTION_EASINGS.includes(motion.value.easing) || BRAND_EASINGS.some((e) => e.value === motion.value.easing) ? [] : [{ value: motion.value.easing, label: motion.value.easing }]),
  ...MOTION_EASINGS.map((easing) => ({ value: easing, label: easing })),
]);
const durationSources = computed(() => [
  { value: 'own', label: 'Its own' },
  ...MOTION_DURATION_TOKENS.map((token) => ({ value: token, label: `Brand ${token} · ${timing.value[token]} ms` })),
]);

/**
 * @pre value is 'own' or a MotionDurationToken.
 * @post The motion's duration follows that Brand duration, or for 'own' is the number it plays at now.
 */
function setDurationSource(value: string): void {
  set('duration', value === 'own' ? played.value.duration : (value as MotionDurationToken));
}

/**
 * @pre field is a field of a motion.
 * @post The draft motion's field holds value.
 */
function set<K extends keyof BrandMotion>(field: K, value: BrandMotion[K]): void {
  brand.edit((d) => {
    const m = d.motions[props.index];
    if (m !== undefined) {
      m[field] = value;
    }
  });
}

/**
 * @pre none.
 * @post The draft's keyframes are those value declares when it parses; otherwise the box keeps value and says why.
 */
function onKeyframes(value: string): void {
  text.value = value;
  const keyframes = parseKeyframes(value);
  invalid.value = keyframes === null;
  if (keyframes !== null) {
    set('keyframes', keyframes);
  }
}

/**
 * @pre keyframes are parseKeyframes()'.
 * @post Returns them as Web Animations keyframes, one per selector, by offset.
 */
function frames(keyframes: ReadonlyArray<MotionKeyframe>): Keyframe[] {
  const offset = (at: string): number => (at === 'from' ? 0 : at === 'to' ? 1 : parseFloat(at) / 100);
  return keyframes
    .flatMap((k) => k.at.map((at) => ({ offset: offset(at), ...Object.fromEntries(k.declarations.map(([p, v]) => [camel(p), v])) })))
    .sort((a, b) => a.offset - b.offset);
}

/**
 * @pre none.
 * @post The specimen plays the motion once more, a Forever motion three times; nothing where the browser cannot animate.
 */
function play(): void {
  const el = specimen.value;
  if (el === null || typeof el.animate !== 'function') {
    return;
  }
  el.getAnimations().forEach((a) => a.cancel());
  const iterations = motion.value.iterations === 'infinite' ? 3 : Number(motion.value.iterations);
  try {
    el.animate(frames(motion.value.keyframes), { duration: played.value.duration, easing: played.value.easing, iterations, fill: 'both' });
  } catch {
    // A value the browser cannot animate leaves the specimen still; the server checks the motion on save.
  }
}

watch(() => [motion.value.keyframes, played.value, motion.value.iterations], play, { deep: true });
</script>

<template>
  <div class="fl-brand-motion" data-motion-row :data-motion="motion.slug || undefined">
    <div class="fl-brand-motion__head">
      <TextField
        :id="id('name')"
        label="Name"
        :model-value="motion.name"
        :disabled="disabled"
        :error="brand.errorFor(`motions.${index}.name`)"
        :help="motion.slug !== '' ? `Class: fl-motion-${motion.slug}` : 'Its class is set once saved, and kept when the motion is renamed.'"
        @update:model-value="(v) => set('name', String(v))"
      />
      <div class="fl-brand-motion__stage">
        <span ref="specimen" class="fl-brand-motion__specimen" data-motion-specimen aria-hidden="true">Aa</span>
        <button type="button" class="fl-brand-motion__play" :aria-label="`Play ${motion.name}`" data-action="play-motion" @click="play">Play</button>
      </div>
      <button v-if="!disabled && !library" type="button" class="fl-brand-motion__remove" :aria-label="`Remove motion ${motion.name}`" data-action="remove-motion" @click="brand.removeMotion(index)">✕</button>
    </div>
    <div class="fl-brand-motion__grid">
      <div class="fl-brand-motion__select">
        <label :id="id('duration-source-label')" :for="id('duration-source')">Duration from</label>
        <SelectMenu
          :id="id('duration-source')"
          :model-value="typeof motion.duration === 'number' ? 'own' : motion.duration"
          :options="durationSources"
          :labelledby="id('duration-source-label')"
          :disabled="disabled"
          @update:model-value="(v) => v !== null && setDurationSource(v)"
        />
      </div>
      <TextField
        :id="id('duration')"
        label="Duration (ms)"
        type="number"
        :min="50"
        :max="20000"
        :step="50"
        :model-value="played.duration"
        :disabled="disabled || typeof motion.duration !== 'number'"
        :error="brand.errorFor(`motions.${index}.duration`)"
        @update:model-value="(v) => set('duration', Number(v))"
      />
      <div class="fl-brand-motion__select">
        <label :id="id('easing-label')" :for="id('easing')">Easing</label>
        <SelectMenu
          :id="id('easing')"
          :model-value="motion.easing"
          :options="easings"
          :labelledby="id('easing-label')"
          :disabled="disabled"
          :invalid="brand.errorFor(`motions.${index}.easing`) !== null"
          @update:model-value="(v) => v !== null && set('easing', v)"
        />
      </div>
      <div class="fl-brand-motion__select">
        <label :id="id('repeats-label')" :for="id('repeats')">Repeats</label>
        <SelectMenu
          :id="id('repeats')"
          :model-value="motion.iterations"
          :options="REPEATS"
          :labelledby="id('repeats-label')"
          :disabled="disabled"
          :invalid="brand.errorFor(`motions.${index}.iterations`) !== null"
          @update:model-value="(v) => v !== null && set('iterations', v)"
        />
      </div>
    </div>
    <div class="fl-brand-motion__keyframes">
      <label :for="id('keyframes')">Keyframes</label>
      <textarea
        :id="id('keyframes')"
        :value="text"
        rows="3"
        spellcheck="false"
        :disabled="disabled"
        :aria-invalid="invalid || brand.errorFor(`motions.${index}.keyframes`) !== null ? 'true' : undefined"
        :aria-describedby="invalid ? id('keyframes-error') : undefined"
        @input="onKeyframes(($event.target as HTMLTextAreaElement).value)"
        @blur="invalid || (text = writeKeyframes(motion.keyframes))"
      />
      <p v-if="invalid" :id="id('keyframes-error')" class="fl-brand-motion__error" data-motion-error>
        Each keyframe is from, to or a percentage, and animates only {{ MOTION_PROPERTIES.join(', ') }}, with no url() or quotes.
      </p>
      <p v-else-if="brand.errorFor(`motions.${index}.keyframes`)" class="fl-brand-motion__error">{{ brand.errorFor(`motions.${index}.keyframes`) }}</p>
    </div>
  </div>
</template>

<style scoped>
.fl-brand-motion {
  container-type: inline-size;
  display: grid;
  gap: 0.625rem;
  padding: 0.875rem 0;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-motion:first-of-type {
  padding-top: 0.25rem;
}

.fl-brand-motion__head {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) 1.75rem;
  align-items: start;
  gap: 0.75rem;
}

.fl-brand-motion__stage {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  height: var(--fl-ed-control-height);
  margin-top: 1.3rem;
  padding: 0 0.375rem 0 0.75rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  overflow: hidden;
}

.fl-brand-motion__specimen {
  display: inline-block;
  font-size: 1rem;
  font-weight: 700;
}

.fl-brand-motion__play {
  padding: 0.125rem 0.5rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-text);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-brand-motion__play:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-brand-motion__remove {
  width: 1.75rem;
  height: 1.75rem;
  margin-top: 1.4rem;
  padding: 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-brand-motion__remove:hover {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-brand-motion__grid {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 0.625rem 0.75rem;
}

.fl-brand-motion__select,
.fl-brand-motion__keyframes {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-motion__select label,
.fl-brand-motion__keyframes label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-motion__select .fl-sm {
  font-size: 0.8125rem;
}

.fl-brand-motion__keyframes textarea {
  width: 100%;
  padding: 0.5rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-text);
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  font-size: 0.75rem;
  line-height: 1.5;
  resize: vertical;
}

.fl-brand-motion__keyframes textarea[aria-invalid='true'] {
  border-color: var(--fl-ed-error);
}

.fl-brand-motion__keyframes textarea:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-brand-motion__error {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-error);
}

@container (width < 32rem) {
  .fl-brand-motion__head {
    grid-template-columns: minmax(0, 1fr) 1.75rem;
  }

  .fl-brand-motion__stage {
    grid-column: 1 / -1;
    grid-row: 2;
    margin-top: 0;
  }

  .fl-brand-motion__grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}
</style>
