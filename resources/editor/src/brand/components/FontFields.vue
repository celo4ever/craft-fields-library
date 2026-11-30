<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import TextField from './TextField.vue';
import { openFontFilePicker } from '../assetPicker';
import { fontOf } from '../model';
import { useBrandStore } from '../store';
import type { BrandFont, BrandModel, FontSource } from '../types';
import SelectMenu from '../../presets/ui/SelectMenu.vue';

/**
 * One font's fields (E104): where it loads from (Google Fonts, a stylesheet link, or an uploaded file), its
 * family (a Google list plus "Custom…", or free text), and the stylesheet URL or the font file. One family value
 * serves every source, so switching the source keeps it. Letter spacing is each text style's (Type scale).
 */
const props = defineProps<{ slug: string; googleFamilies: ReadonlyArray<string> }>();

const SOURCES: ReadonlyArray<{ value: FontSource; label: string }> = [
  { value: 'google', label: 'Google Fonts' },
  { value: 'link', label: 'Custom link' },
  { value: 'upload', label: 'Upload file' },
];

const brand = useBrandStore();
const font = computed(() => fontOf(brand.draft as BrandModel, props.slug) as BrandFont);
const disabled = computed(() => !brand.editable);
// A link font's stylesheet loads into every CP and site document, an admin's included: only an admin sets it.
const linkLocked = computed(() => disabled.value || !brand.mayLink);
const id = (name: string): string => `fl-brand-font-${props.slug}-${name}`;
const err = (name: string): string | null => brand.errorFor(`fonts.${(brand.draft as BrandModel).fonts.findIndex((f) => f.slug === props.slug)}.${name}`);

const customGoogle = ref(!props.googleFamilies.includes(font.value.family));
watch(
  () => font.value.family,
  (family) => {
    if (!props.googleFamilies.includes(family)) {
      customGoogle.value = true;
    }
  },
);

/** The file the font uses: a pending pick, the stored asset, or a uid with no asset here. */
const file = computed(() => {
  const pending = brand.pendingFiles[props.slug];
  if (pending !== undefined) {
    return { label: pending.label, missing: false };
  }
  const uid = font.value.assetUid;
  if (uid === null) {
    return null;
  }
  const asset = brand.assets[uid];
  return asset !== undefined ? { label: asset.title || asset.filename, missing: false } : { label: 'Missing file', missing: true };
});

/**
 * @pre field is a field of the font.
 * @post The draft font's field is value.
 */
function set<K extends 'family' | 'url' | 'source'>(field: K, value: BrandFont[K]): void {
  brand.edit((m) => {
    const target = fontOf(m, props.slug);
    if (target !== undefined) {
      target[field] = value;
    }
  });
}

/**
 * @pre event comes from the source select.
 * @post The font loads from the chosen source.
 */
function setSource(value: string | null): void {
  if (value !== null) {
    set('source', value as FontSource);
  }
}

/**
 * @pre event comes from the Google family select.
 * @post A listed family is the font's family; "Custom…" shows the free-text family instead.
 */
function setGoogleFamily(value: string | null): void {
  if (value === null) {
    return;
  }
  if (value === '__custom') {
    customGoogle.value = true;
    return;
  }
  customGoogle.value = false;
  set('family', value);
}

/**
 * @pre none.
 * @post Craft's asset selector is open; a pick sets the font's file (store.pickFontFile).
 */
function chooseFile(): void {
  openFontFilePicker((picked) => brand.pickFontFile(props.slug, picked));
}
</script>

<template>
  <div class="fl-brand-font">
    <div class="fl-brand-font__select">
      <label :id="id('source-label')" :for="id('source')">Load from</label>
      <SelectMenu :id="id('source')" :model-value="font.source" :options="SOURCES" :labelledby="id('source-label')" :disabled="disabled" @update:model-value="setSource" />
    </div>

    <template v-if="font.source === 'google'">
      <div class="fl-brand-font__select">
        <label :id="id('google-label')" :for="id('google')">Family</label>
        <SelectMenu
          :id="id('google')"
          :model-value="customGoogle ? '__custom' : font.family"
          :options="[...googleFamilies.map((family) => ({ value: family, label: family })), { value: '__custom', label: 'Custom…' }]"
          :labelledby="id('google-label')"
          :disabled="disabled"
          search-label="Search families"
          @update:model-value="setGoogleFamily"
        />
      </div>
      <TextField
        v-if="customGoogle"
        :id="id('custom')"
        label="Custom family name"
        help="The family name exactly as Google Fonts spells it."
        :model-value="font.family"
        :disabled="disabled"
        :error="err('family')"
        @update:model-value="(v) => set('family', v)"
      />
      <p v-else-if="err('family')" class="fl-brand-font__error">{{ err('family') }}</p>
    </template>

    <template v-else-if="font.source === 'link'">
      <TextField
        :id="id('link-name')"
        label="Font family name"
        help="Must exactly match the family name the linked stylesheet declares."
        :model-value="font.family"
        :disabled="disabled"
        :error="err('family')"
        @update:model-value="(v) => set('family', v)"
      />
      <TextField
        :id="id('url')"
        type="url"
        label="Stylesheet URL"
        :help="brand.mayLink ? 'Paste the URL from Google Fonts’ embed code, or any other font CSS provider.' : 'Only an admin sets or changes a stylesheet URL.'"
        :model-value="font.url"
        :disabled="linkLocked"
        :error="err('url')"
        @update:model-value="(v) => set('url', v)"
      />
    </template>

    <template v-else>
      <TextField
        :id="id('upload-name')"
        label="Font family name"
        help="The name to declare in CSS — pick anything memorable."
        :model-value="font.family"
        :disabled="disabled"
        :error="err('family')"
        @update:model-value="(v) => set('family', v)"
      />
      <div class="fl-brand-font__file">
        <span class="fl-brand-font__file-label" :id="id('file-label')">Font file</span>
        <div class="fl-brand-font__file-row" role="group" :aria-labelledby="id('file-label')">
          <span class="fl-brand-font__file-name" :class="{ 'fl-brand-font__file-name--missing': file?.missing }" data-font-file>{{ file?.label ?? 'No file chosen' }}</span>
          <template v-if="!disabled">
            <button type="button" class="btn small" data-action="choose-font-file" @click="chooseFile">Choose file</button>
            <button v-if="file !== null" type="button" class="btn small" data-action="clear-font-file" @click="brand.clearFontFile(slug)">Remove</button>
          </template>
        </div>
        <p v-if="err('assetUid')" class="fl-brand-font__error">{{ err('assetUid') }}</p>
      </div>
    </template>

  </div>
</template>

<style scoped>
.fl-brand-font {
  display: grid;
  gap: 0.75rem;
}

.fl-brand-font__select {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-font__select label,
.fl-brand-font__file-label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-font__select .fl-sm {
  font-size: 0.8125rem;
}

.fl-brand-font__file {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-font__file-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.fl-brand-font__file-name {
  font-size: 0.8125rem;
}

.fl-brand-font__file-name--missing {
  color: var(--fl-ed-warning);
}

.fl-brand-font__error {
  margin: 0;
  font-size: 0.6875rem;
  color: var(--fl-ed-error);
}
</style>
