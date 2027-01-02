import { describe, expect, it } from 'vitest';
import { fakeServer, setupStores } from './helpers';
import { moveState, setStyle } from '../../src/commands';
import { PANE_WIDTHS, ZOOM_MAX, ZOOM_MIN } from '../../src/store/view';
import { manifest, shipped } from '../core/support';

describe('useViewStore', () => {
  it('opens on Base (all sizes) at the mobile preview width [owner §0.1.3]', () => {
    const { view } = setupStores(shipped('hero', 'split'));
    expect(view.breakpoint).toBe('base');
    expect(view.state).toBe('base');
    expect(view.previewWidth).toBe(390);
    expect(view.viewport).toBe('mobile');
    expect(view.scope).toEqual({ bp: 'base', state: null });
    expect(view.breakpoints.map((bp) => [bp.key, bp.previewWidth])).toEqual([
      ['base', 390],
      ['sm', 640],
      ['md', 768],
      ['lg', 1024],
      ['xl', 1440],
    ]);
  });

  it('drives the preview width and the viewport from one breakpoint field (Q8)', () => {
    const { view, editor } = setupStores(shipped('nav', 'links-left'));
    editor.select('cta');
    expect(view.setBreakpoint('md')).toBe(true);
    expect(view.previewWidth).toBe(768);
    expect(view.viewport).toBe('desktop');
    expect(view.setBreakpoint('sm')).toBe(true);
    expect(view.viewport).toBe('mobile');
    expect(view.setBreakpoint('2xl')).toBe(false);
    expect(view.breakpoint).toBe('sm');
    expect(view.setState('hover')).toBe(true);
    expect(view.scope).toEqual({ bp: 'sm', state: 'hover' });
    expect(view.setState('nope')).toBe(false);
  });

  it('clamps zoom to 25–200 and keeps fit', () => {
    const { view } = setupStores(shipped('hero', 'split'));
    expect(view.zoom).toBe('fit');
    view.setZoom(10);
    expect(view.zoom).toBe(ZOOM_MIN);
    view.setZoom(500);
    expect(view.zoom).toBe(ZOOM_MAX);
    view.setZoom('fit');
    view.zoomBy(10, 62);
    expect(view.zoom).toBe(72);
  });

  it('clamps repeat to the variant bounds and has none for components without repeat', () => {
    const columns = setupStores(shipped('columns', 'feature-grid')).view;
    expect(columns.repeatDef).toEqual({ prop: 'items', default: 4, min: 1, max: 8 });
    expect(columns.effectiveRepeat).toBe(4);
    columns.setRepeat(20);
    expect(columns.repeat).toBe(8);
    columns.setRepeat(null);
    expect(columns.effectiveRepeat).toBe(4);
    const hero = setupStores(shipped('hero', 'split')).view;
    hero.setRepeat(3);
    expect(hero.repeat).toBeNull();
    expect(hero.effectiveRepeat).toBeNull();
  });

  it('opens the preview states whose reveals hold the selection, and none without one (P7)', () => {
    const { view, editor } = setupStores(shipped('nav', 'links-left'));
    expect(view.availablePreviewStates.map((s) => s.key)).toEqual(['dropdownOpen', 'mobileMenuOpen', 'mobileDropdownOpen']);
    expect(view.previewStates).toEqual([]);
    editor.select('dropdownLink');
    expect(view.previewStates).toEqual(['dropdownOpen']);
    editor.select('dropdownPanel');
    expect(view.previewStates).toEqual(['dropdownOpen']);
    editor.select('dropdown');
    expect(view.previewStates).toEqual([]);
    editor.select('mobileDropdownLink');
    expect(view.previewStates).toEqual(['mobileMenuOpen', 'mobileDropdownOpen']);
    editor.select('mobileCta');
    expect(view.previewStates).toEqual(['mobileMenuOpen']);
    editor.select(null);
    expect(view.previewStates).toEqual([]);
  });

  it('starts with outlines off and a light specimen canvas (P7)', () => {
    const { view } = setupStores(shipped('button-style', 'primary'));
    expect(view.annotations).toBe(false);
    expect(view.canvasTone).toBe('light');
    view.setCanvasTone('dark');
    expect(view.canvasTone).toBe('dark');
  });

  it('collapses, expands, reveals and resizes the side panes (E5)', () => {
    const { view } = setupStores(shipped('hero', 'split'));
    view.togglePane('tree');
    expect(view.panes.tree.collapsed).toBe(true);
    expect(view.expanded).toBe(false);
    view.toggleExpand();
    expect(view.expanded).toBe(true);
    view.toggleExpand();
    expect(view.panes.tree.collapsed || view.panes.panel.collapsed).toBe(false);
    view.togglePane('panel', true);
    view.revealPanes();
    expect(view.panes.panel.collapsed).toBe(false);
    view.setPaneWidth('tree', 9999);
    expect(view.panes.tree.width).toBe(PANE_WIDTHS.tree.max);
    view.setPaneWidth('panel', 1);
    expect(view.panes.panel.width).toBe(PANE_WIDTHS.panel.min);
  });

  it('never makes the preset dirty or records history (§5.2, Q15b)', () => {
    const { view, editor } = setupStores(shipped('nav', 'links-left'));
    const revision = editor.revision;
    view.setBreakpoint('lg');
    view.setState('hover');
    view.setZoom(150);
    view.setCanvasTone('dark');
    view.togglePane('tree');
    view.toggleExpand();
    view.setAnnotations(true);
    view.setSpacing(true);
    view.setSourceView(true);
    view.setHover('logo');
    editor.select('cta');
    view.setState('groupHover');
    view.setTab('hover');
    expect(editor.dirty).toBe(false);
    expect(editor.canUndo).toBe(false);
    expect(editor.revision).toBe(revision);
  });
});

describe('useViewStore: the edit state (P9 §2.4)', () => {
  const HOVER = { bp: 'base', state: 'hover' } as const;

  it('adds the Active tab, This element and Its tab, in a tabs component only, and offers its states there (J6)', () => {
    const hero = manifest('hero');
    const { view, editor } = setupStores(shipped('hero', 'split'), fakeServer(), { manifest: { ...hero, editor: { ...hero.editor, tabs: true } } });
    editor.select('heading.title');
    expect(view.stateTabs.map((tab) => [tab.key, tab.states.map((choice) => choice.label)])).toEqual([
      ['base', []],
      ['hover', ['This element', 'The item', 'The component', 'The section']],
      ['active', ['This element', 'Its tab']],
    ]);
    expect(view.setTab('active')).toBe(true);
    expect(view.stateChoices.map((choice) => choice.state)).toEqual(['active', 'activeTab']);
  });

  it('adds the Active tab, This element only, on a node the component marks active (editor.active), and nowhere else', () => {
    const hero = manifest('hero');
    const { view, editor } = setupStores(shipped('hero', 'split'), fakeServer(), { manifest: { ...hero, editor: { ...hero.editor, active: ['heading.title'] } } });
    editor.select('heading.subtitle');
    expect(view.stateTabs.map((tab) => tab.key)).toEqual(['base', 'hover']);
    editor.select('heading.title');
    expect(view.stateTabs.map((tab) => tab.key)).toEqual(['base', 'hover', 'active']);
    expect(view.setTab('active')).toBe(true);
    expect(view.stateChoices.map((choice) => choice.state)).toEqual(['active']);
  });

  it('has the tabs Base | Hover, Hover holding This element and The component', () => {
    const { view, editor } = setupStores(shipped('hero', 'split'));
    expect(view.stateTabs.map((tab) => [tab.key, tab.label, tab.states.map((choice) => choice.label)])).toEqual([
      ['base', 'Base', []],
      ['hover', 'Hover', ['This element', 'The item', 'The component', 'The section']],
    ]);
    expect(view.states.map((st) => st.key)).toEqual(['base', 'hover', 'itemHover', 'groupHover', 'styleHover', 'siblingHover', 'active', 'activeTab', 'focus', 'itemFocus', 'styleFocus', 'focusInside', 'fieldFocus', 'optionFocus', 'mediaFocus', 'invalid', 'fieldInvalid', 'disabled', 'pressed', 'first', 'last', 'oddLast', 'notFirst', 'even', 'inEven', 'currentSlide', 'expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'inScrolled', 'stuck', 'inStuck', 'ended', 'inEnded', 'current', 'loop', 'backgroundVideo']);
    expect(view.setTab('groupHover')).toBe(false);
    expect(view.setTab('nope')).toBe(false);
    expect(view.setTab('hover')).toBe(true);
    expect(view.state, 'no element to edit: Base').toBe('base');
    editor.select('heading.title');
    expect(view.state).toBe('hover');
    expect(view.stateTab.key).toBe('hover');
  });

  it('adds the Focus tab only where the element takes one of its states: inside an item, below a style\'s root, a button by its element', () => {
    const tabKeys = (view: { stateTabs: ReadonlyArray<{ key: string }> }): string[] => view.stateTabs.map((tab) => tab.key);
    const feature = setupStores(shipped('feature', 'feature-grid'));
    feature.editor.select('featureTitle');
    expect(tabKeys(feature.view)).toEqual(['base', 'hover', 'focus', 'even']);
    expect(feature.view.setTab('focus')).toBe(true);
    expect(feature.view.stateChoices.map((choice) => choice.state)).toEqual(['itemFocus']);
    feature.editor.select('heading.title');
    expect(tabKeys(feature.view), 'a heading outside the cards takes no focus').toEqual(['base', 'hover']);
    const style = setupStores(shipped('button-style', 'primary'));
    style.editor.select('icon');
    expect(tabKeys(style.view)).toContain('focus');
    const tabs = setupStores(shipped('tabs', 'underline'));
    tabs.editor.select('tab');
    expect(tabKeys(tabs.view), 'a tab is a button, focused and pressed by its element').toEqual(['base', 'hover', 'active', 'focus', 'pressed']);
  });

  it('offers the choice on a module element and remembers it per element until its first value', () => {
    const { view, editor } = setupStores(shipped('hero', 'split'));
    editor.select('heading.title');
    view.setTab('hover');
    expect(view.stateChoices.map((choice) => choice.state)).toEqual(['hover', 'groupHover']);
    expect(view.state).toBe('hover');
    expect(view.setState('groupHover')).toBe(true);
    expect(view.state).toBe('groupHover');
    expect(view.scope).toEqual({ bp: 'base', state: 'groupHover' });
    editor.select('content');
    expect(view.state).toBe('hover');
    editor.select('heading.title');
    expect(view.state).toBe('groupHover');
    view.setTab('base');
    expect(view.state).toBe('base');
    view.setTab('hover');
    expect(view.state).toBe('groupHover');
    editor.select('section');
    expect(view.stateChoices.map((choice) => choice.state)).toEqual(['hover']);
    expect(view.state).toBe('hover');
  });

  it('follows the element data: its values decide, an undo flips the choice back', () => {
    const { view, editor } = setupStores(shipped('hero', 'split'));
    editor.select('heading.title');
    view.setState('groupHover');
    expect(editor.execute(setStyle('heading.title', 'scale', HOVER, '105'))).toBe(true);
    expect(view.state).toBe('hover');
    expect(editor.execute(moveState('heading.title', 'hover', 'groupHover'))).toBe(true);
    expect(view.state).toBe('groupHover');
    view.setState('hover');
    expect(view.state).toBe('groupHover');
    editor.undo();
    expect(view.state).toBe('hover');
    editor.redo();
    expect(view.state).toBe('groupHover');
  });

  it('never edits the component hover in a section or a style preset', () => {
    const section = setupStores(shipped('section', 'vertical-none'));
    section.editor.select('heading.title');
    section.view.setState('groupHover');
    expect(section.view.state).toBe('hover');
    const style = setupStores(shipped('button-style', 'primary'));
    style.editor.select('button');
    style.view.setState('groupHover');
    expect(style.view.state).toBe('hover');
  });
});
