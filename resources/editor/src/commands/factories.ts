import { mergeEffects } from './history';
import type { Command, CommandContext, CommandEffect } from './types';
import { splitTokens } from '../core/compile';
import { moveStateVariant } from '../core/extraConflicts';
import { lookupGroup, parseStyleKey } from '../core/normalize';
import { CONTAINER_STATES } from '../core/states';
import { styleMap } from '../core/styleValue';
import type { StyleValue } from '../core/types';
import { selfDependents } from '../core/visibleWhen';
import type { PresetMeta, PresetMetaField } from '../types/preset';
import type { BgSlot, NodeSettingsDraft, SettingsDraft, StyleScope } from '../types/settings';

const RENDER: CommandEffect = { kind: 'render' };
const META: CommandEffect = { kind: 'meta' };

/**
 * @pre none.
 * @post Returns the style effect of one node.
 */
function styleEffect(nodeId: string): CommandEffect {
  return { kind: 'style', nodeIds: [nodeId] };
}

/**
 * @pre scope.bp is a breakpoint key; scope.state a state key, 'base' or null.
 * @post Returns the style-map key of scope: `base`, `<bp>`, `<state>` or `<bp>:<state>`.
 */
export function scopeKey(scope: StyleScope): string {
  const state = scope.state === null || scope.state === 'base' || scope.state === '' ? null : scope.state;
  const bp = scope.bp === '' ? 'base' : scope.bp;
  if (bp === 'base') {
    return state ?? 'base';
  }
  return state === null ? bp : `${bp}:${state}`;
}

/**
 * @pre none.
 * @post Returns draft.nodes[nodeId], creating an empty node when absent.
 */
function nodeDraft(draft: SettingsDraft, nodeId: string): NodeSettingsDraft {
  const existing = draft.nodes[nodeId];
  if (existing !== undefined) {
    return existing;
  }
  const created: NodeSettingsDraft = {};
  draft.nodes[nodeId] = created;
  return created;
}

/**
 * @pre none.
 * @post Returns a fresh copy of styleMap(value), to write into.
 */
function asMap(value: StyleValue | undefined): Record<string, string> {
  return { ...styleMap(value) };
}

/**
 * @pre none.
 * @post group's map on node holds valueKey at key (or no entry for null); an emptied group is removed.
 */
function writeStyle(node: NodeSettingsDraft, group: string, key: string, valueKey: string | null): void {
  const style = node.style ?? {};
  const map = asMap(style[group]);
  if (valueKey === null || valueKey === '') {
    delete map[key];
  } else {
    map[key] = valueKey;
  }
  if (Object.keys(map).length === 0) {
    delete style[group];
  } else {
    style[group] = map;
  }
  node.style = style;
}

/**
 * Sets one style value of a node.
 *
 * @pre scope names a breakpoint and/or state the group accepts (the store rejects the result otherwise).
 * @post Returns the command writing valueKey at scopeKey(scope) of node.style[group]; key
 *       `style:<node>:<group>:<scope>`, so a slider drag coalesces.
 */
export function setStyle(nodeId: string, group: string, scope: StyleScope, valueKey: string): Command {
  const key = scopeKey(scope);
  return {
    key: `style:${nodeId}:${group}:${key}`,
    label: `Set ${group} (${key})`,
    effect: styleEffect(nodeId),
    apply: (draft) => writeStyle(nodeDraft(draft, nodeId), group, key, valueKey),
  };
}

/**
 * Applies several style edits of one node at one scope as one undoable change (box model, E35).
 *
 * @pre every edit's group accepts scope (the store rejects the result otherwise).
 * @post Returns the command writing each edit's value (null clears) at scopeKey(scope) of node.style[group],
 *       in order; key `styles:<node>:<groups>:<scope>`.
 */
export function setStyles(nodeId: string, scope: StyleScope, edits: ReadonlyArray<{ readonly group: string; readonly value: string | null }>): Command {
  const key = scopeKey(scope);
  const groups = edits.map((edit) => edit.group).join(',');
  return {
    key: `styles:${nodeId}:${groups}:${key}`,
    label: `Set ${groups} (${key})`,
    effect: styleEffect(nodeId),
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      for (const edit of edits) {
        writeStyle(node, edit.group, key, edit.value);
      }
    },
  };
}

/**
 * Runs several commands as one undoable change (a hover value with the default transition, P7).
 *
 * @pre commands is not empty; each would be valid on the draft the previous ones leave.
 * @post Returns the command applying commands in order, with key and label, and the effect covering all of
 *       theirs (mergeEffects).
 */
export function combine(key: string, label: string, commands: ReadonlyArray<Command>): Command {
  const effect = commands.map((command) => command.effect).reduce((a, b) => mergeEffects(a, b));
  return {
    key,
    label,
    effect,
    apply: (draft, ctx) => {
      for (const command of commands) {
        command.apply(draft, ctx);
      }
    },
  };
}

/**
 * Clears every scope of one style group of a node (a whole-value reset, such as the Visible on row's).
 *
 * @pre none.
 * @post Returns the command removing node.style[group] entirely; key `clearGroup:<node>:<group>`.
 */
export function clearGroup(nodeId: string, group: string): Command {
  return {
    key: `clearGroup:${nodeId}:${group}`,
    label: `Clear ${group}`,
    effect: styleEffect(nodeId),
    apply: (draft) => {
      const style = nodeDraft(draft, nodeId).style;
      if (style !== undefined) {
        delete style[group];
      }
    },
  };
}

/**
 * Clears some keys of one style group of a node as one undoable change (the panel's Clear of the inactive
 * values it lists, which may hold keys the registry no longer parses).
 *
 * @pre none.
 * @post Returns the command removing each of keys from node.style[group] (the group when emptied); key
 *       `clearKeys:<node>:<group>:<keys>`.
 */
export function clearStyleKeys(nodeId: string, group: string, keys: ReadonlyArray<string>): Command {
  return {
    key: `clearKeys:${nodeId}:${group}:${keys.join(',')}`,
    label: `Clear ${group}`,
    effect: styleEffect(nodeId),
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      for (const key of keys) {
        writeStyle(node, group, key, null);
      }
    },
  };
}

/**
 * Replaces the whole value of one style group of a node (the Visible on chips and the tree's eye, P8, which
 * may change several breakpoints at once).
 *
 * @pre value is null or a value the group accepts (the store rejects the result otherwise).
 * @post Returns the command setting node.style[group] to value, or removing it for null; key
 *       `groupValue:<node>:<group>:<value as JSON>`, so each click is its own undo step.
 */
export function setGroupValue(nodeId: string, group: string, value: StyleValue | null): Command {
  return {
    key: `groupValue:${nodeId}:${group}:${JSON.stringify(value)}`,
    label: value === null ? `Clear ${group}` : `Set ${group}`,
    effect: styleEffect(nodeId),
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      const style = node.style ?? {};
      if (value === null) {
        delete style[group];
      } else {
        style[group] = typeof value === 'string' ? value : { ...value };
      }
      node.style = style;
    },
  };
}

/**
 * Clears one style value of a node.
 *
 * @pre none.
 * @post Returns the command removing scopeKey(scope) from node.style[group]; the group goes when emptied.
 */
export function clearStyle(nodeId: string, group: string, scope: StyleScope): Command {
  const key = scopeKey(scope);
  return {
    key: `style:${nodeId}:${group}:${key}`,
    label: `Clear ${group} (${key})`,
    effect: styleEffect(nodeId),
    apply: (draft) => writeStyle(nodeDraft(draft, nodeId), group, key, null),
  };
}

/**
 * @pre ctx.registry knows the breakpoints and states.
 * @post Returns the keys of map whose breakpoint is bp: for `base`, `base` and the bare state keys; for
 *       another breakpoint, `<bp>` and `<bp>:<state>`.
 */
function keysAtBreakpoint(map: Readonly<Record<string, string>>, bp: string, ctx: CommandContext): string[] {
  return Object.keys(map).filter((key) => {
    const parsed = parseStyleKey(key, ctx.registry);
    if (parsed === null) {
      return false;
    }
    return (parsed.breakpoint?.key ?? 'base') === bp;
  });
}

/**
 * Clears a group and its dependents at one breakpoint (a `display.groups.<g>.clearsDependents` group, such
 * as containerDisplay: Q12), as one undoable change.
 *
 * @pre bp is a registry breakpoint key.
 * @post Returns the command removing, at breakpoint bp only (with its state combinations), the values of
 *       group and of every group whose visibleWhen tests group on the node itself (selfDependents); other
 *       breakpoints keep theirs; key `dependents:<node>:<group>:<bp>`, label `Clear <name> (<bp>)`.
 */
export function clearWithDependentsAt(nodeId: string, group: string, bp: string, name: string = group): Command {
  const scope = bp === '' ? 'base' : bp;
  return {
    key: `dependents:${nodeId}:${group}:${scope}`,
    label: `Clear ${name} (${scope})`,
    effect: styleEffect(nodeId),
    apply: (draft, ctx) => {
      const node = draft.nodes[nodeId];
      if (node?.style === undefined) {
        return;
      }
      for (const cleared of [group, ...selfDependents(ctx.registry, group)]) {
        const value = node.style[cleared];
        if (value === undefined) {
          continue;
        }
        const map = asMap(value);
        for (const key of keysAtBreakpoint(map, scope, ctx)) {
          writeStyle(node, cleared, key, null);
        }
      }
    },
  };
}

/**
 * Moves a node's values from one state to another (P9: "Activates on" This element ⇄ The component), as one
 * undoable change, so a node's hover is either the element's or the component's.
 *
 * @pre from and to are distinct registry state keys.
 * @post Returns the command that, on node nodeId, moves every style value at `from` to `to` and every value at
 *       `<bp>:from` to `<bp>:to`, for each group that takes `to` (a group that does not keeps its value); a
 *       value already at the target key is replaced by the moved one. The node's extra tokens that carry from's
 *       variant carry to's instead, a token equal to an earlier one dropped. A style preset it takes at from
 *       (stateRefs, P10) moves to to, and goes when to is no container state. The store canonicalizes the key
 *       order. Base values, the background images and the other states are left alone. Key
 *       `moveState:<node>:<from>:<to>`, label `Move <from> values to <to>`.
 */
export function moveState(nodeId: string, from: string, to: string): Command {
  return {
    key: `moveState:${nodeId}:${from}:${to}`,
    label: `Move ${from} values to ${to}`,
    effect: styleEffect(nodeId),
    apply: (draft, ctx) => {
      const node = draft.nodes[nodeId];
      if (node === undefined || from === to) {
        return;
      }
      for (const [group, value] of Object.entries(node.style ?? {})) {
        if (typeof value === 'string' || !(lookupGroup(ctx.registry, group)?.states.includes(to) ?? false)) {
          continue;
        }
        const map = asMap(value);
        for (const key of Object.keys(map)) {
          const parsed = parseStyleKey(key, ctx.registry);
          if (parsed?.state?.key !== from) {
            continue;
          }
          const target = scopeKey({ bp: parsed.breakpoint?.key ?? 'base', state: to });
          const moved = map[key];
          writeStyle(node, group, key, null);
          if (moved !== undefined) {
            writeStyle(node, group, target, moved);
          }
        }
      }
      if (node.extra !== undefined) {
        const tokens: string[] = [];
        for (const token of splitTokens(node.extra)) {
          const moved = moveStateVariant(token, from, to, ctx.registry);
          if (!tokens.includes(moved)) {
            tokens.push(moved);
          }
        }
        node.extra = tokens.join(' ');
      }
      // The style it takes while hovered moves with its values (P10); a state no container has drops it.
      if (node.stateRefs !== undefined) {
        const refs: Record<string, string> = {};
        for (const [key, uid] of Object.entries(node.stateRefs)) {
          const parsed = parseStyleKey(key, ctx.registry);
          const moved = parsed?.state?.key === from ? scopeKey({ bp: parsed.breakpoint?.key ?? 'base', state: to }) : key;
          if (parsed?.state?.key !== from || CONTAINER_STATES.includes(to)) {
            refs[moved] = uid;
          }
        }
        if (Object.keys(refs).length === 0) {
          delete node.stateRefs;
        } else {
          node.stateRefs = refs;
        }
      }
    },
  };
}

/**
 * Replaces a node's extra class tokens (the Advanced box).
 *
 * @pre none.
 * @post Returns the command setting node.extra to the tokens joined by single spaces, or removing it when
 *       there are none; key `extra:<node>`, so typing coalesces.
 */
export function setExtra(nodeId: string, tokens: string | ReadonlyArray<string>): Command {
  const value = (typeof tokens === 'string' ? splitTokens(tokens) : tokens.flatMap((token) => splitTokens(token))).join(' ');
  return {
    key: `extra:${nodeId}`,
    label: 'Edit extra classes',
    effect: styleEffect(nodeId),
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      if (value === '') {
        delete node.extra;
      } else {
        node.extra = value;
      }
    },
  };
}

/**
 * Sets or clears a node's style preset reference.
 *
 * @pre the node has styleRef (the store rejects the result otherwise).
 * @post Returns the command setting node.ref to uid, or removing it for null or ''.
 */
export function setRef(nodeId: string, uid: string | null): Command {
  return {
    key: `ref:${nodeId}`,
    label: uid === null || uid === '' ? 'Remove style' : 'Pick style',
    effect: RENDER,
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      if (uid === null || uid === '') {
        delete node.ref;
      } else {
        node.ref = uid;
      }
    },
  };
}

/**
 * Chooses a text's HTML tag (P12): semantics only, so the classes stay the same and the server render shows it.
 *
 * @pre tag is one of the node's tag choices (core/manifest tagChoices); manifestTag is its manifest tag (the
 *      store rejects the result otherwise).
 * @post Returns the command setting node.tag to tag; the manifest's tag, or null, clears it.
 */
export function setNodeTag(nodeId: string, tag: string | null, manifestTag: string): Command {
  return {
    key: `tag:${nodeId}`,
    label: 'Change the HTML tag',
    effect: RENDER,
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      if (tag === null || tag === '' || tag === manifestTag) {
        delete node.tag;
      } else {
        node.tag = tag;
      }
    },
  };
}

/**
 * Picks or clears the style preset a node takes while its item or component is hovered (P10).
 *
 * @pre key is a style key of a container state (`itemHover`, `lg:itemHover`, `groupHover`); the node takes
 *      a style reference (the store rejects the result otherwise).
 * @post Returns the command setting node.stateRefs[key] to uid; null clears it (the node keeps its own style
 *       there), and stateRefs goes when it holds none.
 */
export function setStateRef(nodeId: string, key: string, uid: string | null): Command {
  return {
    key: `stateRef:${nodeId}:${key}`,
    label: uid === null || uid === '' ? 'Keep the style on hover' : 'Pick the style on hover',
    effect: RENDER,
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      const refs = { ...(node.stateRefs ?? {}) };
      if (uid === null || uid === '') {
        delete refs[key];
      } else {
        refs[key] = uid;
      }
      if (Object.keys(refs).length === 0) {
        delete node.stateRefs;
      } else {
        node.stateRefs = refs;
      }
    },
  };
}

/**
 * Sets or clears one background image slot of a node.
 *
 * @pre the node accepts a background (the store rejects the result otherwise).
 * @post Returns the command setting node.bg[slot] to uid (null clears it); bg goes when both slots are null.
 */
export function setBg(nodeId: string, slot: BgSlot, uid: string | null): Command {
  return {
    key: `bg:${nodeId}:${slot}`,
    label: uid === null || uid === '' ? 'Remove background image' : 'Pick background image',
    effect: RENDER,
    apply: (draft) => {
      const node = nodeDraft(draft, nodeId);
      const bg = { image: node.bg?.image ?? null, hover: node.bg?.hover ?? null };
      bg[slot] = uid === '' ? null : uid;
      if (bg.image === null && bg.hover === null) {
        delete node.bg;
      } else {
        node.bg = bg;
      }
    },
  };
}

/**
 * @pre name is a manifest toggle.
 * @post Returns the command setting toggles[name] to on.
 */
export function setToggle(name: string, on: boolean): Command {
  return {
    key: `toggle:${name}`,
    label: `Turn ${name} ${on ? 'on' : 'off'}`,
    effect: RENDER,
    apply: (draft) => {
      draft.toggles[name] = on;
    },
  };
}

/**
 * @pre name is a manifest option and value one of its values.
 * @post Returns the command setting options[name] to value.
 */
export function setOption(name: string, value: string): Command {
  return {
    key: `option:${name}`,
    label: `Set ${name}`,
    effect: RENDER,
    apply: (draft) => {
      draft.options[name] = value;
    },
  };
}

/**
 * @pre none.
 * @post Sets map[name] to uid, or removes it for null or ''.
 */
function writeUid(map: Record<string, string>, name: string, uid: string | null): void {
  if (uid === null || uid === '') {
    delete map[name];
  } else {
    map[name] = uid;
  }
}

/**
 * @pre name is a manifest sample; uid is an asset uid, or a form handle for a form sample.
 * @post Returns the command setting samples[name] to it, or removing it for null.
 */
export function setSample(name: string, uid: string | null): Command {
  return {
    key: `sample:${name}`,
    label: uid === null || uid === '' ? `Remove ${name} sample` : `Pick ${name} sample`,
    effect: RENDER,
    apply: (draft) => writeUid(draft.samples, name, uid),
  };
}

/**
 * @pre name is a manifest ref (testimonials `card`).
 * @post Returns the command setting refs[name] to the preset uid, or removing it for null.
 */
export function setRefs(name: string, uid: string | null): Command {
  return {
    key: `refs:${name}`,
    label: uid === null || uid === '' ? `Remove ${name}` : `Pick ${name}`,
    effect: RENDER,
    apply: (draft) => writeUid(draft.refs, name, uid),
  };
}

/**
 * Edits the preset name, handle or default flag.
 *
 * @pre none.
 * @post Returns the command setting meta[field] to value; it leaves the settings alone; key
 *       `meta:<field>`, so typing coalesces.
 */
export function setMeta<F extends PresetMetaField>(field: F, value: PresetMeta[F]): Command {
  return {
    key: `meta:${field}`,
    label: `Edit ${field}`,
    effect: META,
    apply: () => undefined,
    applyMeta: (meta) => {
      meta[field] = value;
    },
  };
}
