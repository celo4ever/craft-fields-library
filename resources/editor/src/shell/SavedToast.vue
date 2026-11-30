<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { useEditorStore } from '../store/editor';

/** How long the toast stays, in ms (E84). */
const props = withDefaults(defineProps<{ duration?: number }>(), { duration: 2000 });

const editor = useEditorStore();
const visible = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;

watch(
  () => editor.status.savedAt,
  (savedAt) => {
    if (savedAt === null) {
      return;
    }
    visible.value = true;
    if (timer !== null) {
      clearTimeout(timer);
    }
    timer = setTimeout(() => {
      visible.value = false;
      timer = null;
    }, props.duration);
  },
);

onBeforeUnmount(() => {
  if (timer !== null) {
    clearTimeout(timer);
  }
});
</script>

<template>
  <div class="fl-ed-toast-region" role="status" aria-live="polite">
    <Transition name="fl-ed-toast">
      <p v-if="visible" class="fl-ed-toast" data-fl-toast>
        <span aria-hidden="true">✓</span>
        Saved
      </p>
    </Transition>
  </div>
</template>

<style scoped>
.fl-ed-toast-region {
  position: absolute;
  right: 1rem;
  bottom: 1rem;
  z-index: 20;
  pointer-events: none;
}

.fl-ed-toast {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  margin: 0;
  padding: 0.5rem 0.875rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-success-bg);
  color: var(--fl-ed-success);
  font-weight: 600;
  box-shadow: var(--fl-ed-shadow);
}

.fl-ed-toast-enter-active,
.fl-ed-toast-leave-active {
  transition:
    opacity 160ms ease,
    transform 160ms ease;
}

.fl-ed-toast-enter-from,
.fl-ed-toast-leave-to {
  opacity: 0;
  transform: translateY(0.375rem);
}

@media (prefers-reduced-motion: reduce) {
  .fl-ed-toast-enter-active,
  .fl-ed-toast-leave-active {
    transition: none;
  }
}
</style>
