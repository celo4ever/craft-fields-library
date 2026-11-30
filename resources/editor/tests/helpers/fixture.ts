import { describe, expect, it } from 'vitest';
import { compileNode } from '../../src/core/compile';
import { InvalidValueError, normalizeStyle } from '../../src/core/normalize';
import type { GroupDef, Registry, RefResolver, StyleNode, StyleValue, StyleValueInput } from '../../src/core/types';
import miniJson from '../fixtures/mini.json';

/** One compile case of a §5 fixture. */
export interface CompileCase {
  readonly name: string;
  readonly node: StyleNode;
  readonly refs?: Readonly<Record<string, StyleNode>>;
  readonly expected: string;
}

/** One normalize case of a §5 fixture; `expected: null` or a string `errorPath` means the input must throw. */
export interface NormalizeCase {
  readonly name: string;
  readonly input: Readonly<Record<string, StyleValueInput>>;
  readonly expected: Record<string, StyleValue> | null;
  readonly errorPath?: string | null;
}

/** A §5 conformance fixture. */
export interface Fixture {
  readonly registry: Registry;
  readonly cases: ReadonlyArray<CompileCase>;
  readonly normalize: ReadonlyArray<NormalizeCase>;
}

/**
 * @pre none.
 * @post Returns true iff value is a non-null object (arrays included).
 */
function isObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null;
}

/**
 * @pre none.
 * @post Always throws an Error naming the fixture label and the offending location.
 */
function shapeError(label: string, where: string): never {
  throw new Error(`${label}: ${where} does not match the P1-CONTRACTS §5 fixture format.`);
}

/**
 * @pre none.
 * @post Returns data typed as a Fixture when its top level and every case have the §5 shape; throws an Error naming
 *       the first offending location otherwise.
 */
export function asFixture(data: unknown, label: string): Fixture {
  if (!isObject(data)) return shapeError(label, 'root');
  const { registry, cases, normalize } = data;
  if (!isObject(registry) || !Array.isArray(registry.order) || !isObject(registry.groups)) {
    return shapeError(label, 'registry');
  }
  if (!Array.isArray(registry.breakpoints) || !Array.isArray(registry.states) || !isObject(registry.system)) {
    return shapeError(label, 'registry');
  }
  if (!Array.isArray(cases)) return shapeError(label, 'cases');
  cases.forEach((c: unknown, i) => {
    if (!isObject(c) || typeof c.name !== 'string' || !isObject(c.node) || typeof c.expected !== 'string') {
      shapeError(label, `cases[${i}]`);
    }
  });
  if (!Array.isArray(normalize)) return shapeError(label, 'normalize');
  normalize.forEach((c: unknown, i) => {
    if (!isObject(c) || typeof c.name !== 'string' || !isObject(c.input) || (c.expected !== null && !isObject(c.expected))) {
      shapeError(label, `normalize[${i}]`);
    }
    if (c.errorPath !== undefined && c.errorPath !== null && typeof c.errorPath !== 'string') {
      shapeError(label, `normalize[${i}].errorPath`);
    }
  });
  return data as unknown as Fixture;
}

/** The hand-written mini fixture shared by the unit tests. */
export const mini: Fixture = asFixture(miniJson, 'mini.json');

/**
 * @pre name is a key of registry.groups.
 * @post Returns a copy of registry whose group `name` is shallow-merged with patch; registry itself is unchanged.
 */
export function withGroup(registry: Registry, name: string, patch: Readonly<Record<string, unknown>>): Registry {
  const group = registry.groups[name];
  if (group === undefined) {
    throw new Error(`Unknown group ${name} in test registry.`);
  }
  return { ...registry, groups: { ...registry.groups, [name]: { ...group, ...patch } as GroupDef } };
}

/**
 * @pre refs, when given, maps uids to nodes (an empty list counts as no refs).
 * @post Returns a resolver yielding the node owned by refs under the uid, or null.
 */
export function refResolver(refs: Readonly<Record<string, StyleNode>> | undefined): RefResolver {
  return (uid) => (refs !== undefined && Object.hasOwn(refs, uid) ? (refs[uid] ?? null) : null);
}

/**
 * @pre run is a thunk expected to throw.
 * @post Passes iff run throws an InvalidValueError whose path equals path (any path when path is undefined).
 */
export function expectInvalidValue(run: () => unknown, path?: string): void {
  let caught: unknown = null;
  try {
    run();
  } catch (error) {
    caught = error;
  }
  expect(caught).toBeInstanceOf(InvalidValueError);
  if (path !== undefined) {
    expect((caught as InvalidValueError).path).toBe(path);
  }
}

/**
 * @pre registry has a `base` breakpoint.
 * @post Passes iff the groups of style appear in registry.order order and every map's keys appear in the order
 *       base, breakpoints, states, then bp:state (bp-major).
 */
export function expectCanonicalOrder(style: Record<string, StyleValue>, registry: Registry): void {
  expect(Object.keys(style)).toEqual(registry.order.filter((group) => Object.hasOwn(style, group)));
  const bps = registry.breakpoints.map((bp) => bp.key).filter((key) => key !== 'base');
  const states = registry.states.map((st) => st.key);
  const rank = new Map<string, number>();
  ['base', ...bps, ...states].forEach((key) => rank.set(key, rank.size));
  bps.forEach((bp) => states.forEach((st) => rank.set(`${bp}:${st}`, rank.size)));
  for (const value of Object.values(style)) {
    if (typeof value !== 'string') {
      const ranks = Object.keys(value).map((key) => rank.get(key) ?? -1);
      expect(ranks).toEqual([...ranks].sort((a, b) => a - b));
    }
  }
}

/**
 * @pre none.
 * @post Returns {} for an empty list (PHP's encoding of an empty map); value unchanged otherwise.
 */
function emptyListAsObject<T>(value: T): T | Record<string, never> {
  return Array.isArray(value) && value.length === 0 ? {} : value;
}

/**
 * @pre group comes from registry.groups.
 * @post Returns the descriptions of every §2 invariant the group breaks that compileNode/normalizeStyle rely on.
 */
function groupInvariantErrors(name: string, group: GroupDef): string[] {
  const errors: string[] = [];
  const keys = group.values.map((entry) => entry.value as unknown);
  if (keys.some((key) => typeof key !== 'string')) errors.push(`${name}: a value key is not a string`);
  if (new Set(keys).size !== keys.length) errors.push(`${name}: duplicate value keys`);
  if (!Array.isArray(group.aliases)) {
    for (const [from, to] of Object.entries(group.aliases)) {
      if (!keys.includes(to)) errors.push(`${name}: alias ${from} -> ${to} has no target value`);
    }
  }
  if (group.match !== null) {
    try {
      new RegExp(group.match);
    } catch {
      errors.push(`${name}: match is not a valid JS RegExp`);
    }
  }
  return errors;
}

/**
 * @pre data is the parsed content of a §5 fixture file.
 * @post Registers a describe block named label that checks the fixture shape and registry invariants, then asserts
 *       every compile case (exact string) and every normalize case (deep equality plus canonical key order, or the
 *       InvalidValueError path).
 */
export function defineFixtureSuite(label: string, data: unknown): void {
  describe(label, () => {
    let fixture: Fixture;
    try {
      fixture = asFixture(data, label);
    } catch (error) {
      it('has the §5 fixture format', () => {
        throw error;
      });
      return;
    }
    const { registry } = fixture;

    it('has compile and normalize cases', () => {
      expect(fixture.cases.length).toBeGreaterThan(0);
      expect(fixture.normalize.length).toBeGreaterThan(0);
    });

    it('has a registry satisfying the invariants the compiler relies on', () => {
      expect([...registry.order].sort()).toEqual(Object.keys(registry.groups).sort());
      expect(new Set(registry.order).size).toBe(registry.order.length);
      expect(registry.breakpoints.find((bp) => bp.key === 'base')?.prefix).toBe('');
      const errors = Object.entries(registry.groups).flatMap(([name, group]) => groupInvariantErrors(name, group));
      expect(errors).toEqual([]);
    });

    if (fixture.cases.length > 0) {
      describe('compile', () => {
        it.each(fixture.cases)('$name', (c) => {
          expect(compileNode(c.node, registry, refResolver(c.refs))).toBe(c.expected);
        });
      });
    }

    if (fixture.normalize.length > 0) {
      describe('normalize', () => {
        it.each(fixture.normalize)('$name', (c) => {
          /**
           * @pre none.
           * @post Returns normalizeStyle(c.input, registry), or throws what it throws.
           */
          const run = () => normalizeStyle(c.input, registry);
          const errorPath = c.errorPath ?? undefined;
          if (c.expected === null || errorPath !== undefined) {
            expectInvalidValue(run, errorPath);
            return;
          }
          const actual = run();
          expect(actual).toEqual(emptyListAsObject(c.expected));
          expectCanonicalOrder(actual, registry);
        });
      });
    }
  });
}
