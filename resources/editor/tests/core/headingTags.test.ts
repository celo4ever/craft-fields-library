import { describe, expect, it } from 'vitest';
import { setNodeTag } from '../../src/commands';
import { cloneJson } from '../../src/commands/snapshot';
import { changeProblem } from '../../src/commands/validate';
import { canonicalize } from '../../src/core/canonicalize';
import { PHRASING_TAGS, TEXT_TAGS, findNode, tagChoices, variantNodes } from '../../src/core/manifest';
import type { Settings, SettingsDraft } from '../../src/types/settings';
import { ctxFor, manifest, shipped } from './support';

// A text's HTML tag, chosen per preset (P12, docs/specs/P12-HEADING-TAGS.md), as the PHP ComponentDefinition,
// SettingsValidator and SettingsCanonicalizer decide it.

const ctx = ctxFor('hero', 'default');
const split = shipped('hero', 'split');

/**
 * @pre none.
 * @post Returns split's settings after setNodeTag(nodeId, tag), canonicalized as the store does.
 */
function withTag(nodeId: string, tag: string | null): Settings {
  const draft = cloneJson(split.settings) as SettingsDraft;
  setNodeTag(nodeId, tag, findNode(ctx.manifest, ctx.variant, nodeId)!.tag).apply(draft, ctx);
  return canonicalize(draft, ctx);
}

describe('heading tags (P12, PHP ComponentDefinition + SettingsValidator)', () => {
  it('offers every heading level and the paragraph to a text with no child, and none to a rich text, a wrapper or a link', () => {
    const hero = manifest('hero');
    const choosable = variantNodes(hero, 'default').filter((node) => tagChoices(node).length > 0).map((node) => node.id);

    expect(TEXT_TAGS).toEqual(['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p']);
    expect(choosable).toEqual(['heading.title', 'heading.subtitle']);
    expect(findNode(hero, 'default', 'heading.description')?.tag).toBe('div');
    expect(tagChoices(null)).toEqual([]);
    expect(hero.heading).toBe('heading.title');
    expect(manifest('nav').heading ?? null).toBeNull();
  });

  it('offers them to a text that holds only phrasing elements, as the FAQ question heading holds its button, and to no wrapper of blocks', () => {
    const faqs = manifest('faqs');

    for (const variant of ['columns', 'two-columns']) {
      expect(tagChoices(findNode(faqs, variant, 'questionHeading'))).toEqual(TEXT_TAGS);
      expect(findNode(faqs, variant, 'questionHeading')?.childTags).toEqual(['button']);
      expect(tagChoices(findNode(faqs, variant, 'question'))).toEqual([]);
    }
    expect(tagChoices({ ...findNode(faqs, 'columns', 'questionHeading')!, childTags: ['div'] })).toEqual([]);
    expect(PHRASING_TAGS).toContain('button');
    expect(PHRASING_TAGS).not.toContain('div');
  });

  it('keeps a chosen tag only where it differs from the manifest\'s, and clears it back to the default', () => {
    expect(withTag('heading.title', 'h2').nodes['heading.title']?.tag).toBe('h2');
    expect(withTag('heading.title', 'h1').nodes['heading.title']?.tag).toBeUndefined();
    expect(withTag('heading.title', null).nodes['heading.title']?.tag).toBeUndefined();
    expect(canonicalize({ nodes: { 'heading.title': { tag: 'h1' } } }, ctx).nodes['heading.title']).toBeUndefined();
    expect(Object.keys(canonicalize({ nodes: { 'heading.title': { tag: 'h3', extra: 'italic' } } }, ctx).nodes['heading.title'] ?? {})).toEqual(['extra', 'tag']);
  });

  it('refuses a tag on a node whose tag is fixed, and one outside the choices', () => {
    const fixed = canonicalize({ ...split.settings, nodes: { ...split.settings.nodes, 'heading.description': { tag: 'h3' } } }, ctx);
    const outside = canonicalize({ ...split.settings, nodes: { ...split.settings.nodes, 'heading.title': { tag: 'span' } } }, ctx);

    expect(changeProblem(split.settings, withTag('heading.title', 'h3'), ctx)).toBeNull();
    expect(changeProblem(split.settings, fixed, ctx)).toContain('keeps its tag (div)');
    expect(changeProblem(split.settings, outside, ctx)).toContain('nodes.heading.title.tag: Expected one of h1, h2, h3, h4, h5, h6, p.');
  });
});
