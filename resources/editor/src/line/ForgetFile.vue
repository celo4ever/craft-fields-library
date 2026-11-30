<script setup lang="ts">
import { computed, nextTick, ref, useId } from 'vue';
import '../presets/ui/controls.css';
import { navigation } from '../presets/navigation';
import { useListing } from '../presets/state';

/**
 * «Remove from Imports» on the page of a Figma file no component is imported from any more (docs/figma/ASSEMBLY-LINE.md
 * §7), an admin's: after a confirmation on the page, the file's items leave the import line with their problems and
 * history, and the page goes back to the imports. The Figma file is not touched; a refusal stays on the page, in its
 * notice. The focus moves to the confirmation's Cancel when it opens and back to the button when it closes (§9.24);
 * Escape cancels; while the request runs both answers are aria-disabled.
 */
const props = defineProps<{ fileKey: string; items: number }>();

const listing = useListing();
const id = useId();
const confirming = ref(false);
const busy = ref(false);
const opener = ref<HTMLButtonElement | null>(null);
const cancel = ref<HTMLButtonElement | null>(null);
const text = computed(() =>
  props.items === 1
    ? 'Its 1 item leaves the import line, with its problems and history. The Figma file is not touched.'
    : `Its ${props.items} items leave the import line, with their problems and history. The Figma file is not touched.`,
);

/**
 * @pre none.
 * @post The confirmation shows, its Cancel focused.
 */
async function open(): Promise<void> {
  confirming.value = true;
  await nextTick();
  cancel.value?.focus();
}

/**
 * @pre none.
 * @post Unless the request runs, the confirmation is gone and the button focused.
 */
async function close(): Promise<void> {
  if (busy.value) {
    return;
  }
  confirming.value = false;
  await nextTick();
  opener.value?.focus();
}

/**
 * @pre the confirmation is shown.
 * @post The file is off the line and the page is the imports index, or the notice says why it is not and the button
 *       has the focus again.
 */
async function forget(): Promise<void> {
  if (busy.value) {
    return;
  }
  busy.value = true;
  const ok = await listing.forgetFile(props.fileKey);
  busy.value = false;
  if (ok) {
    navigation.assign(listing.boot.urls.imports);
  } else {
    await close();
  }
}
</script>

<template>
  <button v-if="!confirming" ref="opener" type="button" class="fl-pl-btn" data-action="forget" @click="open">Remove from Imports</button>
  <div
    v-else
    class="fl-ln-forget"
    role="group"
    aria-label="Remove from Imports"
    :aria-describedby="`fl-ln-forget-${id}`"
    data-fl-forget-confirm
    @keydown.esc.prevent="close"
  >
    <p :id="`fl-ln-forget-${id}`" class="fl-ln-forget__text">{{ text }}</p>
    <button
      type="button"
      class="fl-pl-btn fl-pl-btn--danger"
      :aria-disabled="busy ? 'true' : undefined"
      :aria-busy="busy ? 'true' : undefined"
      :aria-describedby="`fl-ln-forget-${id}`"
      data-action="forget-confirm"
      @click="forget"
    >
      {{ busy ? 'Removing…' : 'Remove' }}
    </button>
    <button ref="cancel" type="button" class="fl-pl-btn" :aria-disabled="busy ? 'true' : undefined" data-action="forget-cancel" @click="close">Cancel</button>
  </div>
</template>

<style scoped>
.fl-ln-forget {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
  max-width: 32rem;
}

.fl-ln-forget__text {
  flex: 1 1 100%;
  margin: 0;
  font-size: 0.8125rem;
}
</style>
