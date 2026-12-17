<script setup lang="ts">
import { computed } from 'vue';
import BrandCard from './BrandCard.vue';
import SwitchField from './SwitchField.vue';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * The Motion tab's Page transitions card (PHP BrandCss::PAGE_TRANSITION): one switch that makes the site's pages
 * crossfade into each other, at the Page duration and the Ease out curve of the Timing card. Off until a site turns it on.
 */
const brand = useBrandStore();
const on = computed(() => (brand.draft as BrandModel).pageTransition === true);
const disabled = computed(() => !brand.editable);
</script>

<template>
  <BrandCard title="Page transitions" heading-id="fl-brand-page-transition-title">
    <SwitchField
      id="fl-brand-page-transition"
      label="Crossfade between the site's pages"
      :model-value="on"
      :disabled="disabled"
      @update:model-value="(v) => brand.setPageTransition(v)"
    />
    <p class="fl-brand-page-transition__note" data-page-transition-note>
      The page a visitor opens fades in over the one they leave, at the Page duration and the Ease out curve above. Chrome, Edge, Safari and Firefox do it; a browser that doesn't opens the page as before, and a visitor who asks their system to reduce motion gets no fade. With it on, check that your pages still feel quick on a phone.
    </p>
  </BrandCard>
</template>

<style scoped>
.fl-brand-page-transition__note {
  margin: 0.5rem 0 0;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}
</style>
