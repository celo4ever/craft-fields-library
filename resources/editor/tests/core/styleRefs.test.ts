import { describe, expect, it } from 'vitest';
import { itemLookup } from '../../src/core/itemHover';
import { nodeIds, findNode, tagChoices, variantNodes } from '../../src/core/manifest';
import { compileNodeClasses, createRefResolver, defaultPresetUid, effectiveRef, styleNodeOf, type ComponentInfo } from '../../src/core/styleRefs';
import { clientNodeClasses } from '../../src/preview/reconcile';
import type { Manifest } from '../../src/types/manifest';
import type { Settings } from '../../src/types/settings';
import { demoManifests, manifest, manifests, nodeClassCases, registry, shipped, shippedPresets, syntheticNodeClassCases, tagChoiceCases } from './support';

const firstNodeId = (component: string, variant: string): string | null => nodeIds(manifest(component), variant)[0] ?? null;

/**
 * @pre variant is a variant of of.
 * @post Returns the component that variant's classes are compiled in, as NodeClasses knows it: its category, its
 *       root and the items of its nodes.
 */
function componentOf(of: Manifest, variant: string): ComponentInfo {
  return { category: of.category, rootId: nodeIds(of, variant)[0] ?? null, itemOf: itemLookup(variantNodes(of, variant)) };
}

/**
 * @pre preset uid is shipped.
 * @post Returns its settings, without node refs when unref.
 */
function settingsOf(uid: string, unref: boolean): Settings {
  const preset = shippedPresets.find((p) => p.uid === uid);
  if (preset === undefined) {
    throw new Error(`No shipped preset ${uid}`);
  }
  if (!unref) {
    return preset.settings;
  }
  const nodes = Object.fromEntries(Object.entries(preset.settings.nodes).map(([id, node]) => [id, { ...node, ref: undefined }]));
  return { ...preset.settings, nodes };
}

describe('effectiveRef (TS3) and compileNodeClasses against PHP StyleRefs + NodeClasses', () => {
  it('covers stored refs and default-style fallbacks', () => {
    expect(nodeClassCases.some((c) => c.kind === 'shipped' && c.ref !== null)).toBe(true);
    expect(nodeClassCases.some((c) => c.kind === 'unref' && c.ref !== null)).toBe(true);
  });

  it.each(nodeClassCases.map((c) => [`${c.component}/${c.preset.slice(0, 8)} ${c.node} (${c.kind})`, c] as const))('%s', (_name, c) => {
    const node = findNode(manifest(c.component), c.variant, c.node);
    expect(node).not.toBeNull();
    const settings = settingsOf(c.preset, c.kind === 'unref');
    const component = componentOf(manifest(c.component), c.variant);
    expect(effectiveRef(node!, settings, shippedPresets)).toBe(c.ref);
    const result = compileNodeClasses(node!, settings, { registry, presets: shippedPresets, firstNodeId, component });
    expect(result.classes).toBe(c.classes);
  });

  it('covers every way a node gives its item or its component a system class (P9, P10, J4b)', () => {
    /**
     * @pre name is a synthetic case.
     * @post Returns the system classes of its variant's root and of its item 'card', in their order.
     */
    const systemOf = (name: string): { root: string[]; card: string[] } => {
      const c = syntheticNodeClassCases.find((entry) => entry.name === name);
      const system = Object.values(registry.system);
      const tokensOf = (node: string | undefined): string[] => (c?.nodes.find((n) => n.node === node)?.classes ?? '').split(' ').filter((token) => system.includes(token));
      return { root: tokensOf(c?.nodes[0]?.node), card: tokensOf('card') };
    };
    const { componentGroup, itemGroup, sizeContainer } = registry.system;

    for (const name of ['component hover from a style value', 'component hover from an Advanced class', 'stateRefs-only component hover']) {
      expect(systemOf(name), name).toEqual({ root: [componentGroup], card: [] });
    }
    expect(systemOf('component hover outside the modules and globals')).toEqual({ root: [], card: [] });
    for (const name of ['item hover from a style value', 'item hover from an Advanced class', 'stateRefs-only item hover']) {
      expect(systemOf(name), name).toEqual({ root: [], card: [itemGroup] });
    }
    for (const name of ['size container from a fluid size', 'size container from a container unit in an Advanced class']) {
      expect(systemOf(name), name).toEqual({ root: [sizeContainer], card: [] });
    }
    expect(systemOf('component hover and size container together')).toEqual({ root: [componentGroup, sizeContainer], card: [] });
    expect(syntheticNodeClassCases.find((c) => c.name === 'a chosen tag')?.nodes.filter((n) => n.tag === 'h2' || n.tag === 'h3').map((n) => n.node)).toEqual(['heading.title', 'heading.subtitle']);
  });

  it.each(syntheticNodeClassCases.flatMap((c) => c.nodes.map((n) => [`${c.name}: ${n.node}`, c, n] as const)))('%s', (_name, c, n) => {
    const of = c.manifest ?? manifest(c.component);
    const node = findNode(of, c.variant, n.node);
    expect(node).not.toBeNull();
    expect(effectiveRef(node!, c.settings, shippedPresets)).toBe(n.ref);
    expect(compileNodeClasses(node!, c.settings, { registry, presets: shippedPresets, firstNodeId, component: componentOf(of, c.variant) }).classes).toBe(n.classes);
    expect(c.settings.nodes[n.node]?.tag ?? node!.tag).toBe(n.tag);
  });
});

describe('tagChoices against PHP ComponentDefinition::tagChoices() (P12)', () => {
  it('covers every variant of every shipped component and the demo ones', () => {
    const shippedVariants = Object.values(manifests).flatMap((m) => Object.keys(m.variants).map((variant) => `${m.handle}/${variant}`));
    expect(tagChoiceCases.map((c) => `${c.component}/${c.variant}`)).toEqual(expect.arrayContaining(shippedVariants));
    expect(tagChoiceCases.some((c) => c.choosable.length > 0)).toBe(true);
  });

  it.each(tagChoiceCases.map((c) => [`${c.component}/${c.variant}`, c] as const))('%s', (_name, c) => {
    const of = manifests[c.component] ?? demoManifests[c.component];
    expect(of).toBeDefined();
    expect(variantNodes(of!, c.variant).filter((node) => tagChoices(node).length > 0).map((node) => node.id)).toEqual(c.choosable);
  });
});

describe('effectiveRef (TS3) rules', () => {
  const hero = shipped('hero', 'split');
  const button = findNode(manifest('hero'), 'default', 'button')!;
  const defaultButton = defaultPresetUid('button-style', shippedPresets);

  it('finds the default button style', () => {
    expect(defaultButton).not.toBeNull();
  });

  it('keeps a stored ref that resolves to an allowed component', () => {
    expect(effectiveRef(button, hero.settings, shippedPresets)).toBe(hero.settings.nodes.button?.ref);
  });

  it('falls back to the default style for a dangling ref or a ref to a foreign component', () => {
    const card = shipped('testimonials-card', 'dark').uid;
    for (const ref of ['11111111-1111-4111-8111-111111111111', card]) {
      const settings: Settings = { ...hero.settings, nodes: { ...hero.settings.nodes, button: { ref } } };
      expect(effectiveRef(button, settings, shippedPresets)).toBe(button.defaultStyle ? defaultButton : null);
    }
  });

  it('gives null without styleRef, or without defaultStyle and ref', () => {
    expect(effectiveRef({ id: 'section', styleRef: null, defaultStyle: false }, hero.settings, shippedPresets)).toBeNull();
    expect(effectiveRef({ id: 'x', styleRef: ['button-style'], defaultStyle: false }, hero.settings, shippedPresets)).toBeNull();
    expect(effectiveRef({ id: 'x', styleRef: ['button-style'], defaultStyle: true }, hero.settings, [])).toBeNull();
  });

  it('resolves only allowed components to their single style node', () => {
    const style = shipped('button-style', 'primary');
    const resolve = createRefResolver(shippedPresets, ['button-style'], firstNodeId);
    expect(resolve(style.uid)).toEqual(styleNodeOf(style, firstNodeId));
    expect(resolve(shipped('link-style', 'primary').uid)).toBeNull();
  });

  it('reads a style preset\'s root, or nothing, never another of its elements', () => {
    const style = shipped('link-style', 'primary');
    const iconOnly = { ...style, uid: '33333333-3333-4333-8333-333333333333', settings: { ...style.settings, nodes: { icon: { style: { visibility: 'hidden' } } } } };
    expect(styleNodeOf(style, firstNodeId)).toEqual(style.settings.nodes.link);
    expect(styleNodeOf(iconOnly, firstNodeId)).toEqual({});
    expect(styleNodeOf(iconOnly), 'without a lookup').toEqual({});
    expect(styleNodeOf(iconOnly, () => null), 'with a lookup that does not know the component').toEqual({});
    const link = { id: 'link', styleRef: ['link-style'], defaultStyle: false };
    const settings: Settings = { ...hero.settings, nodes: { link: { ref: iconOnly.uid } } };
    expect(compileNodeClasses(link, settings, { registry, presets: [...shippedPresets, iconOnly], firstNodeId: () => null }).classes.split(' ')).not.toContain('hidden!');
  });

  it('gives a button the style group while its style\'s icon moves on the button\'s hover, as NodeClasses does (P13)', () => {
    const style = shipped('button-style', 'primary');
    const moving = { ...style, uid: '22222222-2222-4222-8222-222222222222', settings: { ...style.settings, nodes: { ...style.settings.nodes, icon: { style: { translateX: { styleHover: '1' } } } } } };
    const presets = [...shippedPresets, moving];
    const settings: Settings = { ...hero.settings, nodes: { ...hero.settings.nodes, button: { ref: moving.uid } } };
    const tokens = (refs: typeof presets): string[] => (compileNodeClasses(button, settings, { registry, presets: refs, firstNodeId }).classes || '').split(' ');
    expect(tokens(presets)).toContain('group/style');
    expect(tokens(presets).filter((token) => token === 'group/style')).toHaveLength(1);
    // The same button on the shipped style, whose icon is hidden and still, takes none.
    expect(compileNodeClasses(button, hero.settings, { registry, presets: shippedPresets, firstNodeId }).classes.split(' ')).not.toContain('group/style');
  });

  it('gives a button the style group while its style\'s icon moves on the button\'s keyboard focus only (the style focus)', () => {
    const style = shipped('button-style', 'primary');
    const focusing = { ...style, uid: '44444444-4444-4444-8444-444444444444', settings: { ...style.settings, nodes: { ...style.settings.nodes, icon: { style: { translateX: { styleFocus: '1' } } } } } };
    const settings: Settings = { ...hero.settings, nodes: { ...hero.settings.nodes, button: { ref: focusing.uid } } };
    expect((compileNodeClasses(button, settings, { registry, presets: [...shippedPresets, focusing], firstNodeId }).classes || '').split(' ')).toContain('group/style');
  });

  it('reports a compile failure instead of throwing', () => {
    const settings: Settings = { ...hero.settings, nodes: { section: { style: { textColor: 'nope' } } } };
    const result = compileNodeClasses(findNode(manifest('hero'), 'default', 'section')!, settings, { registry, presets: shippedPresets });
    expect(result.ok).toBe(false);
    expect(result.classes).toBe('');
  });
});

describe('compileNodeClasses: the component group on the variant root (P9, PHP NodeClasses + ComponentHoverTest)', () => {
  const cta = shipped('cta', 'text-center');
  const nodes = variantNodes(manifest('cta'), cta.variant);
  const root = nodes[0]!;
  const titleNode = findNode(manifest('cta'), cta.variant, 'heading.title')!;
  const component: ComponentInfo = { category: 'modules', rootId: root.id };
  const ctxOf = (info: ComponentInfo | null = component) => ({ registry, presets: shippedPresets, firstNodeId, ...(info === null ? {} : { component: info }) });

  /**
   * @pre style is a title style of CTA text-center.
   * @post Returns the preset's settings with style merged over the title's own.
   */
  function withTitle(style: Record<string, unknown>, extra?: string): Settings {
    const own = cta.settings.nodes['heading.title'];
    return { ...cta.settings, nodes: { ...cta.settings.nodes, 'heading.title': { ...own, style: { ...own?.style, ...style } as never, ...(extra === undefined ? {} : { extra }) } } };
  }

  const tokens = (classes: string): string[] => classes.split(/\s+/).filter((token) => token !== '');

  it('gives the root the component group when a node uses the component hover, and only then', () => {
    const grouped = withTitle({ textColor: { base: 'neutral-800', groupHover: 'white' } });
    const rootClasses = compileNodeClasses(root, grouped, ctxOf()).classes;
    expect(tokens(rootClasses)).toContain('group/fl');
    expect(tokens(rootClasses).at(-1)).toBe('group/fl');
    expect(rootClasses).toBe(`${compileNodeClasses(root, grouped, ctxOf(null)).classes} group/fl`.trim());
    expect(tokens(compileNodeClasses(titleNode, grouped, ctxOf()).classes)).toContain('group-hover/fl:text-white');
    expect(tokens(compileNodeClasses(titleNode, grouped, ctxOf()).classes)).not.toContain('group/fl');
    expect(tokens(compileNodeClasses(root, cta.settings, ctxOf()).classes)).not.toContain('group/fl');
  });

  it('compiles the component hover after the element hover, in canonical key order', () => {
    const settings = withTitle({ textColor: { groupHover: 'white', base: 'neutral-800', hover: 'black' } });
    const colours = tokens(compileNodeClasses(titleNode, settings, ctxOf()).classes).filter((token) => token.includes('text-') && !token.includes('font-size') && !token.includes('fl-text-'));
    // The CTA's title balances its lines, as every shipped heading does.
    expect(colours).toEqual(['text-[var(--fl-neutral-800)]', 'hover:text-black', 'group-hover/fl:text-white', 'text-balance']);
  });

  it('adds the group for an Advanced class alone, and nothing outside modules and globals or without the component', () => {
    const grouped = withTitle({ textColor: { groupHover: 'white' } });
    expect(tokens(compileNodeClasses(root, grouped, ctxOf({ category: 'globals', rootId: root.id })).classes)).toContain('group/fl');
    for (const info of [{ category: 'sections', rootId: root.id }, { category: 'styles', rootId: root.id }, { category: 'modules', rootId: null }, null]) {
      expect(tokens(compileNodeClasses(root, grouped, ctxOf(info)).classes)).not.toContain('group/fl');
    }
    expect(tokens(compileNodeClasses(root, withTitle({}, 'group-hover/fl:text-white'), ctxOf()).classes)).toContain('group/fl');
  });

  it('never repeats a group the root already holds, and reports a root that does not compile', () => {
    const own = cta.settings.nodes[root.id];
    const settings: Settings = { ...withTitle({ textColor: { groupHover: 'white' } }) };
    const withExtra: Settings = { ...settings, nodes: { ...settings.nodes, [root.id]: { ...own, extra: 'group/fl' } } };
    expect(tokens(compileNodeClasses(root, withExtra, ctxOf()).classes).filter((token) => token === 'group/fl')).toHaveLength(1);
    const broken: Settings = { ...settings, nodes: { ...settings.nodes, [root.id]: { style: { textColor: 'nope' } } } };
    expect(compileNodeClasses(root, broken, ctxOf())).toMatchObject({ ok: false, classes: '' });
  });

  it('is what the reconcile check expects of the root', () => {
    const grouped = withTitle({ scale: { groupHover: '105' } });
    const expected = clientNodeClasses(nodes, grouped, ctxOf());
    expect(tokens(expected[root.id] ?? '')).toContain('group/fl');
    expect(tokens(expected['heading.title'] ?? '')).toContain('group-hover/fl:scale-105');
  });
});

