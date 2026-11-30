<script setup lang="ts">
import { computed, useId } from 'vue';
import './ui/controls.css';
import ActionMenu from './ui/ActionMenu.vue';
import PresetThumb from './ui/PresetThumb.vue';
import type { MenuItem } from './ui/menu';
import { presetEditorUrl } from './imports';
import { isSingleNode, previewUrl, usageBadge, variantLabel } from './listing';
import type { CardAction, ListingManifest, ListingUrls, PresetUsage, ReviewRow } from './types';
import type { Preset } from '../types/preset';

/**
 * One preset in the listing: its thumbnail (E88; for single-node styles the unscaled element on the
 * frame's transparent, padded page, E75, E89), its
 * name linking to the editor, its handle and badges (default, variant, modified, review), and an action
 * menu. The writes (details, duplicate, new from, default, delete) are left out while read-only, and the default
 * on a layer variant, which cannot be one; review stays (§7.3, §7.4). `row` lays it out as a list row (styles
 * category). `importKey` is the Figma file of an imported component, whose editor is under it.
 */
const props = withDefaults(
  defineProps<{ preset: Preset; manifest: ListingManifest; urls: ListingUrls; review: ReviewRow | null; canEdit: boolean; row?: boolean; importKey?: string | null; usage?: PresetUsage }>(),
  { row: false, importKey: null },
);
const emit = defineEmits<{ action: [action: CardAction, preset: Preset] }>();

const nameId = `fl-pl-card-${useId()}`;
const href = computed(() => presetEditorUrl(props.urls, { handle: props.preset.component, import: props.importKey }, props.preset.uid));
const element = computed(() => isSingleNode(props.manifest, props.preset.variant));
const thumb = computed(() => previewUrl(props.urls.preview, props.preset.uid, element.value ? { transparent: 1 } : {}));
const showVariant = computed(() => props.manifest.variants.length > 1);
/** The preset's variant is drawn on a layer above the page (a popup), whose presets the server refuses as the default. */
const layer = computed(() => props.manifest.variants.find((variant) => variant.name === props.preset.variant)?.layer === true);
/** Where the preset is used (its usage badge), null when nothing uses it. */
const used = computed(() => usageBadge(props.usage));

const items = computed<MenuItem[]>(() => [
  { key: 'open', label: props.canEdit ? 'Edit' : 'View', href: href.value },
  ...(props.canEdit
    ? [
        { key: 'details', label: 'Rename…' },
        { key: 'duplicate', label: 'Duplicate…' },
        { key: 'new-from', label: 'New preset from this…' },
        ...(layer.value ? [] : [{ key: 'default', label: props.preset.isDefault ? 'Remove as default' : 'Make default' }]),
      ]
    : []),
  { key: 'review', label: props.review?.status === 'open' ? 'Review (open)…' : 'Mark for review…' },
  { key: 'export', label: 'Export' },
  ...(props.canEdit ? [{ key: 'delete', label: 'Delete…', danger: true }] : []),
]);

/**
 * @pre key is a menu item key other than 'open' (a link).
 * @post Emits the card action for this preset.
 */
function onSelect(key: string): void {
  emit('action', key as CardAction, props.preset);
}
</script>

<template>
  <article class="fl-pl-card" :class="{ 'fl-pl-card--row': row }" :aria-labelledby="nameId" :data-preset="preset.handle" :data-uid="preset.uid">
    <a class="fl-pl-card__thumb" :href="href" tabindex="-1" aria-hidden="true">
      <PresetThumb :src="thumb" :label="`Preview of ${preset.name}`" :mode="element ? 'element' : 'page'" />
    </a>
    <div class="fl-pl-card__body">
      <div class="fl-pl-card__title">
        <h3 :id="nameId" class="fl-pl-card__name">
          <a class="fl-pl-card__link" :href="href">{{ preset.name }}</a>
        </h3>
        <ActionMenu :items="items" :label="`Actions for ${preset.name}`" @select="onSelect" />
      </div>
      <p class="fl-pl-card__meta">
        <code class="fl-pl-code">{{ preset.handle }}</code>
        <span v-if="preset.isDefault" class="fl-pl-badge fl-pl-badge--default" data-badge="default">Default</span>
        <span v-if="used" class="fl-pl-badge fl-pl-badge--usage" :title="used.title" data-badge="usage"><span class="fl-pl-visually-hidden">{{ used.title }}</span><span aria-hidden="true">{{ used.text }}</span></span>
        <span v-if="showVariant" class="fl-pl-badge" data-badge="variant">{{ variantLabel(manifest, preset.variant) }}</span>
        <span v-if="preset.modified" class="fl-pl-badge" title="Changed since it was installed" data-badge="modified">Modified</span>
        <span v-if="review?.status === 'open'" class="fl-pl-badge fl-pl-badge--open" :title="review.note ?? 'Marked for review'" data-badge="review-open">Review</span>
        <span v-else-if="review?.status === 'resolved'" class="fl-pl-badge fl-pl-badge--resolved" :title="review.note ?? 'Review resolved'" data-badge="review-resolved">Resolved</span>
      </p>
    </div>
  </article>
</template>

<style scoped>
.fl-pl-card {
  display: flex;
  flex-direction: column;
  height: 100%;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
}

.fl-pl-card:hover,
.fl-pl-card:focus-within {
  border-color: var(--fl-ed-border-strong);
}

.fl-pl-card--row {
  flex-direction: row;
  align-items: center;
  gap: 1rem;
  padding: 0.5rem 0.75rem;
}

.fl-pl-card__thumb {
  display: block;
  overflow: hidden;
  border-bottom: 1px solid var(--fl-ed-border);
  border-radius: calc(var(--fl-ed-radius) - 1px) calc(var(--fl-ed-radius) - 1px) 0 0;
}

.fl-pl-card--row .fl-pl-card__thumb {
  flex: none;
  border-bottom: 0;
  border-radius: 0;
}

.fl-pl-card--row .fl-pl-card__thumb:has(.fl-pl-thumb--page) {
  width: 13.5rem;
}

.fl-pl-card__body {
  display: grid;
  flex: 1 1 auto;
  gap: 0.25rem;
  min-width: 0;
  padding: 0.625rem 0.75rem 0.75rem;
}

.fl-pl-card--row .fl-pl-card__body {
  padding: 0;
}

.fl-pl-card__title {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
}

.fl-pl-card__name {
  min-width: 0;
  margin: 0;
  overflow: hidden;
  font-size: 0.875rem;
  font-weight: 600;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-pl-card__link {
  color: inherit;
  text-decoration: none;
}

.fl-pl-card__link:hover {
  color: var(--fl-ed-accent);
  text-decoration: underline;
}

.fl-pl-card__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
  margin: 0;
}
</style>
