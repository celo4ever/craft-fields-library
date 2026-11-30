<script setup lang="ts">
import { computed, defineAsyncComponent, ref, useId } from 'vue';
import './ui/controls.css';
import ComponentGroups from './ComponentGroups.vue';
import ImportDialog from './ImportDialog.vue';
import OpenReviewList from './OpenReviewList.vue';
import { gridUrl } from './imports';
import { buildUrl } from '../api/http';
import { groupOf, isSingleNode, listedEntries, previewUrl, searchPresets } from './listing';
import { useListing } from './state';
import type { CardGroup, ComponentGroup, GroupCard, ListingComponent } from './types';

// Loaded when first opened: only an admin in devMode sees it.
const NewComponentDialog = defineAsyncComponent(() => import('./NewComponentDialog.vue'));

/**
 * The presets index (§7.1, E86, E87, §0.2.17): every component in the sidebar's blocks, the library's by manifest
 * category, then «Custom», the components the site made in code, then what came from Figma (an import or a detached
 * one), a group per Figma file, «Imported · <file name>», by file name and then name, as the style grids group their
 * presets; each card shows what the component looks like (a library component's
 * skeleton, the site's own its default preset) and opens its grid (an import's is under Imports, gridUrl()), with an
 * open-review badge that links to the grid filtered on open reviews. A component's layer variant (a popup) has a card
 * of its own after it, opening its grid of that variant (listedEntries()). A search box finds components by name or handle,
 * a filter keeps only those with open reviews, and their open reviews are listed with their notes. Import is offered
 * when presets can be written, and New component (Structure mode) to an admin in devMode.
 */

const listing = useListing();
const id = useId();
const onlyOpen = ref(false);
const query = ref('');
const importing = ref(false);
const creating = ref(false);

/** What the index lists: every component, and each of its layer variants (a popup) after it. */
const entries = computed(() => listedEntries(listing.components));
const shown = computed(() => searchPresets(entries.value.filter((item) => !onlyOpen.value || item.openReviews > 0), query.value));
const searching = computed(() => query.value.trim() !== '');

/**
 * @pre none.
 * @post Returns item's preview frame when it is the site's own (custom or imported) and has a preset, else null: a
 *       library component draws its skeleton.
 */
function thumbOf(item: ListingComponent): GroupCard['thumb'] {
  if (groupOf(item) === 'library' || !item.preview) {
    return null;
  }
  const element = isSingleNode(item, item.preview.variant);
  return { src: previewUrl(listing.boot.urls.preview, item.preview.uid, element ? { transparent: 1 } : {}), mode: element ? 'element' : 'page' };
}

/**
 * @pre none.
 * @post Returns the cards of items, each linking to its grid (a layer's entry to its component's grid of that variant),
 *       with its preview frame where thumbOf() gives one.
 */
function cards(items: ReadonlyArray<ListingComponent>): CardGroup['cards'] {
  return items.map((item) => ({
    key: item.variant ? `${item.handle}/${item.variant}` : item.handle,
    item,
    href: item.variant ? buildUrl(gridUrl(listing.boot.urls, item), '', { variant: item.variant }) : gridUrl(listing.boot.urls, item),
    thumb: thumbOf(item),
  }));
}

/**
 * @pre none.
 * @post Returns -1, 0 or 1 as a sorts before, with or after b, lower-cased and by code unit, as the sidebar's Twig sorts.
 */
function compare(a: string, b: string): number {
  const [x, y] = [a.toLowerCase(), b.toLowerCase()];
  return x < y ? -1 : x > y ? 1 : 0;
}

/**
 * @pre none.
 * @post Returns the shown components of group, by Figma file name (the imported ones), then name, in the sidebar's order.
 */
function members(group: ComponentGroup): ListingComponent[] {
  return shown.value
    .filter((item) => groupOf(item) === group)
    .sort((a, b) => compare(a.origin?.fileName ?? '', b.origin?.fileName ?? '') || compare(a.name, b.name));
}

/**
 * @pre none.
 * @post Returns the shown imported components a group per Figma file, «Imported · <file name>» keyed by its file key, in
 *       members()' order; a component with no origin record in a group «Imported» first.
 */
function importedGroups(): CardGroup[] {
  const groups = new Map<string, { label: string; items: ListingComponent[] }>();
  for (const item of members('imported')) {
    const key = item.origin ? `imported:${item.origin.fileKey}` : 'imported';
    const group = groups.get(key) ?? { label: item.origin ? `Imported · ${item.origin.fileName}` : 'Imported', items: [] };
    group.items.push(item);
    groups.set(key, group);
  }
  return [...groups].map(([key, group]) => ({ key, label: group.label, cards: cards(group.items) }));
}

const groups = computed<CardGroup[]>(() =>
  [
    ...listing.boot.categories.map((category) => ({
      key: category.key,
      label: category.label,
      cards: cards(shown.value.filter((item) => groupOf(item) === 'library' && item.category === category.key)),
    })),
    { key: 'custom', label: 'Custom', cards: cards(members('custom')) },
    ...importedGroups(),
  ].filter((group) => group.cards.length > 0),
);

const openReviews = computed(() => listing.reviews.filter((review) => review.status === 'open'));
const total = computed(() => entries.value.length);
const countText = computed(() => {
  const all = `${total.value} component${total.value === 1 ? '' : 's'}`;
  return searching.value || onlyOpen.value ? `${shown.value.length} of ${all}` : all;
});
const totalOpen = computed(() => listing.components.reduce((sum, item) => sum + item.openReviews, 0));
</script>

<template>
  <section class="fl-pl-index" :aria-labelledby="`fl-pl-index-title-${id}`" data-fl-index>
    <header class="fl-pl-index__toolbar">
      <h2 :id="`fl-pl-index-title-${id}`" class="fl-pl-index__title">Components</h2>
      <span class="fl-pl-index__total" data-fl-index-count>{{ countText }}</span>
      <label class="fl-pl-visually-hidden" :for="`fl-pl-index-search-${id}`">Search components</label>
      <input :id="`fl-pl-index-search-${id}`" v-model="query" class="fl-pl-input fl-pl-index__search" type="search" placeholder="Search components" data-field="search" />
      <label class="fl-pl-index__filter">
        <input v-model="onlyOpen" type="checkbox" data-field="only-open" />
        Only with open reviews ({{ totalOpen }})
      </label>
      <button v-if="listing.canEdit" type="button" class="fl-pl-btn" data-action="import" @click="importing = true">Import…</button>
      <button v-if="listing.canEdit && listing.boot.structure === true" type="button" class="fl-pl-btn" data-action="new-component" @click="creating = true">New component…</button>
    </header>

    <p v-if="groups.length === 0" class="fl-pl-index__empty" data-fl-empty>
      {{ searching ? `No component matches “${query.trim()}”.` : 'No component has an open review.' }}
    </p>

    <ComponentGroups :groups="groups" />

    <OpenReviewList :reviews="openReviews" :urls="listing.boot.urls" :imports="listing.imports" />

    <ImportDialog v-if="listing.canEdit" :open="importing" @close="importing = false" />
    <NewComponentDialog v-if="creating" :open="creating" @close="creating = false" />
  </section>
</template>

<style scoped>
.fl-pl-index__toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.5rem 1.25rem;
  margin-bottom: 1.25rem;
}

.fl-pl-index__title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 600;
}

.fl-pl-index__total {
  margin-right: auto;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-pl-index__search {
  width: min(16rem, 100%);
}

.fl-pl-index__filter {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  font-size: 0.8125rem;
}

.fl-pl-index__empty {
  color: var(--fl-ed-fg-muted);
}
</style>
