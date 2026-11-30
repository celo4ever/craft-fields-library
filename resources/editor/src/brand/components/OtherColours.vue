<script setup lang="ts">
/**
 * The Brand's colours beyond its accents and its neutral scale, as one card in two kinds: its scales, the Brand's own
 * colour groups, each ten stops and their tokens (<slug>-50 … <slug>-900), edited by one colour or stop by stop; and
 * its single colours, those of no group, each one token (a Figma file's «navy/bg», NamedColors). How the Brand stores
 * them is unchanged: one card only says that both are ways to add a colour.
 */
import { computed } from 'vue';
import BrandCard from './BrandCard.vue';
import ColorField from './ColorField.vue';
import NamedColors from './NamedColors.vue';
import ProvenanceSummary from './ProvenanceSummary.vue';
import StopEditor from './StopEditor.vue';
import TextField from './TextField.vue';
import { useGroupFields } from '../groupFields';
import { LIBRARY_GROUPS, groupOf, groupStops } from '../model';
import { useBrandStore } from '../store';
import type { BrandModel } from '../types';

defineProps<{ disabled: boolean }>();

const brand = useBrandStore();
const d = computed(() => brand.draft as BrandModel);
const { base, groupError, stopKeys } = useGroupFields();

/** The Brand's own colour groups, each with whether the server stores it (a stored group's slug never changes). */
const extras = computed(() =>
  d.value.colorGroups.flatMap((group) => (LIBRARY_GROUPS.includes(group.slug) ? [] : [{ group, stored: brand.saved !== null && groupOf(brand.saved, group.slug) !== undefined }])),
);

/** The provenance keys of both kinds, which the card's Figma summary counts. */
const keys = computed(() => [
  ...stopKeys(...extras.value.map((e) => e.group.slug)),
  ...d.value.colors.filter((c) => c.group === null).map((c) => `color:${c.slug}`),
]);
</script>

<template>
  <BrandCard title="Other colours" heading-id="fl-brand-other-title">
    <template #aside><ProvenanceSummary :keys="keys" /></template>
    <p class="fl-brand-other__intro">A scale gives ten shades and their tokens, such as a success green. A single colour gives one token, such as a Figma file’s navy/bg.</p>

    <h4 class="fl-brand-other__kind" data-kind="scales">Scales</h4>
    <p v-if="extras.length === 0" class="fl-brand-other__empty">No scales of your own yet.</p>
    <div v-for="({ group, stored }, i) in extras" :key="stored ? `stored:${group.slug}` : `new:${i}`" class="fl-brand-extra" data-extra-row :data-group="group.slug">
      <div class="fl-brand-extra__head">
        <TextField
          :id="`fl-brand-extra-${i}-name`"
          label="Name"
          :model-value="group.name"
          :disabled="disabled"
          :error="groupError(group.slug, 'name')"
          :help="`Tokens: ${group.slug}-50 … ${group.slug}-900${stored ? '' : ' (once saved)'}`"
          @update:model-value="(v) => brand.renameGroup(group.slug, v)"
        />
        <button
          v-if="!disabled"
          type="button"
          class="fl-brand-extra__remove"
          :aria-label="`Remove colour ${group.name}`"
          data-action="remove-extra"
          @click="brand.removeGroup(group.slug)"
        >
          ✕
        </button>
      </div>
      <ColorField
        :id="`fl-brand-extra-${i}`"
        label="Colour"
        :model-value="base(group.slug)"
        :stops="groupStops(d, group.slug)"
        :chips="false"
        :disabled="disabled"
        :error="groupError(group.slug, 'hex')"
        :provenance="`group:${group.slug}`"
        @update:model-value="(v) => brand.setGroupColor(group.slug, v)"
      />
      <StopEditor :group="group.slug" :label="group.name" :disabled="disabled" />
    </div>
    <button v-if="!disabled" type="button" class="fl-brand-other__add" data-action="add-extra" @click="brand.addGroup()">+ Add scale</button>

    <h4 class="fl-brand-other__kind" data-kind="single">Single colours</h4>
    <NamedColors :disabled="disabled" />
  </BrandCard>
</template>

<style scoped>
.fl-brand-other__intro,
.fl-brand-other__empty {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-brand-other__kind {
  margin: 0.5rem 0 0;
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  text-transform: uppercase;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-extra {
  display: grid;
  gap: 0.5rem;
  padding-bottom: 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-brand-extra__head {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
}

.fl-brand-extra__head > :first-child {
  flex: 1 1 auto;
}

.fl-brand-extra__remove {
  flex: none;
  margin-top: 1.25rem;
  width: var(--fl-ed-control-height);
  height: var(--fl-ed-control-height);
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-error);
  cursor: pointer;
}

.fl-brand-other__add {
  width: 100%;
  padding: 0.5rem;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-brand-other__add:hover {
  border-color: var(--fl-ed-fg-muted);
  color: var(--fl-ed-fg);
}
</style>
