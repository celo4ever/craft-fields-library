import { describe, expect, it } from 'vitest';
import { findNode } from '../../src/core/manifest';
import { cascadedValue, selfDependents, visibleWhen, type VisibilityContext } from '../../src/core/visibleWhen';
import type { VisibleWhen } from '../../src/core/types';
import type { Settings } from '../../src/types/settings';
import { manifest, registry, shipped } from './support';

const rule = (group: string): VisibleWhen => registry.groups[group]?.visibleWhen ?? null;

/**
 * @pre component/variant exist.
 * @post Returns a visibility context over that variant's real tree.
 */
function ctxOf(component: string, variant: string): VisibilityContext {
  const m = manifest(component);
  return { registry, parentOf: (id) => findNode(m, variant, id)?.parent ?? null };
}

/**
 * @pre none.
 * @post Returns settings holding only the given node styles.
 */
function withStyles(styles: Record<string, Record<string, string | Record<string, string>>>): Settings {
  return {
    nodes: Object.fromEntries(Object.entries(styles).map(([id, style]) => [id, { style }])),
    toggles: {},
    options: {},
    refs: {},
    samples: {},
  };
}

describe('cascadedValue', () => {
  it('reads scalars everywhere and maps mobile-first, ignoring state keys', () => {
    expect(cascadedValue('flex', 'xl', registry)).toBe('flex');
    const value = { base: 'block', lg: 'flex', hover: 'grid' };
    expect(cascadedValue(value, 'base', registry)).toBe('block');
    expect(cascadedValue(value, 'md', registry)).toBe('block');
    expect(cascadedValue(value, 'lg', registry)).toBe('flex');
    expect(cascadedValue(value, 'xl', registry)).toBe('flex');
    expect(cascadedValue({ md: 'flex' }, 'base', registry)).toBeNull();
    expect(cascadedValue({ md: 'flex' }, 'sm', registry)).toBeNull();
    expect(cascadedValue({ md: 'flex' }, 'unknown', registry)).toBeNull();
    expect(cascadedValue(undefined, 'md', registry)).toBeNull();
  });
});

describe('visibleWhen (TS4) on the real registry rules', () => {
  const hero = ctxOf('hero', 'default');

  it('is true for a null rule', () => {
    expect(rule('textColor')).toBeNull();
    expect(visibleWhen(null, withStyles({}), 'section', 'base', hero)).toBe(true);
  });

  it('evaluates self rules on a shipped preset (hero/split content is flex)', () => {
    const settings = shipped('hero', 'split').settings;
    expect(visibleWhen(rule('gap'), settings, 'content', 'base', hero)).toBe(true);
    expect(visibleWhen(rule('gridCols'), settings, 'content', 'base', hero)).toBe(false);
    expect(visibleWhen(rule('gap'), settings, 'heading.title', 'base', hero)).toBe(false);
  });

  it('shows the flex groups of a node where it lays out as flex and hides them where it is display none (nav mobile menu: flex, its Closed look aside, and none from md)', () => {
    const settings = shipped('nav', 'links-left').settings;
    const nav = ctxOf('nav', 'start');
    expect(visibleWhen(rule('gap'), settings, 'mobileMenu', 'base', nav)).toBe(true);
    for (const bp of ['md', 'xl']) {
      expect(visibleWhen(rule('gap'), settings, 'mobileMenu', bp, nav)).toBe(false);
    }
  });

  it('uses the mobile-first cascade at the active tab, and base only on the base tab', () => {
    const settings = withStyles({ content: { containerDisplay: { base: 'block', lg: 'flex' } }, titlesCol: { containerDisplay: { md: 'grid' } } });
    expect(visibleWhen(rule('gap'), settings, 'content', 'md', hero)).toBe(false);
    expect(visibleWhen(rule('gap'), settings, 'content', 'lg', hero)).toBe(true);
    expect(visibleWhen(rule('gap'), settings, 'content', 'xl', hero)).toBe(true);
    expect(visibleWhen(rule('gridCols'), settings, 'titlesCol', 'base', hero)).toBe(false);
    expect(visibleWhen(rule('gridCols'), settings, 'titlesCol', 'sm', hero)).toBe(false);
    expect(visibleWhen(rule('gridCols'), settings, 'titlesCol', 'md', hero)).toBe(true);
  });

  it('shows a motion\'s timing while the node plays any motion, at any breakpoint or state, and none set to None (2026-11-28)', () => {
    const plays = (motion: string | Record<string, string> | null): boolean =>
      visibleWhen(rule('motionDuration'), withStyles({ title: motion === null ? {} : { motion } }), 'title', 'base', hero);
    expect(plays(null)).toBe(false);
    expect(plays('none')).toBe(false);
    expect(plays('fade-in')).toBe(true);
    expect(plays({ lg: 'rise' })).toBe(true);
    expect(plays({ hover: 'wiggle' })).toBe(true);
    expect(plays({ base: 'none', md: 'none' })).toBe(false);
  });

  it('evaluates parent rules on the tree parent; a root has no parent display', () => {
    const settings = withStyles({ content: { containerDisplay: 'grid' } });
    expect(visibleWhen(rule('alignSelf'), settings, 'titlesCol', 'base', hero)).toBe(true);
    expect(visibleWhen(rule('flexGrow'), settings, 'titlesCol', 'base', hero)).toBe(false);
    expect(visibleWhen(rule('alignSelf'), settings, 'section', 'base', hero)).toBe(false);
  });

  it('reads a parent\'s display its settings leave unset as the preview renders it, and never its own (P11)', () => {
    const rendered = (display: string): VisibilityContext => ({ ...hero, renderedDisplay: (id) => (id === 'content' ? display : null) });
    const unset = withStyles({});
    expect(visibleWhen(rule('flexGrow'), unset, 'titlesCol', 'base', hero)).toBe(false);
    expect(visibleWhen(rule('flexGrow'), unset, 'titlesCol', 'base', rendered('flex'))).toBe(true);
    expect(visibleWhen(rule('flexGrow'), unset, 'titlesCol', 'base', rendered('inline-flex'))).toBe(true);
    expect(visibleWhen(rule('flexGrow'), unset, 'titlesCol', 'base', rendered('grid'))).toBe(false);
    expect(visibleWhen(rule('alignSelf'), unset, 'titlesCol', 'base', rendered('inline-grid'))).toBe(true);
    // The settings win over the render; a node's own rules read its settings only.
    expect(visibleWhen(rule('flexGrow'), withStyles({ content: { containerDisplay: 'grid' } }), 'titlesCol', 'base', rendered('flex'))).toBe(false);
    expect(visibleWhen(rule('flexDirection'), unset, 'content', 'base', rendered('flex'))).toBe(false);
  });

  it('reads a node\'s own display its settings leave unset from what its manifest declares, never from the render (P13)', () => {
    const declared = (display: string | null): VisibilityContext => ({ ...hero, declaredDisplay: (id) => (id === 'content' ? display : null), renderedDisplay: () => 'flex' });
    const unset = withStyles({});
    expect(visibleWhen(rule('gap'), unset, 'content', 'base', declared('inline'))).toBe(true);
    expect(visibleWhen(rule('gap'), unset, 'content', 'base', declared(null))).toBe(false);
    // The settings win over the declaration.
    expect(visibleWhen(rule('gap'), withStyles({ content: { containerDisplay: 'block' } }), 'content', 'base', declared('inline'))).toBe(false);
  });

  it('combines any/all with null meaning unset (gapX, gapY)', () => {
    const at = (style: Record<string, string>, group: string): boolean => visibleWhen(rule(group), withStyles({ content: style }), 'content', 'base', hero);
    expect(at({ containerDisplay: 'grid' }, 'gapX')).toBe(true);
    expect(at({ containerDisplay: 'flex' }, 'gapX')).toBe(true);
    expect(at({ containerDisplay: 'flex', flexDirection: 'column' }, 'gapX')).toBe(false);
    expect(at({ containerDisplay: 'flex', flexDirection: 'column', flexWrap: 'wrap' }, 'gapX')).toBe(true);
    expect(at({ containerDisplay: 'flex' }, 'gapY')).toBe(false);
    expect(at({ containerDisplay: 'flex', flexDirection: 'column' }, 'gapY')).toBe(true);
    expect(at({ containerDisplay: 'block' }, 'gapY')).toBe(false);
  });

  it('lists the containerDisplay dependents from the registry', () => {
    expect(selfDependents(registry, 'containerDisplay').sort()).toEqual(
      ['alignItems', 'flexDirection', 'flexWrap', 'gap', 'gapX', 'gapY', 'gridCols', 'gridFlow', 'gridRows', 'justifyContent', 'justifyItems', 'placeContent', 'placeItems'].sort(),
    );
    expect(selfDependents(registry, 'textDecoration').sort()).toEqual(['textDecorationColor', 'textDecorationThickness']);
  });
});
