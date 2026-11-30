<script setup lang="ts">
/**
 * The select part of a long value list (the spacing scale, fixed sizes, a text style's values): a SelectMenu whose
 * empty option clears the scope, or names the inherited value when one shows through (E40); values display puts under
 * a heading are listed under it (menuOption()), and the Brand's tokens before the scale (scaleOptions()).
 */
import { computed } from 'vue';
import { scopeLabel } from './cascade';
import { menuOption, optionText, scaleOptions } from './layout';
import type { WidgetOption } from './types';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import { useBootStore } from '../store/boot';

const props = withDefaults(
  defineProps<{
    options: ReadonlyArray<WidgetOption>;
    value: string | null;
    inherited?: WidgetOption | null;
    label: string;
    disabled: boolean;
    describedby?: string | null;
    /** The empty option's text while nothing shows through. */
    placeholder?: string;
    /**
     * Whether the empty option says «(inherited)» after the value showing through; a narrow select (a box side) leaves it
     * to its dashed, dimmed trigger and the row's caption, so the value itself fits.
     */
    inheritedSuffix?: boolean;
  }>(),
  { inherited: null, describedby: null, placeholder: '—', inheritedSuffix: true },
);
const emit = defineEmits<{ (event: 'pick', value: string | null): void }>();

const boot = useBootStore();
const selected = computed(() => (props.value !== null && props.options.some((option) => option.value === props.value) ? props.value : null));
const emptyText = computed(() => {
  if (props.inherited === null || selected.value !== null) {
    return props.placeholder;
  }
  return props.inheritedSuffix ? `${optionText(props.inherited)} (inherited)` : optionText(props.inherited);
});
const items = computed(() => scaleOptions(props.options).map((option) => menuOption(option, (key) => scopeLabel(key, boot.registry))));
</script>

<template>
  <SelectMenu
    class="fl-ls"
    compact
    :model-value="selected"
    :options="items"
    :empty-label="emptyText"
    :inherited-value="selected === null ? (inherited?.value ?? null) : null"
    :label="label"
    :describedby="describedby"
    :disabled="disabled"
    @update:model-value="emit('pick', $event)"
  />
</template>

<style scoped>
.fl-ls {
  min-width: 0;
}
</style>
