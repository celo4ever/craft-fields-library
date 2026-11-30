<script setup lang="ts">
import { computed, ref, shallowRef } from 'vue';
import './ui/controls.css';
import EditorPresetDetails from './EditorPresetDetails.vue';
import ReviewForm from './ReviewForm.vue';
import PopoverButton from './ui/PopoverButton.vue';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import type { ApiMessage, ReviewStatus } from '../types/api';
import type { ReviewRow } from './types';

/**
 * The preset actions of the editor header's `actions` slot: "Details" (name, handle, default; E3, E60,
 * N12) and "Review" (mark for review, resolve, note; §7.4, N7, E112), each in a popover. The review state
 * comes from the bootstrap's `review` when the server sends it; otherwise it is fetched (`GET api/reviews`)
 * the first time the popover opens, so mounting the editor costs no request. Review stays available while
 * read-only, because it is DB-only. An imported preset is reviewed on the import line instead (the panel's Review
 * tab), so it has no Review here unless a preset review of it is open.
 */

const boot = useBootStore();
const editor = useEditorStore();

const bootReview = (boot.data as { review?: ReviewRow | null } | null)?.review;
const review = shallowRef<ReviewRow | null>(bootReview ?? null);
const known = ref(bootReview !== undefined);
const loading = ref(false);
const busy = ref(false);
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);
const saved = ref<string | null>(null);
const uid = computed(() => editor.preset?.uid ?? boot.preset?.uid ?? null);
const isOpen = computed(() => review.value?.status === 'open');
// An imported preset is reviewed on the import line, in the panel's Review tab (ASSEMBLY-LINE §9.27); its preset
// review stays here only while one is open, so it can still be resolved.
const presetReview = computed(() => boot.line === null || isOpen.value);

/**
 * @pre none.
 * @post On the first open, the preset's review is fetched; errors show in the form.
 */
async function load(): Promise<void> {
  saved.value = null;
  if (known.value || loading.value || uid.value === null) {
    return;
  }
  loading.value = true;
  const result = await boot.api().reviews(null);
  loading.value = false;
  if (!result.ok) {
    errors.value = result.errors;
    return;
  }
  const rows = Array.isArray(result.data) ? (result.data as ReviewRow[]) : [];
  review.value = rows.find((row) => row.presetUid === uid.value) ?? null;
  known.value = true;
  errors.value = [];
}

/**
 * @pre update comes from the review form.
 * @post The review is stored (`POST api/presets/<uid>/review`); the form shows the result or the errors.
 */
async function submit(update: { status: ReviewStatus; note: string | null }): Promise<void> {
  if (uid.value === null) {
    return;
  }
  busy.value = true;
  saved.value = null;
  const result = await boot.api().setReview(uid.value, update);
  busy.value = false;
  if (result.ok) {
    review.value = result.data as ReviewRow;
    known.value = true;
    errors.value = [];
    saved.value = update.status === 'open' ? 'Marked for review.' : 'Review resolved.';
  } else {
    errors.value = result.errors;
  }
}
</script>

<template>
  <div class="fl-pl-actions" role="group" aria-label="Preset">
    <PopoverButton label="Details" title="Name, handle and default" panel-label="Preset details">
      <EditorPresetDetails />
    </PopoverButton>
    <PopoverButton v-if="presetReview" label="Review" :title="isOpen ? 'Marked for review' : 'Review'" panel-label="Review" data-fl-review-button @open="load">
      <template #trigger>
        <span v-if="isOpen" class="fl-pl-actions__dot" aria-hidden="true" />
        <span>Review</span>
        <span v-if="isOpen" class="fl-pl-visually-hidden">(open)</span>
      </template>
      <p v-if="loading" class="fl-pl-hint" role="status">Loading…</p>
      <ReviewForm v-else :review="review" :busy="busy" :errors="errors" @submit="submit" />
      <p class="fl-pl-hint fl-pl-actions__status" role="status" aria-live="polite">{{ saved ?? '' }}</p>
    </PopoverButton>
  </div>
</template>

<style scoped>
.fl-pl-actions {
  display: flex;
  align-items: center;
  gap: 0.375rem;
}

.fl-pl-actions__dot {
  width: 0.5rem;
  height: 0.5rem;
  border-radius: 50%;
  background: var(--fl-ed-warning);
}

.fl-pl-actions__status:empty {
  display: none;
}

.fl-pl-actions__status {
  margin-top: 0.5rem;
}
</style>
