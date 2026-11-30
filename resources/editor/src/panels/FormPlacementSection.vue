<script setup lang="ts">
/**
 * «Form» (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2): an imported component's form placed, moved or taken out
 * from the editor, as `figma/form` does, on the containers that may hold it (boot `formPlacement`, an admin's where
 * admin changes are allowed) and on the form itself. The server rebuilds the import and writes its migration, which a
 * person applies in Utilities → Migrations; the editor then reloads to read the new component. It changes the package,
 * not the preset, so it is no store command, and it waits while the preset has unsaved changes, which a reload loses.
 */
import { computed, ref } from 'vue';
import PanelSection from './PanelSection.vue';
import { useOpenSections } from './openSections';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import type { ApiMessage, FormPlace, FormPlacementResult } from '../types/api';
import type { FlatNode } from '../types/manifest';

const props = defineProps<{ node: FlatNode; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();
const sections = useOpenSections();

const placement = computed(() => boot.formPlacement);
const form = ref<FormPlace | null>(placement.value?.form ?? null);
const busy = ref(false);
const done = ref<FormPlacementResult | null>(null);
const errors = ref<ReadonlyArray<ApiMessage>>([]);

/** The form fragment's wrapper: the form placed after the import, whose parts' ids it prefixes. */
const isForm = computed(() => props.node.fragment === 'form' && !props.node.id.includes('.'));
const isPlace = computed(() => placement.value?.places.includes(props.node.id) === true);
const here = computed(() => form.value?.node === props.node.id);
const blocked = computed(() => props.disabled || busy.value || editor.dirty || done.value !== null);

/**
 * @pre id is a node of the variant.
 * @post Returns its label, or its id.
 */
function labelOf(id: string): string {
  return boot.node(id)?.label ?? id;
}

/**
 * @pre none.
 * @post The editor page loads again, reading the rebuilt component.
 */
function reload(): void {
  window.location.reload();
}

/**
 * @pre change is a place among the containers, or the form taken out.
 * @post The server placed, moved or took out the form; done holds its answer, errors its refusal.
 */
async function apply(change: FormPlace | { readonly remove: true }): Promise<void> {
  busy.value = true;
  errors.value = [];
  const result = await boot.api().placeForm(boot.component, change);
  busy.value = false;
  if (result.ok) {
    done.value = result.data;
    form.value = result.data.form;
  } else {
    errors.value = result.errors;
  }
}
</script>

<template>
  <PanelSection
    v-if="placement !== null && (isPlace || isForm)"
    id="form-placement"
    label="Form"
    :open="sections.isOpen('form-placement')"
    @toggle="sections.toggle('form-placement')"
  >
    <div class="fl-fplace" data-fl-form-placement>
      <p v-if="isForm && form !== null" class="fl-fplace__lead">The form placed after the import, at the {{ form.place }} of “{{ labelOf(form.node) }}”.</p>
      <p v-else-if="form === null" class="fl-fplace__lead">Place a form of your forms plugin in “{{ node.label }}”, before or after its content.</p>
      <p v-else-if="here" class="fl-fplace__lead">The form is at the {{ form.place }} of this element.</p>
      <p v-else class="fl-fplace__lead">The form is at the {{ form.place }} of “{{ labelOf(form.node) }}”. Move it here, before or after this element's content.</p>

      <div class="fl-fplace__actions">
        <template v-if="!isForm">
          <button v-if="!here || form?.place !== 'start'" type="button" class="fl-fplace__button" :disabled="blocked" data-action="form-start" @click="apply({ node: node.id, place: 'start' })">At the start</button>
          <button v-if="!here || form?.place !== 'end'" type="button" class="fl-fplace__button" :disabled="blocked" data-action="form-end" @click="apply({ node: node.id, place: 'end' })">At the end</button>
        </template>
        <button v-if="isForm || here" type="button" class="fl-fplace__button" :disabled="blocked" data-action="form-remove" @click="apply({ remove: true })">Remove the form</button>
      </div>

      <p v-if="editor.dirty && done === null" class="fl-fplace__note">Save your changes first: the editor reloads after the form moves.</p>
      <p v-else-if="done === null" class="fl-fplace__note">This rebuilds the import and writes a migration of its content model, which you apply in Utilities → Migrations.</p>

      <div v-if="done !== null || errors.length > 0" class="fl-fplace__status" role="status" data-fl-form-status>
        <template v-if="done !== null">
          <p v-if="done.apply">
            Done. Take a snapshot (ddev snapshot), apply the import's migration in Utilities → Migrations, then reload the editor.
            <template v-if="done.form === null"> Applying it deletes the «Form» field and the form each block picked.</template>
          </p>
          <p v-else>Done. The content model is unchanged, so there is no migration: reload the editor to see it.</p>
          <div class="fl-fplace__actions">
            <a v-if="done.apply" class="fl-fplace__button" :href="placement!.migrationsUrl" target="_blank" rel="noopener">Utilities → Migrations</a>
            <button type="button" class="fl-fplace__button" data-action="form-reload" @click="reload">Reload the editor</button>
          </div>
        </template>
        <ul v-else class="fl-fplace__errors">
          <li v-for="(error, i) in errors" :key="i">{{ error.message }}</li>
        </ul>
      </div>
    </div>
  </PanelSection>
</template>

<style scoped>
.fl-fplace {
  display: grid;
  gap: 0.5rem;
}

.fl-fplace__lead,
.fl-fplace__note,
.fl-fplace__status p {
  margin: 0;
  font-size: 0.75rem;
}

.fl-fplace__note {
  color: var(--fl-ed-fg-muted);
}

.fl-fplace__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.375rem;
}

.fl-fplace__button {
  min-height: var(--fl-ed-control-height);
  padding: 0 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.75rem;
  line-height: calc(var(--fl-ed-control-height) - 2px);
  text-decoration: none;
  cursor: pointer;
}

.fl-fplace__button:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-fplace__button:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-fplace__status {
  display: grid;
  gap: 0.375rem;
  padding: 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
}

.fl-fplace__errors {
  margin: 0;
  padding-left: 1rem;
  color: var(--fl-ed-error);
  font-size: 0.75rem;
}
</style>
