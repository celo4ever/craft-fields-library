<script setup lang="ts">
/**
 * Structure mode's panel (docs/specs/STRUCTURE-MODE.md §4.2, §4.6): the palette, one button per kind, each adding inside
 * the selected box or after the selected element and disabled where the document refuses it; then the selected
 * element's name (the server's rule shown with it, an element added since the last Apply named after it), its tag
 * where its kind takes several, and a list's preview count. Removing an element whose field holds content is refused
 * on Apply, so the panel says the lossless way: hide it in a preset.
 */
import { computed, ref, useId, watch } from 'vue';
import SelectMenu from '../presets/ui/SelectMenu.vue';
import type { StructureKind } from '../types/structure';
import { add, find } from './document';
import { useStructureStore } from './store';

const structure = useStructureStore();
const uid = useId();
const id = (part: string): string => `fl-st-panel-${uid}-${part}`;

const rules = computed(() => structure.rules());
const located = computed(() => (structure.draft === null || structure.selected === null ? null : find(structure.draft.root, structure.selected)));
const element = computed(() => located.value?.element ?? null);
const kinds = computed(() => Object.entries(rules.value.palette).map(([kind, entry]) => ({
  kind: kind as StructureKind,
  label: entry.label,
  allowed: structure.draft !== null && add(structure.draft, structure.selected, kind as StructureKind, rules.value) !== null,
})));
const tags = computed(() => (element.value === null ? [] : rules.value.palette[element.value.kind].tags.map((tag) => ({ value: tag, label: tag }))));
const isRoot = computed(() => element.value !== null && element.value.id === structure.draft?.root.id);
const isItem = computed(() => located.value !== null && located.value.index < 0 && located.value.parent !== null);
const holdsContent = computed(() => element.value !== null && element.value.kind !== 'box');

const name = ref('');
const nameInvalid = ref(false);
watch(element, (next) => {
  name.value = next?.label ?? '';
  nameInvalid.value = false;
}, { immediate: true });

/**
 * @pre none.
 * @post The typed name is the element's when the server's rule takes it; else it is marked invalid and kept for the
 *       person to correct.
 */
function commitName(): void {
  if (element.value === null || name.value === element.value.label) {
    nameInvalid.value = false;
    return;
  }
  nameInvalid.value = !structure.rename(name.value);
}

/**
 * @pre none.
 * @post Escape puts the element's name back; Enter commits the typed one.
 */
function onNameKey(event: KeyboardEvent): void {
  if (event.key === 'Enter') {
    event.preventDefault();
    commitName();
  } else if (event.key === 'Escape') {
    name.value = element.value?.label ?? '';
    nameInvalid.value = false;
  }
}

/**
 * @pre the selected element is a list.
 * @post Its preview shows the typed count when it lies within the limits.
 */
function setItems(event: Event): void {
  const value = Number((event.target as HTMLInputElement).value);
  if (value !== element.value?.preview) {
    structure.preview(value);
  }
}
</script>

<template>
  <div class="fl-st-panel" data-fl-structure-panel>
    <section class="fl-st-panel__section" :aria-labelledby="id('add')">
      <h3 :id="id('add')" class="fl-st-panel__heading">Add an element</h3>
      <p class="fl-st-panel__note">Inside the selected box, or after the selected element.</p>
      <div class="fl-st-panel__palette">
        <button
          v-for="entry in kinds"
          :key="entry.kind"
          type="button"
          class="fl-st-panel__kind"
          :disabled="!entry.allowed"
          :data-add="entry.kind"
          @click="structure.add(entry.kind)"
        >
          {{ entry.label }}
        </button>
      </div>
    </section>

    <section v-if="element !== null" class="fl-st-panel__section" :aria-labelledby="id('element')" data-fl-structure-element>
      <h3 :id="id('element')" class="fl-st-panel__heading">
        {{ rules.palette[element.kind].label }}
        <code class="fl-st-panel__id" title="Its node id, and the handle of its field">{{ element.id }}</code>
      </h3>

      <div class="fl-st-panel__field">
        <label :for="id('name')" class="fl-st-panel__label">Name</label>
        <input
          :id="id('name')"
          v-model="name"
          class="fl-st-panel__input"
          :class="{ 'is-invalid': nameInvalid }"
          type="text"
          :maxlength="rules.limits.label"
          :aria-invalid="nameInvalid ? 'true' : undefined"
          :aria-describedby="id('name-help')"
          data-fl-structure-name
          @blur="commitName"
          @keydown="onNameKey"
        />
        <p :id="id('name-help')" class="fl-st-panel__help" :class="{ 'is-error': nameInvalid }" :role="nameInvalid ? 'alert' : undefined">
          <template v-if="nameInvalid">Use 1 to {{ rules.limits.label }} letters, digits, spaces or basic punctuation, starting with a letter or a digit.</template>
          <template v-else-if="holdsContent">Its field's name in the entry editor.</template>
          <template v-else>Its name in the element tree of every preset.</template>
        </p>
      </div>

      <div v-if="tags.length > 1" class="fl-st-panel__field">
        <span :id="id('tag')" class="fl-st-panel__label">HTML tag</span>
        <SelectMenu
          :model-value="element.tag ?? null"
          :options="tags"
          :labelledby="id('tag')"
          data-fl-structure-tag
          @update:model-value="(tag) => tag !== null && structure.retag(tag)"
        />
      </div>

      <div v-if="element.kind === 'list'" class="fl-st-panel__field">
        <label :for="id('items')" class="fl-st-panel__label">Items in the preview</label>
        <input
          :id="id('items')"
          class="fl-st-panel__input fl-st-panel__input--number"
          type="number"
          :min="rules.limits.previewMin"
          :max="rules.limits.previewMax"
          step="1"
          :value="element.preview"
          data-fl-structure-items
          @change="setItems"
        />
      </div>

      <p v-if="isRoot" class="fl-st-panel__note">The component's outer box: it stays, and holds everything else.</p>
      <p v-else-if="isItem" class="fl-st-panel__note">One item of its list: each entry of the list renders it once.</p>
      <p v-else-if="holdsContent" class="fl-st-panel__note">
        Removing it is refused on Apply while a page holds its content. To keep the content, hide it in a preset instead.
      </p>
    </section>
    <p v-else class="fl-st-panel__empty">Select an element in the structure tree to name it or change its tag.</p>
  </div>
</template>

<style scoped>
.fl-st-panel {
  display: flex;
  flex-direction: column;
  font-size: 0.8125rem;
}

.fl-st-panel__section {
  display: grid;
  gap: 0.625rem;
  padding: 0.75rem 0.875rem 1rem;
  border-bottom: 1px solid var(--fl-ed-border);
}

.fl-st-panel__heading {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  margin: 0;
  font-size: 0.8125rem;
  font-weight: 600;
}

.fl-st-panel__id {
  padding: 0.0625rem 0.375rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.6875rem;
  font-weight: 400;
}

.fl-st-panel__palette {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(7.5rem, 1fr));
  gap: 0.375rem;
}

.fl-st-panel__kind {
  min-height: 2rem;
  padding: 0.25rem 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.fl-st-panel__kind:not(:disabled):hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-st-panel__kind:disabled {
  opacity: 0.45;
  cursor: default;
}

.fl-st-panel__kind:focus-visible,
.fl-st-panel__input:focus-visible {
  box-shadow: var(--fl-ed-focus-ring);
  outline: none;
}

.fl-st-panel__field {
  display: grid;
  gap: 0.25rem;
}

.fl-st-panel__label {
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-st-panel__input {
  box-sizing: border-box;
  width: 100%;
  height: var(--fl-ed-control-height);
  padding: 0 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
}

.fl-st-panel__input--number {
  width: 5rem;
}

.fl-st-panel__input.is-invalid {
  border-color: var(--fl-ed-error);
}

.fl-st-panel__help,
.fl-st-panel__note,
.fl-st-panel__empty {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-st-panel__help.is-error {
  color: var(--fl-ed-error);
}

.fl-st-panel__empty {
  padding: 0.75rem 0.875rem;
}
</style>
