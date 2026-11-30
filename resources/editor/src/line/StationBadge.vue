<script setup lang="ts">
import { computed } from 'vue';
import './line.css';
import '../presets/ui/controls.css';
import { stationLabel } from './board';
import type { Station } from './types';

/**
 * An item's station on the import line (docs/figma/ASSEMBLY-LINE.md §1, §7) as a badge in the diagram's colour,
 * with its label, which a screen reader hears as «Station: To check.» beside the item's other marks; `count`, when
 * given, leads it instead (a station chip of a file's counts, «8 To check»).
 */
const props = withDefaults(defineProps<{ station: Station; count?: number | null }>(), { count: null });

const label = computed(() => stationLabel(props.station));
</script>

<template>
  <span class="fl-ln-station" :class="`fl-ln-station--${station}`" :data-station="station">
    <span class="fl-ln-station__dot" aria-hidden="true" />
    <template v-if="count !== null"><span class="fl-ln-station__count">{{ count }}</span> <span>{{ label }}</span></template>
    <template v-else><span class="fl-pl-visually-hidden">Station: </span>{{ label }}<span class="fl-pl-visually-hidden">.</span></template>
  </span>
</template>

<style scoped>
.fl-ln-station__count {
  font-variant-numeric: tabular-nums;
}
</style>
