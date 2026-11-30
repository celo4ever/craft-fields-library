import { describe, expect, it } from 'vitest';
import { COMPONENT_HOVER, COMPONENT_HOVER_CATEGORIES, allowsComponentHover, stateValues, usesComponentHover } from '../../src/core/componentHover';
import { breakpointOfVariant, hasStateVariant, moveStateVariant, prefixVariant, stateOfVariant, stateVariant } from '../../src/core/extraConflicts';
import { findNode, nodeIds } from '../../src/core/manifest';
import { compileNodeClasses } from '../../src/core/styleRefs';
import type { Settings } from '../../src/types/settings';
import { manifest, registry, shipped, shippedPresets } from './support';

describe('component hover rules (P9, PHP Registry + NodeClasses)', () => {
  it('names the registry state and the root group that part 1 exports', () => {
    expect(registry.states.find((st) => st.key === COMPONENT_HOVER)).toEqual({ key: 'groupHover', prefix: 'group-hover/fl:', label: 'Component hover' });
    expect(registry.system.componentGroup).toBe('group/fl');
    expect(COMPONENT_HOVER_CATEGORIES).toEqual(['modules', 'globals']);
  });

  it('gives the component hover to every group that takes the hover, and to no other', () => {
    for (const [name, def] of Object.entries(registry.groups)) {
      expect(def.states.includes(COMPONENT_HOVER), name).toBe(def.states.includes('hover'));
    }
  });

  it('allows it in modules and globals only', () => {
    expect(['modules', 'globals', 'sections', 'styles', ''].map(allowsComponentHover)).toEqual([true, true, false, false, false]);
  });

  it('lists the values of a state alone and with a breakpoint, in style order (Registry::stateValues)', () => {
    const style = { textColor: { base: 'black', hover: 'white', groupHover: 'white', 'md:groupHover': 'black' }, scale: { 'lg:hover': '105' }, opacity: '80' };
    expect(stateValues(style, COMPONENT_HOVER)).toEqual(['textColor.groupHover', 'textColor.md:groupHover']);
    expect(stateValues(style, 'hover')).toEqual(['textColor.hover', 'scale.lg:hover']);
    expect(stateValues(undefined, 'hover')).toEqual([]);
  });

  it('says whether a component uses it: a node value or an Advanced class in an allowed category (NodeClasses::usesComponentHover)', () => {
    const cta = shipped('cta', 'text-center').settings;
    const used: Settings = { ...cta, nodes: { ...cta.nodes, 'heading.title': { style: { textColor: { base: 'neutral-800', 'md:groupHover': 'white' } } } } };
    const extraOnly: Settings = { ...cta, nodes: { ...cta.nodes, 'heading.title': { extra: 'md:group-hover/fl:text-white' } } };
    const bracketed: Settings = { ...cta, nodes: { ...cta.nodes, 'heading.title': { extra: '[font-size:21px] group-hover:opacity-60' } } };
    expect(usesComponentHover(cta, 'modules', registry)).toBe(false);
    expect(usesComponentHover(used, 'modules', registry)).toBe(true);
    expect(usesComponentHover(used, 'globals', registry)).toBe(true);
    expect(usesComponentHover(used, 'sections', registry)).toBe(false);
    expect(usesComponentHover(used, 'styles', registry)).toBe(false);
    expect(usesComponentHover(extraOnly, 'modules', registry)).toBe(true);
    expect(usesComponentHover(bracketed, 'modules', registry)).toBe(false);
  });

  it('counts a styled node whose only component hover is a stateRefs preset (NodeClasses::usesState)', () => {
    const cta = shipped('cta', 'text-center').settings;
    const primary = shipped('button-style', 'primary').uid;
    const secondary = shipped('button-style', 'secondary').uid;
    const withStateRef = (stateRefs: Record<string, string>): Settings => ({ ...cta, nodes: { ...cta.nodes, button: { ...cta.nodes.button, ref: primary, stateRefs } } });
    expect(usesComponentHover(withStateRef({ groupHover: secondary }), 'modules', registry)).toBe(true);
    expect(usesComponentHover(withStateRef({ 'md:groupHover': secondary }), 'globals', registry)).toBe(true);
    expect(usesComponentHover(withStateRef({ itemHover: secondary }), 'modules', registry)).toBe(false);
    expect(usesComponentHover(withStateRef({ groupHover: secondary }), 'sections', registry)).toBe(false);
    const root = nodeIds(manifest('cta'), 'default')[0] ?? '';
    const ctx = { registry, presets: shippedPresets, component: { category: 'modules', rootId: root } };
    const classes = (settings: Settings): string => compileNodeClasses(findNode(manifest('cta'), 'default', root)!, settings, ctx).classes.split(' ').at(-1) ?? '';
    expect(classes(withStateRef({ groupHover: secondary }))).toBe('group/fl');
    expect(classes(cta)).not.toBe('group/fl');
  });
});

describe('state variants read through the registry prefixes (P9)', () => {
  it('maps prefixes to variants and variants to states and breakpoints', () => {
    expect(prefixVariant('group-hover/fl:')).toBe('group-hover/fl');
    expect(prefixVariant('')).toBe('');
    expect(stateOfVariant('group-hover/fl', registry)?.key).toBe(COMPONENT_HOVER);
    expect(stateOfVariant('hover', registry)?.key).toBe('hover');
    expect(stateOfVariant('groupHover', registry)).toBeNull();
    expect(stateOfVariant('group-hover', registry)).toBeNull();
    expect(stateVariant(COMPONENT_HOVER, registry)).toBe('group-hover/fl');
    expect(stateVariant('nope', registry)).toBeNull();
    expect(breakpointOfVariant('md', registry)?.key).toBe('md');
    expect(breakpointOfVariant('base', registry)).toBeNull();
  });

  it('tells and moves the state variant of a token', () => {
    expect(hasStateVariant('md:group-hover/fl:text-white', COMPONENT_HOVER, registry)).toBe(true);
    expect(hasStateVariant('md:hover:text-white', COMPONENT_HOVER, registry)).toBe(false);
    expect(hasStateVariant('group-hover:text-white', COMPONENT_HOVER, registry)).toBe(false);
    expect(moveStateVariant('md:hover:scale-110', 'hover', COMPONENT_HOVER, registry)).toBe('md:group-hover/fl:scale-110');
    expect(moveStateVariant('group-hover/fl:[color:var(--x)]', COMPONENT_HOVER, 'hover', registry)).toBe('hover:[color:var(--x)]');
    expect(moveStateVariant('shadow-sm', 'hover', COMPONENT_HOVER, registry)).toBe('shadow-sm');
    expect(moveStateVariant('hover:x', 'hover', 'nope', registry)).toBe('hover:x');
  });
});
