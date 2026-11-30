import { describe, expect, it } from 'vitest';
import {
  InvalidValueError,
  canonicalKeyOrder,
  classFor,
  lookupGroup,
  normalizeStyle,
  parseStyleKey,
  resolveValueKey,
} from '../src/core/normalize';
import type { GroupDef, Registry, StyleValueInput } from '../src/core/types';
import { expectCanonicalOrder, expectInvalidValue, mini, withGroup } from './helpers/fixture';

const registry = mini.registry;

/**
 * @pre name is a key of registry.groups.
 * @post Returns the group definition, failing the test when it is missing.
 */
function group(name: string, from: Registry = registry): GroupDef {
  const def = lookupGroup(from, name);
  if (def === null) {
    throw new Error(`Group ${name} missing from the test registry.`);
  }
  return def;
}

/**
 * @pre none.
 * @post Returns mini's registry with a second state `focus` after `hover`, which textColor (responsive) also accepts.
 */
function registryWithFocus(): Registry {
  const base: Registry = { ...registry, states: [...registry.states, { key: 'focus', prefix: 'focus:', label: 'Focus' }] };
  return withGroup(base, 'textColor', { states: ['hover', 'focus'] });
}

/**
 * @pre style is arbitrary data, possibly outside the declared input type.
 * @post Returns the result of normalizeStyle on it against registry.
 */
function normalizeLoose(style: unknown, against: Registry = registry): ReturnType<typeof normalizeStyle> {
  return normalizeStyle(style as Record<string, StyleValueInput>, against);
}

describe('InvalidValueError', () => {
  it('is an Error carrying the path and message', () => {
    const error = new InvalidValueError('style.textSize.md', 'Unknown value.');
    expect(error).toBeInstanceOf(Error);
    expect(error).toBeInstanceOf(InvalidValueError);
    expect(error.name).toBe('InvalidValueError');
    expect(error.path).toBe('style.textSize.md');
    expect(error.message).toBe('Unknown value.');
  });
});

describe('parseStyleKey', () => {
  it('parses base to no breakpoint and no state', () => {
    expect(parseStyleKey('base', registry)).toEqual({ breakpoint: null, state: null });
  });

  it('parses every non-base breakpoint key', () => {
    for (const key of ['sm', 'md', 'lg', 'xl']) {
      expect(parseStyleKey(key, registry)?.breakpoint?.key).toBe(key);
      expect(parseStyleKey(key, registry)?.state).toBeNull();
    }
  });

  it('parses a state key', () => {
    const parsed = parseStyleKey('hover', registry);
    expect(parsed?.breakpoint).toBeNull();
    expect(parsed?.state?.prefix).toBe('hover:');
  });

  it('parses a bp:state combination', () => {
    const parsed = parseStyleKey('md:hover', registry);
    expect(parsed?.breakpoint?.prefix).toBe('md:');
    expect(parsed?.state?.prefix).toBe('hover:');
  });

  it.each(['', '2xl', 'base:hover', 'hover:md', 'md:', ':hover', 'md:hover:x', 'md:lg', 'hover:hover', 'MD'])(
    'rejects %j',
    (key) => {
      expect(parseStyleKey(key, registry)).toBeNull();
    },
  );
});

describe('canonicalKeyOrder', () => {
  it('lists base, breakpoints, states, then bp:state bp-major', () => {
    expect(canonicalKeyOrder(registry)).toEqual(['base', 'sm', 'md', 'lg', 'xl', 'hover', 'sm:hover', 'md:hover', 'lg:hover', 'xl:hover']);
  });

  it('orders combinations by breakpoint first, then by state in registry order', () => {
    expect(canonicalKeyOrder(registryWithFocus()).slice(5)).toEqual([
      'hover',
      'focus',
      'sm:hover',
      'sm:focus',
      'md:hover',
      'md:focus',
      'lg:hover',
      'lg:focus',
      'xl:hover',
      'xl:focus',
    ]);
  });
});

describe('lookupGroup / classFor / resolveValueKey', () => {
  it('only finds own groups', () => {
    expect(lookupGroup(registry, 'textSize')?.label).toBe('Text size');
    expect(lookupGroup(registry, 'toString')).toBeNull();
    expect(lookupGroup(registry, '__proto__')).toBeNull();
    expect(lookupGroup(registry, 'constructor')).toBeNull();
  });

  it('returns the class of a value key and null for an unknown one', () => {
    expect(classFor(group('bgColor'), 'gradient-neutral')).toBe('bg-linear-to-br from-[var(--fl-neutral-600)] to-[var(--fl-neutral-800)]');
    expect(classFor(group('bgColor'), 'nope')).toBeNull();
  });

  it('resolves a value key to itself and an alias to its target', () => {
    expect(resolveValueKey(group('textSize'), 'sm')).toBe('sm');
    expect(resolveValueKey(group('textSize'), 'small')).toBe('sm');
    expect(resolveValueKey(group('textSize'), 'huge')).toBeNull();
  });

  it('prefers a value key over an alias of the same name', () => {
    const patched = withGroup(registry, 'textSize', { aliases: { sm: 'h2' } });
    expect(resolveValueKey(group('textSize', patched), 'sm')).toBe('sm');
  });

  it('does not follow an alias whose target is not a value key, nor chain aliases', () => {
    const dangling = withGroup(registry, 'textSize', { aliases: { tiny: 'xs' } });
    expect(resolveValueKey(group('textSize', dangling), 'tiny')).toBeNull();
    const chained = withGroup(registry, 'textSize', { aliases: { tiny: 'small', small: 'sm' } });
    expect(resolveValueKey(group('textSize', chained), 'tiny')).toBeNull();
  });

  it('ignores inherited alias names and an alias map encoded as an empty list', () => {
    expect(resolveValueKey(group('textSize'), 'toString')).toBeNull();
    const listAliases = withGroup(registry, 'textSize', { aliases: [] });
    expect(resolveValueKey(group('textSize', listAliases), 'small')).toBeNull();
  });
});

describe('normalizeStyle', () => {
  it('orders groups by registry.order, not by input order', () => {
    const out = normalizeStyle({ buttonSize: 'sm', zIndex: '0', textSize: 'h2', alignSelf: 'start' }, registry);
    expect(Object.keys(out)).toEqual(['textSize', 'zIndex', 'alignSelf', 'buttonSize']);
  });

  it('orders map keys canonically, with breakpoints in registry order rather than alphabetically', () => {
    const out = normalizeStyle({ paddingTop: { xl: '0', lg: '0.5', sm: 'md', md: '0', base: '0.5' } }, registry);
    expect(Object.keys(out.paddingTop as object)).toEqual(['base', 'sm', 'md', 'lg', 'xl']);
  });

  it('orders several states and bp:state keys canonically', () => {
    const withFocus = registryWithFocus();
    const out = normalizeStyle(
      { textColor: { 'md:focus': 'white', focus: 'white', 'sm:hover': 'white', hover: 'white', 'md:hover': 'white', lg: 'white' } },
      withFocus,
    );
    expect(Object.keys(out.textColor as object)).toEqual(['lg', 'hover', 'focus', 'sm:hover', 'md:hover', 'md:focus']);
    expectCanonicalOrder(out, withFocus);
  });

  it('keeps a map without base as a map, even with a single key', () => {
    expect(normalizeStyle({ textSize: { md: 'h2' } }, registry)).toEqual({ textSize: { md: 'h2' } });
  });

  it('collapses a map to a scalar only when base is the sole remaining key', () => {
    expect(normalizeStyle({ textColor: { base: 'white', hover: '' } }, registry)).toEqual({ textColor: 'white' });
    expect(normalizeStyle({ textColor: { base: 'white', hover: 'white' } }, registry)).toEqual({
      textColor: { base: 'white', hover: 'white' },
    });
  });

  it('resolves aliases in scalars and in maps', () => {
    expect(normalizeStyle({ textSize: 'small', paddingTop: { md: 'medium' } }, registry)).toEqual({
      textSize: 'sm',
      paddingTop: { md: 'md' },
    });
  });

  it('is idempotent', () => {
    const once = normalizeStyle({ textColor: { hover: 'primary-500', base: 'white' }, textSize: { base: 'small' } }, registry);
    expect(normalizeStyle(once, registry)).toEqual(once);
    expectCanonicalOrder(normalizeStyle(once, registry), registry);
  });

  it('does not mutate its input', () => {
    const input = { textColor: { hover: 'primary-500', base: 'white', md: null }, textSize: { base: 'small' }, zIndex: '' };
    const snapshot = structuredClone(input);
    normalizeStyle(input, registry);
    expect(input).toEqual(snapshot);
  });

  it('returns fresh objects that do not alias the input maps', () => {
    const input = { textColor: { base: 'white', hover: 'white' } };
    const out = normalizeStyle(input, registry);
    expect(out.textColor).not.toBe(input.textColor);
  });

  it('returns an empty style for an empty object and for an empty list (an empty PHP map)', () => {
    expect(normalizeStyle({}, registry)).toEqual({});
    expect(normalizeLoose([])).toEqual({});
  });

  it('drops a group whose value is an empty map or an empty list', () => {
    expect(normalizeLoose({ textSize: {}, textColor: [], zIndex: '10' })).toEqual({ zIndex: '10' });
  });

  describe('errors', () => {
    it('reports an unknown group at style.<g>', () => {
      expectInvalidValue(() => normalizeStyle({ fontFamily: 'serif' }, registry), 'style.fontFamily');
      expectInvalidValue(() => normalizeStyle({ fontFamily: { base: 'serif' } }, registry), 'style.fontFamily');
    });

    it('treats inherited property names as unknown groups', () => {
      expectInvalidValue(() => normalizeLoose(JSON.parse('{"__proto__": "x"}')), 'style.__proto__');
      expectInvalidValue(() => normalizeStyle({ toString: 'x' }, registry), 'style.toString');
    });

    it('reports an unknown scalar value at style.<g>', () => {
      expectInvalidValue(() => normalizeStyle({ textSize: 'huge' }, registry), 'style.textSize');
    });

    it('reports an unknown map value at style.<g>.<key>, base included', () => {
      expectInvalidValue(() => normalizeStyle({ textSize: { base: 'huge' } }, registry), 'style.textSize.base');
      expectInvalidValue(() => normalizeStyle({ textColor: { 'md:hover': 'huge' } }, registry), 'style.textColor.md:hover');
    });

    it('reports a breakpoint key on a non-responsive group', () => {
      expectInvalidValue(() => normalizeStyle({ bgColor: { lg: 'primary-500' } }, registry), 'style.bgColor.lg');
    });

    it('reports a state key the group does not allow', () => {
      expectInvalidValue(() => normalizeStyle({ paddingTop: { hover: '0' } }, registry), 'style.paddingTop.hover');
      const withFocus = registryWithFocus();
      expectInvalidValue(() => normalizeStyle({ bgColor: { focus: 'primary-500' } }, withFocus), 'style.bgColor.focus');
      expectInvalidValue(() => normalizeStyle({ textSize: { 'md:focus': 'h2' } }, withFocus), 'style.textSize.md:focus');
    });

    it('reports a bp:state key when the group is responsive but lacks the state', () => {
      expectInvalidValue(() => normalizeStyle({ textSize: { 'md:hover': 'h2' } }, registry), 'style.textSize.md:hover');
    });

    it('reports a disallowed key before looking at its value', () => {
      expectInvalidValue(() => normalizeStyle({ zIndex: { md: 'huge' } }, registry), 'style.zIndex.md');
    });

    it('reports an unknown group even when its value is unset', () => {
      expectInvalidValue(() => normalizeLoose({ fontFamily: null }), 'style.fontFamily');
      expectInvalidValue(() => normalizeLoose({ fontFamily: '' }), 'style.fontFamily');
      expectInvalidValue(() => normalizeLoose({ fontFamily: {} }), 'style.fontFamily');
    });

    it('reports a disallowed or unknown key even when its value is unset', () => {
      expectInvalidValue(() => normalizeLoose({ zIndex: { md: null } }), 'style.zIndex.md');
      expectInvalidValue(() => normalizeLoose({ textSize: { '2xl': '' } }), 'style.textSize.2xl');
      expectInvalidValue(() => normalizeLoose({ textSize: { hover: null, base: 'h2' } }), 'style.textSize.hover');
    });

    it('reports the first offending entry in input order', () => {
      expectInvalidValue(() => normalizeStyle({ zIndex: '10', textSize: 'huge', fontFamily: 'serif' }, registry), 'style.textSize');
      expectInvalidValue(() => normalizeStyle({ textColor: { md: 'huge', '2xl': 'white' } }, registry), 'style.textColor.md');
    });

    it('rejects values that are not strings', () => {
      expectInvalidValue(() => normalizeLoose({ zIndex: 10 }), 'style.zIndex');
      expectInvalidValue(() => normalizeLoose({ zIndex: true }), 'style.zIndex');
      expectInvalidValue(() => normalizeLoose({ textSize: { md: 2 } }), 'style.textSize.md');
      expectInvalidValue(() => normalizeLoose({ textSize: { md: { base: 'h2' } } }), 'style.textSize.md');
    });

    it('rejects a non-empty list value through its numeric keys', () => {
      expectInvalidValue(() => normalizeLoose({ textSize: ['h2'] }), 'style.textSize.0');
    });

    it('rejects a style that is not an object', () => {
      expectInvalidValue(() => normalizeLoose('textSize'), 'style');
      expectInvalidValue(() => normalizeLoose(null), 'style');
    });
  });
});
