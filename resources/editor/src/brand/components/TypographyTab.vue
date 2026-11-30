<script setup lang="ts">
import { computed } from 'vue';
import AuditList from './AuditList.vue';
import BrandCard from './BrandCard.vue';
import FontFields from './FontFields.vue';
import MarkFields from './MarkFields.vue';
import ProvenanceBadge from './ProvenanceBadge.vue';
import ProvenanceSummary from './ProvenanceSummary.vue';
import SwitchField from './SwitchField.vue';
import TypeScale from './TypeScale.vue';
import { auditTypography } from '../audits';
import { PRINCIPAL_FONT, SECONDARY_FONT, fontOf } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

/**
 * The Typography tab (E104–E106, BRAND-TOKENS.md phase 5): the principal font, the optional secondary font, every
 * other font the Brand has (a Figma file's), the type scale, the text marks (the Brand's own and those its Figma
 * source declares, all edited here, a declared one never removed) and the typography audit.
 */
defineProps<{ googleFamilies: ReadonlyArray<string>; ckeditor: boolean }>();

const brand = useBrandStore();

const d = computed(() => brand.draft as BrandModel);
/** The marks the Brand's source declares, each with its place in the Brand's marks. */
const figmaMarks = computed(() => d.value.marks.flatMap((mark, index) => (brand.ownMark(mark) ? [] : [{ mark, index }])));
/** The fonts other than the principal and the secondary: a Figma file's families. */
const otherFonts = computed(() => d.value.fonts.filter((font) => font.slug !== PRINCIPAL_FONT && font.slug !== SECONDARY_FONT));
/** The Brand's own marks, each with its place in the Brand's marks (the server's error paths name it). */
const ownMarks = computed(() => d.value.marks.flatMap((mark, index) => (brand.ownMark(mark) ? [{ mark, index }] : [])));
const markKeys = computed(() => figmaMarks.value.map(({ mark }) => `mark:${mark.slug}`));
const disabled = computed(() => !brand.editable);
const findings = computed(() => auditTypography(d.value));
const hasSecondary = computed(() => fontOf(d.value, SECONDARY_FONT) !== undefined);
</script>

<template>
  <div class="fl-brand-tab">
    <BrandCard title="Principal font" heading-id="fl-brand-font-principal-title">
      <template #aside><ProvenanceBadge :of="`font:${PRINCIPAL_FONT}`" /></template>
      <FontFields :slug="PRINCIPAL_FONT" :google-families="googleFamilies" />
    </BrandCard>

    <BrandCard>
      <SwitchField
        id="fl-brand-secondary-font-on"
        label="Use secondary font"
        :model-value="hasSecondary"
        :disabled="disabled"
        @update:model-value="(v) => brand.setSecondaryFont(v)"
      />
      <FontFields v-if="hasSecondary" :slug="SECONDARY_FONT" :google-families="googleFamilies" />
    </BrandCard>

    <BrandCard v-if="otherFonts.length > 0" title="Other fonts" heading-id="fl-brand-font-other-title">
      <p class="fl-brand-marks__note">The families a Figma file brought under their own names: the text styles and marks that name them draw with them.</p>
      <FontFields v-for="font in otherFonts" :key="font.slug" :slug="font.slug" :google-families="googleFamilies" />
    </BrandCard>

    <TypeScale />

    <BrandCard title="Text marks" heading-id="fl-brand-marks-title">
      <template #aside><ProvenanceSummary :keys="markKeys" /></template>
      <p class="fl-brand-marks__note">A mark gives words a look of the Brand’s: editors pick it from a heading’s or a rich text’s «Styles» menu.</p>
      <p v-if="!ckeditor" class="fl-brand-marks__note" data-fl-marks-need-ckeditor>That menu is CKEditor’s, which this site does not have: headings and rich texts are plain text. Install CKEditor for Craft, then run <code>php craft fields-library/install/ckeditor</code>, and editors can mark their words.</p>
      <p v-if="ownMarks.length === 0 && figmaMarks.length === 0" class="fl-brand-marks__note">No text marks yet.</p>
      <MarkFields v-for="{ mark, index } in ownMarks" :key="mark.uid ?? `new-${index}`" :index="index" />
      <button v-if="!disabled" type="button" class="fl-brand-marks__add" data-action="add-mark" @click="brand.addMark()">+ Add mark</button>
      <template v-if="figmaMarks.length > 0">
        <h4 class="fl-brand-marks__from">From Figma</h4>
        <p class="fl-brand-marks__note">One per style named Marks/… in the Figma file the Brand was loaded from. An edit here reads as «Figma · edited», and the next load of the file asks whether to keep it.</p>
        <MarkFields v-for="{ mark, index } in figmaMarks" :key="mark.slug" :index="index" />
      </template>
    </BrandCard>

    <AuditList label="Typography audit" :findings="findings" />
  </div>
</template>

<style scoped>
.fl-brand-marks {
  display: grid;
  gap: 0.375rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-brand-marks__row {
  display: grid;
  grid-template-columns: minmax(6rem, 1fr) 2fr;
  align-items: baseline;
  gap: 0.5rem;
}

.fl-brand-marks__name {
  font-size: 0.75rem;
}

.fl-brand-marks__add {
  width: 100%;
  margin-top: 0.75rem;
  padding: 0.5rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-brand-marks__from {
  margin: 1rem 0 0.25rem;
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-brand-marks__note {
  margin: 0 0 0.5rem;
  font-size: 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-tab {
  display: grid;
  gap: 0.875rem;
}
</style>
