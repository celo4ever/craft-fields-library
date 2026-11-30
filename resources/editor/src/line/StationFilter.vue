<script setup lang="ts">
import { computed, useId } from 'vue';
import './line.css';
import { STATIONS, type StationFilter, totalOf } from './board';
import type { Station } from './types';

/**
 * The station filter of a Figma file's items (docs/figma/ASSEMBLY-LINE.md §7), as Craft's status filter: All and
 * each station, with its count. A radio group, so the keyboard moves through it with the arrows and a screen reader
 * hears «Station, To check, 3 of 6»; the checked chip takes its station's colour.
 */
const props = defineProps<{ counts: Readonly<Record<Station, number>>; modelValue: StationFilter }>();

const emit = defineEmits<{ 'update:modelValue': [value: StationFilter] }>();

const name = `fl-ln-filter-${useId()}`;

const options = computed<Array<{ key: StationFilter; label: string; count: number }>>(() => [
  { key: 'all', label: 'All', count: totalOf(props.counts) },
  ...STATIONS.map((entry) => ({ key: entry.key as StationFilter, label: entry.label, count: props.counts[entry.key] ?? 0 })),
]);
</script>

<template>
  <fieldset class="fl-ln-filter" data-fl-station-filter>
    <legend class="fl-ln-filter__legend">Station</legend>
    <div class="fl-ln-filter__chips">
      <label v-for="option in options" :key="option.key" class="fl-ln-filter__option" :data-filter="option.key">
        <input
          class="fl-ln-filter__input"
          type="radio"
          :name="name"
          :value="option.key"
          :checked="modelValue === option.key"
          :data-station="option.key"
          @change="emit('update:modelValue', option.key)"
        />
        <span class="fl-ln-filter__chip" :class="option.key === 'all' ? '' : `fl-ln-station fl-ln-station--${option.key}`">
          <span v-if="option.key !== 'all'" class="fl-ln-station__dot" aria-hidden="true" />
          {{ option.label }}
          <span class="fl-ln-filter__count">{{ option.count }}</span>
        </span>
      </label>
    </div>
  </fieldset>
</template>

<style scoped>
.fl-ln-filter {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem 0.625rem;
  margin: 0 0 1rem;
  padding: 0;
  border: 0;
}

.fl-ln-filter__legend {
  float: left;
  margin-right: 0.25rem;
  padding: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-ln-filter__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
}

.fl-ln-filter__option {
  position: relative;
  cursor: pointer;
}

.fl-ln-filter__input {
  position: absolute;
  inset: 0;
  margin: 0;
  opacity: 0;
  cursor: pointer;
}

.fl-ln-filter__chip {
  display: inline-flex;
  align-items: center;
  gap: 0.3125rem;
  padding: 0.1875rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-size: 0.8125rem;
  font-weight: 500;
  line-height: 1.4;
  white-space: nowrap;
}

/* Unchecked, a station's chip stays neutral but its dot; checked, it takes the station's tint and border. */
.fl-ln-filter__chip.fl-ln-station {
  padding: 0.1875rem 0.625rem;
  border-color: var(--fl-ed-border-strong);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-size: 0.8125rem;
  font-weight: 500;
}

.fl-ln-filter__input:checked + .fl-ln-filter__chip {
  border-color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-muted);
  font-weight: 600;
}

.fl-ln-filter__input:checked + .fl-ln-filter__chip.fl-ln-station {
  border-color: var(--fl-ln-c);
  background: var(--fl-ln-bg);
  color: var(--fl-ln-fg);
}

.fl-ln-filter__input:focus-visible + .fl-ln-filter__chip {
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-ln-filter__option:hover .fl-ln-filter__chip {
  border-color: var(--fl-ed-fg-muted);
}

.fl-ln-filter__count {
  color: inherit;
  font-variant-numeric: tabular-nums;
}
</style>
