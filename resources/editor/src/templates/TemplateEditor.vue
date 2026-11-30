<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { buildUrl } from '../api/http';
import { useEditorShortcuts } from '../commands/shortcuts';
import ActionMenu from '../presets/ui/ActionMenu.vue';
import ComponentSkeleton from '../presets/ui/ComponentSkeleton.vue';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import type { SelectMenuOption } from '../presets/ui/selectMenu';
import { skeletonFor } from '../presets/skeletons';
import { useBeforeUnload } from '../shell/useBeforeUnload';
import type { ApiMessage } from '../types/api';
import AddBlockDialog from './AddBlockDialog.vue';
import TemplatePreview from './TemplatePreview.vue';
import { addModule, addSection, body, moveModule, moveSection, removeModule, removeSection, setModulePreset, setSectionPreset } from './document';
import { useTemplatesStore } from './store';
import type { TemplateDraft } from './types';

/**
 * A template's page (docs/specs/PAGE-TEMPLATES.md §4.3). On the left, its name and handle and its outline: each Section on
 * its Section preset, holding its blocks, each a module on one of its presets, each row moved up and down (Alt+↑/↓) and
 * removed (Delete on its tools). On the right, its whole page previewed (§4.2), drawn again a moment after each change.
 * Undo, redo and save run from their buttons and ⌘Z, ⇧⌘Z and ⌘S; a page with unsaved changes asks before it is left.
 * Read-only, every control is disabled and nothing is sent.
 */
const store = useTemplatesStore();

/**
 * @pre none.
 * @post Returns the preset editor opening preset of component around this template's slot (docs/specs/PAGE-TEMPLATES.md
 *       §4.4); null while the template is unsaved or has unsaved changes, since the editor draws the stored template.
 */
function editHref(component: string, preset: string, slot: string): string | null {
  const uid = store.draft.uid;
  const base = store.boot?.urls.presets ?? null;
  return uid === null || base === null || store.dirty ? null : buildUrl(base, `${component}/${preset}`, { context: `template:${uid}`, slot });
}
const boot = computed(() => store.boot!);
const modules = computed(() => boot.value.components.modules);
const byHandle = computed(() => new Map(modules.value.map((component) => [component.handle, component])));
const adding = ref<number | null>(null);
const status = ref('');

// New page from template (docs/specs/PAGE-TEMPLATES.md §4.6): a page following the saved template, in a section of pages,
// opened in the entry editor; one button for one section, a menu of them for several.
const linked = computed(() => store.boot?.linked ?? []);
const linkedTotal = computed(() => Math.max(store.boot?.linkedTotal ?? 0, linked.value.length));
const pageSections = computed(() => (store.boot?.pages?.canLink === true && store.draft.uid !== null ? store.boot.pages.sections : []));
const creating = ref(false);

/**
 * @pre the template is saved.
 * @post A page following it is made in section (the only one when null) and opened, or the status says why not.
 */
async function newPage(section: number | null): Promise<void> {
  if (store.draft.uid === null || store.dirty) {
    return;
  }
  creating.value = true;
  const result = await store.api!.newPage(store.draft.uid, section);
  creating.value = false;
  if (result.ok) {
    window.location.assign(result.data.cpEditUrl);
    return;
  }
  status.value = result.errors.map((error) => error.message).join(' ') || 'The page could not be made.';
}
const html = ref<string | null>(null);
const previewErrors = ref<ReadonlyArray<ApiMessage>>([]);
const previewLoading = ref(false);
let timer: ReturnType<typeof setTimeout> | null = null;
let ticket = 0;

/**
 * @pre none.
 * @post Returns component's presets as menu options, by name.
 */
function options(component: string): SelectMenuOption[] {
  return (store.presets[component] ?? []).map((preset) => ({ value: preset.uid, label: preset.name }));
}

/**
 * @pre none.
 * @post Returns component's name, its handle when the site has no such module.
 */
function nameOf(component: string): string {
  return byHandle.value.get(component)?.name ?? component;
}

/**
 * @pre none.
 * @post Returns the sketch of component's block.
 */
function sketchOf(component: string) {
  return skeletonFor(byHandle.value.get(component)?.icon ?? component, 'modules').skeleton;
}

/**
 * @pre none.
 * @post Returns the uid a new Section or block of component starts on: its default preset, else its first.
 */
function startPreset(component: string, fallback: string | null): string | null {
  return fallback ?? store.presets[component]?.[0]?.uid ?? null;
}

/**
 * @pre id is a slot id the outline shows after the next render.
 * @post Its row's first enabled tool has the focus, so a moved row keeps it.
 */
async function focusRow(id: string): Promise<void> {
  await nextTick();
  document.querySelector<HTMLButtonElement>(`[data-slot="${id}"] > .fl-te__row [data-tool]:not(:disabled)`)?.focus();
}

/**
 * @pre none.
 * @post A new Section on the Section component's default preset is at the end of the draft.
 */
async function newSection(): Promise<void> {
  const section = boot.value.components.section;
  const preset = section === null ? null : startPreset(section.handle, section.defaultPreset);
  if (preset !== null) {
    store.run(addSection(store.draft, preset));
  }
}

/**
 * @pre adding names a Section of the draft.
 * @post A new block of component on its default preset ends that Section, and the dialog closes.
 */
async function chooseBlock(component: string): Promise<void> {
  const index = adding.value;
  adding.value = null;
  if (index === null) {
    return;
  }
  await store.loadPresets(component);
  const preset = startPreset(component, byHandle.value.get(component)?.defaultPreset ?? null);
  if (preset !== null) {
    store.run(addModule(store.draft, index, component, preset));
  }
}

/**
 * @pre none.
 * @post Moves the Section at s by delta and keeps the focus on it.
 */
function shiftSection(s: number, delta: number): void {
  const id = store.draft.sections[s]?.id;
  if (store.run(moveSection(store.draft, s, delta)) && id !== undefined) {
    void focusRow(id);
  }
}

/**
 * @pre none.
 * @post Moves block m of the Section at s by delta and keeps the focus on it.
 */
function shiftModule(s: number, m: number, delta: number): void {
  const id = store.draft.sections[s]?.modules[m]?.id;
  if (store.run(moveModule(store.draft, s, m, delta)) && id !== undefined) {
    void focusRow(id);
  }
}

/**
 * @pre event comes from inside a row.
 * @post Alt+↑/↓ moves the row; Delete on one of its tools removes it.
 */
function onRowKey(event: KeyboardEvent, move: (delta: number) => void, remove: () => void): void {
  if (event.altKey && (event.key === 'ArrowUp' || event.key === 'ArrowDown')) {
    event.preventDefault();
    event.stopPropagation();
    move(event.key === 'ArrowUp' ? -1 : 1);
  } else if (event.key === 'Delete' && (event.target as HTMLElement | null)?.hasAttribute('data-tool') === true) {
    event.preventDefault();
    event.stopPropagation();
    remove();
  }
}

/**
 * @pre none.
 * @post The preview draws the draft a moment after its last change; a newer draft's page wins over an older one's.
 */
function schedule(): void {
  if (timer !== null) {
    clearTimeout(timer);
  }
  timer = setTimeout(() => void refresh(), 300);
}

/**
 * @pre none.
 * @post html holds the draft's page, or previewErrors why it cannot be drawn.
 */
async function refresh(): Promise<void> {
  const mine = ++ticket;
  previewLoading.value = true;
  const draft: TemplateDraft = store.draft;
  const result = await store.api!.preview(body(draft));
  if (mine !== ticket) {
    return;
  }
  previewLoading.value = false;
  if (result.ok) {
    html.value = result.html;
    previewErrors.value = [];
  } else {
    previewErrors.value = result.errors;
  }
}

/**
 * @pre none.
 * @post Saves the draft and says how it went; a new template's page moves to its own address once saved.
 */
async function save(): Promise<void> {
  const wasNew = store.stored === null;
  const outcome = await store.save();
  status.value = {
    saved: 'Saved.',
    conflict: 'This template was changed elsewhere since this page loaded it. Reload the page to see it.',
    invalid: 'Not saved: fix what is listed below.',
    error: store.canEdit ? 'Not saved.' : '',
  }[outcome];
  const uid = store.stored?.uid;
  if (outcome === 'saved' && wasNew && uid !== undefined) {
    window.history.replaceState(null, '', `${boot.value.urls.templates}/${uid}`);
  }
}

watch(() => store.draft, schedule);
useEditorShortcuts({ save: () => void save(), undo: () => store.undo(), redo: () => store.redo() });
useBeforeUnload(() => store.dirty);
onMounted(() => {
  const components = new Set(store.draft.sections.flatMap((section) => section.modules.map((module) => module.component)));
  void store.loadPresets('section');
  components.forEach((component) => void store.loadPresets(component));
  void refresh();
});
onBeforeUnmount(() => {
  if (timer !== null) {
    clearTimeout(timer);
  }
});
</script>

<template>
  <div class="fl-te" data-fl-template-editor>
    <div class="fl-te__side">
      <div class="fl-te__identity">
        <div class="fl-pl-field">
          <label class="fl-pl-label" for="fl-te-name">Name</label>
          <input id="fl-te-name" class="fl-pl-input" type="text" :value="store.draft.name" :disabled="!store.canEdit" @input="store.setName(($event.target as HTMLInputElement).value)" />
        </div>
        <div class="fl-pl-field">
          <label class="fl-pl-label" for="fl-te-handle">Handle</label>
          <input id="fl-te-handle" class="fl-pl-input fl-pl-input--code" type="text" :value="store.draft.handle" :disabled="!store.canEdit" @input="store.setHandle(($event.target as HTMLInputElement).value)" />
        </div>
      </div>
      <div v-if="store.canEdit" class="fl-te__actions" role="toolbar" aria-label="Template">
        <button type="button" class="fl-pl-btn fl-pl-btn--small" data-action="undo" aria-keyshortcuts="Meta+Z Control+Z" :disabled="!store.canUndo" @click="store.undo()">Undo</button>
        <button type="button" class="fl-pl-btn fl-pl-btn--small" data-action="redo" aria-keyshortcuts="Meta+Shift+Z Control+Shift+Z" :disabled="!store.canRedo" @click="store.redo()">Redo</button>
        <button type="button" class="fl-pl-btn fl-pl-btn--primary fl-pl-btn--small" data-action="save" aria-keyshortcuts="Meta+S Control+S" :data-dirty="store.dirty ? '' : null" :disabled="store.saving || !store.dirty" @click="save()">
          {{ store.saving ? 'Saving…' : 'Save' }}
        </button>
      </div>
      <p v-if="linked.length > 0" class="fl-pl-hint fl-te__linked" data-fl-linked>
        Followed by {{ linkedTotal === 1 ? '1 page' : `${linkedTotal} pages` }}:
        <template v-for="(page, i) in linked" :key="i"><a v-if="page.cpEditUrl" :href="page.cpEditUrl">{{ page.title }}</a><span v-else>{{ page.title }}</span>{{ i < linked.length - 1 ? ', ' : linkedTotal > linked.length ? `, and ${linkedTotal - linked.length} more.` : '.' }}</template>
        A Section or block you add appears in them, empty, and one you move moves.
      </p>
      <div v-if="pageSections.length > 0" class="fl-te__pages" data-fl-new-page>
        <button v-if="pageSections.length === 1" type="button" class="fl-pl-btn fl-pl-btn--small" data-action="new-page" :disabled="store.dirty || creating" :title="store.dirty ? 'Save the template first' : undefined" @click="newPage(null)">
          {{ creating ? 'Making the page…' : 'New page from template' }}
        </button>
        <ActionMenu
          v-else
          :items="pageSections.map((section) => ({ key: String(section.id), label: `In ${section.name}`, disabled: store.dirty || creating }))"
          label="Make a page that follows this template"
          text="New page from template"
          @select="(key: string) => newPage(Number(key))"
        />
      </div>
      <p class="fl-pl-hint fl-te__status" role="status" aria-live="polite">{{ status }}</p>
      <ul v-if="store.errors.length > 0" class="fl-pl-messages fl-pl-messages--error" role="alert" data-fl-save-errors>
        <li v-for="(error, i) in store.errors" :key="i">{{ error.message }}</li>
      </ul>

      <ol class="fl-te__sections" aria-label="Sections">
        <li v-for="(section, s) in store.draft.sections" :key="section.id" class="fl-te__section" :data-slot="section.id" @keydown="onRowKey($event, (d) => shiftSection(s, d), () => store.run(removeSection(store.draft, s)))">
          <div class="fl-te__row">
            <span class="fl-te__kind" :id="`fl-te-s-${section.id}`">Section {{ s + 1 }}</span>
            <SelectMenu
              class="fl-te__preset"
              compact
              :model-value="section.preset"
              :options="options('section')"
              :labelledby="`fl-te-s-${section.id}`"
              :disabled="!store.canEdit"
              @update:model-value="(uid) => uid !== null && store.run(setSectionPreset(store.draft, s, uid))"
            />
            <a
              class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small fl-te__edit"
              :href="editHref('section', section.preset, section.id) ?? undefined"
              :aria-disabled="editHref('section', section.preset, section.id) === null ? 'true' : undefined"
              :title="editHref('section', section.preset, section.id) === null ? 'Save the template to edit its presets in it' : undefined"
              :aria-label="`Edit preset: Section ${s + 1}, in this template`"
              data-action="edit-preset"
              >Edit preset</a
            >
            <div v-if="store.canEdit" class="fl-te__tools" role="toolbar" :aria-label="`Section ${s + 1}`">
              <button type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-tool="up" aria-keyshortcuts="Alt+ArrowUp" :aria-label="`Move Section ${s + 1} up`" :disabled="s === 0" @click="shiftSection(s, -1)">↑</button>
              <button type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-tool="down" aria-keyshortcuts="Alt+ArrowDown" :aria-label="`Move Section ${s + 1} down`" :disabled="s === store.draft.sections.length - 1" @click="shiftSection(s, 1)">↓</button>
              <button type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-tool="remove" aria-keyshortcuts="Delete" :aria-label="`Remove Section ${s + 1}`" @click="store.run(removeSection(store.draft, s))">✕</button>
            </div>
          </div>
          <ol v-if="section.modules.length > 0" class="fl-te__modules" :aria-label="`Section ${s + 1}'s blocks`">
            <li
              v-for="(module, m) in section.modules"
              :key="module.id"
              class="fl-te__module"
              :data-slot="module.id"
              :data-component="module.component"
              @keydown="onRowKey($event, (d) => shiftModule(s, m, d), () => store.run(removeModule(store.draft, s, m)))"
            >
              <div class="fl-te__row">
                <ComponentSkeleton class="fl-te__sketch" :skeleton="sketchOf(module.component)" :name="nameOf(module.component)" />
                <span class="fl-te__kind" :id="`fl-te-m-${module.id}`">{{ nameOf(module.component) }}</span>
                <SelectMenu
                  class="fl-te__preset"
                  compact
                  :model-value="module.preset"
                  :options="options(module.component)"
                  :labelledby="`fl-te-m-${module.id}`"
                  :disabled="!store.canEdit"
                  @update:model-value="(uid) => uid !== null && store.run(setModulePreset(store.draft, s, m, uid))"
                />
                <a
                  class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small fl-te__edit"
                  :href="editHref(module.component, module.preset, module.id) ?? undefined"
                  :aria-disabled="editHref(module.component, module.preset, module.id) === null ? 'true' : undefined"
                  :title="editHref(module.component, module.preset, module.id) === null ? 'Save the template to edit its presets in it' : undefined"
                  :aria-label="`Edit preset: ${nameOf(module.component)}, block ${m + 1}, in this template`"
                  data-action="edit-preset"
                  >Edit preset</a
                >
                <div v-if="store.canEdit" class="fl-te__tools" role="toolbar" :aria-label="`${nameOf(module.component)}, block ${m + 1}`">
                  <button type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-tool="up" aria-keyshortcuts="Alt+ArrowUp" :aria-label="`Move ${nameOf(module.component)} up`" :disabled="m === 0" @click="shiftModule(s, m, -1)">↑</button>
                  <button type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-tool="down" aria-keyshortcuts="Alt+ArrowDown" :aria-label="`Move ${nameOf(module.component)} down`" :disabled="m === section.modules.length - 1" @click="shiftModule(s, m, 1)">↓</button>
                  <button type="button" class="fl-pl-btn fl-pl-btn--quiet fl-pl-btn--small" data-tool="remove" aria-keyshortcuts="Delete" :aria-label="`Remove ${nameOf(module.component)}`" @click="store.run(removeModule(store.draft, s, m))">✕</button>
                </div>
              </div>
            </li>
          </ol>
          <button v-if="store.canEdit" type="button" class="fl-pl-btn fl-pl-btn--small fl-te__add" data-action="add-block" @click="adding = s">Add a block</button>
        </li>
      </ol>
      <p v-if="store.draft.sections.length === 0" class="fl-pl-hint" data-fl-template-empty>No Sections yet. Add one, then add its blocks.</p>
      <button v-if="store.canEdit" type="button" class="fl-pl-btn" data-action="add-section" @click="newSection()">Add a Section</button>
    </div>

    <TemplatePreview class="fl-te__preview" :html="html" :errors="previewErrors" :loading="previewLoading" />
    <AddBlockDialog :open="adding !== null" :components="modules" @close="adding = null" @choose="chooseBlock" />
  </div>
</template>

<style scoped>
.fl-te {
  display: grid;
  grid-template-columns: minmax(20rem, 26rem) minmax(0, 1fr);
  gap: 1.5rem;
  align-items: start;
}

.fl-te__side {
  display: flex;
  flex-direction: column;
  gap: 0.75rem;
}

.fl-te__identity {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
}

.fl-te__actions {
  display: flex;
  gap: 0.375rem;
}

.fl-te__status:empty {
  display: none;
}

.fl-te__sections,
.fl-te__modules {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-te__section {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding: 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
}

.fl-te__module {
  padding: 0.375rem 0.5rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
}

.fl-te__row {
  display: flex;
  align-items: center;
  gap: 0.5rem;
  min-width: 0;
}

.fl-te__kind {
  flex: none;
  font-size: 0.8125rem;
  font-weight: 600;
}

.fl-te__preset {
  flex: 1 1 auto;
  min-width: 0;
}

.fl-te__tools {
  display: inline-flex;
  flex: none;
}

.fl-te__edit {
  flex: none;
  text-decoration: none;
}

.fl-te__linked a {
  text-decoration: underline;
}

.fl-te__edit[aria-disabled='true'] {
  opacity: 0.5;
  cursor: default;
}

.fl-te__sketch {
  flex: none;
  width: 2.5rem;
  height: auto;
}

.fl-te__add {
  align-self: flex-start;
}
</style>
