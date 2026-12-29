<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import BrandCard from './BrandCard.vue';
import ContrastList from './ContrastList.vue';
import { settleIn } from '../../../../figma/fidelity.js';
import { buildUrl } from '../../api/http';
import { contrastIn, type ContrastResult } from '../contrast';
import { fontVariantsVersion } from '../css';
import { applyDraft } from '../liveFrame';
import { useBrandStore } from '../store';
import type { PreviewPreset } from '../types';
import SelectMenu from '../../presets/ui/SelectMenu.vue';

/**
 * The live component preview (PV9): any v2 preset in the CP preview frame, with the unsaved brand values and
 * fonts injected over its saved brand CSS on every change, so a colour or type change shows on a real
 * component before it is saved. After each change its texts' contrast is measured (docs/specs/A11Y.md §3).
 */
const props = withDefaults(defineProps<{ presets: ReadonlyArray<PreviewPreset>; previewUrl: string; delay?: number }>(), { delay: 120 });

const brand = useBrandStore();
const frame = ref<HTMLIFrameElement | null>(null);

/**
 * @pre none.
 * @post Returns the uid shown first: the first hero preset, else the first preset, else ''.
 */
function firstUid(): string {
  return (props.presets.find((p) => p.component === 'hero') ?? props.presets[0])?.uid ?? '';
}

const uid = ref(firstUid());
const groups = computed(() => {
  const byComponent = new Map<string, PreviewPreset[]>();
  for (const preset of props.presets) {
    byComponent.set(preset.component, [...(byComponent.get(preset.component) ?? []), preset]);
  }
  return [...byComponent.entries()].map(([component, presets]) => ({ component, label: component.replace(/-/g, ' '), presets }));
});
const selected = computed(() => props.presets.find((p) => p.uid === uid.value) ?? null);
const src = computed(() => (uid.value === '' ? '' : buildUrl(props.previewUrl, encodeURIComponent(uid.value))));

/** The shown preset's contrast: null before its first measure and while its Brand is not active. */
const contrast = ref<{ result: ContrastResult } | { error: string } | null>(null);
let measuring = false;
let again = false;
const liveLine = computed(() => {
  if (contrast.value === null || !('result' in contrast.value)) {
    return '';
  }
  const { failing, unmeasured } = contrast.value.result;
  const below = failing.reduce((n, f) => n + f.count, 0);
  const head = below === 0 ? 'Contrast: every text meets WCAG AA.' : `Contrast: ${below} ${below === 1 ? 'text' : 'texts'} below WCAG AA.`;
  return unmeasured === 0 ? head : `${head} ${unmeasured} over an image or a gradient: check by eye.`;
});
watch(uid, () => (contrast.value = null));

/**
 * @pre none.
 * @post When the frame's document is reachable, it carries the draft's live vars and fonts (applyDraft()), and
 *       its contrast is measured.
 */
function inject(): void {
  const doc = frame.value?.contentDocument ?? null;
  if (doc === null) {
    return;
  }
  applyDraft(doc, brand);
  void measure();
}

/**
 * @pre none.
 * @post contrast holds the frame's current document's contrast, or why it could not be measured; a change while a
 *       measure runs measures again once it ends, and a measure of a document the frame left, or its failure, is
 *       dropped.
 */
async function measure(): Promise<void> {
  if (measuring) {
    again = true;
    return;
  }
  const doc = frame.value?.contentDocument ?? null;
  if (doc === null || selected.value?.active === false) {
    contrast.value = null;
    return;
  }
  measuring = true;
  try {
    await settleIn(doc);
    const result = await contrastIn(doc);
    if (frame.value?.contentDocument === doc) {
      contrast.value = { result };
    }
  } catch (e) {
    if (frame.value?.contentDocument === doc) {
      contrast.value = { error: e instanceof Error ? e.message : String(e) };
    }
  } finally {
    measuring = false;
  }
  if (again) {
    again = false;
    await measure();
  }
}

let timer: ReturnType<typeof setTimeout> | null = null;
watch(
  () => [brand.draft, brand.pendingFiles, fontVariantsVersion.value],
  () => {
    if (timer !== null) {
      clearTimeout(timer);
    }
    timer = setTimeout(() => {
      timer = null;
      inject();
    }, props.delay);
  },
  { deep: true },
);
onBeforeUnmount(() => {
  if (timer !== null) {
    clearTimeout(timer);
  }
});

defineExpose({ inject });
</script>

<template>
  <BrandCard title="Component preview" heading-id="fl-brand-component-title">
    <p v-if="presets.length === 0" class="fl-brand-cp__empty">There are no presets to preview yet.</p>
    <template v-else>
      <div class="fl-brand-cp__bar">
        <label id="fl-brand-cp-preset-label" for="fl-brand-cp-preset">Preset</label>
        <SelectMenu
          id="fl-brand-cp-preset"
          :model-value="uid || null"
          :options="groups.flatMap((group) => group.presets.map((preset) => ({ value: preset.uid, label: preset.name, group: group.label })))"
          labelledby="fl-brand-cp-preset-label"
          @update:model-value="uid = $event ?? uid"
        />
      </div>
      <p class="fl-brand-cp__note">Shows unsaved colours, type and spacing live.</p>
      <iframe
        v-if="src !== ''"
        ref="frame"
        class="fl-brand-cp__frame"
        :src="src"
        :title="`Component preview: ${selected?.name ?? ''}`"
        data-brand-frame
        @load="inject"
      ></iframe>
      <div class="fl-brand-cp__contrast" role="status" aria-live="polite" data-contrast-live>
        <template v-if="selected?.active === false">Its Brand is not active, so its contrast is not measured.</template>
        <template v-else-if="contrast === null">Measuring contrast…</template>
        <template v-else-if="'error' in contrast">Contrast could not be measured: {{ contrast.error }}</template>
        <template v-else>
          <p class="fl-brand-cp__contrast-line">{{ liveLine }}</p>
          <ContrastList v-if="contrast.result.failing.length > 0" :failures="contrast.result.failing" />
        </template>
      </div>
    </template>
  </BrandCard>
</template>

<style scoped>
.fl-brand-cp__contrast {
  display: grid;
  gap: 0.375rem;
}

.fl-brand-cp__empty,
.fl-brand-cp__note,
.fl-brand-cp__contrast,
.fl-brand-cp__contrast-line {
  margin: 0;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-cp__bar {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.fl-brand-cp__bar label {
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-cp__bar .fl-sm {
  flex: 1 1 auto;
  font-size: 0.8125rem;
}

.fl-brand-cp__frame {
  display: block;
  width: 100%;
  height: 26rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-stage);
}

.fl-brand-cp__frame:focus-visible {
  outline: 2px solid var(--fl-ed-accent);
  outline-offset: 2px;
}
</style>
