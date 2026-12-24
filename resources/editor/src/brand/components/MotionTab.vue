<script setup lang="ts">
import { computed, ref } from 'vue';
import BrandCard from './BrandCard.vue';
import BrandFold from './BrandFold.vue';
import MotionRow from './MotionRow.vue';
import MotionStage from './MotionStage.vue';
import MotionSystem from './MotionSystem.vue';
import MotionValues from './MotionValues.vue';
import { LIBRARY_MOTIONS, motionsFromCss } from '../motions';
import type { Zone } from '../motionTab';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * The Motion tab, in two columns as the prototype's step (docs/specs/MOTION-SYSTEM.md §8). On the left the motion
 * system's choices (MotionSystem) and values (MotionValues, which hold the timing tokens too), then, folded, the motions
 * a preset's Motion plays on any element (docs/specs/MOTION.md): the library's first, edited but never removed, so a
 * preset that names one always draws; then the Brand's own, added by hand or from CSS pasted from a design tool
 * (Claude Design's @keyframes, with the duration, easing and repeats of an animation that names them). On the right,
 * held in view, the stage that plays the choices on a mock of the site.
 */
const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const rows = computed(() => (d.value.motions ?? []).map((motion, index) => ({ motion, index })));
const library = computed(() => rows.value.filter(({ motion }) => LIBRARY_MOTIONS.includes(motion.slug)));
const own = computed(() => rows.value.filter(({ motion }) => !LIBRARY_MOTIONS.includes(motion.slug)));
const motionsSummary = computed(() => `${library.value.length} from the library · ${own.value.length} of your own`);
const motionErrors = computed(() => brand.errors.filter((e) => e.path.startsWith('brand.motions.')).length);

/** The part the stage's camera is on, and whether it shows the whole page instead. */
const focus = ref<Zone>('overview');
const locked = ref(false);
const stage = ref<InstanceType<typeof MotionStage> | null>(null);

/**
 * @pre zone is the part of a group hovered or focused.
 * @post The camera aims at it, unless it shows the whole page.
 */
function aim(zone: Zone): void {
  if (!locked.value) {
    focus.value = zone;
  }
}

/**
 * @pre zone is the part of the group whose choice was just made.
 * @post The camera leaves the whole page for that part and plays its demo.
 */
function play(zone: Zone): void {
  locked.value = false;
  focus.value = zone;
  void stage.value?.play(zone);
}

const pasted = ref('');
const report = ref<string | null>(null);

/**
 * @pre none.
 * @post A motion of the Brand's own is appended, a fade by default.
 */
function addMotion(): void {
  brand.addMotions([{ slug: '', name: 'Motion', keyframes: [{ at: ['from'], declarations: [['opacity', '0']] }, { at: ['to'], declarations: [['opacity', '1']] }], duration: 600, easing: 'ease-out', iterations: '1' }]);
}

/**
 * @pre none.
 * @post Every motion the pasted CSS declares is appended to the Brand's own, the box is emptied when one was, and the
 *       report says how many were added and which keyframe rules were left out.
 */
function addPasted(): void {
  const { motions, skipped } = motionsFromCss(pasted.value);
  brand.addMotions(motions);
  const added = motions.length === 1 ? 'Added 1 motion.' : `Added ${motions.length} motions.`;
  const left = skipped.length === 0 ? '' : ` Left out ${skipped.join(', ')}: each keyframe is from, to or a percentage, of the properties a motion may animate, with no url() or quotes.`;
  report.value = motions.length === 0 && skipped.length === 0 ? 'No @keyframes rule found in the pasted CSS.' : `${added}${left}`;
  if (motions.length > 0) {
    pasted.value = '';
  }
}
</script>

<template>
  <div class="fl-motion-tab">
    <div class="fl-motion-tab__panel">
      <MotionSystem :focused="locked ? null : focus" @aim="aim" @play="play" />
      <MotionValues @aim="aim" />

      <BrandFold name="preset-motions" title="Preset motions" :summary="motionsSummary" :errors="motionErrors">
        <BrandCard title="Motions" heading-id="fl-brand-motions-title">
          <p class="fl-brand-motions__note">
            A preset's Motion plays one of these on any element, when the page loads or as the element scrolls into view, on hover or staggered along a list. They play only for visitors who have not asked their system to reduce motion.
          </p>
          <MotionRow v-for="{ motion, index } in library" :key="motion.slug" :index="index" />
        </BrandCard>

        <BrandCard title="The Brand's own motions" heading-id="fl-brand-own-motions-title">
          <p v-if="own.length === 0" class="fl-brand-motions__note">None yet. Add one, or paste the CSS of an animation below.</p>
          <MotionRow v-for="{ motion, index } in own" :key="motion.slug || `new-${index}`" :index="index" />
          <button v-if="!disabled" type="button" class="fl-brand-motions__add" data-action="add-motion" @click="addMotion">+ Add motion</button>
        </BrandCard>

        <BrandCard v-if="!disabled" title="Paste CSS" heading-id="fl-brand-paste-motion-title">
          <label class="fl-brand-motions__label" for="fl-brand-motion-paste">
            CSS with one or more @keyframes rules, such as a design tool exports. An animation that names one gives its duration, easing and repeats.
          </label>
          <textarea id="fl-brand-motion-paste" v-model="pasted" class="fl-brand-motions__paste" rows="6" spellcheck="false" placeholder="@keyframes glow { from { opacity: .6 } to { opacity: 1 } }&#10;.badge { animation: glow 1.2s ease-in-out 2; }" />
          <div class="fl-brand-motions__actions">
            <button type="button" class="btn small" :disabled="pasted.trim() === ''" data-action="paste-motions" @click="addPasted">Add the motions</button>
            <p v-if="report !== null" class="fl-brand-motions__report" role="status" data-motion-report>{{ report }}</p>
          </div>
        </BrandCard>
      </BrandFold>
    </div>
    <div class="fl-motion-tab__stage">
      <MotionStage ref="stage" v-model:focus="focus" v-model:locked="locked" />
    </div>
  </div>
</template>

<style scoped>
.fl-motion-tab {
  display: grid;
  grid-template-columns: minmax(26rem, 44%) minmax(0, 1fr);
  gap: 1.5rem;
  align-items: start;
}

.fl-motion-tab__panel {
  display: grid;
  gap: 0.875rem;
  min-width: 0;
}

/* The stage stays in view while the choices beside it scroll, as the prototype's pane. */
.fl-motion-tab__stage {
  position: sticky;
  top: 1rem;
  min-width: 0;
}

@media (width < 1100px) {
  .fl-motion-tab {
    grid-template-columns: minmax(0, 1fr);
  }

  .fl-motion-tab__stage {
    position: static;
  }
}

.fl-brand-motions__note,
.fl-brand-motions__label {
  margin: 0 0 0.5rem;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-motions__label {
  display: block;
}

.fl-brand-motions__add {
  width: 100%;
  margin-top: 0.75rem;
  padding: 0.5rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-brand-motions__add:hover {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-brand-motions__paste {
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

.fl-brand-motions__paste:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-brand-motions__actions {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  margin-top: 0.5rem;
}

.fl-brand-motions__report {
  margin: 0;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}
</style>
