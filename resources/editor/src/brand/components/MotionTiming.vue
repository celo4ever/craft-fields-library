<script setup lang="ts">
import { computed } from 'vue';
import CurveChips from './CurveChips.vue';
import TextField from './TextField.vue';
import { TIMING_TOKENS } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel, TimingToken } from '../types';

/**
 * The Brand's timing tokens (PHP BrandTiming), in the Rhythm's block of the motion system (docs/specs/MOTION-SYSTEM.md
 * §8): the durations and curves a preset's transition or motion follows when it names one, and the rhythm on Auto. A
 * token at the library's value says so and follows the library when it improves; one the Brand set offers the
 * library's back. A curve offers its named curves. Every change emits changed, which replays the rhythm's demo.
 */
const emit = defineEmits<{ changed: [] }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const timing = computed(() => TIMING_TOKENS.map((t) => ({ ...t, value: d.value.timing[t.token], own: d.value.timing[t.token] !== t.library })));

/**
 * @pre token is a timing token; value its kind's.
 * @post The token is value, and changed is emitted.
 */
function put(token: TimingToken, value: number | string): void {
  brand.setTiming(token, value);
  emit('changed');
}
</script>

<template>
  <div class="fl-motion-timing" data-timing>
    <p class="fl-motion-timing__note">
      The durations and curves a preset's transition or motion follows when it names one of these, and the rhythm on Auto. A token left at the library's value follows the library's improvements.
    </p>
    <div class="fl-motion-timing__fields">
      <div v-for="row in timing" :key="row.token" class="fl-motion-timing__field" :class="{ 'is-wide': row.kind === 'curve' }" :data-timing-token="row.token">
        <CurveChips v-if="row.kind === 'curve'" :value="row.value" :label="row.label" :disabled="disabled" @pick="(curve) => put(row.token, curve)" />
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
          @update:model-value="(v) => put(row.token, row.kind === 'ms' ? Number(v) : v)"
        />
        <span v-if="!row.own" class="fl-motion-timing__library" data-timing-library>From the library</span>
        <button v-else-if="!disabled" type="button" class="fl-motion-timing__reset" data-action="timing-library" @click="put(row.token, row.library)">
          Use the library's ({{ row.kind === 'ms' ? `${row.library} ms` : row.library }})
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-motion-timing {
  display: grid;
  gap: 0.5rem;
}

.fl-motion-timing__note {
  margin: 0;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-timing__fields {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(10rem, 1fr));
  gap: 0.625rem 0.75rem;
}

.fl-motion-timing__field {
  display: grid;
  align-content: start;
  gap: 0.25rem;
  min-width: 0;
}

.fl-motion-timing__field.is-wide {
  grid-column: 1 / -1;
}

.fl-motion-timing__library {
  display: block;
  margin-top: 0.25rem;
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-motion-timing__reset {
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

.fl-motion-timing__reset:hover {
  color: var(--fl-ed-fg);
}
</style>
