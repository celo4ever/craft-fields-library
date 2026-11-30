<script setup lang="ts">
import { computed } from 'vue';
import StationBadge from './StationBadge.vue';
import { heldStations } from './board';
import type { Station } from './types';

/**
 * A Figma file's items by station (docs/figma/ASSEMBLY-LINE.md §7): one compact chip per station that holds an item,
 * in line order, each with its count and label; a dash when the line holds none of the file's items.
 */
const props = defineProps<{ counts: Readonly<Record<Station, number>> }>();

const held = computed(() => heldStations(props.counts));
</script>

<template>
  <ul v-if="held.length > 0" class="fl-ln-counts" aria-label="Stations" data-fl-station-counts>
    <li v-for="entry in held" :key="entry.key">
      <StationBadge :station="entry.key" :count="entry.count" />
    </li>
  </ul>
  <span v-else class="fl-ln-muted" data-fl-station-counts>—</span>
</template>

<style scoped>
.fl-ln-counts {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
