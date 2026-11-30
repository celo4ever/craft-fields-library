<script setup lang="ts">
import { computed, useId } from 'vue';
import Segmented from './Segmented.vue';
import { CHOICE_LABELS, KINDS, STATUS_LABELS, formatValue, isHex, rowLabel } from '../figmaFormat';
import type { FigmaChoice, FigmaRow } from '../types';

/**
 * The rows of a Figma load (docs/specs/BRAND-TOKENS.md §5): by kind, each token's value in Figma and in the Brand, its
 * status as a tag, and its choice as a segmented radio group (Take Figma, Keep Brand, or Remove for a token removed
 * in Figma). A row changed in both starts unchosen and stands out until it is chosen.
 */
const props = defineProps<{
  rows: ReadonlyArray<FigmaRow>;
  choices: Readonly<Record<string, FigmaChoice | null>>;
  disabled: boolean;
}>();

const emit = defineEmits<{ choose: [key: string, choice: FigmaChoice] }>();

const id = `fl-brand-figma-rows-${useId()}`;

/**
 * @pre row is a row of the load.
 * @post Returns its choices as the segmented control's options.
 */
function optionsOf(row: FigmaRow): Array<{ value: FigmaChoice; label: string }> {
  return row.choices.map((choice) => ({ value: choice, label: CHOICE_LABELS[choice] }));
}

/** The kinds that have rows, each with its rows. */
const groups = computed(() =>
  KINDS.map((entry) => ({ ...entry, rows: props.rows.filter((row) => row.kind === entry.kind) })).filter((entry) => entry.rows.length > 0),
);
</script>

<template>
  <div class="fl-brand-figma-rows" data-fl-figma-rows>
    <table v-for="group in groups" :key="group.kind" class="fl-brand-figma-rows__table" :data-kind="group.kind">
      <caption class="fl-brand-figma-rows__caption">{{ group.label }}</caption>
      <thead>
        <tr>
          <th scope="col">Token</th>
          <th scope="col">In Figma</th>
          <th scope="col">In the Brand</th>
          <th scope="col">Status</th>
          <th scope="col">Choice</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(row, i) in group.rows"
          :key="row.key"
          :class="{ 'fl-brand-figma-rows__row--open': row.status === 'both' && (choices[row.key] ?? null) === null }"
          :data-row="row.key"
          :data-status="row.status"
        >
          <th :id="`${id}-${group.kind}-${i}`" scope="row" class="fl-brand-figma-rows__token"><code>{{ rowLabel(row) }}</code></th>
          <td v-for="side in (['figma', 'brand'] as const)" :key="side" class="fl-brand-figma-rows__value" :data-side="side">
            <span v-if="isHex(row[side])" class="fl-brand-figma-rows__swatch" :style="{ background: row[side] as string }" aria-hidden="true" />
            {{ formatValue(row[side], row.field) }}
          </td>
          <td class="fl-brand-figma-rows__status"><span class="fl-brand-figma-rows__tag" :class="`fl-brand-figma-rows__tag--${row.status}`">{{ STATUS_LABELS[row.status] }}</span></td>
          <td>
            <Segmented
              :name="`${id}-${row.key}`"
              :label="`Choice for ${rowLabel(row)}`"
              :options="optionsOf(row)"
              :model-value="choices[row.key] ?? null"
              :disabled="disabled"
              @update:model-value="(choice) => emit('choose', row.key, choice as FigmaChoice)"
            />
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.fl-brand-figma-rows {
  display: grid;
  gap: 1rem;
  overflow-x: auto;
}

.fl-brand-figma-rows__table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.8125rem;
}

.fl-brand-figma-rows__caption {
  padding-bottom: 0.375rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-align: left;
  text-transform: uppercase;
}

.fl-brand-figma-rows__table th,
.fl-brand-figma-rows__table td {
  padding: 0.375rem 0.5rem;
  border-top: 1px solid var(--fl-ed-border);
  text-align: left;
  vertical-align: middle;
}

.fl-brand-figma-rows__table thead th {
  border-top: 0;
  color: var(--fl-ed-fg-muted);
  font-weight: 600;
}

.fl-brand-figma-rows__token {
  font-weight: 400;
}

.fl-brand-figma-rows__row--open {
  background: var(--fl-ed-warning-bg);
  box-shadow: inset 3px 0 0 var(--fl-ed-warning);
}

.fl-brand-figma-rows__tag {
  display: inline-block;
  padding: 0 0.4375rem;
  border: 1px solid var(--fl-ed-station-design);
  border-radius: 999px;
  background: var(--fl-ed-station-design-bg);
  color: var(--fl-ed-station-design-fg);
  font-size: 0.6875rem;
  font-weight: 600;
  line-height: 1.125rem;
  white-space: nowrap;
}

.fl-brand-figma-rows__tag--new,
.fl-brand-figma-rows__tag--figma {
  border-color: var(--fl-ed-station-ready);
  background: var(--fl-ed-station-ready-bg);
  color: var(--fl-ed-station-ready-fg);
}

.fl-brand-figma-rows__tag--brand {
  border-color: var(--fl-ed-station-review);
  background: var(--fl-ed-station-review-bg);
  color: var(--fl-ed-station-review-fg);
}

.fl-brand-figma-rows__tag--both {
  border-color: var(--fl-ed-error);
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error-fg);
}

.fl-brand-figma-rows__swatch {
  display: inline-block;
  width: 0.875rem;
  height: 0.875rem;
  margin-right: 0.25rem;
  border-radius: var(--fl-ed-radius-sm);
  box-shadow: inset 0 0 0 1px var(--fl-ed-swatch-ring);
  vertical-align: -0.125rem;
}
</style>
