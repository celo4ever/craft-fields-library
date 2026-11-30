<script setup lang="ts">
/**
 * The breakpoint tabs [owner §0.1.3] (N10, Q8): Base and the registry breakpoints, bound to the view
 * store's single `breakpoint` field, which also drives the preview width and the tree's viewport filter.
 * A dot marks the breakpoints where the selected node holds values.
 */
import { computed } from 'vue';
import { useViewStore } from '../store/view';

const props = withDefaults(defineProps<{ marked?: ReadonlySet<string> }>(), { marked: () => new Set<string>() });

const view = useViewStore();

const tabs = computed(() =>
  view.breakpoints.map((bp) => ({
    key: bp.key,
    short: bp.key === 'base' ? 'Base' : bp.key,
    title: bp.key === 'base' ? `Base: every size, from ${bp.label.toLowerCase()} up` : `${bp.label}: ${bp.minWidth} px and up`,
  })),
);
const caption = computed(() => {
  const tab = view.tab;
  if (tab === null) {
    return '';
  }
  return tab.key === 'base' ? 'Base · all sizes unless a larger breakpoint overrides' : `${tab.label} · ${tab.minWidth} px and up`;
});
</script>

<template>
  <div class="fl-bps">
    <div class="fl-bps__tabs" role="group" aria-label="Breakpoint">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        class="fl-bps__tab"
        :aria-pressed="view.breakpoint === tab.key"
        :title="tab.title"
        :data-bp="tab.key"
        @click="view.setBreakpoint(tab.key)"
      >
        {{ tab.short }}
        <span v-if="props.marked.has(tab.key)" class="fl-bps__mark" aria-hidden="true" />
        <span v-if="props.marked.has(tab.key)" class="fl-ed-visually-hidden">(has values)</span>
      </button>
    </div>
    <p class="fl-bps__caption" aria-live="polite">{{ caption }}</p>
  </div>
</template>

<style scoped>
.fl-bps {
  display: grid;
  gap: 0.25rem;
}

.fl-bps__tabs {
  display: flex;
  padding: 0.125rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-muted);
}

.fl-bps__tab {
  position: relative;
  flex: 1 1 0;
  min-height: 1.75rem;
  padding: 0 0.25rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  cursor: pointer;
}

.fl-bps__tab:hover {
  color: var(--fl-ed-fg);
}

.fl-bps__tab[aria-pressed='true'] {
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  box-shadow: var(--fl-ed-shadow-sm);
}

.fl-bps__mark {
  position: absolute;
  top: 0.25rem;
  right: 0.3125rem;
  width: 0.3125rem;
  height: 0.3125rem;
  border-radius: 50%;
  background: var(--fl-ed-accent);
}

.fl-bps__caption {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}
</style>
