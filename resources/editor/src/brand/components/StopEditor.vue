<script setup lang="ts">
import { computed, ref } from 'vue';
import ColorField from './ColorField.vue';
import { groupStops } from '../model';
import { STOP_NAMES } from '../scale';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * A colour group's ten stops, one strip of swatches named by their stop, each a button that opens it for editing on
 * its own (decision 3 of BRAND-TOKENS.md §12: a stop a Figma file gave is edited as a stop, the others kept). The
 * group's colour above still generates all ten; when the stops came from Figma, one line says so.
 */
const props = defineProps<{ group: string; label: string; disabled: boolean }>();

const brand = useBrandStore();
const open = ref<string | null>(null);
const stops = computed(() => groupStops(brand.draft as BrandModel, props.group));
const fromFigma = computed(() => STOP_NAMES.some((stop) => brand.provenance[`color:${props.group}-${stop}`] !== undefined));

/**
 * @pre stop is one of the group's stops.
 * @post That stop is open for editing, or closed when it was.
 */
function toggle(stop: string): void {
  open.value = open.value === stop ? null : stop;
}
</script>

<template>
  <div class="fl-brand-stops" :data-stops="group">
    <div class="fl-brand-stops__row" role="group" :aria-label="`${label} stops`">
      <button
        v-for="stop in STOP_NAMES"
        :key="stop"
        type="button"
        class="fl-brand-stops__stop"
        :aria-pressed="open === stop ? 'true' : 'false'"
        :aria-label="`${label} ${stop}: ${stops[stop] ?? 'none'}`"
        :title="`${stop}: ${stops[stop] ?? 'none'}`"
        :data-stop="stop"
        @click="toggle(stop)"
      >
        <span class="fl-brand-stops__swatch" :style="stops[stop] ? { background: stops[stop] } : undefined" aria-hidden="true" />
        <span class="fl-brand-stops__name" aria-hidden="true">{{ stop }}</span>
      </button>
    </div>
    <p v-if="fromFigma" class="fl-brand-stops__help">These stops came from Figma: open one to change it alone; the colour above regenerates all ten.</p>
    <div v-if="open !== null" class="fl-brand-stops__edit">
      <ColorField
        :id="`fl-brand-stop-${group}-${open}`"
        :label="`${label} ${open}`"
        :model-value="stops[open] ?? '#000000'"
        :chips="false"
        :disabled="disabled"
        :provenance="`color:${group}-${open}`"
        @update:model-value="(v) => brand.setStop(`${group}-${open}`, v)"
      />
      <button type="button" class="fl-brand-stops__close" data-action="close-stop" @click="open = null">Done</button>
    </div>
  </div>
</template>

<style scoped>
.fl-brand-stops {
  display: grid;
  gap: 0.5rem;
}

.fl-brand-stops__row {
  display: grid;
  grid-template-columns: repeat(10, minmax(0, 1fr));
  gap: 0.25rem;
}

.fl-brand-stops__stop {
  display: grid;
  gap: 0.1875rem;
  min-width: 0;
  padding: 0;
  border: 0;
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  cursor: pointer;
}

.fl-brand-stops__swatch {
  display: block;
  height: 1.75rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  box-shadow: var(--fl-ed-swatch-ring);
}

.fl-brand-stops__name {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.625rem;
  line-height: 1;
  text-align: center;
}

.fl-brand-stops__stop:hover .fl-brand-stops__name,
.fl-brand-stops__stop[aria-pressed='true'] .fl-brand-stops__name {
  color: var(--fl-ed-fg);
}

.fl-brand-stops__stop[aria-pressed='true'] .fl-brand-stops__swatch {
  outline: 2px solid var(--fl-ed-fg);
  outline-offset: 1px;
}

.fl-brand-stops__stop:focus-visible {
  outline: none;
  box-shadow: none;
}

.fl-brand-stops__stop:focus-visible .fl-brand-stops__swatch {
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-brand-stops__help {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}

.fl-brand-stops__edit {
  display: flex;
  flex-wrap: wrap;
  align-items: end;
  gap: 0.5rem;
  padding: 0.625rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
}

.fl-brand-stops__close {
  height: var(--fl-ed-control-height);
  padding: 0 0.75rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}
</style>
