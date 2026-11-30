<script setup lang="ts">
import type { Finding } from '../types';

/**
 * A design audit (E103, E106, E107): one row per finding with an OK or warning dot. Advisory only.
 */
defineProps<{ findings: ReadonlyArray<Finding>; label: string }>();
</script>

<template>
  <section class="fl-brand-audit" :aria-label="label">
    <h3 class="fl-brand-audit__title">{{ label }}</h3>
    <ul class="fl-brand-audit__list">
      <li v-for="(finding, i) in findings" :key="`${finding.rule}-${i}`" class="fl-brand-audit__item" :data-rule="finding.rule" :data-status="finding.status">
        <span class="fl-brand-audit__dot" :class="`fl-brand-audit__dot--${finding.status}`" role="img" :aria-label="finding.status === 'ok' ? 'OK' : 'Warning'"></span>
        <span>{{ finding.message }}</span>
      </li>
    </ul>
  </section>
</template>

<style scoped>
.fl-brand-audit {
  margin-top: 0.25rem;
}

.fl-brand-audit__title {
  margin: 0 0 0.375rem;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--fl-ed-fg-muted);
}

.fl-brand-audit__list {
  display: grid;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-brand-audit__item {
  display: flex;
  align-items: flex-start;
  gap: 0.5rem;
  font-size: 0.75rem;
  line-height: 1.4;
}

.fl-brand-audit__dot {
  flex: none;
  width: 0.5rem;
  height: 0.5rem;
  margin-top: 0.3rem;
  border-radius: 50%;
}

.fl-brand-audit__dot--ok {
  background: var(--fl-ed-success);
}

.fl-brand-audit__dot--warn {
  background: var(--fl-ed-warning);
}
</style>
