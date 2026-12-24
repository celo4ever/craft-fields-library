<script setup lang="ts">
import { computed } from 'vue';
import BrandFold from './BrandFold.vue';
import TextField from './TextField.vue';
import SelectMenu from '../../presets/ui/SelectMenu.vue';
import { groundParts, groundValue } from '../model';
import { VALUES, motionBase } from '../motionValues';
import { VALUE_GROUPS, pickOptions, pickSwatch, valueLabel, type ValueGroup, type Zone } from '../motionTab';
import { useBrandStore } from '../store';
import type { BrandModel, MotionValue } from '../types';

/**
 * The motion system's Values fold (docs/specs/MOTION-SYSTEM.md §2.1): every number, curve and colour its CSS draws
 * with, in §2.1's groups, each showing the value in force (the one set, else the rhythm's) and offering its group's
 * back while one is set. Hovering or focusing a group aims the stage's camera at the part its values show in.
 */
const emit = defineEmits<{ aim: [zone: Zone] }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const base = computed(() => motionBase(d.value));
const set = computed(() => d.value.motionValues ?? {});
const errors = computed(() => brand.errors.filter((e) => e.path.startsWith('brand.motionValues.')).length);
const summary = computed(() => {
  const count = Object.keys(set.value).length;
  return count === 0 ? 'Every number, curve and colour the motion system draws with' : `${count} ${count === 1 ? 'value' : 'values'} set`;
});
const picks = computed(() => pickOptions(d.value));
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
          <template v-for="key in group.keys" :key="key">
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
