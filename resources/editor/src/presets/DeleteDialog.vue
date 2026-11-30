<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import './ui/controls.css';
import ModalDialog from './ui/ModalDialog.vue';
import UsageList from './UsageList.vue';
import { useListing } from './state';
import { deleteBlockedText } from './usage';
import { ErrorCode, type ApiMessage, type Usage } from '../types/api';
import type { Preset } from '../types/preset';

/**
 * Delete a preset (N4, owner decision §0.1.4). Opening it loads the preset's users (API5). While content
 * other than revisions (a value that chose it, or, for its component's default, a value with no preset of
 * its own), or another preset (through a ref, refs, or its component's default style), uses it, the delete
 * is blocked and the users are listed with links, with what to do first (deleteBlockedText()). Otherwise
 * it asks for confirmation (revisions that use it are listed and kept). The server checks again: a 409
 * 'in_use' shows its usage, a 409 'version_conflict' reloads the list.
 */
const props = defineProps<{ open: boolean; preset: Preset | null }>();
const emit = defineEmits<{ close: [] }>();

const listing = useListing();
const loading = ref(false);
const usage = shallowRef<Usage | null>(null);
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);
let request = 0;

const blocking = computed(
  () => usage.value !== null && (usage.value.presets.length > 0 || (usage.value.templates ?? []).length > 0 || usage.value.content.some((item) => item.type !== 'revision')),
);
const revisions = computed(() => usage.value?.content.filter((item) => item.type === 'revision').length ?? 0);
const blockedText = computed(() => (usage.value === null ? '' : deleteBlockedText(usage.value, props.preset?.component)));

watch(
  () => [props.open, props.preset] as const,
  async ([open, preset]) => {
    usage.value = null;
    errors.value = [];
    if (!open || preset === null) {
      return;
    }
    const mine = ++request;
    loading.value = true;
    const result = await listing.usage(preset);
    if (mine !== request) {
      return;
    }
    loading.value = false;
    if (result.ok) {
      usage.value = result.data;
    } else {
      errors.value = result.errors;
    }
  },
  { immediate: true },
);

/**
 * @pre the preset is not blocked by its usage.
 * @post Deletes it and closes; a refusal shows its usage or errors; a version conflict closes with a notice.
 */
async function confirm(): Promise<void> {
  const preset = props.preset;
  if (preset === null || blocking.value || listing.busy) {
    return;
  }
  const outcome = await listing.remove(preset);
  if (outcome.kind === 'deleted') {
    emit('close');
  } else if (outcome.kind === 'in_use') {
    usage.value = outcome.usage;
    errors.value = outcome.errors;
  } else if (outcome.errors.some((error) => error.code === ErrorCode.versionConflict || error.code === ErrorCode.notFound)) {
    listing.say({ kind: 'warning', text: `“${preset.name}” was changed or removed elsewhere; the list now shows the current presets.` });
    emit('close');
  } else {
    errors.value = outcome.errors;
  }
}
</script>

<template>
  <ModalDialog :open="open" :title="`Delete “${preset?.name ?? ''}”`" role="alertdialog" :wide="blocking" :busy="listing.busy" @close="emit('close')">
    <p v-if="loading" role="status">Checking where this preset is used…</p>
    <template v-else>
      <ul v-if="errors.length > 0 && !blocking" class="fl-pl-messages fl-pl-messages--error" role="alert">
        <li v-for="(error, i) in errors" :key="i">{{ error.message }}</li>
      </ul>
      <template v-if="usage !== null && blocking">
        <p class="fl-pl-messages fl-pl-messages--warning" role="alert" data-fl-delete-blocked>{{ blockedText }}</p>
        <UsageList :usage="usage" :urls="listing.boot.urls" :component="preset?.component" :imports="listing.imports" />
      </template>
      <template v-else-if="usage !== null">
        <p>“{{ preset?.name }}” will be removed from every environment the next time Project Config is applied there. This cannot be undone.</p>
        <p v-if="revisions > 0" class="fl-pl-hint">{{ revisions }} revision{{ revisions === 1 ? '' : 's' }} still name it; they are kept and fall back to the default preset if restored.</p>
        <UsageList v-if="revisions > 0" :usage="usage" :urls="listing.boot.urls" :imports="listing.imports" />
      </template>
    </template>
    <template #footer>
      <button type="button" class="fl-pl-btn" :disabled="listing.busy" data-autofocus @click="emit('close')">{{ blocking ? 'Close' : 'Cancel' }}</button>
      <button
        v-if="!blocking"
        type="button"
        class="fl-pl-btn fl-pl-btn--danger"
        :disabled="listing.busy || loading || usage === null"
        data-action="confirm-delete"
        @click="confirm"
      >
        {{ listing.busy ? 'Deleting…' : 'Delete' }}
      </button>
    </template>
  </ModalDialog>
</template>
