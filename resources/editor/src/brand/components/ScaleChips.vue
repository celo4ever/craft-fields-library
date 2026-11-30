<script setup lang="ts">
import { computed } from 'vue';
import { STOP_NAMES } from '../scale';

/**
 * The ten stops of a colour group as chips, each titled with its stop and hex; an empty chip for a stop the group
 * lacks. `name` titles the chips with the CSS variable (--fl-<name>-<stop>).
 */
const props = withDefaults(defineProps<{ scale: Readonly<Record<string, string>>; name?: string; size?: 'sm' | 'lg' }>(), { name: '', size: 'sm' });

const stops = computed(() => STOP_NAMES.map((stop) => ({ stop, color: props.scale[stop] ?? null })));
</script>

<template>
  <div class="fl-brand-chips" :class="`fl-brand-chips--${size}`" role="img" :aria-label="name ? `${name} scale` : 'Colour scale'">
    <span
      v-for="item in stops"
      :key="item.stop"
      class="fl-brand-chips__chip"
      :data-stop="item.stop"
      :style="item.color ? { background: item.color } : undefined"
      :title="item.color ? `${name ? `--fl-${name}-` : ''}${item.stop}: ${item.color}` : item.stop"
    ></span>
  </div>
</template>

<style scoped>
.fl-brand-chips {
  display: flex;
  gap: 2px;
  min-width: 0;
}

.fl-brand-chips__chip {
  flex: 1 1 0;
  min-width: 0.5rem;
  height: 1.25rem;
  border-radius: var(--fl-ed-radius-sm);
  background: repeating-linear-gradient(45deg, var(--fl-ed-bg-muted) 0 4px, var(--fl-ed-bg-subtle) 4px 8px);
  box-shadow: inset 0 0 0 1px var(--fl-ed-border);
}

.fl-brand-chips--lg .fl-brand-chips__chip {
  height: 1.5rem;
}
</style>
