<script setup lang="ts">
/**
 * One group row (E19, E26, P7): the widget of the group's display kind at the row's scope, a value accent,
 * and the row context its label reads (ROW_CONTEXT): whether the edited breakpoint sets the value or
 * inherits it, the reset, every stored value to jump to, the class to copy and the group's Advanced
 * tokens (the row model's `custom`). A change becomes a command for the row's scope, with the default
 * transition when the row starts one; a jump switches the view's breakpoint and state tabs. A row a text style sets
 * names what the node's text style gives it at the edited breakpoint while it sets and inherits nothing. A `visibility`
 * row (P8) draws the Visible on chips, which edit every breakpoint at once: its change and its reset replace
 * the whole value.
 */
import { computed, provide } from 'vue';
import { rowCommand } from './commands';
import { type GroupRowModel, scopeOfKey } from './model';
import { clearGroup, scopeKey, setGroupValue } from '../commands';
import type { StyleValue } from '../core/types';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';
import type { StyleScope } from '../types/settings';
import { ROW_CONTEXT, type RowContext, type RowEntry } from '../widgets/rowContext';
import { VisibilityChips, prefixedClass, scopeLabel, styleMap, valueLabel, widgetFor } from '../widgets';
import { styleHint } from '../widgets/typeStyle';

/** sectionWide: every row of the section applies at every size, which its section says once instead of each row. */
const props = withDefaults(defineProps<{ nodeId: string; row: GroupRowModel; disabled: boolean; sectionWide?: boolean }>(), { sectionWide: false });

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();

const whole = computed(() => props.row.widget === 'visibility');
const widget = computed(() => widgetFor(props.row.widget));

/**
 * @pre none.
 * @post The group's value at the row's scope is value (null clears it), through a command (with the
 *       default transition when the row starts one).
 */
function onChange(value: string | null): void {
  editor.execute(rowCommand(props.nodeId, props.row.scope, { group: props.row.group, value }, boot.display, props.row.startsTransition));
}

/**
 * @pre the row edits the whole value (a visibility row).
 * @post The group's whole value is value (null removes it), through a command.
 */
function onWholeChange(value: StyleValue | null): void {
  editor.execute(setGroupValue(props.nodeId, props.row.group, value));
}

/**
 * @pre none.
 * @post The view edits scope: its breakpoint tab (kept for a non-responsive group) and its state tab.
 */
function onSelect(scope: StyleScope): void {
  if (props.row.responsive) {
    view.setBreakpoint(scope.bp);
  }
  view.setState(scope.state ?? 'base');
}

const context = computed<RowContext>(() => {
  const row = props.row;
  const current = scopeKey(row.scope);
  const entries: RowEntry[] = Object.entries(styleMap(row.stored)).map(([key, value]) => ({
    key,
    scope: scopeOfKey(key, boot.registry) ?? { bp: 'base', state: null },
    scopeLabel: scopeLabel(key, boot.registry),
    valueLabel: valueLabel(row.group, value, boot.registry, boot.display),
    current: key === current,
  }));
  const shown = row.value !== null ? { key: current, value: row.value } : row.inherited !== null ? { key: row.inherited.from, value: row.inherited.value } : null;
  if (whole.value) {
    return {
      status: row.stored !== null ? 'set' : 'empty',
      inheritedFrom: null,
      fromStyle: null,
      entries,
      allSizes: false,
      copyText: null,
      custom: row.custom,
      disabled: props.disabled,
      reset: () => editor.execute(clearGroup(props.nodeId, row.group)),
      select: onSelect,
    };
  }
  return {
    status: row.value !== null ? 'set' : row.inherited !== null ? 'inherited' : 'empty',
    inheritedFrom: row.value === null && row.inherited !== null ? scopeLabel(row.inherited.from, boot.registry) : null,
    fromStyle:
      row.textStyle === null || shown !== null
        ? null
        : styleHint(row.group, row.textStyle, valueLabel('textStyle', row.textStyle, boot.registry, boot.display), row.scope.bp, boot.brand.vars, boot.registry.breakpoints.map((bp) => bp.key)),
    entries,
    allSizes: !row.responsive && !props.sectionWide && view.breakpoint !== 'base',
    copyText: shown === null ? null : prefixedClass(row.group, shown.key, shown.value, boot.registry),
    custom: row.custom,
    turned: row.turned === true,
    disabled: props.disabled,
    reset: () => onChange(null),
    select: onSelect,
  };
});

provide(ROW_CONTEXT, context);
</script>

<template>
  <div class="fl-grow" :class="{ 'is-set': row.isSet }" :data-group="row.group">
    <VisibilityChips v-if="whole" :group="row.group" :stored="row.stored" :editing="row.scope.bp" :disabled="disabled" @change="onWholeChange" />
    <component
      :is="widget"
      v-else
      :group="row.group"
      :value="row.value"
      :inherited="row.inherited"
      :scope="row.scope"
      :disabled="disabled"
      @change="onChange"
    />
  </div>
</template>

<style scoped>
.fl-grow {
  position: relative;
  display: grid;
  gap: 0.375rem;
  padding-left: 0.5rem;
  border-left: 2px solid transparent;
}

.fl-grow.is-set {
  border-left-color: var(--fl-ed-accent);
}
</style>
