<script setup lang="ts">
/**
 * `focalGrid` (E30): the cells of `display.groups.<g>.grid` (rows of value keys, null for an empty cell)
 * as a grid of toggle buttons, each a dot at its position. Values the grid does not place are appended as
 * a last row, so every registry value stays reachable.
 */
import { computed } from 'vue';
import WidgetFrame from './WidgetFrame.vue';
import type { WidgetEmits, WidgetOption, WidgetProps } from './types';
import { useChoice } from './useChoice';

const props = withDefaults(defineProps<WidgetProps>(), { showLabel: true });
const emit = defineEmits<WidgetEmits>();
const c = useChoice(props, emit);

const rows = computed<Array<Array<WidgetOption | null>>>(() => {
  const grid = c.display.value?.grid ?? [];
  const placed = new Set<string>();
  const out = grid.map((row) =>
    row.map((cell) => {
      const option = cell === null ? null : c.option(cell);
      if (option !== null) {
        placed.add(option.value);
      }
      return option;
    }),
  );
  const rest = c.options.value.filter((option) => !placed.has(option.value));
  return rest.length > 0 ? [...out, rest] : out;
});
const columns = computed(() => Math.max(1, ...rows.value.map((row) => row.length)));
</script>

<template>
  <WidgetFrame
    kind="focalGrid"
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
      class="fl-focal"
      role="group"
      :style="{ gridTemplateColumns: `repeat(${columns}, 28px)` }"
      :aria-label="showLabel ? undefined : c.label.value"
      :aria-labelledby="showLabel ? `${c.id}-label` : undefined"
      :aria-describedby="c.caption.value ? `${c.id}-caption` : undefined"
    >
      <template v-for="(row, r) in rows" :key="r">
        <template v-for="(cell, i) in row" :key="`${r}-${i}`">
          <span v-if="cell === null" class="fl-focal__empty" aria-hidden="true" />
          <button
            v-else
            type="button"
            class="fl-focal__cell"
            :class="{ 'is-pressed': c.isActive(cell.value), 'is-inherited': c.isInherited(cell.value) }"
            :aria-pressed="c.isActive(cell.value) ? 'true' : 'false'"
            :aria-label="cell.label"
            :title="cell.label"
            :disabled="c.isDisabled.value"
            :data-value="cell.value"
            @click="c.pick(cell.value)"
          >
            <span class="fl-focal__dot" aria-hidden="true" />
          </button>
        </template>
      </template>
    </div>
  </WidgetFrame>
</template>

<style scoped>
.fl-focal {
  display: inline-grid;
  gap: 2px;
  padding: 4px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  justify-self: start;
}

.fl-focal__empty,
.fl-focal__cell {
  width: 28px;
  height: 28px;
}

.fl-focal__cell {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0;
  border: 1px solid transparent;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  cursor: pointer;
}

.fl-focal__dot {
  width: 8px;
  height: 8px;
  border-radius: 999px;
  background: var(--fl-ed-fg-muted);
  opacity: 0.5;
}

.fl-focal__cell:hover:not(:disabled) {
  background: var(--fl-ed-bg);
}

.fl-focal__cell.is-pressed .fl-focal__dot {
  width: 12px;
  height: 12px;
  background: var(--fl-ed-accent);
  opacity: 1;
}

.fl-focal__cell.is-inherited {
  border: 1px dashed var(--fl-ed-accent);
}

.fl-focal__cell:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-focal__cell:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}
</style>
