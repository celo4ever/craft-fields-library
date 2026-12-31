<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import BrandCard from './BrandCard.vue';
import ProvenanceSummary from './ProvenanceSummary.vue';
import Segmented from './Segmented.vue';
import TypeStyleRow from './TypeStyleRow.vue';
import { BREAKPOINTS } from '../css';
import { useBrandStore } from '../store';
import type { BrandModel, Breakpoint } from '../types';

/**
 * The type scale (E104–E106, BRAND-TOKENS.md phase 5): one row per text style, each opening its editor below it (rows
 * open independently, and a style the server refused opens by itself); the breakpoint the rows' sizes, line heights
 * and letter spacings show and edit; one letter spacing applied to every style at once.
 */
const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const disabled = computed(() => !brand.editable);

/** The breakpoint the rows show and edit. */
const bp = ref<Breakpoint>('base');
const bpOptions = BREAKPOINTS.map((step) => ({ value: step, label: step === 'base' ? 'Base' : step.toUpperCase() }));

/** The styles open, by slug. */
const open = ref<ReadonlySet<string>>(new Set());

/**
 * @pre slug is a text style's slug.
 * @post That style is open, or closed when it was.
 */
function toggle(slug: string): void {
  const next = new Set(open.value);
  if (!next.delete(slug)) {
    next.add(slug);
  }
  open.value = next;
}

/**
 * @pre none.
 * @post Appends a custom text style and opens its editor row.
 */
function addStyle(): void {
  const slug = brand.addTextStyle();
  if (slug !== null) {
    open.value = new Set([...open.value, slug]);
  }
}

/**
 * @pre oldSlug was open; newSlug is its updated slug.
 * @post Keeps the renamed style's editor row open.
 */
function onRenamed(oldSlug: string, newSlug: string): void {
  if (oldSlug === newSlug || !open.value.has(oldSlug)) {
    return;
  }
  const next = new Set(open.value);
  next.delete(oldSlug);
  next.add(newSlug);
  open.value = next;
}

// A style the server refused opens, so its error shows at its field.
watch(
  () => brand.errors,
  (errors) => {
    const refused = d.value.textStyles.filter((_, i) => errors.some((e) => e.path?.startsWith(`brand.textStyles.${i}.`) === true)).map((s) => s.slug);
    if (refused.length > 0) {
      open.value = new Set([...open.value, ...refused]);
    }
  },
  { immediate: true },
);

const keys = computed(() => d.value.textStyles.map((style) => `textStyle:${style.slug}`));

/** The letter spacing «Apply to all» sets, as typed; it starts as the one every style shares, else empty («Mixed»). */
const shared = [...new Set(d.value.textStyles.map((style) => style.letterSpacings.base ?? 0))];
const allSpacing = ref(shared.length === 1 ? String(shared[0]) : '');
// Read as the type scale's fields are: a CSS number, a typed comma taken as the point.
const allSpacingValue = computed(() => (allSpacing.value.trim() === '' ? NaN : Number(allSpacing.value.replace(',', '.'))));
</script>

<template>
  <BrandCard title="Type scale" heading-id="fl-brand-type-scale-title">
    <template #aside><ProvenanceSummary :keys="keys" /></template>
    <div class="fl-brand-scale">
      <div class="fl-brand-scale__bar">
        <span class="fl-brand-scale__bar-label" aria-hidden="true">Editing at</span>
        <Segmented v-model="bp" name="fl-brand-type-bp" label="The breakpoint whose size, line height and letter spacing the styles show and edit" :options="bpOptions" hook="bp" data-fl-type-breakpoint />
        <span class="fl-brand-scale__bar-note">{{ bp === 'base' ? 'Every screen, unless a wider breakpoint sets its own.' : 'Empty values take the breakpoint below.' }}</span>
      </div>
      <div class="fl-brand-scale__list">
        <TypeStyleRow v-for="(style, i) in d.textStyles" :key="style.slug" :index="i" :bp="bp" :open="open.has(style.slug)" @toggle="toggle(style.slug)" @renamed="onRenamed" />
      </div>
      <button v-if="!disabled" type="button" class="fl-brand-scale__add" data-action="add-text-style" @click="addStyle">+ Add text style</button>
      <div v-if="!disabled" class="fl-brand-scale__all">
        <label for="fl-brand-spacing-all">Letter spacing for every style (em)</label>
        <input id="fl-brand-spacing-all" :value="allSpacing" type="text" inputmode="decimal" autocomplete="off" placeholder="Mixed" @input="allSpacing = ($event.target as HTMLInputElement).value" />
        <button type="button" class="btn small" :disabled="!Number.isFinite(allSpacingValue)" data-action="apply-letter-spacing" @click="brand.applyLetterSpacing(allSpacingValue)">Apply to all styles</button>
      </div>
    </div>
  </BrandCard>
</template>

<style scoped>
.fl-brand-scale {
  container: type-scale / inline-size;
  display: grid;
  gap: 0.5rem;
}

.fl-brand-scale__bar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem 0.625rem;
  padding-bottom: 0.625rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-scale__bar-label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-brand-scale__bar-note {
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}

.fl-brand-scale__list {
  display: grid;
}

.fl-brand-scale__add {
  width: 100%;
  margin-top: 0.25rem;
  padding: 0.5rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-brand-scale__all {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  padding-top: 0.75rem;
  border-top: 1px solid var(--fl-ed-border);
}

.fl-brand-scale__all label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-brand-scale__all input {
  width: 5.5rem;
  height: var(--fl-ed-control-height);
  padding: 0 0.5rem;
  box-sizing: border-box;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.8125rem;
}
</style>
