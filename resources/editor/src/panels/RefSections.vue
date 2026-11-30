<script setup lang="ts">
/**
 * The manifest refs a node owns (E54, §0.2.9, P8): one section each, picking the preset of the ref's
 * component the whole preset uses (testimonials' card), with its default named in the "No …" choice.
 */
import { computed } from 'vue';
import PanelSection from './PanelSection.vue';
import { ownedBy } from './model';
import { useOpenSections } from './openSections';
import { setRefs } from '../commands';
import { defaultPresetUid } from '../core/styleRefs';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { StylePicker } from '../widgets';

const props = defineProps<{ nodeId: string; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();
const sections = useOpenSections();

/** The refs the node owns, in manifest order, each with the default preset of its component. */
const refs = computed(() =>
  Object.entries(boot.manifest.refs)
    .filter(([, def]) => ownedBy(def, props.nodeId))
    .map(([name, def]) => ({ name, def, id: `ref-${name}`, defaultUid: defaultPresetUid(def.component, boot.presetsOf(def.component)) })),
);
</script>

<template>
  <PanelSection
    v-for="{ name, def, id, defaultUid } in refs"
    :id="id"
    :key="id"
    :label="def.label"
    :badge="editor.settings?.refs[name] !== undefined ? 1 : 0"
    badge-title="a preset is picked"
    :open="sections.isOpen(id)"
    @toggle="sections.toggle(id)"
  >
    <StylePicker
      :components="[def.component]"
      :value="editor.settings?.refs[name] ?? null"
      :effective="defaultUid"
      :label="def.label"
      :none-label="`No ${def.label.toLowerCase()}`"
      :disabled="disabled"
      @change="(uid: string | null) => editor.execute(setRefs(name, uid))"
    />
  </PanelSection>
</template>
