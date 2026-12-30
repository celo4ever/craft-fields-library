import { defineStore } from 'pinia';
import { computed, reactive, ref } from 'vue';
import { isTabsState } from '../core/tabs';
import { isRuntimeState } from '../core/runtimeStates';
import { isFormState } from '../core/formStates';
import { FOCUS_INSIDE, IN_EVEN, ITEM_FOCUS, POSITION_STATES, SIBLING_HOVER, STYLE_FOCUS } from '../core/states';
import type { VisibilityContext } from '../core/visibleWhen';
import { type EditableInput, editableStates } from '../panels/model';
import { useBootStore } from './boot';
import { BASE_TAB, type StateChoice, type StateTab, chosenState, nodeChoices, stateTabs as buildStateTabs, tabOf } from './editState';
import { useEditorStore } from './editor';
import type { NodeViewport, PreviewState, RepeatDef } from '../types/manifest';
import type { DisplayBreakpoint } from '../types/registry';
import type { StyleScope } from '../types/settings';

/** Zoom bounds in percent (§0.2.14). */
export const ZOOM_MIN = 25;
export const ZOOM_MAX = 200;

/** A zoom level: a percentage, or fit-to-pane. */
export type ZoomLevel = number | 'fit';

/** The canvas behind a style preset's specimen (P7): light or dark, as Figma's canvas colour. */
export type CanvasTone = 'light' | 'dark';

/** What the settings panel shows: the element's design, or its review on the import line (an imported preset). */
export type PanelMode = 'design' | 'review';

/** Inspector density: Essential hides advanced sections and specialised states; Advanced shows the full P15 surface. */
export type PanelDepth = 'essential' | 'advanced';

/** localStorage key persisting the editor's panel depth preference. */
export const PANEL_DEPTH_KEY = 'fl-editor-panel-depth';

/**
 * @pre none.
 * @post Returns the persisted panel depth, defaulting to 'essential' when unset or storage is unavailable.
 */
function readPanelDepth(): PanelDepth {
  try {
    return globalThis.localStorage?.getItem(PANEL_DEPTH_KEY) === 'advanced' ? 'advanced' : 'essential';
  } catch {
    return 'essential';
  }
}

/** The two side panes; the preview pane is always shown. */
export type PaneId = 'tree' | 'panel';

/** Side pane width bounds and defaults, in px (E1). */
export const PANE_WIDTHS: Readonly<Record<PaneId, { readonly min: number; readonly max: number; readonly initial: number }>> = Object.freeze({
  tree: { min: 200, max: 480, initial: 260 },
  panel: { min: 280, max: 560, initial: 340 },
});

/** One side pane's layout. */
export interface PaneState {
  collapsed: boolean;
  width: number;
}

/** A breakpoint tab: the registry entry plus its display widths. */
export interface BreakpointTab extends DisplayBreakpoint {
  readonly key: string;
  readonly label: string;
  readonly prefix: string;
}

/**
 * @pre min <= max.
 * @post Returns value clamped to [min, max], rounded to an integer.
 */
function clamp(value: number, min: number, max: number): number {
  return Math.round(Math.min(max, Math.max(min, value)));
}

/**
 * How the editor is looked at (P4 §5.1, P7, P9): breakpoint tab, edit state, zoom, preview states, repeat,
 * panes, annotations, overlays, the canvas tone and the hand tool. One field, `breakpoint`, drives the
 * tab, the preview width, the tree viewport filter and the nav frame (Q8). The preview states follow the
 * selection: a state is on while the selected node is one of its reveals or inside one, so a dropdown or a
 * mobile menu opens when something in it is selected, as hidden layers do in Figma. The edit state `state`
 * is resolved here once, for the panel and the preview alike: `editContext` is what the selected node offers
 * (the panel input before a state is chosen), `availableStates` the states it can edit (panels/model.ts
 * editableStates), and `state` the requested tab's choice among them (editState.ts): The component when the
 * node holds component hover values, This element when it holds hover values, with no value yet the choice
 * the user made on that node (remembered here, never in the preset), and Base when the node has nothing to
 * set in that tab. Outlines start off. It never touches the edited preset, so it never makes it dirty.
 *
 * @pre a Pinia instance is active and its boot store is initialized before a getter is read.
 * @post Returns the view store of that Pinia instance.
 */
export const useViewStore = defineStore('fl-view', () => {
  const boot = useBootStore();
  const editor = useEditorStore();

  const breakpoint = ref('base');
  const requested = ref(BASE_TAB);
  const choices = ref<Readonly<Record<string, Readonly<Record<string, string>>>>>({});
  const zoom = ref<ZoomLevel>('fit');
  const repeat = ref<number | null>(null);
  const panes = reactive<Record<PaneId, PaneState>>({
    tree: { collapsed: false, width: PANE_WIDTHS.tree.initial },
    panel: { collapsed: false, width: PANE_WIDTHS.panel.initial },
  });
  const annotations = ref(false);
  const canvasTone = ref<CanvasTone>('light');
  const hand = ref(false);
  const spacing = ref(false);
  /** The node whose motion the panel's Play asks the preview to play again, and how many times it asked (a new ask). */
  const replay = ref<{ readonly nodeId: string; readonly n: number } | null>(null);
  const sourceView = ref(false);
  const hoverNodeId = ref<string | null>(null);
  /** The computed display of each node as the preview renders it (the frame's `layout`, P11). */
  const rendered = ref<Readonly<Record<string, string>>>({});
  /** A notice about how the editor opened (an unknown node of the page's `?node=`), until it is dismissed. */
  const notice = ref<string | null>(null);
  /** What the panel shows: the selected element's design (Base, its states), or its review on the import line. */
  const panelMode = ref<PanelMode>('design');
  /** Inspector density, persisted across sessions (defaults to Essential). */
  const panelDepth = ref<PanelDepth>(readPanelDepth());

  // The registry's display holds every breakpoint's widths (Registry::readDisplay() refuses one without
  // them), so a breakpoint without widths cannot be previewed and is no tab.
  const breakpoints = computed<ReadonlyArray<BreakpointTab>>(() =>
    boot.registry.breakpoints.flatMap((bp) => {
      const widths = boot.display.breakpoints[bp.key];
      return widths === undefined ? [] : [{ key: bp.key, label: bp.label, prefix: bp.prefix, minWidth: widths.minWidth, previewWidth: widths.previewWidth }];
    }),
  );
  const tab = computed<BreakpointTab | null>(() => breakpoints.value.find((bp) => bp.key === breakpoint.value) ?? null);
  const previewWidth = computed<number>(() => (tab.value ?? breakpoints.value[0])?.previewWidth ?? 0);
  // A node's viewport (P2 §10.6) is desktop from the md breakpoint up.
  const viewport = computed<NodeViewport>(() => {
    const md = breakpoints.value.find((bp) => bp.key === 'md')?.minWidth ?? Number.POSITIVE_INFINITY;
    return previewWidth.value >= md ? 'desktop' : 'mobile';
  });
  const states = computed<ReadonlyArray<{ readonly key: string; readonly label: string }>>(() => [
    { key: BASE_TAB, label: 'Base' },
    ...boot.registry.states.map((st) => ({ key: st.key, label: st.label })),
  ]);
  // The Active tab exists in a tabs component (J6), elsewhere while the selected element can take its state (a pricing
  // switch's button), as a form state's tab (Focus, Error, Disabled, Pressed; Focus also holds the item's and the style's
  // focus and Focus inside, the hover's twins, which need an item or a style around the element, or an element inside it
  // a visitor can focus), a runtime state's (Open, Closed,
  // Paused…) and a list item's (First item, Last item, Even item, whose tab also holds the look inside an even item, and
  // Another item hovered) show while it can take one of their states.
  const stateTabs = computed<ReadonlyArray<StateTab>>(() =>
    buildStateTabs(boot.registry, boot.display, boot.nodes[0]?.label ?? null).filter(
      (tab) =>
        tab.key === BASE_TAB ||
        ((!tab.states.every((choice) => isTabsState(choice.state)) || boot.manifest.editor.tabs === true || tab.states.some((choice) => availableStates.value.includes(choice.state))) &&
          (!tab.states.every((choice) => isFormState(choice.state) || choice.state === ITEM_FOCUS || choice.state === STYLE_FOCUS || choice.state === FOCUS_INSIDE) ||
            tab.states.some((choice) => availableStates.value.includes(choice.state))) &&
          (!tab.states.every((choice) => isRuntimeState(choice.state)) || tab.states.some((choice) => availableStates.value.includes(choice.state))) &&
          (!tab.states.every((choice) => POSITION_STATES.includes(choice.state) || choice.state === IN_EVEN || choice.state === SIBLING_HOVER) || tab.states.some((choice) => availableStates.value.includes(choice.state)))),
    ),
  );
  const stateTab = computed<StateTab>(() => {
    const key = tabOf(requested.value, boot.registry, boot.display);
    return stateTabs.value.find((tab) => tab.key === key) ?? stateTabs.value[0] ?? { key: BASE_TAB, label: 'Base', states: [] };
  });
  const visibility = computed<VisibilityContext>(() => ({ ...boot.visibility, renderedDisplay: (id: string) => rendered.value[id] ?? null }));
  const editContext = computed<EditableInput | null>(() => {
    const settings = editor.settings;
    if (settings === null) {
      return null;
    }
    const id = editor.selection;
    const node = id === null ? null : boot.node(id);
    return {
      registry: boot.registry,
      display: boot.display,
      manifest: boot.manifest,
      node,
      rootId: boot.nodes[0]?.id ?? null,
      settings,
      breakpoint: breakpoint.value,
      refApplies: node !== null && editor.styleRefOf(node.id) !== null,
      visibility: visibility.value,
      inItem: node !== null && boot.itemOf(node.id) !== null,
      isItem: node !== null && node.item === true,
      inField: node !== null && boot.fieldOf(node.id) !== null,
      holdsFocus: node !== null && boot.holdsFocus(node.id),
    };
  });
  const availableStates = computed<ReadonlyArray<string>>(() => (editContext.value === null ? [] : editableStates(editContext.value)));
  const stateChoices = computed<ReadonlyArray<StateChoice>>(() => nodeChoices(stateTab.value, availableStates.value));
  const state = computed<string>(() => {
    const id = editor.selection;
    const settings = editor.settings;
    const remembered = id === null ? undefined : choices.value[id]?.[stateTab.value.key];
    const nodeSettings = id !== null && settings !== null && Object.hasOwn(settings.nodes, id) ? settings.nodes[id] : undefined;
    return chosenState(stateTab.value, stateChoices.value, { registry: boot.registry, settings: nodeSettings }, remembered);
  });
  const scope = computed<StyleScope>(() => ({ bp: breakpoint.value, state: state.value === 'base' ? null : state.value }));
  const availablePreviewStates = computed<ReadonlyArray<PreviewState>>(() => boot.editorView.previewStates);
  const previewStates = computed<ReadonlyArray<string>>((previous) => {
    const chain = new Set<string>();
    for (let id: string | null = editor.selection; id !== null && !chain.has(id); id = boot.node(id)?.parent ?? null) {
      chain.add(id);
    }
    const edited = state.value;
    const next = availablePreviewStates.value.filter((ps) => ps.reveals.some((id) => chain.has(id)) || (ps.states ?? []).includes(edited)).map((ps) => ps.key);
    return previous !== undefined && previous.length === next.length && previous.every((key, index) => key === next[index]) ? previous : next;
  });
  const repeatDef = computed<RepeatDef | null>(() => boot.editorView.repeat);
  const effectiveRepeat = computed<number | null>(() => (repeatDef.value === null ? null : (repeat.value ?? repeatDef.value.default)));
  const expanded = computed<boolean>(() => panes.tree.collapsed && panes.panel.collapsed);

  /**
   * @pre none.
   * @post The panel shows mode: the element's design, or its review on the import line (the Review tab).
   */
  function setPanelMode(mode: PanelMode): void {
    panelMode.value = mode;
  }

  /**
   * @pre none.
   * @post Sets the inspector depth ('essential' or 'advanced') and persists it in localStorage when available.
   */
  function setPanelDepth(depth: PanelDepth): void {
    panelDepth.value = depth;
    try {
      globalThis.localStorage?.setItem(PANEL_DEPTH_KEY, depth);
    } catch {
      // Storage may be unavailable in restricted contexts.
    }
  }

  /**
   * @pre none.
   * @post breakpoint is key when it is a registry breakpoint; otherwise unchanged. Returns whether it is.
   */
  function setBreakpoint(key: string): boolean {
    if (!breakpoints.value.some((bp) => bp.key === key)) {
      return false;
    }
    breakpoint.value = key;
    return true;
  }

  /**
   * @pre none.
   * @post When key is a tab key (`base` or a stateTabs key), that tab is requested and its choice follows
   *       the selected node (state); otherwise nothing changes. Returns whether key is a tab.
   */
  function setTab(key: string): boolean {
    if (!stateTabs.value.some((tab) => tab.key === key)) {
      return false;
    }
    requested.value = key;
    return true;
  }

  /**
   * @pre none.
   * @post When key is `base` or a registry state, it is requested and, for a state with a node selected, it
   *       is that node's remembered choice in its tab (state shows it while the node holds no value of
   *       another choice); otherwise nothing changes. Returns whether key is an edit state.
   */
  function setState(key: string): boolean {
    if (!states.value.some((st) => st.key === key)) {
      return false;
    }
    requested.value = key;
    const id = editor.selection;
    if (id !== null && key !== BASE_TAB) {
      const tab = tabOf(key, boot.registry, boot.display);
      choices.value = { ...choices.value, [id]: { ...choices.value[id], [tab]: key } };
    }
    return true;
  }

  /**
   * @pre none.
   * @post zoom is 'fit', or the percentage clamped to [ZOOM_MIN, ZOOM_MAX].
   */
  function setZoom(level: ZoomLevel): void {
    zoom.value = level === 'fit' ? 'fit' : clamp(level, ZOOM_MIN, ZOOM_MAX);
  }

  /**
   * @pre fitPercent is the percentage 'fit' currently stands for.
   * @post zoom is the current percentage (fitPercent when fitting) plus delta, clamped.
   */
  function zoomBy(delta: number, fitPercent = 100): void {
    setZoom((zoom.value === 'fit' ? fitPercent : zoom.value) + delta);
  }

  /**
   * @pre none.
   * @post repeat is null (the default) or count clamped to the variant's repeat bounds; it stays null when
   *       the variant repeats nothing.
   */
  function setRepeat(count: number | null): void {
    const def = repeatDef.value;
    repeat.value = def === null || count === null || Number.isNaN(count) ? null : clamp(count, def.min, def.max);
  }

  /**
   * @pre none.
   * @post Pane id is collapsed or shown as asked (flipped when collapsed is omitted).
   */
  function togglePane(id: PaneId, collapsed?: boolean): void {
    panes[id].collapsed = collapsed ?? !panes[id].collapsed;
  }

  /**
   * @pre none.
   * @post Pane id's width is width clamped to its PANE_WIDTHS bounds.
   */
  function setPaneWidth(id: PaneId, width: number): void {
    panes[id].width = clamp(width, PANE_WIDTHS[id].min, PANE_WIDTHS[id].max);
  }

  /**
   * @pre none.
   * @post When both side panes are collapsed they are both shown, otherwise both are collapsed (E5).
   */
  function toggleExpand(): void {
    const collapse = !expanded.value;
    panes.tree.collapsed = collapse;
    panes.panel.collapsed = collapse;
  }

  /**
   * @pre none.
   * @post Both side panes are shown (selection from the preview, Q37).
   */
  function revealPanes(): void {
    panes.tree.collapsed = false;
    panes.panel.collapsed = false;
  }

  /**
   * @pre none.
   * @post The editor's notice is text (null clears it).
   */
  function say(text: string | null): void {
    notice.value = text;
  }

  /**
   * @pre none.
   * @post annotations is on.
   */
  function setAnnotations(on: boolean): void {
    annotations.value = on;
  }

  /**
   * @pre none.
   * @post The specimen canvas behind a style preset is tone.
   */
  function setCanvasTone(tone: CanvasTone): void {
    canvasTone.value = tone;
  }

  /**
   * @pre none.
   * @post The hand tool is on (dragging anywhere on the preview moves it, as in Figma) or off.
   */
  function setHand(on: boolean): void {
    hand.value = on;
  }

  /**
   * @pre none.
   * @post The spacing overlay is on or off.
   */
  function setSpacing(on: boolean): void {
    spacing.value = on;
  }

  /**
   * @pre nodeId is a node of the edited variant.
   * @post `replay` names nodeId with a new count, which the preview answers by playing its motion again.
   */
  function replayMotion(nodeId: string): void {
    replay.value = { nodeId, n: (replay.value?.n ?? 0) + 1 };
  }

  /**
   * @pre none.
   * @post The source view replaces the preview when on.
   */
  function setSourceView(on: boolean): void {
    sourceView.value = on;
  }

  /**
   * @pre none.
   * @post hoverNodeId is nodeId.
   */
  function setHover(nodeId: string | null): void {
    hoverNodeId.value = nodeId;
  }

  /**
   * @pre displays is the frame's latest `layout` report.
   * @post rendered is displays.
   */
  function setRendered(displays: Readonly<Record<string, string>>): void {
    rendered.value = displays;
  }

  return {
    breakpoint,
    panelMode,
    panelDepth,
    state,
    zoom,
    repeat,
    panes,
    annotations,
    canvasTone,
    hand,
    spacing,
    replay,
    replayMotion,
    sourceView,
    hoverNodeId,
    rendered,
    notice,
    breakpoints,
    tab,
    previewWidth,
    viewport,
    states,
    stateTabs,
    stateTab,
    visibility,
    editContext,
    availableStates,
    stateChoices,
    scope,
    availablePreviewStates,
    previewStates,
    repeatDef,
    effectiveRepeat,
    expanded,
    setBreakpoint,
    setPanelMode,
    setPanelDepth,
    setTab,
    setState,
    setZoom,
    zoomBy,
    setRepeat,
    togglePane,
    setPaneWidth,
    toggleExpand,
    revealPanes,
    say,
    setAnnotations,
    setCanvasTone,
    setHand,
    setRendered,
    setSpacing,
    setSourceView,
    setHover,
  };
});

export type ViewStore = ReturnType<typeof useViewStore>;
