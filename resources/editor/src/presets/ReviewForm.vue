<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import './ui/controls.css';
import type { ApiMessage, ReviewStatus } from '../types/api';
import type { ReviewRow } from './types';

/**
 * The review flag of one preset (§7.4, N7, E112): the current state, a note, and the actions — mark for
 * review (status open), resolve, or update the note of an open review. It never calls the API itself: it
 * emits `submit` with the status and note, so the listing and the editor wire it to their own client.
 * Review works while read-only (it is DB-only), so nothing here depends on canEdit.
 */
const props = withDefaults(defineProps<{ review: ReviewRow | null; busy?: boolean; errors?: ReadonlyArray<ApiMessage> }>(), {
  busy: false,
  errors: () => [],
});

const emit = defineEmits<{ submit: [update: { status: ReviewStatus; note: string | null }] }>();

const noteId = `fl-pl-review-note-${useId()}`;
const note = ref(props.review?.note ?? '');
watch(
  () => props.review,
  (review) => {
    note.value = review?.note ?? '';
  },
);

const isOpen = computed(() => props.review?.status === 'open');

/**
 * @pre none.
 * @post Returns the state sentence: no review, or the status with who set it and when.
 */
const stateText = computed(() => {
  const review = props.review;
  if (review === null) {
    return 'Not marked for review.';
  }
  const who = review.userName ? ` by ${review.userName}` : '';
  const when = review.dateUpdated ? ` on ${new Date(review.dateUpdated).toLocaleString()}` : '';
  return review.status === 'open' ? `Marked for review${who}${when}.` : `Review resolved${who}${when}.`;
});

/**
 * @pre none.
 * @post Emits submit with status and the trimmed note (null when blank).
 */
function send(status: ReviewStatus): void {
  const trimmed = note.value.trim();
  emit('submit', { status, note: trimmed === '' ? null : trimmed });
}
</script>

<template>
  <div class="fl-pl-review" data-fl-review-form>
    <p class="fl-pl-review__state" :data-status="review?.status ?? 'none'">
      <span v-if="review !== null" class="fl-pl-badge" :class="isOpen ? 'fl-pl-badge--open' : 'fl-pl-badge--resolved'">{{ isOpen ? 'Open' : 'Resolved' }}</span>
      {{ stateText }}
    </p>
    <ul v-if="errors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
      <li v-for="(error, i) in errors" :key="i">{{ error.message }}</li>
    </ul>
    <div class="fl-pl-field">
      <label class="fl-pl-label" :for="noteId">Note</label>
      <textarea :id="noteId" v-model="note" class="fl-pl-textarea" rows="4" maxlength="5000" :disabled="busy" placeholder="What needs a look, or how it was fixed" data-field="note" />
    </div>
    <div class="fl-pl-review__actions">
      <template v-if="isOpen">
        <button type="button" class="fl-pl-btn fl-pl-btn--primary" :disabled="busy" data-action="resolve-review" @click="send('resolved')">Resolve</button>
        <button type="button" class="fl-pl-btn" :disabled="busy" data-action="update-review" @click="send('open')">Save note</button>
      </template>
      <button v-else type="button" class="fl-pl-btn fl-pl-btn--primary" :disabled="busy" data-action="open-review" @click="send('open')">Mark for review</button>
    </div>
  </div>
</template>

<style scoped>
.fl-pl-review__state {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  margin: 0 0 0.875rem;
  font-size: 0.8125rem;
}

.fl-pl-review__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}
</style>
