<script setup lang="ts">
/**
 * A closed list of values with its label: a manifest option (E51, E55), or a text's HTML tag (P12). Up to
 * BUTTON_MAX values show as pressed buttons, drawn as the style groups' (ChoiceButton, the panel review of 2026-11-28),
 * longer lists as a select. It emits the chosen value; the panel
 * runs the command (`setOption`, `setNodeTag`). An option that takes an icon drawing of its own (`custom: 'svg'`)
 * shows one it holds as «Custom icon», drawn beside the select; choosing a listed value replaces it.
 */
import { computed, useId } from 'vue';
import type { OptionValue } from '../types/manifest';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import ChoiceButton from '../widgets/ChoiceButton.vue';

/** The most values shown as buttons. */
const BUTTON_MAX = 3;

const props = defineProps<{ name: string; label: string; value: string; values: ReadonlyArray<OptionValue>; disabled: boolean; custom?: 'svg' }>();
const emit = defineEmits<{ (event: 'change', value: string): void }>();

const id = useId();
const asButtons = computed(() => props.values.length <= BUTTON_MAX);
const known = computed(() => props.values.some((choice) => choice.value === props.value));
/** The drawing the option holds instead of a listed value, when it takes one; an SVG from Figma, sanitized server side. */
const customIcon = computed(() => (props.custom === 'svg' && !known.value && props.value.startsWith('<svg') ? props.value : null));

/**
 * @pre event comes from the select.
 * @post Emits change with the selected value.
 */
function onSelect(next: string | null): void {
  if (next !== null) {
    emit('change', next);
  }
}
</script>

<template>
  <div class="fl-opt" :data-option="name">
    <template v-if="asButtons">
      <span :id="`${id}-label`" class="fl-opt__label">{{ label }}</span>
      <div class="fl-opt__buttons" role="group" :aria-labelledby="`${id}-label`">
        <ChoiceButton
          v-for="choice in values"
          :key="choice.value"
          :value="choice.value"
          :pressed="choice.value === value"
          :disabled="disabled"
          @pick="choice.value !== value && emit('change', choice.value)"
        >
          {{ choice.label }}
        </ChoiceButton>
      </div>
    </template>
    <template v-else>
      <label :id="`${id}-label`" class="fl-opt__label" :for="id">{{ label }}</label>
      <SelectMenu
        :id="id"
        class="fl-opt__select"
        :model-value="value"
        :options="[...(known ? [] : [{ value, label: customIcon !== null ? 'Custom icon' : value }]), ...values.map((choice) => ({ value: choice.value, label: choice.label }))]"
        :labelledby="`${id}-label`"
        :disabled="disabled"
        @update:model-value="onSelect"
      />
      <!-- eslint-disable-next-line vue/no-v-html -- the drawing is a stored preset's, sanitized on save (StyleIcons::custom()) -->
      <span v-if="customIcon !== null" class="fl-opt__icon" data-custom-icon v-html="customIcon" />
    </template>
  </div>
</template>

<style scoped>
.fl-opt {
  display: grid;
  gap: 0.25rem;
}

.fl-opt__label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-opt__buttons {
  display: inline-flex;
  flex-wrap: wrap;
  gap: 2px;
}

.fl-opt__select {
  min-width: 0;
}

/* The custom icon at its own size, in the editor's text colour (it draws in currentColor). */
.fl-opt__icon {
  display: inline-flex;
  align-items: center;
  color: var(--fl-ed-fg);
}
</style>
