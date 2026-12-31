<script setup lang="ts">
import { computed } from 'vue';
import ProvenanceBadge from './ProvenanceBadge.vue';
import { LIBRARY_RADIUS, LIBRARY_SPACING } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel, LengthToken } from '../types';

/**
 * A list of length tokens as one table (the Spacing tab's scale and radius): each row its token (and its Figma name
 * when that differs), its value, what the value draws (a bar against the largest, or a box at that radius) and its
 * badge; the server's error and the Figma name are the value's description.
 */
const props = defineProps<{
  list: 'spacing' | 'radius';
  rows: ReadonlyArray<{ token: LengthToken; index: number }>;
  labels?: Readonly<Record<string, string>>;
}>();

const brand = useBrandStore();
const disabled = computed(() => !brand.editable);
const id = (slug: string): string => `fl-brand-${props.list}-${slug}`;
const library = computed(() => (props.list === 'spacing' ? LIBRARY_SPACING : LIBRARY_RADIUS));
const isCustom = (slug: string): boolean => !library.value.includes(slug);
const isUnsaved = (slug: string): boolean => isCustom(slug) && !(brand.saved?.[props.list] ?? []).some((t) => t.slug === slug);

/** Each spacing token's bar, as a share of the largest value, by slug. */
const bars = computed(() => {
  const px = props.rows.map(({ token }) => parseFloat(token.value) || 0);
  const max = Math.max(...px, 1);
  return Object.fromEntries(props.rows.map(({ token }, i) => [token.slug, `${Math.round(((px[i] ?? 0) / max) * 100)}%`]));
});

/**
 * @pre token is one of the rows' tokens.
 * @post Returns its description: the server's error on its value, else its Figma name when that differs from its slug.
 */
function describe(token: LengthToken, index: number): string | null {
  return brand.errorFor(`${props.list}.${index}.value`) ?? (token.name !== '' && token.name !== token.slug ? `Figma: ${token.name}` : null);
}

/**
 * @pre index is an index of the list.
 * @post The token's value is value.
 */
function setValue(index: number, value: string): void {
  brand.edit((m: BrandModel) => {
    const token = m[props.list][index];
    if (token !== undefined) {
      token.value = value;
    }
  });
}
</script>

<template>
  <div class="fl-brand-tokens" :data-tokens="list">
    <div class="fl-brand-tokens__row fl-brand-tokens__row--head" aria-hidden="true">
      <span>Token</span>
      <span>Value</span>
      <span />
      <span />
    </div>
    <div v-for="{ token, index } in rows" :key="token.slug" class="fl-brand-tokens__row" :data-token="token.slug">
      <input
        v-if="!disabled && isUnsaved(token.slug)"
        :id="id(`${token.slug}-slug`)"
        class="fl-brand-tokens__input fl-brand-tokens__slug"
        type="text"
        :aria-label="`${list === 'spacing' ? 'Spacing' : 'Radius'} token name`"
        :value="token.slug"
        data-field="slug"
        @change="brand.renameLengthToken(list, token.slug, ($event.target as HTMLInputElement).value)"
      />
      <label v-else class="fl-brand-tokens__name" :for="id(token.slug)">{{ labels?.[token.slug] ?? token.slug }}</label>
      <div class="fl-brand-tokens__value">
        <input
          :id="id(token.slug)"
          class="fl-brand-tokens__input"
          type="text"
          :value="token.value"
          :disabled="disabled"
          :aria-invalid="brand.errorFor(`${list}.${index}.value`) ? 'true' : undefined"
          :aria-describedby="describe(token, index) !== null ? `${id(token.slug)}-desc` : undefined"
          @input="setValue(index, ($event.target as HTMLInputElement).value)"
        />
      </div>
      <span class="fl-brand-tokens__visual" aria-hidden="true">
        <span v-if="list === 'spacing'" class="fl-brand-tokens__track"><span class="fl-brand-tokens__bar" :style="{ width: bars[token.slug] }" /></span>
        <span v-else class="fl-brand-tokens__corner" :style="{ borderTopLeftRadius: token.value }" />
      </span>
      <span class="fl-brand-tokens__badge">
        <ProvenanceBadge :of="`${list}:${token.slug}`" />
        <button v-if="!disabled && isCustom(token.slug)" type="button" class="btn small" data-action="remove-token" @click="brand.removeLengthToken(list, token.slug)">Remove</button>
      </span>
      <p
        v-if="describe(token, index) !== null"
        :id="`${id(token.slug)}-desc`"
        class="fl-brand-tokens__desc"
        :class="{ 'fl-brand-tokens__desc--error': brand.errorFor(`${list}.${index}.value`) }"
      >
        {{ describe(token, index) }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.fl-brand-tokens {
  container-type: inline-size;
  display: grid;
}

.fl-brand-tokens__row {
  display: grid;
  grid-template-columns: minmax(5rem, 9rem) 7rem minmax(0, 1fr) minmax(5.75rem, auto);
  align-items: center;
  gap: 0.25rem 0.75rem;
  padding: 0.3125rem 0;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-tokens__row:last-child {
  border-bottom: 0;
}

.fl-brand-tokens__row--head {
  padding-top: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  font-weight: 600;
}

.fl-brand-tokens__name {
  overflow: hidden;
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-brand-tokens__slug {
  min-width: 0;
}

.fl-brand-tokens__input {
  width: 100%;
  height: 1.875rem;
  padding: 0 0.5rem;
  box-sizing: border-box;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

.fl-brand-tokens__input:disabled {
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
}

.fl-brand-tokens__input[aria-invalid='true'] {
  border-color: var(--fl-ed-error);
}

.fl-brand-tokens__visual {
  display: flex;
  align-items: center;
  min-width: 0;
}

.fl-brand-tokens__track {
  display: block;
  width: 100%;
  height: 0.375rem;
  border-radius: 999px;
  background: var(--fl-ed-bg-muted);
}

.fl-brand-tokens__bar {
  display: block;
  height: 100%;
  max-width: 100%;
  border-radius: inherit;
  background: var(--fl-ed-accent);
}

.fl-brand-tokens__corner {
  display: block;
  width: 1.5rem;
  height: 1.5rem;
  border-top: 2px solid var(--fl-ed-accent);
  border-left: 2px solid var(--fl-ed-accent);
  background: var(--fl-ed-bg-subtle);
}

.fl-brand-tokens__badge {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 0.375rem;
}

.fl-brand-tokens__desc {
  grid-column: 2 / -1;
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
}

.fl-brand-tokens__desc--error {
  color: var(--fl-ed-error);
}

@container (width < 28rem) {
  .fl-brand-tokens__row {
    grid-template-columns: minmax(0, 1fr) 6rem 5.75rem;
  }

  .fl-brand-tokens__row--head span:nth-child(3),
  .fl-brand-tokens__visual {
    display: none;
  }

  .fl-brand-tokens__desc {
    grid-column: 1 / -1;
  }
}
</style>
