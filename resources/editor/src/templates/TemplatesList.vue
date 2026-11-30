<script setup lang="ts">
import { computed, ref } from 'vue';
import ModalDialog from '../presets/ui/ModalDialog.vue';
import PresetThumb from '../presets/ui/PresetThumb.vue';
import { counts } from './document';
import { useTemplatesStore } from './store';
import type { StoredTemplate } from './types';

/**
 * The page templates (docs/specs/PAGE-TEMPLATES.md §4.3): each a card with its page's miniature, its name and what it
 * holds, opening its page; New template; and Delete, confirmed in a dialog and sent at the template's version. Read-only,
 * the cards open and nothing else shows.
 */
const store = useTemplatesStore();
const urls = computed(() => store.boot!.urls);
const deleting = ref<StoredTemplate | null>(null);
const busy = ref(false);

/**
 * @pre none.
 * @post Returns what template holds, «2 Sections, 3 blocks».
 */
function holds(template: StoredTemplate): string {
  const { sections, modules } = counts(template);
  return `${sections} Section${sections === 1 ? '' : 's'}, ${modules} block${modules === 1 ? '' : 's'}`;
}

/**
 * @pre deleting names a template.
 * @post It is deleted and the dialog closes; on a refusal the dialog stays with the reason.
 */
async function confirmDelete(): Promise<void> {
  const template = deleting.value;
  if (template === null) {
    return;
  }
  busy.value = true;
  const done = await store.remove(template);
  busy.value = false;
  if (done) {
    deleting.value = null;
  }
}
</script>

<template>
  <div class="fl-tl" data-fl-templates-list>
    <div class="fl-tl__bar">
      <p class="fl-pl-hint">A page template is a page made of Sections and their blocks, each on a preset, so you can see presets together.</p>
      <a v-if="store.canEdit" class="fl-pl-btn fl-pl-btn--primary" :href="`${urls.templates}/new`" data-action="new-template">New template</a>
    </div>
    <p v-if="store.templates.length === 0" class="fl-tl__empty" data-fl-templates-empty>No page templates yet.</p>
    <ul v-else class="fl-tl__grid">
      <li v-for="template in store.templates" :key="template.uid" class="fl-tl__card" :data-template="template.handle">
        <a class="fl-tl__thumb" :href="`${urls.templates}/${template.uid}`" tabindex="-1" aria-hidden="true">
          <PresetThumb :src="`${urls.templates}/${template.uid}/preview`" :label="template.name" />
        </a>
        <div class="fl-tl__meta">
          <a class="fl-tl__name" :href="`${urls.templates}/${template.uid}`">{{ template.name }}</a>
          <span class="fl-pl-hint">{{ holds(template) }}</span>
        </div>
        <button v-if="store.canEdit" type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-action="delete" :aria-label="`Delete ${template.name}`" @click="deleting = template">
          Delete
        </button>
      </li>
    </ul>

    <ModalDialog :open="deleting !== null" :title="`Delete “${deleting?.name ?? ''}”`" role="alertdialog" :busy="busy" @close="deleting = null">
      <p>The template is removed from every environment the next time Project Config is applied there. Its presets stay.</p>
      <ul v-if="store.errors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert">
        <li v-for="(error, i) in store.errors" :key="i">{{ error.message }}</li>
      </ul>
      <template #footer>
        <button type="button" class="fl-pl-btn" :disabled="busy" data-autofocus @click="deleting = null">Cancel</button>
        <button type="button" class="fl-pl-btn fl-pl-btn--danger" :disabled="busy" data-action="confirm-delete" @click="confirmDelete()">{{ busy ? 'Deleting…' : 'Delete' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>

<style scoped>
.fl-tl {
  display: flex;
  flex-direction: column;
  gap: 1rem;
}

.fl-tl__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
}

.fl-tl__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr));
  gap: 1rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-tl__card {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding: 0.5rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow-raised);
}

.fl-tl__thumb {
  display: block;
  overflow: hidden;
  border-radius: var(--fl-ed-radius-sm);
  box-shadow: var(--fl-ed-shadow-page);
}

.fl-tl__meta {
  display: flex;
  flex-direction: column;
  gap: 0.125rem;
}

.fl-tl__name {
  color: var(--fl-ed-fg);
  font-weight: 600;
  text-decoration: none;
}

.fl-tl__name:hover {
  color: var(--fl-ed-accent);
  text-decoration: underline;
}

.fl-tl__card > [data-action='delete'] {
  align-self: flex-start;
}
</style>
