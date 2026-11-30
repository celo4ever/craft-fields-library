<script setup lang="ts">
import { computed, onMounted, shallowRef } from 'vue';
import ActionMenu from '../presets/ui/ActionMenu.vue';
import type { MenuItem } from '../presets/ui/menu';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';
import { find } from '../structure/document';
import { type EditorMode, useStructureStore } from '../structure/store';
import type { PresetContext } from '../types/api';

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const structure = useStructureStore();
const inStructure = computed(() => structure.mode === 'structure');

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
const mod = isMac ? '⌘' : 'Ctrl+';
const redoKeys = isMac ? '⇧⌘Z' : 'Ctrl+Shift+Z';

const name = computed(() => editor.meta?.name ?? boot.preset?.name ?? '');
const handle = computed(() => editor.meta?.handle ?? boot.preset?.handle ?? '');
const variantLabel = computed(() => boot.manifest.variants[editor.variant]?.label ?? editor.variant);
const undoTitle = computed(() => `Undo${!inStructure.value && editor.undoLabel !== null ? `: ${editor.undoLabel}` : ''} (${mod}Z)`);
const redoTitle = computed(() => `Redo${!inStructure.value && editor.redoLabel !== null ? `: ${editor.redoLabel}` : ''} (${redoKeys})`);
const canUndo = computed(() => (inStructure.value ? structure.canUndo : editor.canUndo));
const canRedo = computed(() => (inStructure.value ? structure.canRedo : editor.canRedo));
const saveDisabled = computed(() => editor.status.saving || !editor.dirty);

// «View in context» (docs/specs/PAGE-TEMPLATES.md §4.4): the templates and pages that use the preset, each opened around it,
// and the way back to the preset alone while one is open; shown only when there is somewhere to go.
const contexts = shallowRef<ReadonlyArray<PresetContext>>([]);
const contextItems = computed<MenuItem[]>(() => {
  const uid = boot.preset?.uid ?? null;
  if (uid === null) {
    return [];
  }
  const open = boot.context;
  const items: MenuItem[] = open === null ? [] : [{ key: 'alone', label: 'The preset alone', href: boot.presetUrl(boot.component, uid) }];
  for (const context of contexts.value) {
    const value = `${context.kind}:${context.id}`;
    if (value !== open?.value) {
      items.push({ key: value, label: `${context.kind === 'template' ? 'Template' : 'Page'}: ${context.label}`, href: boot.contextUrl(boot.component, uid, value, context.slot) });
    }
  }
  return items;
});

onMounted(async () => {
  const uid = boot.preset?.uid ?? null;
  if (uid !== null) {
    const result = await boot.api().contexts(uid);
    if (result.ok && Array.isArray(result.data)) {
      contexts.value = result.data;
    }
  }
});

/**
 * @pre none.
 * @post The editor is in mode next, the selected element carried over where the other mode has it; Look waits while
 *       structure changes are unapplied, and says so.
 */
function toMode(next: EditorMode): void {
  if (!structure.setMode(next)) {
    view.say('Apply or discard the structure changes first: the look is edited on the applied structure.');
    return;
  }
  view.say(null);
  if (next === 'structure' && editor.selection !== null && structure.draft !== null && find(structure.draft.root, editor.selection) !== null) {
    structure.select(editor.selection);
  } else if (next === 'look' && structure.selected !== null && boot.node(structure.selected) !== null) {
    editor.select(structure.selected);
  }
}

/**
 * @pre none.
 * @post Goes back (or forward) one change in the current mode's history.
 */
function step(direction: 'undo' | 'redo'): void {
  const history = inStructure.value ? structure : editor;
  if (direction === 'undo') {
    history.undo();
  } else {
    history.redo();
  }
}
</script>

<template>
  <header class="fl-ed-header">
    <div class="fl-ed-header__start">
      <a class="fl-ed-header__back" :href="boot.indexUrl">
        <span aria-hidden="true">←</span>
        <span>{{ boot.manifest.name }} presets</span>
      </a>
      <div class="fl-ed-header__title">
        <h1 class="fl-ed-header__name">{{ name }}</h1>
        <code class="fl-ed-header__handle" title="Handle">{{ handle }}</code>
        <span class="fl-ed-header__variant" title="Variant (fixed for this preset)">{{ variantLabel }}</span>
        <span class="fl-ed-header__dirty" role="status" aria-live="polite">
          <template v-if="editor.dirty"><span aria-hidden="true">●</span> Unsaved changes</template>
        </span>
      </div>
    </div>

    <div class="fl-ed-header__end">
      <slot name="notice" />

      <div v-if="structure.available && boot.canEdit" class="fl-ed-header__group fl-ed-mode" role="group" aria-label="Edit">
        <button type="button" class="fl-ed-mode__btn" :aria-pressed="!inStructure" data-action="mode-look" @click="toMode('look')">Look</button>
        <button type="button" class="fl-ed-mode__btn" :aria-pressed="inStructure" data-action="mode-structure" @click="toMode('structure')">Structure</button>
      </div>

      <ActionMenu v-if="contextItems.length > 0" :items="contextItems" label="Edit the preset on a page that uses it" text="View in context" data-fl-contexts />

      <div class="fl-ed-header__group" role="group" aria-label="Panes">
        <button
          type="button"
          class="fl-ed-btn fl-ed-btn--icon"
          :aria-pressed="!view.panes.tree.collapsed"
          aria-controls="fl-ed-tree"
          :title="view.panes.tree.collapsed ? 'Show the element tree' : 'Hide the element tree'"
          data-action="toggle-tree"
          @click="view.togglePane('tree')"
        >
          <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><rect x="2.5" y="3.5" width="15" height="13" rx="2" fill="none" stroke="currentColor" /><rect x="3" y="4" width="5" height="12" fill="currentColor" opacity=".45" /></svg>
          <span class="fl-ed-visually-hidden">Element tree</span>
        </button>
        <button
          type="button"
          class="fl-ed-btn fl-ed-btn--icon"
          :aria-pressed="!view.panes.panel.collapsed"
          aria-controls="fl-ed-panel"
          :title="view.panes.panel.collapsed ? 'Show the settings panel' : 'Hide the settings panel'"
          data-action="toggle-panel"
          @click="view.togglePane('panel')"
        >
          <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><rect x="2.5" y="3.5" width="15" height="13" rx="2" fill="none" stroke="currentColor" /><rect x="12" y="4" width="5" height="12" fill="currentColor" opacity=".45" /></svg>
          <span class="fl-ed-visually-hidden">Settings panel</span>
        </button>
        <button
          type="button"
          class="fl-ed-btn fl-ed-btn--icon"
          :aria-pressed="view.expanded"
          :title="view.expanded ? 'Show both side panes' : 'Expand the preview'"
          data-action="expand"
          @click="view.toggleExpand()"
        >
          <svg v-if="!view.expanded" viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M4 8V4h4M16 8V4h-4M4 12v4h4M16 12v4h-4" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
          <svg v-else viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M8 4v4H4M12 4v4h4M8 16v-4H4M12 16v-4h4" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
          <span class="fl-ed-visually-hidden">Expand the preview</span>
        </button>
      </div>

      <div v-if="boot.canEdit" class="fl-ed-header__group" role="group" aria-label="History">
        <button type="button" class="fl-ed-btn fl-ed-btn--icon" :disabled="!canUndo" :title="undoTitle" :aria-label="undoTitle" data-action="undo" @click="step('undo')">
          <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="M7 5 3 9l4 4M3.5 9H12a4.5 4.5 0 0 1 0 9H9" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </button>
        <button type="button" class="fl-ed-btn fl-ed-btn--icon" :disabled="!canRedo" :title="redoTitle" :aria-label="redoTitle" data-action="redo" @click="step('redo')">
          <svg viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><path d="m13 5 4 4-4 4M16.5 9H8a4.5 4.5 0 0 0 0 9h3" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </button>
      </div>

      <slot name="actions" />

      <button
        v-if="boot.canEdit"
        type="button"
        class="fl-ed-btn fl-ed-btn--primary"
        :disabled="saveDisabled"
        :aria-busy="editor.status.saving"
        :title="`Save (${mod}S)`"
        data-action="save"
        @click="editor.save()"
      >
        {{ editor.status.saving ? 'Saving…' : 'Save' }}
      </button>
    </div>
  </header>
</template>

<style scoped>
.fl-ed-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  min-height: 3.25rem;
  padding: 0.5rem 0.875rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg);
  box-sizing: border-box;
}

.fl-ed-header__start,
.fl-ed-header__end,
.fl-ed-header__title,
.fl-ed-header__group {
  display: flex;
  align-items: center;
  min-width: 0;
}

.fl-ed-header__start {
  gap: 1rem;
}

.fl-ed-header__end {
  flex: none;
  gap: 0.625rem;
}

.fl-ed-header__title {
  gap: 0.5rem;
}

.fl-ed-header__group {
  gap: 0.125rem;
}

.fl-ed-header__back {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  flex: none;
  color: var(--fl-ed-accent);
  font-size: 0.8125rem;
  text-decoration: none;
  border-radius: var(--fl-ed-radius-sm);
}

.fl-ed-header__back:hover {
  text-decoration: underline;
}

.fl-ed-header__name {
  margin: 0;
  overflow: hidden;
  font-size: 1rem;
  font-weight: 600;
  line-height: 1.3;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-ed-header__handle {
  padding: 0.0625rem 0.375rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

.fl-ed-header__variant {
  padding: 0.0625rem 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.fl-ed-header__dirty {
  color: var(--fl-ed-warning);
  font-size: 0.75rem;
  white-space: nowrap;
}

.fl-ed-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.375rem;
  height: var(--fl-ed-control-height);
  padding: 0 0.875rem;
  border: 0;
  border-radius: var(--fl-ed-radius);
  background: transparent;
  color: inherit;
  font: inherit;
  font-size: 0.875rem;
  cursor: pointer;
}

.fl-ed-btn:disabled {
  opacity: 0.45;
  cursor: default;
}

.fl-ed-btn--icon {
  width: var(--fl-ed-control-height);
  padding: 0;
  color: var(--fl-ed-fg-muted);
}

.fl-ed-btn--icon:not(:disabled):hover {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
}

.fl-ed-btn--icon[aria-pressed='true'] {
  color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-subtle);
}

.fl-ed-btn--primary {
  background: var(--fl-ed-primary);
  color: var(--fl-ed-on-primary);
  font-weight: 600;
}

.fl-ed-btn--primary:not(:disabled):hover {
  filter: brightness(1.08);
}

.fl-ed-mode {
  padding: 0.125rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
}

.fl-ed-mode__btn {
  height: calc(var(--fl-ed-control-height) - 0.375rem);
  padding: 0 0.75rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.8125rem;
  cursor: pointer;
}

.fl-ed-mode__btn:hover {
  color: var(--fl-ed-fg);
}

.fl-ed-mode__btn[aria-pressed='true'] {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
  font-weight: 600;
}

.fl-ed-mode__btn:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}
</style>
