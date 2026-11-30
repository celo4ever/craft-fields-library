<script setup lang="ts">
/**
 * Structure mode's header actions (docs/specs/STRUCTURE-MODE.md §4.5, §4.6): «Unapplied changes», Discard (confirmed) and
 * Apply, which waits for the preset to be saved. What Apply comes to opens one dialog: the files written and how to
 * apply the migration (closing it reloads the editor, which reads the new package), the places whose content a change
 * would lose, a structure changed elsewhere (reload), or the server's refusal.
 */
import { computed, shallowRef, useId } from 'vue';
import { navigation } from '../presets/navigation';
import ModalDialog from '../presets/ui/ModalDialog.vue';
import { type ApplyOutcome, useStructureStore } from './store';

type Dialog = { readonly kind: 'discard' } | Extract<ApplyOutcome, { kind: 'applied' | 'in_use' | 'conflict' | 'error' }>;

const structure = useStructureStore();
const dialog = shallowRef<Dialog | null>(null);
const textId = `fl-st-actions-${useId()}`;

const status = computed(() => {
  if (!structure.dirty) {
    return '';
  }
  return structure.blockedBy === 'unsaved' ? 'Unapplied changes: save the preset to apply them' : 'Unapplied changes';
});
const title = computed(() => {
  switch (dialog.value?.kind) {
    case 'discard':
      return 'Discard the structure changes?';
    case 'applied':
      return 'Structure applied';
    case 'in_use':
      return 'Content would be lost';
    case 'conflict':
      return 'The structure changed elsewhere';
    case 'error':
      return 'Apply was refused';
    default:
      return '';
  }
});
const PLACE_KINDS: Readonly<Record<string, string>> = { entry: 'Page', draft: 'Draft', global: 'Global set' };

/**
 * @pre none.
 * @post Applies the draft; a result to read opens its dialog (a cancelled password prompt opens none).
 */
async function apply(): Promise<void> {
  const outcome = await structure.apply();
  if (outcome.kind !== 'cancelled' && outcome.kind !== 'blocked') {
    dialog.value = outcome;
  }
}

/**
 * @pre the dialog is open.
 * @post It closes; after an Apply the editor reloads, to read the new package and its hash.
 */
function close(): void {
  const kind = dialog.value?.kind;
  dialog.value = null;
  if (kind === 'applied') {
    navigation.reload();
  }
}

/**
 * @pre the discard dialog is open.
 * @post The draft is the applied structure again and the dialog is closed.
 */
function discard(): void {
  structure.discard();
  dialog.value = null;
}
</script>

<template>
  <div class="fl-st-actions" data-fl-structure-actions>
    <span class="fl-st-actions__status" role="status" aria-live="polite">
      <template v-if="status !== ''"><span aria-hidden="true">●</span> {{ status }}</template>
    </span>
    <button
      type="button"
      class="fl-st-actions__btn"
      :disabled="!structure.dirty || structure.applying"
      data-action="discard-structure"
      @click="dialog = { kind: 'discard' }"
    >
      Discard
    </button>
    <button
      type="button"
      class="fl-st-actions__btn fl-st-actions__btn--primary"
      :disabled="structure.blockedBy !== null"
      :aria-busy="structure.applying"
      data-action="apply-structure"
      @click="apply"
    >
      {{ structure.applying ? 'Applying…' : 'Apply' }}
    </button>

    <ModalDialog
      :open="dialog !== null"
      :title="title"
      :role="dialog?.kind === 'applied' ? 'dialog' : 'alertdialog'"
      :described-by="textId"
      :wide="dialog?.kind === 'applied' || dialog?.kind === 'in_use'"
      data-fl-structure-dialog
      @close="close"
    >
      <template v-if="dialog?.kind === 'discard'">
        <p :id="textId" class="fl-st-actions__text">The draft goes back to the applied structure, and its undo history is cleared.</p>
      </template>

      <template v-else-if="dialog?.kind === 'applied'">
        <p :id="textId" class="fl-st-actions__text">
          <template v-if="dialog.data.files.length > 0">The component's files are written.</template>
          <template v-else>Nothing changed in the component's files.</template>
          <template v-if="dialog.data.apply"> Its content model changed, so its migration is written too.</template>
        </p>
        <ul v-if="dialog.data.files.length > 0" class="fl-st-actions__files" aria-label="Files written">
          <li v-for="file in dialog.data.files" :key="file"><code>{{ file }}</code></li>
          <li v-if="dialog.data.migration !== null"><code>migrations/{{ dialog.data.migration }}</code></li>
          <li v-for="file in dialog.data.removed" :key="`removed:${file}`">Replaced: <code>migrations/{{ file }}</code></li>
        </ul>
        <ol v-if="dialog.data.apply" class="fl-st-actions__steps">
          <li>Back up the database (<code>php craft db/backup</code>, or <code>ddev snapshot</code> in DDEV).</li>
          <li>
            Apply the migration in
            <a :href="structure.rules().migrationsUrl" target="_blank" rel="noopener">Utilities → Migrations</a>
            (or <code>php craft up</code>), on every environment the site's files reach.
          </li>
          <li>Reload the editor: it reads the new structure.</li>
        </ol>
        <ul v-if="dialog.warnings.length > 0" class="fl-st-actions__warnings">
          <li v-for="warning in dialog.warnings" :key="`${warning.code}:${warning.path}`">{{ warning.message }}</li>
        </ul>
      </template>

      <template v-else-if="dialog?.kind === 'in_use'">
        <p :id="textId" class="fl-st-actions__text">{{ dialog.message }} Nothing was written.</p>
        <ul class="fl-st-actions__places" aria-label="Where the content is">
          <li v-for="place in dialog.places" :key="place.elementId">
            <span class="fl-st-actions__kind">{{ PLACE_KINDS[place.kind] ?? place.kind }}</span>
            <a v-if="place.cpUrl !== null" :href="place.cpUrl" target="_blank" rel="noopener">{{ place.title }}</a>
            <span v-else>{{ place.title }}</span>
          </li>
        </ul>
      </template>

      <template v-else-if="dialog?.kind === 'conflict'">
        <p :id="textId" class="fl-st-actions__text">{{ dialog.message }} Reloading discards this draft.</p>
      </template>

      <template v-else-if="dialog?.kind === 'error'">
        <p :id="textId" class="fl-st-actions__text">Nothing was written.</p>
        <ul class="fl-st-actions__warnings">
          <li v-for="error in dialog.errors" :key="`${error.code}:${error.path}`">
            {{ error.message }}<code v-if="error.path !== ''" class="fl-st-actions__path">{{ error.path }}</code>
          </li>
        </ul>
      </template>

      <template #footer>
        <template v-if="dialog?.kind === 'discard'">
          <button type="button" class="fl-st-actions__btn" data-autofocus @click="dialog = null">Keep editing</button>
          <button type="button" class="fl-st-actions__btn fl-st-actions__btn--primary" data-action="confirm-discard" @click="discard">Discard</button>
        </template>
        <button v-else-if="dialog?.kind === 'applied'" type="button" class="fl-st-actions__btn fl-st-actions__btn--primary" data-autofocus data-action="reload" @click="close">
          Reload the editor
        </button>
        <template v-else-if="dialog?.kind === 'conflict'">
          <button type="button" class="fl-st-actions__btn" data-autofocus @click="dialog = null">Keep editing</button>
          <button type="button" class="fl-st-actions__btn fl-st-actions__btn--primary" data-action="reload" @click="navigation.reload()">Reload</button>
        </template>
        <button v-else type="button" class="fl-st-actions__btn" data-autofocus @click="close">Close</button>
      </template>
    </ModalDialog>
  </div>
</template>

<style scoped>
.fl-st-actions {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.fl-st-actions__status {
  color: var(--fl-ed-warning);
  font-size: 0.75rem;
  white-space: nowrap;
}

.fl-st-actions__btn {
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

.fl-st-actions__btn:not(:disabled):hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-st-actions__btn--primary {
  border-color: transparent;
  background: var(--fl-ed-primary);
  color: var(--fl-ed-on-primary);
  font-weight: 600;
}

.fl-st-actions__btn--primary:not(:disabled):hover {
  background: var(--fl-ed-primary);
  filter: brightness(1.08);
}

.fl-st-actions__btn:disabled {
  opacity: 0.45;
  cursor: default;
}

.fl-st-actions__text {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  line-height: 1.5;
}

.fl-st-actions__files,
.fl-st-actions__places,
.fl-st-actions__warnings,
.fl-st-actions__steps {
  margin: 0.75rem 0 0;
  padding-left: 1.25rem;
  line-height: 1.6;
}

.fl-st-actions__files code,
.fl-st-actions__steps code,
.fl-st-actions__path {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

.fl-st-actions__path {
  margin-left: 0.375rem;
  color: var(--fl-ed-fg-muted);
}

.fl-st-actions__kind {
  display: inline-block;
  min-width: 5rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-st-actions__warnings {
  color: var(--fl-ed-warning);
}
</style>
