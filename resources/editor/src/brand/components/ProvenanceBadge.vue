<script setup lang="ts">
import { computed } from 'vue';
import { useBrandStore } from '../store';

/**
 * Where a token stands against the Brand's Figma file (docs/specs/BRAND-TOKENS.md §2, computed by the server): «Figma»
 * (as the file gave it), «Figma · edited» (changed in the Brand since), «Brand» (the Brand's own); nothing for a Brand
 * never loaded from Figma. A dot marks a change of it not saved yet.
 */
const props = defineProps<{ of: string }>();

const brand = useBrandStore();

const LABELS = { figma: 'Figma', edited: 'Figma · edited', brand: 'Brand' } as const;

const badge = computed(() => brand.badge(props.of));
const unsaved = computed(() => brand.changed(props.of));
</script>

<template>
  <span v-if="badge !== null || unsaved" class="fl-brand-badge" :class="badge === null ? '' : `fl-brand-badge--${badge}`" :data-provenance="badge ?? undefined" :data-badge-of="of">
    <template v-if="badge !== null">{{ LABELS[badge] }}</template>
    <span v-if="unsaved" class="fl-brand-badge__unsaved" data-unsaved><span aria-hidden="true">•</span><span class="fl-brand-badge__sr"> unsaved change</span></span>
  </span>
</template>

<style scoped>
/* A tag beside its label: never stretched by the grid or flex row it sits in. */
.fl-brand-badge {
  display: inline-flex;
  flex: none;
  align-self: center;
  justify-self: start;
  align-items: center;
  gap: 0.25rem;
  width: max-content;
  padding: 0 0.375rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
  font-size: 0.625rem;
  font-weight: 600;
  line-height: 1rem;
  letter-spacing: 0.02em;
  white-space: nowrap;
  vertical-align: middle;
}

/* The one worth seeing among many: a value the Brand changed since its Figma file gave it. */
.fl-brand-badge--edited {
  border-color: var(--fl-ed-station-review);
  background: var(--fl-ed-station-review-bg);
  color: var(--fl-ed-station-review-fg);
}

.fl-brand-badge--brand {
  border-style: dashed;
  background: transparent;
}

.fl-brand-badge__unsaved {
  color: var(--fl-ed-warning);
}

.fl-brand-badge__sr {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}
</style>
