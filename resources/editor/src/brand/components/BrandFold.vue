<script setup lang="ts">
/**
 * A folded group of the Brand page's cards (More colours, Advanced): a heading button that opens and closes its
 * region, with one line summing up what it holds. Its cards stay mounted while it is closed, so a draft, a stop being
 * edited and the Figma badges survive a fold; it starts closed and opens by itself while an error falls inside it.
 */
import { ref, useId, watch } from 'vue';
import Icon from '../../widgets/Icon.vue';

const props = withDefaults(defineProps<{ name: string; title: string; summary?: string; errors?: number; defaultOpen?: boolean }>(), { summary: '', errors: 0, defaultOpen: false });

const id = `fl-brand-fold-${useId()}`;
const open = ref(props.defaultOpen);

watch(
  () => props.errors,
  (count) => {
    if (count > 0) {
      open.value = true;
    }
  },
  { immediate: true },
);
</script>

<template>
  <section class="fl-brand-fold" :class="{ 'is-open': open }" :data-fold="name">
    <h3 class="fl-brand-fold__heading">
      <button :id="`${id}-head`" type="button" class="fl-brand-fold__head" :aria-expanded="open" :aria-controls="`${id}-body`" @click="open = !open">
        <Icon class="fl-brand-fold__chevron" :name="open ? 'chevron-down' : 'chevron-right'" :size="14" />
        <span class="fl-brand-fold__title">{{ title }}</span>
        <span v-if="errors > 0" class="fl-brand-fold__errors" data-fold-errors>{{ errors }} {{ errors === 1 ? 'error' : 'errors' }}</span>
        <span v-if="summary" class="fl-brand-fold__summary" data-fold-summary>{{ summary }}</span>
      </button>
    </h3>
    <div :id="`${id}-body`" class="fl-brand-fold__body" role="region" :aria-labelledby="`${id}-head`" :hidden="!open">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.fl-brand-fold {
  display: grid;
  gap: 0.875rem;
}

.fl-brand-fold__heading {
  margin: 0;
}

.fl-brand-fold__head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.25rem 0.5rem;
  width: 100%;
  padding: 0.625rem 0.875rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg);
  font: inherit;
  font-weight: 400;
  text-align: left;
  cursor: pointer;
}

.fl-brand-fold__head:hover {
  border-color: var(--fl-ed-border-strong);
}

.fl-brand-fold__chevron {
  align-self: center;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-fold__title {
  font-size: 0.8125rem;
  font-weight: 600;
}

.fl-brand-fold__errors {
  padding: 0 0.375rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
  font-size: 0.6875rem;
  font-weight: 600;
}

.fl-brand-fold__summary {
  flex-basis: 100%;
  padding-left: 1.375rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-brand-fold__body {
  display: grid;
  gap: 0.875rem;
}

.fl-brand-fold__body[hidden] {
  display: none;
}
</style>
