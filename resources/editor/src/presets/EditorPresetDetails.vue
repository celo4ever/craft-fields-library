<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import './ui/controls.css';
import { setMeta } from '../commands/factories';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { handleProblem, nameProblem } from './handle';

/**
 * The edited preset's metadata in the editor (E3, E60, N12): name, handle (kebab case, unique per
 * component) and the component default (never on a layer variant, which cannot be one), each changed through
 * `setMeta` so it is undoable and saved with Save; the variant, source and uid are shown read-only. The inputs keep their own text and commit only a
 * valid value (Q14), so an invalid handle shows its problem instead of reaching the store. Disabled while
 * read-only.
 */

const boot = useBootStore();
const editor = useEditorStore();

const nameId = `fl-pl-meta-name-${useId()}`;
const handleId = `fl-pl-meta-handle-${useId()}`;
const defaultId = `fl-pl-meta-default-${useId()}`;

const name = ref(editor.meta?.name ?? '');
const handle = ref(editor.meta?.handle ?? '');
const disabled = computed(() => !boot.canEdit || editor.preset === null);
const taken = computed(() => boot.presetsOf(boot.component).filter((p) => p.uid !== editor.preset?.uid).map((p) => p.handle));
const nameError = computed(() => nameProblem(name.value));
const handleError = computed(() => handleProblem(handle.value, taken.value));
const serverErrors = computed(() => editor.status.errors.filter((e) => e.path === 'name' || e.path === 'handle' || e.path === 'isDefault'));
const variantLabel = computed(() => boot.manifest.variants[editor.variant]?.label ?? editor.variant);
/** The variant is drawn on a layer above the page (a popup), whose presets the server refuses as the default. */
const layer = computed(() => boot.manifest.variants[editor.variant]?.layer === true);

watch(
  () => editor.meta,
  (meta) => {
    if (meta !== null && meta.name !== name.value.trim()) {
      name.value = meta.name;
    }
    if (meta !== null && meta.handle !== handle.value) {
      handle.value = meta.handle;
    }
  },
);

/**
 * @pre none.
 * @post A valid name is committed (trimmed) through setMeta; an invalid one only shows its problem.
 */
function commitName(): void {
  if (nameError.value === null) {
    editor.execute(setMeta('name', name.value.trim()));
  }
}

/**
 * @pre none.
 * @post A valid handle is committed through setMeta; an invalid one only shows its problem.
 */
function commitHandle(): void {
  if (handleError.value === null) {
    editor.execute(setMeta('handle', handle.value));
  }
}

/**
 * @pre none.
 * @post The local texts show the store's meta again (on blur, after an invalid edit): a refused name or handle
 *       gives way to the stored one.
 */
function resync(): void {
  if (nameError.value !== null && editor.meta !== null) {
    name.value = editor.meta.name;
  }
  if (handleError.value !== null && editor.meta !== null) {
    handle.value = editor.meta.handle;
  }
}

/**
 * @pre a change of the default checkbox.
 * @post isDefault is committed through setMeta.
 */
function commitDefault(event: Event): void {
  editor.execute(setMeta('isDefault', (event.target as HTMLInputElement).checked));
}
</script>

<template>
  <div class="fl-pl-meta" data-fl-preset-details>
    <ul v-if="serverErrors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
      <li v-for="(error, i) in serverErrors" :key="i">{{ error.message }}</li>
    </ul>
    <div class="fl-pl-field">
      <label class="fl-pl-label" :for="nameId">Name</label>
      <input
        :id="nameId"
        v-model="name"
        class="fl-pl-input"
        type="text"
        maxlength="255"
        :disabled="disabled"
        :aria-invalid="nameError !== null"
        :aria-describedby="nameError !== null ? `${nameId}-error` : undefined"
        data-field="name"
        @input="commitName"
        @blur="resync"
      />
      <p v-if="nameError !== null" :id="`${nameId}-error`" class="fl-pl-error">{{ nameError }}</p>
    </div>
    <div class="fl-pl-field">
      <label class="fl-pl-label" :for="handleId">Handle</label>
      <input
        :id="handleId"
        v-model="handle"
        class="fl-pl-input fl-pl-input--code"
        type="text"
        maxlength="64"
        spellcheck="false"
        autocapitalize="off"
        :disabled="disabled"
        :aria-invalid="handleError !== null"
        :aria-describedby="`${handleId}-hint`"
        data-field="handle"
        @input="commitHandle"
        @blur="resync"
      />
      <p :id="`${handleId}-hint`" :class="handleError !== null ? 'fl-pl-error' : 'fl-pl-hint'">
        {{ handleError ?? 'Lower-case letters, digits and hyphens; unique within this component.' }}
      </p>
    </div>
    <div v-if="!layer" class="fl-pl-field fl-pl-meta__check">
      <input :id="defaultId" type="checkbox" :checked="editor.meta?.isDefault ?? false" :disabled="disabled" data-field="isDefault" @change="commitDefault" />
      <label :for="defaultId">Default {{ boot.manifest.name }} preset</label>
    </div>
    <dl class="fl-pl-meta__facts">
      <dt>Variant</dt>
      <dd>{{ variantLabel }}</dd>
      <dt>Source</dt>
      <dd>{{ editor.preset?.source ?? '—' }}<template v-if="editor.preset?.modified"> (modified)</template></dd>
      <dt>UID</dt>
      <dd><code class="fl-pl-code">{{ editor.preset?.uid }}</code></dd>
    </dl>
  </div>
</template>

<style scoped>
.fl-pl-meta__check {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.8125rem;
}

.fl-pl-meta__facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 0.25rem 0.75rem;
  margin: 0.75rem 0 0;
  padding-top: 0.75rem;
  border-top: 1px solid var(--fl-ed-border);
  font-size: 0.75rem;
}

.fl-pl-meta__facts dt {
  color: var(--fl-ed-fg-muted);
}

.fl-pl-meta__facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
