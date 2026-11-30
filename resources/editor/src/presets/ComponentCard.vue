<script setup lang="ts">
import { computed } from 'vue';
import './ui/controls.css';
import { buildUrl } from '../api/http';
import CustomisationMarks from './CustomisationMarks.vue';
import { skeletonFor } from './skeletons';
import ComponentSkeleton from './ui/ComponentSkeleton.vue';
import PresetThumb from './ui/PresetThumb.vue';
import type { GroupCard, ListingComponent } from './types';

/**
 * One component's card on the presets index (§7.1, E86, E87): what the component looks like, then its name, the whole
 * card linking to its grid. A library component draws the skeleton its manifest's icon names (skeletons.ts); the
 * site's own components show their default preset (`thumb`), since no skeleton draws a design the library does not
 * know, drawn over its category's skeleton, which shows while the preview loads. Under the name, the marks of how the
 * site customises the component in code, the `badge` slot's marks, an
 * open-review badge that links to the grid filtered on open reviews and, for an import, its Figma node in a new tab.
 */
const props = defineProps<{ item: ListingComponent; href: string; figmaNode?: string | null; thumb?: GroupCard['thumb'] }>();

defineSlots<{ badge?: () => unknown }>();

const sketch = computed(() => skeletonFor(props.item.icon, props.item.category));
const visual = computed(() => (props.thumb ? 'preview' : sketch.value.skeleton.canvas === 'specimen' ? 'specimen' : 'page'));
</script>

<template>
  <article class="fl-pl-index__card" :data-component="item.handle" :data-variant="item.variant">
    <div class="fl-pl-index__visual" :class="`fl-pl-index__visual--${visual}`" :data-fl-visual="visual" aria-hidden="true">
      <div class="fl-pl-index__page">
        <ComponentSkeleton :class="{ 'fl-pl-index__under': thumb }" :skeleton="sketch.skeleton" :name="sketch.key" />
        <PresetThumb v-if="thumb" class="fl-pl-index__over" :src="thumb.src" :label="`Preview of ${item.name}`" :mode="thumb.mode" :frame-height="800" />
      </div>
    </div>
    <div class="fl-pl-index__body">
      <h4 class="fl-pl-index__name">
        <a class="fl-pl-index__link" :href="href" data-link="grid">{{ item.name }}</a>
      </h4>
      <div v-if="$slots.badge || item.customisation" class="fl-pl-index__marks" data-fl-card-badge>
        <CustomisationMarks v-if="item.customisation" :customisation="item.customisation" :variant-count="item.variants.length" />
        <slot name="badge" />
      </div>
      <a v-if="item.openReviews > 0" class="fl-pl-badge fl-pl-badge--open fl-pl-index__above" :href="buildUrl(href, '', { review: 'open' })" data-badge="open-reviews">
        {{ item.openReviews }} open review{{ item.openReviews === 1 ? '' : 's' }}
      </a>
      <a v-if="figmaNode" class="fl-pl-link fl-pl-index__above fl-pl-index__figma" :href="figmaNode" target="_blank" rel="noopener" data-link="figma-node">
        Figma node<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span>
      </a>
    </div>
  </article>
</template>

<style scoped>
.fl-pl-index__card {
  position: relative;
  display: flex;
  flex-direction: column;
  height: 100%;
  box-sizing: border-box;
  overflow: hidden;
  border: 1px solid var(--fl-ed-border);
  border-radius: calc(var(--fl-ed-radius) + 3px);
  background: var(--fl-ed-bg);
  transition:
    border-color 0.16s ease,
    box-shadow 0.16s ease;
}

.fl-pl-index__card:hover,
.fl-pl-index__card:focus-within {
  border-color: var(--fl-ed-border-strong);
  box-shadow: var(--fl-ed-shadow-raised);
}

.fl-pl-index__card:has(.fl-pl-index__link:focus-visible) {
  box-shadow: var(--fl-ed-focus-ring);
}

/* The thumbnail: a little page on the editor's subtle ground, or a style on the dotted specimen canvas. */
.fl-pl-index__visual {
  padding: 0.75rem 0.875rem 0;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg-subtle);
}

.fl-pl-index__page {
  position: relative;
  overflow: hidden;
  aspect-ratio: 160 / 100;
  border-radius: 4px 4px 0 0;
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow-page);
  transition: transform 0.16s ease;
}

/* A preset shorter than its frame ends on the page's white, not on the thumbnail's loading ground. */
/* A site component's preview covers its skeleton once it has loaded; until then the skeleton shows through. */
.fl-pl-index__under {
  position: absolute;
  inset: 0;
}

.fl-pl-index__page :deep(.fl-pl-thumb) {
  position: relative;
  background: transparent;
}

.fl-pl-index__page :deep(.fl-pl-thumb--loaded) {
  background: var(--fl-ed-bg);
}

.fl-pl-index__card:hover .fl-pl-index__page,
.fl-pl-index__card:focus-within .fl-pl-index__page {
  transform: translateY(-2px);
}

.fl-pl-index__visual--specimen {
  padding-bottom: 0.75rem;
  background-image: radial-gradient(var(--fl-ed-specimen-dot) 0.8px, transparent 0.9px);
  background-size: 9px 9px;
}

.fl-pl-index__visual--specimen .fl-pl-index__page {
  border-radius: 0;
  background: transparent;
  box-shadow: none;
}

.fl-pl-index__body {
  display: flex;
  flex: 1;
  flex-wrap: wrap;
  align-items: center;
  align-content: flex-start;
  gap: 0.375rem 0.5rem;
  padding: 0.625rem 0.875rem 0.75rem;
}

.fl-pl-index__name {
  margin: 0;
  margin-right: auto;
  font-size: 0.875rem;
  font-weight: 600;
}

.fl-pl-index__link {
  color: inherit;
  text-decoration: none;
}

/* The card carries the focus ring, so the link draws none of its own. */
.fl-pl-index__link:focus-visible {
  outline: none;
  box-shadow: none;
}

/* The name's link covers the whole card; the badges and links above it stay their own targets. */
.fl-pl-index__link::after {
  content: '';
  position: absolute;
  inset: 0;
}

.fl-pl-index__card:hover .fl-pl-index__link {
  color: var(--fl-ed-accent);
}

.fl-pl-index__marks {
  position: relative;
  z-index: 1;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.5rem;
  font-size: 0.8125rem;
}

.fl-pl-index__above {
  position: relative;
  z-index: 1;
  text-decoration: none;
}

.fl-pl-index__figma {
  font-size: 0.8125rem;
}

@media (prefers-reduced-motion: reduce) {
  .fl-pl-index__card,
  .fl-pl-index__page {
    transition: none;
  }

  .fl-pl-index__card:hover .fl-pl-index__page,
  .fl-pl-index__card:focus-within .fl-pl-index__page {
    transform: none;
  }
}
</style>
