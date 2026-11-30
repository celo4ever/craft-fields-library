<script setup lang="ts">
import { computed } from 'vue';
import '../presets/ui/controls.css';
import { useListing } from '../presets/state';

/**
 * «Check Figma» (docs/figma/ASSEMBLY-LINE.md §4, §7): reads a Figma file's Ready for dev marks and the fingerprints
 * of its sets, so the stations follow the design. While it runs the button says so and is aria-disabled, not
 * disabled, so the keyboard focus stays on it; the result goes to the page's status region.
 */
const props = withDefaults(defineProps<{ fileKey: string; fileName: string; small?: boolean }>(), { small: false });

const listing = useListing();
const busy = computed(() => listing.syncing.includes(props.fileKey));

/**
 * @pre none.
 * @post The file is synced unless a sync of it is running.
 */
async function run(): Promise<void> {
  if (!busy.value) {
    await listing.syncFile(props.fileKey);
  }
}
</script>

<template>
  <button
    type="button"
    class="fl-pl-btn fl-ln-sync"
    :class="{ 'fl-pl-btn--small': small, 'is-busy': busy }"
    :aria-disabled="busy ? 'true' : undefined"
    :aria-busy="busy ? 'true' : undefined"
    :aria-label="`${busy ? 'Checking Figma…' : 'Check Figma'}: ${fileName}`"
    data-action="sync"
    :data-file="fileKey"
    @click="run"
  >
    <span v-if="busy" class="fl-ln-sync__spinner" aria-hidden="true" />
    {{ busy ? 'Checking Figma…' : 'Check Figma' }}
  </button>
</template>

<style scoped>
.fl-ln-sync {
  gap: 0.375rem;
  white-space: nowrap;
}

.fl-ln-sync.is-busy {
  cursor: progress;
  opacity: 0.75;
}

.fl-ln-sync__spinner {
  width: 0.75rem;
  height: 0.75rem;
  border: 2px solid var(--fl-ed-border-strong);
  border-top-color: var(--fl-ed-fg);
  border-radius: 50%;
  animation: fl-ln-spin 0.8s linear infinite;
}

@keyframes fl-ln-spin {
  to {
    transform: rotate(360deg);
  }
}

@media (prefers-reduced-motion: reduce) {
  .fl-ln-sync__spinner {
    animation: none;
  }
}
</style>
