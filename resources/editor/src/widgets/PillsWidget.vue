<script setup lang="ts">
/**
 * `pills` (E34): one toggle pill per value. A value with a `display` preview shows it, painted with the
 * live brand variables on the widget root: font weights as "Aa", button variants as a mini button, a shape as a wide
 * swatch of it in the text colour, its name the button's. Other values show their label. A group taking exact values (I3b) ends the pills with its exact-value input; a custom
 * shadow (boxShadow's custom kind, a Figma shadow an import translated) set at the scope or inherited by it gets one
 * more pill, «Custom shadow» over a swatch casting it, which behaves like the others and offers no shadow editor: the
 * shadow is the design's.
 */
import { computed } from 'vue';
import ChoiceButton from './ChoiceButton.vue';
import CustomValueInput from './CustomValueInput.vue';
import Icon from './Icon.vue';
import WidgetFrame from './WidgetFrame.vue';
import { optionText } from './layout';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';
import { isShapePreview, previewStyle, previewText } from './preview';
import { CUSTOM_SHADOW_LABEL, customShadowCss } from './shadow';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);

/** The custom shadow the scope shows: its own value, else the one it inherits; null when neither is one. */
const shadow = computed(() => {
  const value = props.value ?? props.inherited?.value ?? null;
  const css = customShadowCss(c.def.value, value);
  return css === null || value === null ? null : { value, css };
});
</script>

<template>
  <WidgetFrame
    kind="pills"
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
      class="fl-pills"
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
        :title="optionText(option)"
        :label="option.preview ? option.label : null"
        :ring="option.preview !== null"
        @pick="c.pick(option.value)"
      >
        <span
          v-if="option.preview"
          class="fl-pills__preview"
          :class="{ 'fl-pills__preview--shape': isShapePreview(option.preview) }"
          :style="previewStyle(option.preview)"
          :aria-hidden="isShapePreview(option.preview) ? 'true' : undefined"
          data-preview
        >{{ previewText(option) }}</span>
        <Icon v-else-if="option.icon" :name="option.icon" />
        <span v-else>{{ option.label }}</span>
      </ChoiceButton>
      <ChoiceButton
        v-if="shadow !== null"
        :value="shadow.value"
        :pressed="c.isActive(shadow.value)"
        :inherited="c.isInherited(shadow.value)"
        :disabled="c.isDisabled.value"
        :title="`${CUSTOM_SHADOW_LABEL}: ${shadow.css}`"
        data-custom="shadow"
        @pick="c.pick(shadow.value)"
      >
        <span class="fl-pills__shadow" :style="{ boxShadow: shadow.css }" aria-hidden="true" />
        <span>{{ CUSTOM_SHADOW_LABEL }}</span>
      </ChoiceButton>
      <CustomValueInput :group="group" :value="value" :inherited="inherited?.value ?? null" :label="c.label.value" :disabled="c.isDisabled.value" @change="c.set" />
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-pills {
  display: flex;
  flex-wrap: wrap;
  gap: 4px;
}

.fl-pills__shadow {
  display: inline-block;
  width: 12px;
  height: 12px;
  border-radius: 2px;
  background: var(--fl-ed-bg);
}

.fl-pills__preview {
  display: inline-block;
  padding: 2px 8px;
  font-size: 11px;
  line-height: 1.4;
  white-space: nowrap;
}

/* A shape is wide: a 4:1 swatch reads as the edge it draws. */
.fl-pills__preview--shape {
  width: 44px;
  height: 11px;
  margin: 2px 0;
  padding: 0;
}
</style>
