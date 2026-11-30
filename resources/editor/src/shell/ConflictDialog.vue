<script setup lang="ts">
/**
 * The save conflict (409 `version_conflict`, P4 §5.2): the preset was saved elsewhere after it was opened.
 * An alert dialog (ModalDialog) names the other version and its time, and offers to keep editing (also
 * Escape, the backdrop and the close button), to reload that version (focused first) or to overwrite it;
 * the choices are disabled while one runs.
 */
import { computed, ref } from 'vue';
import ModalDialog from '../presets/ui/ModalDialog.vue';
import { type ConflictChoice, useEditorStore } from '../store/editor';

const TEXT_ID = 'fl-ed-conflict-text';

const editor = useEditorStore();
const busy = ref(false);

const conflict = computed(() => editor.status.conflict);
const when = computed(() => {
  const stamp = conflict.value?.dateUpdated ?? null;
  if (stamp === null || stamp === '') {
    return null;
  }
  const date = new Date(/[zZ]$|[+-]\d{2}:?\d{2}$/.test(stamp) ? stamp : `${stamp.replace(' ', 'T')}Z`);
  return Number.isNaN(date.getTime()) ? stamp : date.toLocaleString();
});

/**
 * @pre a conflict is shown.
 * @post The choice is passed to the editor store; the choices are disabled meanwhile.
 */
async function choose(choice: ConflictChoice): Promise<void> {
  busy.value = true;
  try {
    await editor.resolveConflict(choice);
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <ModalDialog
    :open="conflict !== null"
    title="This preset was changed elsewhere"
    role="alertdialog"
    :busy="busy"
    :described-by="TEXT_ID"
    data-fl-conflict
    @close="choose('cancel')"
  >
    <p v-if="conflict !== null" :id="TEXT_ID" class="fl-ed-conflict__text">
      “{{ conflict.name }}” was saved from another tab or by another user<template v-if="when !== null"> ({{ when }})</template> after you opened it.
      Reload to take that version and discard your unsaved changes, or overwrite it with yours.
    </p>
    <template #footer>
      <button type="button" class="fl-ed-conflict__btn" data-choice="cancel" :disabled="busy" @click="choose('cancel')">Keep editing</button>
      <button type="button" class="fl-ed-conflict__btn" data-choice="reload" :disabled="busy" data-autofocus @click="choose('reload')">Reload their version</button>
      <button type="button" class="fl-ed-conflict__btn fl-ed-conflict__btn--danger" data-choice="overwrite" :disabled="busy" @click="choose('overwrite')">
        Overwrite with mine
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.fl-ed-conflict__text {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  line-height: 1.5;
}

.fl-ed-conflict__btn {
  height: var(--fl-ed-control-height);
  padding: 0 0.875rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.875rem;
  cursor: pointer;
}

.fl-ed-conflict__btn:not(:disabled):hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-ed-conflict__btn--danger {
  border-color: transparent;
  background: var(--fl-ed-primary);
  color: var(--fl-ed-on-primary);
  font-weight: 600;
}

.fl-ed-conflict__btn--danger:not(:disabled):hover {
  background: var(--fl-ed-primary);
  filter: brightness(1.08);
}

.fl-ed-conflict__btn:disabled {
  opacity: 0.5;
  cursor: default;
}
</style>
