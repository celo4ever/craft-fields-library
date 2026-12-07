<script setup lang="ts">
import { computed, shallowRef, watch } from 'vue';
import './ui/controls.css';
import ModalDialog from './ui/ModalDialog.vue';
import UsageList from './UsageList.vue';
import { useListing } from './state';
import type { ListingComponent } from './types';
import type { ApiMessage, Usage } from '../types/api';

/**
 * Remove imports from a Figma file's page (docs/figma/ASSEMBLY-LINE.md §7): one imported component, or every component
 * imported from the file (fileKey set), as figma/remove does. It says what goes and that it cannot be undone; the
 * server asks for the password (an elevated session) before it removes anything. While content or presets use one
 * of them, nothing is removed and each one in use is listed with its users, with what to do first. On success it
 * emits `removed`, and the page reloads.
 */
const props = defineProps<{ open: boolean; components: ReadonlyArray<ListingComponent>; fileKey: string | null; fileName: string }>();
const emit = defineEmits<{ close: []; removed: [handles: ReadonlyArray<string>] }>();

const listing = useListing();
const usages = shallowRef<Readonly<Record<string, Usage | null>>>({});
const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);

const blocked = computed(() => props.components.filter((component) => component.handle in usages.value));
const title = computed(() =>
  props.fileKey === null ? `Remove “${props.components[0]?.name ?? ''}”` : `Remove the ${props.components.length} imports of “${props.fileName}”`,
);

watch(
  () => props.open,
  () => {
    usages.value = {};
    errors.value = [];
  },
);

/**
 * @pre the dialog is open with at least one component.
 * @post Removes them; a refusal lists the ones in use with their users, a cancelled password prompt leaves the
 *       dialog open, and another failure shows its errors.
 */
async function confirm(): Promise<void> {
  if (listing.busy || props.components.length === 0) {
    return;
  }
  const outcome = await listing.removeImports(props.fileKey === null ? { component: props.components[0]!.handle } : { fileKey: props.fileKey });
  if (outcome.kind === 'removed') {
    emit('removed', outcome.removed);
  } else if (outcome.kind === 'in_use') {
    usages.value = outcome.usages;
    errors.value = outcome.errors;
  } else if (outcome.kind === 'error') {
    errors.value = outcome.errors;
  }
}
</script>

<template>
  <ModalDialog :open="open" :title="title" role="alertdialog" :wide="blocked.length > 0" :busy="listing.busy" @close="emit('close')">
    <template v-if="blocked.length > 0">
      <p class="fl-pl-messages fl-pl-messages--warning" role="alert" data-fl-remove-blocked>
        Nothing was removed: {{ blocked.length === 1 ? 'this import is' : 'these imports are' }} still in use. Change what uses {{ blocked.length === 1 ? 'it' : 'them' }} to another component or preset first.
      </p>
      <section v-for="component in blocked" :key="component.handle" class="fl-pl-remove__blocked" :data-component="component.handle">
        <h3 class="fl-pl-remove__name">{{ component.name }}</h3>
        <UsageList v-if="usages[component.handle]" :usage="usages[component.handle]!" :urls="listing.boot.urls" :component="component.handle" :imports="listing.imports" />
        <ul v-else class="fl-pl-messages fl-pl-messages--error">
          <li v-for="(error, i) in errors.filter((e) => e.path === component.handle || e.path === '')" :key="i">{{ error.message }}</li>
        </ul>
      </section>
    </template>
    <template v-else>
      <ul v-if="errors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
        <li v-for="(error, i) in errors" :key="i">{{ error.message }}</li>
      </ul>
      <p>
        {{ fileKey === null ? 'Its' : 'Their' }} presets, sample images, entry type or global set and fields are removed from every environment the next
        time Project Config is applied there; {{ fileKey === null ? 'its' : 'their' }} package and import migration leave this site. The design stays in
        Figma, and you can import it again. This cannot be undone.
      </p>
      <ul v-if="fileKey !== null" class="fl-pl-remove__list" data-fl-remove-list>
        <li v-for="component in components" :key="component.handle">{{ component.name }}</li>
      </ul>
      <p class="fl-pl-hint">Craft asks for your password before anything is removed.</p>
    </template>
    <template #footer>
      <button type="button" class="fl-pl-btn" :disabled="listing.busy" data-autofocus @click="emit('close')">{{ blocked.length > 0 ? 'Close' : 'Cancel' }}</button>
      <button v-if="blocked.length === 0" type="button" class="fl-pl-btn fl-pl-btn--danger" :disabled="listing.busy" data-action="confirm-remove" @click="confirm">
        {{ listing.busy ? 'Removing…' : 'Remove' }}
      </button>
    </template>
  </ModalDialog>
</template>

<style scoped>
.fl-pl-remove__blocked {
  margin-block-start: 0.75rem;
}

.fl-pl-remove__name {
  margin: 0 0 0.25rem;
  font-size: 0.875rem;
  font-weight: 600;
}

.fl-pl-remove__list {
  margin: 0 0 0.75rem;
  padding-inline-start: 1.25rem;
}
</style>
