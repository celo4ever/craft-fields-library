import { describe, expect, it } from 'vitest';
import { canonicalJson, canonicalize, emptySettings, settingsEqual, type CanonicalContext } from '../../src/core/canonicalize';
import { deepFreeze } from '../../src/commands/snapshot';
import { changeProblem } from '../../src/commands/validate';
import { BG_SLOTS, NODE_KEYS, SETTINGS_SECTIONS } from '../../src/types/settings';
import type { Manifest } from '../../src/types/manifest';
import { canonicalCases, ctxFor, refusalCases, registry, settingsForm, shipped, shippedPresets, syntheticCanonicalCases } from './support';

/**
 * @pre component is shipped, or manifest is the demo one it names.
 * @post Returns the canonicalization context of the case.
 */
function caseCtx(c: { readonly component: string; readonly variant: string; readonly manifest: Manifest | null }): CanonicalContext {
  return c.manifest === null ? ctxFor(c.component, c.variant) : { registry, manifest: c.manifest, variant: c.variant };
}

describe('canonicalize (TS2) against PHP SettingsValidator', () => {
  it('covers every shipped preset in three input forms', () => {
    expect(shippedPresets.length).toBeGreaterThanOrEqual(63);
    expect(canonicalCases.length).toBe(shippedPresets.length * 3);
  });

  it('keeps the settings shape of PHP SettingsForm: its sections, node fields and background slots, in order', () => {
    expect(SETTINGS_SECTIONS).toEqual(settingsForm.sections);
    expect(NODE_KEYS).toEqual(settingsForm.nodeKeys);
    expect(BG_SLOTS).toEqual(settingsForm.bgSlots);
  });

  it.each(canonicalCases.map((c) => [c.name, c] as const))('%s', (_name, c) => {
    const actual = canonicalize(c.input, ctxFor(c.component, c.variant));
    expect(canonicalJson(actual)).toBe(JSON.stringify(c.expected));
  });
});

describe('canonicalize (TS2) against PHP SettingsValidator on the rules after P8', () => {
  it('covers the component hover, the item hover, stateRefs, every node field, the tag, the container size, the active looks, another item hovered and the look inside a scrolled header', () => {
    expect(syntheticCanonicalCases.map((c) => c.name.split(':')[0])).toEqual([
      'component hover (P9)',
      'item hover (P10)',
      'stateRefs (P10)',
      'every node field (P2 §2)',
      'tag (P12)',
      'container size (J4b)',
      'active looks (J6)',
      'another item hovered',
      'the look inside a scrolled header',
    ]);
    const everyField = syntheticCanonicalCases.find((c) => c.name.startsWith('every node field'));
    expect(Object.values(everyField?.expected.nodes ?? {}).map((node) => Object.keys(node))).toEqual([[...NODE_KEYS]]);
  });

  it.each(syntheticCanonicalCases.map((c) => [c.name, c] as const))('%s', (_name, c) => {
    const ctx = caseCtx(c);
    const actual = canonicalize(c.input, ctx);
    expect(canonicalJson(actual)).toBe(JSON.stringify(c.expected));
    expect(canonicalJson(canonicalize(actual, ctx))).toBe(canonicalJson(actual));
  });
});

describe('changeProblem against the refusals of PHP SettingsValidator', () => {
  it.each(syntheticCanonicalCases.map((c) => [c.name, c] as const))('accepts what the validator accepts: %s', (_name, c) => {
    const ctx = caseCtx(c);
    expect(changeProblem(emptySettings(ctx), canonicalize(c.input, ctx), ctx)).toBeNull();
  });

  it('covers every refusal of the rules after P8', () => {
    expect(refusalCases.map((c) => c.error.code).sort()).toEqual([
      'invalid_value',
      'ref_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'state_not_allowed',
      'tag_not_allowed',
      'unknown_key',
      'unknown_key',
    ]);
  });

  it.each(refusalCases.map((c) => [c.name, c] as const))('refuses %s with the validator\'s message', (_name, c) => {
    const ctx = caseCtx(c);
    const problem = changeProblem(emptySettings(ctx), canonicalize(c.input, ctx), ctx);
    expect([c.error.message, `${c.error.path}: ${c.error.message}`]).toContain(problem);
  });
});

describe('canonicalize (TS2) properties', () => {
  it('is idempotent and does not mutate its input on every shipped preset', () => {
    for (const preset of shippedPresets) {
      const ctx = ctxFor(preset.component, preset.variant);
      const input = deepFreeze(JSON.parse(JSON.stringify(preset.settings)) as unknown);
      const once = canonicalize(input, ctx);
      expect(canonicalJson(canonicalize(once, ctx))).toBe(canonicalJson(once));
    }
  });

  it('fills the five sections, toggle and option defaults for empty input', () => {
    const ctx = ctxFor('nav', 'start');
    const empty = emptySettings(ctx);
    expect(Object.keys(empty)).toEqual(['nodes', 'toggles', 'options', 'refs', 'samples']);
    expect(empty.toggles).toEqual({ ctaMobile: false });
    expect(empty.options).toEqual({ openMode: 'hover', mobileDropdowns: 'expand', scrolledAfter: '20', hideAfter: '80' });
    expect(canonicalize(null, ctx)).toEqual(empty);
    expect(canonicalize({ nodes: [], toggles: [], options: [], refs: [], samples: [] }, ctx)).toEqual(empty);
  });

  it('keeps data the validator would reject after the known entries, and drops wrong types', () => {
    const ctx = ctxFor('hero', 'default');
    const result = canonicalize(
      {
        nodes: {
          ghost: { extra: 'a' },
          content: {
            bg: { image: '', hover: null },
            ref: '',
            extra: 42,
            style: { notAGroup: { md: 'x', lg: '' }, textColor: 'not-a-colour', paddingAll: { base: 'md' }, gap: 7 },
          },
          section: 'oops',
        },
        toggles: { image: 'yes', extraToggle: false, description: null },
        options: { stray: 'v' },
        refs: { nope: 'x' },
        samples: { visual: '', other: 'y' },
      },
      ctx,
    );
    expect(Object.keys(result.nodes)).toEqual(['content', 'ghost']);
    expect(result.nodes.content).toEqual({ style: { textColor: 'not-a-colour', paddingAll: 'md', notAGroup: { md: 'x' } } });
    expect(Object.keys(result.nodes.content?.style ?? {})).toEqual(['textColor', 'paddingAll', 'notAGroup']);
    expect(result.toggles).toEqual({ extraToggle: false });
    expect(canonicalize({ toggles: { wrapAround: 'yes', loop: false, autoPlay: null } }, ctxFor('carousel', 'default')).toggles).toEqual({
      wrapAround: true,
      autoPlay: false,
      loop: false,
    });
    expect(result.options).toEqual({ stray: 'v' });
    expect(result.refs).toEqual({ nope: 'x' });
    expect(result.samples).toEqual({ other: 'y' });
  });

  it('compares settings by canonical form', () => {
    const preset = shipped('hero', 'split');
    const ctx = ctxFor('hero', 'default');
    const reordered = { ...preset.settings, nodes: Object.fromEntries(Object.entries(preset.settings.nodes).reverse()) };
    const hidden = { ...preset.settings, nodes: { ...preset.settings.nodes, imageCol: { style: { visibility: 'hidden' } } } };
    expect(settingsEqual(preset.settings, reordered, ctx)).toBe(true);
    expect(settingsEqual(preset.settings, hidden, ctx)).toBe(false);
  });
});
