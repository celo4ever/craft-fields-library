<script setup lang="ts">
/**
 * The colour widget (`colorDots`, the registry's kind; docs/specs/P7-EDITOR-UX.md §6g): a SelectMenu of the group's
 * colours in the colour list's groups (colourMenu.ts), the colours that follow the background first, each Brand scale
 * a strip, then the single and the fixed colours. Its trigger shows the colour set at the scope, else the one showing
 * through, dimmed, with its swatch and name. Brand swatches are `var(--fl-…)`, resolved by the Brand variables on the
 * widget root, so they show the live Brand colours. The palette is the only choice [owner §0.1.2]: anything else goes
 * in the node's Advanced box.
 * - The empty choice, «No colour», clears the scope, and names the colour showing through when there is one, as the
 *   select widget's does (E40): the one inherited, else the group's fallback, the Brand colour the plugin draws while a
 *   preset sets none (a form theme's colours, «from the Brand»).
 * - A custom gradient (bgColor's custom kind, a Figma gradient fill an import translated), set at the scope or
 *   inherited by it, is listed among the fixed colours, painted with its CSS and named "Custom gradient". There is no
 *   gradient editor: the gradient is the design's.
 * - A stored value the group does not offer stays listed, so it is never lost silently.
 */
import { computed } from 'vue';
import WidgetFrame from './WidgetFrame.vue';
import { colourOptions } from './colourMenu';
import { CUSTOM_GRADIENT_LABEL, customGradientCss } from './gradient';
import type { WidgetEmits, WidgetOption, WidgetProps } from './types';
import { useChoice } from './useChoice';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import { useBootStore } from '../store/boot';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);
const boot = useBootStore();

const NONE_LABEL = 'No colour';
/** The colour list may be long: taller than a select's. */
const LIST_HEIGHT = 420;

/** The value the scope shows: its own, else the one it inherits; null for none. */
const shown = computed(() => props.value ?? c.inheritedValue.value);

/**
 * @pre none.
 * @post Returns an option of value, named label and painted with swatch, outside the group's own options.
 */
function extraOption(value: string, label: string, swatch: string | null): WidgetOption {
  return { value, class: '', label, icon: null, swatch, px: null, provenance: null, preview: null, var: null, group: null, breakpoint: null };
}

/** The custom gradient the scope shows, as an option painted with its CSS; null when it shows none. */
const gradient = computed(() => {
  const css = customGradientCss(c.def.value, shown.value);
  return css === null || shown.value === null ? null : extraOption(shown.value, CUSTOM_GRADIENT_LABEL, css);
});
const options = computed(() =>
  colourOptions(
    [...c.options.value, ...(gradient.value === null ? [] : [gradient.value]), ...(c.unknown.value && props.value !== null ? [extraOption(props.value, props.value, null)] : [])],
    boot.brand.vars,
    shown.value,
  ),
);
const emptyLabel = computed(() => {
  if (c.inheritedValue.value === null) {
    return NONE_LABEL;
  }
  const inherited = options.value.find((option) => option.value === c.inheritedValue.value);
  return inherited === undefined ? NONE_LABEL : `${inherited.label} (${c.caption.value ?? 'inherited'})`;
});
</script>

<template>
  <WidgetFrame
    kind="colorDots"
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
    <SelectMenu
      class="fl-colours"
      compact
      :model-value="value"
      :options="options"
      :empty-label="emptyLabel"
      :inherited-value="c.inheritedValue.value"
      :label="showLabel ? null : c.label.value"
      :labelledby="showLabel ? `${c.id}-label` : null"
      :describedby="c.caption.value ? `${c.id}-caption` : null"
      :disabled="c.isDisabled.value"
      search-label="Search colours"
      :max-height="LIST_HEIGHT"
      @update:model-value="c.set"
    />
  </WidgetFrame>
</template>

<style scoped>
.fl-colours {
  min-width: 0;
}
</style>
