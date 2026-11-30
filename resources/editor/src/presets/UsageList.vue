<script setup lang="ts">
import { computed } from 'vue';
import { type ImportMap, inSection, presetEditorUrl, type SectionUrls } from './imports';
import { contentPlace, reliesOnDefault } from './usage';
import type { ContentUsage, PresetUsage, Usage } from '../types/api';

/**
 * Who uses a preset (API5, §0.1.4): content values grouped by type (entries, globals, drafts, revisions),
 * each named «element › field» and linking to the element's edit page (a place the current user may not view
 * named as such, without a link), those with no preset of their own
 * marked as relying on the default; and the presets that reference it through a node style (ref) or a
 * top-level ref (refs), or that use it as their default style because it is its component's default
 * (default: defaultStyle nodes with no style of their own), linking to their editors. Links open in a new
 * tab so the delete dialog stays, each in its component's section (imports names the imported ones); and the page
 * templates whose Sections or blocks use it, by name. component is the used preset's component, named in the default
 * hints.
 */
const props = withDefaults(defineProps<{ usage: Usage; urls: SectionUrls; component?: string; imports?: ImportMap }>(), { imports: () => ({}) });

const TYPE_LABELS: Readonly<Record<ContentUsage['type'], string>> = {
  entry: 'Entries',
  global: 'Globals',
  draft: 'Drafts',
  revision: 'Revisions (kept, not blocking)',
};

const VIA_LABELS: Readonly<Record<PresetUsage['via'], string>> = {
  ref: 'element style',
  refs: 'nested component',
  default: 'default style',
};

const groups = computed(() =>
  (['entry', 'global', 'draft', 'revision'] as const)
    .map((type) => ({ type, label: TYPE_LABELS[type], items: props.usage.content.filter((item) => item.type === type) }))
    .filter((group) => group.items.length > 0),
);

const usesAsDefault = computed(() => props.usage.presets.some((item) => item.via === 'default'));

const templates = computed(() => props.usage.templates ?? []);

const contentRelies = computed(() => props.usage.content.some((item) => item.type !== 'revision' && reliesOnDefault(item)));

const kind = computed(() => (props.component === undefined ? '' : `${props.component} `));

const defaultHint = computed(
  () =>
    `Presets marked “default style” have elements with no style picked, which fall back to this preset because it is the ${kind.value}default. Make another ${kind.value}preset the default, or pick a style on those elements, first.`,
);

const contentDefaultHint = computed(
  () =>
    `Fields marked “relies on the default” have no ${kind.value}preset picked, so they render this preset because it is the ${kind.value}default. Make another ${kind.value}preset the default, or pick a preset in those fields, first.`,
);
</script>

<template>
  <div class="fl-pl-usage" data-fl-usage>
    <section v-for="group in groups" :key="group.type" class="fl-pl-usage__group" :data-usage-type="group.type">
      <h3 class="fl-pl-usage__heading">{{ group.label }} ({{ group.items.length }})</h3>
      <ul class="fl-pl-usage__list">
        <li v-for="(item, i) in group.items" :key="`${item.elementId ?? 'hidden'}:${item.siteId}:${item.field}:${i}`" :data-usage-via="item.via ?? null">
          <a v-if="item.cpEditUrl" class="fl-pl-link" :href="item.cpEditUrl" target="_blank" rel="noopener" :title="item.field">{{ contentPlace(item) }}</a>
          <span v-else :title="item.field">{{ contentPlace(item) }}</span>
          <span v-if="reliesOnDefault(item)" class="fl-pl-hint"> (relies on the default)</span>
        </li>
      </ul>
    </section>
    <p v-if="contentRelies" class="fl-pl-hint fl-pl-usage__hint" data-fl-usage-default-content>{{ contentDefaultHint }}</p>
    <section v-if="usage.presets.length > 0" class="fl-pl-usage__group" data-usage-type="preset">
      <h3 class="fl-pl-usage__heading">Presets ({{ usage.presets.length }})</h3>
      <ul class="fl-pl-usage__list">
        <li v-for="item in usage.presets" :key="`${item.uid}:${item.via}`" :data-usage-via="item.via">
          <a class="fl-pl-link" :href="presetEditorUrl(urls, inSection(imports, item.component), item.uid)" target="_blank" rel="noopener">{{ item.component }} / {{ item.handle }}</a>
          <span class="fl-pl-code"> · {{ VIA_LABELS[item.via] }}</span>
        </li>
      </ul>
      <p v-if="usesAsDefault" class="fl-pl-hint fl-pl-usage__hint" data-fl-usage-default>{{ defaultHint }}</p>
    </section>
    <section v-if="templates.length > 0" class="fl-pl-usage__group" data-usage-type="template">
      <h3 class="fl-pl-usage__heading">Page templates ({{ templates.length }})</h3>
      <ul class="fl-pl-usage__list">
        <li v-for="item in templates" :key="item.uid">{{ item.name }}</li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.fl-pl-usage__group + .fl-pl-usage__group {
  margin-top: 0.75rem;
}

.fl-pl-usage__heading {
  margin: 0 0 0.25rem;
  font-size: 0.8125rem;
  font-weight: 600;
}

.fl-pl-usage__hint {
  margin-top: 0.375rem;
}

.fl-pl-usage__list {
  max-height: 12rem;
  margin: 0;
  padding-left: 1.125rem;
  overflow: auto;
  font-size: 0.8125rem;
}
</style>
