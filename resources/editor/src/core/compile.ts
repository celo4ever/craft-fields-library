import { InvalidValueError, classFor, lookupGroup, neutralValue, normalizeStyle, parseStyleKey } from './normalize';
import { registryPattern } from './pattern';
import { ANIMATED, AT_ONCE_STATES, REF_STATES } from './states';
import { styleEntries } from './styleValue';
import type { GroupDef, RefResolver, Registry, StyleNode, StyleValue } from './types';

/** A run of ASCII whitespace as WHATWG Infra defines it: TAB, LF, FF, CR and SPACE. */
const ASCII_WHITESPACE_RUN = /[\t\n\f\r ]+/;

/**
 * The groups that time a transition (PHP `Compiler::TIMING_GROUPS`). A node whose transition is «Only what changes» while
 * its states change nothing takes none of them: a duration alone transitions every property (transition-property's
 * initial value is all).
 */
const TIMING_GROUPS: ReadonlyArray<string> = ['transitionDuration', 'transitionEase', 'transitionDelay'];

/**
 * @pre none.
 * @post Returns the substrings of value separated by runs of ASCII whitespace (TAB, LF, FF, CR, SPACE), in order,
 *       with empty strings removed.
 */
export function splitTokens(value: string): string[] {
  return value.split(ASCII_WHITESPACE_RUN).filter((token) => token !== '');
}

/**
 * @pre path names the node field value was read from.
 * @post Returns '' for null or undefined and value itself for a string; throws InvalidValueError at path otherwise.
 */
function optionalString(value: unknown, path: string): string {
  if (value === null || value === undefined) {
    return '';
  }
  if (typeof value !== 'string') {
    throw new InvalidValueError(path, `The ${path} field must be a string or null.`);
  }
  return value;
}

/**
 * @pre none.
 * @post Returns the tokens in order, keeping only the first occurrence of each.
 */
function uniqueKeepFirst(tokens: ReadonlyArray<string>): string[] {
  return [...new Set(tokens)];
}

/**
 * @pre group is a range group of registry; value is its canonical value.
 * @post Returns, for each run of consecutive breakpoints sharing a value other than the neutral one (each breakpoint
 *       taking the value set at it or below it, the neutral value below base), that value's tokens under the run's
 *       range: the first breakpoint's prefix unless the run starts at base, then `max-<next>:` for the breakpoint
 *       after the run unless the run reaches the last (`md:max-lg:hidden!`), as Compiler::rangeTokens (P8).
 */
function rangeTokens(group: GroupDef, value: StyleValue, registry: Registry): string[] {
  const entries = new Map(styleEntries(value));
  const bps = registry.breakpoints;
  const effective: Array<string | null> = [];
  let current = neutralValue(group);
  for (const bp of bps) {
    current = entries.get(bp.key) ?? current;
    effective.push(current);
  }
  const tokens: string[] = [];
  const last = bps.length - 1;
  for (let start = 0, end = 0; start <= last; start = end + 1) {
    end = start;
    while (end < last && effective[end + 1] === effective[start]) {
      end++;
    }
    const next = bps[end + 1];
    const prefix = (bps[start]?.prefix ?? '') + (end < last && next !== undefined ? `max-${next.prefix.replace(/:$/, '')}:` : '');
    const valueKey = effective[start] ?? null;
    for (const token of splitTokens(valueKey === null ? '' : (classFor(group, valueKey) ?? ''))) {
      tokens.push(prefix + token);
    }
  }
  return tokens;
}

/**
 * @pre groups are registry groups the node emitted tokens for.
 * @post Returns true when the match pattern of one of groups accepts token (registryPattern).
 */
function replaced(token: string, groups: ReadonlyArray<string>, registry: Registry): boolean {
  return groups.some((name) => {
    const match = lookupGroup(registry, name)?.match ?? null;
    return match !== null && registryPattern(match)?.test(token) === true;
  });
}

/**
 * @pre base is the style node of the node's resolved ref; resolveRef as compileNode.
 * @post Returns, for each stateRefs key whose uid resolves, that preset's appearance tokens (its values in every
 *       state of the appearance groups) under the key's prefix (`lg:group-hover/item:bg-white`); where base sets
 *       a group in a state that preset leaves unset, the preset's base value of the group takes that state too,
 *       so the base style's own hover never shows through (PHP `Compiler::stateRefTokens()`); throws
 *       InvalidValueError for a malformed map or a key no container state has.
 */
function stateRefTokens(stateRefs: unknown, base: StyleNode, registry: Registry, resolveRef: RefResolver): string[] {
  if (stateRefs === undefined || stateRefs === null) {
    return [];
  }
  if (typeof stateRefs !== 'object' || Array.isArray(stateRefs)) {
    throw new InvalidValueError('stateRefs', 'The stateRefs must be a map of state key => preset uid.');
  }
  const tokens: string[] = [];
  const baseStyle = normalizeStyle(base.style ?? {}, registry);
  for (const [key, uid] of Object.entries(stateRefs as Record<string, unknown>)) {
    const parsed = parseStyleKey(key, registry);
    if (parsed === null || parsed.state === null || !REF_STATES.includes(parsed.state.key)) {
      throw new InvalidValueError(`stateRefs.${key}`, `"${key}" is no state a style preset applies under.`);
    }
    const preset = typeof uid === 'string' && uid !== '' ? resolveRef(uid) : null;
    if (preset === null || preset === undefined) {
      continue;
    }
    const prefix = (parsed.breakpoint?.prefix ?? '') + parsed.state.prefix;
    const style = normalizeStyle(preset.style ?? {}, registry);
    const groups = [...new Set([...Object.keys(style), ...Object.keys(baseStyle)])];
    for (const groupName of registry.order) {
      const group = lookupGroup(registry, groupName);
      if (!groups.includes(groupName) || group === null || !group.appearance) {
        continue;
      }
      const own = Object.hasOwn(style, groupName) ? style[groupName] : undefined;
      const entries = new Map(own === undefined ? [] : styleEntries(own));
      const baseValue = Object.hasOwn(baseStyle, groupName) ? baseStyle[groupName] : undefined;
      for (const [baseKey] of baseValue === undefined ? [] : styleEntries(baseValue)) {
        const baseParsed = parseStyleKey(baseKey, registry);
        const ownBase = entries.get('base');
        if (baseParsed?.state !== null && baseParsed?.state !== undefined && !entries.has(baseKey) && ownBase !== undefined) {
          entries.set(baseKey, ownBase);
        }
      }
      for (const [entryKey, valueKey] of entries) {
        const entryParsed = parseStyleKey(entryKey, registry);
        const cls = classFor(group, valueKey);
        if (entryParsed === null || cls === null) {
          continue;
        }
        const entryPrefix = (entryParsed.breakpoint?.prefix ?? '') + (entryParsed.state?.prefix ?? '');
        for (const token of splitTokens(cls)) {
          tokens.push(prefix + entryPrefix + token);
        }
      }
    }
  }
  return tokens;
}

/**
 * @pre groupName names a group of registry; key is a style key.
 * @post Returns the CSS properties a value of the group under key animates, as PHP `Registry::animatedBy()`: its
 *       `animates` when key is a state outside AT_ONCE_STATES that the group animates in; [] otherwise.
 */
function animatedBy(groupName: string, key: string, registry: Registry): ReadonlyArray<string> {
  const group = lookupGroup(registry, groupName);
  const state = parseStyleKey(key, registry)?.state?.key ?? null;
  if (group === null || state === null || AT_ONCE_STATES.includes(state) || (group.animatesIn != null && !group.animatesIn.includes(state))) {
    return [];
  }
  return group.animates ?? [];
}

/**
 * @pre node's ref and stateRefs are well formed (compileInChain checked them); resolveRef and chain as compileInChain.
 * @post Returns the groups whose values animate under a state the node or its resolved ref sets, as PHP
 *       `Compiler::animatedGroups()`: the ref's, each stateRefs preset's appearance groups under its key, and the
 *       node's own (its appearance groups only while no ref resolves).
 */
function animatedGroups(node: StyleNode, registry: Registry, resolveRef: RefResolver | null, chain: ReadonlyArray<string>): Set<string> {
  let groups = new Set<string>();
  const mark = (group: string, key: string): void => {
    if (animatedBy(group, key, registry).length > 0) {
      groups.add(group);
    }
  };
  const ref = typeof node.ref === 'string' ? node.ref : '';
  const refNode: unknown = ref !== '' && resolveRef !== null && !chain.includes(ref) ? resolveRef(ref) : null;
  const resolved = refNode !== null && typeof refNode === 'object';
  if (resolved && resolveRef !== null) {
    groups = animatedGroups(refNode as StyleNode, registry, resolveRef, [...chain, ref]);
    const stateRefs = node.stateRefs !== null && typeof node.stateRefs === 'object' ? (node.stateRefs as Record<string, unknown>) : {};
    for (const [key, uid] of Object.entries(stateRefs)) {
      const preset: unknown = typeof uid === 'string' && uid !== '' ? resolveRef(uid) : null;
      const style = preset !== null && typeof preset === 'object' ? (preset as StyleNode).style : undefined;
      for (const group of Object.keys(style ? normalizeStyle(style, registry) : {})) {
        if (lookupGroup(registry, group)?.appearance === true) {
          mark(group, key);
        }
      }
    }
  }
  for (const [group, value] of Object.entries(normalizeStyle(node.style ?? {}, registry))) {
    if (resolved && lookupGroup(registry, group)?.appearance === true) {
      continue;
    }
    for (const [key] of styleEntries(value)) {
      mark(group, key);
    }
  }
  return groups;
}

/**
 * @pre as animatedGroups.
 * @post Returns the CSS properties the node's states change, in registry order, each once (PHP `Compiler::animated()`).
 */
function animated(node: StyleNode, registry: Registry, resolveRef: RefResolver | null, chain: ReadonlyArray<string>): string[] {
  const groups = animatedGroups(node, registry, resolveRef, chain);
  return [...new Set(registry.order.filter((group) => groups.has(group)).flatMap((group) => lookupGroup(registry, group)?.animates ?? []))];
}

/**
 * @pre as animatedGroups.
 * @post Returns whether the node's transition is «Only what changes» (ANIMATED): its own value, else the one its
 *       resolved ref draws with; false when neither sets one (PHP `Compiler::changesOnly()`).
 */
function changesOnly(node: StyleNode, registry: Registry, resolveRef: RefResolver | null, chain: ReadonlyArray<string>): boolean {
  const own = normalizeStyle(node.style ?? {}, registry).transition;
  const group = lookupGroup(registry, 'transition');
  if (own !== undefined) {
    return group !== null && styleEntries(own).some(([, valueKey]) => (classFor(group, valueKey) ?? '').includes(ANIMATED));
  }
  const ref = typeof node.ref === 'string' ? node.ref : '';
  const refNode: unknown = ref !== '' && resolveRef !== null && !chain.includes(ref) ? resolveRef(ref) : null;
  return refNode !== null && typeof refNode === 'object' && changesOnly(refNode as StyleNode, registry, resolveRef, [...chain, ref]);
}

/**
 * @pre chain lists the ref uids whose nodes are being compiled above node.
 * @post As compileNode; additionally throws InvalidValueError at `ref` when node.ref is already in chain.
 */
function compileInChain(
  node: StyleNode,
  registry: Registry,
  resolveRef: RefResolver | null,
  chain: ReadonlyArray<string>,
): string {
  const tokens: string[] = [];
  let skipAppearance = false;

  const ref = optionalString(node.ref, 'ref');
  if (ref !== '' && resolveRef !== null) {
    if (chain.includes(ref)) {
      throw new InvalidValueError('ref', `Reference cycle through "${ref}".`);
    }
    const refNode: unknown = resolveRef(ref);
    if (refNode !== null && refNode !== undefined) {
      if (typeof refNode !== 'object') {
        throw new InvalidValueError('ref', `The resolver returned neither a node nor null for "${ref}".`);
      }
      tokens.push(...splitTokens(compileInChain(refNode as StyleNode, registry, resolveRef, [...chain, ref])));
      skipAppearance = true;
      tokens.push(...stateRefTokens(node.stateRefs, refNode as StyleNode, registry, resolveRef));
    }
  }

  const style = normalizeStyle(node.style ?? {}, registry);
  const emitted: string[] = [];
  let changes: string[] | null = null;
  let untimed: boolean | null = null;
  for (const groupName of registry.order) {
    const value = Object.hasOwn(style, groupName) ? style[groupName] : undefined;
    const group = lookupGroup(registry, groupName);
    if (value === undefined || group === null) {
      continue;
    }
    if (skipAppearance && group.appearance) {
      continue;
    }
    if (TIMING_GROUPS.includes(groupName)) {
      untimed ??= changesOnly(node, registry, resolveRef, chain) && (changes ??= animated(node, registry, resolveRef, chain)).length === 0;
      if (untimed) {
        continue;
      }
    }
    emitted.push(groupName);
    if (group.ranges) {
      tokens.push(...rangeTokens(group, value, registry));
      continue;
    }
    for (const [key, valueKey] of styleEntries(value)) {
      const parsed = parseStyleKey(key, registry);
      const cls = classFor(group, valueKey);
      if (parsed === null || cls === null) {
        throw new InvalidValueError(`style.${groupName}.${key}`, `No class for value "${valueKey}" of group "${groupName}".`);
      }
      let own: string = cls;
      if (own.includes(ANIMATED)) {
        changes ??= animated(node, registry, resolveRef, chain);
        if (changes.length === 0) {
          continue;
        }
        own = own.split(ANIMATED).join(changes.join(','));
      }
      const prefix = (parsed.breakpoint?.prefix ?? '') + (parsed.state?.prefix ?? '');
      for (const token of splitTokens(own)) {
        tokens.push(prefix + token);
      }
    }
  }

  const bg: unknown = node.bg ?? null;
  if (bg !== null && typeof bg !== 'object') {
    throw new InvalidValueError('bg', "The bg field must be null or a map with 'image' and 'hover'.");
  }
  const slots = bg as { readonly image?: unknown; readonly hover?: unknown } | null;
  if (optionalString(slots?.image, 'bg.image') !== '') {
    tokens.push(...splitTokens(registry.system.bgImage).filter((token) => !replaced(token, emitted, registry)));
  }
  if (optionalString(slots?.hover, 'bg.hover') !== '') {
    tokens.push(...splitTokens(registry.system.bgHoverImage));
  }
  tokens.push(...splitTokens(optionalString(node.extra, 'extra')));

  return uniqueKeepFirst(tokens).join(' ');
}

/**
 * @pre resolveRef, when given, is pure and returns a node, or null for an unknown uid.
 * @post Returns the class string of node per P1-CONTRACTS §4. The output is built in this order:
 *       1. the resolved ref's compiled tokens, then each stateRefs preset's appearance tokens under its key's
 *          prefix (stateRefTokens(), P10); once a ref resolves, the node's appearance groups are skipped;
 *       2. each style group in registry.order, with every token of the value's class prefixed by its breakpoint
 *          and/or state prefix (a range group as rangeTokens); the timing groups (TIMING_GROUPS) left out while
 *          the transition is «Only what changes» (changesOnly()) and the node's states change nothing;
 *       3. the system bg classes, leaving out a bgImage token that the match of a group emitted in step 2
 *          accepts (bgSize, bgPosition and bgRepeat replace the bundle's defaults);
 *       4. `extra`.
 *       Tokens are joined by single spaces, keeping the first occurrence of each.
 *       Throws InvalidValueError at the first offending location, checked in this order:
 *       - `ref` when node.ref is neither a string nor null, the resolver returns a non-object, or refs form a cycle;
 *       - any error of a resolved ref node;
 *       - the normalizeStyle paths for node.style;
 *       - `bg` when node.bg is neither an object nor null;
 *       - `bg.image` / `bg.hover` when a slot is neither a string nor null;
 *       - `extra` when node.extra is neither a string nor null.
 */
export function compileNode(node: StyleNode, registry: Registry, resolveRef?: RefResolver | null): string {
  return compileInChain(node, registry, resolveRef ?? null, []);
}
