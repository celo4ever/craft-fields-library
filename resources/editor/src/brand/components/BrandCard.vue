<script setup lang="ts">
/**
 * A titled group of Brand fields or a preview card; its header's aside (the `aside` slot) holds what describes the
 * whole card, such as its Figma summary or badge, or its actions.
 */
withDefaults(defineProps<{ title?: string; headingId?: string; flush?: boolean }>(), { title: '', headingId: undefined, flush: false });
</script>

<template>
  <section class="fl-brand-card" :class="{ 'fl-brand-card--flush': flush }" :aria-labelledby="title ? headingId : undefined">
    <header v-if="title" class="fl-brand-card__head">
      <h3 :id="headingId" class="fl-brand-card__title">{{ title }}</h3>
      <div v-if="$slots.aside" class="fl-brand-card__aside"><slot name="aside" /></div>
    </header>
    <div class="fl-brand-card__body">
      <slot />
    </div>
  </section>
</template>

<style scoped>
.fl-brand-card {
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  overflow: hidden;
}

.fl-brand-card__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.25rem 0.75rem;
  min-height: 2.125rem;
  padding: 0.25rem 0.875rem;
  box-sizing: border-box;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg-subtle);
}

.fl-brand-card__aside {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.fl-brand-card__title {
  margin: 0;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-card__body {
  display: grid;
  gap: 0.75rem;
  padding: 0.875rem;
}

.fl-brand-card--flush .fl-brand-card__body {
  padding: 0;
  gap: 0;
}
</style>
