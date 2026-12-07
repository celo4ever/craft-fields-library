<script setup lang="ts">
import { computed } from 'vue';
import './ui/controls.css';
import { buildUrl } from '../api/http';
import CustomisationMarks from './CustomisationMarks.vue';
import ActionMenu from './ui/ActionMenu.vue';
import PresetThumb from './ui/PresetThumb.vue';
import type { MenuItem } from './ui/menu';
import { importComponentUrl, presetEditorUrl, reviewHref } from './imports';
import { isSingleNode, previewUrl } from './listing';
import type { ListingComponent, ListingUrls } from './types';
import StationBadge from '../line/StationBadge.vue';
import type { LineRow } from '../line/types';
import type { Preset } from '../types/preset';

/**
 * One import on its Figma file's page (docs/figma/ASSEMBLY-LINE.md §7): a row with the thumbnail of its default preset
 * (else its first) and its name, both opening that preset's editor under the file (its grid when it has no preset);
 * its station on the line, its problems to fix, «Review» (the editor on the Review tab, reviewHref()) and its Figma
 * node; then its preset count, linking to its grid, where its presets are managed, and its open preset reviews. With
 * canRemove (an admin where admin changes are allowed), an actions menu deletes one of its presets but the default,
 * for good (`delete`), or removes the whole import (`remove`).
 */
const props = withDefaults(
  defineProps<{ item: ListingComponent; presets: ReadonlyArray<Preset>; fileKey: string; urls: ListingUrls; figmaNode: string | null; row: LineRow | null; canRemove?: boolean }>(),
  { canRemove: false },
);
const emit = defineEmits<{ delete: [preset: Preset]; remove: [] }>();

const actions = computed<MenuItem[]>(() => [
  ...props.presets.filter((candidate) => !candidate.isDefault).map((candidate) => ({ key: candidate.uid, label: `Delete “${candidate.name}”…`, danger: true })),
  { key: 'remove', label: 'Remove import…', danger: true },
]);

/**
 * @pre key is an actions menu item's key.
 * @post Emits remove for the import's item, else delete with the preset of that uid.
 */
function onAction(key: string): void {
  const chosen = props.presets.find((candidate) => candidate.uid === key);
  if (key === 'remove') {
    emit('remove');
  } else if (chosen !== undefined) {
    emit('delete', chosen);
  }
}

const grid = computed(() => importComponentUrl(props.urls, props.fileKey, props.item.handle));
const preset = computed(() => props.presets.find((candidate) => candidate.isDefault) ?? props.presets[0] ?? null);
const editor = computed(() => (preset.value === null ? null : presetEditorUrl(props.urls, { handle: props.item.handle, import: props.fileKey }, preset.value.uid)));
const thumb = computed(() => {
  if (preset.value === null) {
    return null;
  }
  const element = isSingleNode(props.item, preset.value.variant);
  return { src: previewUrl(props.urls.preview, preset.value.uid, element ? { transparent: 1 } : {}), mode: element ? ('element' as const) : ('page' as const) };
});
</script>

<template>
  <li class="fl-pl-import-row" :data-component="item.handle">
    <a v-if="thumb && editor" class="fl-pl-import-row__thumb" :href="editor" tabindex="-1" aria-hidden="true" data-link="thumbnail">
      <PresetThumb :src="thumb.src" :label="`Preview of ${item.name}`" :mode="thumb.mode" />
    </a>
    <span v-else class="fl-pl-import-row__thumb fl-pl-import-row__thumb--none" aria-hidden="true"></span>
    <div class="fl-pl-import-row__body">
      <div class="fl-pl-import-row__line">
        <h4 class="fl-pl-import-row__name"><a class="fl-pl-import-row__link" :href="editor ?? grid">{{ item.name }}</a></h4>
        <CustomisationMarks v-if="item.customisation" :customisation="item.customisation" :variant-count="item.variants.length" />
        <template v-if="row">
          <StationBadge :station="row.station" />
          <span v-if="row.openProblems > 0" class="fl-pl-import-row__muted" data-fl-open-problems>
            {{ row.openProblems }}<span class="fl-pl-visually-hidden"> problems</span> to fix
          </span>
          <a class="fl-pl-link" :href="reviewHref(urls, fileKey, item.handle, presets, row.review)" data-link="review">Review<span class="fl-pl-visually-hidden"> {{ item.name }}</span></a>
        </template>
        <a v-if="figmaNode" class="fl-pl-link" :href="figmaNode" target="_blank" rel="noopener" data-link="figma-node">
          Figma node<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span>
        </a>
        <span v-if="canRemove" class="fl-pl-import-row__actions">
          <ActionMenu :items="actions" :label="`Actions for ${item.name}`" @select="onAction" />
        </span>
      </div>
      <div class="fl-pl-import-row__line">
        <a class="fl-pl-link fl-pl-import-row__muted" :href="grid" data-link="presets">{{ item.presetCount }} preset{{ item.presetCount === 1 ? '' : 's' }}</a>
        <a v-if="item.openReviews > 0" class="fl-pl-badge fl-pl-badge--open" :href="buildUrl(grid, '', { review: 'open' })" data-badge="open-reviews">
          {{ item.openReviews }} open review{{ item.openReviews === 1 ? '' : 's' }}
        </a>
      </div>
    </div>
  </li>
</template>

<style scoped>
.fl-pl-import-row {
  display: grid;
  grid-template-columns: 8rem minmax(0, 1fr);
  align-items: center;
  gap: 1rem;
  padding: 0.625rem 0.75rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
}

.fl-pl-import-row:hover,
.fl-pl-import-row:focus-within {
  border-color: var(--fl-ed-border-strong);
}

.fl-pl-import-row__thumb {
  display: block;
  overflow: hidden;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
}

.fl-pl-import-row__thumb--none {
  aspect-ratio: 16 / 9;
  background: var(--fl-ed-bg-subtle);
}

.fl-pl-import-row__body {
  display: grid;
  gap: 0.25rem;
  min-width: 0;
}

.fl-pl-import-row__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.75rem;
  font-size: 0.8125rem;
}

.fl-pl-import-row__name {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
}

.fl-pl-import-row__link {
  color: inherit;
  text-decoration: none;
}

.fl-pl-import-row__link:hover {
  color: var(--fl-ed-accent);
  text-decoration: underline;
}

.fl-pl-import-row__muted {
  color: var(--fl-ed-fg-muted);
}

.fl-pl-import-row__actions {
  margin-inline-start: auto;
}
</style>
