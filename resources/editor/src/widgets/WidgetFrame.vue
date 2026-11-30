<script setup lang="ts">
/**
 * The chrome every widget shares: the root carrying the brand variables (so `var(--fl-…)` swatches and
 * previews resolve natively), the optional visible label and help, the control slot, the dimmed
 * "inherited from <bp>" caption (E40) and a note for a stored value the group does not offer. Inside a
 * panel row (ROW_CONTEXT) the label is a PropertyLabel: coloured by where the value comes from, with its
 * reset and values popover (P7), which also stands in for the inherited caption (kept for screen readers).
 */
import { inject } from 'vue';
import PropertyLabel from './PropertyLabel.vue';
import { ROW_CONTEXT } from './rowContext';

withDefaults(
  defineProps<{
    kind: string;
    group: string;
    labelId: string;
    captionId: string;
    label: string;
    help?: string | null;
    showLabel?: boolean;
    caption?: string | null;
    unknownValue?: string | null;
    brandStyle: Record<string, string>;
    disabled: boolean;
  }>(),
  { help: null, showLabel: false, caption: null, unknownValue: null },
);

const row = inject(ROW_CONTEXT, null);
</script>

<template>
  <div class="fl-w" :class="{ 'is-disabled': disabled }" :style="brandStyle" :data-widget="kind" :data-group="group">
    <PropertyLabel v-if="showLabel && row !== null" :row="row" :label="label" :label-id="labelId" :help="help" />
    <div v-else-if="showLabel" class="fl-w__head">
      <span :id="labelId" class="fl-w__label">{{ label }}</span>
      <span v-if="help" class="fl-w__help">{{ help }}</span>
    </div>
    <slot />
    <p v-if="caption" :id="captionId" class="fl-w__caption" :class="{ 'fl-ed-visually-hidden': row !== null }" data-inherited-caption>{{ caption }}</p>
    <p v-if="unknownValue" class="fl-w__caption fl-w__caption--warn">Stored value “{{ unknownValue }}” is not offered here.</p>
  </div>
</template>

<style scoped>
.fl-w {
  display: grid;
  gap: 6px;
  min-width: 0;
}

.fl-w__head {
  display: grid;
  gap: 2px;
}

.fl-w__label {
  font-size: 12px;
  font-weight: 600;
  color: var(--fl-ed-fg);
}

.fl-w__help {
  font-size: 11px;
  color: var(--fl-ed-fg-muted);
}

.fl-w__caption {
  margin: 0;
  font-size: 11px;
  font-style: italic;
  color: var(--fl-ed-fg-muted);
}

.fl-w__caption--warn {
  font-style: normal;
  color: var(--fl-ed-warning);
}
</style>
