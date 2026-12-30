// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest';
import { changeProblem } from '../../src/commands/validate';
import { canonicalize } from '../../src/core/canonicalize';
import { ctxFor, manifest, registry } from './support';

describe('PHP-TS parity: validate.ts & canonicalize.ts', () => {
  it('accepts safe custom SVG on custom: "svg" options and rejects unsafe SVG markup', () => {
    const baseManifest = manifest('button-style');
    const ctx = {
      registry,
      manifest: {
        ...baseManifest,
        options: {
          ...baseManifest.options,
          icon: {
            ...baseManifest.options.icon!,
            custom: 'svg' as const,
          },
        },
      },
      variant: 'default',
    };
    const before = canonicalize({}, ctx);
    const safeSvg = '<svg viewBox="0 0 16 16" width="16" height="16"><path d="M2 8h12" stroke="currentColor"/></svg>';
    const scriptSvg = '<svg viewBox="0 0 16 16"><script>alert(1)</script></svg>';
    const handlerSvg = '<svg viewBox="0 0 16 16"><path d="M2 8h12" onclick="alert(1)"/></svg>';

    expect(changeProblem(before, { ...before, options: { ...before.options, icon: safeSvg } }, ctx)).toBeNull();
    expect(changeProblem(before, { ...before, options: { ...before.options, icon: scriptSvg } }, ctx)).toContain("has no value");
    expect(changeProblem(before, { ...before, options: { ...before.options, icon: handlerSvg } }, ctx)).toContain("has no value");
  });

  it('rejects stuck on non-sticky nodes and inStuck without a sticky ancestor, and accepts both when sticky', () => {
    const ctx = ctxFor('section', 'default');
    const before = canonicalize({}, ctx);

    const badStuck = canonicalize({ nodes: { section: { style: { bgColor: { stuck: 'white' } } } } }, ctx);
    expect(changeProblem(before, badStuck, ctx)).toContain('The stuck look is for an element whose position is sticky');

    const goodStuck = canonicalize({ nodes: { section: { style: { position: 'sticky', bgColor: { stuck: 'white' } } } } }, ctx);
    expect(changeProblem(before, goodStuck, ctx)).toBeNull();

    const badInStuck = canonicalize({ nodes: { content: { style: { textColor: { inStuck: 'ink' } } } } }, ctx);
    expect(changeProblem(before, badInStuck, ctx)).toContain('The look inside a stuck element is for an element inside a sticky one');

    const goodInStuck = canonicalize({ nodes: { section: { style: { position: 'sticky' } }, content: { style: { textColor: { inStuck: 'ink' } } } } }, ctx);
    expect(changeProblem(before, goodInStuck, ctx)).toBeNull();
  });

  it('rejects unsafe node.extra tokens matching SettingsValidator', () => {
    const ctx = ctxFor('section', 'default');
    const before = canonicalize({}, ctx);

    for (const bad of ['bg-[url(https://evil.test/x)]', 'bg-[image-set(a)]', 'bg-[src(a)]', 'bg-[\\75rl(x)]', '[@media(min-width:0)]:block']) {
      const after = canonicalize({ nodes: { section: { extra: bad } } }, ctx);
      expect(changeProblem(before, after, ctx), bad).toContain('nodes.section.extra:');
    }
    expect(changeProblem(before, canonicalize({ nodes: { section: { extra: 'relative z-10' } } }, ctx), ctx)).toBeNull();
  });

  it('preserves unknown keys in bg, node, and root maps during canonicalize()', () => {
    const ctx = ctxFor('section', 'default');
    const raw = {
      nodes: {
        section: {
          bg: { image: 'u1', hover: null, futureSlot: 'x' },
          futureNodeKey: 42,
        },
      },
      futureRootKey: { nested: true },
    };
    const out = canonicalize(raw, ctx) as unknown as Record<string, unknown>;
    const nodes = out.nodes as Record<string, Record<string, unknown>>;
    const bg = nodes.section!.bg as Record<string, unknown>;

    expect(out.futureRootKey).toEqual({ nested: true });
    expect(nodes.section!.futureNodeKey).toBe(42);
    expect(bg.futureSlot).toBe('x');
    expect(bg.image).toBe('u1');
    expect(bg.hover).toBeNull();
  });
});
