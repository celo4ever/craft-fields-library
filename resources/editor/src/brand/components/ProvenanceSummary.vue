<script setup lang="ts">
import { computed } from 'vue';
import { useBrandStore } from '../store';

/**
 * A card's Figma summary (docs/specs/BRAND-TOKENS.md §2): «From Figma · N edited» over the tokens it lists, nothing when
 * none of them came from the Brand's Figma file.
 */
const props = defineProps<{ keys: ReadonlyArray<string> }>();

const brand = useBrandStore();
const count = computed(() => brand.provenanceCount(props.keys));
</script>

<template>
  <span v-if="count.figma + count.edited > 0" class="fl-brand-summary" data-provenance-summary>
    From Figma · <span :class="{ 'fl-brand-summary__edited': count.edited > 0 }">{{ count.edited }} edited</span>
  </span>
</template>

<style scoped>
.fl-brand-summary {
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  white-space: nowrap;
}

.fl-brand-summary__edited {
  color: var(--fl-ed-station-review-fg);
  font-weight: 600;
}
</style>
