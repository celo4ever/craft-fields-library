/**
 * The preview `postMessage` protocol (P4-CONTRACTS §4.3). Every message is `{v: 1, type, …}`; each side
 * checks `event.source` and that `event.origin` equals the CP origin.
 */

export const PROTOCOL_VERSION = 1;

/** frame → parent: the bridge is up. */
export interface ReadyMessage {
  readonly v: 1;
  readonly type: 'ready';
  readonly height: number;
}

/** frame → parent: a click on a hooked element. */
export interface SelectMessage {
  readonly v: 1;
  readonly type: 'select';
  readonly nodeId: string;
  readonly component: string;
  readonly presetUid: string;
}

/** frame → parent: the pointer entered a hooked element, or left every one (null). */
export interface HoverMessage {
  readonly v: 1;
  readonly type: 'hover';
  readonly nodeId: string | null;
}

/** frame → parent: the document height changed. */
export interface HeightMessage {
  readonly v: 1;
  readonly type: 'height';
  readonly height: number;
}

/** frame → parent: how each hooked node lays out as rendered, its computed `display` by node id (the first
 *  element of a node), sent when it changes (P11: whether a node's parent is a flex or grid container). */
export interface LayoutMessage {
  readonly v: 1;
  readonly type: 'layout';
  readonly displays: Readonly<Record<string, string>>;
}

/** frame → parent: the bridge hit an error. */
export interface ErrorMessage {
  readonly v: 1;
  readonly type: 'error';
  readonly message: string;
}

/** frame → parent: in a page drawn around the edited block (docs/specs/PAGE-TEMPLATES.md §4.4), a click on another block:
 *  its component, preset, slot and their names. */
export interface ContextSelectMessage {
  readonly v: 1;
  readonly type: 'contextSelect';
  readonly component: string;
  readonly presetUid: string;
  readonly slot: string;
  readonly label: string;
}

export type FrameMessage = ReadyMessage | SelectMessage | HoverMessage | HeightMessage | LayoutMessage | ErrorMessage | ContextSelectMessage;

/** A block of the page on the edited preset elsewhere than the stage, and its markup drawn with the draft. */
export interface MirrorMarkup {
  readonly slot: string;
  readonly html: string;
}

/** parent → frame: swap the component root for this markup; in a page drawn around the edited block, the stage's
 *  markup, and each mirror's (by slot). */
export interface ReplaceMessage {
  readonly v: 1;
  readonly type: 'replace';
  readonly html: string;
  readonly mirrors?: ReadonlyArray<MirrorMarkup>;
}

/** parent → frame: set `class` = `data-fl-static` + these compiled classes, top-level component only. */
export interface PatchMessage {
  readonly v: 1;
  readonly type: 'patch';
  readonly nodes: Readonly<Record<string, string>>;
}

/** parent → frame: outline one node (null clears) as the selection or the hover. */
export interface OutlineMessage {
  readonly v: 1;
  readonly type: 'outline';
  readonly nodeId: string | null;
  readonly mode: 'select' | 'hover';
}

/** parent → frame: outlines and labels for every hooked node (E69). */
export interface AnnotationsMessage {
  readonly v: 1;
  readonly type: 'annotations';
  readonly on: boolean;
}

/** parent → frame: the margin and padding overlay for one node (E70), or none. */
export interface SpacingMessage {
  readonly v: 1;
  readonly type: 'spacing';
  readonly nodeId: string | null;
}

/** parent → frame: play one node's motion again (docs/specs/MOTION.md), the panel's Play. */
export interface ReplayMessage {
  readonly v: 1;
  readonly type: 'replay';
  readonly nodeId: string;
}

/** parent → frame: the preview states to pin with `data-fl-pinned`. */
export interface StatesMessage {
  readonly v: 1;
  readonly type: 'states';
  readonly states: ReadonlyArray<string>;
}

/** A runtime state the frame forces by setting the mark the runtime sets (frame/bridge.ts RUNTIME_MARKS). */
export type RuntimeForceKind = 'expanded' | 'inExpanded' | 'closed' | 'starting' | 'paused' | 'inPaused' | 'scrolled' | 'scrollHidden' | 'inScrolled' | 'stuck' | 'inStuck' | 'ended' | 'inEnded' | 'current' | 'loop' | 'backgroundVideo';

/**
 * What the frame forces on a node: its hover, its keyboard focus, its keyboard focus over an image (the mark of an
 * element that draws a picture set around it), the focus inside it (a form field's), disabled, another of its list's items
 * hovered, or a runtime state.
 */
export type ForceKind = 'hover' | 'focus' | 'mediaFocus' | 'focusWithin' | 'disabled' | 'pressed' | 'siblingHover' | RuntimeForceKind;

/** parent → frame: force one state on one node (PV8, optional; docs/integrations/FORMS-PRESET-LOOK.md). */
export interface ForceMessage {
  readonly v: 1;
  readonly type: 'force';
  readonly nodeId: string | null;
  readonly kind: ForceKind;
}

export type ParentMessage =
  | ReplaceMessage
  | PatchMessage
  | OutlineMessage
  | AnnotationsMessage
  | SpacingMessage
  | ReplayMessage
  | StatesMessage
  | ForceMessage;

export type FrameMessageType = FrameMessage['type'];
export type ParentMessageType = ParentMessage['type'];

/** The frame message of one type. */
export type FrameMessageOf<T extends FrameMessageType> = Extract<FrameMessage, { type: T }>;

/** The parent message of one type. */
export type ParentMessageOf<T extends ParentMessageType> = Extract<ParentMessage, { type: T }>;

/** A message without its `v`, as senders write it; the channel stamps the version. */
export type Unversioned<M> = M extends { readonly v: 1 } ? Omit<M, 'v'> : never;

export type ParentMessageBody = Unversioned<ParentMessage>;
export type FrameMessageBody = Unversioned<FrameMessage>;
