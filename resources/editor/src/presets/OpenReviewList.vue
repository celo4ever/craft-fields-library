<script setup lang="ts">
import './ui/controls.css';
import { type ImportMap, inSection, presetEditorUrl, type SectionUrls } from './imports';
import type { ReviewRow } from './types';

/**
 * The open reviews of a listing page's components (§7.4, E112), each linking to its preset's editor in its
 * component's section (imports names the imported ones) with the component and the note; nothing when
 * there are none.
 */
withDefaults(defineProps<{ reviews: ReadonlyArray<ReviewRow>; urls: SectionUrls; imports?: ImportMap }>(), { imports: () => ({}) });
</script>

<template>
  <section v-if="reviews.length > 0" class="fl-pl-index__reviews" data-fl-open-reviews>
    <h3 class="fl-pl-index__category-title">Open reviews</h3>
    <ul class="fl-pl-index__review-list">
      <li v-for="review in reviews" :key="review.presetUid">
        <a v-if="review.component" class="fl-pl-link" :href="presetEditorUrl(urls, inSection(imports, review.component), review.presetUid)">{{ review.presetName ?? review.presetUid }}</a>
        <span class="fl-pl-code"> · {{ review.component }}</span>
        <span v-if="review.note" class="fl-pl-index__note"> — {{ review.note }}</span>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.fl-pl-index__reviews {
  margin-top: 1.5rem;
}

.fl-pl-index__category-title {
  margin: 0 0 0.625rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-pl-index__review-list {
  margin: 0;
  padding-left: 1.125rem;
  font-size: 0.8125rem;
}

.fl-pl-index__note {
  color: var(--fl-ed-fg-muted);
}
</style>
