<script setup lang="ts">
import { computed, useId } from 'vue';
import './ui/controls.css';
import { brandInactive, categoryCounts, countsLine, figmaFileUrl, formatChanged, importUrl, newestFirst } from './imports';
import { useListing } from './state';
import type { ListingImport } from './types';
import StationCounts from '../line/StationCounts.vue';
import SyncButton from '../line/SyncButton.vue';
import { fileLabel, findLineFile } from '../line/board';
import type { LineFile } from '../line/types';

/**
 * The imports index (§7.1, docs/figma/ASSEMBLY-LINE.md §7): the Figma files components were imported from, most
 * recently changed in Figma first, then the files only the import line holds (sets marked Ready for dev, not
 * imported yet), as Craft's data table: the file (its page), its component count with the count per category,
 * the count of each station of its items, when it last changed in Figma, a link that opens it in Figma and
 * «Check Figma», which reads its marks and fingerprints. With no file, how to import a component.
 */
const listing = useListing();
/** Why an import's Brand is not active, for its badge. */
const brandTitle = computed(() =>
  listing.boot.brandFigma
    ? `The Brand was loaded from “${listing.boot.brandFigma.fileName}”: this file's components draw with the Brand's tokens of the names they use, without any it lacks, until this file is loaded into the Brand.`
    : "The Brand was loaded from no Figma file: this file's components draw with the Brand's tokens of the names they use, without any it lacks, until this file is loaded into the Brand.",
);
const id = useId();

interface Row {
  readonly entry: ListingImport;
  readonly url: string;
  readonly counts: string;
  readonly changed: string;
  readonly line: LineFile | null;
}

const rows = computed<Row[]>(() => {
  const imported = newestFirst(listing.boot.imports).map((entry) => ({
    entry,
    url: importUrl(listing.boot.urls, entry.fileKey),
    counts: countsLine(categoryCounts(entry, listing.boot.categories)),
    changed: formatChanged(entry.lastModified),
    line: findLineFile(listing.line, entry.fileKey),
  }));
  const lineOnly = (listing.line?.files ?? [])
    .filter((file) => !file.imported)
    .map((file) => ({
      entry: { fileKey: file.fileKey, name: fileLabel(file), lastModified: null, components: [], openReviews: 0 },
      url: importUrl(listing.boot.urls, file.fileKey),
      counts: `${file.items.length} component set${file.items.length === 1 ? '' : 's'} on the line`,
      changed: '',
      line: file,
    }));
  return [...imported, ...lineOnly];
});

const hasLine = computed(() => listing.line !== null);

const COMMANDS = [
  'php craft fields-library/figma/pull "<figma url>" --handle=<handle>',
  'php craft fields-library/figma/plan <handle>',
  'php craft fields-library/figma/build <handle>',
  'php craft up',
].join('\n');
</script>

<template>
  <section class="fl-pl-imports" :aria-labelledby="`fl-pl-imports-title-${id}`" data-fl-imports>
    <header class="fl-pl-imports__toolbar">
      <h2 :id="`fl-pl-imports-title-${id}`" class="fl-pl-imports__title">Figma files</h2>
      <span v-if="rows.length > 0" class="fl-pl-imports__count">{{ rows.length }} file{{ rows.length === 1 ? '' : 's' }}</span>
    </header>

    <div v-if="rows.length === 0" class="fl-pl-imports__empty" data-fl-empty>
      <p class="fl-pl-imports__empty-text">No component has been imported from Figma yet. Import one from the site’s root with the importer’s commands:</p>
      <pre class="fl-pl-imports__code"><code>{{ COMMANDS }}</code></pre>
    </div>

    <table v-else class="data fullwidth fl-pl-imports__table" data-fl-imports-table>
      <caption class="fl-pl-visually-hidden">Figma files components were imported from, most recently changed first, then the files only the import line holds</caption>
      <thead>
        <tr>
          <th scope="col">File</th>
          <th scope="col">Components</th>
          <th v-if="hasLine" scope="col">Stations</th>
          <th scope="col">Changed in Figma</th>
          <th scope="col">Figma</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.entry.fileKey" :data-import="row.entry.fileKey">
          <th scope="row">
            <a class="fl-pl-link fl-pl-imports__file" :href="row.url">{{ row.entry.name }}</a>
            <span
              v-if="row.entry.components.length > 0 && brandInactive(listing.boot.brandFigma, row.entry.fileKey)"
              class="fl-pl-badge fl-pl-imports__brand"
              :title="brandTitle"
              data-fl-brand-inactive
            >Brand not active</span>
          </th>
          <td>
            <span class="fl-pl-imports__total">{{ row.entry.components.length }}</span>
            <span class="fl-pl-imports__muted" data-fl-counts>{{ row.counts }}</span>
          </td>
          <td v-if="hasLine" data-fl-stations>
            <StationCounts v-if="row.line !== null" :counts="row.line.counts" />
            <span v-else class="fl-pl-imports__muted">—</span>
          </td>
          <td>
            <time v-if="row.changed !== ''" :datetime="row.entry.lastModified ?? undefined">{{ row.changed }}</time>
            <span v-else class="fl-pl-imports__muted">—</span>
          </td>
          <td class="fl-pl-imports__figma">
            <div class="fl-pl-imports__figma-actions">
              <a class="fl-pl-link" :href="figmaFileUrl(row.entry.fileKey)" target="_blank" rel="noopener" data-link="figma-file">
                Open in Figma<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span>
              </a>
              <SyncButton v-if="hasLine" :file-key="row.entry.fileKey" :file-name="row.entry.name" small />
            </div>
          </td>
        </tr>
      </tbody>
    </table>
  </section>
</template>

<style scoped>
.fl-pl-imports__brand {
  margin-left: 0.5rem;
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-warning);
}

.fl-pl-imports__toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.5rem 0.75rem;
  margin-bottom: 1rem;
}

.fl-pl-imports__title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 600;
}

.fl-pl-imports__count,
.fl-pl-imports__muted,
.fl-pl-imports__empty-text {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-pl-imports__empty-text {
  margin: 0 0 0.625rem;
}

.fl-pl-imports__code {
  margin: 0;
  padding: 0.75rem 1rem;
  overflow-x: auto;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.8125rem;
  line-height: 1.6;
  white-space: pre;
}

.fl-pl-imports__table th,
.fl-pl-imports__table td {
  vertical-align: top;
}

.fl-pl-imports__table tbody th {
  font-weight: 600;
}

.fl-pl-imports__total,
.fl-pl-imports__muted {
  display: block;
}

.fl-pl-imports__figma {
  white-space: nowrap;
}

.fl-pl-imports__figma-actions {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.375rem;
}
</style>
