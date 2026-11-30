<script setup lang="ts">
import './theme.css';
import ConflictDialog from './ConflictDialog.vue';
import MessageList from './MessageList.vue';
import PaneResizer from './PaneResizer.vue';
import SavedToast from './SavedToast.vue';
import ShellHeader from './ShellHeader.vue';
import ViewNotice from './ViewNotice.vue';
import { useBeforeUnload } from './useBeforeUnload';
import { useEditorShortcuts } from '../commands/shortcuts';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';
import { useStructureStore } from '../structure/store';

/**
 * The editor page layout (P4 §5.1): the header, the save messages, and three panes — tree (left),
 * preview (centre) and panel (right) — exposed as the slots `tree`, `preview` and `panel`, plus the header
 * slots `notice` (the read-only notice) and `actions` (the review button). Undo and redo follow the mode: the preset's
 * history in Look, the structure draft's in Structure mode; leaving warns while either has changes.
 */

defineSlots<{
  tree?: () => unknown;
  preview?: () => unknown;
  panel?: () => unknown;
  notice?: () => unknown;
  actions?: () => unknown;
}>();

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const structure = useStructureStore();
const history = () => (structure.mode === 'structure' ? structure : editor);

useEditorShortcuts({
  save: () => {
    void editor.save();
  },
  undo: () => {
    history().undo();
  },
  redo: () => {
    history().redo();
  },
});
useBeforeUnload(() => editor.dirty || structure.dirty);
</script>

<template>
  <div class="fl-ed" :class="{ 'fl-ed--readonly': !boot.canEdit }" data-fl-editor>
    <ShellHeader>
      <template #notice>
        <slot name="notice" />
      </template>
      <template #actions>
        <slot name="actions" />
      </template>
    </ShellHeader>

    <MessageList />
    <ViewNotice />

    <div class="fl-ed__body">
      <aside
        v-show="!view.panes.tree.collapsed"
        id="fl-ed-tree"
        class="fl-ed__pane fl-ed__pane--tree"
        :style="{ width: `${view.panes.tree.width}px` }"
        aria-label="Element tree"
      >
        <slot name="tree" />
      </aside>
      <PaneResizer v-if="!view.panes.tree.collapsed" pane="tree" />

      <main id="fl-ed-preview" class="fl-ed__pane fl-ed__pane--preview" aria-label="Preview">
        <slot name="preview" />
      </main>

      <PaneResizer v-if="!view.panes.panel.collapsed" pane="panel" />
      <aside
        v-show="!view.panes.panel.collapsed"
        id="fl-ed-panel"
        class="fl-ed__pane fl-ed__pane--panel"
        :style="{ width: `${view.panes.panel.width}px` }"
        aria-label="Settings"
      >
        <slot name="panel" />
      </aside>
    </div>

    <SavedToast />
    <ConflictDialog />
  </div>
</template>

<style scoped>
.fl-ed {
  position: relative;
  display: flex;
  flex-direction: column;
  height: var(--fl-ed-height, calc(100vh - 90px));
  min-height: 28rem;
  overflow: hidden;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  font-size: 0.875rem;
  line-height: 1.4;
}

.fl-ed__body {
  display: flex;
  flex: 1 1 auto;
  min-height: 0;
}

.fl-ed__pane {
  min-height: 0;
  overflow: auto;
  box-sizing: border-box;
}

.fl-ed__pane--tree,
.fl-ed__pane--panel {
  flex: none;
  background: var(--fl-ed-bg);
}

.fl-ed__pane--preview {
  flex: 1 1 auto;
  min-width: 0;
  background: var(--fl-ed-canvas);
}
</style>
