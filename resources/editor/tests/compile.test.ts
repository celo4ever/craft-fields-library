/// <reference types="vite/client" />
import { describe, expect, it, vi } from 'vitest';
import { compileNode, splitTokens } from '../src/core/compile';
import type { RefResolver, Registry, StyleNode } from '../src/core/types';
import { expectInvalidValue, mini, refResolver, withGroup } from './helpers/fixture';

const registry = mini.registry;

const GRADIENT = ['bg-linear-to-br', 'from-[var(--fl-neutral-600)]', 'to-[var(--fl-neutral-800)]'];
const BG_IMAGE = 'bg-[image:var(--fl-bg)] bg-cover bg-center bg-no-repeat';
const BG_HOVER = 'hover:bg-[image:var(--fl-bg-hover)]';

/**
 * @pre node is arbitrary data, possibly outside the declared StyleNode type.
 * @post Returns compileNode's result for it against against, resolving refs through refs.
 */
function compileLoose(node: unknown, refs?: Record<string, unknown>, against: Registry = registry): string {
  return compileNode(node as StyleNode, against, refResolver(refs as Record<string, StyleNode> | undefined));
}

/**
 * @pre none.
 * @post Returns true iff the joined string has no duplicate tokens and no leading, trailing or repeated spaces.
 */
function isCleanJoin(classes: string): boolean {
  const tokens = classes.split(' ');
  return classes === '' || (tokens.every((t) => t !== '') && new Set(tokens).size === tokens.length);
}

describe('splitTokens', () => {
  it('splits on runs of TAB, LF, FF, CR and SPACE and drops empty strings', () => {
    expect(splitTokens(' a\tb\nc\fd\re  \t\n\r\f f ')).toEqual(['a', 'b', 'c', 'd', 'e', 'f']);
  });

  it('does not split on VT, which is not WHATWG ASCII whitespace', () => {
    expect(splitTokens('a\x0Bb c')).toEqual(['a\x0Bb', 'c']);
  });

  it('returns no tokens for an empty or blank string', () => {
    expect(splitTokens('')).toEqual([]);
    expect(splitTokens(' \t\r\n ')).toEqual([]);
  });

  it('does not split on non-ASCII whitespace', () => {
    expect(splitTokens('a b c d e　f')).toEqual(['a b', 'c d', 'e　f']);
  });

  it('keeps tokens verbatim, including brackets, colons and slashes', () => {
    expect(splitTokens('md:hover:[font-size:var(--x)] w-1/2')).toEqual(['md:hover:[font-size:var(--x)]', 'w-1/2']);
  });
});

describe('compileNode', () => {
  describe('prefixes', () => {
    it('emits no prefix for base', () => {
      expect(compileNode({ style: { textColor: { base: 'white' } } }, registry)).toBe('text-white');
    });

    it('prefixes every token of a multi-token class at a breakpoint', () => {
      expect(compileNode({ style: { buttonSize: { xl: 'md' } } }, registry)).toBe(
        'xl:px-[var(--fl-spacing-md)] xl:py-[var(--fl-spacing-sm)]',
      );
    });

    it('prefixes every token of a multi-token class at a state', () => {
      expect(compileNode({ style: { bgColor: { hover: 'gradient-neutral' } } }, registry)).toBe(
        GRADIENT.map((t) => `hover:${t}`).join(' '),
      );
    });

    it('prefixes every token of a multi-token class at a bp:state with the bp prefix first', () => {
      const responsiveBg = withGroup(registry, 'bgColor', { responsive: true });
      expect(compileNode({ style: { bgColor: { 'lg:hover': 'gradient-neutral' } } }, responsiveBg)).toBe(
        GRADIENT.map((t) => `lg:hover:${t}`).join(' '),
      );
    });

    it('prefixes a token that already carries a state prefix', () => {
      const responsiveHover = withGroup(registry, 'hoverEffect', { responsive: true });
      expect(compileNode({ style: { hoverEffect: { md: 'scale' } } }, responsiveHover)).toBe(
        'md:hover:scale-105 md:transition-all md:duration-200',
      );
    });

    it('uses the prefixes declared by the registry, not the keys', () => {
      const custom: Registry = {
        ...registry,
        breakpoints: registry.breakpoints.map((bp) => (bp.key === 'md' ? { ...bp, prefix: 'tablet:' } : bp)),
        states: [{ key: 'hover', prefix: 'hocus:', label: 'Hover' }],
      };
      expect(compileNode({ style: { textColor: { md: 'white', 'md:hover': 'white', hover: 'white' } } }, custom)).toBe(
        'tablet:text-white hocus:text-white tablet:hocus:text-white',
      );
    });

    it('treats prefixed and unprefixed forms of a token as distinct', () => {
      expect(compileNode({ style: { paddingTop: { base: '0', md: '0', lg: '0' } } }, registry)).toBe('pt-0 md:pt-0 lg:pt-0');
    });
  });

  describe('order and dedupe', () => {
    it('emits groups in registry.order and map entries in canonical key order, regardless of input order', () => {
      const node: StyleNode = { style: { zIndex: '10', paddingTop: { lg: '0', base: 'md' }, textSize: { md: 'sm', base: 'h2' } } };
      expect(compileNode(node, registry)).toBe(
        '[font-size:var(--fl-text-h2)] md:text-sm pt-[var(--fl-spacing-md)] lg:pt-0 z-10',
      );
    });

    it('keeps the first occurrence of a duplicated token across groups', () => {
      expect(compileNode({ style: { buttonVariant: 'primary', textColor: 'white', bgColor: 'primary-500' } }, registry)).toBe(
        'text-white bg-[var(--fl-primary-500)]',
      );
    });

    it('applies dedupe across ref, style, bg and extra', () => {
      const node: StyleNode = {
        ref: 'p',
        style: { zIndex: '10' },
        bg: { image: 'a1' },
        extra: 'bg-cover z-10 text-white keep-me',
      };
      const refs = { p: { style: { textColor: 'white' }, extra: 'bg-center z-10' } };
      expect(compileNode(node, registry, refResolver(refs))).toBe(
        'text-white bg-center z-10 bg-[image:var(--fl-bg)] bg-cover bg-no-repeat keep-me',
      );
    });

    it('produces a single-space join with no duplicates', () => {
      const out = compileNode(
        { style: { bgColor: { base: 'gradient-neutral', hover: 'gradient-neutral' } }, extra: '  bg-linear-to-br   x ' },
        registry,
      );
      expect(isCleanJoin(out)).toBe(true);
    });
  });

  describe('refs', () => {
    it('does not call the resolver when the node has no ref', () => {
      const resolve = vi.fn(() => ({}));
      compileNode({ style: { textColor: 'white' } }, registry, resolve);
      compileNode({ ref: null, style: { textColor: 'white' } }, registry, resolve);
      compileNode({ ref: '', style: { textColor: 'white' } }, registry, resolve);
      expect(resolve).not.toHaveBeenCalled();
    });

    it('keeps appearance groups when no resolver is given', () => {
      expect(compileNode({ ref: 'p', style: { textColor: 'white' } }, registry)).toBe('text-white');
      expect(compileNode({ ref: 'p', style: { textColor: 'white' } }, registry, null)).toBe('text-white');
    });

    it('keeps appearance groups when the resolver returns null or undefined', () => {
      expect(compileNode({ ref: 'p', style: { textColor: 'white' } }, registry, () => null)).toBe('text-white');
      /**
       * @pre none.
       * @post Returns undefined for every uid, a result the RefResolver type does not allow.
       */
      const returnsUndefined = (() => undefined) as unknown as RefResolver;
      expect(compileNode({ ref: 'p', style: { textColor: 'white' } }, registry, returnsUndefined)).toBe('text-white');
    });

    it('passes the uid to the resolver and the same resolver down the ref chain', () => {
      const refs: Record<string, StyleNode> = { outer: { ref: 'inner' }, inner: { style: { zIndex: '0' } } };
      const resolve = vi.fn(refResolver(refs));
      expect(compileNode({ ref: 'outer' }, registry, resolve)).toBe('z-0');
      expect(resolve.mock.calls).toEqual([['outer'], ['inner']]);
    });

    it('skips every appearance group of the node, keeping the other groups', () => {
      const node: StyleNode = {
        ref: 'p',
        style: {
          textSize: 'h2',
          textColor: 'white',
          bgColor: 'primary-500',
          paddingTop: '0',
          zIndex: '0',
          containerDisplay: 'flex',
          alignSelf: 'center',
          hoverEffect: 'scale',
          buttonVariant: 'ghost',
          buttonSize: 'sm',
        },
      };
      expect(compileNode(node, registry, refResolver({ p: {} }))).toBe('pt-0 z-0 flex self-center');
    });

    it('treats a ref resolving to an empty node as resolved', () => {
      expect(compileNode({ ref: 'p', style: { textColor: 'white', zIndex: '0' } }, registry, refResolver({ p: {} }))).toBe('z-0');
    });

    it("compiles the ref's own appearance groups, bg and extra before the node's tokens", () => {
      const refs = { p: { style: { textColor: 'primary-500' }, bg: { hover: 'a2' }, extra: 'rounded' } };
      expect(compileNode({ ref: 'p', style: { zIndex: '10' }, extra: 'shadow' }, registry, refResolver(refs))).toBe(
        `text-[var(--fl-primary-500)] ${BG_HOVER} rounded z-10 shadow`,
      );
    });

    it("does not skip a ref's appearance groups because of a ref it cannot resolve", () => {
      const refs = { p: { ref: 'missing', style: { textColor: 'white' } } };
      expect(compileNode({ ref: 'p', style: { textColor: 'primary-500' } }, registry, refResolver(refs))).toBe('text-white');
    });

    it("propagates an InvalidValueError from the ref's style", () => {
      const refs = { p: { style: { textSize: 'huge' } } };
      expectInvalidValue(() => compileNode({ ref: 'p' }, registry, refResolver(refs)), 'style.textSize');
    });
  });

  describe('bg', () => {
    it('emits bgImage then bgHoverImage after the style groups', () => {
      expect(compileNode({ bg: { hover: 'a2', image: 'a1' }, style: { zIndex: '0' } }, registry)).toBe(`z-0 ${BG_IMAGE} ${BG_HOVER}`);
    });

    it('emits nothing for null, empty or missing asset uids', () => {
      expect(compileNode({ bg: { image: null, hover: '' } }, registry)).toBe('');
      expect(compileNode({ bg: {} }, registry)).toBe('');
      expect(compileLoose({ bg: [] })).toBe('');
    });

    it('splits system classes on any whitespace run', () => {
      const spaced: Registry = { ...registry, system: { bgImage: ' a \t b\n', bgHoverImage: 'hover:c  hover:d', componentGroup: 'group/fl', itemGroup: 'group/item', styleGroup: 'group/style', fieldGroup: 'group/field', sizeContainer: '@container' } };
      expect(compileNode({ bg: { image: 'x', hover: 'y' } }, spaced)).toBe('a b hover:c hover:d');
    });

    it('emits the bg classes even when the node has a resolved ref', () => {
      expect(compileNode({ ref: 'p', bg: { image: 'a1' } }, registry, refResolver({ p: {} }))).toBe(BG_IMAGE);
    });
  });

  describe('extra', () => {
    it('appends extra tokens unchanged and last', () => {
      expect(compileNode({ extra: 'md:hover:!font-[600] Custom_Class', style: { zIndex: '0' } }, registry)).toBe(
        'z-0 md:hover:!font-[600] Custom_Class',
      );
    });

    it('ignores a missing or blank extra', () => {
      expect(compileNode({ style: { zIndex: '0' }, extra: '' }, registry)).toBe('z-0');
      expect(compileNode({ style: { zIndex: '0' }, extra: ' \n ' }, registry)).toBe('z-0');
    });
  });

  describe('malformed nodes', () => {
    it('rejects a ref that is neither a string nor null, even without a resolver', () => {
      expectInvalidValue(() => compileLoose({ ref: 5 }), 'ref');
      expectInvalidValue(() => compileNode({ ref: 5 } as unknown as StyleNode, registry), 'ref');
    });

    it('rejects a resolver result that is neither a node nor null', () => {
      /**
       * @pre none.
       * @post Returns the string 'p' for every uid, a result the RefResolver type does not allow.
       */
      const returnsString = (() => 'p') as unknown as RefResolver;
      expectInvalidValue(() => compileNode({ ref: 'p' }, registry, returnsString), 'ref');
    });

    it('rejects a self-referencing ref', () => {
      expectInvalidValue(() => compileLoose({ ref: 'a' }, { a: { ref: 'a' } }), 'ref');
    });

    it('rejects a ref cycle across several nodes without calling the resolver again', () => {
      const refs: Record<string, StyleNode> = { a: { ref: 'b' }, b: { ref: 'c' }, c: { ref: 'a' } };
      const resolve = vi.fn(refResolver(refs));
      expectInvalidValue(() => compileNode({ ref: 'a' }, registry, resolve), 'ref');
      expect(resolve.mock.calls).toEqual([['a'], ['b'], ['c']]);
    });

    it('allows a node whose own ref names a node outside the chain', () => {
      const refs: Record<string, StyleNode> = { a: { ref: 'b', style: { zIndex: '0' } }, b: { style: { zIndex: '10' } } };
      expect(compileNode({ ref: 'a' }, registry, refResolver(refs))).toBe('z-10 z-0');
    });

    it('rejects a style that is not an object', () => {
      expectInvalidValue(() => compileLoose({ style: 'textSize' }), 'style');
      expectInvalidValue(() => compileLoose({ style: false }), 'style');
    });

    it('rejects a bg that is neither an object nor null, and slots that are neither strings nor null', () => {
      expectInvalidValue(() => compileLoose({ bg: 'asset' }), 'bg');
      expectInvalidValue(() => compileLoose({ bg: { image: 12 } }), 'bg.image');
      expectInvalidValue(() => compileLoose({ bg: { image: 'a', hover: true } }), 'bg.hover');
    });

    it('rejects an extra that is neither a string nor null', () => {
      expectInvalidValue(() => compileLoose({ extra: ['a'] }), 'extra');
      expect(compileLoose({ extra: null, style: { zIndex: '0' } })).toBe('z-0');
    });

    it('reports the first offending field in ref, style, bg, extra order', () => {
      expectInvalidValue(() => compileLoose({ ref: 1, style: { nope: 'x' }, bg: 'x', extra: 1 }), 'ref');
      expectInvalidValue(() => compileLoose({ style: { nope: 'x' }, bg: 'x', extra: 1 }), 'style.nope');
      expectInvalidValue(() => compileLoose({ bg: { image: 1, hover: 1 }, extra: 1 }), 'bg.image');
      expectInvalidValue(() => compileLoose({ bg: { hover: 1 }, extra: 1 }), 'bg.hover');
    });

    it("reports a ref node's error before the node's own style error", () => {
      expectInvalidValue(() => compileLoose({ ref: 'p', style: { nope: 'x' } }, { p: { extra: 3 } }), 'extra');
    });
  });

  describe('input handling', () => {
    it('returns an empty string for an empty node and for an empty list (an empty PHP map)', () => {
      expect(compileNode({}, registry)).toBe('');
      expect(compileLoose([])).toBe('');
      expect(compileLoose({ style: [] })).toBe('');
    });

    it('resolves aliases before looking up the class', () => {
      expect(compileNode({ style: { textSize: { base: 'small', lg: 'small' } } }, registry)).toBe('text-sm lg:text-sm');
    });

    it('ignores visibleWhen', () => {
      expect(compileNode({ style: { alignSelf: 'start', containerDisplay: 'block' } }, registry)).toBe('block self-start');
    });

    it('throws InvalidValueError with the normalize path for invalid style data', () => {
      expectInvalidValue(() => compileNode({ style: { fontFamily: 'serif' } }, registry), 'style.fontFamily');
      expectInvalidValue(() => compileNode({ style: { textSize: { md: 'huge' } } }, registry), 'style.textSize.md');
      expectInvalidValue(() => compileNode({ style: { zIndex: { md: '10' } } }, registry), 'style.zIndex.md');
    });

    it('does not mutate the node, its refs or the registry', () => {
      const node: StyleNode = { ref: 'p', style: { textSize: { base: 'small' }, zIndex: '0' }, bg: { image: 'a' }, extra: 'x' };
      const refs = { p: { style: { textColor: { hover: 'white', base: 'white' } } } };
      const before = structuredClone({ node, refs, registry });
      compileNode(node, registry, refResolver(refs));
      expect({ node, refs, registry }).toEqual(before);
    });

    it('is deterministic', () => {
      const node: StyleNode = { style: { textColor: { hover: 'white', base: 'primary-500' }, buttonSize: { md: 'sm' } }, extra: 'a b a' };
      expect(compileNode(node, registry)).toBe(compileNode(node, registry));
    });
  });
});

describe('core purity', () => {
  const sources = import.meta.glob('../src/core/*.ts', { query: '?raw', import: 'default', eager: true });

  /**
   * @pre source is TypeScript text without `//` or `/*` inside string or regex literals.
   * @post Returns source with block and line comments removed.
   */
  const stripComments = (source: string): string => source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/\/\/[^\n]*/g, '');

  it('covers the core modules', () => {
    expect(Object.keys(sources).map((file) => file.replace(/^.*\//, '')).sort()).toEqual([
      'canonicalize.ts',
      'compile.ts',
      'componentHover.ts',
      'containerSize.ts',
      'errorPaths.ts',
      'extraConflicts.ts',
      'formStates.ts',
      'itemHover.ts',
      'manifest.ts',
      'normalize.ts',
      'pattern.ts',
      'runtimeStates.ts',
      'states.ts',
      'styleRefs.ts',
      'styleValue.ts',
      'tabs.ts',
      'types.ts',
      'visibility.ts',
      'visibleWhen.ts',
    ]);
  });

  it('imports nothing but sibling core modules and the editor types', () => {
    const specifier = /(?:\bfrom\s*|\bimport\s*\(?\s*|\brequire\s*\(\s*)['"]([^'"]+)['"]/g;
    const specifiers = Object.values(sources).flatMap((source) =>
      [...stripComments(String(source)).matchAll(specifier)].map((m) => m[1] ?? ''),
    );
    expect(specifiers.length).toBeGreaterThan(0);
    const allowed = /^\.\/(?:types|normalize|compile|manifest|canonicalize|styleRefs|visibleWhen|visibility|extraConflicts|errorPaths|componentHover|containerSize|tabs|states|itemHover|formStates|pattern|styleValue)$|^\.\.\/types\/(?:api|manifest|preset|registry|settings)$/;
    expect(specifiers.filter((s) => !allowed.test(s))).toEqual([]);
  });

  it('does not reference globals with side effects', () => {
    const forbidden = /\b(?:window|document|globalThis|localStorage|fetch|console|Math\.random|Date|process)\b/;
    for (const [file, source] of Object.entries(sources)) {
      expect(forbidden.test(stripComments(String(source))), file).toBe(false);
    }
  });
});

