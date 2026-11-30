<script setup lang="ts">
/**
 * `alignButtons` (E28): icon toggle buttons, one per value, drawn with the icon `display` names and named
 * by its label (`aria-pressed`, Q33). Its row may turn the icons a quarter (the row context's `turned`): an
 * alignment's icons are drawn along a column's cross axis, and turn where that axis runs top to bottom.
 */
import { inject } from 'vue';
import ChoiceButton from './ChoiceButton.vue';
import Icon from './Icon.vue';
import WidgetFrame from './WidgetFrame.vue';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';
import { ROW_CONTEXT } from './rowContext';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);
const row = inject(ROW_CONTEXT, null);
</script>

<template>
  <WidgetFrame
    kind="alignButtons"
    :group="group"
    :label-id="`${c.id}-label`"
    :caption-id="`${c.id}-caption`"
    :label="c.label.value"
    :help="c.help.value"
    :show-label="showLabel"
    :caption="c.caption.value"
    :unknown-value="c.unknown.value ? value : null"
    :brand-style="c.brandStyle.value"
    :disabled="c.isDisabled.value"
  >
    <div
      class="fl-align"
      role="group"
      :aria-label="showLabel ? undefined : c.label.value"
      :aria-labelledby="showLabel ? `${c.id}-label` : undefined"
      :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined"
    >
      <ChoiceButton
        v-for="option in c.options.value"
        :key="option.value"
        :value="option.value"
        :pressed="c.isActive(option.value)"
        :inherited="c.isInherited(option.value)"
        :disabled="c.isDisabled.value"
        :title="option.label"
        :label="option.label"
        @pick="c.pick(option.value)"
      >
        <Icon v-if="option.icon" :class="{ 'is-turned': row?.turned }" :name="option.icon" />
        <span v-else>{{ option.label }}</span>
      </ChoiceButton>
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-align {
  display: inline-flex;
  gap: 2px;
}

.fl-align .is-turned {
  transform: rotate(90deg);
}
</style>
