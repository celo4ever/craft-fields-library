<script setup lang="ts">
/**
 * `visibility` (P8): Visible on, one chip per breakpoint with an open or a closed eye, the breakpoint being
 * edited outlined. A chip shows or hides the element at that breakpoint alone (core/visibility.ts toggleAt),
 * so hiding it on mobile only, or on desktop only, is one click, as Divi's "Disable on" or Framer's
 * per-breakpoint Visible. Unlike the other widgets it edits the group's whole value: it takes the stored
 * value and emits the new canonical one (null when the element shows everywhere). Read-only disables it.
 */
import { computed, useId } from 'vue';
import Icon from './Icon.vue';
import WidgetFrame from './WidgetFrame.vue';
import { useWidgetGroup } from './useWidgetGroup';
import { hiddenFlags, toggleAt } from '../core/visibility';
import type { StyleValue } from '../core/types';
import { useViewStore } from '../store/view';

const props = withDefaults(defineProps<{ group: string; stored: StyleValue | null; editing: string; disabled: boolean; showLabel?: boolean }>(), {
  showLabel: true,
});
const emit = defineEmits<{ (event: 'change', value: StyleValue | null): void }>();

const view = useViewStore();
const g = useWidgetGroup(() => props.group, () => props.disabled);
const id = useId();

const keys = computed(() => view.breakpoints.map((bp) => bp.key));
const chips = computed(() => {
  const flags = hiddenFlags(props.stored, keys.value);
  return view.breakpoints.map((bp, index) => ({
    key: bp.key,
    short: bp.key === 'base' ? 'Base' : bp.key,
    label: bp.label,
    hidden: flags[index] === true,
  }));
});
const summary = computed(() => {
  const hidden = chips.value.filter((chip) => chip.hidden);
  if (hidden.length === 0) {
    return null;
  }
  return hidden.length === chips.value.length ? 'Hidden on every breakpoint' : `Hidden on ${hidden.map((chip) => chip.label.toLowerCase()).join(', ')}`;
});

/**
 * @pre bp is a breakpoint key.
 * @post Emits the value with bp alone flipped, unless the widget is disabled.
 */
function flip(bp: string): void {
  if (!g.isDisabled.value) {
    emit('change', toggleAt(props.stored, bp, keys.value));
  }
}
</script>

<template>
  <WidgetFrame
    kind="visibility"
    :group="group"
    :label-id="`${id}-label`"
    :caption-id="`${id}-caption`"
    :label="g.label.value"
    :help="g.help.value"
    :show-label="showLabel"
    :caption="summary"
    :brand-style="g.brandStyle.value"
    :disabled="g.isDisabled.value"
  >
    <div class="fl-vis" role="group" :aria-labelledby="showLabel ? `${id}-label` : undefined" :aria-label="showLabel ? undefined : g.label.value">
      <button
        v-for="chip in chips"
        :key="chip.key"
        type="button"
        class="fl-vis__chip"
        :class="{ 'is-hidden': chip.hidden, 'is-editing': chip.key === editing }"
        :aria-pressed="!chip.hidden"
        :aria-label="`${chip.label}: ${chip.hidden ? 'hidden' : 'visible'}`"
        :title="chip.hidden ? `Hidden on ${chip.label.toLowerCase()}. Click to show it there.` : `Visible on ${chip.label.toLowerCase()}. Click to hide it there.`"
        :disabled="g.isDisabled.value"
        :data-bp="chip.key"
        @click="flip(chip.key)"
      >
        <Icon :name="chip.hidden ? 'eye-off' : 'eye'" :size="14" />
        <span class="fl-vis__bp">{{ chip.short }}</span>
      </button>
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-vis {
  display: flex;
  gap: 0.25rem;
}

.fl-vis__chip {
  display: inline-flex;
  flex: 1 1 0;
  flex-direction: column;
  align-items: center;
  gap: 0.125rem;
  min-width: 0;
  padding: 0.25rem 0.125rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.6875rem;
  font-weight: 600;
  cursor: pointer;
}

.fl-vis__chip:hover:not(:disabled) {
  background: var(--fl-ed-bg-subtle);
}

.fl-vis__chip.is-hidden {
  border-style: dashed;
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
}

.fl-vis__chip.is-editing {
  box-shadow: 0 0 0 1px var(--fl-ed-accent);
}

.fl-vis__chip:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-vis__chip:disabled {
  cursor: default;
  opacity: 0.6;
}

.fl-vis__bp {
  line-height: 1;
}
</style>
