<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import ReviewForm from './ReviewForm.vue';
import ModalDialog from './ui/ModalDialog.vue';
import { reviewOf } from './listing';
import { useListing } from './state';
import type { ApiMessage, ReviewStatus } from '../types/api';
import type { Preset } from '../types/preset';

/**
 * The review flag of a preset from the listing (§7.4, N7): the shared review form in a dialog. Allowed
 * while read-only. Closes after a successful change; the listing's badges and counts follow.
 */
const props = defineProps<{ open: boolean; preset: Preset | null }>();
const emit = defineEmits<{ close: [] }>();

const listing = useListing();
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);
const review = computed(() => (props.preset === null ? null : reviewOf(listing.reviews, props.preset.uid)));

watch(
  () => props.open,
  () => {
    errors.value = [];
  },
);

/**
 * @pre update comes from the form.
 * @post Stores the review; closes on success with a notice, else shows the errors.
 */
async function submit(update: { status: ReviewStatus; note: string | null }): Promise<void> {
  const preset = props.preset;
  if (preset === null) {
    return;
  }
  const result = await listing.setReview(preset, update.status, update.note);
  if (result.ok) {
    listing.say({ kind: 'success', text: update.status === 'open' ? `“${preset.name}” is marked for review.` : `The review of “${preset.name}” is resolved.` });
    emit('close');
  } else {
    errors.value = result.errors;
  }
}
</script>

<template>
  <ModalDialog :open="open" :title="`Review “${preset?.name ?? ''}”`" :busy="listing.busy" @close="emit('close')">
    <ReviewForm :review="review" :busy="listing.busy" :errors="errors" @submit="submit" />
  </ModalDialog>
</template>
