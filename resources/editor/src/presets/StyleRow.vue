<script setup lang="ts">
import { computed } from 'vue';
import './ui/controls.css';
import PresetThumb from './ui/PresetThumb.vue';
import { editorUrl, isSingleNode, previewUrl } from './listing';
import type { ListingComponent, ListingUrls } from './types';
import type { Preset } from '../types/preset';

/**
 * A button or link style figma/styles made from a Figma file, on that file's Imports page: its thumbnail and its name,
 * both opening its editor, and the style component it is a preset of. The presets are the library's style
 * components', so the editor is under the presets index.
 */
const props = defineProps<{ preset: Preset; component: ListingComponent | null; urls: ListingUrls }>();

const editor = computed(() => editorUrl(props.urls, props.preset.component, props.preset.uid));
const thumb = computed(() => {
  const element = props.component === null || isSingleNode(props.component, props.preset.variant);
  return { src: previewUrl(props.urls.preview, props.preset.uid, element ? { transparent: 1 } : {}), mode: element ? ('element' as const) : ('page' as const) };
});
</script>

<template>
  <li class="fl-pl-style-row" :data-fl-style="preset.uid">
    <a class="fl-pl-style-row__thumb" :href="editor" tabindex="-1" aria-hidden="true" data-link="thumbnail">
      <PresetThumb :src="thumb.src" :label="`Preview of ${preset.name}`" :mode="thumb.mode" />
    </a>
    <div class="fl-pl-style-row__body">
      <h4 class="fl-pl-style-row__name"><a class="fl-pl-style-row__link" :href="editor" data-link="editor">{{ preset.name }}</a></h4>
      <span class="fl-pl-style-row__muted" data-fl-style-component>{{ component?.name ?? preset.component }}</span>
    </div>
  </li>
</template>

<style scoped>
.fl-pl-style-row {
  display: grid;
  /* A style's specimen is as wide as a button: the width the style grid's rows give it (PresetCard). */
  grid-template-columns: 13.5rem minmax(0, 1fr);
  align-items: center;
  gap: 1rem;
  padding: 0.625rem 0.75rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
}

.fl-pl-style-row:hover,
.fl-pl-style-row:focus-within {
  border-color: var(--fl-ed-border-strong);
}

.fl-pl-style-row__thumb {
  display: block;
  overflow: hidden;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
}

.fl-pl-style-row__body {
  display: grid;
  gap: 0.25rem;
  min-width: 0;
}

.fl-pl-style-row__name {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
}

.fl-pl-style-row__link {
  color: inherit;
  text-decoration: none;
}

.fl-pl-style-row__link:hover {
  color: var(--fl-ed-accent);
  text-decoration: underline;
}

.fl-pl-style-row__muted {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}
</style>
