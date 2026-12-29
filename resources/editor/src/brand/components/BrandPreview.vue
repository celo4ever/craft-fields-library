<script setup lang="ts">
import { computed, onBeforeUnmount, watch, type CSSProperties } from 'vue';
import BrandCard from './BrandCard.vue';
import ComponentPreview from './ComponentPreview.vue';
import ScaleChips from './ScaleChips.vue';
import { cssSections, cssText, fontFaces, fontLoads, fontVariantsVersion, mediaText, textStyleMedia } from '../css';
import { applyLiveBrand, pendingUrls } from '../liveFrame';
import { BASE_STOP, activeGroups, colorHex, groupStops, lengthOf, styleFont } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel, BrandTab, PreviewPreset, TextCase } from '../types';

/**
 * The live preview pane (E108): first on every tab, the live component preview (PV9), since a Brand change is judged
 * on a real component; then per tab, the colour groups that are on (Q27) and their generated CSS, the type specimen
 * and its CSS (the text styles' values at other breakpoints included), or the spacing ruler and its CSS. The
 * specimen's fonts are loaded into this page as they change.
 */
const props = defineProps<{ tab: BrandTab; presets: ReadonlyArray<PreviewPreset>; previewUrl: string }>();

/** The id of the style holding the specimen's uploaded fonts in this page. */
const SPECIMEN_STYLE_ID = 'fl-brand-specimen-fonts';

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const sections = computed(() => cssSections(d.value));
const groups = computed(() => activeGroups(d.value));
const pick = (tab: BrandTab): string => cssText(sections.value.filter((s) => s.tab === tab));
const colorCss = computed(() => pick('colors'));
const typeCss = computed(() => [pick('typography'), mediaText(textStyleMedia(d.value))].filter((text) => text !== '').join('\n\n'));
const spacingCss = computed(() => pick('spacing'));

/**
 * @pre none.
 * @post Returns the style that draws a text style's case: font-variant-caps for small caps, else text-transform.
 */
function caseStyle(textCase: TextCase | null): CSSProperties {
  if (textCase === null) {
    return {};
  }
  return textCase.endsWith('small-caps') ? { fontVariantCaps: textCase as CSSProperties['fontVariantCaps'] } : { textTransform: textCase as CSSProperties['textTransform'] };
}

/**
 * Each text style's specimen style at base: its font's family, size (at least 9 px), weight, line height, letter
 * spacing, italic and case.
 */
const specimen = computed(() =>
  d.value.textStyles.map((style) => ({
    slug: style.slug,
    label: style.name,
    style: {
      fontFamily: `'${styleFont(d.value, style)?.family || 'sans-serif'}', sans-serif`,
      fontSize: `${Math.max(9, Math.round(Number(style.sizes.base) || 16))}px`,
      fontWeight: String(style.weight),
      lineHeight: String(style.lineHeights.base),
      letterSpacing: `${style.letterSpacings.base}em`,
      fontStyle: style.italic ? 'italic' : undefined,
      ...caseStyle(style.case),
    },
  })),
);

/** The ruler bars xs…xl: height in px (at most 80), in the primary colour. */
const ruler = computed(() => {
  const color = colorHex(d.value, `primary-${BASE_STOP}`) || 'currentcolor';
  return (['xs', 'sm', 'md', 'lg', 'xl'] as const).map((key) => ({ key, height: `${Math.min(parseFloat(lengthOf(d.value, 'spacing', key)) || 0, 80)}px`, color }));
});

/**
 * @pre none.
 * @post This page loads the draft's fonts (stylesheet links and uploaded @font-face rules) for the specimen.
 */
function loadSpecimenFonts(): void {
  if (brand.draft === null || typeof document === 'undefined') {
    return;
  }
  const loads = fontLoads(brand.draft, brand.assets, pendingUrls(brand.pendingFiles));
  applyLiveBrand(
    document,
    fontFaces(loads),
    loads.flatMap((load) => (load.href !== null ? [load.href] : [])),
    SPECIMEN_STYLE_ID,
  );
}

watch(() => [props.tab === 'typography', brand.draft?.fonts, brand.pendingFiles, fontVariantsVersion.value], () => props.tab === 'typography' && loadSpecimenFonts(), { deep: true, immediate: true });
onBeforeUnmount(() => {
  document.getElementById(SPECIMEN_STYLE_ID)?.remove();
  document.querySelectorAll(`link[data-fl-brand-live="${SPECIMEN_STYLE_ID}"]`).forEach((link) => link.remove());
});
</script>

<template>
  <div class="fl-brand-preview">
    <ComponentPreview :presets="presets" :preview-url="previewUrl" />

    <template v-if="tab === 'colors'">
      <BrandCard title="Colour scales" heading-id="fl-brand-pv-scales">
        <div v-for="name in groups" :key="name" class="fl-brand-pv__scale" :data-scale="name">
          <div class="fl-brand-pv__scale-name">{{ name }}</div>
          <ScaleChips :scale="groupStops(d, name)" :name="name" size="lg" />
        </div>
      </BrandCard>
      <BrandCard title="Generated CSS — colours" heading-id="fl-brand-pv-css-colors" flush>
        <pre class="fl-brand-pv__css" data-css="colors" tabindex="0" aria-label="Generated CSS, colours">{{ colorCss }}</pre>
      </BrandCard>
    </template>

    <template v-else-if="tab === 'typography'">
      <BrandCard title="Typography specimen" heading-id="fl-brand-pv-specimen">
        <div class="fl-brand-pv__specimen">
          <div v-for="row in specimen" :key="row.slug" class="fl-brand-pv__specimen-row" :data-style="row.slug">
            <span class="fl-brand-pv__specimen-label">{{ row.label }}</span>
            <span class="fl-brand-pv__specimen-text" :style="row.style">{{ row.label }}</span>
          </div>
        </div>
      </BrandCard>
      <BrandCard title="Generated CSS — typography" heading-id="fl-brand-pv-css-type" flush>
        <pre class="fl-brand-pv__css" data-css="typography" tabindex="0" aria-label="Generated CSS, typography">{{ typeCss }}</pre>
      </BrandCard>
    </template>

    <template v-else>
      <BrandCard title="Spacing ruler" heading-id="fl-brand-pv-ruler">
        <div class="fl-brand-pv__ruler">
          <div v-for="bar in ruler" :key="bar.key" class="fl-brand-pv__ruler-col">
            <div class="fl-brand-pv__ruler-bar" :style="{ height: bar.height, background: bar.color }"></div>
            <span class="fl-brand-pv__ruler-label">{{ bar.key }}</span>
          </div>
        </div>
      </BrandCard>
      <BrandCard title="Generated CSS — spacing" heading-id="fl-brand-pv-css-spacing" flush>
        <pre class="fl-brand-pv__css" data-css="spacing" tabindex="0" aria-label="Generated CSS, spacing">{{ spacingCss }}</pre>
      </BrandCard>
    </template>
  </div>
</template>

<style scoped>
.fl-brand-preview {
  display: grid;
  gap: 0.75rem;
  align-content: start;
}

.fl-brand-pv__scale {
  display: grid;
  gap: 0.25rem;
}

.fl-brand-pv__scale-name {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-pv__css {
  max-height: 16rem;
  margin: 0;
  padding: 0.75rem 0.875rem;
  overflow: auto;
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  line-height: 1.7;
  white-space: pre;
}

.fl-brand-pv__specimen {
  display: grid;
  gap: 0.375rem;
  overflow: hidden;
}

.fl-brand-pv__specimen-row {
  display: flex;
  align-items: baseline;
  gap: 0.5rem;
  min-width: 0;
}

.fl-brand-pv__specimen-label {
  flex: none;
  min-width: 3.5rem;
  font-family: var(--fl-ed-font-mono);
  font-size: 0.625rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-pv__specimen-text {
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-brand-pv__ruler {
  display: flex;
  align-items: flex-end;
  gap: 0.5rem;
  min-height: 5.5rem;
}

.fl-brand-pv__ruler-col {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.25rem;
}

.fl-brand-pv__ruler-bar {
  width: 1.25rem;
  border-radius: var(--fl-ed-radius-sm);
}

.fl-brand-pv__ruler-label {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.625rem;
  color: var(--fl-ed-fg-muted);
}
</style>
