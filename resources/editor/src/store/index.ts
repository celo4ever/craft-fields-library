/** Pinia stores (P4 §5.1). Editor code reads them and changes the preset only through `execute()`. */
export { type BootInitOptions, type BootStore, completeDisplay, useBootStore } from './boot';
export {
  BASE_TAB,
  type ChoiceContext,
  type StateChoice,
  type StateTab,
  chosenState,
  holdsState,
  nodeChoices,
  offersState,
  stateTabs,
  tabOf,
} from './editState';
export { type ConflictChoice, type EditorStatus, type EditorStore, type Rejection, type SavedState, metaOf, useEditorStore } from './editor';
export {
  type BreakpointTab,
  PANE_WIDTHS,
  type PaneId,
  type PaneState,
  type ViewStore,
  ZOOM_MAX,
  ZOOM_MIN,
  type ZoomLevel,
  useViewStore,
} from './view';
