<script setup lang="ts">
import { computed } from 'vue';
import BrandFold from './BrandFold.vue';
import SwitchField from './SwitchField.vue';
import TextField from './TextField.vue';
import SelectMenu from '../../presets/ui/SelectMenu.vue';
import { TIMING_TOKENS, groundParts, groundValue } from '../model';
import { motionColourUses } from '../motionSystem';
import { VALUES, motionBase } from '../motionValues';
import { CHOICE_GROUPS, VALUE_GROUPS, pickOptions, pickSwatch, valueLabel, type ValueGroup, type Zone } from '../motionTab';
import { useBrandStore } from '../store';
import type { BrandModel, MotionColour, MotionValue } from '../types';

/**
 * The motion system's Values fold (docs/specs/MOTION-SYSTEM.md §2.1): first the Brand's timing tokens (PHP BrandTiming),
 * which a preset's transition or motion follows when it names one and the rhythm follows on Auto; then every number,
 * curve and colour the system's CSS draws with, in §2.1's groups, each showing the value in force (the one set, else
 * the rhythm's) and offering its group's back while one is set. A token at the library's value says so and follows the
 * library when it improves; one the Brand set offers the library's back. Hovering or focusing a group aims the stage's
 * camera at the part its values show in.
 */
const emit = defineEmits<{ aim: [zone: Zone] }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const base = computed(() => motionBase(d.value));
const set = computed(() => d.value.motionValues ?? {});
const timing = computed(() => TIMING_TOKENS.map((t) => ({ ...t, value: d.value.timing[t.token], own: d.value.timing[t.token] !== t.library })));
const errors = computed(() => brand.errors.filter((e) => e.path.startsWith('brand.motionValues.') || e.path.startsWith('brand.timing.')).length);
const summary = computed(() => {
  const values = Object.keys(set.value).length;
  const tokens = timing.value.filter((t) => t.own).length;
  const parts = [values > 0 ? `${values} ${values === 1 ? 'value' : 'values'} set` : '', tokens > 0 ? `${tokens} timing ${tokens === 1 ? 'token' : 'tokens'} changed` : ''].filter((p) => p !== '');
  return parts.length === 0 ? 'The timing, and every number, curve and colour the motion system draws with' : parts.join(' · ');
});
const picks = computed(() => pickOptions(d.value));
const colourUses = computed(() => motionColourUses(d.value));

/**
 * @pre group is one of VALUE_GROUPS.
 * @post Returns the keys the group shows: for a group of colours, only those a chosen option draws with; else all.
 */
function shownKeys(group: ValueGroup): ReadonlyArray<MotionValue> {
  return group.keys.every((key) => VALUES[key][0] === 'colour') ? group.keys.filter((key) => key in colourUses.value) : group.keys;
}

/**
 * @pre key is a colour a chosen option draws with.
 * @post Returns the names of the groups whose chosen options draw with it, as the tab lists them.
 */
function usedBy(key: MotionValue): string {
  return (colourUses.value[key as MotionColour] ?? []).map((choice) => CHOICE_GROUPS.find((g) => g.key === choice)?.label ?? choice).join(', ');
}
const fonts = computed(() => [{ value: 'mono', label: 'Monospace' }, ...d.value.fonts.map((f) => ({ value: f.slug, label: f.family || f.slug }))]);

/**
 * @pre key is a motion value.
 * @post Returns the value the field shows: the one set (even one the validator refuses, so it can be corrected), else
 *       the rhythm's.
 */
function shown(key: MotionValue): number | string {
  return set.value[key] ?? base.value[key];
}

/**
 * @pre group is one of VALUE_GROUPS.
 * @post Returns whether the Brand sets one of its values.
 */
function edited(group: ValueGroup): boolean {
  return group.keys.some((key) => key in set.value);
}

/**
 * @pre text comes from a number field of key.
 * @post key is set to the typed number; nothing while the field is empty.
 */
function setNumber(key: MotionValue, text: string): void {
  if (text.trim() !== '' && Number.isFinite(Number(text))) {
    brand.setMotionValue(key, Number(text));
  }
}

/**
 * @pre key is a colour value; pick its colour pick.
 * @post Returns the colour menu's options: the colours a pick may name, and the pick's own colour when it is none of
 *       them (a colour the Brand no longer draws).
 */
function colourOptions(pick: string): ReadonlyArray<{ value: string; label: string; group?: string; swatch?: string | null }> {
  const { color } = groundParts(pick);
  return picks.value.some((o) => o.value === color) ? picks.value : [...picks.value, { value: color, label: `${color} (not in the Brand)`, group: 'Colours', swatch: null }];
}

/**
 * @pre event comes from a colour's opacity input.
 * @post The colour keeps its pick at the typed opacity, held to 1–100 (100: full); nothing for no number.
 */
function setAlpha(key: MotionValue, event: Event): void {
  const text = (event.target as HTMLInputElement).value;
  if (text !== '' && Number.isFinite(Number(text))) {
    brand.setMotionValue(key, groundValue(groundParts(String(shown(key))).color, Math.min(100, Number(text))));
  }
}
</script>

<template>
  <BrandFold name="motion-values" title="Values" :summary="summary" :errors="errors">
    <div class="fl-motion-values" data-motion-values>
      <section
        class="fl-motion-values__group"
        aria-labelledby="fl-motion-values-Timing"
        data-motion-values-group="Timing"
        data-timing
        @mouseenter="emit('aim', 'overview')"
        @focusin="emit('aim', 'overview')"
      >
        <div class="fl-motion-values__head">
          <h4 id="fl-motion-values-Timing" class="fl-motion-values__title">Timing</h4>
        </div>
        <p class="fl-motion-values__note">
          The durations and curves a preset's transition or motion follows when it names one of these, and the rhythm on Auto. A token left at the library's value follows the library's improvements.
        </p>
        <div class="fl-motion-values__fields">
          <div v-for="row in timing" :key="row.token" class="fl-motion-values__field" :data-timing-token="row.token">
            <TextField
              :id="`fl-brand-timing-${row.token}`"
              compact
              :label="row.kind === 'ms' ? `${row.label} (ms)` : row.label"
              :type="row.kind === 'ms' ? 'number' : 'text'"
              :min="row.kind === 'ms' ? 0 : undefined"
              :max="row.kind === 'ms' ? 5000 : undefined"
              :step="row.kind === 'ms' ? 10 : undefined"
              :model-value="row.value"
              :disabled="disabled"
              :help="`var(${row.variable})`"
              :error="brand.errorFor(`timing.${row.token}`)"
              @update:model-value="(v) => brand.setTiming(row.token, row.kind === 'ms' ? Number(v) : v)"
            />
            <span v-if="!row.own" class="fl-motion-values__library" data-timing-library>From the library</span>
            <button v-else-if="!disabled" type="button" class="fl-motion-values__reset" data-action="timing-library" @click="brand.setTiming(row.token, row.library)">
              Use the library's ({{ row.kind === 'ms' ? `${row.library} ms` : row.library }})
            </button>
          </div>
        </div>
      </section>
      <section
        v-for="group in VALUE_GROUPS"
        :key="group.name"
        class="fl-motion-values__group"
        :aria-labelledby="`fl-motion-values-${group.name}`"
        :data-motion-values-group="group.name"
        @mouseenter="emit('aim', group.zone)"
        @focusin="emit('aim', group.zone)"
      >
        <div class="fl-motion-values__head">
          <h4 :id="`fl-motion-values-${group.name}`" class="fl-motion-values__title">{{ group.name }}</h4>
          <button v-if="edited(group) && !disabled" type="button" class="fl-motion-values__reset" data-action="motion-values-reset" @click="brand.resetMotionValues(group.keys)">
            {{ group.name === 'Rhythm' ? 'Use the rhythm’s' : 'Use the defaults' }}
          </button>
        </div>
        <div class="fl-motion-values__fields">
          <p v-if="shownKeys(group).length === 0" class="fl-motion-values__note" data-motion-colours-none>
            None yet: a colour shows here once a choice draws with it, such as Solid block, Active dot, a scroll indicator or Soft tint.
          </p>
          <template v-for="key in shownKeys(group)" :key="key">
            <div v-if="VALUES[key][0] === 'colour'" class="fl-motion-values__field" :data-motion-value="key">
              <label class="fl-motion-values__label" :for="`fl-motion-value-${key}`">{{ valueLabel(key) }}</label>
              <div class="fl-motion-values__pick">
                <span class="fl-motion-values__swatch" aria-hidden="true"><span :style="{ background: pickSwatch(d, String(shown(key))) ?? 'transparent' }"></span></span>
                <SelectMenu
                  :id="`fl-motion-value-${key}`"
                  compact
                  :model-value="groundParts(String(shown(key))).color"
                  :options="colourOptions(String(shown(key)))"
                  :disabled="disabled"
                  :invalid="brand.errorFor(`motionValues.${key}`) !== null"
                  @update:model-value="(color) => color !== null && brand.setMotionValue(key, groundValue(color, groundParts(String(shown(key))).alpha))"
                />
                <input
                  type="number"
                  min="1"
                  max="100"
                  step="1"
                  :value="groundParts(String(shown(key))).alpha"
                  :disabled="disabled"
                  :aria-label="`${valueLabel(key)}, opacity (%)`"
                  @change="setAlpha(key, $event)"
                />
              </div>
              <p class="fl-motion-values__used" data-motion-colour-use>Used by {{ usedBy(key) }}</p>
              <p v-if="brand.errorFor(`motionValues.${key}`)" class="fl-motion-values__error">{{ brand.errorFor(`motionValues.${key}`) }}</p>
            </div>
            <div v-else-if="VALUES[key][0] === 'font'" class="fl-motion-values__field" :data-motion-value="key">
              <label class="fl-motion-values__label" :for="`fl-motion-value-${key}`">{{ valueLabel(key) }}</label>
              <SelectMenu
                :id="`fl-motion-value-${key}`"
                compact
                :model-value="String(shown(key))"
                :options="fonts"
                :disabled="disabled"
                :invalid="brand.errorFor(`motionValues.${key}`) !== null"
                @update:model-value="(font) => font !== null && brand.setMotionValue(key, font)"
              />
              <p v-if="brand.errorFor(`motionValues.${key}`)" class="fl-motion-values__error">{{ brand.errorFor(`motionValues.${key}`) }}</p>
            </div>
            <div v-else-if="VALUES[key][0] === 'switch'" class="fl-motion-values__field" :data-motion-value="key">
              <SwitchField
                :id="`fl-motion-value-${key}`"
                :label="valueLabel(key)"
                :model-value="shown(key) === 1"
                :disabled="disabled"
                @update:model-value="(on) => brand.setMotionValue(key, on ? 1 : 0)"
              />
              <p v-if="brand.errorFor(`motionValues.${key}`)" class="fl-motion-values__error">{{ brand.errorFor(`motionValues.${key}`) }}</p>
            </div>
            <TextField
              v-else
              :id="`fl-motion-value-${key}`"
              compact
              :label="valueLabel(key)"
              :type="['curve', 'pair'].includes(VALUES[key][0]) ? 'text' : 'number'"
              :min="['curve', 'pair'].includes(VALUES[key][0]) ? undefined : VALUES[key][1]"
              :max="['curve', 'pair'].includes(VALUES[key][0]) ? undefined : VALUES[key][2]"
              :step="['curve', 'pair'].includes(VALUES[key][0]) ? undefined : 10 ** -VALUES[key][3]"
              :model-value="shown(key)"
              :disabled="disabled"
              :help="`var(${VALUES[key][4]})`"
              :error="brand.errorFor(`motionValues.${key}`)"
              :data-motion-value="key"
              @update:model-value="(v) => (['curve', 'pair'].includes(VALUES[key][0]) ? brand.setMotionValue(key, v) : setNumber(key, v))"
            />
          </template>
        </div>
      </section>
    </div>
  </BrandFold>
</template>

<style scoped>
.fl-motion-values__note {
  margin: 0;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-values__used {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-values__library {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-values {
  display: grid;
  gap: 0.75rem;
}

.fl-motion-values__group {
  display: grid;
  gap: 0.5rem;
  margin: 0 -1rem;
  padding: 0.625rem 1rem 0.875rem;
  border-left: 2px solid transparent;
}

.fl-motion-values__group:hover,
.fl-motion-values__group:focus-within {
  border-left-color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-muted);
}

.fl-motion-values__head {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.75rem;
}

.fl-motion-values__title {
  margin: 0;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--fl-ed-fg);
}

.fl-motion-values__reset {
  padding: 0;
  border: 0;
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.6875rem;
  text-decoration: underline;
  cursor: pointer;
}

.fl-motion-values__reset:hover {
  color: var(--fl-ed-fg);
}

.fl-motion-values__fields {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr));
  gap: 0.625rem 0.75rem;
}

.fl-motion-values__field {
  display: grid;
  gap: 0.25rem;
  min-width: 0;
}

.fl-motion-values__label {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-values__pick {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-width: 0;
}

.fl-motion-values__pick input {
  width: 3.5rem;
  height: 1.875rem;
  box-sizing: border-box;
  padding: 0 0.375rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

.fl-motion-values__swatch {
  flex: none;
  width: 1rem;
  height: 1rem;
  border-radius: var(--fl-ed-radius-sm);
  background: repeating-conic-gradient(var(--fl-ed-bg-muted) 0 25%, var(--fl-ed-bg) 0 50%) 0 0 / 8px 8px;
  overflow: hidden;
}

.fl-motion-values__swatch > span {
  display: block;
  width: 100%;
  height: 100%;
  box-shadow: var(--fl-ed-swatch-ring);
}

.fl-motion-values__error {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-error);
}
</style>
