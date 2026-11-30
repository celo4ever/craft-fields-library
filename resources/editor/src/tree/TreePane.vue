<script setup lang="ts">
/**
 * The element tree pane (P4 §6.1, E6, E9–E17, P8): the edited variant's manifest nodes, filtered per node by
 * the view store's viewport, with value dots, selection and hover through the stores (the preview pane
 * relays them to the frame), the WAI-ARIA tree keyboard pattern and the breadcrumb. Like Figma's layers, a
 * row hidden at the previewed breakpoint is dimmed with a closed eye, and every row's eye (shown on hover and
 * on the focused row, whose eye is the next tab stop) hides or shows its node at that breakpoint, through a
 * command; read-only disables the eyes.
 */
import { computed, nextTick, ref, watch } from 'vue';
import { type TreeRow, ancestorsOf, breadcrumbOf, nearestShown, treeKey, visibleTree } from './model';
import { setGroupValue } from '../commands';
import { VISIBILITY_GROUP, toggleAt } from '../core/visibility';
import { Icon } from '../widgets';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useLineReviewStore } from '../store/lineReview';
import { useViewStore } from '../store/view';

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const line = useLineReviewStore();

/**
 * @pre none.
 * @post Returns how many problems to fix the import line holds on element id (0 for a library preset), shown on its
 *       row so a reviewer sees where the reported problems are (ASSEMBLY-LINE §9.27).
 */
function toFixOn(id: string): number {
  return line.toFixByElement.get(id) ?? 0;
}

const open = ref(true);
const collapsed = ref<Set<string>>(new Set());
const focusedId = ref<string | null>(null);
const rowEls = new Map<string, HTMLElement>();

const breakpointKeys = computed(() => view.breakpoints.map((bp) => bp.key));
const breakpointName = computed(() => (view.tab?.label ?? view.breakpoint).toLowerCase());
const rows = computed<TreeRow[]>(() =>
  visibleTree({
    nodes: boot.nodes,
    viewport: view.viewport,
    settings: editor.settings,
    collapsed: collapsed.value,
    breakpoint: view.breakpoint,
    breakpoints: breakpointKeys.value,
  }),
);
const crumbs = computed(() => breadcrumbOf(boot.nodes, editor.selection, view.viewport));
const tabStop = computed<string | null>(() => {
  const ids = new Set(rows.value.map((row) => row.id));
  for (const candidate of [focusedId.value, editor.selection]) {
    if (candidate !== null && ids.has(candidate)) {
      return candidate;
    }
  }
  return rows.value[0]?.id ?? null;
});

/**
 * @pre none.
 * @post Returns the tooltip of a row hidden at the previewed breakpoint: by itself, or inside which node.
 */
function hiddenTitle(row: TreeRow): string | undefined {
  if (row.hiddenAt === null) {
    return undefined;
  }
  if (row.hidden) {
    return `Hidden on ${breakpointName.value}.`;
  }
  return `Inside “${boot.node(row.hiddenAt)?.label ?? row.hiddenAt}”, hidden on ${breakpointName.value}.`;
}

/**
 * @pre none.
 * @post Returns what the row's eye does, its accessible name and tooltip: `Show <label> on <breakpoint>` for a
 *       node hidden there, else `Hide …`; the action says the state, so the button carries no pressed state.
 */
function eyeLabel(row: TreeRow): string {
  return `${row.hidden ? 'Show' : 'Hide'} ${row.label} on ${breakpointName.value}`;
}

/**
 * @pre the editor can edit.
 * @post Node id is hidden at the previewed breakpoint when it was shown there, and shown when it was hidden,
 *       every other breakpoint unchanged (P8).
 */
function toggleVisibility(id: string): void {
  const current = editor.settings !== null && Object.hasOwn(editor.settings.nodes, id) ? editor.settings.nodes[id]?.style?.[VISIBILITY_GROUP] : undefined;
  editor.execute(setGroupValue(id, VISIBILITY_GROUP, toggleAt(current, view.breakpoint, breakpointKeys.value)));
}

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
 * @pre none.
 * @post Node id is selected in the editor store and is the focused row.
 */
function select(id: string): void {
  editor.select(id);
  focusedId.value = id;
}

/**
 * @pre event comes from the tree.
 * @post The key's tree action (treeKey) is applied, unless it comes from a row's eye; handled keys do not
 *       scroll the pane.
 */
function onKeydown(event: KeyboardEvent): void {
  // A key on a row's eye belongs to the eye (Enter and Space press it), not to the tree.
  if (event.target instanceof Element && event.target.closest('[data-action="visibility"]') !== null) {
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

/**
 * @pre none.
 * @post The hovered node is id in the view store (null clears it).
 */
function hover(id: string | null): void {
  view.setHover(id);
}

watch(
  () => editor.selection,
  async (id) => {
    if (id === null) {
      return;
    }
    const hidden = ancestorsOf(boot.nodes, id).filter((ancestor) => collapsed.value.has(ancestor));
    if (hidden.length > 0) {
      const next = new Set(collapsed.value);
      hidden.forEach((ancestor) => next.delete(ancestor));
      collapsed.value = next;
    }
    open.value = true;
    focusedId.value = id;
    await nextTick();
    rowEls.get(id)?.scrollIntoView?.({ block: 'nearest' });
  },
  // A page opened on an element (?node=) has it selected before the tree mounts.
  { immediate: true },
);

watch(
  () => view.viewport,
  (viewport) => {
    const id = editor.selection;
    if (id === null) {
      return;
    }
    const shown = nearestShown(boot.nodes, id, viewport);
    if (shown !== id) {
      editor.select(shown);
    }
  },
);
</script>

<template>
  <div class="fl-tree" data-fl-tree>
    <button
      type="button"
      class="fl-tree__head"
      :aria-expanded="open"
      aria-controls="fl-tree-body"
      data-action="toggle-tree-section"
      @click="open = !open"
    >
      <Icon :name="open ? 'chevron-down' : 'chevron-right'" :size="14" />
      <span class="fl-tree__title">Elements</span>
      <span class="fl-tree__count">{{ boot.nodes.length }}</span>
    </button>

    <div v-show="open" id="fl-tree-body" class="fl-tree__body">
      <nav class="fl-tree__crumbs" aria-label="Selected element path" data-fl-breadcrumb>
        <span v-if="crumbs.length === 0" class="fl-tree__crumb-empty">—</span>
        <ol v-else class="fl-tree__crumb-list">
          <li v-for="(crumb, index) in crumbs" :key="crumb.id" class="fl-tree__crumb">
            <span v-if="index > 0" class="fl-tree__crumb-sep" aria-hidden="true">›</span>
            <button
              v-if="crumb.shown"
              type="button"
              class="fl-tree__crumb-btn"
              :aria-current="index === crumbs.length - 1 ? 'location' : undefined"
              @click="select(crumb.id)"
            >
              {{ crumb.label }}
            </button>
            <span v-else class="fl-tree__crumb-hidden" title="Not shown at this breakpoint">{{ crumb.label }}</span>
          </li>
        </ol>
      </nav>

      <p v-if="rows.length === 0" class="fl-tree__empty">This variant has no elements.</p>
      <div
        v-else
        class="fl-tree__list"
        role="tree"
        aria-label="Elements"
        @keydown="onKeydown"
        @mouseleave="hover(null)"
      >
        <div
          v-for="row in rows"
          :key="row.id"
          :ref="(el) => setRowEl(row.id, el)"
          class="fl-tree__row"
          :class="{
            'is-selected': editor.selection === row.id,
            'is-hover': view.hoverNodeId === row.id,
            'is-hidden': row.hiddenAt !== null,
          }"
          role="treeitem"
          :aria-level="row.level"
          :aria-setsize="row.setSize"
          :aria-posinset="row.posInSet"
          :aria-expanded="row.children.length > 0 ? row.expanded : undefined"
          :aria-selected="editor.selection === row.id"
          :tabindex="tabStop === row.id ? 0 : -1"
          :title="hiddenTitle(row)"
          :data-node-id="row.id"
          :style="{ paddingLeft: `${0.375 + (row.level - 1) * 0.875}rem` }"
          @click="select(row.id)"
          @focus="focusedId = row.id"
          @mouseenter="hover(row.id)"
        >
          <span
            class="fl-tree__twisty"
            :class="{ 'is-leaf': row.children.length === 0 }"
            aria-hidden="true"
            data-action="expand"
            @click.stop="row.children.length > 0 && setExpanded(row.id, !row.expanded)"
          >
            <Icon v-if="row.children.length > 0" :name="row.expanded ? 'chevron-down' : 'chevron-right'" :size="12" />
          </span>
          <span class="fl-tree__tag">{{ row.tag }}</span>
          <span class="fl-tree__label">{{ row.label }}</span>
          <span v-if="toFixOn(row.id) > 0" class="fl-tree__problems" :title="`${toFixOn(row.id)} to fix on the import line`" data-fl-tree-problems>
            {{ toFixOn(row.id) }}<span class="fl-ed-visually-hidden"> to fix</span>
          </span>
          <span v-if="row.hasValue" class="fl-tree__dot" data-fl-dot>
            <span class="fl-ed-visually-hidden">Has settings</span>
          </span>
          <button
            type="button"
            class="fl-tree__eye"
            :class="{ 'is-off': row.hidden }"
            :aria-label="eyeLabel(row)"
            :title="eyeLabel(row)"
            :disabled="!boot.canEdit"
            :tabindex="tabStop === row.id ? 0 : -1"
            data-action="visibility"
            @click.stop="toggleVisibility(row.id)"
          >
            <Icon :name="row.hidden ? 'eye-off' : 'eye'" :size="14" />
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-tree {
  display: flex;
  flex-direction: column;
  min-height: 100%;
  font-size: 0.8125rem;
}

.fl-tree__head {
  display: flex;
  align-items: center;
  gap: 0.375rem;
  width: 100%;
  padding: 0.625rem 0.75rem;
  border: 0;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-weight: 600;
  text-align: left;
  cursor: pointer;
}

.fl-tree__title {
  flex: 1 1 auto;
}

.fl-tree__count {
  color: var(--fl-ed-fg-muted);
  font-weight: 400;
  font-size: 0.75rem;
}

.fl-tree__crumbs {
  padding: 0.125rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  line-height: 1.5;
}

.fl-tree__crumb-list {
  display: flex;
  flex-wrap: wrap;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-tree__crumb {
  display: inline-flex;
  align-items: center;
}

.fl-tree__crumb-sep {
  padding: 0 0.25rem;
}

.fl-tree__crumb-btn {
  min-height: 24px;
  padding: 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: inherit;
  font: inherit;
  cursor: pointer;
}

.fl-tree__crumb-hidden {
  opacity: 0.6;
}

.fl-tree__crumb-btn:hover,
.fl-tree__crumb-btn[aria-current='location'] {
  color: var(--fl-ed-fg);
}

.fl-tree__list {
  padding: 0.25rem 0;
}

.fl-tree__empty {
  margin: 0;
  padding: 1rem 0.75rem;
  color: var(--fl-ed-fg-muted);
}

.fl-tree__row {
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

.fl-tree__row:hover,
.fl-tree__row.is-hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-tree__row.is-selected {
  border-left-color: var(--fl-ed-accent);
  background: var(--fl-ed-bg-muted);
  font-weight: 600;
}

.fl-tree__row:focus-visible {
  box-shadow: inset var(--fl-ed-focus-ring);
}

.fl-tree__row.is-hidden .fl-tree__label,
.fl-tree__row.is-hidden .fl-tree__tag {
  opacity: 0.5;
}

.fl-tree__twisty {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 1rem;
  height: 1rem;
  color: var(--fl-ed-fg-muted);
}

.fl-tree__tag {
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

.fl-tree__label {
  flex: 1 1 auto;
  min-width: 0;
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-tree__eye {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  flex: none;
  width: 1.25rem;
  height: 1.25rem;
  padding: 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
  visibility: hidden;
}

.fl-tree__row:hover .fl-tree__eye,
.fl-tree__row.is-hover .fl-tree__eye,
.fl-tree__row:focus-within .fl-tree__eye,
.fl-tree__eye.is-off {
  visibility: visible;
}

.fl-tree__eye:hover:not(:disabled) {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
}

.fl-tree__eye:disabled {
  cursor: default;
}

.fl-tree__problems {
  flex: none;
  min-width: 1rem;
  padding: 0 0.3125rem;
  border-radius: 999px;
  background: var(--fl-ed-station-review-bg);
  color: var(--fl-ed-station-review-fg);
  font-size: 0.6875rem;
  font-variant-numeric: tabular-nums;
  line-height: 1.125rem;
  text-align: center;
}

.fl-tree__dot {
  flex: none;
  width: 0.4375rem;
  height: 0.4375rem;
  border-radius: 50%;
  background: var(--fl-ed-accent);
}
</style>
