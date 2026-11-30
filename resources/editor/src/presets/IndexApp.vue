<script setup lang="ts">
import { computed, provide } from 'vue';
import '../shell/theme.css';
import './ui/controls.css';
import ComponentIndex from './ComponentIndex.vue';
import ImportView from './ImportView.vue';
import ImportsIndex from './ImportsIndex.vue';
import PresetGrid from './PresetGrid.vue';
import UsageList from './UsageList.vue';
import { findImport, importSource } from './imports';
import { LISTING_KEY, type ListingState } from './state';
import type { ImportSource, ListingImport, ReviewFilter } from './types';
import ReviewPage from '../line/ReviewPage.vue';
import { type StationFilter, fileLabel, findLineFile, rowOf } from '../line/board';

/**
 * The listing app (§7.1), after the boot payload's `page`: the presets index, one component's grid (an
 * imported one's saying where it came from, with its station on the import line), the imports index, one Figma
 * file's items (the imports index for a file the boot does not list, as the server falls back), or an item's
 * review page on the import line; with the page's status messages (and a preset's users when an action was
 * refused because it is in use). While read-only the CP page carries Craft's own read-only notice
 * (PresetsCpController), and the app leaves out every preset write; the line's actions stay, being DB-only.
 */
const props = defineProps<{ state: ListingState; initialFilter?: ReviewFilter; initialStation?: StationFilter }>();

provide(LISTING_KEY, props.state);

const notice = computed(() => props.state.notice);
const lineFile = computed(() => findLineFile(props.state.line, props.state.boot.import));
const file = computed<ListingImport | null>(() => {
  const imported = findImport(props.state.boot.imports, props.state.boot.import);
  if (imported !== null || lineFile.value === null) {
    return imported;
  }
  return { fileKey: lineFile.value.fileKey, name: fileLabel(lineFile.value), lastModified: null, components: [], openReviews: 0 };
});
const customisation = computed(() => props.state.boot.components.find((item) => item.handle === props.state.boot.component)?.customisation ?? null);
const source = computed<ImportSource | null>(() => {
  const handle = props.state.boot.component;
  const base = handle === null ? null : importSource(props.state.boot.urls, file.value, handle);
  const row = base === null || handle === null ? null : rowOf(lineFile.value, handle);
  return base === null || row === null ? base : { ...base, line: { station: row.station, openProblems: row.openProblems, review: row.review } };
});
</script>

<template>
  <div class="fl-ed fl-pl" data-fl-listing>
    <div class="fl-pl__status" role="status" aria-live="polite">
      <div v-if="notice !== null" class="fl-pl-messages" :class="`fl-pl-messages--${notice.kind}`" data-fl-notice>
        <p class="fl-pl__notice-text">{{ notice.text }}</p>
        <ul v-if="notice.messages && notice.messages.length > 0" class="fl-pl__notice-list">
          <li v-for="(message, i) in notice.messages" :key="i">{{ message.message }}</li>
        </ul>
        <UsageList v-if="notice.usage" class="fl-pl__notice-usage" :usage="notice.usage" :urls="state.boot.urls" :component="notice.component" :imports="state.imports" />
        <button type="button" class="fl-pl-btn fl-pl-btn--small fl-pl-btn--quiet" data-action="dismiss-notice" @click="state.say(null)">Dismiss</button>
      </div>
    </div>
    <ReviewPage v-if="state.boot.page === 'review' && state.boot.review" :view="state.boot.review" />
    <PresetGrid v-else-if="state.boot.page === 'component' && state.boot.manifest !== null" :manifest="state.boot.manifest" :initial-filter="initialFilter" :source="source" :customisation="customisation" />
    <ImportView v-else-if="state.boot.page === 'import' && file !== null" :file="file" :initial-station="initialStation ?? 'all'" />
    <ImportsIndex v-else-if="state.boot.page === 'imports' || state.boot.page === 'import' || state.boot.page === 'review'" />
    <ComponentIndex v-else />
  </div>
</template>

<style scoped>
.fl-pl {
  border: 0;
  background: transparent;
  font-size: 0.875rem;
  line-height: 1.4;
}

.fl-pl__status:empty {
  display: none;
}

.fl-pl__status .fl-pl-messages {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.75rem;
  margin-bottom: 1rem;
  padding-left: 0.75rem;
}

.fl-pl__notice-text {
  flex: 1 1 auto;
  margin: 0;
}

.fl-pl__notice-list {
  flex: 1 0 100%;
  order: 3;
  margin: 0;
  padding-left: 1.125rem;
}

.fl-pl__notice-usage {
  flex: 1 0 100%;
  order: 4;
}
</style>
