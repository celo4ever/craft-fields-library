<script setup lang="ts">
import { computed, ref, shallowRef, useId, watch } from 'vue';
import './ui/controls.css';
import BatchReportView from './BatchReportView.vue';
import ModalDialog from './ui/ModalDialog.vue';
import { useListing } from './state';
import type { ApiMessage, BatchReport } from '../types/api';

/**
 * Import presets (N5, P2 §8.5): paste or load a JSON payload (one preset, a list, or {presets: [...]}),
 * check it with a dry run, which shows the batch report and writes nothing, then apply it. Apply is
 * enabled only after a valid dry run of the same text, and its report replaces the dry run's.
 */
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();

const listing = useListing();
const id = useId();
const text = ref('');
const checkedText = ref<string | null>(null);
const report = shallowRef<BatchReport | null>(null);
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);
const parseError = ref<string | null>(null);
const applied = ref(false);

const canApply = computed(() => report.value !== null && report.value.dryRun && report.value.ok && checkedText.value === text.value && !applied.value);

watch(
  () => props.open,
  (open) => {
    if (open) {
      text.value = '';
      checkedText.value = null;
      report.value = null;
      errors.value = [];
      parseError.value = null;
      applied.value = false;
    }
  },
);

/**
 * @pre none.
 * @post Returns the parsed payload, or undefined with parseError set when the text is not JSON.
 */
function payload(): unknown {
  try {
    parseError.value = null;
    return JSON.parse(text.value) as unknown;
  } catch (error) {
    parseError.value = `The text is not valid JSON: ${error instanceof Error ? error.message : String(error)}`;
    return undefined;
  }
}

/**
 * @pre a change of the file input.
 * @post The chosen file's text replaces the textarea's.
 */
async function loadFile(event: Event): Promise<void> {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (file !== undefined) {
    text.value = await file.text();
  }
}

/**
 * @pre none.
 * @post Runs the import as a dry run (dryRun) or for real and shows its report; the report of a refused
 *       import comes from the error's data.
 */
async function run(dryRun: boolean): Promise<void> {
  const data = payload();
  if (data === undefined || listing.busy) {
    return;
  }
  const sent = text.value;
  const result = await listing.importPresets(data, dryRun);
  report.value = result.ok ? result.data : (result.data ?? null);
  errors.value = result.ok ? [] : result.errors.filter((error) => !error.path.startsWith('presets['));
  checkedText.value = dryRun ? sent : null;
  applied.value = !dryRun && result.ok;
}
</script>

<template>
  <ModalDialog :open="open" title="Import presets" wide :busy="listing.busy" @close="emit('close')">
    <div class="fl-pl-field">
      <label class="fl-pl-label" :for="`fl-pl-import-text-${id}`">Presets JSON</label>
      <textarea
        :id="`fl-pl-import-text-${id}`"
        v-model="text"
        class="fl-pl-textarea fl-pl-textarea--code"
        spellcheck="false"
        :disabled="listing.busy"
        :aria-invalid="parseError !== null"
        data-field="payload"
        placeholder='{"presets": [{"component": "hero", "variant": "default", "handle": "…", "name": "…", "settings": {…}}]}'
      />
      <p v-if="parseError !== null" class="fl-pl-error" role="alert">{{ parseError }}</p>
      <p class="fl-pl-hint">One preset, a list, or {"presets": [...]}. A preset with the uid, or the component and handle, of an existing one updates it.</p>
    </div>
    <div class="fl-pl-field">
      <label class="fl-pl-label" :for="`fl-pl-import-file-${id}`">Or load a file</label>
      <input :id="`fl-pl-import-file-${id}`" type="file" accept="application/json,.json" :disabled="listing.busy" data-field="file" @change="loadFile" />
    </div>
    <ul v-if="errors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
      <li v-for="(error, i) in errors" :key="i">{{ error.message }}</li>
    </ul>
    <p v-if="applied" class="fl-pl-messages fl-pl-messages--success" role="status">The import was applied.</p>
    <div aria-live="polite">
      <BatchReportView v-if="report !== null" :report="report" />
    </div>
    <template #footer>
      <button type="button" class="fl-pl-btn" :disabled="listing.busy" @click="emit('close')">{{ applied ? 'Close' : 'Cancel' }}</button>
      <button type="button" class="fl-pl-btn" :disabled="listing.busy || text.trim() === '' || applied" data-action="dry-run" @click="run(true)">Check</button>
      <button type="button" class="fl-pl-btn fl-pl-btn--primary" :disabled="listing.busy || !canApply" data-action="apply-import" @click="run(false)">Import</button>
    </template>
  </ModalDialog>
</template>
