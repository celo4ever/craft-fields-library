<script setup lang="ts">
/**
 * «Preview content» (E57, Q20): the manifest's preview samples, which fill the editor preview and the thumbnails,
 * never the site; the selected node's own sample is marked. An asset sample is picked in Craft's asset modal; a form
 * sample is a form of the forms plugin (boot `forms`), «First form» by default, as the preview shows without one.
 */
import { computed, useId } from 'vue';
import PanelSection from './PanelSection.vue';
import { useOpenSections } from './openSections';
import { setSample } from '../commands';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import type { FlatNode, SampleDef } from '../types/manifest';
import { AssetPicker } from '../widgets';
import SelectMenu from '../presets/ui/SelectMenu.vue';

const props = defineProps<{ node: FlatNode | null; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();
const sections = useOpenSections();
const id = useId();

const samples = computed(() => Object.entries(boot.manifest.samples));
const picked = computed(() => Object.keys(editor.settings?.samples ?? {}).length);

/**
 * @pre name is a manifest sample.
 * @post Returns its label, marked when it is the selected node's own sample.
 */
function labelOf(name: string, sample: SampleDef): string {
  return props.node !== null && props.node.sample === name ? `${sample.label} (this element)` : sample.label;
}

/**
 * @pre handle is the sample's stored form handle, or null.
 * @post Returns the forms to choose from, a stored handle the forms plugin no longer has first, as the Form field
 *       names it (`FormField`), so the select shows what is stored.
 */
function formChoices(handle: string | null): ReadonlyArray<{ value: string; label: string }> {
  const choices = boot.forms.map((form) => ({ value: form.handle, label: form.name }));
  return handle === null || choices.some((choice) => choice.value === handle) ? choices : [{ value: handle, label: `Form not found (${handle})` }, ...choices];
}

/**
 * @pre name is a form sample; handle comes from its select (null for «First form»).
 * @post Runs the command storing the chosen handle, or removing the sample for «First form».
 */
function onForm(name: string, handle: string | null): void {
  editor.execute(setSample(name, handle));
}
</script>

<template>
  <PanelSection
    v-if="samples.length > 0"
    id="preview-content"
    label="Preview content"
    :badge="picked"
    badge-title="samples picked"
    :open="sections.isOpen('preview-content')"
    @toggle="sections.toggle('preview-content')"
  >
    <p class="fl-psamples__caption">Preview only: these fill the editor preview and thumbnails, never the site.</p>
    <template v-for="[name, sample] in samples" :key="`sample-${name}`">
      <div v-if="sample.kind === 'form'" class="fl-psamples__form" :data-sample="name">
        <label :id="`${id}-${name}-label`" class="fl-psamples__label" :for="`${id}-${name}`">{{ labelOf(name, sample) }}</label>
        <SelectMenu
          :id="`${id}-${name}`"
          class="fl-psamples__select"
          :model-value="editor.settings?.samples[name] || null"
          :options="formChoices(editor.settings?.samples[name] ?? null)"
          empty-label="First form"
          :labelledby="`${id}-${name}-label`"
          :disabled="disabled || !boot.canEdit"
          @update:model-value="onForm(name, $event)"
        />
      </div>
      <AssetPicker
        v-else
        :value="editor.settings?.samples[name] ?? null"
        :label="labelOf(name, sample)"
        :disabled="disabled"
        :data-sample="name"
        @change="(uid: string | null) => editor.execute(setSample(name, uid))"
      />
    </template>
  </PanelSection>
</template>

<style scoped>
.fl-psamples__caption {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  letter-spacing: 0.02em;
  text-transform: uppercase;
}

.fl-psamples__form {
  display: grid;
  gap: 0.25rem;
}

.fl-psamples__label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-psamples__select {
  min-width: 0;
}
</style>
