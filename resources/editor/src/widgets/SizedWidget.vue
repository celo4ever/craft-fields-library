<script setup lang="ts">
/**
 * `sized` (E32, compact since the panel review of 2026-11-28): a size group in one row of chips, its keywords (auto, full,
 * fit…) then its shares (50%, 33%…), and one line holding a select of its fixed sizes, the Brand's grouped before the
 * scale with their px (`scaleOptions()` through ListSelect), and, for a group taking exact values (I3b), its exact input.
 */
import { computed } from 'vue';
import ChoiceButton from './ChoiceButton.vue';
import CustomValueInput from './CustomValueInput.vue';
import ListSelect from './ListSelect.vue';
import WidgetFrame from './WidgetFrame.vue';
import { optionText, sizedSections } from './layout';
import type { WidgetEmits, WidgetProps } from './types';
import { useChoice } from './useChoice';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);

const sections = computed(() => sizedSections(c.options.value));
/** The chips: the keywords, then the shares, the first share set a little apart. */
const chips = computed(() => [
  ...sections.value.keywords.map((option) => ({ option, share: false, first: false })),
  ...sections.value.relative.map((option, i) => ({ option, share: true, first: i === 0 && sections.value.keywords.length > 0 })),
]);
const inheritedOption = computed(() => c.option(c.inheritedValue.value));
</script>

<template>
  <WidgetFrame
    kind="sized"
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
    <div class="fl-sized">
      <div v-if="chips.length > 0" class="fl-sized__row" role="group" :aria-label="c.label.value" :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined">
        <ChoiceButton
          v-for="chip in chips"
          :key="chip.option.value"
          :class="{ 'is-first-share': chip.first }"
          :value="chip.option.value"
          :pressed="c.isActive(chip.option.value)"
          :inherited="c.isInherited(chip.option.value)"
          :disabled="c.isDisabled.value"
          :title="optionText(chip.option)"
          @pick="c.pick(chip.option.value)"
        >
          {{ chip.option.label }}
        </ChoiceButton>
      </div>
      <div v-if="sections.fixed.length > 0 || c.takesCustom.value" class="fl-sized__fixed">
        <ListSelect
          v-if="sections.fixed.length > 0"
          :options="sections.fixed"
          :value="value"
          :inherited="inheritedOption && sections.fixed.includes(inheritedOption) ? inheritedOption : null"
          :label="`${c.label.value}: fixed size`"
          placeholder="Fixed size"
          :disabled="c.isDisabled.value"
          @pick="c.set"
        />
        <CustomValueInput :group="group" :value="value" :inherited="inherited?.value ?? null" :label="c.label.value" :disabled="c.isDisabled.value" @change="c.set" />
      </div>
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-sized {
  display: grid;
  gap: 8px;
}

.fl-sized__row {
  display: flex;
  flex-wrap: wrap;
  gap: 2px;
}

.fl-sized__row > .is-first-share {
  margin-left: 6px;
}

.fl-sized__fixed {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.fl-sized__fixed > select {
  flex: 1 1 auto;
  min-width: 0;
}
</style>
