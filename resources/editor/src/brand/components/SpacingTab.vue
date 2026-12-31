<script setup lang="ts">
import { computed } from 'vue';
import AuditList from './AuditList.vue';
import BrandCard from './BrandCard.vue';
import ProvenanceSummary from './ProvenanceSummary.vue';
import TextField from './TextField.vue';
import TokenRows from './TokenRows.vue';
import { auditSpacing } from '../audits';
import { LIBRARY_SPACING } from '../model';
import type { BrandModel, LengthToken } from '../types';

/**
 * The Spacing tab (E107): the base unit with Recalculate (which marks the page dirty, Q25), the spacing tokens with
 * proportional bars, the layout, the border radius and the spacing audit. The library's tokens come first in their
 * order; any other the Brand holds (a Figma file's) follows by its saved value, so the list does not move while a
 * value is typed.
 */
const LAYOUT = [
  ['sectionPy', 'Section padding-y', ''],
  ['sectionPx', 'Section padding-x', ''],
  ['sectionMax', 'Content width', 'The widest a block\'s content grows, centred on a wider screen (1280px by default).'],
] as const;

import { useBrandStore } from '../store';
/** The library's spacing scale, in its order. */
const SCALE_ORDER = LIBRARY_SPACING.filter((slug) => slug !== 'base');

/** The library radius names' labels; any other radius shows its slug. */
const RADIUS_LABELS: Readonly<Record<string, string>> = { sm: 'SM', md: 'MD', lg: 'LG', full: 'Full' };

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);
const findings = computed(() => auditSpacing(d.value));

/** Each token with its index in its list, which the server's error paths name ('spacing.<i>.value'). */
const indexed = (list: ReadonlyArray<LengthToken>): Array<{ token: LengthToken; index: number }> => list.map((token, index) => ({ token, index }));

/**
 * @pre rows are tokens of list; first names the slugs that lead, in their order.
 * @post Returns the rows with first's slugs first, then the others by their saved value (unsaved last, in order).
 */
function ordered(list: 'spacing' | 'radius', rows: Array<{ token: LengthToken; index: number }>, first: ReadonlyArray<string>): Array<{ token: LengthToken; index: number }> {
  const saved = new Map((brand.saved?.[list] ?? []).map((t) => [t.slug, parseFloat(t.value)]));
  const rank = (slug: string): number => (first.includes(slug) ? first.indexOf(slug) - first.length : (saved.get(slug) ?? Number.MAX_SAFE_INTEGER));
  return [...rows].sort((a, b) => rank(a.token.slug) - rank(b.token.slug) || a.index - b.index);
}

const baseUnit = computed(() => indexed(d.value.spacing).find(({ token }) => token.slug === 'base'));
const scale = computed(() => ordered('spacing', indexed(d.value.spacing).filter(({ token }) => token.slug !== 'base'), SCALE_ORDER));
const radius = computed(() => ordered('radius', indexed(d.value.radius), Object.keys(RADIUS_LABELS)));
const spacingKeys = computed(() => scale.value.map(({ token }) => `spacing:${token.slug}`));
const radiusKeys = computed(() => radius.value.map(({ token }) => `radius:${token.slug}`));

/**
 * @pre index is an index of the spacing list.
 * @post The token's value is value.
 */
function setSpacing(index: number, value: string): void {
  brand.edit((m) => {
    const token = m.spacing[index];
    if (token !== undefined) {
      token.value = value;
    }
  });
}
</script>

<template>
  <div class="fl-brand-tab">
    <BrandCard title="Base unit" heading-id="fl-brand-base-title">
      <div class="fl-brand-tab__base">
        <TextField
          v-if="baseUnit !== undefined"
          id="fl-brand-spacing-base"
          label="Base unit"
          help="All spacing derives from this unit. xs=1× · sm=2× · md=4× · lg=8× · xl=16× · 2xl=32×"
          :model-value="baseUnit.token.value"
          :disabled="disabled"
          :error="brand.errorFor(`spacing.${baseUnit.index}.value`)"
          @update:model-value="(v) => setSpacing(baseUnit!.index, v)"
        />
        <button v-if="!disabled" type="button" class="btn small fl-brand-tab__action" data-action="recalculate" @click="brand.recalculate()">↺ Recalculate from base</button>
      </div>
    </BrandCard>

    <BrandCard title="Scale" heading-id="fl-brand-scale-title">
      <template #aside><ProvenanceSummary :keys="spacingKeys" /></template>
      <TokenRows list="spacing" :rows="scale" />
      <button v-if="!disabled" type="button" class="fl-brand-tab__add" data-action="add-spacing" @click="brand.addLengthToken('spacing')">+ Add spacing token</button>
    </BrandCard>

    <BrandCard title="Layout" heading-id="fl-brand-layout-title">
      <div class="fl-brand-tab__layout">
        <TextField
          v-for="[key, label, help] in LAYOUT"
          :id="`fl-brand-layout-${key}`"
          :key="key"
          :label="label"
          :help="help"
          :model-value="d.layout[key]"
          :disabled="disabled"
          :error="brand.errorFor(`layout.${key}`)"
          :provenance="key === 'sectionMax' ? 'layout:sectionMax' : undefined"
          @update:model-value="(v) => brand.edit((m) => (m.layout[key] = v))"
        />
      </div>
    </BrandCard>

    <BrandCard title="Border radius" heading-id="fl-brand-radius-title">
      <template #aside><ProvenanceSummary :keys="radiusKeys" /></template>
      <TokenRows list="radius" :rows="radius" :labels="RADIUS_LABELS" />
      <button v-if="!disabled" type="button" class="fl-brand-tab__add" data-action="add-radius" @click="brand.addLengthToken('radius')">+ Add radius token</button>
    </BrandCard>

    <AuditList label="Spacing audit" :findings="findings" />
  </div>
</template>

<style scoped>
.fl-brand-tab {
  container-type: inline-size;
  display: grid;
  gap: 0.875rem;
}

.fl-brand-tab__base {
  display: grid;
  grid-template-columns: minmax(0, 20rem) auto;
  justify-content: start;
  align-items: start;
  gap: 0.75rem;
}

.fl-brand-tab__action {
  justify-self: start;
  margin-top: 1.375rem;
}

.fl-brand-tab__layout {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: start;
  gap: 0.75rem;
}

.fl-brand-tab__add {
  width: 100%;
  margin-top: 0.5rem;
  padding: 0.5rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

@container (width < 30rem) {
  .fl-brand-tab__layout {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
