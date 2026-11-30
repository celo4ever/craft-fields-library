<script setup lang="ts">
import ComponentSkeleton from '../presets/ui/ComponentSkeleton.vue';
import ModalDialog from '../presets/ui/ModalDialog.vue';
import { skeletonFor } from '../presets/skeletons';
import type { ComponentChoice } from './types';

/**
 * Choosing a block for a Section (docs/specs/PAGE-TEMPLATES.md §4.3): every module a template composes from, each with the
 * sketch of its block, as a button. Choosing one emits its handle; the block starts on its default preset.
 */
defineProps<{ open: boolean; components: ReadonlyArray<ComponentChoice> }>();
const emit = defineEmits<{ close: []; choose: [handle: string] }>();
</script>

<template>
  <ModalDialog :open="open" title="Add a block" wide @close="emit('close')">
    <ul class="fl-tb">
      <li v-for="component in components" :key="component.handle">
        <button type="button" class="fl-tb__choice" :data-component="component.handle" @click="emit('choose', component.handle)">
          <ComponentSkeleton class="fl-tb__sketch" :skeleton="skeletonFor(component.icon, 'modules').skeleton" :name="component.name" />
          <span>{{ component.name }}</span>
        </button>
      </li>
    </ul>
    <template #footer>
      <button type="button" class="fl-pl-btn" data-autofocus @click="emit('close')">Cancel</button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.fl-tb {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr));
  gap: 0.75rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-tb__choice {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  gap: 0.375rem;
  width: 100%;
  padding: 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
  text-align: center;
  cursor: pointer;
}

.fl-tb__choice:hover {
  border-color: var(--fl-ed-accent);
}

.fl-tb__choice:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-tb__sketch {
  width: 100%;
  height: auto;
}
</style>
