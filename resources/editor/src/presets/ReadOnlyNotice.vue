<script setup lang="ts">
import { computed } from 'vue';
import { useBootStore } from '../store/boot';

/**
 * The editor's read-only notice (§7.3, N6, Q2), for the shell's `notice` slot: Craft's wording and
 * gear-slash icon, rendered only when the boot store says `canEdit === false` (allowAdminChanges off);
 * otherwise it renders nothing. It takes no props: an optional boolean prop would be cast to false when
 * absent and show the notice on editable pages.
 */
const boot = useBootStore();
const show = computed(() => boot.canEdit === false);
</script>

<template>
  <p v-if="show" class="fl-pl-readonly" role="note" data-fl-readonly>
    <svg class="fl-pl-readonly__icon" viewBox="0 0 20 20" width="16" height="16" aria-hidden="true">
      <path
        d="M10 6.75a3.25 3.25 0 1 0 0 6.5 3.25 3.25 0 0 0 0-6.5Zm7 3.25-1.7-.6a5.6 5.6 0 0 0-.5-1.2l.8-1.6-1.4-1.4-1.6.8a5.6 5.6 0 0 0-1.2-.5L10.8 3H9.2l-.6 1.7a5.6 5.6 0 0 0-1.2.5l-1.6-.8-1.4 1.4.8 1.6a5.6 5.6 0 0 0-.5 1.2L3 9.2v1.6l1.7.6c.1.4.3.8.5 1.2l-.8 1.6 1.4 1.4 1.6-.8c.4.2.8.4 1.2.5l.6 1.7h1.6l.6-1.7c.4-.1.8-.3 1.2-.5l1.6.8 1.4-1.4-.8-1.6c.2-.4.4-.8.5-1.2l1.7-.6Z"
        fill="none"
        stroke="currentColor"
        stroke-width="1.2"
        stroke-linejoin="round"
      />
      <path d="M3 3l14 14" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />
    </svg>
    <span><strong>Read-only:</strong> changes to these settings aren’t permitted in this environment.</span>
  </p>
</template>

<style scoped>
.fl-pl-readonly {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  margin: 0;
  padding: 0.375rem 0.75rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-notice-bg);
  color: var(--fl-ed-notice);
  font-size: 0.8125rem;
  line-height: 1.3;
}

.fl-pl-readonly__icon {
  flex: none;
}
</style>
