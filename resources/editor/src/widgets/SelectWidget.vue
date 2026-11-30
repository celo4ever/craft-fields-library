<script setup lang="ts">
/**
 * The `select` widget and the fallback of any kind the set does not know: a labelled SelectMenu over the
 * group's values. The empty option clears the scope and names the inherited value when one shows
 * through (E40); a stored value the group does not offer stays selectable so it is never lost silently.
 * A group taking exact values (I3b) has its exact-value input after the select, which then shows the empty
 * option while a custom value is set. Values display puts under a heading (a Brand text style's sizes) are listed
 * under it, each named by its breakpoint, after the others, and the Brand's spacing or radius tokens before the scale
 * (scaleOptions()); in a panel row whose text style gives the value, the empty option says so.
 */
import { computed, inject } from 'vue';
import CustomValueInput from './CustomValueInput.vue';
import WidgetFrame from './WidgetFrame.vue';
import { scopeLabel } from './cascade';
import { menuOption, optionText, scaleOptions } from './layout';
import { ROW_CONTEXT } from './rowContext';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import type { SelectMenuOption } from '../presets/ui/selectMenu';
import { useBootStore } from '../store/boot';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);
const boot = useBootStore();
const row = inject(ROW_CONTEXT, null);

const selected = computed(() => (props.value === null || c.custom.value ? null : props.value));
const emptyLabel = computed(() => {
  const inherited = c.option(c.inheritedValue.value);
  if (inherited !== null) {
    return `${optionText(inherited)} (${c.caption.value ?? 'inherited'})`;
  }
  if (row?.value.fromStyle) {
    return 'From the text style';
  }
  // A group with a value of its own named None (Motion) says what its empty choice is, so the two read apart.
  return c.options.value.some((option) => option.value === 'none') ? 'Not set' : '—';
});
const options = computed<SelectMenuOption[]>(() => [
  ...(c.unknown.value && props.value !== null ? [{ value: props.value, label: props.value }] : []),
  ...scaleOptions(c.options.value).map((option) => menuOption(option, (key) => scopeLabel(key, boot.registry))),
]);
</script>

<template>
  <WidgetFrame
    kind="select"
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
    <div class="fl-sel-row">
      <SelectMenu
        class="fl-sel"
        compact
        :model-value="selected"
        :options="options"
        :empty-label="emptyLabel"
        :inherited-value="c.inheritedValue.value"
        :label="showLabel ? null : c.label.value"
        :labelledby="showLabel ? `${c.id}-label` : null"
        :describedby="c.caption.value ? `${c.id}-caption` : null"
        :disabled="c.isDisabled.value"
        @update:model-value="c.set"
      />
      <CustomValueInput :group="group" :value="value" :inherited="inherited?.value ?? null" :label="c.label.value" :disabled="c.isDisabled.value" @change="c.set" />
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-sel-row {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.fl-sel {
  min-width: 0;
}
</style>
