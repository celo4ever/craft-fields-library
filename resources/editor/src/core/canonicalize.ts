import { splitTokens } from './compile';
import { findNode, nodeIds, optionDefaults, toggleDefaults } from './manifest';
import { InvalidValueError, canonicalKeyOrder, normalizeStyle } from './normalize';
import type { Registry, StyleValue } from './types';
import type { Manifest } from '../types/manifest';
import type { BgSlots, NodeSettings, Settings } from '../types/settings';

/** What canonical order is taken from: the registry (groups, style keys) and the manifest variant. */
export interface CanonicalContext {
  readonly registry: Registry;
  readonly manifest: Manifest;
  readonly variant: string;
}

type Raw = Record<string, unknown>;

/**
 * @pre none.
 * @post Returns true for a non-array object, and for an empty array (PHP encodes an empty map as `[]`).
 */
function isMap(value: unknown): value is Raw {
  if (Array.isArray(value)) {
    return value.length === 0;
  }
  return typeof value === 'object' && value !== null;
}

/**
 * @pre none.
 * @post Returns the own entries of value when it is a map (see isMap), else [].
 */
function mapEntries(value: unknown): Array<[string, unknown]> {
  return isMap(value) ? Object.entries(value) : [];
}

/**
 * @pre none.
 * @post Returns map's entries whose key is in order (in that order), then the others in input order.
 */
function ordered<T>(map: ReadonlyMap<string, T>, order: ReadonlyArray<string>): Array<[string, T]> {
  const out: Array<[string, T]> = [];
  const taken = new Set<string>();
  for (const key of order) {
    const value = map.get(key);
    if (value !== undefined && !taken.has(key)) {
      out.push([key, value]);
      taken.add(key);
    }
  }
  for (const [key, value] of map) {
    if (!taken.has(key)) {
      out.push([key, value]);
    }
  }
  return out;
}

/**
 * @pre none.
 * @post Returns null for a value the store cannot hold (not a string or map, or a map left empty);
 *       otherwise the value with '' and null entries dropped, map keys in canonical order (unknown keys
 *       after, in input order) and a base-only map collapsed to its scalar. Used for values the registry
 *       rejects, so they survive unchanged in meaning until the server reports them.
 */
function lenientValue(raw: unknown, registry: Registry): StyleValue | null {
  if (typeof raw === 'string') {
    return raw === '' ? null : raw;
  }
  if (!isMap(raw)) {
    return null;
  }
  const kept = new Map<string, string>();
  for (const [key, value] of Object.entries(raw)) {
    if (typeof value === 'string' && value !== '') {
      kept.set(key, value);
    }
  }
  if (kept.size === 0) {
    return null;
  }
  const base = kept.get('base');
  if (kept.size === 1 && base !== undefined) {
    return base;
  }
  return Object.fromEntries(ordered(kept, canonicalKeyOrder(registry)));
}

/**
 * @pre none.
 * @post Returns the canonical style map: each group normalized on its own by normalizeStyle (P1 §3), a
 *       group the registry rejects kept through lenientValue, unset groups dropped, groups in
 *       registry.order and unknown groups after them in input order.
 */
function canonicalStyle(style: unknown, registry: Registry): Record<string, StyleValue> {
  const resolved = new Map<string, StyleValue>();
  for (const [group, raw] of mapEntries(style)) {
    if (raw === null || raw === undefined || raw === '') {
      continue;
    }
    let value: StyleValue | null;
    try {
      value = normalizeStyle({ [group]: raw } as Record<string, StyleValue>, registry)[group] ?? null;
    } catch (error) {
      if (!(error instanceof InvalidValueError)) {
        throw error;
      }
      value = lenientValue(raw, registry);
    }
    if (value !== null) {
      resolved.set(group, value);
    }
  }
  return Object.fromEntries(ordered(resolved, registry.order));
}

/**
 * @pre none.
 * @post Returns the canonical node (P2 §2, SettingsValidator): only the set fields, in the order style,
 *       extra, ref, stateRefs, bg, tag; extra with its tokens joined by single spaces; stateRefs with its keys
 *       in canonical key order and only uids (P10); bg with both slots, '' read as null; tag only when it
 *       differs from manifestTag (P12).
 */
const KNOWN_NODE_KEYS = new Set(['style', 'extra', 'ref', 'stateRefs', 'bg', 'tag']);
const KNOWN_BG_SLOTS = new Set(['image', 'hover']);
const KNOWN_SECTIONS = new Set(['nodes', 'toggles', 'options', 'refs', 'samples']);

function canonicalNode(raw: Raw, registry: Registry, manifestTag: string | null): NodeSettings {
  const node: Record<string, unknown> = {};
  const style = canonicalStyle(raw.style, registry);
  if (Object.keys(style).length > 0) {
    node.style = style;
  }
  if (typeof raw.extra === 'string') {
    const extra = splitTokens(raw.extra).join(' ');
    if (extra !== '') {
      node.extra = extra;
    }
  }
  if (typeof raw.ref === 'string' && raw.ref !== '') {
    node.ref = raw.ref;
  }
  const refs = new Map(mapEntries(raw.stateRefs).filter((entry): entry is [string, string] => typeof entry[1] === 'string' && entry[1] !== ''));
  if (refs.size > 0) {
    node.stateRefs = Object.fromEntries(ordered(refs, canonicalKeyOrder(registry)));
  }
  if (isMap(raw.bg)) {
    const slot = (value: unknown): string | null => (typeof value === 'string' && value !== '' ? value : null);
    const bg: Record<string, unknown> = { image: slot(raw.bg.image), hover: slot(raw.bg.hover) };
    for (const [key, value] of mapEntries(raw.bg)) {
      if (!KNOWN_BG_SLOTS.has(key)) {
        bg[key] = value;
      }
    }
    if (Object.values(bg).some((v) => v !== null)) {
      node.bg = bg;
    }
  }
  if (typeof raw.tag === 'string' && raw.tag !== '' && raw.tag !== manifestTag) {
    node.tag = raw.tag;
  }
  for (const [key, value] of mapEntries(raw)) {
    if (!KNOWN_NODE_KEYS.has(key)) {
      node[key] = value;
    }
  }
  return node as NodeSettings;
}

/**
 * @pre none.
 * @post Returns defaults with every given entry that passes accept replacing its value; known names stay
 *       in defaults order, unknown accepted names follow in input order.
 */
function withDefaults<T>(defaults: Record<string, T>, given: unknown, accept: (value: unknown) => value is T): Record<string, T> {
  const out: Record<string, T> = { ...defaults };
  for (const [name, value] of mapEntries(given)) {
    if (accept(value)) {
      out[name] = value;
    }
  }
  return out;
}

/**
 * @pre none.
 * @post Returns name → uid for the entries holding a non-empty string, declared names in order first.
 */
function uidMap(given: unknown, declared: ReadonlyArray<string>): Record<string, string> {
  const set = new Map<string, string>();
  for (const [name, value] of mapEntries(given)) {
    if (typeof value === 'string' && value !== '') {
      set.set(name, value);
    }
  }
  return Object.fromEntries(ordered(set, declared));
}

const isBoolean = (value: unknown): value is boolean => typeof value === 'boolean';
const isString = (value: unknown): value is string => typeof value === 'string';

/**
 * TS2: the stored canonical form of preset settings (P2-CONTRACTS §2 and §7.1, PHP `SettingsValidator`),
 * used for the dirty check and as the store's working form. The fixture canonical-presets.json pins it to PHP,
 * the shape's lists (`SETTINGS_SECTIONS`, `NODE_KEYS`, `BG_SLOTS`) to `SettingsForm` included.
 *
 * @pre ctx.manifest has ctx.variant; ctx.registry is the registry the manifest was loaded against.
 * @post Returns a new canonical Settings, identical (key order included) to SettingsValidator's output for
 *       settings that validate:
 *       - the five sections, always present, in the order nodes, toggles, options, refs, samples;
 *       - nodes in the variant's pre-order, each holding only what is set, in the order style, extra, ref,
 *         stateRefs, bg, tag, a node with nothing set omitted; style per P1 §3 (groups in registry order, map
 *         keys canonical, base collapse); extra whitespace collapsed; stateRefs with only the keys naming a
 *         uid, in canonical key order (P10); tag only where it differs from the manifest's (P12);
 *       - every toggle and option present, a missing or null one taking its manifest default;
 *       - refs and samples holding only the set ones, in manifest order.
 *       It never throws: data SettingsValidator would reject (unknown nodes or names, values outside the
 *       registry, option values outside the list) is kept after the known entries, in input order, and
 *       non-representable values (wrong types) are dropped. The input is not mutated.
 */
export function canonicalize(settings: unknown, ctx: CanonicalContext): Settings {
  const input: Raw = isMap(settings) ? settings : {};
  const { registry, manifest, variant } = ctx;

  const nodes = new Map<string, NodeSettings>();
  for (const [id, raw] of mapEntries(input.nodes)) {
    if (!isMap(raw)) {
      continue;
    }
    const node = canonicalNode(raw, registry, findNode(manifest, variant, id)?.tag ?? null);
    if (Object.keys(node).length > 0) {
      nodes.set(id, node);
    }
  }

  const out: Record<string, unknown> = {
    nodes: Object.fromEntries(ordered(nodes, nodeIds(manifest, variant))),
    toggles: withDefaults(toggleDefaults(manifest), input.toggles, isBoolean),
    options: withDefaults(optionDefaults(manifest), input.options, isString),
    refs: uidMap(input.refs, Object.keys(manifest.refs)),
    samples: uidMap(input.samples, Object.keys(manifest.samples)),
  };
  for (const [key, value] of mapEntries(input)) {
    if (!KNOWN_SECTIONS.has(key)) {
      out[key] = value;
    }
  }
  return out as unknown as Settings;
}

/**
 * @pre settings is canonical (from canonicalize).
 * @post Returns its JSON text; two canonical settings are equal exactly when their texts are equal.
 */
export function canonicalJson(settings: Settings): string {
  return JSON.stringify(settings);
}

/**
 * @pre ctx as for canonicalize.
 * @post Returns true when a and b have the same canonical form.
 */
export function settingsEqual(a: unknown, b: unknown, ctx: CanonicalContext): boolean {
  return canonicalJson(canonicalize(a, ctx)) === canonicalJson(canonicalize(b, ctx));
}

/**
 * @pre ctx as for canonicalize.
 * @post Returns the variant's empty canonical settings: no nodes, toggle and option defaults.
 */
export function emptySettings(ctx: CanonicalContext): Settings {
  return canonicalize({}, ctx);
}
