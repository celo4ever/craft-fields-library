<script setup lang="ts">
import { computed, ref, shallowRef, useId, watch } from 'vue';
import './ui/controls.css';
import ModalDialog from './ui/ModalDialog.vue';
import { splitErrors } from './errors';
import { freeHandle, handleProblem, nameProblem } from './handle';
import { variantLabel } from './listing';
import { useListing } from './state';
import type { ListingManifest } from './types';
import { ErrorCode, type ApiMessage } from '../types/api';
import type { Preset } from '../types/preset';

/**
 * Edit a preset's metadata (E3, N12) or duplicate it (N3). `edit`: name, handle and sort order, with the
 * variant, source, uid and modified state shown read-only; saved with the preset's version (a 409 says the
 * preset changed meanwhile and the list reloads). `duplicate`: name and handle of the copy, prefilled with
 * '<name> (copy)' and a free '<handle>-copy'. Handles are kebab case and unique per component; the API's
 * errors show at their field.
 */
const props = defineProps<{ open: boolean; mode: 'edit' | 'duplicate'; preset: Preset | null; manifest: ListingManifest }>();
const emit = defineEmits<{ close: [] }>();

const listing = useListing();
const id = useId();
const name = ref('');
const handle = ref('');
const sortOrder = ref('');
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);

const own = computed(() => (props.mode === 'edit' ? (props.preset?.handle ?? null) : null));
const taken = computed(() => listing.presets.map((p) => p.handle));
const nameError = computed(() => nameProblem(name.value));
const handleError = computed(() => handleProblem(handle.value, taken.value, own.value));
const sortError = computed(() => (props.mode === 'edit' && sortOrder.value.trim() !== '' && !/^\d+$/.test(sortOrder.value.trim()) ? 'Use a whole number of 0 or more.' : null));
const fieldErrors = computed(() => splitErrors(errors.value, ['name', 'handle', 'sortOrder'] as const));
const valid = computed(() => props.preset !== null && nameError.value === null && handleError.value === null && sortError.value === null);
const title = computed(() => (props.mode === 'edit' ? `Edit “${props.preset?.name ?? ''}”` : `Duplicate “${props.preset?.name ?? ''}”`));

watch(
  () => [props.open, props.preset, props.mode] as const,
  ([open, preset, mode]) => {
    if (!open || preset === null) {
      return;
    }
    errors.value = [];
    if (mode === 'edit') {
      name.value = preset.name;
      handle.value = preset.handle;
      sortOrder.value = String(preset.sortOrder);
    } else {
      name.value = `${preset.name} (copy)`;
      handle.value = freeHandle(`${preset.handle}-copy`, taken.value);
      sortOrder.value = '';
    }
  },
  { immediate: true },
);

/**
 * @pre none.
 * @post When valid, saves the meta (edit) or the copy (duplicate) and closes on success; a version
 *       conflict closes with a notice (the list was reloaded); other errors show in the form.
 */
async function submit(): Promise<void> {
  const preset = props.preset;
  if (!valid.value || preset === null || listing.busy) {
    return;
  }
  if (props.mode === 'duplicate') {
    const result = await listing.duplicate(preset, { name: name.value, handle: handle.value });
    if (result.ok) {
      emit('close');
    } else {
      errors.value = result.errors;
    }
    return;
  }
  const result = await listing.updateMeta(preset, {
    name: name.value,
    handle: handle.value,
    sortOrder: sortOrder.value.trim() === '' ? undefined : Number(sortOrder.value.trim()),
  });
  if (result.ok) {
    emit('close');
  } else if (result.errors.some((error) => error.code === ErrorCode.versionConflict)) {
    listing.say({ kind: 'warning', text: `“${preset.name}” was changed elsewhere; the list now shows its current state. Try again.` });
    emit('close');
  } else {
    errors.value = result.errors;
  }
}
</script>

<template>
  <ModalDialog :open="open" :title="title" :busy="listing.busy" @close="emit('close')">
    <form v-if="preset !== null" :id="`fl-pl-details-${id}`" novalidate data-fl-details-form @submit.prevent="submit">
      <ul v-if="fieldErrors.other.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
        <li v-for="(message, i) in fieldErrors.other" :key="i">{{ message }}</li>
      </ul>
      <div class="fl-pl-field">
        <label class="fl-pl-label" :for="`fl-pl-details-name-${id}`">Name</label>
        <input :id="`fl-pl-details-name-${id}`" v-model="name" class="fl-pl-input" type="text" maxlength="255" data-autofocus :aria-invalid="nameError !== null" data-field="name" />
        <p v-if="nameError !== null" class="fl-pl-error">{{ nameError }}</p>
        <p v-for="(message, i) in fieldErrors.name" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
      <div class="fl-pl-field">
        <label class="fl-pl-label" :for="`fl-pl-details-handle-${id}`">Handle</label>
        <input
          :id="`fl-pl-details-handle-${id}`"
          v-model="handle"
          class="fl-pl-input fl-pl-input--code"
          type="text"
          maxlength="64"
          spellcheck="false"
          autocapitalize="off"
          :aria-invalid="handleError !== null || fieldErrors.handle.length > 0"
          data-field="handle"
        />
        <p :class="handleError !== null ? 'fl-pl-error' : 'fl-pl-hint'">{{ handleError ?? 'Lower-case letters, digits and hyphens; unique within this component.' }}</p>
        <p v-for="(message, i) in fieldErrors.handle" :key="i" class="fl-pl-error">{{ message }}</p>
      </div>
      <template v-if="mode === 'edit'">
        <div class="fl-pl-field">
          <label class="fl-pl-label" :for="`fl-pl-details-sort-${id}`">Sort order</label>
          <input :id="`fl-pl-details-sort-${id}`" v-model="sortOrder" class="fl-pl-input fl-pl-details__sort" type="text" inputmode="numeric" :aria-invalid="sortError !== null" data-field="sortOrder" />
          <p v-if="sortError !== null" class="fl-pl-error">{{ sortError }}</p>
          <p v-for="(message, i) in fieldErrors.sortOrder" :key="i" class="fl-pl-error">{{ message }}</p>
        </div>
        <dl class="fl-pl-details__facts">
          <dt>Variant</dt>
          <dd>{{ variantLabel(manifest, preset.variant) }}</dd>
          <dt>Source</dt>
          <dd>{{ preset.source }}<template v-if="preset.modified"> (modified since installed)</template></dd>
          <dt>UID</dt>
          <dd><code class="fl-pl-code">{{ preset.uid }}</code></dd>
        </dl>
      </template>
    </form>
    <template #footer>
      <button type="button" class="fl-pl-btn" :disabled="listing.busy" @click="emit('close')">Cancel</button>
      <button type="submit" class="fl-pl-btn fl-pl-btn--primary" :form="`fl-pl-details-${id}`" :disabled="listing.busy || !valid" data-action="save-details">
        {{ mode === 'edit' ? 'Save' : 'Duplicate' }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.fl-pl-details__sort {
  max-width: 8rem;
}

.fl-pl-details__facts {
  display: grid;
  grid-template-columns: auto 1fr;
  gap: 0.25rem 0.75rem;
  margin: 0;
  font-size: 0.75rem;
}

.fl-pl-details__facts dt {
  color: var(--fl-ed-fg-muted);
}

.fl-pl-details__facts dd {
  margin: 0;
  overflow-wrap: anywhere;
}
</style>
