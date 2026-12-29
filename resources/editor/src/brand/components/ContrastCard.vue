<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue';
import BrandCard from './BrandCard.vue';
import ContrastList from './ContrastList.vue';
import { buildUrl } from '../../api/http';
import { checkPresets, type PresetContrast } from '../contrast';
import { applyDraft } from '../liveFrame';
import { useBrandStore } from '../store';
import type { PreviewPreset } from '../types';

/**
 * The contrast of every preset (docs/specs/A11Y.md §3): on demand, each preset whose Brand is active is rendered with
 * the draft and measured as the accessibility specs measure it, and the ones with texts below WCAG AA are listed,
 * each element linked to its editor. A result of another draft says so. Advisory: it never blocks a save.
 */
const props = defineProps<{ presets: ReadonlyArray<PreviewPreset>; previewUrl: string; cpUrl: string }>();

const brand = useBrandStore();
const checkable = computed(() => props.presets.filter((preset) => preset.active));
const running = ref(false);
const progress = ref(0);
const results = ref<PresetContrast[] | null>(null);
const error = ref<string | null>(null);
const checkedDraft = ref<string | null>(null);

const draftKey = computed(() => JSON.stringify([brand.draft, brand.pendingFiles]));
const stale = computed(() => results.value !== null && checkedDraft.value !== draftKey.value);
const failing = computed(() => (results.value ?? []).filter((r) => r.result.failing.length > 0));
const texts = computed(() => failing.value.reduce((sum, r) => sum + r.result.failing.reduce((n, f) => n + f.count, 0), 0));
const unmeasured = computed(() => (results.value ?? []).reduce((sum, r) => sum + r.result.unmeasured, 0));
const summary = computed(() => {
  if (results.value === null || running.value) {
    return '';
  }
  const n = results.value.length;
  const head =
    failing.value.length === 0
      ? `${n === 1 ? 'The preset meets' : `All ${n} presets meet`} WCAG AA with these colours.`
      : `${texts.value} ${texts.value === 1 ? 'text' : 'texts'} below WCAG AA in ${failing.value.length} of ${n} presets.`;
  const u = unmeasured.value;
  return u === 0 ? head : `${head} ${u} ${u === 1 ? 'text sits' : 'texts sit'} over an image or a gradient: check ${u === 1 ? 'it' : 'them'} by eye.`;
});

/**
 * @pre preset is one of presets.
 * @post Returns the URL of preset's editor, with node selected when given.
 */
function editUrl(preset: PreviewPreset, node: string | null): string {
  return buildUrl(props.cpUrl, `presets/${preset.component}/${preset.uid}`, node === null ? {} : { node });
}

let controller: AbortController | null = null;

/**
 * @pre none.
 * @post results hold every checkable preset's contrast under the draft as it was when the check started, or error
 *       why the check stopped; aborts any prior or in-flight check on re-run or component unmount.
 */
async function check(): Promise<void> {
  controller?.abort();
  const current = new AbortController();
  controller = current;
  running.value = true;
  error.value = null;
  progress.value = 0;
  const key = draftKey.value;
  try {
    results.value = await checkPresets(checkable.value, props.previewUrl, (doc) => applyDraft(doc, brand), document, (i) => (progress.value = i + 1), current.signal);
    if (!current.signal.aborted) {
      checkedDraft.value = key;
    }
  } catch (e) {
    if (!current.signal.aborted) {
      error.value = e instanceof Error ? e.message : String(e);
    }
  } finally {
    if (controller === current) {
      controller = null;
      running.value = false;
    }
  }
}

onBeforeUnmount(() => {
  controller?.abort();
  controller = null;
});
</script>

<template>
  <BrandCard title="Contrast" heading-id="fl-brand-contrast-title">
    <p class="fl-brand-cc__note">
      Measures every preset’s texts with these colours against WCAG AA, as the site’s accessibility audit does. Presets whose Brand is not active are left out.
    </p>
    <div class="fl-brand-cc__bar">
      <button type="button" class="btn" :disabled="running || checkable.length === 0" data-action="check-contrast" @click="check">
        {{ running ? `Checking ${progress} of ${checkable.length}…` : results === null ? 'Check every preset' : 'Check again' }}
      </button>
    </div>
    <p v-if="error !== null" class="fl-brand-cc__error" role="alert">{{ error }}</p>
    <p class="fl-brand-cc__summary" role="status" aria-live="polite" data-contrast-summary>{{ summary }}</p>
    <p v-if="stale" class="fl-brand-cc__stale" data-contrast-stale>These results are of earlier colours: check again.</p>
    <ul v-if="failing.length > 0" class="fl-brand-cc__presets">
      <li v-for="r in failing" :key="r.preset.uid" class="fl-brand-cc__preset" :data-contrast-preset="r.preset.uid">
        <h4 class="fl-brand-cc__name">{{ r.preset.name }} <span class="fl-brand-cc__component">{{ r.preset.component }}</span></h4>
        <ContrastList :failures="r.result.failing" :edit-url="(node) => editUrl(r.preset, node)" :preset-name="r.preset.name" />
      </li>
    </ul>
  </BrandCard>
</template>

<style scoped>
.fl-brand-cc__note,
.fl-brand-cc__summary,
.fl-brand-cc__stale,
.fl-brand-cc__error {
  margin: 0;
  font-size: 0.75rem;
}

.fl-brand-cc__note {
  color: var(--fl-ed-fg-muted);
}

.fl-brand-cc__summary:empty {
  display: none;
}

.fl-brand-cc__stale {
  color: var(--fl-ed-warning);
}

.fl-brand-cc__error {
  color: var(--fl-ed-error);
}

.fl-brand-cc__presets {
  display: grid;
  gap: 0.75rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-brand-cc__name {
  margin: 0 0 0.375rem;
  font-size: 0.8125rem;
  font-weight: 600;
}

.fl-brand-cc__component {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  font-weight: 400;
  color: var(--fl-ed-fg-muted);
}
</style>
