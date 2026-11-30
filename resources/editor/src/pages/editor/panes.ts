import { type Component, defineAsyncComponent } from 'vue';
import TreePane from '../../tree/TreePane.vue';
import PanelPane from '../../panels/PanelPane.vue';
import PreviewPane from '../../preview/PreviewPane.vue';
import ReadOnlyNotice from '../../presets/ReadOnlyNotice.vue';
import ReviewButton from '../../presets/ReviewButton.vue';

/** The panes Structure mode shows in place of the tree, the panel and the header's actions. */
export interface StructurePanes {
  readonly tree: Component;
  readonly panel: Component;
  readonly actions: Component;
}

/**
 * The components that fill the editor shell's slots, each with no required props: the element tree, the
 * settings panel and the preview, and in the header the read-only notice and the preset actions (Details,
 * Review); in Structure mode, its own tree, panel and actions. Tests may give others.
 */
export interface EditorPanes {
  readonly tree: Component;
  readonly panel: Component;
  readonly preview: Component;
  readonly notice: Component;
  readonly actions: Component;
  readonly structure?: StructurePanes;
}

// The three load the same module, so they come in one chunk.
const views = () => import('../../structure/views');

/** Structure mode's panes, each loaded the first time it shows. */
export const STRUCTURE_PANES: StructurePanes = {
  tree: defineAsyncComponent(() => views().then((module) => module.StructureTree)),
  panel: defineAsyncComponent(() => views().then((module) => module.StructurePanel)),
  actions: defineAsyncComponent(() => views().then((module) => module.StructureActions)),
};

/**
 * @pre none.
 * @post Returns the editor's panes: TreePane, PanelPane, PreviewPane, the presets' ReadOnlyNotice and
 *       ReviewButton, and Structure mode's (STRUCTURE_PANES).
 */
export function resolvePanes(): EditorPanes {
  return { tree: TreePane, panel: PanelPane, preview: PreviewPane, notice: ReadOnlyNotice, actions: ReviewButton, structure: STRUCTURE_PANES };
}
