import { describe, expect, it } from 'vitest';
import {
  editorFor,
  findNode,
  flattenNodes,
  nodeIds,
  previewStatesOf,
  referencedComponents,
  toggleDefaults,
  variantNodes,
} from '../../src/core/manifest';
import type { Manifest, VariantEditor } from '../../src/types/manifest';
import { manifest, manifests } from './support';

describe('manifest helpers', () => {
  it('flattens every variant in pre-order with parents, depths and child ids', () => {
    let total = 0;
    for (const m of Object.values(manifests)) {
      for (const [variant, def] of Object.entries(m.variants)) {
        const flat = flattenNodes(def.nodes);
        total += flat.length;
        expect(flat.map((n) => n.id)).toEqual(nodeIds(m, variant));
        for (const node of flat) {
          if (node.parent === null) {
            expect(node.depth).toBe(0);
          } else {
            const parent = flat.find((n) => n.id === node.parent);
            expect(parent?.childIds).toContain(node.id);
            expect(node.depth).toBe((parent?.depth ?? -1) + 1);
            expect(flat.indexOf(parent!)).toBeLessThan(flat.indexOf(node));
          }
        }
      }
    }
    // 323 before P7 gave the nav (3 variants) and the footer a logo node, 327 before P8 gave the three
    // entries variants a load-more row, 330 before 2.4.0 took the subtitle out of both Content variants, 328
    // before the footer description, the FAQ question headings (2 variants) and the featured entries' section
    // CTA button became nodes, 332 before 2.6.0 took the newsletter (6) out of the footer and the link row (2)
    // out of the featured entries and added the footer's social rows (2), the nav link lists (3) and the FAQ
    // icons (2), 331 before P13 gave the button and link styles their «Icon» (2), 333 before the Form module (7),
    // 340 before its form's parts (16), 356 before the row buttons part (1) and the footer's newsletter, a form and
    // its parts (18), 375 before the Tabs module (20), 395 before the nav (3 variants) and the footer took their
    // Container (4), 399 before the carousel and the hero carousel took their controls (8), 407 before 2.14.0 folded
    // Content's card variant (7) into standard, 428 before the footer without form lost its form (18) and gained its
    // image panel and contact (5), and the footer with form (41) joined, 428 before the Pricing module (cards and table,
    // 85) joined, 513 before 2.17.0 drew every heading's parts: the chip's icon (20), the chip and its icon in Hero, Hero
    // carousel, Content and CTA and Content's subtitle (9), and the footer contact's email and address (2), 544 before
    // 2.18.0 gave the three moving variants their pause control (3), 598 before 2.19.0 made every element a template
    // drew a node of its own (P15), 700 before 2.21.0 gave the Section a shape divider at each edge (2), 702 before the
    // Timeline module (22) joined, 724 before the Countdown module (26) joined, 750 before the Table of contents (11), 804
    // before the Section's cursor label (2), 806 before the Entries card link, one per card of each variant and the
    // featured card's (4).
    expect(total).toBe(810);
  });

  it('memoizes variant nodes per manifest and returns [] for an unknown variant', () => {
    const hero = manifest('hero');
    expect(variantNodes(hero, 'default')).toBe(variantNodes(hero, 'default'));
    expect(variantNodes(hero, 'nope')).toEqual([]);
    expect(findNode(hero, 'default', 'heading.title')?.parent).toBe('titlesCol');
  });

  it('keeps the nav end CTA as its own node without a viewport (P2 §10.6)', () => {
    const cta = findNode(manifest('nav'), 'end', 'cta');
    expect(cta).not.toBeNull();
    expect(cta?.viewport).toBeNull();
    expect(findNode(manifest('nav'), 'end', 'mobileMenu')?.viewport).toBe('mobile');
  });

  it('reads preview states in every accepted form', () => {
    expect(previewStatesOf(['a', 'b'])).toEqual([
      { key: 'a', label: 'a', reveals: [], states: [] },
      { key: 'b', label: 'b', reveals: [], states: [] },
    ]);
    expect(previewStatesOf([{ key: 'a', label: 'Open A', reveals: ['panel', 7 as unknown as string], states: ['invalid', 3 as unknown as string] }, { name: 'b' }, { label: 'no key' }])).toEqual([
      { key: 'a', label: 'Open A', reveals: ['panel'], states: ['invalid'] },
      { key: 'b', label: 'b', reveals: [], states: [] },
    ]);
    expect(previewStatesOf({ dropdownOpen: { label: 'Dropdown open' }, other: null })).toEqual([
      { key: 'dropdownOpen', label: 'Dropdown open', reveals: [], states: [] },
      { key: 'other', label: 'other', reveals: [], states: [] },
    ]);
    expect(previewStatesOf(undefined)).toEqual([]);
    expect(editorFor(manifest('nav'), 'start').previewStates.map((s) => [s.key, s.reveals])).toEqual([
      ['dropdownOpen', ['dropdownPanel']],
      ['mobileMenuOpen', ['mobileMenu']],
      ['mobileDropdownOpen', ['mobileDropdownList']],
    ]);
  });

  it('merges editor.variants over the component-level editor values (MAN1)', () => {
    const feature = manifest('feature');
    const base = editorFor(feature, 'list');
    const withVariants: Manifest = {
      ...feature,
      editor: {
        ...feature.editor,
        placeholders: { items: ['component'], title: 'T' },
        variants: { list: { repeat: { prop: 'items', default: 6, min: 1, max: 8 }, placeholders: { items: ['variant'] } }, split: { repeat: null } },
      },
    };
    expect(editorFor(withVariants, 'list').repeat?.default).toBe(6);
    expect(editorFor(withVariants, 'list').placeholders).toEqual({ items: ['variant'], title: 'T' });
    expect(editorFor(withVariants, 'split').repeat).toBeNull();
    expect(editorFor(withVariants, 'grid').repeat).toEqual(feature.editor.repeat);
    const variants = feature.editor.variants;
    const own: Readonly<Record<string, VariantEditor>> = variants === undefined || Array.isArray(variants) ? {} : (variants as Readonly<Record<string, VariantEditor>>);
    expect(base.repeat).toEqual(own.list?.repeat !== undefined ? own.list.repeat : feature.editor.repeat);
    expect(editorFor({ ...feature, editor: { ...feature.editor, variants: [] } }, 'list').repeat).toEqual(feature.editor.repeat);
  });

  it('reads the P2 §10.6 per-variant repeats from the MAN4 export', () => {
    expect(editorFor(manifest('feature'), 'list').repeat?.default).toBe(6);
    expect(editorFor(manifest('feature'), 'grid').repeat?.default).toBe(4);
    expect(editorFor(manifest('entries'), 'featured').repeat?.default).toBe(3);
    expect(editorFor(manifest('entries'), 'cards').repeat?.default).toBe(6);
    expect(editorFor(manifest('nav'), 'start').previewStates.every((state) => state.label !== state.key)).toBe(true);
  });

  it('lists defaults and referenced components', () => {
    expect(toggleDefaults(manifest('hero'))).toEqual({});
    expect(toggleDefaults(manifest('carousel'))).toEqual({ wrapAround: true, autoPlay: false });
    expect(referencedComponents(manifest('hero'), 'default')).toEqual(['button-style', 'link-style']);
    expect(referencedComponents(manifest('testimonials'), 'grid')).toEqual(['testimonials-card']);
  });
});
