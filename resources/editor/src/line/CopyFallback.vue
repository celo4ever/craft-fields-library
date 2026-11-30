<script setup lang="ts">
import { nextTick, onMounted, ref, useId } from 'vue';
import '../presets/ui/controls.css';

/**
 * The text a refused copy leaves to copy by hand: a read-only text box, focused and selected when it appears, with
 * what to press and a way to close it.
 */
defineProps<{ text: string; label: string }>();

const emit = defineEmits<{ close: [] }>();

const id = `fl-ln-copy-${useId()}`;
const box = ref<HTMLTextAreaElement | null>(null);
const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);

onMounted(async () => {
  await nextTick();
  box.value?.focus();
  box.value?.select();
});
</script>

<template>
  <div class="fl-ln-copy" data-fl-copy-fallback>
    <p class="fl-ln-copy__hint" :id="`${id}-hint`">The browser refused to copy. The text is selected below: copy it with {{ isMac ? '⌘C' : 'Ctrl+C' }}.</p>
    <label class="fl-pl-visually-hidden" :for="id">{{ label }}</label>
    <textarea :id="id" ref="box" class="fl-pl-textarea fl-pl-textarea--code fl-ln-copy__text" :value="text" rows="10" readonly :aria-describedby="`${id}-hint`" data-field="copy-text" />
    <button type="button" class="fl-pl-btn fl-pl-btn--small" data-action="close-copy" @click="emit('close')">Close</button>
  </div>
</template>

<style scoped>
.fl-ln-copy {
  display: grid;
  gap: 0.5rem;
  margin-top: 0.75rem;
}

.fl-ln-copy__hint {
  margin: 0;
  color: var(--fl-ed-warning);
  font-size: 0.8125rem;
}

.fl-ln-copy__text {
  font-size: 0.75rem;
}

.fl-ln-copy .fl-pl-btn {
  justify-self: start;
}
</style>
