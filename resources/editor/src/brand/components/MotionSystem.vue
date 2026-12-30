<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue';
import BrandFold from './BrandFold.vue';
import MotionFields from './MotionFields.vue';
import MotionTiming from './MotionTiming.vue';
import { TIMING_TOKENS } from '../model';
import { AUTO, motionChoices } from '../motionValues';
import { CHOICE_GROUPS, MOTION_PERSONALITIES, activePersonality, readout, type ChoiceGroup, type MotionPersonalityId, type Zone } from '../motionTab';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * The Motion tab's motion system (docs/specs/MOTION-SYSTEM.md §8): the nine groups, each a label, its readout, a radio
 * group of chips, «Auto» first, and under them the values its chosen option draws with (MotionFields); the Rhythm's
 * block holds the Brand's timing tokens too, folded. Hovering or focusing a group aims the stage's camera at its part
 * (aim); a chip sets its option and plays that part's demo (play), the rhythm the headline's from the whole page; a
 * value plays it once its burst of changes is over (REPLAY_MS), so typing a number does not restart it on every key.
 */
const props = defineProps<{ focused: Zone | null }>();
const emit = defineEmits<{ aim: [zone: Zone]; play: [zone: Zone] }>();

/** How long a value waits after its last change before its group's demo plays. */
const REPLAY_MS = 350;

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const choices = computed(() => motionChoices(d.value));
const currentPersonality = computed(() => activePersonality(d.value));
const detailsSummary = computed(() => (currentPersonality.value === 'custom' ? 'Custom settings — 9 behaviours' : 'Fine-tune all 9 behaviours and values'));
const motionErrors = computed(() => brand.errors.filter((e) => e.path.startsWith('brand.motionSystem.') || e.path.startsWith('brand.motionValues.') || e.path.startsWith('brand.timing.')).length);
const tokensChanged = computed(() => TIMING_TOKENS.filter((t) => d.value.timing[t.token] !== t.library).length);
const tokenErrors = computed(() => brand.errors.filter((e) => e.path.startsWith('brand.timing.')).length);
let replay: ReturnType<typeof setTimeout> | null = null;

/**
 * @pre id is one of MOTION_PERSONALITIES' ids.
 * @post Applies the curated personality and plays the stage overview.
 */
function pickPersonality(id: MotionPersonalityId): void {
  brand.applyMotionPersonality(id);
  emit('play', 'overview');
}

/**
 * @pre zone is the zone of the group whose value changed.
 * @post The zone's demo plays REPLAY_MS after the last of a burst of changes; a change before then restarts the wait.
 */
function changed(zone: Zone): void {
  if (replay !== null) {
    clearTimeout(replay);
  }
  replay = setTimeout(() => {
    replay = null;
    emit('play', zone);
  }, REPLAY_MS);
}

onBeforeUnmount(() => {
  if (replay !== null) {
    clearTimeout(replay);
  }
});

/**
 * @pre group is one of CHOICE_GROUPS.
 * @post Returns its chips: Auto, then each option in CHOICES' order, the chosen one checked.
 */
function chips(group: ChoiceGroup): Array<{ value: string; label: string; checked: boolean }> {
  const chosen = choices.value[group.key];
  return [[AUTO, 'Auto'] as const, ...Object.entries(group.options)].map(([value, label]) => ({ value, label, checked: value === chosen }));
}

/**
 * @pre option is AUTO or one of the group's options.
 * @post The group's choice is option, and the stage aims at the group's part and plays its demo.
 */
function pick(group: ChoiceGroup, option: string): void {
  brand.setMotionChoice(group.key, option);
  emit('play', group.zone);
}
</script>

<template>
  <section class="fl-motion-system" aria-labelledby="fl-motion-system-title" data-motion-system>
    <header class="fl-motion-system__head">
      <span class="fl-motion-system__eyebrow">Motion</span>
      <h2 id="fl-motion-system-title" class="fl-motion-system__title">Motion and interactions</h2>
      <p class="fl-motion-system__lead">Pick a curated personality verified on light and dark grounds, or open the details below to fine-tune each behaviour.</p>
    </header>
    <div class="fl-motion-personalities" data-motion-personalities>
      <div class="fl-motion-system__top">
        <span class="fl-motion-system__label">Personality</span>
        <span class="fl-motion-system__readout" data-motion-personality-readout>
          {{ currentPersonality === 'custom' ? 'Custom' : (MOTION_PERSONALITIES.find((p) => p.id === currentPersonality)?.label ?? currentPersonality) }}
        </span>
      </div>
      <div class="fl-motion-personalities__grid" role="group" aria-label="Motion personality">
        <button
          v-for="p in MOTION_PERSONALITIES"
          :key="p.id"
          type="button"
          class="fl-motion-personalities__card"
          :aria-pressed="currentPersonality === p.id ? 'true' : 'false'"
          :disabled="disabled"
          :data-motion-personality="p.id"
          @click="pickPersonality(p.id)"
        >
          <span class="fl-motion-personalities__name">{{ p.label }}</span>
          <span class="fl-motion-personalities__summary">{{ p.summary }}</span>
        </button>
      </div>
    </div>
    <BrandFold name="motion-details" title="Customize in detail" :summary="detailsSummary" :default-open="currentPersonality === 'custom'" :errors="motionErrors">
      <div
        v-for="group in CHOICE_GROUPS"
        :key="group.key"
        class="fl-motion-system__group"
        :class="{ 'is-focused': props.focused === group.zone }"
        :data-motion-group="group.key"
        @mouseenter="emit('aim', group.zone)"
        @focusin="emit('aim', group.zone)"
      >
        <div class="fl-motion-system__top">
          <span :id="`fl-motion-${group.key}-label`" class="fl-motion-system__label">{{ group.label }}</span>
          <span class="fl-motion-system__readout" data-motion-readout>{{ readout(d, group) }}</span>
        </div>
        <div class="fl-motion-system__chips" role="radiogroup" :aria-labelledby="`fl-motion-${group.key}-label`">
          <button
            v-for="chip in chips(group)"
            :key="chip.value"
            type="button"
            role="radio"
            class="fl-motion-system__chip"
            :aria-checked="chip.checked ? 'true' : 'false'"
            :disabled="disabled"
            :data-motion-chip="chip.value"
            @click="pick(group, chip.value)"
          >
            {{ chip.label }}
          </button>
        </div>
        <MotionFields :choice="group.key" @changed="changed(group.zone)" />
        <BrandFold
          v-if="group.key === 'rhythm'"
          name="timing-tokens"
          title="Timing tokens"
          :summary="tokensChanged > 0 ? `${tokensChanged} changed` : 'The durations and curves presets name'"
          :errors="tokenErrors"
        >
          <MotionTiming @changed="changed(group.zone)" />
        </BrandFold>
      </div>
    </BrandFold>
  </section>
</template>

<style scoped>
.fl-motion-system {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.fl-motion-system__head {
  display: flex;
  flex-direction: column;
  gap: 0.375rem;
  margin-bottom: 0.5rem;
  padding-bottom: 1.125rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-motion-system__eyebrow {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-system__title {
  margin: 0;
  font-size: 1.5rem;
  font-weight: 500;
  line-height: 1.08;
  letter-spacing: -0.02em;
  color: var(--fl-ed-fg);
}

.fl-motion-system__lead {
  max-width: 52ch;
  margin: 0.25rem 0 0;
  font-size: 0.875rem;
  line-height: 1.5;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-personalities {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin-bottom: 0.5rem;
}

.fl-motion-personalities__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(11rem, 1fr));
  gap: 0.375rem;
}

.fl-motion-personalities__card {
  display: grid;
  gap: 0.125rem;
  padding: 0.5rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.fl-motion-personalities__card:hover:not(:disabled):not([aria-pressed='true']) {
  border-color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-subtle);
}

.fl-motion-personalities__card[aria-pressed='true'] {
  border-color: var(--fl-ed-fg);
  background: var(--fl-ed-fg);
  color: var(--fl-ed-bg);
}

.fl-motion-personalities__card:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-motion-personalities__name {
  font-size: 0.8125rem;
  font-weight: 600;
}

.fl-motion-personalities__summary {
  font-size: 0.6875rem;
  line-height: 1.3;
  opacity: 0.8;
}

.fl-motion-system__group {
  display: flex;
  flex-direction: column;
  gap: 0.625rem;
  margin: 0 -1rem;
  padding: 0.875rem 1rem;
  border-left: 2px solid transparent;
  transition: background-color 200ms cubic-bezier(0.25, 0.46, 0.45, 0.94), border-color 200ms cubic-bezier(0.25, 0.46, 0.45, 0.94);
}

.fl-motion-system__group:hover,
.fl-motion-system__group.is-focused {
  border-left-color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-muted);
}

.fl-motion-system__top {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.75rem;
}

.fl-motion-system__label {
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--fl-ed-fg);
}

.fl-motion-system__readout {
  font-size: 0.78125rem;
  font-variant-numeric: tabular-nums;
  text-align: right;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-system__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
}

.fl-motion-system__chip {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0.4375rem 0.75rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 500;
  line-height: 1.2;
  cursor: pointer;
  transition: border-color 160ms cubic-bezier(0.25, 0.46, 0.45, 0.94), background-color 160ms cubic-bezier(0.25, 0.46, 0.45, 0.94), color 160ms cubic-bezier(0.25, 0.46, 0.45, 0.94);
}

.fl-motion-system__chip:hover:not(:disabled):not([aria-checked='true']) {
  border-color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-subtle);
}

.fl-motion-system__chip[aria-checked='true'] {
  border-color: var(--fl-ed-fg);
  background: var(--fl-ed-fg);
  color: var(--fl-ed-bg);
}

.fl-motion-system__chip:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-motion-system__chip:disabled {
  cursor: default;
}

.fl-motion-system__chip:disabled:not([aria-checked='true']) {
  opacity: 0.55;
}

@media (prefers-reduced-motion: reduce) {
  .fl-motion-system__group,
  .fl-motion-system__chip {
    transition: none;
  }
}
</style>
