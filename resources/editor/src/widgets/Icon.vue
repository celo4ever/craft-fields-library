<script setup lang="ts">
/**
 * One icon of the editor set, as inline SVG with currentColor. Decorative by default (aria-hidden); with a
 * `label` it becomes an image with that accessible name. An unknown name draws nothing.
 */
import { computed } from 'vue';
import { ICONS, isIconName } from './icons';

const props = withDefaults(defineProps<{ name: string; size?: number; label?: string | null }>(), { size: 16, label: null });

const icon = computed(() => (isIconName(props.name) ? ICONS[props.name] : null));
</script>

<template>
  <svg
    v-if="icon"
    class="fl-icon"
    :width="size"
    :height="size"
    viewBox="0 0 16 16"
    fill="none"
    stroke="currentColor"
    stroke-width="1.4"
    stroke-linecap="round"
    stroke-linejoin="round"
    :data-icon="name"
    :role="label ? 'img' : undefined"
    :aria-label="label ?? undefined"
    :aria-hidden="label ? undefined : 'true'"
    focusable="false"
  >
    <component :is="shape.tag" v-for="(shape, index) in icon.shapes" :key="index" v-bind="shape.attrs" />
  </svg>
</template>

<style scoped>
.fl-icon {
  display: inline-block;
  flex: none;
  vertical-align: middle;
}
</style>
