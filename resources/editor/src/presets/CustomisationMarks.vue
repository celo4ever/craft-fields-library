<script setup lang="ts">
import { computed } from 'vue';
import './ui/controls.css';
import type { Customisation, CustomisationMark } from './types';

/**
 * How the site customises a component in code (docs/specs/P2-CONTRACTS.md §1.6), as chips: its own, a fork, or a
 * variant's template the site ejected, wraps or replaces, each named with its variants where the component has
 * several, and «Original changed» when an original the site copied moved on since (`components/check` says what).
 * A detached import is marked «Detached»: it came from Figma, and the site's code holds it now.
 */
const props = defineProps<{ customisation: Customisation; variantCount: number }>();

const LABELS: Record<CustomisationMark, { label: string; title: string; customised?: false }> = {
  own: { label: 'Own', title: "A component of the site's own (fields-library/components)." },
  detached: { label: 'Detached', title: "Imported from Figma and detached: its files are the site's to edit, and the importer no longer rebuilds it.", customised: false },
  fork: { label: 'Fork', title: "The site's fork of the library's component (fields-library/components)." },
  ejected: { label: 'Ejected', title: "The site's copy of its template renders it (templates/_fl)." },
  wrapped: { label: 'Wrapped', title: 'A site template wraps its template (templates/_fl).' },
  override: { label: 'Override', title: 'A site template replaces its template, with no record of its original (templates/_fl).' },
};

const chips = computed(() =>
  props.customisation.marks.map((mark) => {
    const variants = props.variantCount > 1 ? (props.customisation.variants[mark] ?? []) : [];
    return { mark, label: variants.length > 0 ? `${LABELS[mark].label}: ${variants.join(', ')}` : LABELS[mark].label, title: LABELS[mark].title, customised: LABELS[mark].customised ?? true };
  }),
);
</script>

<template>
  <span class="fl-pl-marks" data-fl-customisation>
    <span v-for="chip in chips" :key="chip.mark" class="fl-pl-badge fl-pl-badge--default" :title="chip.title" :data-fl-mark="chip.mark"><span v-if="chip.customised" class="fl-pl-visually-hidden">Customised: </span>{{ chip.label }}</span>
    <span v-if="customisation.originalChanged" class="fl-pl-badge fl-pl-badge--open" title="An original the site copied changed since: run craft fields-library/components/check." data-fl-mark="original-changed">Original changed</span>
  </span>
</template>

<style scoped>
.fl-pl-marks {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 0.25rem;
}
</style>
