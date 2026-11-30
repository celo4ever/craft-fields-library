<script setup lang="ts">
/**
 * `segmented` (E33): a joined strip of toggle buttons, one per value, with the display label or icon. A
 * long list (the spacing scale) keeps its named values as buttons and puts the scale in a select; the values of
 * the Brand's text styles at each breakpoint (line height, letter spacing) go to a select under their style. A group
 * taking exact values (I3b: line height, letter spacing, a radius on its own) ends with its exact-value input.
 */
import { computed } from 'vue';
import ChoiceButton from './ChoiceButton.vue';
import CustomValueInput from './CustomValueInput.vue';
import Icon from './Icon.vue';
import ListSelect from './ListSelect.vue';
import WidgetFrame from './WidgetFrame.vue';
import { optionText, splitOptions } from './layout';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);

const split = computed(() => splitOptions(c.options.value, undefined, c.display.value?.buttons ?? null));
/** The list holds only the text styles' values. */
const styleList = computed(() => split.value.listed.length > 0 && split.value.listed.every((option) => option.group !== null));
const inheritedOption = computed(() => (props.value === null && props.inherited !== null ? c.option(props.inherited.value) : null));
</script>

<template>
  <WidgetFrame
    kind="segmented"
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
    <div class="fl-seg">
      <div
        v-if="split.buttons.length > 0"
        class="fl-seg__strip"
        role="group"
        :aria-label="showLabel ? undefined : c.label.value"
        :aria-labelledby="showLabel ? `${c.id}-label` : undefined"
        :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined"
      >
        <ChoiceButton
          v-for="option in split.buttons"
          :key="option.value"
          :value="option.value"
          :pressed="c.isActive(option.value)"
          :inherited="c.isInherited(option.value)"
          :disabled="c.isDisabled.value"
          :title="optionText(option)"
          :label="option.icon ? option.label : null"
          @pick="c.pick(option.value)"
        >
          <Icon v-if="option.icon" :name="option.icon" />
          <span v-else>{{ option.label }}</span>
        </ChoiceButton>
      </div>
      <ListSelect
        v-if="split.listed.length > 0"
        :options="split.listed"
        :value="value"
        :inherited="inheritedOption && split.listed.includes(inheritedOption) ? inheritedOption : null"
        :label="split.buttons.length === 0 ? c.label.value : styleList ? `${c.label.value} (text styles)` : `${c.label.value} (scale)`"
        :placeholder="styleList ? 'Text styles' : undefined"
        :disabled="c.isDisabled.value"
        @pick="c.set"
      />
      <CustomValueInput :group="group" :value="value" :inherited="inherited?.value ?? null" :label="c.label.value" :disabled="c.isDisabled.value" @change="c.set" />
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-seg {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  align-items: center;
}

.fl-seg__strip {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 2px;
}
</style>
