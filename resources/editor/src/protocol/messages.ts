import {
  type FrameMessage,
  type FrameMessageBody,
  PROTOCOL_VERSION,
  type ParentMessage,
  type ParentMessageBody,
} from '../types/protocol';

type Fields = Record<string, unknown>;

const isString = (value: unknown): value is string => typeof value === 'string';
const isNullableString = (value: unknown): boolean => value === null || typeof value === 'string';
const isFiniteNumber = (value: unknown): boolean => typeof value === 'number' && Number.isFinite(value);

/** The states the frame can force (ForceKind). */
const FORCE_KINDS: ReadonlyArray<string> = ['hover', 'focus', 'mediaFocus', 'focusWithin', 'disabled', 'pressed', 'siblingHover', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current', 'loop', 'backgroundVideo'];

/** Payload checks per frame → parent type. */
const FRAME_CHECKS: Readonly<Record<FrameMessage['type'], (m: Fields) => boolean>> = {
  ready: (m) => isFiniteNumber(m.height),
  select: (m) => isString(m.nodeId) && isString(m.component) && isString(m.presetUid),
  hover: (m) => isNullableString(m.nodeId),
  height: (m) => isFiniteNumber(m.height),
  layout: (m) => typeof m.displays === 'object' && m.displays !== null && !Array.isArray(m.displays) && Object.values(m.displays).every(isString),
  error: (m) => isString(m.message),
  contextSelect: (m) => isString(m.component) && isString(m.presetUid) && isString(m.slot) && isString(m.label),
};

/** Payload checks per parent → frame type. */
const PARENT_CHECKS: Readonly<Record<ParentMessage['type'], (m: Fields) => boolean>> = {
  replace: (m) => isString(m.html) && (m.mirrors === undefined || (Array.isArray(m.mirrors) && m.mirrors.every((mirror) => typeof mirror === 'object' && mirror !== null && isString((mirror as Fields).slot) && isString((mirror as Fields).html)))),
  patch: (m) => typeof m.nodes === 'object' && m.nodes !== null && !Array.isArray(m.nodes) && Object.values(m.nodes).every(isString),
  outline: (m) => isNullableString(m.nodeId) && (m.mode === 'select' || m.mode === 'hover'),
  annotations: (m) => typeof m.on === 'boolean',
  spacing: (m) => isNullableString(m.nodeId),
  replay: (m) => isString(m.nodeId),
  states: (m) => Array.isArray(m.states) && m.states.every(isString),
  force: (m) => isNullableString(m.nodeId) && typeof m.kind === 'string' && FORCE_KINDS.includes(m.kind),
};

/**
 * @pre none.
 * @post Returns data as a fields object when it is `{v: 1, type: <string>, …}`, else null.
 */
function versioned(data: unknown): (Fields & { type: string }) | null {
  if (typeof data !== 'object' || data === null || Array.isArray(data)) {
    return null;
  }
  const fields = data as Fields;
  return fields.v === PROTOCOL_VERSION && typeof fields.type === 'string' ? (fields as Fields & { type: string }) : null;
}

/**
 * @pre none.
 * @post Returns data typed as a FrameMessage when it is a version-1 frame → parent message with a valid
 *       payload (§4.3), else null.
 */
export function parseFrameMessage(data: unknown): FrameMessage | null {
  const fields = versioned(data);
  if (fields === null || !Object.hasOwn(FRAME_CHECKS, fields.type)) {
    return null;
  }
  return FRAME_CHECKS[fields.type as FrameMessage['type']](fields) ? (fields as unknown as FrameMessage) : null;
}

/**
 * @pre none.
 * @post Returns data typed as a ParentMessage when it is a version-1 parent → frame message with a valid
 *       payload (§4.3), else null. The in-frame bridge uses it.
 */
export function parseParentMessage(data: unknown): ParentMessage | null {
  const fields = versioned(data);
  if (fields === null || !Object.hasOwn(PARENT_CHECKS, fields.type)) {
    return null;
  }
  return PARENT_CHECKS[fields.type as ParentMessage['type']](fields) ? (fields as unknown as ParentMessage) : null;
}

/**
 * @pre none.
 * @post Returns body stamped with the protocol version.
 */
export function stampParent(body: ParentMessageBody): ParentMessage {
  return { ...body, v: PROTOCOL_VERSION } as ParentMessage;
}

/**
 * @pre none.
 * @post Returns body stamped with the protocol version.
 */
export function stampFrame(body: FrameMessageBody): FrameMessage {
  return { ...body, v: PROTOCOL_VERSION } as FrameMessage;
}
