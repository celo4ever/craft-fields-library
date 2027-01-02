import { describe, expect, it } from 'vitest';
import { canonicalize } from '../../src/core/canonicalize';
import { focusHolders } from '../../src/core/formStates';
import { variantNodes, findNode } from '../../src/core/manifest';
import { type EditableInput, editableStates } from '../../src/panels/model';
import { completeDisplay } from '../../src/store/boot';
import { type ChoiceContext, chosenState, holdsState, nodeChoices, offersState, stateTabs, tabOf, triggerLabel } from '../../src/store/editState';
import type { FlatNode } from '../../src/types/manifest';
import type { Display } from '../../src/types/registry';
import type { NodeSettings } from '../../src/types/settings';
import { ctxFor, manifest, registry } from '../core/support';

// The edit state (P9 §2.4): Base | Hover, and inside Hover "Activates on: This element | The component".

const display = completeDisplay(registry.display);
const untriggered: Display = { ...display, stateTriggers: {} };

/**
 * @pre component/variant are known; nodeId is a node of it.
 * @post Returns the choice context of that node with settings, over the real registry and manifest.
 */
function ctx(component: string, variant: string, nodeId: string, settings?: NodeSettings, view: Display = display): ChoiceContext {
  const def = manifest(component);
  return {
    registry,
    display: view,
    category: def.category,
    rootId: variantNodes(def, variant)[0]?.id ?? null,
    node: findNode(def, variant, nodeId),
    settings,
    holdsFocus: focusHolders(variantNodes(def, variant)).has(nodeId),
  };
}

const hoverTab = stateTabs(registry, display).find((tab) => tab.key === 'hover')!;
const focusTab = stateTabs(registry, display).find((tab) => tab.key === 'focus')!;

/**
 * @pre component/variant are known; nodeId is a node of it, or node replaces it.
 * @post Returns the editable-state input of that node with settings as its own, over the real registry and
 *       manifest, at base, with no style preset applying.
 */
function editable(component: string, variant: string, nodeId: string, settings?: NodeSettings, node?: FlatNode): EditableInput {
  const def = manifest(component);
  const nodes = variantNodes(def, variant);
  const empty = canonicalize({}, ctxFor(component, variant));
  return {
    registry,
    display,
    manifest: def,
    node: node ?? findNode(def, variant, nodeId),
    rootId: nodes[0]?.id ?? null,
    settings: settings === undefined ? empty : { ...empty, nodes: { ...empty.nodes, [nodeId]: settings } },
    breakpoint: 'base',
    refApplies: false,
    visibility: { registry, parentOf: (id) => nodes.find((item) => item.id === id)?.parent ?? null },
    holdsFocus: focusHolders(nodes).has(nodeId),
  };
}

/**
 * @pre input describes a node.
 * @post Returns the states of the node's Hover tab choices.
 */
function hoverChoices(input: EditableInput): string[] {
  return nodeChoices(hoverTab, editableStates(input)).map((choice) => choice.state);
}

/**
 * @pre component/variant/nodeId as editable().
 * @post Returns the edit state of the node in the Hover tab, with remembered as its remembered choice.
 */
function chosen(component: string, variant: string, nodeId: string, settings?: NodeSettings, remembered?: string): string {
  return chosenState(hoverTab, nodeChoices(hoverTab, editableStates(editable(component, variant, nodeId, settings))), { registry, settings }, remembered);
}

describe('stateTabs and tabOf', () => {
  it('puts the hover and the component hover in one Hover tab, labelled by their triggers', () => {
    expect(stateTabs(registry, display)).toEqual([
      { key: 'base', label: 'Base', states: [] },
      {
        key: 'hover',
        label: 'Hover',
        states: [
          { state: 'hover', label: 'This element' },
          { state: 'itemHover', label: 'The item' },
          { state: 'groupHover', label: 'The component' },
          { state: 'styleHover', label: 'The element' },
        ],
      },
      // A list item's look while the pointer is on another item of its list.
      { key: 'siblingHover', label: 'Another item hovered', states: [{ state: 'siblingHover', label: 'Another item hovered' }] },
      {
        key: 'active',
        label: 'Active',
        states: [
          { state: 'active', label: 'This element' },
          { state: 'activeTab', label: 'Its tab' },
        ],
      },
      {
        key: 'focus',
        label: 'Focus',
        states: [
          { state: 'focus', label: 'This element' },
          { state: 'itemFocus', label: 'The item' },
          { state: 'styleFocus', label: 'The element' },
          { state: 'focusInside', label: 'Something inside' },
          { state: 'fieldFocus', label: 'Its field' },
          { state: 'optionFocus', label: 'Its control' },
          { state: 'mediaFocus', label: 'Over an image' },
        ],
      },
      {
        key: 'invalid',
        label: 'Error',
        states: [
          { state: 'invalid', label: 'This element' },
          { state: 'fieldInvalid', label: 'Its field' },
        ],
      },
      { key: 'disabled', label: 'Disabled', states: [{ state: 'disabled', label: 'This element' }] },
      { key: 'pressed', label: 'Pressed', states: [{ state: 'pressed', label: 'This element' }] },
      { key: 'first', label: 'First item', states: [{ state: 'first', label: 'First item' }] },
      { key: 'last', label: 'Last item', states: [{ state: 'last', label: 'Last item' }] },
      { key: 'oddLast', label: 'Last odd item', states: [{ state: 'oddLast', label: 'Last odd item' }] },
      { key: 'notFirst', label: 'After the first', states: [{ state: 'notFirst', label: 'After the first' }] },
      // An alternating list (docs/specs/TIMELINE.md): an even item's own look, or what an even item holds.
      {
        key: 'even',
        label: 'Even item',
        states: [
          { state: 'even', label: 'This element' },
          { state: 'inEven', label: 'Its item' },
        ],
      },
      // A carousel dot's current slide (docs/specs/CAROUSEL.md): a tab of its own.
      { key: 'currentSlide', label: 'Current slide', states: [{ state: 'currentSlide', label: 'Current slide' }] },
      // The runtime states (P15): Open on the toggle or inside it, Paused on the control or inside it, the others alone.
      {
        key: 'expanded',
        label: 'Open',
        states: [
          { state: 'expanded', label: 'This element' },
          { state: 'inExpanded', label: 'Its toggle' },
        ],
      },
      { key: 'closed', label: 'Closed', states: [{ state: 'closed', label: 'Closed' }] },
      { key: 'starting', label: 'Appearing', states: [{ state: 'starting', label: 'Appearing' }] },
      {
        key: 'paused',
        label: 'Paused',
        states: [
          { state: 'paused', label: 'This element' },
          { state: 'inPaused', label: 'Its control' },
        ],
      },
      {
        key: 'scrolled',
        label: 'Scrolled',
        states: [
          { state: 'scrolled', label: 'This element' },
          { state: 'inScrolled', label: 'Its header' },
        ],
      },
      { key: 'scrollHidden', label: 'Hidden on scroll', states: [{ state: 'scrollHidden', label: 'Hidden on scroll' }] },
      {
        key: 'stuck',
        label: 'Stuck',
        states: [
          { state: 'stuck', label: 'This element' },
          { state: 'inStuck', label: 'Its sticky container' },
        ],
      },
      // A countdown that has ended (docs/specs/COUNTDOWN.md): its own look, or what it holds.
      {
        key: 'ended',
        label: 'Ended',
        states: [
          { state: 'ended', label: 'This element' },
          { state: 'inEnded', label: 'Its countdown' },
        ],
      },
      // A table of contents' link to the section in view (docs/specs/TOC.md): a tab of its own.
      { key: 'current', label: 'Current', states: [{ state: 'current', label: 'Current' }] },
      { key: 'loop', label: 'Playing as a loop', states: [{ state: 'loop', label: 'Playing as a loop' }] },
      { key: 'backgroundVideo', label: 'With a background video', states: [{ state: 'backgroundVideo', label: 'With a background video' }] },
    ]);
    expect(['base', 'hover', 'itemHover', 'groupHover', 'styleHover', 'active', 'activeTab'].map((state) => tabOf(state, registry, display))).toEqual(['base', 'hover', 'hover', 'hover', 'hover', 'active', 'active']);
    // The style hover is named after the style's root (P13).
    expect(stateTabs(registry, display, 'Button')[1]?.states.find((choice) => choice.state === 'styleHover')?.label).toBe('The button');
    expect(triggerLabel('styleHover', display, 'Link')).toBe('The link');
    expect(triggerLabel('groupHover', display, 'Link')).toBe('The component');
  });

  it('gives every state a tab of its own without stateTriggers', () => {
    expect(stateTabs(registry, untriggered).map((tab) => [tab.key, tab.label, tab.states.map((choice) => choice.label)])).toEqual([
      ['base', 'Base', []],
      ['hover', 'Hover', ['Hover']],
      ['itemHover', 'Item hover', ['Item hover']],
      ['groupHover', 'Component hover', ['Component hover']],
      ['styleHover', 'Style hover', ['Style hover']],
      ['siblingHover', 'Another item hovered', ['Another item hovered']],
      ['active', 'Active', ['Active']],
      ['activeTab', 'Inside the active tab', ['Inside the active tab']],
      ['focus', 'Focus', ['Focus']],
      ['itemFocus', 'Item focus', ['Item focus']],
      ['styleFocus', 'Style focus', ['Style focus']],
      ['focusInside', 'Focus inside', ['Focus inside']],
      ['fieldFocus', 'Field focus', ['Field focus']],
      ['optionFocus', 'Option focus', ['Option focus']],
      ['mediaFocus', 'Focus over an image', ['Focus over an image']],
      ['invalid', 'Error', ['Error']],
      ['fieldInvalid', 'Field error', ['Field error']],
      ['disabled', 'Disabled', ['Disabled']],
      ['pressed', 'Pressed', ['Pressed']],
      ['first', 'First item', ['First item']],
      ['last', 'Last item', ['Last item']],
      ['oddLast', 'Last odd item', ['Last odd item']],
      ['notFirst', 'After the first', ['After the first']],
      ['even', 'Even item', ['Even item']],
      ['inEven', 'In an even item', ['In an even item']],
      ['currentSlide', 'Current slide', ['Current slide']],
      ['expanded', 'Open', ['Open']],
      ['inExpanded', 'Inside an open toggle', ['Inside an open toggle']],
      ['closed', 'Closed', ['Closed']],
      ['starting', 'Appearing', ['Appearing']],
      ['paused', 'Paused', ['Paused']],
      ['inPaused', 'Inside a paused control', ['Inside a paused control']],
      ['scrolled', 'Scrolled', ['Scrolled']],
      ['scrollHidden', 'Hidden on scroll', ['Hidden on scroll']],
      ['inScrolled', 'Inside a scrolled header', ['Inside a scrolled header']],
      ['stuck', 'Stuck', ['Stuck']],
      ['inStuck', 'Inside a stuck element', ['Inside a stuck element']],
      ['ended', 'Ended', ['Ended']],
      ['inEnded', 'Inside an ended countdown', ['Inside an ended countdown']],
      ['current', 'Current', ['Current']],
      ['loop', 'Playing as a loop', ['Playing as a loop']],
      ['backgroundVideo', 'With a background video', ['With a background video']],
    ]);
    expect(tabOf('groupHover', registry, untriggered)).toBe('groupHover');
  });

  it('ignores a trigger whose tab is not a registry state', () => {
    const broken: Display = { ...display, stateTriggers: { groupHover: { tab: 'nope', label: 'The component' } } };
    expect(tabOf('groupHover', registry, broken)).toBe('groupHover');
  });
});

describe('the choice and its visibility rules', () => {
  it('offers The component on a module or global element other than the root', () => {
    expect(hoverChoices(editable('hero', 'default', 'heading.title'))).toEqual(['hover', 'groupHover']);
    expect(hoverChoices(editable('nav', 'start', 'cta'))).toEqual(['hover', 'groupHover']);
    expect(offersState('hover', ctx('section', 'default', 'heading.title'))).toBe(true);
  });

  it('offers only This element on the root, in a section and in a style preset', () => {
    for (const [component, variant, nodeId] of [
      ['hero', 'default', 'section'],
      ['nav', 'start', 'nav'],
      ['section', 'default', 'heading.title'],
      ['button-style', 'default', 'button'],
      ['link-style', 'default', 'link'],
    ] as const) {
      expect(offersState('groupHover', ctx(component, variant, nodeId))).toBe(false);
      expect(hoverChoices(editable(component, variant, nodeId))).toEqual(['hover']);
    }
  });

  it('offers The button (the style hover) on a style\'s element below its root, and nowhere else (P13)', () => {
    expect(hoverChoices(editable('button-style', 'default', 'icon'))).toEqual(['hover', 'styleHover']);
    expect(hoverChoices(editable('link-style', 'default', 'icon'))).toEqual(['hover', 'styleHover']);
    expect(hoverChoices(editable('testimonials-card', 'dark', 'role'))).toEqual(['hover', 'styleHover']);
    expect(offersState('styleHover', ctx('button-style', 'default', 'button'))).toBe(false);
    expect(offersState('styleHover', ctx('hero', 'default', 'heading.title'))).toBe(false);
    // A root that holds style hover values keeps the choice, so they can move to This element.
    expect(offersState('styleHover', ctx('button-style', 'default', 'button', { style: { textColor: { styleHover: 'white' } } }))).toBe(true);
  });

  it('offers The button\'s keyboard focus (the style focus) where it offers its hover, beside the element\'s own focus', () => {
    expect(offersState('styleFocus', ctx('button-style', 'default', 'icon'))).toBe(true);
    expect(offersState('styleFocus', ctx('link-style', 'default', 'icon'))).toBe(true);
    expect(offersState('styleFocus', ctx('button-style', 'default', 'button'))).toBe(false);
    expect(offersState('styleFocus', ctx('hero', 'default', 'heading.title'))).toBe(false);
    expect(offersState('focus', ctx('button-style', 'default', 'button'))).toBe(true);
  });

  it('offers Something inside (Focus inside, the hover\'s keyboard twin) on a box that holds an element a visitor can focus, not on that element', () => {
    expect(offersState('focusInside', ctx('faqs', 'columns', 'item'))).toBe(true);
    expect(offersState('focusInside', ctx('faqs', 'columns', 'question'))).toBe(false);
    expect(offersState('focusInside', ctx('faqs', 'columns', 'questionText'))).toBe(false);
    expect(offersState('focusInside', ctx('hero', 'default', 'heading.title'))).toBe(false);
    expect(nodeChoices(focusTab, editableStates(editable('faqs', 'columns', 'item'))).map((choice) => choice.state)).toEqual(['focusInside']);
    // A node that holds Focus inside values keeps the choice, so they can be cleared.
    expect(offersState('focusInside', ctx('faqs', 'columns', 'questionText', { style: { bgColor: { focusInside: 'ink-surface' } } }))).toBe(true);
  });

  it('keeps the choice on a root that holds component hover values, so they can move to This element', () => {
    const held: NodeSettings = { style: { bgColor: { groupHover: 'white' } } };
    expect(offersState('groupHover', ctx('hero', 'default', 'section', held))).toBe(true);
    expect(chosen('hero', 'default', 'section', held)).toBe('groupHover');
    expect(offersState('groupHover', ctx('section', 'default', 'section', held))).toBe(false);
  });

  it('offers a state only where the node has something to set in it, the transition alone being none', () => {
    const title = findNode(manifest('hero'), 'default', 'heading.title')!;
    const timed = editable('hero', 'default', 'heading.title', undefined, { ...title, allowedGroups: ['textAlign', 'transition'], background: false });
    expect(hoverChoices(timed)).toEqual([]);
    const faded = editable('hero', 'default', 'heading.title', undefined, { ...title, allowedGroups: ['textAlign', 'transition', 'opacity'], background: false });
    expect(hoverChoices(faded)).toEqual(['hover', 'groupHover']);
    const animated = editable('hero', 'default', 'heading.title', undefined, { ...title, allowedGroups: ['textAlign', 'transition', 'hoverEffect'], background: false });
    expect(hoverChoices(animated)).toEqual(['hover']);
    expect(hoverChoices({ ...timed, node: null })).toEqual([]);
  });
});

describe('the even item looks (docs/specs/TIMELINE.md)', () => {
  it('offers an even item\'s look on an item, and the even item\'s on a node inside one, and keeps them where values are', () => {
    const item: ChoiceContext = { ...ctx('hero', 'default', 'heading.title'), isItem: true };
    const inside: ChoiceContext = { ...ctx('hero', 'default', 'heading.title'), inItem: true };
    const neither = ctx('hero', 'default', 'heading.title');
    expect([offersState('even', item), offersState('inEven', item)]).toEqual([true, false]);
    expect([offersState('even', inside), offersState('inEven', inside)]).toEqual([false, true]);
    expect([offersState('even', neither), offersState('inEven', neither)]).toEqual([false, false]);
    expect(offersState('inEven', ctx('hero', 'default', 'heading.title', { style: { left: { 'md:inEven': '0' } } }))).toBe(true);
  });
});

describe('another item hovered', () => {
  it('offers a list item its look while another item is pointed at, and keeps it where values are', () => {
    const item: ChoiceContext = { ...ctx('hero', 'default', 'heading.title'), isItem: true };
    const inside: ChoiceContext = { ...ctx('hero', 'default', 'heading.title'), inItem: true };
    expect([offersState('siblingHover', item), offersState('siblingHover', inside), offersState('siblingHover', ctx('hero', 'default', 'heading.title'))]).toEqual([true, false, false]);
    expect(offersState('siblingHover', ctx('hero', 'default', 'heading.title', { style: { opacity: { siblingHover: '60' } } }))).toBe(true);
  });
});

describe('chosenState: the node data first, then the remembered choice', () => {
  const title = (settings?: NodeSettings, remembered?: string) => chosen('hero', 'default', 'heading.title', settings, remembered);

  it('shows This element with no value and no choice, and the remembered choice until the first value', () => {
    expect(title()).toBe('hover');
    expect(title(undefined, 'groupHover')).toBe('groupHover');
    expect(title({ style: { textColor: 'white' } }, 'groupHover')).toBe('groupHover');
    expect(title(undefined, 'focus')).toBe('hover');
  });

  it('shows the state the values use, whatever was remembered', () => {
    expect(title({ style: { textColor: { base: 'black', hover: 'white' } } }, 'groupHover')).toBe('hover');
    expect(title({ style: { scale: { 'md:groupHover': '105' } } }, 'hover')).toBe('groupHover');
    expect(title({ extra: 'md:group-hover/fl:underline' }, 'hover')).toBe('groupHover');
    expect(title({ extra: 'hover:underline' }, 'groupHover')).toBe('hover');
  });

  it('shows The component for data that holds both', () => {
    expect(title({ style: { textColor: { hover: 'black', groupHover: 'white' } } }, 'hover')).toBe('groupHover');
  });

  it('gives base for Base and for a tab without choices, and the single choice of a root', () => {
    const base = stateTabs(registry, display)[0]!;
    expect(chosenState(base, [], { registry, settings: undefined })).toBe('base');
    expect(chosenState(hoverTab, [], { registry, settings: undefined })).toBe('base');
    expect(chosen('hero', 'default', 'section', undefined, 'groupHover')).toBe('hover');
  });

  it('tells which states a node holds', () => {
    expect(holdsState({ style: { textColor: { base: 'black', 'lg:hover': 'white' } } }, 'hover', registry)).toBe(true);
    expect(holdsState({ style: { textColor: 'black' } }, 'hover', registry)).toBe(false);
    expect(holdsState({ extra: 'group-hover:opacity-50' }, 'groupHover', registry)).toBe(false);
    expect(holdsState(undefined, 'hover', registry)).toBe(false);
  });
});
