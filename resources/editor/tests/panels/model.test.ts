import { describe, expect, it } from 'vitest';
import { canonicalize } from '../../src/core/canonicalize';
import { findNode, variantNodes } from '../../src/core/manifest';
import type { VisibilityContext } from '../../src/core/visibleWhen';
import { completeDisplay } from '../../src/store/boot';
import {
  type GroupRowModel,
  type PanelInput,
  breakpointsWithValues,
  buildPanel,
  customTokens,
  editableStates,
  optionOffered,
  scopeFor,
  scopeOfKey,
  sectionOf,
  sectionOrder,
  stateSectionIds,
} from '../../src/panels/model';
import type { Settings } from '../../src/types/settings';
import { ctxFor, manifest, manifests, registry, shipped } from '../core/support';

const display = completeDisplay(registry.display);
const sectionIds = registry.sections.map((section) => section.id);

/**
 * @pre key is `<section>:<name>`.
 * @post Returns the registry position of the key's section (unknown sections last).
 */
function sectionIndex(key: string): number {
  const index = sectionIds.indexOf(key.slice(0, key.indexOf(':')));
  return index === -1 ? sectionIds.length : index;
}

/**
 * @pre component/handle names a shipped preset.
 * @post Returns its canonical settings.
 */
function settingsOf(component: string, handle: string): Settings {
  const preset = shipped(component, handle);
  return canonicalize(preset.settings, ctxFor(component, preset.variant));
}

/**
 * @pre component/variant are known; nodeId is a node of it or null.
 * @post Returns the panel input over the real registry and manifest.
 */
function input(component: string, variant: string, nodeId: string | null, settings: Settings, extra: Partial<PanelInput> = {}): PanelInput {
  const def = manifest(component);
  const nodes = variantNodes(def, variant);
  const visibility: VisibilityContext = { registry, parentOf: (id) => nodes.find((node) => node.id === id)?.parent ?? null };
  return {
    registry,
    display,
    manifest: def,
    node: nodeId === null ? null : findNode(def, variant, nodeId),
    rootId: nodes[0]?.id ?? null,
    settings,
    breakpoint: 'base',
    state: null,
    refApplies: false,
    visibility,
    ...extra,
  };
}

/**
 * @pre none.
 * @post Returns the group (or `box:<domain>`) names of a section's rows.
 */
function rowNames(panel: ReturnType<typeof buildPanel>, section: string): string[] {
  return (panel.sections.find((item) => item.id === section)?.rows ?? []).map((row) => (row.kind === 'group' ? row.group : `box:${row.domain}`));
}

/**
 * @pre none.
 * @post Returns whether group offers itself on a node of tag that stores nothing in it: no display `tags`, or tag among them.
 */
function tagFits(group: string, tag: string): boolean {
  const tags = display.groups[group]?.tags;
  return tags === undefined || tags.includes(tag);
}

/**
 * @pre none.
 * @post Returns every group row's group of the panel, in every section.
 */
function allGroups(panel: ReturnType<typeof buildPanel>): string[] {
  return panel.sections.flatMap((section) => section.rows.flatMap((row) => (row.kind === 'group' ? [row.group] : [])));
}

describe('buildPanel: a universal group only on the tags it styles (the panel review, 2026-11-28)', () => {
  const tagged = ['listStyleType', 'listStylePosition', 'indent', 'svgFill', 'svgStroke', 'svgStrokeWidth', 'tableLayout', 'borderCollapse', 'verticalAlign'];

  it('offers no list, SVG, table or inline property on a heading or a box', () => {
    const split = settingsOf('hero', 'split');
    for (const nodeId of ['heading.title', 'content']) {
      const groups = allGroups(buildPanel(input('hero', 'default', nodeId, split)));
      expect(groups.length, nodeId).toBeGreaterThan(20);
      expect(groups.filter((group) => tagged.includes(group)), nodeId).toEqual([]);
    }
  });

  it('offers each where its tag takes it: a list its marker, an SVG its paint, a table its borders, a cell its alignment', () => {
    const toc = buildPanel(input('toc', 'default', 'list', settingsOf('toc', 'card')));
    expect(allGroups(toc)).toEqual(expect.arrayContaining(['listStyleType', 'listStylePosition', 'indent']));
    const close = buildPanel(input('section', 'popup', 'closeIcon', settingsOf('section', 'popup-centered')));
    expect(allGroups(close)).toEqual(expect.arrayContaining(['svgFill', 'svgStroke', 'svgStrokeWidth', 'verticalAlign']));
    const table = buildPanel(input('pricing', 'table', 'table', settingsOf('pricing', 'comparison')));
    expect(allGroups(table)).toEqual(expect.arrayContaining(['tableLayout', 'borderCollapse']));
    expect(allGroups(table)).not.toContain('listStyleType');
  });

  it('keeps a group a node stores a value in, whatever its tag, so no value hides', () => {
    const split = settingsOf('hero', 'split');
    const title = split.nodes['heading.title'] ?? {};
    const stored = { ...split, nodes: { ...split.nodes, 'heading.title': { ...title, style: { ...title.style, listStyleType: 'disc' } } } };
    expect(allGroups(buildPanel(input('hero', 'default', 'heading.title', stored)))).toContain('listStyleType');
  });
});

describe('buildPanel: each section in the order people look for, its runs headed, its developer properties last (2026-11-28)', () => {
  const split = settingsOf('hero', 'split');

  it('orders Typography by intent: the type, then its spacing and case, then the Underline and Text flow runs', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split));
    const rows = (panel.sections.find((section) => section.id === 'typography')?.rows ?? []) as GroupRowModel[];
    const names = rows.map((row) => row.group);
    expect(names.slice(0, 4)).toEqual(['textStyle', 'textSize', 'textScale', 'fontWeight']);
    expect(names.indexOf('textColor')).toBeLessThan(names.indexOf('lineHeight'));
    const heading = (group: string) => rows.find((row) => row.group === group)?.heading;
    expect(names).toEqual(expect.arrayContaining(['textStyle', 'textTransform', 'textWrap', 'wordBreak']));
    expect([heading('textStyle'), heading('textTransform'), heading('textWrap'), heading('wordBreak')]).toEqual([null, null, 'Text flow', 'Text flow']);
    const link = (buildPanel(input('hero', 'default', 'button', split)).sections.find((section) => section.id === 'typography')?.rows ?? []) as GroupRowModel[];
    expect(link.filter((row) => row.group.startsWith('textDecoration') || row.group === 'textUnderlineOffset').map((row) => row.heading)).toEqual(expect.arrayContaining(['Underline']));
  });

  it('keeps a run\'s heading when the group that opens it does not show', () => {
    // Inline alignment shows on no heading (its tags): a run it opened still heads the rows after it.
    const typography = display.sectionLayout.typography!;
    const opened = { ...display, sectionLayout: { ...display.sectionLayout, typography: { ...typography, subheadings: { ...typography.subheadings, verticalAlign: 'Spacing' } } } };
    const rows = (buildPanel({ ...input('hero', 'default', 'heading.title', split), display: opened }).sections.find((section) => section.id === 'typography')?.rows ?? []) as GroupRowModel[];
    expect(rows.some((row) => row.group === 'verticalAlign')).toBe(false);
    expect(rows.find((row) => row.group === 'lineHeight')?.heading).toBe('Spacing');
    expect(rows.find((row) => row.group === 'textAlign')?.heading).toBeNull();
  });

  it('puts a developer\'s properties last in their section, marked for «More», with no heading', () => {
    const panel = buildPanel(input('hero', 'default', 'content', split));
    for (const section of panel.sections) {
      const advanced = section.rows.map((row) => row.advanced === true);
      expect(advanced, section.id).toEqual([...advanced].sort((a, b) => Number(a) - Number(b)));
    }
    const layout = panel.sections.find((section) => section.id === 'layout')?.rows ?? [];
    const contain = layout.find((row) => row.kind === 'group' && row.group === 'contain');
    expect(contain).toMatchObject({ advanced: true, heading: null });
  });
});

describe('buildPanel: alignment icons follow the cross axis (2026-11-28)', () => {
  const split = settingsOf('hero', 'split');
  const row = (nodeId: string, group: string, breakpoint: string): GroupRowModel | undefined =>
    buildPanel(input('hero', 'default', nodeId, split, { breakpoint }))
      .sections.flatMap((section) => section.rows)
      .find((item): item is GroupRowModel => item.kind === 'group' && item.group === group);

  it('turns Align items where the element lays out as a row, and Align self where its parent does', () => {
    // Hero › Split's content: a column on phones, a row from lg; buttonsRow a row (no direction), inside titlesCol, a column.
    expect(row('content', 'alignItems', 'base')?.turned).toBe(false);
    expect(row('content', 'alignItems', 'lg')?.turned).toBe(true);
    expect(row('buttonsRow', 'alignItems', 'base')?.turned).toBe(true);
    expect(row('buttonsRow', 'alignSelf', 'base')?.turned).toBe(false);
    expect(row('titlesCol', 'alignSelf', 'lg')?.turned).toBe(true);
    expect(row('content', 'textAlign', 'base')?.turned).toBe(false);
  });
});

describe('buildPanel: sections and groups (E18, E19)', () => {
  const split = settingsOf('hero', 'split');

  it('orders sections as the registry does, and their groups as display.sectionLayout does (else as the registry), the advanced last, limited to the node allowed groups', () => {
    const panel = buildPanel(input('hero', 'default', 'content', split));
    const ids = panel.sections.map((section) => section.id);
    const registryOrder = registry.sections.map((section) => section.id);
    expect([...ids].sort((a, b) => registryOrder.indexOf(a) - registryOrder.indexOf(b))).toEqual(ids);
    const node = findNode(manifest('hero'), 'default', 'content')!;
    for (const section of panel.sections) {
      const groups = section.rows.flatMap((row) => (row.kind === 'group' ? [row.group] : row.groups));
      expect(groups.every((group) => node.allowedGroups.includes(group))).toBe(true);
      const layout = display.sectionLayout[section.id];
      const positions = groups.map((group) => (display.groups[group]?.advanced === true ? 1e6 : 0) + (layout === undefined ? registry.order.indexOf(group) : layout.order.indexOf(group)));
      expect([...positions].sort((a, b) => a - b), section.id).toEqual(positions);
    }
    expect(rowNames(panel, 'flex-grid').slice(0, 4)).toEqual(['containerDisplay', 'flexDirection', 'justifyContent', 'alignItems']);
  });

  it('applies the display section overrides to button nodes (§0.2.13, E21)', () => {
    const settings: Settings = { ...split, nodes: { ...split.nodes, button: { style: { buttonWidth: 'auto' } } } };
    const panel = buildPanel(input('hero', 'default', 'button', settings));
    expect(rowNames(panel, 'button')).toEqual(['buttonWidth', 'contentAlign', 'box:radius', 'box:border', 'borderStyle', 'borderColor', 'outlineWidth', 'outlineInset', 'outlineColor', 'stroke', 'outlineStyle']);
    expect(panel.sections.find((section) => section.id === 'border')).toBeUndefined();
    expect(sectionOf('borderRadius', registry.groups.borderRadius!, 'tag:div', display)).toBe('border');
    expect(sectionOf('borderRadius', registry.groups.borderRadius!, 'button', display)).toBe('button');
  });

  it('counts set groups in the section badge and marks set rows', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split));
    const typography = panel.sections.find((section) => section.id === 'typography')!;
    // Text style, weight, colour and line balance: the line height is the Brand text style's (plugin schema 2.13.0).
    expect(typography.badge).toBe(4);
    expect((typography.rows.find((row) => row.kind === 'group' && row.group === 'textBalance') as GroupRowModel).value).toBe('balance');
    const textStyle = typography.rows.find((row) => row.kind === 'group' && row.group === 'textStyle') as GroupRowModel;
    expect(textStyle.isSet).toBe(true);
    expect(textStyle.value).toBe('h2');
    const textSize = typography.rows.find((row) => row.kind === 'group' && row.group === 'textSize') as GroupRowModel;
    expect(textSize.isSet, 'a size override is set only where a preset sets one').toBe(false);
  });

  it('gives the rows a text style sets the element\'s text style at their breakpoint, and no other row', () => {
    const at = (breakpoint: string) => {
      const typography = buildPanel(input('hero', 'default', 'heading.title', split, { breakpoint })).sections.find((section) => section.id === 'typography')!;
      return Object.fromEntries(typography.rows.filter((row): row is GroupRowModel => row.kind === 'group').map((row) => [row.group, row.textStyle]));
    };
    // The title's text style is Heading 2, Heading 1 from md up; it sets its own weight.
    expect(at('lg')).toMatchObject({ textSize: 'h1', fontWeight: 'h1', lineHeight: 'h1', letterSpacing: 'h1', textStyle: null, textColor: null });
    expect(at('base')).toMatchObject({ textSize: 'h2', fontWeight: 'h2' });
  });

  it('offers the stuck look to a sticky element and the look inside it to its children, by their settings', () => {
    const sticky: Settings = { ...split, nodes: { ...split.nodes, section: { style: { ...(split.nodes.section?.style ?? {}), position: { lg: 'sticky' }, top: 'header' } } } };

    expect(editableStates(input('hero', 'default', 'section', sticky))).toContain('stuck');
    expect(editableStates(input('hero', 'default', 'section', sticky))).not.toContain('inStuck');
    expect(editableStates(input('hero', 'default', 'heading.title', sticky))).toContain('inStuck');
    expect(editableStates(input('hero', 'default', 'section', split))).not.toContain('stuck');
  });

  it('groups each box-model domain into one row where its first group sits (E35)', () => {
    const panel = buildPanel(input('hero', 'default', 'section', split));
    expect(rowNames(panel, 'spacing')).toEqual(['box:padding', 'box:margin', 'spaceY', 'spaceX']);
    const padding = panel.sections.find((section) => section.id === 'spacing')!.rows[0]!;
    expect(padding.kind === 'boxModel' && padding.groups).toEqual(['paddingAll', 'paddingY', 'paddingX', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft']);
    expect(padding.isSet).toBe(true);
  });

  it('says when a node allows no group (E24)', () => {
    const empty = buildPanel(input('hero', 'default', null, split));
    expect(empty.noGroups).toBe(false);
    expect(empty.sections.every((section) => section.rows.length === 0)).toBe(true);
  });
});

describe('buildPanel: visibleWhen at the active tab (§0.2.8, E22, Q11)', () => {
  const split = settingsOf('hero', 'split');

  it('follows the cascaded flex direction per breakpoint', () => {
    const base = buildPanel(input('hero', 'default', 'content', split));
    expect(rowNames(base, 'flex-grid')).toContain('gapY');
    expect(rowNames(base, 'flex-grid')).not.toContain('gapX');
    expect(rowNames(base, 'flex-grid')).not.toContain('gridCols');
    const md = buildPanel(input('hero', 'default', 'content', split, { breakpoint: 'md' }));
    expect(rowNames(md, 'flex-grid')).toContain('gapY');
    const lg = buildPanel(input('hero', 'default', 'content', split, { breakpoint: 'lg' }));
    expect(rowNames(lg, 'flex-grid')).toContain('gapX');
    expect(rowNames(lg, 'flex-grid')).not.toContain('gapY');
  });

  it('shows the display dependents only where the display is flex or grid at that breakpoint', () => {
    const nav = settingsOf('nav', 'links-center');
    const base = buildPanel(input('nav', 'center', 'links', nav));
    expect(rowNames(base, 'flex-grid')).toEqual(['containerDisplay']);
    const md = buildPanel(input('nav', 'center', 'links', nav, { breakpoint: 'md' }));
    expect(rowNames(md, 'flex-grid')).toEqual(['containerDisplay']);
    const lg = buildPanel(input('nav', 'center', 'links', nav, { breakpoint: 'lg' }));
    expect(rowNames(lg, 'flex-grid')).toContain('flexDirection');
    expect(rowNames(lg, 'flex-grid')).toContain('gap');
    const xl = buildPanel(input('nav', 'center', 'links', nav, { breakpoint: 'xl' }));
    expect(rowNames(xl, 'flex-grid')).toContain('flexDirection');
  });

  it('edits responsive groups at the tab and the others at base, with the inherited value', () => {
    const md = buildPanel(input('hero', 'default', 'heading.title', split, { breakpoint: 'md' }));
    const rows = md.sections.flatMap((section) => section.rows).filter((row): row is GroupRowModel => row.kind === 'group');
    const textStyle = rows.find((row) => row.group === 'textStyle')!;
    expect(textStyle.scope).toEqual({ bp: 'md', state: null });
    expect(textStyle.value).toBe('h1');
    const textColor = rows.find((row) => row.group === 'textColor')!;
    expect(textColor.scope).toEqual({ bp: 'md', state: null });
    const sm = buildPanel(input('hero', 'default', 'heading.title', split, { breakpoint: 'sm' }));
    const smSize = sm.sections.flatMap((section) => section.rows).find((row) => row.kind === 'group' && row.group === 'textStyle') as GroupRowModel;
    expect(smSize.value).toBeNull();
    expect(smSize.inherited).toEqual({ value: 'h2', from: 'base' });
    expect(scopeFor(registry.groups.textColor!, 'lg', 'hover')).toEqual({ bp: 'lg', state: 'hover' });
    expect(scopeFor(registry.groups.cursor!, 'lg', null)).toEqual({ bp: 'base', state: null });
    expect(scopeFor(registry.groups.paddingTop!, 'lg', 'hover')).toEqual({ bp: 'lg', state: null });
  });
});

describe('buildPanel: style-replaced and unavailable values (§0.2.2, E23, E53)', () => {
  it('offers the flex child groups while the parent lays out as flex, by its settings or as the preview renders it (P11)', () => {
    const stored = settingsOf('hero', 'split');
    // The parent, content, sets flex in its settings; with that taken away, the template's layout decides.
    const { containerDisplay: _flex, ...content } = stored.nodes.content?.style ?? {};
    const split: Settings = { ...stored, nodes: { ...stored.nodes, content: { ...stored.nodes.content, style: content } } };
    const nodes = variantNodes(manifest('hero'), 'default');
    const parentOf = (id: string): string | null => nodes.find((node) => node.id === id)?.parent ?? null;
    const rendered = (display: string): Partial<PanelInput> => ({ visibility: { registry, parentOf, renderedDisplay: (id) => (id === parentOf('imageCol') ? display : null) } });
    const flex = buildPanel(input('hero', 'default', 'imageCol', split, rendered('flex')));
    const block = buildPanel(input('hero', 'default', 'imageCol', split, rendered('block')));
    expect(rowNames(buildPanel(input('hero', 'default', 'imageCol', stored, rendered('block'))), 'flex-child')).toEqual(['alignSelf', 'order', 'flexGrow', 'flexShrink', 'flexBasis', 'placeSelf']);
    expect(rowNames(flex, 'flex-child')).toEqual(['alignSelf', 'order', 'flexGrow', 'flexShrink', 'flexBasis', 'placeSelf']);
    expect(rowNames(buildPanel(input('hero', 'default', 'imageCol', split, rendered('grid'))), 'flex-child')).toEqual(['alignSelf', 'order', 'placeSelf', 'justifySelf', 'colSpan', 'colStart', 'rowSpan', 'rowStart']);
    expect(rowNames(block, 'flex-child')).toEqual([]);
    expect(flex.inactive).toEqual([]);
  });

  it('hides the appearance groups a style replaces and lists their stored values (E53)', () => {
    const split = settingsOf('hero', 'split');
    const settings: Settings = { ...split, nodes: { ...split.nodes, button: { ...split.nodes.button, style: { buttonWidth: 'auto', textColor: 'white' } } } };
    const panel = buildPanel(input('hero', 'default', 'button', settings, { refApplies: true }));
    const groups = panel.sections.flatMap((section) => section.rows).map((row) => (row.kind === 'group' ? row.group : row.domain));
    for (const appearance of ['textColor', 'bgColor', 'borderColor', 'borderRadius', 'borderRadiusTopLeft', 'borderWidth', 'borderWidthTop', 'borderStyle']) {
      expect(groups).not.toContain(appearance);
      expect(panel.replacedByStyle).toContain(appearance);
    }
    expect(groups).not.toContain('radius');
    expect(groups).not.toContain('border');
    expect(groups).toContain('buttonWidth');
    expect(panel.inactive.map((item) => [item.group, item.reason])).toEqual([['textColor', 'style']]);
    expect(panel.availableStates).toEqual(['hover', 'groupHover', 'focus', 'mediaFocus', 'disabled', 'pressed']);
  });

  it('keeps a styled node\'s appearance its preset\'s under its component\'s hover too, and offers that state for its hover style (P10)', () => {
    const split = settingsOf('hero', 'split');
    const settings: Settings = { ...split, nodes: { ...split.nodes, button: { ...split.nodes.button, style: { textColor: { base: 'white', groupHover: 'black' } } } } };
    const panel = buildPanel(input('hero', 'default', 'button', settings, { refApplies: true, state: 'groupHover' }));
    const groups = panel.sections.flatMap((section) => section.rows).map((row) => (row.kind === 'group' ? row.group : row.domain));
    expect(panel.state).toBe('groupHover');
    expect(groups).not.toContain('textColor');
    expect(groups).not.toContain('bgColor');
    expect(panel.inactive.map((item) => [item.group, item.reason, item.entries.map((entry) => entry.key)])).toEqual([['textColor', 'style', ['base', 'groupHover']]]);
    expect(panel.availableStates).toContain('groupHover');
  });

  it('lists groups the node does not allow as unavailable', () => {
    const split = settingsOf('hero', 'split');
    const settings: Settings = { ...split, nodes: { ...split.nodes, image: { style: { gridCols: '2' } } } };
    const panel = buildPanel(input('hero', 'default', 'image', settings));
    expect(panel.inactive.map((item) => [item.group, item.reason])).toEqual([['gridCols', 'unavailable']]);
  });
});

describe('buildPanel: state tabs (N9, E42, P7)', () => {
  const split = settingsOf('hero', 'split');

  it('shows a hover animation\'s parts only while the animation that draws with them is chosen (P15)', () => {
    const titleWith = (hoverEffect?: string): string[] => {
      const style: Record<string, string> = hoverEffect === undefined ? {} : { hoverEffect };
      const settings: Settings = { ...split, nodes: { ...split.nodes, 'heading.title': { style } } };
      return rowNames(buildPanel(input('hero', 'default', 'heading.title', settings, { state: 'hover' })), 'hover-effect');
    };
    expect(titleWith()).toEqual(['hoverEffect']);
    expect(titleWith('fill-slide')).toEqual(['hoverEffect', 'fxFill', 'fxOrigin', 'fxDuration', 'fxEase']);
    expect(titleWith('icon-slide')).toEqual(['hoverEffect', 'fxDistance', 'fxDuration', 'fxEase']);
    expect(titleWith('text-swap')).toEqual(['hoverEffect', 'fxGap', 'fxDuration', 'fxEase']);
  });

  it('gives the Hover tab the groups that take hover, at hover, and its own sections at base, and hides the preset controls', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split, { state: 'hover' }));
    expect(panel.availableStates).toEqual(['hover', 'groupHover']);
    expect(panel.state).toBe('hover');
    expect(panel.tab).toBe('hover');
    expect(panel.sections.map((section) => section.id)).toEqual(['typography', 'background', 'border', 'effects', 'transform', 'visibility', 'hover-effect', 'motion', 'transition']);
    const rows = panel.sections.flatMap((section) => section.rows) as GroupRowModel[];
    const atHover = rows.filter((row) => row.scope.state === 'hover').map((row) => row.group);
    const atBase = rows.filter((row) => row.scope.state === null).map((row) => row.group);
    expect(atHover).toEqual(['textColor', 'bgColor', 'borderColor', 'outlineColor', 'stroke', 'boxShadow', 'blur', 'backdropBlur', 'backdropSaturate', 'scale', 'rotate', 'translateX', 'translateY', 'skewX', 'skewY', 'opacity', 'motion']);
    expect(atBase).toEqual(['hoverEffect', 'transition']);
    expect(rows[0]!.scope).toEqual({ bp: 'base', state: 'hover' });
    expect(rows[0]!.inherited).toEqual({ value: 'ink', from: 'base' });
    expect(panel.sections.every((section) => section.toggles.length === 0 && section.options.length === 0)).toBe(true);
  });

  it('starts the default transition from a hover value or an animation of a node that sets none, never from the transition itself', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split, { state: 'hover' }));
    const rows = panel.sections.flatMap((section) => section.rows) as GroupRowModel[];
    expect(rows.filter((row) => row.startsTransition).map((row) => row.group)).toEqual(rows.filter((row) => row.group !== 'transition').map((row) => row.group));
    const timed: Settings = { ...split, nodes: { ...split.nodes, 'heading.title': { ...split.nodes['heading.title'], style: { ...split.nodes['heading.title']?.style, transition: 'colors' } } } };
    const withTransition = buildPanel(input('hero', 'default', 'heading.title', timed, { state: 'hover' }));
    expect((withTransition.sections.flatMap((section) => section.rows) as GroupRowModel[]).some((row) => row.startsTransition)).toBe(false);
    const base = buildPanel(input('hero', 'default', 'heading.title', split));
    expect((base.sections.flatMap((section) => section.rows).filter((row) => row.kind === 'group') as GroupRowModel[]).some((row) => row.startsTransition)).toBe(false);
  });

  it('keeps the Hover tab sections out of the Base tab', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split));
    const ids = panel.sections.map((section) => section.id);
    for (const owned of stateSectionIds(display, 'hover')) {
      expect(ids).not.toContain(owned);
    }
    expect(stateSectionIds(display)).toEqual(new Set(['hover-effect', 'transition']));
  });

  it('counts only the hover values in a Hover tab badge and row mark', () => {
    const settings: Settings = { ...split, nodes: { ...split.nodes, 'heading.title': { style: { textColor: 'white', scale: { hover: '105' } } } } };
    const hover = buildPanel(input('hero', 'default', 'heading.title', settings, { state: 'hover' }));
    expect(hover.sections.find((section) => section.id === 'typography')?.badge).toBe(0);
    expect(hover.sections.find((section) => section.id === 'transform')?.badge).toBe(1);
    const base = buildPanel(input('hero', 'default', 'heading.title', settings));
    expect(base.sections.find((section) => section.id === 'transform')?.badge).toBe(0);
    expect(base.sections.find((section) => section.id === 'typography')?.badge).toBe(1);
  });

  it('falls back to Base when the node has nothing the state edits', () => {
    const plain = { ...findNode(manifest('hero'), 'default', 'heading.title')!, allowedGroups: ['textAlign'], background: false };
    const panel = buildPanel({ ...input('hero', 'default', 'heading.title', split, { state: 'hover' }), node: plain });
    expect(panel.availableStates).toEqual([]);
    expect(panel.state).toBeNull();
    expect(panel.sections.some((section) => section.rows.length > 0)).toBe(true);
  });
});

describe('buildPanel: toggles, options and backgrounds (E50, E51, E57, Q20, Q21)', () => {
  it('offers a toggle or an option only on the nodes it belongs to, in its manifest section and order (P8)', () => {
    const nav = settingsOf('nav', 'links-right-dark');
    const sectionOf = (nodeId: string | null, id: string) => buildPanel(input('nav', 'end', nodeId, nav)).sections.find((section) => section.id === id);
    expect(buildPanel(input('nav', 'end', null, nav)).sections).toEqual([]);
    expect(sectionOf('nav', 'interactions')?.toggles ?? []).toEqual([]);
    expect(sectionOf('nav', 'interactions')?.options.map((option) => option.name)).toEqual(['scrolledAfter', 'hideAfter']);
    expect(sectionOf('dropdownPanel', 'interactions')?.options.map((option) => option.name)).toEqual(['openMode']);
    expect(sectionOf('cta', 'visibility')?.toggles.map((toggle) => toggle.name)).toEqual(['ctaMobile']);
    expect(sectionOf('cta', 'interactions')?.toggles ?? []).toEqual([]);
    expect(sectionOf('link', 'visibility')?.toggles).toEqual([]);

    const columns = settingsOf('columns', 'feature-grid');
    const chip = buildPanel(input('columns', 'default', 'heading.chip', columns));
    expect(chip.sections.flatMap((section) => section.toggles)).toEqual([]);
    expect(rowNames(chip, 'visibility')).toEqual(['visibility', 'cssVisibility', 'opacity']);
  });

  it('renders options in manifest order inside their section (Q21)', () => {
    const nav = buildPanel(input('nav', 'center', 'dropdown', settingsOf('nav', 'links-center')));
    expect(nav.sections.find((section) => section.id === 'interactions')?.options.map((option) => option.name)).toEqual(['openMode']);
    // A style's icon drawing is its «Icon» element's option (P13), not its button's.
    const icon = buildPanel(input('button-style', 'default', 'icon', settingsOf('button-style', 'primary')));
    expect(icon.sections.find((section) => section.id === 'icon')?.options.map((option) => option.name)).toEqual(['icon']);
    expect(buildPanel(input('button-style', 'default', 'button', settingsOf('button-style', 'primary'))).sections.find((section) => section.id === 'icon')?.options ?? []).toEqual([]);
    // A popup's opening and frequency sit on its layer, in the Popup section; a Section's own root offers none.
    const popup = buildPanel(input('section', 'popup', 'popup', settingsOf('section', 'popup-centered')));
    // Each timing shows only with the choice it times (2026-11-28): with Opens «From a link only» and Shows «Every page
    // view», neither the delay, the scroll depth nor the days between.
    expect(popup.sections.find((item) => item.id === 'popup')?.options.map((option) => [option.name, option.value])).toEqual([['opens', 'link'], ['shows', 'always']]);
    const timed = settingsOf('section', 'popup-centered');
    const delayed = buildPanel(input('section', 'popup', 'popup', { ...timed, options: { ...timed.options, opens: 'delay', shows: 'days' } }));
    expect(delayed.sections.find((item) => item.id === 'popup')?.options.map((option) => option.name)).toEqual(['opens', 'delay', 'shows', 'days']);
    expect(buildPanel(input('section', 'default', 'section', settingsOf('section', 'vertical-wide'))).sections.flatMap((item) => item.options)).toEqual([]);
  });

  it('reaches every toggle and option of every component from each of its nodes, and from no other node (Q4, Q20, P8)', () => {
    for (const [component, def] of Object.entries(manifests)) {
      for (const variant of Object.keys(def.variants)) {
        const settings = canonicalize({}, ctxFor(component, variant));
        for (const node of variantNodes(def, variant)) {
          const panel = buildPanel(input(component, variant, node.id, settings));
          const toggles = panel.sections.flatMap((section) => section.toggles.map((toggle) => `${section.id}:${toggle.name}`));
          const owned = Object.entries(def.toggles).filter(([, toggle]) => toggle.node.includes(node.id));
          expect(toggles, `${component}/${variant}/${node.id}`).toEqual(owned.map(([name, toggle]) => `${toggle.section}:${name}`).sort((a, b) => sectionIndex(a) - sectionIndex(b)));
          const options = panel.sections.flatMap((section) => section.options.map((option) => option.name));
          const offered = Object.entries(def.options).filter(([, option]) => option.node.includes(node.id) && optionOffered(option, def, settings));
          expect(options.sort(), `${component}/${variant}/${node.id}`).toEqual(offered.map(([name]) => name).sort());
        }
      }
      for (const [name, setting] of [...Object.entries(def.toggles), ...Object.entries(def.options)]) {
        const reachable = Object.keys(def.variants).some((variant) => variantNodes(def, variant).some((node) => setting.node.includes(node.id)));
        expect(reachable, `${component}: ${name}`).toBe(true);
      }
    }
  });

  it('gives every node the Visible on row and opacity in the Visibility section (P8)', () => {
    for (const [component, def] of Object.entries(manifests)) {
      for (const variant of Object.keys(def.variants)) {
        const settings = canonicalize({}, ctxFor(component, variant));
        for (const node of variantNodes(def, variant)) {
          const panel = buildPanel(input(component, variant, node.id, settings));
          expect(rowNames(panel, 'visibility')[0], `${component}/${variant}/${node.id}`).toBe('visibility');
          const row = panel.sections.find((section) => section.id === 'visibility')?.rows[0] as GroupRowModel;
          expect([row.widget, row.responsive], `${component}/${variant}/${node.id}`).toEqual(['visibility', true]);
        }
      }
    }
    // One panel per node of every shipped variant: it grows with the nodes (P15).
  }, 30_000);

  it('gives every unconditional group of every node a row, in Base or in the Hover tab it belongs to (E19, N16, Q5, P7)', () => {
    const hoverOnly = stateSectionIds(display, 'hover');
    for (const [component, def] of Object.entries(manifests)) {
      for (const variant of Object.keys(def.variants)) {
        const settings = canonicalize({}, ctxFor(component, variant));
        for (const node of variantNodes(def, variant)) {
          const shownIn = (state: string | null): Set<string> =>
            new Set(buildPanel(input(component, variant, node.id, settings, { state })).sections.flatMap((section) => section.rows.flatMap((row) => (row.kind === 'group' ? [row.group] : row.groups))));
          const base = shownIn(null);
          const hover = shownIn('hover');
          const expected = node.allowedGroups.filter((group) => {
            const groupDef = registry.groups[group];
            return groupDef !== undefined && groupDef.visibleWhen === null && display.groups[group]?.requiresBg !== true && tagFits(group, node.tag);
          });
          for (const group of expected) {
            const section = sectionOf(group, registry.groups[group]!, node.profile, display);
            const tab = hoverOnly.has(section) ? hover : base;
            expect(tab.has(group), `${component}/${variant}/${node.id}/${group}`).toBe(true);
            expect(hoverOnly.has(section) ? base.has(group) : false, `${component}/${variant}/${node.id}/${group} in Base`).toBe(false);
          }
        }
      }
    }
    // One panel per node and tab of every shipped preset: it grows with the nodes and the states (P15).
  }, 30_000);

  it('shows the background image settings only on a node with a background image', () => {
    const settings = settingsOf('section', 'vertical-none');
    const { bg: _bg, ...content } = settings.nodes.content ?? {};
    const without = buildPanel(input('section', 'default', 'content', { ...settings, nodes: { ...settings.nodes, content } }));
    expect(rowNames(without, 'background')).not.toContain('bgSize');
    const withImage: Settings = { ...settings, nodes: { ...settings.nodes, content: { ...content, bg: { image: 'asset-uid', hover: null } } } };
    const panel = buildPanel(input('section', 'default', 'content', withImage));
    expect(rowNames(panel, 'background')).toEqual(expect.arrayContaining(['bgSize', 'bgPosition', 'bgRepeat']));
  });

  it('shows the background image settings on a node whose background is a gradient, which they size as a tile', () => {
    const settings = settingsOf('section', 'vertical-none');
    const { bg: _bg, ...content } = settings.nodes.content ?? {};
    const dots = 'radial-gradient(circle_at_50%_50%,var(--fl-c-primary-500)_1px,transparent_1px)';
    const textured: Settings = { ...settings, nodes: { ...settings.nodes, content: { ...content, style: { ...content.style, bgColor: { base: 'white', md: dots } } } } };
    const panel = buildPanel(input('section', 'default', 'content', textured));
    expect(rowNames(panel, 'background')).toEqual(expect.arrayContaining(['bgSize', 'bgPosition', 'bgRepeat']));
  });

  it('offers the background slots of nodes that take one, the image in Base and the hover image in the Hover tab (E57, N16, P7)', () => {
    const shipped = settingsOf('section', 'vertical-none');
    const settings: Settings = { ...shipped, nodes: { ...shipped.nodes, content: { ...shipped.nodes.content, bg: { image: null, hover: 'asset-uid' } } } };
    const panel = buildPanel(input('section', 'default', 'content', settings));
    expect(panel.sections.find((section) => section.id === 'background')?.bg).toEqual(['image']);
    const hover = buildPanel(input('section', 'default', 'content', settings, { state: 'hover' }));
    expect(hover.sections.find((section) => section.id === 'background')?.bg).toEqual(['hover']);
    expect(hover.sections.find((section) => section.id === 'background')?.badge).toBe(1);
    const noBg = buildPanel(input('hero', 'default', 'section', settingsOf('hero', 'split')));
    expect(noBg.sections.every((section) => section.bg.length === 0)).toBe(true);
  });

  it('places each background slot in the section display.bgSlots names, and leaves out a slot it does not place', () => {
    const settings = settingsOf('section', 'vertical-none');
    const moved = buildPanel(input('section', 'default', 'content', settings, { display: { ...display, bgSlots: { image: { section: 'layout', state: null } } } }));
    expect(moved.sections.find((section) => section.id === 'layout')?.bg).toEqual(['image']);
    expect(moved.sections.flatMap((section) => section.bg)).toEqual(['image']);
  });

  it('reaches the image groups of image nodes (N16, Q5)', () => {
    const panel = buildPanel(input('hero', 'default', 'image', settingsOf('hero', 'split')));
    const groups = panel.sections.flatMap((section) => section.rows).map((row) => (row.kind === 'group' ? row.group : row.domain));
    for (const group of ['objectFit', 'objectPosition', 'radius', 'imageWidth', 'imageHeight']) {
      expect(groups).toContain(group);
    }
  });
});

describe('panel helpers', () => {
  it('assigns extra tokens to the group they belong to (E26 Custom chip)', () => {
    const tokens = customTokens('md:text-center flex max-lg:text-center hover:text-white nope', registry);
    expect(tokens.get('textAlign')).toEqual(['md:text-center']);
    expect(tokens.get('containerDisplay')).toEqual(['flex']);
    expect(tokens.get('textColor')).toEqual(['hover:text-white']);
    expect([...tokens.values()].flat()).not.toContain('max-lg:text-center');
    expect(customTokens(undefined, registry).size).toBe(0);
    const component = customTokens('group-hover/fl:text-white md:group-hover/fl:scale-110 group-hover:opacity-50', registry);
    expect(component.get('textColor')).toEqual(['group-hover/fl:text-white']);
    expect(component.get('scale')).toEqual(['md:group-hover/fl:scale-110']);
    expect([...component.values()].flat()).not.toContain('group-hover:opacity-50');
    const transitions = customTokens('duration-300 hover:transition-all delay-[250ms]', registry);
    expect(transitions.get('transitionDuration')).toEqual(['duration-300']);
    expect(transitions.get('transition')).toEqual(['hover:transition-all']);
    expect(transitions.get('transitionDelay')).toEqual(['delay-[250ms]']);
  });

  it('marks the breakpoints where a node holds values', () => {
    const split = settingsOf('hero', 'split');
    expect([...breakpointsWithValues(split, 'content', registry)].sort()).toEqual(['base', 'lg']);
    expect(breakpointsWithValues(split, null, registry).size).toBe(0);
    const styled: Settings = { ...split, nodes: { ...split.nodes, button: { ref: 'uid', stateRefs: { 'lg:itemHover': 'uid-light', groupHover: 'uid-dark' } } } };
    expect([...breakpointsWithValues(styled, 'button', registry)].sort(), 'a style preset under a container state (P10)').toEqual(['base', 'lg']);
  });

  it('parses style-map keys into scopes and orders unknown sections last', () => {
    expect(scopeOfKey('md:hover', registry)).toEqual({ bp: 'md', state: 'hover' });
    expect(scopeOfKey('lg:groupHover', registry)).toEqual({ bp: 'lg', state: 'groupHover' });
    expect(scopeOfKey('hover', registry)).toEqual({ bp: 'base', state: 'hover' });
    expect(scopeOfKey('base', registry)).toEqual({ bp: 'base', state: null });
    expect(scopeOfKey('nope', registry)).toBeNull();
    expect(sectionOrder(registry, ['zzz', 'typography']).slice(-1)).toEqual(['zzz']);
  });
});

describe('buildPanel: the component hover (P9 §2.4)', () => {
  const split = settingsOf('hero', 'split');
  const groups = (panel: ReturnType<typeof buildPanel>, state: string | null): string[] =>
    (panel.sections.flatMap((section) => section.rows).filter((row) => row.kind === 'group') as GroupRowModel[]).filter((row) => row.scope.state === state).map((row) => row.group);

  it('edits the groups that take it at groupHover in the Hover tab, with the transition and without the hover animation or image', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split, { state: 'groupHover' }));
    expect(panel.state).toBe('groupHover');
    expect(panel.tab).toBe('hover');
    expect(groups(panel, 'groupHover')).toEqual(['textColor', 'bgColor', 'borderColor', 'outlineColor', 'stroke', 'boxShadow', 'blur', 'backdropBlur', 'backdropSaturate', 'scale', 'rotate', 'translateX', 'translateY', 'skewX', 'skewY', 'opacity', 'motion']);
    expect(groups(panel, null)).toEqual(['transition']);
    expect(panel.sections.map((section) => section.id)).not.toContain('hover-effect');
    expect(panel.sections.map((section) => section.id)).toContain('transition');
    expect(panel.sections.every((section) => section.toggles.length === 0 && section.options.length === 0)).toBe(true);
    const rows = panel.sections.flatMap((section) => section.rows) as GroupRowModel[];
    expect(rows[0]!.scope).toEqual({ bp: 'base', state: 'groupHover' });
    expect(rows[0]!.inherited).toEqual({ value: 'ink', from: 'base' });
  });

  it('starts the default transition from a first component hover value too', () => {
    const panel = buildPanel(input('hero', 'default', 'heading.title', split, { state: 'groupHover' }));
    const rows = panel.sections.flatMap((section) => section.rows) as GroupRowModel[];
    expect(rows.filter((row) => row.startsTransition).map((row) => row.group)).toEqual(rows.filter((row) => row.group !== 'transition').map((row) => row.group));
  });

  it('keeps the hover image the element’s own', () => {
    const section = settingsOf('section', 'vertical-none');
    const module = buildPanel(input('cta', 'default', 'card', settingsOf('cta', 'text-center'), { state: 'groupHover' }));
    expect(module.sections.some((item) => item.bg.includes('hover'))).toBe(false);
    expect(buildPanel(input('cta', 'default', 'card', settingsOf('cta', 'text-center'), { state: 'hover' })).sections.some((item) => item.bg.includes('hover'))).toBe(true);
    expect(buildPanel(input('section', 'default', 'content', section, { state: 'hover' })).availableStates).toEqual(['hover']);
  });

  it('counts only the values of the edited state in its badges', () => {
    const settings: Settings = { ...split, nodes: { ...split.nodes, 'heading.title': { style: { scale: { hover: '105' }, opacity: { groupHover: '80' } } } } };
    const component = buildPanel(input('hero', 'default', 'heading.title', settings, { state: 'groupHover' }));
    expect(component.sections.find((section) => section.id === 'transform')?.badge).toBe(0);
    const opacity = component.sections.find((section) => section.rows.some((row) => row.kind === 'group' && row.group === 'opacity'));
    expect(opacity?.badge).toBe(1);
    expect(opacity?.rows.find((row) => row.kind === 'group' && row.group === 'opacity')?.isSet).toBe(true);
    const element = buildPanel(input('hero', 'default', 'heading.title', settings, { state: 'hover' }));
    expect(element.sections.find((section) => section.id === 'transform')?.badge).toBe(1);
  });

  it('is offered on the elements of modules and globals but the root, and nowhere in sections and style presets', () => {
    // A Hero's section also takes the look it has while its background video plays (With a background video).
    expect(buildPanel(input('hero', 'default', 'section', split)).availableStates).toEqual(['hover', 'backgroundVideo']);
    // Inside the nav, which the runtime marks scrolled, its CTA takes the look inside a scrolled header; Links Left's nav
    // is sticky, so also the look inside a stuck element.
    expect(buildPanel(input('nav', 'start', 'cta', settingsOf('nav', 'links-left'))).availableStates).toEqual(['hover', 'groupHover', 'focus', 'mediaFocus', 'disabled', 'pressed', 'inScrolled', 'inStuck']);
    expect(buildPanel(input('nav', 'start', 'nav', settingsOf('nav', 'links-left'))).availableStates).not.toContain('groupHover');
    expect(buildPanel(input('section', 'default', 'heading.title', settingsOf('section', 'vertical-none'))).availableStates).toEqual(['hover']);
    expect(buildPanel(input('button-style', 'default', 'button', settingsOf('button-style', 'primary'))).availableStates).toEqual(['hover', 'focus', 'mediaFocus', 'disabled', 'pressed']);
    const asked = buildPanel(input('hero', 'default', 'section', split, { state: 'groupHover' }));
    expect(asked.state).toBeNull();
    expect(asked.tab).toBeNull();
    const held: Settings = { ...split, nodes: { ...split.nodes, section: { ...split.nodes.section, style: { ...split.nodes.section?.style, bgColor: { groupHover: 'white' } } } } };
    expect(buildPanel(input('hero', 'default', 'section', held)).availableStates).toEqual(['hover', 'groupHover', 'backgroundVideo']);
  });

  it('reaches every component hover group of every non-root element of every module and global (systematic)', () => {
    for (const [component, def] of Object.entries(manifests)) {
      const allowedHere = def.category === 'modules' || def.category === 'globals';
      for (const variant of Object.keys(def.variants)) {
        const settings = canonicalize({}, ctxFor(component, variant));
        const nodes = variantNodes(def, variant);
        for (const node of nodes) {
          const panel = buildPanel(input(component, variant, node.id, settings, { state: 'groupHover' }));
          const takes = node.allowedGroups.filter((group) => {
            const groupDef = registry.groups[group];
            return groupDef !== undefined && groupDef.visibleWhen === null && groupDef.states.includes('groupHover') && display.groups[group]?.requiresBg !== true && tagFits(group, node.tag);
          });
          const where = `${component}/${variant}/${node.id}`;
          if (!allowedHere || node.id === nodes[0]?.id) {
            expect(panel.availableStates, where).not.toContain('groupHover');
            continue;
          }
          if (takes.length === 0) {
            continue;
          }
          expect(panel.state, where).toBe('groupHover');
          expect(groups(panel, 'groupHover'), where).toEqual(expect.arrayContaining(takes));
          expect(panel.sections.map((section) => section.id), where).not.toContain('hover-effect');
        }
      }
    }
  });
});

