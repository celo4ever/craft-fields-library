<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import './ui/controls.css';
import DeleteDialog from './DeleteDialog.vue';
import ImportRow from './ImportRow.vue';
import RemoveImportsDialog from './RemoveImportsDialog.vue';
import StyleRow from './StyleRow.vue';
import OpenReviewList from './OpenReviewList.vue';
import { brandInactive, componentsLabel, figmaFileUrl, figmaNodeUrl, formatChanged } from './imports';
import { buildUrl } from '../api/http';
import { navigation } from './navigation';
import { useListing } from './state';
import type { ListingComponent, ListingImport } from './types';
import type { Preset } from '../types/preset';
import ForgetFile from '../line/ForgetFile.vue';
import StationFilter from '../line/StationFilter.vue';
import SyncButton from '../line/SyncButton.vue';
import UnimportedCard from '../line/UnimportedCard.vue';
import { type StationFilter as Filter, findLineFile, passesStation, stationLabel, withStation } from '../line/board';
import type { LineRow } from '../line/types';

/**
 * One Figma file's page (§7.1, docs/figma/ASSEMBLY-LINE.md §7): the file's name, «Check Figma», a link that
 * opens it in Figma and how many components came from it and when it last changed there; the station filter
 * (All and each station with its count, kept in the URL's `station` query); then its components by manifest category,
 * a row each (ImportRow: its default preset's thumbnail and editor, its station, its problems to fix, «Review», its
 * Figma node and its preset count, linking to its grid); then «Styles», the button and link styles figma/styles made
 * from the file (StyleRow: each a preset of the library's style components, so the station filter leaves them; the
 * boot's styles); then the
 * component sets the line holds that are not imported yet, with the commands that import them; then the
 * components' open preset reviews. A file only the line holds has no component, and «Remove from Imports» (ForgetFile).
 * An admin where admin changes are allowed deletes an import's preset for good (DeleteDialog) and removes one import
 * or every import of the file (RemoveImportsDialog, «Remove imports…»), after which the page loads again.
 */
const props = withDefaults(defineProps<{ file: ListingImport; initialStation?: Filter }>(), { initialStation: 'all' });

const listing = useListing();
const id = useId();

const lineFile = computed(() => findLineFile(listing.line, props.file.fileKey));
const filter = ref<Filter>(props.initialStation);
watch(filter, (value) => navigation.replace(withStation(navigation.href(), value)));

const nodes = computed(() => new Map(props.file.components.map((component) => [component.handle, component.nodeId])));
const members = computed(() => listing.components.filter((item) => item.import === props.file.fileKey));
const rows = computed(() => new Map((lineFile.value?.items ?? []).filter((row) => row.handle !== null).map((row) => [row.handle as string, row])));

/**
 * @pre none.
 * @post Returns the board row of imported component handle, or null when the page has no line.
 */
function rowFor(handle: string): LineRow | null {
  return rows.value.get(handle) ?? null;
}

/**
 * @pre none.
 * @post Returns the presets of component handle, in the listing's order.
 */
function presetsOf(handle: string): Preset[] {
  return listing.presets.filter((preset) => preset.component === handle);
}

/**
 * @pre none.
 * @post Returns whether the component handle shows under the filter (always, without the line's board).
 */
function shows(handle: string): boolean {
  const row = rowFor(handle);
  return row === null || passesStation(row.station, filter.value);
}

/** A category of the file's imports: its rows, each a component and the URL of its Figma node. */
interface ImportGroup {
  readonly key: string;
  readonly label: string;
  readonly rows: ReadonlyArray<{ readonly item: ListingComponent; readonly figmaNode: string | null }>;
}

const groups = computed<ImportGroup[]>(() =>
  listing.boot.categories
    .map((category) => ({
      key: category.key,
      label: category.label,
      rows: members.value
        .filter((item) => item.category === category.key && shows(item.handle))
        .map((item) => {
          const node = nodes.value.get(item.handle);
          return { item, figmaNode: node === undefined ? null : figmaNodeUrl(props.file.fileKey, node) };
        }),
    }))
    .filter((group) => group.rows.length > 0),
);

const styles = computed(() => listing.boot.styles ?? []);

/**
 * @pre none.
 * @post Returns the listing component of handle, or null when the page does not list it.
 */
function componentOf(handle: string): ListingComponent | null {
  return listing.components.find((item) => item.handle === handle) ?? null;
}

const unimported = computed(() => (lineFile.value?.items ?? []).filter((row) => !row.imported && passesStation(row.station, filter.value)));
const shown = computed(() => groups.value.reduce((sum, group) => sum + group.rows.length, 0) + unimported.value.length);
const waiting = computed(() => (lineFile.value?.items ?? []).filter((row) => !row.imported).length);

const meta = computed(() => {
  if (members.value.length === 0) {
    return `Nothing imported yet · ${waiting.value} component set${waiting.value === 1 ? '' : 's'} on the line`;
  }
  const changed = formatChanged(props.file.lastModified);
  const count = componentsLabel(members.value.length);
  return changed === '' ? count : `${count} · changed in Figma ${changed}`;
});

const canRemove = computed(() => listing.boot.admin === true && listing.canEdit);
const deleting = ref<Preset | null>(null);
const removing = ref<{ readonly components: ReadonlyArray<ListingComponent>; readonly fileKey: string | null } | null>(null);

/**
 * @pre none.
 * @post The page loads again, so its components, its station counts and «Remove from Imports» follow the removal.
 */
function reload(): void {
  removing.value = null;
  navigation.assign(navigation.href());
}

const openReviews = computed(() => {
  const handles = new Set(members.value.map((item) => item.handle));
  return listing.reviews.filter((review) => review.status === 'open' && review.component !== undefined && handles.has(review.component));
});
</script>

<template>
  <section class="fl-pl-import" :aria-labelledby="`fl-pl-import-title-${id}`" :data-import="file.fileKey" data-fl-import-page>
    <header class="fl-pl-import__header">
      <div class="fl-pl-import__heading">
        <h2 :id="`fl-pl-import-title-${id}`" class="fl-pl-import__title">{{ file.name }}</h2>
        <p class="fl-pl-import__meta" data-fl-import-meta>{{ meta }}</p>
      </div>
      <div class="fl-pl-import__actions">
        <SyncButton v-if="listing.line !== null" :file-key="file.fileKey" :file-name="file.name" />
        <ForgetFile v-if="listing.boot.admin === true && members.length === 0 && lineFile !== null" :file-key="file.fileKey" :items="lineFile.items.length" />
        <button v-if="canRemove && members.length > 0" type="button" class="fl-pl-btn" data-action="remove-imports" @click="removing = { components: members, fileKey: file.fileKey }">
          Remove imports…
        </button>
        <a class="fl-pl-btn" :href="figmaFileUrl(file.fileKey)" target="_blank" rel="noopener" data-link="figma-file">
          Open in Figma<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span>
        </a>
      </div>
    </header>

    <p v-if="file.components.length > 0 && brandInactive(listing.boot.brandFigma, file.fileKey)" class="fl-pl-import__brand" role="note" data-fl-brand-inactive>
      Its Brand is not active: {{ listing.boot.brandFigma ? `the Brand was loaded from “${listing.boot.brandFigma.fileName}”` : 'the Brand was loaded from no Figma file' }}.
      These components draw with the Brand’s tokens of the names they use, without any it lacks, until this file is loaded into the Brand: export its foundations (the figma-prepare skill), then load them on the <a class="fl-pl-link" :href="buildUrl(listing.boot.urls.cp, 'brand', { tab: 'figma' })" data-fl-brand-figma-link>Brand page’s Figma tab</a>, or load a Brand file of it there.
    </p>

    <StationFilter v-if="lineFile !== null" v-model="filter" :counts="lineFile.counts" />

    <section v-for="group in groups" :key="group.key" class="fl-pl-import__category" :data-category="group.key">
      <h3 class="fl-pl-import__category-title">{{ group.label }}</h3>
      <ul class="fl-pl-import__rows">
        <ImportRow
          v-for="entry in group.rows"
          :key="entry.item.handle"
          :item="entry.item"
          :presets="presetsOf(entry.item.handle)"
          :file-key="file.fileKey"
          :urls="listing.boot.urls"
          :figma-node="entry.figmaNode"
          :row="rowFor(entry.item.handle)"
          :can-remove="canRemove"
          @delete="deleting = $event"
          @remove="removing = { components: [entry.item], fileKey: null }"
        />
      </ul>
    </section>

    <section v-if="styles.length > 0" class="fl-pl-import__category" data-fl-styles>
      <h3 class="fl-pl-import__category-title">Styles</h3>
      <ul class="fl-pl-import__rows">
        <StyleRow v-for="preset in styles" :key="preset.uid" :preset="preset" :component="componentOf(preset.component)" :urls="listing.boot.urls" />
      </ul>
    </section>

    <section v-if="unimported.length > 0" class="fl-pl-import__waiting" :aria-labelledby="`fl-pl-import-waiting-${id}`" data-fl-unimported-list>
      <h3 :id="`fl-pl-import-waiting-${id}`" class="fl-pl-import__waiting-title">Not imported yet</h3>
      <ul class="fl-pl-import__sets">
        <li v-for="row in unimported" :key="row.nodeId">
          <UnimportedCard :row="row" />
        </li>
      </ul>
    </section>

    <p v-if="lineFile !== null && shown === 0" class="fl-pl-import__empty" data-fl-empty>
      {{ filter === 'all' ? 'Nothing of this file is on the line.' : `No item of this file is at “${stationLabel(filter)}”.` }}
    </p>

    <OpenReviewList :reviews="openReviews" :urls="listing.boot.urls" :imports="listing.imports" />
    <DeleteDialog :open="deleting !== null" :preset="deleting" @close="deleting = null" />
    <RemoveImportsDialog
      :open="removing !== null"
      :components="removing?.components ?? []"
      :file-key="removing?.fileKey ?? null"
      :file-name="file.name"
      @close="removing = null"
      @removed="reload"
    />
  </section>
</template>

<style scoped>
.fl-pl-import__brand {
  margin: 0 0 1rem;
  padding: 0.5rem 0.75rem;
  border-left: 3px solid var(--fl-ed-warning);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-warning-bg);
  font-size: 0.8125rem;
}

.fl-pl-import__header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem 1.25rem;
  margin-bottom: 1.25rem;
}

.fl-pl-import__title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 600;
}

.fl-pl-import__meta {
  margin: 0.25rem 0 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-pl-import__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 0.5rem;
}

.fl-pl-import__problems {
  color: var(--fl-ed-fg-muted);
}

.fl-pl-import__category + .fl-pl-import__category {
  margin-top: 1.5rem;
}

.fl-pl-import__category-title {
  margin: 0 0 0.625rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-pl-import__rows {
  display: grid;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-pl-import__waiting {
  margin-top: 1.5rem;
}

.fl-pl-import__waiting-title {
  margin: 0 0 0.625rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-pl-import__sets {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 22rem), 1fr));
  gap: 0.75rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-pl-import__empty {
  margin: 1rem 0;
  color: var(--fl-ed-fg-muted);
}
</style>
