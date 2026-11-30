<script setup lang="ts">
import { computed } from 'vue';
import BrandCard from './BrandCard.vue';
import { GROUND_INKS, GROUND_TONES, activeGroups, groundCss, groundParts, groupColors, groupOf } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel, GroundInk, GroundTone } from '../types';
import SelectMenu from '../../presets/ui/SelectMenu.vue';

/**
 * The Background tones (P15, PHP BrandGrounds): the colour each ink token takes on each tone a preset's background
 * sets, a colour of the Brand, white or black, at its opacity. One row per ink, one column per tone; a colour that is
 * off or gone stays named in its select, and the server's error marks its cell.
 */
defineProps<{ disabled: boolean }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);

/** The colours a tone may name: white and black, each stop of a group that is on, then the named colours. */
const colorOptions = computed(() => {
  const options = [
    { value: 'white', label: 'White' },
    { value: 'black', label: 'Black' },
  ];
  for (const slug of activeGroups(d.value)) {
    const name = groupOf(d.value, slug)?.name ?? slug;
    for (const color of groupColors(d.value, slug)) {
      options.push({ value: color.slug, label: `${name} ${color.slug.slice(slug.length + 1)}` });
    }
  }
  for (const color of d.value.colors) {
    if (color.group === null) {
      options.push({ value: color.slug, label: color.name || color.slug });
    }
  }
  return options;
});

/**
 * @pre tone and ink are a tone and one of its inks.
 * @post Returns the select's options: colorOptions, and the cell's own colour when it is none of them (off or gone).
 */
function optionsFor(tone: GroundTone, ink: GroundInk): ReadonlyArray<{ value: string; label: string }> {
  const { color } = groundParts(d.value.grounds[tone][ink]);
  if (colorOptions.value.some((option) => option.value === color)) {
    return colorOptions.value;
  }
  const exists = d.value.colors.some((c) => c.slug === color);
  return [...colorOptions.value, { value: color, label: `${color} (${exists ? 'off' : 'not in the Brand'})` }];
}

/**
 * @pre color comes from a cell's colour select.
 * @post The ink takes the chosen colour on that tone, at the opacity it had.
 */
function setColor(tone: GroundTone, ink: GroundInk, color: string | null): void {
  if (color !== null) {
    brand.setGround(tone, ink, color, groundParts(d.value.grounds[tone][ink]).alpha);
  }
}

/**
 * @pre event comes from a cell's opacity input.
 * @post The ink keeps its colour on that tone at the typed opacity, held to 1–100 (100: full); nothing for no number.
 */
function setAlpha(tone: GroundTone, ink: GroundInk, event: Event): void {
  const alpha = Number((event.target as HTMLInputElement).value);
  if (Number.isFinite(alpha) && (event.target as HTMLInputElement).value !== '') {
    brand.setGround(tone, ink, groundParts(d.value.grounds[tone][ink]).color, Math.min(100, alpha));
  }
}
</script>

<template>
  <BrandCard title="Background tones" heading-id="fl-brand-grounds-title">
    <p class="fl-brand-grounds__intro">
      The colour each text, accent and surface takes on each Background tone a preset sets on a box (a Section’s band, a
      card). Page is the page’s own.
    </p>
    <div class="fl-brand-grounds__scroll">
      <table class="fl-brand-grounds" data-grounds>
        <thead>
          <tr>
            <td></td>
            <th v-for="{ tone, label } in GROUND_TONES" :key="tone" scope="col">{{ label }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="{ ink, label } in GROUND_INKS" :key="ink">
            <th scope="row">{{ label }}</th>
            <td v-for="column in GROUND_TONES" :key="column.tone" :data-ground="`${column.tone}:${ink}`">
              <div class="fl-brand-grounds__cell">
                <span class="fl-brand-grounds__swatch" aria-hidden="true">
                  <span :style="{ background: groundCss(d, d.grounds[column.tone][ink]) ?? 'transparent' }"></span>
                </span>
                <SelectMenu
                  compact
                  :model-value="groundParts(d.grounds[column.tone][ink]).color"
                  :options="optionsFor(column.tone, ink)"
                  :label="`${label} on ${column.label}`"
                  :disabled="disabled"
                  :invalid="brand.errorFor(`grounds.${column.tone}.${ink}`) !== null"
                  :title="brand.errorFor(`grounds.${column.tone}.${ink}`) ?? undefined"
                  @update:model-value="setColor(column.tone, ink, $event)"
                />
                <input
                  type="number"
                  min="1"
                  max="100"
                  step="1"
                  :value="groundParts(d.grounds[column.tone][ink]).alpha"
                  :disabled="disabled"
                  :aria-label="`${label} on ${column.label}, opacity (%)`"
                  @change="setAlpha(column.tone, ink, $event)"
                />
              </div>
              <p v-if="brand.errorFor(`grounds.${column.tone}.${ink}`)" class="fl-brand-grounds__error">{{ brand.errorFor(`grounds.${column.tone}.${ink}`) }}</p>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </BrandCard>
</template>

<style scoped>
.fl-brand-grounds__intro {
  margin: 0 0 0.75rem;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-grounds__scroll {
  overflow-x: auto;
}

.fl-brand-grounds {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.75rem;
}

.fl-brand-grounds th {
  padding: 0.25rem 0.5rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
  text-align: left;
  white-space: nowrap;
}

.fl-brand-grounds td {
  padding: 0.25rem;
  vertical-align: top;
}

.fl-brand-grounds tbody tr + tr {
  border-top: 1px solid var(--fl-ed-border);
}

.fl-brand-grounds__cell {
  display: flex;
  align-items: center;
  gap: 0.25rem;
}

.fl-brand-grounds__swatch {
  flex: none;
  width: 1.25rem;
  height: 1.25rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: repeating-conic-gradient(var(--fl-ed-bg-muted) 0 25%, var(--fl-ed-bg) 0 50%) 0 0 / 8px 8px;
  overflow: hidden;
}

.fl-brand-grounds__swatch > span {
  display: block;
  width: 100%;
  height: 100%;
}

.fl-brand-grounds input {
  height: var(--fl-ed-control-height);
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
}

.fl-brand-grounds .fl-sm {
  min-width: 7.5rem;
}

.fl-brand-grounds input {
  width: 3.25rem;
  padding: 0 0.25rem;
}

.fl-brand-grounds [aria-invalid='true'] {
  border-color: var(--fl-ed-error);
}

.fl-brand-grounds__error {
  margin: 0.25rem 0 0;
  max-width: 14rem;
  color: var(--fl-ed-error);
}
</style>
