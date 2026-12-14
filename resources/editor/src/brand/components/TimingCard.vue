<script setup lang="ts">
import { computed } from 'vue';
import BrandCard from './BrandCard.vue';
import TextField from './TextField.vue';
import { TIMING_TOKENS } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * The Motion tab's Timing card (PHP BrandTiming): the durations and curves a transition or a motion follows when its
 * preset names a token. A token still at the library's value says so, and follows the library when it improves; one
 * the Brand set offers the library's back.
 */
const brand = useBrandStore();
const timing = computed(() => (brand.draft as BrandModel).timing);
const disabled = computed(() => !brand.editable);
const rows = computed(() => TIMING_TOKENS.map((t) => ({ ...t, value: timing.value[t.token], own: timing.value[t.token] !== t.library })));
</script>

<template>
  <BrandCard title="Timing" heading-id="fl-brand-timing-title">
    <p class="fl-brand-timing__note">
      The durations and curves a transition or a motion follows when its preset names one of these. A token left at the library's value follows the library's improvements.
    </p>
    <div class="fl-brand-timing" data-timing>
      <div v-for="row in rows" :key="row.token" class="fl-brand-timing__row" :data-timing-token="row.token">
        <TextField
          :id="`fl-brand-timing-${row.token}`"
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
        <span v-if="!row.own" class="fl-brand-timing__library" data-timing-library>From the library</span>
        <button v-else-if="!disabled" type="button" class="fl-brand-timing__reset" data-action="timing-library" @click="brand.setTiming(row.token, row.library)">
          Use the library's ({{ row.kind === 'ms' ? `${row.library} ms` : row.library }})
        </button>
      </div>
    </div>
  </BrandCard>
</template>

<style scoped>
.fl-brand-timing__note {
  margin: 0 0 0.5rem;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-timing {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(14rem, 1fr));
  gap: 0.75rem 1rem;
}

.fl-brand-timing__library,
.fl-brand-timing__reset {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-timing__reset {
  padding: 0;
  border: 0;
  background: none;
  font-family: inherit;
  text-align: start;
  text-decoration: underline;
  cursor: pointer;
}

.fl-brand-timing__reset:hover {
  color: var(--fl-ed-accent);
}
</style>
