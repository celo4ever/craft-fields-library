<script setup lang="ts">
import ComponentCard from './ComponentCard.vue';
import type { CardGroup, GroupCard } from './types';

/**
 * The presets index's components grouped as cards (§7.1, E86), each group headed by its label and its number of
 * components; a `badge` slot, given each card, fills every card's badge slot.
 */
defineProps<{ groups: ReadonlyArray<CardGroup> }>();

defineSlots<{ badge?: (props: { card: GroupCard }) => unknown }>();
</script>

<template>
  <section v-for="group in groups" :key="group.key" class="fl-pl-index__category" :data-category="group.key">
    <h3 class="fl-pl-index__category-title">
      {{ group.label }}<span class="fl-pl-index__category-count" data-fl-category-count>{{ group.cards.length }}</span>
    </h3>
    <ul class="fl-pl-index__cards">
      <li v-for="card in group.cards" :key="card.key">
        <ComponentCard :item="card.item" :href="card.href" :figma-node="card.figmaNode ?? null" :thumb="card.thumb ?? null">
          <template v-if="$slots.badge" #badge><slot name="badge" :card="card" /></template>
        </ComponentCard>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.fl-pl-index__category + .fl-pl-index__category {
  margin-top: 1.75rem;
}

.fl-pl-index__category-title {
  display: flex;
  align-items: baseline;
  gap: 0.5rem;
  margin: 0 0 0.625rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-pl-index__category-count {
  font-weight: 500;
  letter-spacing: 0;
}

.fl-pl-index__cards {
  display: grid;
  /* Two columns at least, so a phone does not stack one tall card per row. */
  grid-template-columns: repeat(auto-fill, minmax(min(12.5rem, calc(50% - 0.4375rem)), 1fr));
  gap: 0.875rem;
  margin: 0;
  padding: 0;
  list-style: none;
}
</style>
