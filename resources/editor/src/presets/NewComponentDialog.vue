<script setup lang="ts">
/**
 * New component (Structure mode, docs/specs/STRUCTURE-MODE.md §3, §4.6): a component of the site's own from a blank
 * canvas, its name, its handle (following the name until typed, free among the components) and whether it is a module
 * or a section. The server writes its package and migration and installs its default preset (Craft's password prompt
 * first when it asks for one); the browser then opens that preset's editor, where Structure mode builds it.
 */
import { computed, ref, shallowRef, useId, watch } from 'vue';
import './ui/controls.css';
import ModalDialog from './ui/ModalDialog.vue';
import { splitErrors } from './errors';
import { freeHandle, slugify } from './handle';
import { gridUrl, presetEditorUrl } from './imports';
import { navigation } from './navigation';
import { useListing } from './state';
import { withElevatedSession } from '../structure/elevated';
import type { ApiMessage } from '../types/api';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();

// The component handle rule (ManifestLoader::HANDLE) and the lengths StructureDocument takes (MAX_HANDLE, MAX_LABEL).
const HANDLE = /^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/;
const HANDLE_MAX = 32;
const NAME_MAX = 60;

const listing = useListing();
const id = useId();
const name = ref('');
const handle = ref('');
const engine = ref<'modules' | 'sections'>('modules');
const handleTouched = ref(false);
const submitted = ref(false);
const busy = ref(false);
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);

const taken = computed(() => listing.components.map((component) => component.handle));
const nameError = computed(() => (name.value.trim() === '' ? 'Enter a name.' : [...name.value].length > NAME_MAX ? `Use at most ${NAME_MAX} characters.` : null));
const handleError = computed(() => {
  if (handle.value === '') {
    return 'Enter a handle.';
  }
  if (handle.value.length > HANDLE_MAX) {
    return `Use at most ${HANDLE_MAX} characters.`;
  }
  if (!HANDLE.test(handle.value)) {
    return 'Use lower-case words joined by single hyphens, starting with a letter.';
  }
  return taken.value.includes(handle.value) ? 'Another component already uses this handle.' : null;
});
const fieldErrors = computed(() => splitErrors(errors.value, ['name', 'handle', 'engine'] as const));
const valid = computed(() => nameError.value === null && handleError.value === null);

watch(
  () => props.open,
  (open) => {
    if (open) {
      name.value = '';
      handle.value = '';
      engine.value = 'modules';
      handleTouched.value = false;
      submitted.value = false;
      errors.value = [];
    }
  },
  { immediate: true },
);

/**
 * @pre a name input event.
 * @post Until the handle is typed, it follows the name's slug, made free among the components.
 */
function onName(): void {
  if (!handleTouched.value) {
    handle.value = name.value.trim() === '' ? '' : freeHandle(slugify(name.value).slice(0, HANDLE_MAX).replace(/-+$/, ''), taken.value);
  }
}

/**
 * @pre none.
 * @post When valid, the component is made and the browser opens its default preset's editor (its presets' grid when
 *       the preset could not be installed); a cancelled password prompt leaves the dialog as it was; otherwise the
 *       problems show at their fields.
 */
async function submit(): Promise<void> {
  submitted.value = true;
  if (!valid.value || busy.value) {
    return;
  }
  busy.value = true;
  try {
    const result = await withElevatedSession(() => listing.api.structureCreate({ handle: handle.value, name: name.value.trim(), engine: engine.value }));
    if (result === null) {
      return;
    }
    if (!result.ok) {
      errors.value = result.errors;
      return;
    }
    const component = { handle: result.data.handle, import: null };
    navigation.assign(result.warnings.length === 0 ? presetEditorUrl(listing.boot.urls, component, result.data.preset) : gridUrl(listing.boot.urls, component));
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <ModalDialog :open="open" title="New component" :busy="busy" @close="emit('close')">
    <form :id="`fl-pl-new-component-${id}`" novalidate data-fl-new-component @submit.prevent="submit">
      <p class="fl-pl-hint">A block of the site's own, built element by element in the preset editor's Structure mode.</p>
      <ul v-if="fieldErrors.other.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
        <li v-for="(message, i) in fieldErrors.other" :key="i">{{ message }}</li>
      </ul>
      <div class="fl-pl-field">
        <label class="fl-pl-label" :for="`fl-pl-new-component-name-${id}`">Name</label>
        <input
          :id="`fl-pl-new-component-name-${id}`"
          v-model="name"
          class="fl-pl-input"
          type="text"
          :maxlength="NAME_MAX"
          data-autofocus
          :aria-invalid="(submitted && nameError !== null) || fieldErrors.name.length > 0"
          data-field="name"
          @input="onName"
        />
        <p v-if="submitted && nameError !== null" class="fl-pl-error">{{ nameError }}</p>
        <p v-for="(message, i) in fieldErrors.name" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
      <div class="fl-pl-field">
        <label class="fl-pl-label" :for="`fl-pl-new-component-handle-${id}`">Handle</label>
        <input
          :id="`fl-pl-new-component-handle-${id}`"
          v-model="handle"
          class="fl-pl-input fl-pl-input--code"
          type="text"
          :maxlength="HANDLE_MAX"
          spellcheck="false"
          autocapitalize="off"
          :aria-invalid="(submitted && handleError !== null) || fieldErrors.handle.length > 0"
          :aria-describedby="`fl-pl-new-component-handle-hint-${id}`"
          data-field="handle"
          @input="handleTouched = true"
        />
        <p :id="`fl-pl-new-component-handle-hint-${id}`" :class="submitted && handleError !== null ? 'fl-pl-error' : 'fl-pl-hint'">
          {{ submitted && handleError !== null ? handleError : 'Names its folder and its entry type, and it can\'t change later.' }}
        </p>
        <p v-for="(message, i) in fieldErrors.handle" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
      <fieldset class="fl-pl-field fl-pl-new-component__engine">
        <legend class="fl-pl-label">It is</legend>
        <label><input v-model="engine" type="radio" value="modules" name="engine" data-field="engine-modules" /> A module, placed inside a page's Sections</label>
        <label><input v-model="engine" type="radio" value="sections" name="engine" data-field="engine-sections" /> A section, placed straight on a page</label>
        <p v-for="(message, i) in fieldErrors.engine" :key="i" class="fl-pl-error">{{ message }}</p>
      </fieldset>
    </form>
    <template #footer>
      <button type="button" class="fl-pl-btn" :disabled="busy" @click="emit('close')">Cancel</button>
      <button type="submit" class="fl-pl-btn fl-pl-btn--primary" :form="`fl-pl-new-component-${id}`" :disabled="busy" data-action="create-component">
        {{ busy ? 'Creating…' : 'Create and edit' }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.fl-pl-new-component__engine {
  border: 0;
  padding: 0;
}

.fl-pl-new-component__engine label {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  /* Rows 28 px apart keep each radio's 24 px target clear of the other's (WCAG 2.5.8). */
  min-height: 1.75rem;
  font-size: 0.8125rem;
}
</style>
