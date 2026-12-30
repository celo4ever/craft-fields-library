<script setup lang="ts">
import { computed } from 'vue';
import CurveChips from './CurveChips.vue';
import SwitchField from './SwitchField.vue';
import TextField from './TextField.vue';
import SelectMenu from '../../presets/ui/SelectMenu.vue';
import { groundParts, groundValue } from '../model';
import { VALUES, motionBase, motionChoices } from '../motionValues';
import { alsoUsedBy, blockValues, homeValues, pickOptions, pickSwatch, valueLabel } from '../motionTab';
import { useBrandStore } from '../store';
import type { BrandModel, MotionChoice, MotionValue } from '../types';

/**
 * The values of one group of the motion system, in its block under its chips (docs/specs/MOTION-SYSTEM.md §8): those
 * its chosen option draws with (blockValues()), and any other of its block's with an error, so a refused value always
 * shows. Each field shows the value in force (the one set, else the rhythm's), a curve its named curves, a value another
 * chosen group shares the groups it also changes; the block offers its values' defaults back while one is set. Every
 * change emits changed, which replays the group's demo.
 */
const props = defineProps<{ choice: MotionChoice }>();
const emit = defineEmits<{ changed: [] }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const base = computed(() => motionBase(d.value));
const set = computed(() => d.value.motionValues ?? {});
const keys = computed(() => {
  const shown = blockValues(d.value, props.choice);
  const refused = homeValues(props.choice).filter((key) => !shown.includes(key) && brand.errorFor(`motionValues.${key}`) !== null);
  return [...shown, ...refused];
});
const edited = computed(() => keys.value.some((key) => key in set.value));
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
 * @pre key is a motion value.
 * @post key is value, and changed is emitted.
 */
function put(key: MotionValue, value: number | string): void {
  brand.setMotionValue(key, value);
  emit('changed');
}

/**
 * @pre text comes from a number field of key.
 * @post key is set to the typed number; nothing while the field is empty.
 */
function setNumber(key: MotionValue, text: string): void {
  if (text.trim() !== '' && Number.isFinite(Number(text))) {
    put(key, Number(text));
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
    put(key, groundValue(groundParts(String(shown(key))).color, Math.min(100, Number(text))));
  }
}

/**
 * @pre none.
 * @post Every value the block shows takes its default back (the rhythm's or the fixed one), and changed is emitted.
 */
function reset(): void {
  brand.resetMotionValues(keys.value);
  emit('changed');
}

/**
 * @pre key is shown in this block.
 * @post Returns «Also used by …» for a value other chosen groups share, else ''.
 */
function shared(key: MotionValue): string {
  const others = alsoUsedBy(d.value, props.choice, key);
  return others.length === 0 ? '' : `Also used by ${others.join(', ')}`;
}
</script>

<template>
  <div v-if="keys.length > 0" class="fl-motion-fields" :data-motion-fields="choice">
    <p v-if="choice === 'scrollIndicator' && motionChoices(d).scrollIndicator === 'rail'" class="fl-motion-fields__note" data-motion-rail-note>
      Side rail displays from 768px up and is hidden on phones. The browser scrollbar stays visible unless you enable the switch below.
    </p>
    <div class="fl-motion-fields__grid">
      <template v-for="key in keys" :key="key">
        <div v-if="VALUES[key][0] === 'colour'" class="fl-motion-fields__field" :data-motion-value="key">
          <label class="fl-motion-fields__label" :for="`fl-motion-value-${key}`">{{ valueLabel(key) }}</label>
          <div class="fl-motion-fields__pick">
            <span class="fl-motion-fields__swatch" aria-hidden="true"><span :style="{ background: pickSwatch(d, String(shown(key))) ?? 'transparent' }"></span></span>
            <SelectMenu
              :id="`fl-motion-value-${key}`"
              compact
              :model-value="groundParts(String(shown(key))).color"
              :options="colourOptions(String(shown(key)))"
              :disabled="disabled"
              :invalid="brand.errorFor(`motionValues.${key}`) !== null"
              @update:model-value="(color) => color !== null && put(key, groundValue(color, groundParts(String(shown(key))).alpha))"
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
          <p v-if="shared(key)" class="fl-motion-fields__shared" data-motion-shared>{{ shared(key) }}</p>
          <p v-if="brand.errorFor(`motionValues.${key}`)" class="fl-motion-fields__error">{{ brand.errorFor(`motionValues.${key}`) }}</p>
        </div>
        <div v-else-if="VALUES[key][0] === 'font'" class="fl-motion-fields__field" :data-motion-value="key">
          <label class="fl-motion-fields__label" :for="`fl-motion-value-${key}`">{{ valueLabel(key) }}</label>
          <SelectMenu
            :id="`fl-motion-value-${key}`"
            compact
            :model-value="String(shown(key))"
            :options="fonts"
            :disabled="disabled"
            :invalid="brand.errorFor(`motionValues.${key}`) !== null"
            @update:model-value="(font) => font !== null && put(key, font)"
          />
          <p v-if="brand.errorFor(`motionValues.${key}`)" class="fl-motion-fields__error">{{ brand.errorFor(`motionValues.${key}`) }}</p>
        </div>
        <div v-else-if="VALUES[key][0] === 'switch'" class="fl-motion-fields__field" :data-motion-value="key">
          <SwitchField
            :id="`fl-motion-value-${key}`"
            :label="valueLabel(key)"
            :model-value="shown(key) === 1"
            :disabled="disabled"
            @update:model-value="(on) => put(key, on ? 1 : 0)"
          />
          <p v-if="brand.errorFor(`motionValues.${key}`)" class="fl-motion-fields__error">{{ brand.errorFor(`motionValues.${key}`) }}</p>
        </div>
        <div v-else-if="VALUES[key][0] === 'curve'" class="fl-motion-fields__field is-wide" :data-motion-value="key">
          <CurveChips :value="shown(key)" :label="valueLabel(key)" :disabled="disabled" @pick="(curve) => put(key, curve)" />
          <TextField
            :id="`fl-motion-value-${key}`"
            compact
            :label="valueLabel(key)"
            type="text"
            :model-value="shown(key)"
            :disabled="disabled"
            :help="`var(${VALUES[key][4]})`"
            :error="brand.errorFor(`motionValues.${key}`)"
            @update:model-value="(v) => put(key, v)"
          />
          <p v-if="shared(key)" class="fl-motion-fields__shared" data-motion-shared>{{ shared(key) }}</p>
        </div>
        <div v-else class="fl-motion-fields__field" :data-motion-value="key">
          <TextField
            :id="`fl-motion-value-${key}`"
            compact
            :label="valueLabel(key)"
            :type="VALUES[key][0] === 'pair' ? 'text' : 'number'"
            :min="VALUES[key][0] === 'pair' ? undefined : VALUES[key][1]"
            :max="VALUES[key][0] === 'pair' ? undefined : VALUES[key][2]"
            :step="VALUES[key][0] === 'pair' ? undefined : 10 ** -VALUES[key][3]"
            :model-value="shown(key)"
            :disabled="disabled"
            :help="`var(${VALUES[key][4]})`"
            :error="brand.errorFor(`motionValues.${key}`)"
            @update:model-value="(v) => (VALUES[key][0] === 'pair' ? put(key, v) : setNumber(key, v))"
          />
          <p v-if="shared(key)" class="fl-motion-fields__shared" data-motion-shared>{{ shared(key) }}</p>
        </div>
      </template>
    </div>
    <button v-if="edited && !disabled" type="button" class="fl-motion-fields__reset" data-action="motion-values-reset" @click="reset">
      {{ choice === 'rhythm' ? 'Use the rhythm’s' : 'Use the defaults' }}
    </button>
  </div>
</template>

<style scoped>
.fl-motion-fields {
  display: grid;
  gap: 0.5rem;
  padding-top: 0.375rem;
}

.fl-motion-fields__note {
  margin: 0;
  padding: 0.375rem 0.5rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  line-height: 1.4;
}

.fl-motion-fields__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr));
  gap: 0.625rem 0.75rem;
}

.fl-motion-fields__field {
  display: grid;
  align-content: start;
  gap: 0.25rem;
  min-width: 0;
}

.fl-motion-fields__field.is-wide {
  grid-column: 1 / -1;
}

.fl-motion-fields__label {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-fields__pick {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-width: 0;
}

.fl-motion-fields__pick input {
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

.fl-motion-fields__swatch {
  flex: none;
  width: 1rem;
  height: 1rem;
  border-radius: var(--fl-ed-radius-sm);
  background: repeating-conic-gradient(var(--fl-ed-bg-muted) 0 25%, var(--fl-ed-bg) 0 50%) 0 0 / 8px 8px;
  overflow: hidden;
}

.fl-motion-fields__swatch > span {
  display: block;
  width: 100%;
  height: 100%;
  box-shadow: var(--fl-ed-swatch-ring);
}

.fl-motion-fields__shared {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-fields__error {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-error);
}

.fl-motion-fields__reset {
  justify-self: start;
  padding: 0;
  border: 0;
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.6875rem;
  text-decoration: underline;
  cursor: pointer;
}

.fl-motion-fields__reset:hover {
  color: var(--fl-ed-fg);
}
</style>
