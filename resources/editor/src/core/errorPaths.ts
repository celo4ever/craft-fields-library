import type { ApiMessage } from '../types/api';
import { NODE_KEYS, type NodeKey, SETTINGS_SECTIONS, type SettingsSection } from '../types/settings';

/** What an API message path points at (N11). Fields that do not apply are absent. */
export interface MessageTarget {
  /** `meta` for preset fields (name, handle, …), `request` for '' or anything unrecognized. */
  readonly section: SettingsSection | 'meta' | 'request';
  readonly nodeId?: string;
  readonly field?: NodeKey;
  readonly group?: string;
  /** The style-map key: `base`, a breakpoint, a state or `<bp>:<state>`; for `stateRefs`, a container state's. */
  readonly key?: string;
  /** The toggle, option, ref or sample name; the meta field; or the bg slot. */
  readonly name?: string;
}

/** An API message with its parsed target. */
export interface TargetedMessage extends ApiMessage {
  readonly target: MessageTarget;
}

const META_FIELDS = new Set(['name', 'handle', 'isDefault', 'variant', 'sortOrder', 'uid', 'component']);

/**
 * @pre nodeIds lists the node ids of the edited variant (ids may contain dots, e.g. `heading.title`).
 * @post Returns what path names. `settings.` is optional. A node path takes the longest known node id
 *       that the remainder starts with; without a known match the node id runs up to the first segment that
 *       is a node field (NODE_KEYS). `style.<group>[.<key>]`, `stateRefs.<key>` and `bg.<slot>` are split out.
 */
export function parseMessagePath(path: string, nodeIds: ReadonlyArray<string>): MessageTarget {
  const rest = path.startsWith('settings.') ? path.slice('settings.'.length) : path === 'settings' ? '' : path;
  if (rest === '') {
    return { section: 'request' };
  }
  const dot = rest.indexOf('.');
  const head = dot === -1 ? rest : rest.slice(0, dot);
  const tail = dot === -1 ? '' : rest.slice(dot + 1);

  if (!path.startsWith('settings') && META_FIELDS.has(head)) {
    return { section: 'meta', name: head };
  }
  if (!(SETTINGS_SECTIONS as ReadonlyArray<string>).includes(head)) {
    return { section: 'request' };
  }
  const section = head as SettingsSection;
  if (section !== 'nodes') {
    return tail === '' ? { section } : { section, name: tail.split('.')[0] ?? tail };
  }
  if (tail === '') {
    return { section };
  }

  let nodeId: string | null = null;
  for (const id of nodeIds) {
    if ((tail === id || tail.startsWith(`${id}.`)) && (nodeId === null || id.length > nodeId.length)) {
      nodeId = id;
    }
  }
  let after: string[];
  if (nodeId !== null) {
    after = tail === nodeId ? [] : tail.slice(nodeId.length + 1).split('.');
  } else {
    const segments = tail.split('.');
    const fieldAt = segments.findIndex((segment, i) => i > 0 && (NODE_KEYS as ReadonlyArray<string>).includes(segment));
    const cut = fieldAt === -1 ? segments.length : fieldAt;
    nodeId = segments.slice(0, cut).join('.');
    after = segments.slice(cut);
  }

  const [field, second, third] = after;
  if (field === undefined || !(NODE_KEYS as ReadonlyArray<string>).includes(field)) {
    return { section, nodeId };
  }
  const nodeField = field as NodeKey;
  if (nodeField === 'style') {
    return {
      section,
      nodeId,
      field: nodeField,
      ...(second !== undefined ? { group: second } : {}),
      ...(third !== undefined ? { key: after.slice(2).join('.') } : {}),
    };
  }
  if (nodeField === 'stateRefs' && second !== undefined) {
    return { section, nodeId, field: nodeField, key: after.slice(1).join('.') };
  }
  if (nodeField === 'bg' && second !== undefined) {
    return { section, nodeId, field: nodeField, name: second };
  }
  return { section, nodeId, field: nodeField };
}

/**
 * @pre as parseMessagePath.
 * @post Returns each message with its parsed target, in order.
 */
export function targetMessages(messages: ReadonlyArray<ApiMessage>, nodeIds: ReadonlyArray<string>): TargetedMessage[] {
  return messages.map((message) => ({ ...message, target: parseMessagePath(message.path, nodeIds) }));
}
