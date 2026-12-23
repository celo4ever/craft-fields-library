import { computed, onScopeDispose, ref, shallowRef, watch, type Ref } from 'vue';
import { clientNodeClasses, compareRenderedClasses, serverNodesIn } from './reconcile';
import { buildUrl } from '../api/http';
import { canonicalJson } from '../core/canonicalize';
import { COMPONENT_HOVER, allowsStyleHover, usesComponentHover, usesState } from '../core/componentHover';
import { FOCUS_INSIDE, IN_EVEN, ITEM_FOCUS, MEDIA_FOCUS, POSITION_STATES, SIBLING_HOVER, STYLE_FOCUS, STYLE_HOVER, STYLE_STATES } from '../core/states';
import { ITEM_HOVER, groupedItems } from '../core/itemHover';
import { CONTROL_STATES, FIELD_STATES, groupedFields } from '../core/formStates';
import { isTabsState } from '../core/tabs';
import { isRuntimeState } from '../core/runtimeStates';
import { usesContainerSize } from '../core/containerSize';
import { compileNodeClasses, type ComponentInfo, type NodeClassContext } from '../core/styleRefs';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';
import { find } from '../structure/document';
import { useStructureStore } from '../structure/store';
import type { PreviewNote, PreviewRequest, PreviewResult, Result } from '../types/api';
import type { ForceKind, FrameMessageOf, FrameMessageType, ParentMessageBody, RuntimeForceKind } from '../types/protocol';
import type { Settings } from '../types/settings';
import type { StructureDocument } from '../types/structure';

/** Debounce of the server render after the last change (P4-CONTRACTS §4.4). */
export const RENDER_DEBOUNCE_MS = 250;

/** How long the frame may take to report `ready` after its document loaded before the pane says so. */
export const READY_TIMEOUT_MS = 4000;

/** The channel the sync talks through: the FrameChannel, or a test double. */
export interface PreviewChannel {
  send(body: ParentMessageBody): boolean;
  on<T extends FrameMessageType>(type: T, handler: (message: FrameMessageOf<T>) => void): () => void;
}

/** A problem the pane shows (Q29): a failed render, a frame that did not start, or a bridge error. */
export interface PreviewProblem {
  readonly source: 'render' | 'frame' | 'bridge';
  readonly message: string;
}

/** A click in the preview on an element of a nested render (testimonials → card, §0.2.9). */
export interface ForeignSelection {
  readonly component: string;
  readonly presetUid: string;
  readonly nodeId: string;
}

/** In a page drawn around the preset, a click on another block of it (docs/specs/PAGE-TEMPLATES.md §4.4). */
export interface ContextBlock {
  readonly component: string;
  readonly presetUid: string;
  readonly slot: string;
  readonly label: string;
}

/** Options of usePreviewSync(). */
export interface PreviewSyncOptions {
  readonly channel: PreviewChannel;
  readonly debounceMs?: number;
  readonly readyTimeoutMs?: number;
  /** Compare patched and rendered classes after each server render (default: dev builds, or RECONCILE_FLAG). */
  readonly reconcileCheck?: boolean;
  /** Where reconcile mismatches go (default console.warn). */
  readonly warn?: (message: string, details: unknown) => void;
}

/** What the pane reads from the sync. */
export interface PreviewSync {
  /** The URL of the frame's first load (E61): the saved preset, with the editor bridge. */
  readonly initialSrc: string | null;
  readonly ready: Readonly<Ref<boolean>>;
  /** The last content height the frame reported (px, in frame pixels). */
  readonly contentHeight: Readonly<Ref<number>>;
  /** A server render is scheduled or in flight. */
  readonly pending: Readonly<Ref<boolean>>;
  /** The component markup of the last applied server render, null before the first one. */
  readonly html: Readonly<Ref<string | null>>;
  readonly notes: Readonly<Ref<ReadonlyArray<PreviewNote>>>;
  readonly problems: Readonly<Ref<ReadonlyArray<PreviewProblem>>>;
  readonly foreign: Ref<ForeignSelection | null>;
  /** In a page around the preset, the other block last clicked, until dismissed or an element of the preset is. */
  readonly elsewhere: Ref<ContextBlock | null>;
  /** The request a server render would send now (also used by "open in new window"). */
  request(): PreviewRequest | null;
  /** Schedules a server render (debounced). */
  schedule(): void;
  /** Renders now, without waiting for the debounce. */
  renderNow(): Promise<void>;
  /** The iframe fired `load`: a new document; it must report `ready` in time. */
  frameLoaded(): void;
  /** The iframe element is about to be replaced (retry): its bridge is gone. */
  frameReset(): void;
  /** Clears the problems list. */
  dismissProblems(): void;
}

/** The localStorage key that turns the reconcile check on in a production build (for the verifier). */
export const RECONCILE_FLAG = 'fields-library:reconcile';

/**
 * @pre none.
 * @post Returns true in dev builds, or when localStorage holds RECONCILE_FLAG = '1'.
 */
function reconcileByDefault(): boolean {
  if (import.meta.env.DEV === true) {
    return true;
  }
  try {
    return globalThis.localStorage?.getItem(RECONCILE_FLAG) === '1';
  } catch {
    return false;
  }
}

/** A state the frame forces on a node. */
export interface ForceTarget {
  readonly nodeId: string | null;
  readonly kind: ForceKind;
}

/**
 * @pre itemOf, when given, returns the item a node is in (itemLookup()); fieldOf the form field (fieldLookup()).
 * @post Returns what the frame forces for an edit state (PV8, P9, P10, P13, docs/integrations/FORMS-PRESET-LOOK.md):
 *       nothing for base, for the error looks, which the form's own errors show (its preview state), for an option's
 *       focus, which only its control's real keyboard focus shows (a forced :focus-visible on the control is none), for a
 *       tab's open look, which the tab the preview shows carries (docs/specs/TABS.md), and for a carousel dot's current
 *       slide, which the dot of the slide in view carries (docs/specs/CAROUSEL.md), and for the first, last and even item
 *       looks and an even item's inside, which the preview's first, last and second items show; the selection's focus
 *       under a picture's mark for Focus over an image; the
 *       selection's focus, disabled or pressed look for a control's; the focus inside the selection's field for the field
 *       focus, and inside the selection's item (the selection itself when it is in none) for the item focus, and inside the
 *       selection for Focus inside; the selection itself for Another item hovered, whose copies but one the frame
 *       marks; the variant root's focus for the style focus, whose focus is the button's; else the hover of the variant root for the component hover, whose hover is the component's, and for
 *       the style hover, whose hover is the button's, of the selection's item for the item hover (the selection
 *       itself when it is in none), and of the selected node for any other state; a runtime state on the selection,
 *       which the frame forces by its runtime mark (frame/bridge.ts RUNTIME_MARKS).
 */
export function forceTarget(state: string, selection: string | null, rootId: string | null, itemOf?: (nodeId: string) => string | null, fieldOf?: (nodeId: string) => string | null): ForceTarget {
  if (state === 'base' || state === 'invalid' || state === 'fieldInvalid' || state === 'optionFocus' || state === 'currentSlide' || POSITION_STATES.includes(state) || state === IN_EVEN || isTabsState(state)) {
    return { nodeId: null, kind: 'hover' };
  }
  if (state === MEDIA_FOCUS) {
    return { nodeId: selection, kind: 'mediaFocus' };
  }
  if (CONTROL_STATES[state] !== undefined) {
    return { nodeId: selection, kind: state === 'disabled' || state === 'pressed' ? state : 'focus' };
  }
  if (isRuntimeState(state)) {
    return { nodeId: selection, kind: state as RuntimeForceKind };
  }
  if (FIELD_STATES.includes(state)) {
    return { nodeId: selection === null ? null : (fieldOf?.(selection) ?? selection), kind: 'focusWithin' };
  }
  if (state === ITEM_HOVER || state === ITEM_FOCUS) {
    return { nodeId: selection === null ? null : (itemOf?.(selection) ?? selection), kind: state === ITEM_FOCUS ? 'focusWithin' : 'hover' };
  }
  if (state === SIBLING_HOVER) {
    return { nodeId: selection, kind: 'siblingHover' };
  }
  if (state === STYLE_FOCUS) {
    return { nodeId: rootId, kind: 'focus' };
  }
  if (state === FOCUS_INSIDE) {
    return { nodeId: selection, kind: 'focusWithin' };
  }
  return { nodeId: state === COMPONENT_HOVER || state === STYLE_HOVER ? rootId : selection, kind: 'hover' };
}

/**
 * @pre none.
 * @post Returns the key that identifies what a render of these inputs shows, a Structure mode draft included.
 */
function renderKey(variant: string, settings: Settings, repeat: number | null, states: ReadonlyArray<string>, draft: StructureDocument | null = null): string {
  return JSON.stringify([variant, repeat, [...states].sort()]) + canonicalJson(settings) + (draft === null ? '' : JSON.stringify(draft));
}

/**
 * The preview update logic (P4-CONTRACTS §4.4), independent of the DOM:
 * - a style effect patches the changed nodes' classes in the frame at once (TS-compiled), unless the node
 *   is a server node, then schedules the server render that reconciles; the variant root is patched too
 *   when its component group comes or goes (P9: the first or last component hover value of any node);
 * - a render effect, a repeat change or a preview-state change schedules the server render;
 * - the server render is debounced (debounceMs); a response is applied only while the state it rendered
 *   is still the current one and no later request was applied (stale responses are dropped by sequence);
 * - selection, hover, annotations, spacing, preview states and the forced state (forceTarget) are mirrored
 *   to the frame, and re-sent whenever the frame reports `ready` (E48);
 * - selection and hover from the frame go to the stores; selecting reveals the side panes (Q37);
 * - in Structure mode, a draft that differs from the applied document renders through `structure/preview` (its list
 *   previewing its own count of items), and the selection is the structure's (docs/specs/STRUCTURE-MODE.md §4.6);
 * - errors are collected for the pane, never rendered in the frame (Q29).
 *
 * @pre called in a component setup or an effect scope, with the boot store initialized and a preset loaded
 *      in the editor store.
 * @post Returns the sync; its watchers and timers stop when the scope is disposed.
 */
export function usePreviewSync(options: PreviewSyncOptions): PreviewSync {
  const boot = useBootStore();
  const editor = useEditorStore();
  const view = useViewStore();
  const structure = useStructureStore();
  const channel = options.channel;
  const debounceMs = options.debounceMs ?? RENDER_DEBOUNCE_MS;
  const readyTimeoutMs = options.readyTimeoutMs ?? READY_TIMEOUT_MS;
  const reconcileCheck = options.reconcileCheck ?? reconcileByDefault();
  const warn = options.warn ?? ((message: string, details: unknown) => console.warn(message, details));

  const ready = ref(false);
  const contentHeight = ref(0);
  const html = ref<string | null>(null);
  const notes = shallowRef<ReadonlyArray<PreviewNote>>([]);
  const renderProblem = shallowRef<PreviewProblem | null>(null);
  const frameProblem = shallowRef<PreviewProblem | null>(null);
  const bridgeProblem = shallowRef<PreviewProblem | null>(null);
  const foreign = ref<ForeignSelection | null>(null);
  const elsewhere = ref<ContextBlock | null>(null);
  const scheduled = ref(false);
  const inFlight = ref(0);

  let requestSeq = 0;
  let appliedSeq = 0;
  let timer: ReturnType<typeof setTimeout> | null = null;
  let readyTimer: ReturnType<typeof setTimeout> | null = null;
  let shownKey: string | null = null;
  let htmlKey: string | null = null;
  let serverNodes = new Set<string>();
  let disposed = false;
  const offs: Array<() => void> = [];

  const uid = editor.preset?.uid ?? null;
  const srcRepeat = view.effectiveRepeat;
  const srcStates = [...view.previewStates];
  const context = boot.context;
  const initialSrc = uid === null ? null : buildUrl(boot.urls.preview, uid, { editor: 1, repeat: srcRepeat, states: srcStates.length > 0 ? srcStates.join(',') : null, context: context?.value ?? null, slot: context?.slot ?? null });

  const component = computed<ComponentInfo>(() => ({ category: boot.manifest.category, rootId: boot.nodes[0]?.id ?? null, itemOf: boot.itemOf, fieldOf: boot.fieldOf }));
  const compileContext = (): NodeClassContext => ({ registry: boot.registry, presets: boot.allPresets, firstNodeId: boot.firstNodeId, component: component.value });
  const componentGrouped = computed<boolean>(() => editor.settings !== null && usesComponentHover(editor.settings, component.value.category, boot.registry));
  const containerSized = computed<boolean>(() => editor.settings !== null && usesContainerSize(editor.settings));
  const itemsGrouped = computed<string>(() => (editor.settings === null ? '' : groupedItems(boot.nodes, editor.settings, boot.itemOf, boot.registry).join(' ')));
  const fieldsGrouped = computed<string>(() => (editor.settings === null ? '' : groupedFields(boot.nodes, editor.settings, boot.fieldOf, boot.registry).join(' ')));
  // A button or link style's root takes the style group while an element of the style moves on its hover or focus (P13).
  const styleGrouped = computed<boolean>(
    () =>
      editor.settings !== null &&
      allowsStyleHover(component.value.category) &&
      Object.values(editor.settings.nodes).some((node) => STYLE_STATES.some((state) => usesState(node, state, boot.registry))),
  );

  /**
   * @pre none.
   * @post Returns the render request of the current editor and view state, or null without settings.
   */
  function request(): PreviewRequest | null {
    const settings = editor.settings;
    if (settings === null) {
      return null;
    }
    return {
      component: boot.component,
      variant: editor.variant,
      settings,
      repeat: view.effectiveRepeat,
      states: [...view.previewStates],
      presetUid: editor.preset?.uid ?? null,
      ...(context === null ? {} : { context: context.value, slot: context.slot }),
    };
  }

  /**
   * @pre none.
   * @post Returns the Structure mode draft the preview shows: the draft while it differs from the applied document in
   *       Structure mode, else null (the preset as it is).
   */
  function draftShown(): StructureDocument | null {
    return structure.mode === 'structure' && structure.dirty ? structure.draft : null;
  }

  /**
   * @pre none.
   * @post Returns the render key of the current state (null without settings).
   */
  function currentKey(): string | null {
    const req = request();
    return req === null || req.settings === undefined ? null : renderKey(req.variant ?? '', req.settings, req.repeat ?? null, req.states ?? [], draftShown());
  }

  /**
   * @pre none.
   * @post body is sent to the frame when its bridge is ready; returns whether it was.
   */
  function send(body: ParentMessageBody): boolean {
    return ready.value ? channel.send(body) : false;
  }

  // The selected element the frame outlines: the structure's in Structure mode, else the preset's.
  const selection = computed<string | null>(() => (structure.mode === 'structure' ? structure.selected : editor.selection));
  const spacingTarget = computed<string | null>(() => (view.spacing ? (view.hoverNodeId ?? editor.selection) : null));
  const forced = computed<ForceTarget>(() => forceTarget(view.state, editor.selection, component.value.rootId, component.value.itemOf, component.value.fieldOf));

  /**
   * @pre the bridge is ready.
   * @post The frame has the current annotations, outlines, spacing node, preview states and forced hover.
   */
  function sendView(): void {
    send({ type: 'annotations', on: view.annotations });
    send({ type: 'outline', nodeId: selection.value, mode: 'select' });
    send({ type: 'outline', nodeId: view.hoverNodeId, mode: 'hover' });
    send({ type: 'spacing', nodeId: spacingTarget.value });
    send({ type: 'states', states: [...view.previewStates] });
    send({ type: 'force', nodeId: forced.value.nodeId, kind: forced.value.kind });
  }

  /**
   * @pre none.
   * @post Returns true when node id must take the server path (manifest editor.serverNodes, or marked
   *       data-fl-server in the last server render, PV5).
   */
  function isServerNode(id: string): boolean {
    return boot.editorView.serverNodes.includes(id) || serverNodes.has(id);
  }

  /**
   * @pre none.
   * @post The frame got a `patch` with the TS-compiled classes of every listed node that exists, is not a
   *       server node, and compiles (the style-ref presets it needs are loaded first); nothing is sent when
   *       none qualifies or the frame is not ready.
   */
  async function patchNodes(ids: ReadonlyArray<string>): Promise<void> {
    const nodes = ids.map((id) => boot.node(id)).filter((node) => node !== null && !isServerNode(node.id));
    const refComponents = [...new Set(nodes.flatMap((node) => node?.styleRef ?? []))];
    if (refComponents.length > 0) {
      await Promise.all(refComponents.map((name) => boot.loadPresets(name)));
    }
    const settings = editor.settings;
    if (disposed || settings === null || !ready.value) {
      return;
    }
    const patch: Record<string, string> = {};
    for (const node of nodes) {
      if (node === null) {
        continue;
      }
      const result = compileNodeClasses(node, settings, compileContext());
      if (result.ok) {
        patch[node.id] = result.classes;
      }
    }
    if (Object.keys(patch).length > 0) {
      send({ type: 'patch', nodes: patch });
    }
  }

  /**
   * @pre settings are the settings html was rendered from.
   * @post In check mode, every mismatch between the client classes and html is reported through warn.
   */
  async function checkReconcile(settings: Settings, rendered: string): Promise<void> {
    await boot.loadReferencedPresets();
    if (disposed) {
      return;
    }
    const mismatches = compareRenderedClasses(rendered, clientNodeClasses(boot.nodes, settings, compileContext()));
    if (mismatches.length > 0) {
      warn(`[fields-library] Preview reconcile: ${mismatches.length} element(s) of ${boot.component} differ from the patched classes.`, mismatches);
    }
  }

  /**
   * @pre none.
   * @post When the frame is ready and does not already show the current state with its markup known: the
   *       current request is rendered by the server (API7), with the next request sequence number. The
   *       response is stale, and dropped, when the state changed since the request (a newer render is
   *       scheduled for it) or a later request was already applied. Otherwise a success replaces the
   *       frame's component, becomes the source view's markup and is reconcile-checked, and a failure
   *       becomes a render problem. Not ready: nothing (the `ready` handler catches up).
   */
  async function run(): Promise<void> {
    if (!ready.value || disposed) {
      return;
    }
    const req = request();
    if (req === null || req.settings === undefined) {
      return;
    }
    const settings = req.settings;
    const draft = draftShown();
    const key = renderKey(req.variant ?? '', settings, req.repeat ?? null, req.states ?? [], draft);
    if (key === shownKey && key === htmlKey) {
      return;
    }
    const seq = ++requestSeq;
    inFlight.value++;
    const result: Result<PreviewResult> = draft === null
      ? await boot.api().preview(req)
      : await boot.api().structurePreview({ component: req.component, document: draft, settings, states: req.states ?? [] });
    inFlight.value--;
    if (disposed || seq < appliedSeq || key !== currentKey()) {
      return;
    }
    appliedSeq = seq;
    if (!result.ok) {
      renderProblem.value = { source: 'render', message: result.errors.map((error) => error.message).join(' ') || `The preview failed (${result.status}).` };
      return;
    }
    const markup = typeof result.data?.html === 'string' ? result.data.html : null;
    if (markup === null) {
      renderProblem.value = { source: 'render', message: 'The preview answer holds no markup.' };
      return;
    }
    renderProblem.value = null;
    html.value = markup;
    notes.value = Object.freeze(Array.isArray(result.data.notes) ? [...result.data.notes] : []);
    serverNodes = serverNodesIn(markup);
    htmlKey = key;
    const mirrors = Array.isArray(result.data.mirrors) ? result.data.mirrors : [];
    if (send({ type: 'replace', html: markup, ...(mirrors.length > 0 ? { mirrors } : {}) })) {
      shownKey = key;
    }
    if (reconcileCheck) {
      await checkReconcile(settings, markup);
    }
  }

  /**
   * @pre none.
   * @post A server render runs debounceMs after the last call; an earlier pending one is superseded.
   */
  function schedule(): void {
    if (disposed) {
      return;
    }
    if (timer !== null) {
      clearTimeout(timer);
    }
    scheduled.value = true;
    timer = setTimeout(() => {
      timer = null;
      scheduled.value = false;
      void run();
    }, debounceMs);
  }

  /**
   * @pre none.
   * @post Any pending debounce is cancelled and a server render runs now.
   */
  async function renderNow(): Promise<void> {
    if (timer !== null) {
      clearTimeout(timer);
      timer = null;
    }
    scheduled.value = false;
    await run();
  }

  /**
   * @pre none.
   * @post When the frame is not showing the current state (or the source view needs markup it does not
   *       have), a render runs now.
   */
  function catchUp(): void {
    const key = currentKey();
    if (key !== null && (key !== shownKey || (view.sourceView && htmlKey !== key))) {
      void renderNow();
    }
  }

  offs.push(
    channel.on('ready', (message) => {
      ready.value = true;
      contentHeight.value = message.height;
      frameProblem.value = null;
      if (readyTimer !== null) {
        clearTimeout(readyTimer);
        readyTimer = null;
      }
      const saved = editor.saved?.settings ?? editor.settings;
      shownKey = saved === null ? null : renderKey(editor.variant, saved, srcRepeat, srcStates);
      sendView();
      catchUp();
    }),
    channel.on('height', (message) => {
      contentHeight.value = message.height;
    }),
    channel.on('select', (message) => {
      const own = message.component === boot.component && (message.presetUid === '' || message.presetUid === (editor.preset?.uid ?? ''));
      if (!own) {
        foreign.value = { component: message.component, presetUid: message.presetUid, nodeId: message.nodeId };
        return;
      }
      foreign.value = null;
      elsewhere.value = null;
      if (structure.mode === 'structure') {
        structure.select(structure.draft !== null && message.nodeId !== null && find(structure.draft.root, message.nodeId) !== null ? message.nodeId : null);
      } else {
        editor.select(message.nodeId);
      }
      view.revealPanes();
    }),
    channel.on('hover', (message) => {
      view.setHover(message.nodeId);
    }),
    channel.on('contextSelect', (message) => {
      elsewhere.value = { component: message.component, presetUid: message.presetUid, slot: message.slot, label: message.label };
    }),
    channel.on('layout', (message) => {
      view.setRendered(message.displays);
    }),
    channel.on('error', (message) => {
      bridgeProblem.value = { source: 'bridge', message: message.message };
    }),
  );

  watch(
    () => editor.revision,
    () => {
      const effect = editor.lastEffect;
      if (effect === null || effect.kind === 'meta') {
        return;
      }
      if (effect.kind === 'style') {
        void patchNodes(effect.nodeIds);
      }
      schedule();
    },
  );
  watch(
    () => [view.effectiveRepeat, [...view.previewStates].sort().join(',')],
    () => schedule(),
  );
  watch(
    () => view.previewStates.join(','),
    () => send({ type: 'states', states: [...view.previewStates] }),
  );
  watch(selection, (nodeId) => send({ type: 'outline', nodeId, mode: 'select' }));
  watch(
    () => JSON.stringify(draftShown()),
    () => schedule(),
  );
  watch(
    () => view.hoverNodeId,
    (nodeId) => send({ type: 'outline', nodeId, mode: 'hover' }),
  );
  watch(
    () => view.annotations,
    (on) => send({ type: 'annotations', on }),
  );
  watch(spacingTarget, (nodeId) => send({ type: 'spacing', nodeId }));
  watch(() => view.replay, (ask) => {
    if (ask !== null) {
      send({ type: 'replay', nodeId: ask.nodeId });
    }
  });
  watch(
    () => `${forced.value.kind} ${forced.value.nodeId ?? ''}`,
    () => send({ type: 'force', nodeId: forced.value.nodeId, kind: forced.value.kind }),
  );
  watch([componentGrouped, containerSized, styleGrouped], () => {
    const root = component.value.rootId;
    if (root !== null) {
      void patchNodes([root]);
    }
  });

  /**
   * @pre now and before list node ids, separated by spaces.
   * @post The nodes either lists are patched: an item or a form field takes or drops its group as the first or
   *       last item hover or field state value inside it comes or goes.
   */
  function patchGrouped(now: string, before: string): void {
    const ids = [...new Set([...now.split(' '), ...before.split(' ')])].filter((id) => id !== '');
    if (ids.length > 0) {
      void patchNodes(ids);
    }
  }
  watch(itemsGrouped, patchGrouped);
  watch(fieldsGrouped, patchGrouped);
  watch(
    () => view.sourceView,
    (on) => {
      if (on && ready.value) {
        catchUp();
      }
    },
  );

  onScopeDispose(() => {
    disposed = true;
    if (timer !== null) {
      clearTimeout(timer);
    }
    if (readyTimer !== null) {
      clearTimeout(readyTimer);
    }
    for (const off of offs) {
      off();
    }
  });

  return {
    initialSrc,
    ready,
    contentHeight,
    pending: computed(() => scheduled.value || inFlight.value > 0),
    html,
    notes,
    problems: computed(() => [renderProblem.value, frameProblem.value, bridgeProblem.value].filter((problem): problem is PreviewProblem => problem !== null)),
    foreign,
    elsewhere,
    request,
    schedule,
    renderNow,
    frameLoaded: () => {
      if (ready.value || disposed) {
        return;
      }
      if (readyTimer !== null) {
        clearTimeout(readyTimer);
      }
      readyTimer = setTimeout(() => {
        readyTimer = null;
        if (!ready.value) {
          frameProblem.value = { source: 'frame', message: 'The preview did not start. The page may have failed to render, or the session expired.' };
        }
      }, readyTimeoutMs);
    },
    frameReset: () => {
      ready.value = false;
      frameProblem.value = null;
      bridgeProblem.value = null;
    },
    dismissProblems: () => {
      renderProblem.value = null;
      frameProblem.value = null;
      bridgeProblem.value = null;
    },
  };
}
