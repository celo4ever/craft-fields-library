<script setup lang="ts">
/**
 * One accordion section of the settings panel (E18): a header button with the registry icon, the label and
 * the count of values set in it, controlling a content region. The content mounts only while the section
 * is open, so collapsed sections load no thumbnails or assets.
 */
import { computed } from 'vue';
import { Icon } from '../widgets';

const props = withDefaults(
  defineProps<{
    id: string;
    label: string;
    icon?: string;
    badge?: number;
    open: boolean;
    badgeTitle?: string;
  }>(),
  { icon: '', badge: 0, badgeTitle: '' },
);

const emit = defineEmits<{ (event: 'toggle'): void }>();

const headId = computed(() => `fl-panel-section-${props.id}-head`);
const bodyId = computed(() => `fl-panel-section-${props.id}`);
const badgeLabel = computed(() => props.badgeTitle !== '' ? props.badgeTitle : `${props.badge} set`);
</script>

<template>
  <section class="fl-psec" :class="{ 'is-open': open }" :data-section="id">
    <h3 class="fl-psec__heading">
      <button
        :id="headId"
        type="button"
        class="fl-psec__head"
        :aria-expanded="open"
        :aria-controls="bodyId"
        @click="emit('toggle')"
      >
        <!-- Registry section icons are plugin-defined SVG markup (controls.json `sections`). -->
        <span v-if="icon !== ''" class="fl-psec__icon" aria-hidden="true" v-html="icon" />
        <span class="fl-psec__label">{{ label }}</span>
        <span v-if="badge > 0" class="fl-psec__badge" :title="badgeLabel">
          <span aria-hidden="true">• {{ badge }}</span>
          <span class="fl-ed-visually-hidden">, {{ badgeLabel }}</span>
        </span>
        <Icon class="fl-psec__chevron" :name="open ? 'chevron-down' : 'chevron-right'" :size="14" />
      </button>
    </h3>
    <div v-show="open" :id="bodyId" class="fl-psec__body" role="region" :aria-labelledby="headId">
      <slot v-if="open" />
    </div>
  </section>
</template>

<style scoped>
.fl-psec {
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-psec__heading {
  margin: 0;
  font-size: inherit;
}

.fl-psec__head {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  width: 100%;
  padding: 0.625rem 0.875rem;
  border: 0;
  background: none;
  color: var(--fl-ed-fg);
  font: inherit;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
}

.fl-psec__head:hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-psec__icon {
  display: inline-flex;
  flex: none;
  width: 1rem;
  height: 1rem;
  color: var(--fl-ed-fg-muted);
}

.fl-psec__icon :deep(svg) {
  width: 100%;
  height: 100%;
}

.fl-psec__label {
  flex: 1 1 auto;
}

.fl-psec__badge {
  color: var(--fl-ed-accent);
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-psec__chevron {
  color: var(--fl-ed-fg-muted);
}

.fl-psec__body {
  display: grid;
  gap: 0.875rem;
  padding: 0.25rem 0.875rem 1rem;
}
</style>
