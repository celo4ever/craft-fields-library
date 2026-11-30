<script setup lang="ts">
/**
 * «HTML tag» (P12, docs/specs/P12-HEADING-TAGS.md): the heading level or paragraph a text renders with in this
 * preset, for search engines and screen readers, without changing its look. Shown only for a text whose tag
 * may change; choosing the manifest's tag again clears the choice (setNodeTag). On the component's main
 * heading it says that a page block may choose another one with its Title tag field.
 */
import { computed } from 'vue';
import OptionField from './OptionField.vue';
import PanelSection from './PanelSection.vue';
import { useOpenSections } from './openSections';
import { effectiveTag, tagOptions } from './tags';
import { setNodeTag } from '../commands';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import type { FlatNode } from '../types/manifest';
import type { NodeSettings } from '../types/settings';

const props = defineProps<{ node: FlatNode; nodeSettings: NodeSettings | undefined; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();
const sections = useOpenSections();

const options = computed(() => tagOptions(props.node));
const current = computed(() => effectiveTag(props.node, props.nodeSettings?.tag) ?? 'p');
/** Whether the node is the component's main heading, whose tag a page block may choose (P12). */
const isMainHeading = computed(() => boot.manifest.heading === props.node.id);
</script>

<template>
  <PanelSection
    v-if="options.length > 0"
    id="tag"
    label="HTML tag"
    :badge="nodeSettings?.tag !== undefined ? 1 : 0"
    badge-title="a tag is chosen"
    :open="sections.isOpen('tag')"
    @toggle="sections.toggle('tag')"
  >
    <OptionField
      name="tag"
      label="HTML tag"
      :value="current"
      :values="options"
      :disabled="disabled"
      data-fl-tag-choice
      @change="(tag: string) => editor.execute(setNodeTag(node.id, tag, node.tag))"
    />
    <p class="fl-psec-note">
      For search engines and screen readers: one H1 per page, then H2 for sections and H3 inside them. It does not change the look.
      <template v-if="isMainHeading">On a page, each block can choose another one with its Title tag field.</template>
    </p>
  </PanelSection>
</template>

<style scoped>
.fl-psec-note {
  margin: 0.5rem 0.875rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}
</style>
