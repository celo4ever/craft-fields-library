<script setup lang="ts">
import { computed } from 'vue';
import './line.css';
import '../presets/ui/controls.css';
import CommandList from './CommandList.vue';
import StationBadge from './StationBadge.vue';
import { figmaStatusText } from './board';
import { figmaNodeUrl } from '../presets/imports';
import type { LineRow } from './types';

/**
 * A component set the import line holds that no package imports yet (docs/figma/ASSEMBLY-LINE.md §7): its name
 * linking to its review page, its station, how Figma marks it, its node in Figma and the commands that import it.
 * It has no presets, so it is no component card.
 */
const props = defineProps<{ row: LineRow }>();

const name = computed(() => props.row.name ?? `Node ${props.row.nodeId}`);
</script>

<template>
  <article class="fl-ln-set" :data-node="row.nodeId" data-fl-unimported>
    <header class="fl-ln-set__head">
      <h4 class="fl-ln-set__name">
        <a class="fl-ln-set__link" :href="row.review">{{ name }}</a>
      </h4>
      <StationBadge :station="row.station" />
    </header>
    <p class="fl-ln-set__meta">
      Not imported yet · Figma: {{ figmaStatusText(row.figmaStatus).toLowerCase() }}
      <template v-if="row.openProblems > 0"> · {{ row.openProblems }} problem{{ row.openProblems === 1 ? '' : 's' }} to fix</template>
    </p>
    <a class="fl-pl-link fl-ln-set__figma" :href="figmaNodeUrl(row.fileKey, row.nodeId)" target="_blank" rel="noopener" data-link="figma-node">
      Figma node<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span>
    </a>
    <CommandList :commands="row.commands" :name="name" />
  </article>
</template>

<style scoped>
.fl-ln-set {
  display: grid;
  gap: 0.375rem;
  height: 100%;
  box-sizing: border-box;
  padding: 0.875rem 1rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
}

.fl-ln-set:focus-within {
  border-color: var(--fl-ed-fg-muted);
}

.fl-ln-set__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.375rem 0.75rem;
}

.fl-ln-set__name {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
}

.fl-ln-set__link {
  color: inherit;
  text-decoration: none;
}

.fl-ln-set__link:hover {
  color: var(--fl-ed-accent);
  text-decoration: underline;
}

.fl-ln-set__meta {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-ln-set__figma {
  justify-self: start;
  font-size: 0.8125rem;
}
</style>
