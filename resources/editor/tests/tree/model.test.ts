import { describe, expect, it } from 'vitest';
import { canonicalize } from '../../src/core/canonicalize';
import { variantNodes } from '../../src/core/manifest';
import { ancestorsOf, breadcrumbOf, hiddenHere, hiddenMap, inViewport, nearestShown, nodeHasValue, treeKey, visibleTree } from '../../src/tree/model';
import type { Settings } from '../../src/types/settings';
import { ctxFor, manifest, manifests, shipped, withHidden } from '../core/support';

/**
 * @pre component/handle names a shipped preset.
 * @post Returns its canonical settings.
 */
function settingsOf(component: string, handle: string): Settings {
  const preset = shipped(component, handle);
  return canonicalize(preset.settings, ctxFor(component, preset.variant));
}

const none = new Set<string>();
const breakpoints = ['base', 'sm', 'md', 'lg', 'xl'];
const at = { breakpoint: 'base', breakpoints };

describe('visibleTree', () => {
  it('lists every hero node in pre-order with its level and value dot (E9, E10)', () => {
    const nodes = variantNodes(manifest('hero'), 'default');
    const settings = settingsOf('hero', 'split');
    const rows = visibleTree({ nodes, viewport: 'mobile', settings, collapsed: none, ...at });
    expect(rows.map((row) => row.id)).toEqual(nodes.map((node) => node.id));
    expect(rows.map((row) => row.level)).toEqual(nodes.map((node) => node.depth + 1));
    for (const row of rows) {
      expect(row.hasValue).toBe(nodeHasValue(settings.nodes[row.id]));
    }
    expect(rows.find((row) => row.id === 'button')?.hasValue).toBe(true);
    expect(rows.find((row) => row.id === 'content')?.label).toBe('Container');
    expect(rows.find((row) => row.id === 'heading.title')?.tag).toBe('h1');
    const retagged: Settings = { ...settings, nodes: { ...settings.nodes, 'heading.title': { ...settings.nodes['heading.title'], tag: 'h2' } } };
    const tagged = visibleTree({ nodes, viewport: 'mobile', settings: retagged, collapsed: none, ...at }).find((row) => row.id === 'heading.title');
    expect(tagged?.tag, 'the tag the preset chose (P12)').toBe('h2');
  });

  it('keeps the nav end CTA when its desktop parent is filtered out on mobile (P2 §10.6)', () => {
    const nodes = variantNodes(manifest('nav'), 'end');
    const settings = settingsOf('nav', 'links-right-dark');
    const mobile = visibleTree({ nodes, viewport: 'mobile', settings, collapsed: none, ...at });
    const ids = mobile.map((row) => row.id);
    expect(ids).not.toContain('links');
    expect(ids).not.toContain('link');
    expect(ids).toContain('cta');
    expect(ids).toContain('mobileMenu');
    expect(ids).toContain('mobileToggle');
    const cta = mobile.find((row) => row.id === 'cta');
    expect(cta?.parent).toBe('container');
    expect(cta?.level).toBe(3);
    expect(mobile.find((row) => row.id === 'nav')?.children).toEqual(['container', 'mobileMenu']);
    expect(mobile.find((row) => row.id === 'container')?.children).toEqual(['logoLink', 'cta', 'mobileBar']);

    const desktop = visibleTree({ nodes, viewport: 'desktop', settings, collapsed: none, ...at });
    const desktopIds = desktop.map((row) => row.id);
    expect(desktopIds).toEqual(['nav', 'container', 'logoLink', 'logo', 'links', 'linkList', 'linkItem', 'link', 'dropdownItem', 'dropdownHeader', 'dropdownHeaderLink', 'dropdownToggle', 'dropdown', 'dropdownChevron', 'dropdownPanel', 'dropdownLink', 'ctaWrap', 'cta']);
    expect(desktop.find((row) => row.id === 'cta')).toMatchObject({ parent: 'ctaWrap', level: 5 });
  });

  it('filters every nav variant per node, never by pruning subtrees', () => {
    for (const variant of Object.keys(manifest('nav').variants)) {
      const nodes = variantNodes(manifest('nav'), variant);
      for (const viewport of ['mobile', 'desktop'] as const) {
        const rows = visibleTree({ nodes, viewport, settings: null, collapsed: none, ...at });
        const expected = nodes.filter((node) => node.viewport === null || node.viewport === viewport).map((node) => node.id);
        expect(rows.map((row) => row.id)).toEqual(expected);
      }
    }
  });

  it('keeps every node of every non-nav component at both viewports', () => {
    for (const [handle, def] of Object.entries(manifests)) {
      for (const variant of Object.keys(def.variants)) {
        const nodes = variantNodes(def, variant);
        if (nodes.some((node) => node.viewport !== null)) {
          continue;
        }
        expect(visibleTree({ nodes, viewport: 'desktop', settings: null, collapsed: none, ...at }).length, `${handle}/${variant}`).toBe(nodes.length);
      }
    }
  });

  it('marks the nodes hidden at the breakpoint and their descendants instead of dropping them (E13, P8)', () => {
    const nodes = variantNodes(manifest('hero'), 'default');
    const hiddenSettings = canonicalize(withHidden(shipped('hero', 'split'), ['heading.description', 'buttonsRow', 'imageCol']).settings, ctxFor('hero', 'default'));
    const rows = visibleTree({ nodes, viewport: 'mobile', settings: hiddenSettings, collapsed: none, ...at });
    expect(rows).toHaveLength(nodes.length);
    expect(rows.find((row) => row.id === 'heading.description')).toMatchObject({ hidden: true, hiddenAt: 'heading.description' });
    expect(rows.find((row) => row.id === 'buttonsRow')).toMatchObject({ hidden: true, hiddenAt: 'buttonsRow' });
    expect(rows.find((row) => row.id === 'button')).toMatchObject({ hidden: false, hiddenAt: 'buttonsRow' });
    expect(rows.find((row) => row.id === 'image')).toMatchObject({ hidden: false, hiddenAt: 'imageCol' });
    expect(rows.find((row) => row.id === 'heading.title')).toMatchObject({ hidden: false, hiddenAt: null });
  });

  it('follows the previewed breakpoint: a node hidden from md up shows below it', () => {
    const nodes = variantNodes(manifest('hero'), 'default');
    const split = settingsOf('hero', 'split');
    const settings: Settings = { ...split, nodes: { ...split.nodes, imageCol: { style: { visibility: { md: 'hidden' } } } } };
    const rowAt = (breakpoint: string, id: string) => visibleTree({ nodes, viewport: 'mobile', settings, collapsed: none, breakpoint, breakpoints }).find((row) => row.id === id);
    expect(rowAt('sm', 'imageCol')).toMatchObject({ hidden: false, hiddenAt: null });
    expect(rowAt('md', 'imageCol')).toMatchObject({ hidden: true, hiddenAt: 'imageCol' });
    expect(rowAt('xl', 'image')).toMatchObject({ hidden: false, hiddenAt: 'imageCol' });
  });

  it('hides the descendants of collapsed rows and reports set size and position', () => {
    const nodes = variantNodes(manifest('hero'), 'default');
    const rows = visibleTree({ nodes, viewport: 'mobile', settings: null, collapsed: new Set(['titlesCol']), ...at });
    expect(rows.map((row) => row.id)).toEqual(['section', 'bgVideo', 'bgVideo.pause', 'bgVideo.pauseIcon', 'bgVideo.resumeIcon', 'content', 'titlesCol', 'imageCol', 'image', 'image.video', 'image.video.pause', 'image.video.pauseIcon', 'image.video.resumeIcon', 'image.animation', 'image.animation.pause', 'image.animation.pauseIcon', 'image.animation.playIcon']);
    const titles = rows.find((row) => row.id === 'titlesCol');
    expect(titles).toMatchObject({ expanded: false, setSize: 2, posInSet: 1 });
    expect(titles?.children).toEqual(['heading.chip', 'heading.title', 'heading.subtitle', 'heading.description', 'buttonsRow']);
    expect(rows.find((row) => row.id === 'imageCol')).toMatchObject({ setSize: 2, posInSet: 2, expanded: true });
  });
});

describe('tree helpers', () => {
  const nodes = variantNodes(manifest('nav'), 'end');

  it('matches viewports per node', () => {
    expect(inViewport({ viewport: null }, 'mobile')).toBe(true);
    expect(inViewport({ viewport: 'desktop' }, 'mobile')).toBe(false);
    expect(inViewport({ viewport: 'mobile' }, 'mobile')).toBe(true);
  });

  it('builds the breadcrumb root first (E16)', () => {
    expect(breadcrumbOf(nodes, 'dropdownLink').map((crumb) => crumb.label)).toEqual(['Nav', 'Container', 'Links group', 'Link list', 'Dropdown', 'Dropdown panel', 'Dropdown link']);
    expect(breadcrumbOf(nodes, 'cta', 'mobile').map((crumb) => [crumb.id, crumb.shown])).toEqual([
      ['nav', true],
      ['container', true],
      ['links', false],
      ['ctaWrap', false],
      ['cta', true],
    ]);
    expect(breadcrumbOf(nodes, null)).toEqual([]);
    expect(breadcrumbOf(nodes, 'ghost')).toEqual([]);
    expect(ancestorsOf(nodes, 'cta')).toEqual(['ctaWrap', 'links', 'container', 'nav']);
  });

  it('moves a filtered-out selection to its nearest shown ancestor (E15)', () => {
    expect(nearestShown(nodes, 'dropdownLink', 'mobile')).toBe('container');
    expect(nearestShown(nodes, 'mobileCta', 'desktop')).toBe('nav');
    expect(nearestShown(nodes, 'cta', 'mobile')).toBe('cta');
  });

  it('records the nearest node hidden at the breakpoint', () => {
    const hero = variantNodes(manifest('hero'), 'default');
    const split = settingsOf('hero', 'split');
    const settings: Settings = { ...split, nodes: { ...split.nodes, buttonsRow: { style: { visibility: { base: 'hidden', lg: 'visible' } } } } };
    expect(hiddenMap(hero, settings, 'base', breakpoints).get('button')).toBe('buttonsRow');
    expect(hiddenMap(hero, settings, 'lg', breakpoints).has('button')).toBe(false);
    expect(hiddenMap(hero, settings, 'base', breakpoints).has('image')).toBe(false);
    expect(hiddenHere(settings, 'buttonsRow', 'md', breakpoints)).toBe(true);
    expect(hiddenHere(null, 'buttonsRow', 'md', breakpoints)).toBe(false);
  });

  it('reads a value dot from style, extra, ref, stateRefs, bg and a chosen tag only (P10, P12)', () => {
    expect(nodeHasValue(undefined)).toBe(false);
    expect(nodeHasValue({})).toBe(false);
    expect(nodeHasValue({ extra: 'x' })).toBe(true);
    expect(nodeHasValue({ ref: 'uid' })).toBe(true);
    expect(nodeHasValue({ bg: { image: null, hover: 'uid' } })).toBe(true);
    expect(nodeHasValue({ style: { textColor: 'white' } })).toBe(true);
    expect(nodeHasValue({ stateRefs: { 'lg:itemHover': 'uid' } })).toBe(true);
    expect(nodeHasValue({ tag: 'h2' })).toBe(true);
    expect(nodeHasValue({ stateRefs: {} })).toBe(false);
  });
});

describe('treeKey (E14, Q33)', () => {
  const nodes = variantNodes(manifest('hero'), 'default');
  const rows = visibleTree({ nodes, viewport: 'mobile', settings: null, collapsed: new Set(['imageCol']), ...at });

  it('moves focus with Up, Down, Home and End', () => {
    expect(treeKey('ArrowDown', rows, 'section')).toEqual({ kind: 'focus', id: 'bgVideo' });
    expect(treeKey('ArrowUp', rows, 'content')).toEqual({ kind: 'focus', id: 'bgVideo.resumeIcon' });
    expect(treeKey('ArrowUp', rows, 'bgVideo')).toEqual({ kind: 'focus', id: 'section' });
    expect(treeKey('ArrowUp', rows, 'section')).toEqual({ kind: 'none' });
    expect(treeKey('Home', rows, 'button')).toEqual({ kind: 'focus', id: 'section' });
    expect(treeKey('End', rows, 'section')).toEqual({ kind: 'focus', id: 'imageCol' });
    expect(treeKey('ArrowDown', rows, null)).toEqual({ kind: 'focus', id: 'section' });
  });

  it('expands, enters, collapses and climbs with Right and Left', () => {
    expect(treeKey('ArrowRight', rows, 'imageCol')).toEqual({ kind: 'expand', id: 'imageCol' });
    expect(treeKey('ArrowRight', rows, 'titlesCol')).toEqual({ kind: 'focus', id: 'heading.chip' });
    expect(treeKey('ArrowRight', rows, 'heading.title')).toEqual({ kind: 'none' });
    expect(treeKey('ArrowLeft', rows, 'titlesCol')).toEqual({ kind: 'collapse', id: 'titlesCol' });
    expect(treeKey('ArrowLeft', rows, 'heading.title')).toEqual({ kind: 'focus', id: 'titlesCol' });
    expect(treeKey('ArrowLeft', rows, 'imageCol')).toEqual({ kind: 'focus', id: 'content' });
  });

  it('selects with Enter and Space and ignores other keys', () => {
    expect(treeKey('Enter', rows, 'button')).toEqual({ kind: 'select', id: 'button' });
    expect(treeKey(' ', rows, 'button')).toEqual({ kind: 'select', id: 'button' });
    expect(treeKey('a', rows, 'button')).toEqual({ kind: 'none' });
  });
});
