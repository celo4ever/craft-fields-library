<script setup lang="ts">
/**
 * The notices above a node's settings (E13, P8): a node hidden at the previewed breakpoint, by itself (with
 * "Show it here", which flips its visibility there back) or by an ancestor (with "Select it"); and a node
 * whose preview shows no image until a preview sample is picked (with a link that opens Preview content).
 */
import { computed, nextTick } from 'vue';
import { useOpenSections } from './openSections';
import { setGroupValue } from '../commands';
import { VISIBILITY_GROUP, toggleAt } from '../core/visibility';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';
import { hiddenMap } from '../tree/model';
import type { FlatNode } from '../types/manifest';

/** The id of the Preview content section, which the sample hint opens. */
const PREVIEW_CONTENT = 'preview-content';

const props = defineProps<{ node: FlatNode; disabled: boolean }>();

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const sections = useOpenSections();

const breakpointKeys = computed(() => view.breakpoints.map((bp) => bp.key));
const breakpointName = computed(() => (view.tab?.label ?? view.breakpoint).toLowerCase());
const hiddenBy = computed<string | null>(() => hiddenMap(boot.nodes, editor.settings, view.breakpoint, breakpointKeys.value).get(props.node.id) ?? null);
const sampleMissing = computed(() => {
  const current = editor.settings;
  const sample = props.node.sample;
  // A form sample left unset previews the forms plugin's first form, so nothing is missing.
  return sample !== null && boot.manifest.samples[sample]?.kind !== 'form' && current !== null && !Object.hasOwn(current.samples, sample) ? sample : null;
});

/**
 * @pre none.
 * @post The node shows at the previewed breakpoint: its visibility there is flipped back (P8).
 */
function showHere(): void {
  const current = editor.settings;
  const own = current !== null && Object.hasOwn(current.nodes, props.node.id) ? current.nodes[props.node.id]?.style?.[VISIBILITY_GROUP] : undefined;
  editor.execute(setGroupValue(props.node.id, VISIBILITY_GROUP, toggleAt(own, view.breakpoint, breakpointKeys.value)));
}

/**
 * @pre none.
 * @post The Preview content section is open and scrolled into view.
 */
async function revealSamples(): Promise<void> {
  sections.toggle(PREVIEW_CONTENT, true);
  await nextTick();
  document.getElementById(`fl-panel-section-${PREVIEW_CONTENT}-head`)?.scrollIntoView?.({ block: 'nearest' });
}
</script>

<template>
  <div v-if="hiddenBy !== null" class="fl-pnote" data-fl-hidden>
    <template v-if="hiddenBy === node.id">
      <p>This element is hidden on {{ breakpointName }}.</p>
      <button type="button" class="fl-pnote__button" :disabled="disabled" data-action="show-here" @click="showHere">Show it here</button>
    </template>
    <template v-else>
      <p>This element is inside “{{ boot.node(hiddenBy)?.label ?? hiddenBy }}”, which is hidden on {{ breakpointName }}.</p>
      <button type="button" class="fl-pnote__button" data-action="select-hidden" @click="editor.select(hiddenBy)">Select it</button>
    </template>
  </div>

  <div v-if="sampleMissing !== null" class="fl-pnote fl-pnote--muted" data-fl-sample-hint>
    <p>The preview shows no image here until you pick a “{{ boot.manifest.samples[sampleMissing]?.label ?? sampleMissing }}” sample.</p>
    <button type="button" class="fl-pnote__link" @click="revealSamples">Preview content</button>
  </div>
</template>

<style scoped>
.fl-pnote {
  display: grid;
  gap: 0.375rem;
  margin: 0.5rem 0.875rem;
  padding: 0.5rem 0.625rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-notice-bg);
  color: var(--fl-ed-fg);
  font-size: 0.75rem;
}

.fl-pnote p {
  margin: 0;
}

.fl-pnote--muted {
  background: var(--fl-ed-bg-subtle);
}

.fl-pnote__button {
  justify-self: start;
  min-height: 1.625rem;
  padding: 0 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-pnote__button:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

.fl-pnote__link {
  justify-self: start;
  padding: 0;
  border: 0;
  background: none;
  color: var(--fl-ed-accent);
  font: inherit;
  font-size: 0.75rem;
  text-decoration: underline;
  cursor: pointer;
}
</style>
