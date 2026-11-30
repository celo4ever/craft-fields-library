<script setup lang="ts">
import { computed, ref, shallowRef, useId } from 'vue';
import './ui/controls.css';
import CreateDialog from './CreateDialog.vue';
import CustomisationMarks from './CustomisationMarks.vue';
import DeleteDialog from './DeleteDialog.vue';
import DetailsDialog from './DetailsDialog.vue';
import ImportDialog from './ImportDialog.vue';
import PresetCard from './PresetCard.vue';
import ReviewDialog from './ReviewDialog.vue';
import StationBadge from '../line/StationBadge.vue';
import { reviewHref } from './imports';
import { listedPresets, listingLayout, originGroups, passesReviewFilter, reviewOf, searchPresets, sectionGroups, sortPresets, type PresetGroup } from './listing';
import { useListing } from './state';
import type { CardAction, Customisation, ImportSource, ListingManifest, ReviewFilter } from './types';
import type { Preset } from '../types/preset';
import SelectMenu from './ui/SelectMenu.vue';

/**
 * A component's presets (§7.1, §7.2): a thumbnail grid (E88), a list for the styles category (E89), or for
 * section the presets grouped as Default and Band (E91, sectionGroups()). A layer variant's presets (a popup's) are a
 * grid of their own (boot.variant, listedPresets()), titled by the variant, which New preset creates in; the component's
 * grid lists the rest.
 * Multi-variant components are grouped by variant; a single-variant one's presets that figma/styles made from a Figma
 * file come after the rest, a group per file, «Imported · <file name>» (originGroups()). A search box and a review filter (all, open, resolved,
 * none; the `review` query sets the first one) narrow the list. Create, import and every card write are
 * hidden while read-only; review stays. An imported component's grid says which Figma file it came from,
 * with a link to its node in Figma, and its station on the import line with «Review this import», its default preset's
 * editor on the Review tab (reviewHref()); a component
 * the site customises in code says how (CustomisationMarks).
 */
const props = defineProps<{ manifest: ListingManifest; initialFilter?: ReviewFilter; source?: ImportSource | null; customisation?: Customisation | null }>();

const listing = useListing();
const id = useId();
const variant = computed(() => listing.boot.variant ?? null);
const layout = computed(() => (variant.value !== null ? 'grid' : listingLayout(props.manifest)));
/** The manifest as the grid lists it: its layer variant alone, or every variant but its layers. */
const listedManifest = computed<ListingManifest>(() => ({
  ...props.manifest,
  variants: props.manifest.variants.filter((item) => (variant.value !== null ? item.name === variant.value : item.layer !== true)),
}));
const listed = computed(() => listedPresets(listing.presets, props.manifest, variant.value));
const title = computed(() => (variant.value !== null ? (listedManifest.value.variants[0]?.label ?? props.manifest.name) : props.manifest.name));
const query = ref('');
const filter = ref<ReviewFilter>(props.initialFilter ?? 'all');
/** The review filter's choices. */
const REVIEW_FILTERS: ReadonlyArray<{ value: ReviewFilter; label: string }> = [
  { value: 'all', label: 'All presets' },
  { value: 'open', label: 'Open reviews' },
  { value: 'resolved', label: 'Resolved reviews' },
  { value: 'none', label: 'Never reviewed' },
];

type Dialog = 'create' | 'import' | 'details' | 'duplicate' | 'delete' | 'review' | null;
const dialog = ref<Dialog>(null);
const target = shallowRef<Preset | null>(null);
const createFrom = ref<string | null>(null);

const visible = computed(() =>
  searchPresets(listed.value, query.value).filter((preset) => passesReviewFilter(reviewOf(listing.reviews, preset.uid), filter.value)),
);

const groups = computed<Array<PresetGroup<Preset>>>(() => {
  if (layout.value === 'sections') {
    return sectionGroups(visible.value, listedManifest.value);
  }
  if (listedManifest.value.variants.length < 2) {
    return originGroups(visible.value, listing.boot.styleOrigins ?? []);
  }
  return listedManifest.value.variants
    .map((variant) => ({ key: variant.name, label: variant.label, presets: sortPresets(visible.value.filter((p) => p.variant === variant.name)) }))
    .filter((group) => group.presets.length > 0);
});

const openCount = computed(() => listing.reviews.filter((review) => review.status === 'open').length);

/**
 * @pre none; allowed while read-only.
 * @post The preset file of preset (with the presets it uses), or of the component's presets when preset is null, is
 *       downloaded as presets-<component>[-<handle>]-<YYYY-MM-DD>.json; a refusal downloads nothing.
 */
async function exportFile(preset: Preset | null): Promise<void> {
  const file = await listing.exportPresets(preset);
  if (file === null) {
    return;
  }
  const url = URL.createObjectURL(new Blob([`${JSON.stringify(file, null, 2)}\n`], { type: 'application/json' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = `presets-${props.manifest.handle}${preset !== null ? `-${preset.handle}` : ''}-${file.savedAt.slice(0, 10)}.json`;
  document.body.append(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

/**
 * @pre a card emitted action for preset.
 * @post The matching dialog opens, or the default flag is toggled.
 */
function onAction(action: CardAction, preset: Preset): void {
  target.value = preset;
  switch (action) {
    case 'default':
      void listing.setDefault(preset, !preset.isDefault);
      return;
    case 'new-from':
      createFrom.value = preset.uid;
      dialog.value = 'create';
      return;
    case 'export':
      void exportFile(preset);
      return;
    default:
      dialog.value = action;
  }
}

/**
 * @pre none.
 * @post The create dialog opens on an empty variant.
 */
function openCreate(): void {
  createFrom.value = null;
  dialog.value = 'create';
}

/**
 * @pre none.
 * @post Every dialog is closed.
 */
function close(): void {
  dialog.value = null;
}
</script>

<template>
  <section class="fl-pl-grid" :aria-labelledby="`fl-pl-grid-title-${id}`" data-fl-grid>
    <header class="fl-pl-grid__toolbar">
      <div class="fl-pl-grid__heading">
        <h2 :id="`fl-pl-grid-title-${id}`" class="fl-pl-grid__title">{{ title }} presets</h2>
        <span class="fl-pl-grid__count">{{ listed.length }} preset{{ listed.length === 1 ? '' : 's' }}<template v-if="openCount > 0"> · {{ openCount }} open review{{ openCount === 1 ? '' : 's' }}</template></span>
        <p v-if="source" class="fl-pl-grid__source" data-fl-import-source>
          Imported from <a class="fl-pl-link" :href="source.url">{{ source.name }}</a> ·
          <a class="fl-pl-link" :href="source.nodeUrl" target="_blank" rel="noopener" data-link="figma-node">Figma node<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span></a>
        </p>
        <p v-if="customisation" class="fl-pl-grid__source" data-fl-grid-customisation>
          Customised in the site's code: <CustomisationMarks :customisation="customisation" :variant-count="manifest.variants.length" />
          <span v-if="customisation.originalChanged">run <code class="fl-pl-code">craft fields-library/components/check</code></span>
        </p>
        <p v-if="source?.line" class="fl-pl-grid__line" data-fl-line-station>
          <StationBadge :station="source.line.station" />
          <span v-if="source.line.openProblems > 0">{{ source.line.openProblems }} problem{{ source.line.openProblems === 1 ? '' : 's' }} to fix</span>
          <a class="fl-pl-link" :href="listing.boot.import === null ? source.line.review : reviewHref(listing.boot.urls, listing.boot.import, manifest.handle, listing.presets, source.line.review)" data-link="review">Review this import</a>
        </p>
      </div>
      <div class="fl-pl-grid__filters">
        <label class="fl-pl-visually-hidden" :for="`fl-pl-grid-search-${id}`">Search presets</label>
        <input :id="`fl-pl-grid-search-${id}`" v-model="query" class="fl-pl-input fl-pl-grid__search" type="search" placeholder="Search presets" data-field="search" />
        <span :id="`fl-pl-grid-filter-${id}-label`" class="fl-pl-visually-hidden">Review</span>
        <SelectMenu
          :id="`fl-pl-grid-filter-${id}`"
          class="fl-pl-grid__filter"
          :model-value="filter"
          :options="REVIEW_FILTERS"
          :labelledby="`fl-pl-grid-filter-${id}-label`"
          data-field="review-filter"
          @update:model-value="filter = ($event ?? filter) as typeof filter"
        />
      </div>
      <div v-if="listing.canEdit || listed.length > 0" class="fl-pl-grid__actions">
        <button v-if="listed.length > 0" type="button" class="fl-pl-btn" data-action="export" :disabled="listing.busy" @click="exportFile(null)">Export</button>
        <template v-if="listing.canEdit">
          <button type="button" class="fl-pl-btn" data-action="import" @click="dialog = 'import'">Import…</button>
          <button type="button" class="fl-pl-btn fl-pl-btn--primary" data-action="new" @click="openCreate">New preset</button>
        </template>
      </div>
    </header>

    <p v-if="listed.length === 0" class="fl-pl-grid__empty" data-fl-empty>
      No {{ title }} presets yet.
      <button v-if="listing.canEdit" type="button" class="fl-pl-btn fl-pl-btn--small" @click="openCreate">Create one</button>
    </p>
    <p v-else-if="groups.length === 0" class="fl-pl-grid__empty" data-fl-empty>No presets match.</p>

    <section v-for="group in groups" :key="group.key" class="fl-pl-grid__group" :data-group="group.key">
      <h3 v-if="group.label !== ''" class="fl-pl-grid__group-title">{{ group.label }}</h3>
      <ul class="fl-pl-grid__items" :class="layout === 'list' ? 'fl-pl-grid__items--list' : 'fl-pl-grid__items--cards'">
        <li v-for="preset in group.presets" :key="preset.uid">
          <PresetCard
            :preset="preset"
            :manifest="listedManifest"
            :usage="listing.boot.usage?.[preset.uid]"
            :urls="listing.boot.urls"
            :review="reviewOf(listing.reviews, preset.uid)"
            :can-edit="listing.canEdit"
            :row="layout === 'list'"
            :import-key="listing.boot.import"
            @action="onAction"
          />
        </li>
      </ul>
    </section>

    <template v-if="listing.canEdit">
      <CreateDialog :open="dialog === 'create'" :manifest="listedManifest" :presets="listed" :from="createFrom" @close="close" />
      <ImportDialog :open="dialog === 'import'" @close="close" />
      <DetailsDialog :open="dialog === 'details' || dialog === 'duplicate'" :mode="dialog === 'duplicate' ? 'duplicate' : 'edit'" :preset="target" :manifest="manifest" @close="close" />
      <DeleteDialog :open="dialog === 'delete'" :preset="target" @close="close" />
    </template>
    <ReviewDialog :open="dialog === 'review'" :preset="target" @close="close" />
  </section>
</template>

<style scoped>
.fl-pl-grid__toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem 1rem;
  margin-bottom: 1rem;
}

.fl-pl-grid__heading {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.5rem 0.75rem;
}

.fl-pl-grid__title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 600;
}

.fl-pl-grid__count {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-pl-grid__line {
  display: flex;
  flex: 1 0 100%;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.625rem;
  margin: 0.375rem 0 0;
  font-size: 0.8125rem;
}

.fl-pl-grid__source {
  flex: 1 0 100%;
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-pl-grid__filters,
.fl-pl-grid__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.fl-pl-grid__search {
  width: 14rem;
}

.fl-pl-grid__filter {
  width: auto;
}


.fl-pl-grid__empty {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-pl-grid__group + .fl-pl-grid__group {
  margin-top: 1.5rem;
}

.fl-pl-grid__group-title {
  margin: 0 0 0.625rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-pl-grid__items {
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-pl-grid__items--cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(17rem, 1fr));
  gap: 1rem;
}

.fl-pl-grid__items--list {
  display: grid;
  gap: 0.5rem;
}
</style>
