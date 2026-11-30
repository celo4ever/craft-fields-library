<script setup lang="ts">
/**
 * `toggle` (E31): a single-value group as one checkbox-style switch, labelled with the group label (the
 * value label as a tooltip). On sets the group's value; off clears the scope. With more than one value it
 * falls back to the segmented strip, so no value is lost.
 */
import { computed } from 'vue';
import Icon from './Icon.vue';
import SegmentedWidget from './SegmentedWidget.vue';
import WidgetFrame from './WidgetFrame.vue';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);

const only = computed(() => (c.options.value.length === 1 ? (c.options.value[0] ?? null) : null));
const on = computed(() => only.value !== null && props.value === only.value.value);
const inheritedOn = computed(() => only.value !== null && c.isInherited(only.value.value));
</script>

<template>
  <SegmentedWidget v-if="only === null" v-bind="props" @change="(next) => emit('change', next)" />
  <WidgetFrame
    v-else
    kind="toggle"
    :group="group"
    :label-id="`${c.id}-label`"
    :caption-id="`${c.id}-caption`"
    :label="c.label.value"
    :help="c.help.value"
    :show-label="false"
    :caption="c.caption.value"
    :unknown-value="c.unknown.value ? value : null"
    :brand-style="c.brandStyle.value"
    :disabled="c.isDisabled.value"
  >
    <button
      type="button"
      class="fl-toggle"
      :class="{ 'is-on': on, 'is-inherited': inheritedOn }"
      :aria-pressed="on ? 'true' : 'false'"
      :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined"
      :title="only.label !== c.label.value ? only.label : undefined"
      :disabled="c.isDisabled.value"
      :data-value="only.value"
      @click="c.pick(only.value)"
    >
      <span class="fl-toggle__box" aria-hidden="true"><Icon v-if="on || inheritedOn" name="check" :size="12" /></span>
      <span class="fl-toggle__label">{{ c.label.value }}</span>
    </button>
    <span v-if="showLabel && c.help.value" class="fl-toggle__help">{{ c.help.value }}</span>
  </WidgetFrame>
</template>

<style scoped>
.fl-toggle {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 2px 0;
  border: 0;
  background: transparent;
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 12px;
  cursor: pointer;
  justify-self: start;
}

.fl-toggle__box {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 16px;
  height: 16px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-bg);
}

.fl-toggle.is-on .fl-toggle__box {
  border-color: var(--fl-ed-accent);
  background: var(--fl-ed-accent);
}

.fl-toggle.is-inherited .fl-toggle__box {
  border-style: dashed;
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-toggle:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-toggle:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-toggle__help {
  font-size: 11px;
  color: var(--fl-ed-fg-muted);
}
</style>
