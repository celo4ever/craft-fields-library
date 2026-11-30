<script setup lang="ts">
import type { ContrastFailure } from '../contrast';

/**
 * The texts of one render below WCAG AA (docs/specs/A11Y.md §3): each element with its two colours, its ratio and the
 * one AA asks, and, given editUrl, a link to the element in the preset's editor.
 */
defineProps<{ failures: ReadonlyArray<ContrastFailure>; editUrl?: (node: string | null) => string; presetName?: string }>();
</script>

<template>
  <ul class="fl-brand-contrast" data-contrast-failures>
    <li v-for="(failure, i) in failures" :key="i" class="fl-brand-contrast__item" :data-node="failure.node ?? ''">
      <span class="fl-brand-contrast__swatch" :style="{ background: failure.bg }" aria-hidden="true">
        <span class="fl-brand-contrast__ink" :style="{ background: failure.fg }"></span>
      </span>
      <span class="fl-brand-contrast__text">
        <span class="fl-brand-contrast__node">{{ failure.node ?? 'A text outside the elements' }}<template v-if="failure.count > 1"> ({{ failure.count }} texts)</template></span>
        <span class="fl-brand-contrast__ratio">{{ failure.ratio.toFixed(2) }}:1, needs {{ failure.required }}:1 · {{ failure.fg }} on {{ failure.bg }}</span>
      </span>
      <a
        v-if="editUrl"
        class="fl-brand-contrast__edit"
        :href="editUrl(failure.node)"
        :aria-label="`Edit ${failure.node ?? 'the preset'}${presetName ? ` in ${presetName}` : ''}`"
        data-action="edit-contrast"
      >Edit</a>
    </li>
  </ul>
</template>

<style scoped>
.fl-brand-contrast {
  display: grid;
  gap: 0.375rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-brand-contrast__item {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
  font-size: 0.75rem;
}

.fl-brand-contrast__swatch {
  display: flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 1.5rem;
  height: 1.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
}

.fl-brand-contrast__ink {
  width: 0.625rem;
  height: 0.625rem;
  border-radius: 50%;
}

.fl-brand-contrast__text {
  display: grid;
  flex: 1 1 auto;
  min-width: 0;
}

.fl-brand-contrast__node {
  overflow: hidden;
  font-family: var(--fl-ed-font-mono);
  color: var(--fl-ed-fg);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-brand-contrast__ratio {
  color: var(--fl-ed-fg-muted);
}

.fl-brand-contrast__edit {
  flex: none;
  display: inline-flex;
  align-items: center;
  min-height: 1.5rem;
  color: var(--fl-ed-accent);
}
</style>
