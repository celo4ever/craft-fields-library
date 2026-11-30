<script setup lang="ts">
import { computed, ref, shallowRef, useId, watch } from 'vue';
import './ui/controls.css';
import ModalDialog from './ui/ModalDialog.vue';
import { splitErrors } from './errors';
import { freeHandle, handleProblem, nameProblem, slugify } from './handle';
import { presetEditorUrl } from './imports';
import { variantLabel } from './listing';
import { navigation } from './navigation';
import { useListing } from './state';
import type { ListingManifest } from './types';
import type { ApiMessage } from '../types/api';
import type { Preset } from '../types/preset';
import SelectMenu from './ui/SelectMenu.vue';

/**
 * Create a preset (§7.2, N2): from a variant's empty canonical settings, or as a copy of an existing
 * preset; name and handle (kebab, unique per component, E3) validated as they are typed, the API's errors
 * shown at their field. On success the browser opens the new preset's editor ("create, then redirect").
 */
const props = defineProps<{
  open: boolean;
  /** The manifest as the grid lists it: the variants a new preset may take. */
  manifest: ListingManifest;
  from?: string | null;
  variant?: string | null;
  /** The presets the grid lists, the ones a copy starts from; every preset of the component when absent. */
  presets?: ReadonlyArray<Preset>;
}>();
const emit = defineEmits<{ close: [] }>();

const listing = useListing();
const id = useId();
const source = ref<'empty' | 'copy'>('empty');
const variant = ref('');
const from = ref('');
const name = ref('');
const handle = ref('');
const nameTouched = ref(false);
const handleTouched = ref(false);
const submitted = ref(false);
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);

const taken = computed(() => listing.presets.map((p) => p.handle));
const copyable = computed(() => props.presets ?? listing.presets);
const fromPreset = computed(() => copyable.value.find((p) => p.uid === from.value) ?? null);
const nameError = computed(() => nameProblem(name.value));
const handleError = computed(() => handleProblem(handle.value, taken.value));
const fieldErrors = computed(() => splitErrors(errors.value, ['name', 'handle', 'variant'] as const));
const valid = computed(() => nameError.value === null && handleError.value === null && (source.value === 'empty' ? variant.value !== '' : fromPreset.value !== null));

watch(
  () => props.open,
  (open) => {
    if (!open) {
      return;
    }
    source.value = props.from ? 'copy' : 'empty';
    from.value = props.from ?? copyable.value[0]?.uid ?? '';
    variant.value = props.variant ?? props.manifest.variants[0]?.name ?? '';
    nameTouched.value = false;
    handleTouched.value = false;
    submitted.value = false;
    errors.value = [];
    suggest();
  },
  { immediate: true },
);

watch([source, from, variant], () => suggest());

/**
 * @pre none.
 * @post The untyped fields follow the start: name '<from name> (copy)' or 'New <variant> preset'; handle
 *       '<from handle>-copy' or the name's slug, made free in the component.
 */
function suggest(): void {
  const copy = source.value === 'copy' ? fromPreset.value : null;
  if (!nameTouched.value) {
    name.value = copy !== null ? `${copy.name} (copy)` : `New ${variantLabel(props.manifest, variant.value).toLowerCase()} preset`;
  }
  if (!handleTouched.value) {
    handle.value = freeHandle(copy !== null && !nameTouched.value ? `${copy.handle}-copy` : slugify(name.value), taken.value);
  }
}

/**
 * @pre a name input event.
 * @post The name counts as typed; until the handle is typed, it follows the name's slug (made free).
 */
function onName(): void {
  nameTouched.value = true;
  if (!handleTouched.value) {
    handle.value = freeHandle(slugify(name.value), taken.value);
  }
}

/**
 * @pre none.
 * @post When valid, the preset is created and the browser opens its editor; otherwise the problems show.
 */
async function submit(): Promise<void> {
  submitted.value = true;
  if (!valid.value || listing.busy) {
    return;
  }
  const result = await listing.create({
    name: name.value,
    handle: handle.value,
    variant: source.value === 'copy' ? (fromPreset.value?.variant ?? '') : variant.value,
    from: source.value === 'copy' ? from.value : null,
  });
  if (result.ok) {
    navigation.assign(presetEditorUrl(listing.boot.urls, { handle: props.manifest.handle, import: listing.boot.import }, result.data.uid));
    return;
  }
  errors.value = result.errors;
}
</script>

<template>
  <ModalDialog :open="open" :title="`New ${manifest.name} preset`" :busy="listing.busy" @close="emit('close')">
    <form :id="`fl-pl-create-${id}`" novalidate data-fl-create-form @submit.prevent="submit">
      <ul v-if="fieldErrors.other.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
        <li v-for="(message, i) in fieldErrors.other" :key="i">{{ message }}</li>
      </ul>
      <fieldset class="fl-pl-field fl-pl-create__source">
        <legend class="fl-pl-label">Start from</legend>
        <label><input v-model="source" type="radio" value="empty" name="source" data-field="source-empty" /> Empty settings of a variant</label>
        <label><input v-model="source" type="radio" value="copy" name="source" :disabled="copyable.length === 0" data-field="source-copy" /> A copy of an existing preset</label>
      </fieldset>
      <div v-if="source === 'empty'" class="fl-pl-field">
        <label :id="`fl-pl-create-variant-${id}-label`" class="fl-pl-label" :for="`fl-pl-create-variant-${id}`">Variant</label>
        <SelectMenu
          :id="`fl-pl-create-variant-${id}`"
          :model-value="variant"
          :options="manifest.variants.map((item) => ({ value: item.name, label: item.label }))"
          :labelledby="`fl-pl-create-variant-${id}-label`"
          :disabled="manifest.variants.length < 2"
          data-field="variant"
          @update:model-value="variant = $event ?? variant"
        />
        <p class="fl-pl-hint">The variant is fixed once the preset exists.</p>
        <p v-for="(message, i) in fieldErrors.variant" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
      <div v-else class="fl-pl-field">
        <label :id="`fl-pl-create-from-${id}-label`" class="fl-pl-label" :for="`fl-pl-create-from-${id}`">Preset to copy</label>
        <SelectMenu
          :id="`fl-pl-create-from-${id}`"
          :model-value="from"
          :options="copyable.map((preset) => ({ value: preset.uid, label: preset.name, detail: variantLabel(manifest, preset.variant) }))"
          :labelledby="`fl-pl-create-from-${id}-label`"
          data-field="from"
          @update:model-value="from = $event ?? from"
        />
      </div>
      <div class="fl-pl-field">
        <label class="fl-pl-label" :for="`fl-pl-create-name-${id}`">Name</label>
        <input
          :id="`fl-pl-create-name-${id}`"
          v-model="name"
          class="fl-pl-input"
          type="text"
          maxlength="255"
          data-autofocus
          :aria-invalid="(submitted && nameError !== null) || fieldErrors.name.length > 0"
          data-field="name"
          @input="onName"
        />
        <p v-if="submitted && nameError !== null" class="fl-pl-error">{{ nameError }}</p>
        <p v-for="(message, i) in fieldErrors.name" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
      <div class="fl-pl-field">
        <label class="fl-pl-label" :for="`fl-pl-create-handle-${id}`">Handle</label>
        <input
          :id="`fl-pl-create-handle-${id}`"
          v-model="handle"
          class="fl-pl-input fl-pl-input--code"
          type="text"
          maxlength="64"
          spellcheck="false"
          autocapitalize="off"
          :aria-invalid="handleError !== null || fieldErrors.handle.length > 0"
          :aria-describedby="`fl-pl-create-handle-hint-${id}`"
          data-field="handle"
          @input="handleTouched = true"
        />
        <p :id="`fl-pl-create-handle-hint-${id}`" :class="handleError !== null ? 'fl-pl-error' : 'fl-pl-hint'">
          {{ handleError ?? 'Lower-case letters, digits and hyphens; unique within this component.' }}
        </p>
        <p v-for="(message, i) in fieldErrors.handle" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
    </form>
    <template #footer>
      <button type="button" class="fl-pl-btn" :disabled="listing.busy" @click="emit('close')">Cancel</button>
      <button type="submit" class="fl-pl-btn fl-pl-btn--primary" :form="`fl-pl-create-${id}`" :disabled="listing.busy || !valid" data-action="create">
        {{ listing.busy ? 'Creating…' : 'Create and edit' }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.fl-pl-create__source {
  border: 0;
  padding: 0;
}

.fl-pl-create__source label {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  font-size: 0.8125rem;
}
</style>
