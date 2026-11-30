<script setup lang="ts">
import { useViewStore } from '../store/view';

/**
 * The editor's notice about how it opened (the view store's `notice`: a `?node=` naming no element of the
 * preset's component), in a polite live region, with a button that dismisses it.
 */
const view = useViewStore();
</script>

<template>
  <div class="fl-ed-view-notice-region" role="status" aria-live="polite">
    <p v-if="view.notice !== null" class="fl-ed-view-notice" data-fl-view-notice>
      <span>{{ view.notice }}</span>
      <button type="button" class="fl-ed-view-notice__dismiss" data-action="dismiss-view-notice" @click="view.say(null)">Dismiss</button>
    </p>
  </div>
</template>

<style scoped>
.fl-ed-view-notice-region:empty {
  display: none;
}

.fl-ed-view-notice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.75rem;
  margin: 0;
  padding: 0.5rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-warning);
  font-size: 0.8125rem;
}

.fl-ed-view-notice__dismiss {
  padding: 0.125rem 0.5rem;
  border: 1px solid currentColor;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: inherit;
  font: inherit;
  cursor: pointer;
}
</style>
