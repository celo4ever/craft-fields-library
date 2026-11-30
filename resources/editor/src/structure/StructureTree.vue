<script setup lang="ts">
/**
 * Structure mode's tree (docs/specs/STRUCTURE-MODE.md §4.6): the draft's elements as a WAI-ARIA tree (the element tree's
 * keyboard pattern, `treeKey()`), and a toolbar that moves, indents, outdents, duplicates and removes the selected
 * element, each button disabled where the document refuses it. Alt with an arrow moves (Up, Down) or indents (Right)
 * and outdents (Left), Ctrl or ⌘ with D duplicates, Delete removes; focus follows the element.
 */
import { computed, nextTick, ref } from 'vue';
import { treeKey } from '../tree/model';
import { Icon } from '../widgets';
import type { IconName } from '../widgets/icons';
import { duplicate, indent, move, outdent, remove } from './document';
import { structureRows } from './rows';
import { useStructureStore } from './store';

const structure = useStructureStore();
const collapsed = ref<Set<string>>(new Set());
const focusedId = ref<string | null>(null);
const rowEls = new Map<string, HTMLElement>();

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
const mod = isMac ? '⌘' : 'Ctrl+';
const alt = isMac ? '⌥' : 'Alt+';

const rows = computed(() => (structure.draft === null ? [] : structureRows(structure.draft.root, collapsed.value)));
const tabStop = computed<string | null>(() => {
  const ids = new Set(rows.value.map((row) => row.id));
  for (const candidate of [focusedId.value, structure.selected]) {
    if (candidate !== null && ids.has(candidate)) {
      return candidate;
    }
  }
  return rows.value[0]?.id ?? null;
});

/** One toolbar action: what it does to the store, whether the document allows it, and its key. */
interface ToolAction {
  readonly key: string;
  readonly label: string;
  readonly icon: IconName;
  readonly keys: string;
  readonly allowed: boolean;
  readonly run: () => boolean;
}

const tools = computed<ToolAction[]>(() => {
  const doc = structure.draft;
  const id = structure.selected;
  const can = (check: () => unknown): boolean => doc !== null && id !== null && check() !== null;
  return [
    { key: 'move-up', label: 'Move up', icon: 'move-up', keys: `${alt}↑`, allowed: can(() => move(doc!, id!, -1)), run: () => structure.move(-1) },
    { key: 'move-down', label: 'Move down', icon: 'move-down', keys: `${alt}↓`, allowed: can(() => move(doc!, id!, 1)), run: () => structure.move(1) },
    { key: 'indent', label: 'Move into the box above', icon: 'indent', keys: `${alt}→`, allowed: can(() => indent(doc!, id!, structure.rules().limits)), run: () => structure.indent() },
    { key: 'outdent', label: 'Move out of its box', icon: 'outdent', keys: `${alt}←`, allowed: can(() => outdent(doc!, id!)), run: () => structure.outdent() },
    { key: 'duplicate', label: 'Duplicate', icon: 'copy', keys: `${mod}D`, allowed: can(() => duplicate(doc!, id!, structure.rules())), run: () => structure.duplicate() },
    { key: 'remove', label: 'Remove', icon: 'clear', keys: 'Delete', allowed: can(() => remove(doc!, id!)), run: () => structure.remove() },
  ];
});

/**
 * @pre none.
 * @post Records el as the element of row id (or forgets it when el is null).
 */
function setRowEl(id: string, el: unknown): void {
  if (el instanceof HTMLElement) {
    rowEls.set(id, el);
  } else {
    rowEls.delete(id);
  }
}

/**
 * @pre none.
 * @post Row id is the focused row; after the next render its element has focus.
 */
async function focusRow(id: string): Promise<void> {
  focusedId.value = id;
  await nextTick();
  rowEls.get(id)?.focus();
}

/**
 * @pre none.
 * @post Element id is selected and is the focused row.
 */
function select(id: string): void {
  structure.select(id);
  focusedId.value = id;
}

/**
 * @pre none.
 * @post Row id is expanded (expand true) or collapsed.
 */
function setExpanded(id: string, expand: boolean): void {
  const next = new Set(collapsed.value);
  if (expand) {
    next.delete(id);
  } else {
    next.add(id);
  }
  collapsed.value = next;
}

/**
 * @pre tool is allowed.
 * @post Runs it; when it ran, the element it selected is the focused row, inside a collapsed box made visible.
 */
async function use(tool: ToolAction, refocus = true): Promise<void> {
  if (!tool.allowed || !tool.run()) {
    return;
  }
  const id = structure.selected;
  if (id === null) {
    return;
  }
  const open = new Set(collapsed.value);
  for (let parent = rows.value.find((row) => row.id === id)?.parent ?? null; parent !== null; parent = rows.value.find((row) => row.id === parent)?.parent ?? null) {
    open.delete(parent);
  }
  collapsed.value = open;
  if (refocus) {
    await focusRow(id);
  }
}

/**
 * @pre none.
 * @post Returns the toolbar action key presses, or null: Alt with an arrow moves, indents or outdents, Ctrl or ⌘ with
 *       D duplicates, Delete and Backspace remove.
 */
function toolFor(event: KeyboardEvent): ToolAction | null {
  const byKey = (key: string): ToolAction | null => tools.value.find((tool) => tool.key === key) ?? null;
  if (event.altKey && !event.metaKey && !event.ctrlKey) {
    return { ArrowUp: byKey('move-up'), ArrowDown: byKey('move-down'), ArrowRight: byKey('indent'), ArrowLeft: byKey('outdent') }[event.key] ?? null;
  }
  if ((event.metaKey || event.ctrlKey) && !event.altKey && event.key.toLowerCase() === 'd') {
    return byKey('duplicate');
  }
  if (!event.altKey && !event.metaKey && !event.ctrlKey && (event.key === 'Delete' || event.key === 'Backspace')) {
    return byKey('remove');
  }
  return null;
}

/**
 * @pre event comes from the tree.
 * @post A toolbar key runs its action on the focused row, which it selects first; any other key is the tree pattern's
 *       (treeKey); handled keys do not scroll the pane.
 */
function onKeydown(event: KeyboardEvent): void {
  // A tool's key acts on the row that has focus, which the arrows move without selecting it.
  const focused = focusedId.value ?? tabStop.value;
  if (toolFor(event) !== null && focused !== null && focused !== structure.selected) {
    structure.select(focused);
  }
  const tool = toolFor(event);
  if (tool !== null) {
    event.preventDefault();
    void use(tool);
    return;
  }
  const action = treeKey(event.key, rows.value, focusedId.value ?? tabStop.value);
  if (action.kind === 'none') {
    return;
  }
  event.preventDefault();
  if (action.kind === 'focus') {
    void focusRow(action.id);
  } else if (action.kind === 'expand' || action.kind === 'collapse') {
    setExpanded(action.id, action.kind === 'expand');
  } else {
    select(action.id);
  }
}
</script>

<template>
  <div class="fl-st-tree" data-fl-structure-tree>
    <div class="fl-st-tree__head">
      <span class="fl-st-tree__title">Structure</span>
      <div class="fl-st-tree__tools" role="toolbar" aria-label="Selected element" aria-controls="fl-st-tree-list">
        <button
          v-for="tool in tools"
          :key="tool.key"
          type="button"
          class="fl-st-tree__tool"
          :disabled="!tool.allowed"
          :aria-label="tool.label"
          :aria-keyshortcuts="tool.keys"
          :title="`${tool.label} (${tool.keys})`"
          :data-action="tool.key"
          @click="use(tool, false)"
        >
          <Icon :name="tool.icon" :size="16" />
        </button>
      </div>
    </div>

    <div id="fl-st-tree-list" class="fl-st-tree__list" role="tree" aria-label="Structure" @keydown="onKeydown">
      <div
        v-for="row in rows"
        :key="row.id"
        :ref="(el) => setRowEl(row.id, el)"
        class="fl-st-tree__row"
        :class="{ 'is-selected': structure.selected === row.id }"
        role="treeitem"
        :aria-level="row.level"
        :aria-setsize="row.setSize"
        :aria-posinset="row.posInSet"
        :aria-expanded="row.children.length > 0 ? row.expanded : undefined"
        :aria-selected="structure.selected === row.id"
        :tabindex="tabStop === row.id ? 0 : -1"
        :data-element-id="row.id"
        :style="{ paddingLeft: `${0.375 + (row.level - 1) * 0.875}rem` }"
        @click="select(row.id)"
        @focus="focusedId = row.id"
      >
        <span
          class="fl-st-tree__twisty"
          aria-hidden="true"
          data-action="expand"
          @click.stop="row.children.length > 0 && setExpanded(row.id, !row.expanded)"
        >
          <Icon v-if="row.children.length > 0" :name="row.expanded ? 'chevron-down' : 'chevron-right'" :size="12" />
        </span>
        <span class="fl-st-tree__tag">{{ row.tag }}</span>
        <span class="fl-st-tree__label">{{ row.label }}</span>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-st-tree {
  display: flex;
  flex-direction: column;
  min-height: 100%;
  font-size: 0.8125rem;
}

.fl-st-tree__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 0.25rem 0.5rem;
  padding: 0.375rem 0.5rem 0.375rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-st-tree__title {
  font-weight: 600;
}

.fl-st-tree__tools {
  display: flex;
  gap: 0.125rem;
}

.fl-st-tree__tool {
  display: inline-grid;
  place-items: center;
  width: 1.75rem;
  height: 1.75rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-st-tree__tool:not(:disabled):hover {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
}

.fl-st-tree__tool:disabled {
  opacity: 0.4;
  cursor: default;
}

.fl-st-tree__tool:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-st-tree__list {
  padding: 0.25rem 0;
}

.fl-st-tree__row {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  min-height: 1.875rem;
  padding-right: 0.625rem;
  border-left: 2px solid transparent;
  color: var(--fl-ed-fg);
  cursor: pointer;
  outline: none;
  user-select: none;
}

.fl-st-tree__row:hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-st-tree__row.is-selected {
  border-left-color: var(--fl-ed-accent);
  background: var(--fl-ed-bg-muted);
  font-weight: 600;
}

.fl-st-tree__row:focus-visible {
  box-shadow: inset var(--fl-ed-focus-ring);
}

.fl-st-tree__twisty {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 1rem;
  height: 1rem;
  color: var(--fl-ed-fg-muted);
}

.fl-st-tree__tag {
  flex: none;
  padding: 0 0.25rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.625rem;
  font-weight: 400;
  line-height: 1.5;
}

.fl-st-tree__label {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}
</style>
