<script setup lang="ts">
/**
 * A styled node's style presets (E52, E53, P10): in Base, «Style preset», the `ref` it picks (or none, then
 * its default style when the node takes one); in a container state's tab (The item, The component), «Style
 * preset while hovered», or «Style preset while focused» for the item focus, and in a list item's «After the first» tab, «Style preset after the first», the preset it
 * takes then (`stateRefs` at the previewed breakpoint, else the one it inherits from a lower breakpoint), or none to
 * keep its own; and the note that the style replaces the node's appearance settings, which the panel hides.
 */
import { computed } from 'vue';
import PanelSection from './PanelSection.vue';
import { useOpenSections } from './openSections';
import { scopeKey, setRef, setStateRef } from '../commands';
import { ITEM_FOCUS, NOT_FIRST, REF_STATES } from '../core/states';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { triggerLabel } from '../store/editState';
import { useViewStore } from '../store/view';
import type { FlatNode } from '../types/manifest';
import type { NodeSettings } from '../types/settings';
import { StylePicker } from '../widgets';
import { inheritedValue } from '../widgets/cascade';

const props = defineProps<{
  node: FlatNode;
  nodeSettings: NodeSettings | undefined;
  /** The uid of the style preset the node compiles with (editor.styleRefOf), or null. */
  effective: string | null;
  /** The appearance groups the style replaces on the node (the panel model's). */
  replacedByStyle: ReadonlyArray<string>;
  /** The edit state, null for Base. */
  state: string | null;
  disabled: boolean;
}>();

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const sections = useOpenSections();

const styleRef = computed(() => props.node.styleRef);
const effectiveName = computed(() => (props.effective === null ? null : (boot.allPresets.find((preset) => preset.uid === props.effective)?.name ?? null)));
/** The stateRefs key the panel edits: the edit state at the previewed breakpoint, while a style preset applies under it (P10). */
const stateRefKey = computed<string | null>(() => (props.state !== null && REF_STATES.includes(props.state) ? scopeKey({ bp: view.breakpoint, state: props.state }) : null));
/** Whether the edited state is a list item's place after the first, not a hover. */
const afterFirst = computed(() => props.state === NOT_FIRST);
/** Whether the edited state is the item's keyboard focus, the item hover's twin. */
const focused = computed(() => props.state === ITEM_FOCUS);
const refLabel = computed(() => (afterFirst.value ? 'Style preset after the first' : focused.value ? 'Style preset while focused' : 'Style preset while hovered'));
const stateRef = computed(() => (stateRefKey.value === null ? null : (props.nodeSettings?.stateRefs?.[stateRefKey.value] ?? null)));
/** The hover style the key inherits from a lower breakpoint, cascading as a style value does; null while it holds its own. */
const inherited = computed(() =>
  stateRefKey.value === null || props.state === null ? null : (inheritedValue(props.nodeSettings?.stateRefs, { bp: view.breakpoint, state: props.state }, boot.registry)?.value ?? null),
);
/** The hover style the picker shows: the one that applies at the previewed breakpoint, none when that is the node's own. */
const hoverRef = computed(() => {
  const applies = stateRef.value ?? inherited.value;
  return applies === props.effective ? null : applies;
});
const pointerTarget = computed(() => (props.state === null ? 'the element' : (triggerLabel(props.state, boot.display, boot.nodes[0]?.label ?? null)?.toLowerCase() ?? 'the element')));

/**
 * @pre stateRefKey is set.
 * @post The key holds uid; «Keep its own style» (null) clears it, or, where a lower breakpoint's hover style would
 *       apply, stores the node's own style there, so it overrides that one.
 */
function chooseHover(uid: string | null): void {
  const keep = uid === null && inherited.value !== null && inherited.value !== props.effective ? props.effective : uid;
  editor.execute(setStateRef(props.node.id, stateRefKey.value!, keep));
}
</script>

<template>
  <template v-if="styleRef !== null">
    <PanelSection
      v-if="state === null"
      id="style"
      label="Style preset"
      :badge="nodeSettings?.ref !== undefined ? 1 : 0"
      badge-title="a style is picked"
      :open="sections.isOpen('style')"
      @toggle="sections.toggle('style')"
    >
      <StylePicker
        :components="styleRef"
        :value="nodeSettings?.ref ?? null"
        :effective="effective"
        label="Style preset"
        :disabled="disabled"
        @change="(uid: string | null) => editor.execute(setRef(node.id, uid))"
      />
    </PanelSection>
    <PanelSection
      v-if="stateRefKey !== null && effective !== null"
      id="style"
      :label="refLabel"
      :badge="stateRef !== null ? 1 : 0"
      :badge-title="afterFirst ? 'a style is picked after the first' : focused ? 'a style is picked for the focus' : 'a style is picked for the hover'"
      :open="sections.isOpen('style')"
      @toggle="sections.toggle('style')"
    >
      <StylePicker
        :components="styleRef"
        :value="hoverRef"
        :effective="effective"
        :label="refLabel"
        none-label="Keep its own style"
        :disabled="disabled"
        data-fl-state-ref
        @change="chooseHover"
      />
      <p v-if="afterFirst" class="fl-pstyle__note">Every one of these elements after the first takes this style preset, so the first keeps its own; with none they all keep it.</p>
      <p v-else-if="focused" class="fl-pstyle__note">While {{ pointerTarget }}, or anything in it, has the focus this element takes this style preset; with none it keeps its own style.</p>
      <p v-else class="fl-pstyle__note">While {{ pointerTarget }} is hovered this element takes this style preset; with none it keeps its own style.</p>
    </PanelSection>
  </template>
  <p v-if="replacedByStyle.length > 0 && effective !== null" class="fl-pstyle__note" data-fl-style-note>
    <template v-if="nodeSettings?.ref === effective">
      The style “{{ effectiveName ?? effective }}” sets this element’s colours, borders and button look, so those settings are hidden here.
      <template v-if="node.defaultStyle">Without a picked style, the default style applies.</template>
      <template v-else>Pick “No style” to set them on this element.</template>
    </template>
    <template v-else>
      This element uses the default style “{{ effectiveName ?? effective }}”, which sets its colours, borders and button look, so those settings are
      hidden here. Pick another style, or edit the default one.
    </template>
  </p>
</template>

<style scoped>
.fl-pstyle__note {
  margin: 0.5rem 0.875rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}
</style>
