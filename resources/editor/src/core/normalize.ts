import type { Breakpoint, CustomKind, GroupDef, Registry, State, StyleValue, StyleValueInput } from './types';

/**
 * The unit that ends the number of each custom kind and whether the number may be negative (Registry::CUSTOM_KINDS);
 * a gradient and a shadow are no number with a unit (GRADIENT_PATTERN, SHADOW_PATTERN), so their unit is null.
 */
export const CUSTOM_KINDS: Readonly<Record<CustomKind, { readonly unit: string | null; readonly signed: boolean; readonly units?: ReadonlyArray<string> }>> = Object.freeze({
  length: { unit: 'px', signed: false },
  ratio: { unit: '', signed: false },
  em: { unit: 'em', signed: true },
  cqw: { unit: 'cqw', signed: false },
  gradient: { unit: null, signed: true },
  shadow: { unit: null, signed: true },
  stroke: { unit: null, signed: true },
  percent: { unit: '%', signed: false },
  ms: { unit: 'ms', signed: false },
  s: { unit: 's', signed: false },
  offset: { unit: 'px', signed: true },
  // An inset in px or in % of the containing block (Registry::CUSTOM_KINDS 'place').
  place: { unit: 'px', signed: true, units: ['px', '%'] },
});

const GRADIENT_NUMBER = '-?\\d+(?:\\.\\d+)?';
const GRADIENT_AMOUNT = '\\d+(?:\\.\\d+)?';
const GRADIENT_VAR = 'var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)';
const GRADIENT_STOP = `(?:transparent|${GRADIENT_VAR}|color-mix\\(in_(?:srgb|oklab),${GRADIENT_VAR}_${GRADIENT_AMOUNT}%,transparent\\))_${GRADIENT_NUMBER}(?:%|px)`;
const GRADIENT_CENTRE = `_at_${GRADIENT_NUMBER}%_${GRADIENT_NUMBER}%`;
/** A linear gradient's way (Registry::GRADIENT_WAY): an angle, or a side or a corner, either in oklab or not. */
const GRADIENT_WAY = `(?:${GRADIENT_NUMBER}deg|to_(?:top|bottom)(?:_(?:left|right))?|to_(?:left|right))(?:_in_oklab)?`;

/** One layer of a gradient value: a linear-, radial- (two radii, or a circle at a point) or conic-gradient() of two stops or more. */
const GRADIENT_LAYER =
  `(?:linear-gradient\\(${GRADIENT_WAY}` +
  `|radial-gradient\\((?:${GRADIENT_AMOUNT}(?:px|%)_${GRADIENT_AMOUNT}(?:px|%)|circle)${GRADIENT_CENTRE}` +
  `|conic-gradient\\(from_${GRADIENT_NUMBER}deg${GRADIENT_CENTRE}` +
  `)(?:,${GRADIENT_STOP}){2,}\\)`;

/**
 * The syntax of a gradient value (Registry::GRADIENT_PATTERN): one layer or more, the first on top, as a Tailwind
 * arbitrary value (a space as `_`), each stop's colour a brand variable, that variable at an alpha (color-mix() with
 * transparent) or transparent.
 */
export const GRADIENT_PATTERN = `^${GRADIENT_LAYER}(?:,${GRADIENT_LAYER})*$`;

/** A number of a gradient value with the delimiter before it and its unit (Registry::GRADIENT_NUMBERS). */
const GRADIENT_NUMBERS = /([(,_])(-?\d+(?:\.\d+)?)(deg|%|px)/g;

/**
 * The colour of a shadow layer (Registry::SHADOW_COLOUR): a brand variable, that variable at an alpha, or the shadow's
 * own colour as lowercase hex, with its alpha when it is not opaque.
 */
const SHADOW_COLOUR = `(?:#[0-9a-f]{6}(?:[0-9a-f]{2})?|${GRADIENT_VAR}|color-mix\\(in_srgb,${GRADIENT_VAR}_${GRADIENT_AMOUNT}%,transparent\\))`;

/** One shadow: inset or not, its x and y offsets, blur radius and spread in px, then its colour (Registry::SHADOW_LAYER). */
const SHADOW_LAYER = `(?:inset_)?${GRADIENT_NUMBER}px_${GRADIENT_NUMBER}px_${GRADIENT_AMOUNT}px_${GRADIENT_NUMBER}px_${SHADOW_COLOUR}`;

/** The syntax of a shadow value (Registry::SHADOW_PATTERN): one shadow or more, the first on top. */
export const SHADOW_PATTERN = `^${SHADOW_LAYER}(?:,${SHADOW_LAYER})*$`;

/** A number of a shadow value with the delimiter before it, none for the first, and its unit (Registry::SHADOW_NUMBERS). */
const SHADOW_NUMBERS = /(^|[(,_])(-?\d+(?:\.\d+)?)(px|%)/g;

/** The colour of a stroke (Registry::STROKE_COLOUR): a brand variable or that variable at an alpha, never a raw colour. */
const STROKE_COLOUR = `(?:${GRADIENT_VAR}|color-mix\\(in_srgb,${GRADIENT_VAR}_${GRADIENT_AMOUNT}%,transparent\\))`;

/**
 * One side of a stroke (Registry::STROKE_LAYER): an inset shadow without `inset`, its x and y offsets in px, no blur and
 * no spread, then its colour. Top is `0px_W`, right `-W_0px`, bottom `0px_-W`, left `W_0px`.
 */
const STROKE_LAYER = `${GRADIENT_NUMBER}px_${GRADIENT_NUMBER}px_0px_0px_${STROKE_COLOUR}`;

/** The syntax of a stroke value (Registry::STROKE_PATTERN); canonicalStroke() also checks its sides and colour. */
export const STROKE_PATTERN = `^${STROKE_LAYER}(?:,${STROKE_LAYER})*$`;

/** Each side of a stroke value, with its x and y offsets and its colour captured. */
const STROKE_LAYERS = new RegExp(`(${GRADIENT_NUMBER})px_(${GRADIENT_NUMBER})px_0px_0px_(${STROKE_COLOUR})`, 'g');

/** The placeholder of a custom class template, replaced by the canonical value. */
export const CUSTOM_PLACEHOLDER = '{v}';

/**
 * Raised when node data cannot be expressed with the registry (P1-CONTRACTS §3).
 * `path` is `style.<group>` or `style.<group>.<key>`, or names a malformed node field:
 * `style`, `ref`, `bg`, `bg.image`, `bg.hover` or `extra`.
 */
export class InvalidValueError extends Error {
  /**
   * @pre path is the dotted location of the offending entry.
   * @post this.path === path, this.message === message, this.name === 'InvalidValueError'.
   */
  constructor(
    public readonly path: string,
    message: string,
  ) {
    super(message);
    this.name = 'InvalidValueError';
  }
}

/** A parsed map key: both parts null for `base`. */
export interface StyleKey {
  readonly breakpoint: Breakpoint | null;
  readonly state: State | null;
}

/**
 * @pre none.
 * @post Returns true iff value is null, undefined or the empty string.
 */
function isUnset(value: unknown): boolean {
  return value === null || value === undefined || value === '';
}

/**
 * @pre none.
 * @post Returns the own enumerable [key, value] pairs of an object or array in insertion order; null for any other value.
 */
function entriesOf(value: unknown): Array<[string, unknown]> | null {
  if (typeof value !== 'object' || value === null) {
    return null;
  }
  return Object.entries(value);
}

/**
 * @pre none.
 * @post Returns record[key] when record is a non-array object owning a string at key; undefined otherwise.
 */
function ownString(record: unknown, key: string): string | undefined {
  if (typeof record !== 'object' || record === null || Array.isArray(record) || !Object.hasOwn(record, key)) {
    return undefined;
  }
  const value: unknown = (record as Record<string, unknown>)[key];
  return typeof value === 'string' ? value : undefined;
}

/**
 * @pre none.
 * @post Returns the group definition owned by registry.groups under name; null when there is none.
 */
export function lookupGroup(registry: Registry, name: string): GroupDef | null {
  return Object.hasOwn(registry.groups, name) ? (registry.groups[name] ?? null) : null;
}

/**
 * @pre none.
 * @post Returns the class string of the first entry of group.values whose value === valueKey; null when none matches.
 */
function entryClass(group: GroupDef, valueKey: string): string | null {
  for (const entry of group.values) {
    if (entry.value === valueKey) {
      return entry.class;
    }
  }
  return null;
}

/**
 * @pre none.
 * @post Returns the class string of valueKey in group: the class of the first entry of group.values whose value ===
 *       valueKey, else, for a custom value in canonical form, the group's custom template filled with it; null otherwise.
 */
export function classFor(group: GroupDef, valueKey: string): string | null {
  const own = entryClass(group, valueKey);
  if (own !== null) {
    return own;
  }
  const custom = group.custom ?? null;
  return custom !== null && isCustomValue(group, valueKey) ? custom.class.replaceAll(CUSTOM_PLACEHOLDER, () => valueKey) : null;
}

const customPatterns = new Map<CustomKind, RegExp>();

/**
 * @pre none.
 * @post Returns the pattern of the values of kind: a decimal number, signed for `em`, followed by the kind's unit;
 *       GRADIENT_PATTERN for `gradient`, SHADOW_PATTERN for `shadow`, STROKE_PATTERN for `stroke` (Registry::customPattern);
 *       compiled once per kind.
 */
export function customPattern(kind: CustomKind): RegExp {
  let pattern = customPatterns.get(kind);
  if (pattern === undefined) {
    const { unit, signed, units } = CUSTOM_KINDS[kind];
    const suffix = units === undefined ? unit : `(?:${units.map((u) => u.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')})`;
    pattern = new RegExp(unit === null ? ({ shadow: SHADOW_PATTERN, stroke: STROKE_PATTERN } as Partial<Record<CustomKind, string>>)[kind] ?? GRADIENT_PATTERN : `^${signed ? '-?' : ''}\\d+(?:\\.\\d+)?${suffix}$`);
    customPatterns.set(kind, pattern);
  }
  return pattern;
}

/**
 * @pre none.
 * @post Returns value in canonical form when it matches customPattern(kind): leading zeros of the whole part and trailing
 *       zeros of the fraction dropped, a fraction of zeros dropped with its point, a negative zero unsigned (`0547.50px` →
 *       `547.5px`, `1.10` → `1.1`, `-0.0em` → `0em`); a gradient's and a shadow's every number so, a stroke's sides also
 *       ordered top, right, bottom, left (canonicalStroke()); null otherwise. Identical to Registry::canonicalCustom.
 */
export function canonicalCustom(kind: CustomKind, value: string): string | null {
  if (!customPattern(kind).test(value)) {
    return null;
  }
  const { unit } = CUSTOM_KINDS[kind];
  if (unit === null) {
    // Every number of the syntax follows '(', ',' or '_' (a shadow's first, the start) and ends in its unit; a colour
    // variable's name and a hex colour hold none of those delimiters before a digit, so their digits are never read
    // as a number.
    const canonical = value.replace(kind === 'gradient' ? GRADIENT_NUMBERS : SHADOW_NUMBERS, (_match: string, before: string, number: string, after: string) => before + canonicalNumber(number) + after);
    return kind === 'stroke' ? canonicalStroke(canonical) : canonical;
  }
  const suffix = (CUSTOM_KINDS[kind].units ?? [unit]).find((candidate) => candidate !== '' && value.endsWith(candidate)) ?? '';
  return canonicalNumber(value.slice(0, value.length - suffix.length)) + suffix;
}

/**
 * @pre value matches STROKE_PATTERN, its numbers canonical.
 * @post Returns it with its sides ordered top, right, bottom, left; null when a side's offsets are both zero or both
 *       not, a side comes twice, or the sides differ in colour (Registry::canonicalStroke).
 */
function canonicalStroke(value: string): string | null {
  const sides: string[] = [];
  const colours = new Set<string>();
  for (const [layer, x, y, colour] of value.matchAll(STROKE_LAYERS)) {
    if ((x === '0') === (y === '0')) {
      return null;
    }
    const side = x === '0' ? (y!.startsWith('-') ? 2 : 0) : x!.startsWith('-') ? 1 : 3;
    if (sides[side] !== undefined) {
      return null;
    }
    sides[side] = layer;
    colours.add(colour!);
  }
  return colours.size === 1 ? sides.filter((layer) => layer !== undefined).join(',') : null;
}

/**
 * @pre number is a decimal number, optionally negative (`-0.50`, `0547`).
 * @post Returns it with the leading zeros of the whole part and the trailing zeros of the fraction dropped, a fraction
 *       of zeros dropped with its point, and a negative zero unsigned (Registry::canonicalNumber).
 */
function canonicalNumber(number: string): string {
  const negative = number.startsWith('-');
  const [rawWhole = '', rawFraction = ''] = (negative ? number.slice(1) : number).split('.');
  const whole = rawWhole.replace(/^0+/, '');
  const fraction = rawFraction.replace(/0+$/, '');
  const digits = (whole === '' ? '0' : whole) + (fraction === '' ? '' : `.${fraction}`);
  return (negative && digits !== '0' ? '-' : '') + digits;
}

/**
 * @pre none.
 * @post Returns the canonical custom value value stands for in group; null when the group takes no custom value, value
 *       does not match its kind, or value resolves to a value of the group (Registry::customValue).
 */
export function customValue(group: GroupDef, value: string): string | null {
  const resolved = resolveValueKey(group, value);
  return resolved !== null && entryClass(group, resolved) === null ? resolved : null;
}

/**
 * @pre none.
 * @post Returns true when value is a custom value of group in canonical form, the form a style map stores.
 */
export function isCustomValue(group: GroupDef, value: string): boolean {
  return customValue(group, value) === value;
}

/**
 * @pre none.
 * @post Returns registry.breakpoints without the `base` entry, in registry order.
 */
function nonBaseBreakpoints(registry: Registry): Breakpoint[] {
  return registry.breakpoints.filter((bp) => bp.key !== 'base');
}

/**
 * @pre none.
 * @post Returns {null, null} for `base`; the breakpoint for a non-base breakpoint key; the state for a state key;
 *       both for `<bp>:<state>` with a non-base bp; null for any other string.
 */
export function parseStyleKey(key: string, registry: Registry): StyleKey | null {
  if (key === 'base') {
    return { breakpoint: null, state: null };
  }
  const breakpoints = nonBaseBreakpoints(registry);
  const breakpoint = breakpoints.find((bp) => bp.key === key);
  if (breakpoint !== undefined) {
    return { breakpoint, state: null };
  }
  const state = registry.states.find((st) => st.key === key);
  if (state !== undefined) {
    return { breakpoint: null, state };
  }
  const colon = key.indexOf(':');
  if (colon <= 0) {
    return null;
  }
  const bpKey = key.slice(0, colon);
  const stateKey = key.slice(colon + 1);
  const comboBreakpoint = breakpoints.find((bp) => bp.key === bpKey);
  const comboState = registry.states.find((st) => st.key === stateKey);
  if (comboBreakpoint === undefined || comboState === undefined) {
    return null;
  }
  return { breakpoint: comboBreakpoint, state: comboState };
}

/**
 * @pre key comes from parseStyleKey against the same registry the group belongs to.
 * @post Returns true iff the group accepts the key: breakpoints need `responsive`, states need membership in group.states.
 */
function isKeyAllowed(key: StyleKey, group: GroupDef): boolean {
  if (key.breakpoint !== null && !group.responsive) {
    return false;
  }
  if (key.state !== null && !group.states.includes(key.state.key)) {
    return false;
  }
  return true;
}

/**
 * @pre none.
 * @post Returns every possible map key in canonical order: `base`, non-base breakpoints, states, then `<bp>:<state>` bp-major.
 */
export function canonicalKeyOrder(registry: Registry): string[] {
  const breakpoints = nonBaseBreakpoints(registry).map((bp) => bp.key);
  const states = registry.states.map((st) => st.key);
  const combos = breakpoints.flatMap((bp) => states.map((st) => `${bp}:${st}`));
  return ['base', ...breakpoints, ...states, ...combos];
}

/**
 * @pre none.
 * @post Returns valueKey when it names an entry of group.values; otherwise its alias target when that names an entry;
 *       null otherwise. A value key takes precedence over an alias of the same name.
 */
function enumeratedValue(group: GroupDef, valueKey: string): string | null {
  if (entryClass(group, valueKey) !== null) {
    return valueKey;
  }
  const target = ownString(group.aliases, valueKey);
  return target !== undefined && entryClass(group, target) !== null ? target : null;
}

/**
 * @pre group comes from registry.groups.
 * @post Returns valueKey when it names an entry of group.values; otherwise its alias target when that names an entry;
 *       otherwise its canonical form as a custom value of the group (the value key or alias target that form names, if
 *       any: an enumerated value wins over a custom one with the same text); null otherwise. A value key takes
 *       precedence over an alias of the same name.
 */
export function resolveValueKey(group: GroupDef, valueKey: string): string | null {
  const enumerated = enumeratedValue(group, valueKey);
  if (enumerated !== null) {
    return enumerated;
  }
  const kind = group.custom?.kind ?? null;
  const canonical = kind === null ? null : canonicalCustom(kind, valueKey);
  return canonical === null ? null : (enumeratedValue(group, canonical) ?? canonical);
}

/**
 * @pre group is registry.groups[groupName]; raw is neither null, undefined nor ''.
 * @post Returns the value key raw stands for (itself, its alias target or its canonical form as a custom value); throws
 *       InvalidValueError at path when raw is not a string naming a value key or alias of the group, or a custom value
 *       of its kind.
 */
function resolveOrThrow(groupName: string, group: GroupDef, raw: unknown, path: string): string {
  const target = typeof raw === 'string' ? resolveValueKey(group, raw) : null;
  if (target === null) {
    throw new InvalidValueError(path, `Unknown value ${JSON.stringify(raw) ?? String(raw)} for group "${groupName}".`);
  }
  return target;
}

/**
 * @pre none.
 * @post Returns the neutral value key of a range group (the one whose class is blank); null for any other group.
 */
export function neutralValue(group: GroupDef): string | null {
  return group.ranges ? (group.values.find((entry) => entry.class === '')?.value ?? null) : null;
}

/**
 * @pre group is a range group; entries maps its breakpoint keys to value keys, in breakpoint order.
 * @post Returns the entries whose value differs from the one in force below them (the neutral value below base),
 *       in the same order (P8).
 */
function changes(group: GroupDef, entries: ReadonlyArray<[string, string]>): Array<[string, string]> {
  let previous = neutralValue(group);
  const kept: Array<[string, string]> = [];
  for (const [key, value] of entries) {
    if (value !== previous) {
      kept.push([key, value]);
      previous = value;
    }
  }
  return kept;
}

/**
 * @pre group is registry.groups[groupName].
 * @post Returns null when raw is unset or a map left with no set entries; otherwise the canonical value: a scalar for a
 *       scalar or a map holding only `base`, else a map in canonical key order; a range group keeps only the keys where
 *       its value changes (the neutral value below base), so a neutral scalar is null. Map entries are checked in input order:
 *       a disallowed key throws InvalidValueError at `style.<group>.<key>` even when its value is unset, then an unset
 *       value is skipped, then an unknown value throws at the same path. An unknown scalar throws at `style.<group>`.
 */
function normalizeValue(groupName: string, group: GroupDef, raw: unknown, registry: Registry): StyleValue | null {
  if (isUnset(raw)) {
    return null;
  }
  const path = `style.${groupName}`;
  const entries = entriesOf(raw);
  if (entries === null) {
    const resolved = resolveOrThrow(groupName, group, raw, path);
    return resolved === neutralValue(group) ? null : resolved;
  }
  const resolved = new Map<string, string>();
  for (const [key, valueKey] of entries) {
    const at = `${path}.${key}`;
    const parsed = parseStyleKey(key, registry);
    if (parsed === null || !isKeyAllowed(parsed, group)) {
      throw new InvalidValueError(at, `Key "${key}" is not allowed for group "${groupName}".`);
    }
    if (isUnset(valueKey)) {
      continue;
    }
    resolved.set(key, resolveOrThrow(groupName, group, valueKey, at));
  }
  let ordered: Array<[string, string]> = [];
  for (const key of canonicalKeyOrder(registry)) {
    const value = resolved.get(key);
    if (value !== undefined) {
      ordered.push([key, value]);
    }
  }
  if (group.ranges) {
    ordered = changes(group, ordered);
  }
  if (ordered.length === 0) {
    return null;
  }
  const [first] = ordered;
  if (ordered.length === 1 && first !== undefined && first[0] === 'base') {
    return first[1];
  }
  return Object.fromEntries(ordered);
}

/**
 * @pre style is an object (an empty array counts as an empty style); registry satisfies the §2 invariants
 *      (`order` lists every key of `groups`, alias targets are value keys).
 * @post Returns the canonical form of style (§3): unset entries and emptied groups dropped, aliases resolved, custom
 *       values in canonical form (canonicalCustom), base-only maps collapsed to scalars, map keys in canonical order, groups in registry.order. The input is not mutated.
 *       Entries are checked in input order and the first offending one throws InvalidValueError: at `style.<group>` for
 *       an unknown group (even when its value is unset) or an unknown scalar value, at `style.<group>.<key>` for a
 *       disallowed key (even when its value is unset) or an unknown map value, and at `style` when style is not an object.
 */
export function normalizeStyle(
  style: Readonly<Record<string, StyleValueInput>>,
  registry: Registry,
): Record<string, StyleValue> {
  const groups = entriesOf(style);
  if (groups === null) {
    throw new InvalidValueError('style', 'Style must be an object.');
  }
  const resolved = new Map<string, StyleValue>();
  for (const [groupName, raw] of groups) {
    const group = lookupGroup(registry, groupName);
    if (group === null) {
      throw new InvalidValueError(`style.${groupName}`, `Unknown group "${groupName}".`);
    }
    const value = normalizeValue(groupName, group, raw, registry);
    if (value !== null) {
      resolved.set(groupName, value);
    }
  }
  const out: Record<string, StyleValue> = {};
  for (const groupName of registry.order) {
    const value = resolved.get(groupName);
    if (value !== undefined) {
      out[groupName] = value;
    }
  }
  return out;
}
