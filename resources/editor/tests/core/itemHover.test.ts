import { describe, expect, it } from 'vitest';
import { compileNode } from '../../src/core/compile';
import { ITEM_HOVER, groupedItems, itemLookup, usesItemState } from '../../src/core/itemHover';
import { CONTAINER_STATES, ITEM_FOCUS } from '../../src/core/states';
import type { StyleNode } from '../../src/core/types';
import { compileNodeClasses } from '../../src/core/styleRefs';
import { forceTarget } from '../../src/preview/usePreviewSync';
import { holdsState, offersState, type ChoiceContext } from '../../src/store/editState';
import { moveState } from '../../src/commands/factories';
import { completeDisplay } from '../../src/store/boot';
import type { Settings } from '../../src/types/settings';
import { canonicalize } from '../../src/core/canonicalize';
import { manifest, registry } from './support';

// A list of cards: root > heading, card (an item) > title, panel > body (docs/specs/P10-ITEM-HOVER.md).
const nodes = [
  { id: 'root', parent: null },
  { id: 'heading', parent: 'root' },
  { id: 'card', parent: 'root', item: true },
  { id: 'title', parent: 'card' },
  { id: 'panel', parent: 'card' },
  { id: 'body', parent: 'panel' },
];
const itemOf = itemLookup(nodes);
const settingsWith = (nodesSettings: Settings['nodes']): Settings => ({ nodes: nodesSettings, toggles: {}, options: {}, refs: {}, samples: {} }) as Settings;

describe('item hover rules (P10, PHP Registry + ComponentDefinition + NodeClasses)', () => {
  it('names the registry state and the item group, a container state with the component hover', () => {
    expect(registry.states.find((st) => st.key === ITEM_HOVER)).toEqual({ key: 'itemHover', prefix: 'group-hover/item:', label: 'Item hover' });
    expect(registry.system.itemGroup).toBe('group/item');
    expect(CONTAINER_STATES).toEqual(['itemHover', 'itemFocus', 'groupHover']);
    for (const [name, def] of Object.entries(registry.groups)) {
      expect(def.states.includes(ITEM_HOVER), name).toBe(def.states.includes('hover'));
      expect(def.states.includes(ITEM_FOCUS), name).toBe(def.states.includes(ITEM_HOVER));
    }
  });

  it('finds the item a node is in: the closest item strictly above it (ComponentDefinition::itemOf)', () => {
    expect(['root', 'heading', 'card', 'title', 'panel', 'body', 'unknown'].map(itemOf)).toEqual([null, null, null, 'card', 'card', 'card', null]);
  });

  it('says whether an item takes its group: a value or an Advanced class of a node inside it (NodeClasses::usesItemState)', () => {
    const used = settingsWith({ body: { style: { textColor: { base: 'black', 'lg:itemHover': 'white' } } } });
    const extra = settingsWith({ title: { extra: 'group-hover/item:opacity-60' } });
    const outside = settingsWith({ heading: { extra: 'group-hover/item:opacity-60' } });
    expect(usesItemState(used, 'card', itemOf, registry)).toBe(true);
    expect(usesItemState(extra, 'card', itemOf, registry)).toBe(true);
    expect(usesItemState(outside, 'card', itemOf, registry)).toBe(false);
    expect(groupedItems(nodes, used, itemOf, registry)).toEqual(['card']);
    // An even item's inside (docs/specs/TIMELINE.md) names the item's group too; the item's own even look does not.
    const evenInside = settingsWith({ body: { style: { left: { 'md:inEven': '0' } } } });
    const evenOwn = settingsWith({ card: { style: { textAlign: { even: 'left' } } } });
    expect(usesItemState(evenInside, 'card', itemOf, registry)).toBe(true);
    expect(usesItemState(evenOwn, 'card', itemOf, registry)).toBe(false);
  });

  it('gives an item its group when its only item hover is a styled node\'s stateRefs preset (NodeClasses::usesState)', () => {
    const withButton = [...nodes, { id: 'button', parent: 'card' }];
    const lookup = itemLookup(withButton);
    const settings = settingsWith({ button: { ref: 'uid-dark', stateRefs: { 'lg:itemHover': 'uid-light' } } });
    const componentOnly = settingsWith({ button: { ref: 'uid-dark', stateRefs: { groupHover: 'uid-light' } } });
    expect(usesItemState(settings, 'card', lookup, registry)).toBe(true);
    expect(usesItemState(componentOnly, 'card', lookup, registry)).toBe(false);
    expect(groupedItems(withButton, settings, lookup, registry)).toEqual(['card']);
    const ctx = { registry, presets: [], component: { category: 'modules', rootId: 'root', itemOf: lookup } };
    const card = compileNodeClasses({ id: 'card', styleRef: null, defaultStyle: false, item: true }, settings, ctx);
    expect(card.classes).toBe('group/item');
  });

  it('gives the item the item group when it compiles, and no other node', () => {
    const settings = settingsWith({ body: { style: { textColor: { base: 'black', itemHover: 'white' } } } });
    const ctx = { registry, presets: [], component: { category: 'modules', rootId: 'root', itemOf } };
    const node = (id: string, item = false) => ({ id, styleRef: null, defaultStyle: false, item });
    const classes = (id: string, item = false): string => {
      const result = compileNodeClasses(node(id, item), settings, ctx);
      return result.ok ? result.classes : '';
    };
    expect(classes('card', true)).toBe('group/item');
    expect(classes('body')).toBe('text-black group-hover/item:text-white');
    expect(classes('root')).toBe('');
  });

  it('drops a styled node\'s own appearance in every state, and takes another preset\'s look while its container is hovered, as PHP does', () => {
    const presets: Record<string, StyleNode> = {
      dark: { style: { bgColor: { base: 'black', hover: 'neutral-800' }, textColor: 'white', paddingX: '6' } },
      light: { style: { bgColor: 'white', textColor: 'black', paddingX: '6' } },
    };
    const resolve = (uid: string): StyleNode | null => presets[uid] ?? null;
    const node: StyleNode = { ref: 'dark', stateRefs: { 'lg:itemHover': 'light' }, style: { bgColor: { itemHover: 'neutral-100' }, marginTop: '4' } };
    expect(compileNode(node, registry, resolve).split(' ')).toEqual([
      'text-white', 'bg-black', 'hover:bg-[var(--fl-neutral-800)]', 'px-6',
      'lg:group-hover/item:text-black', 'lg:group-hover/item:bg-white', 'lg:group-hover/item:hover:bg-white',
      'mt-4',
    ]);
    expect(compileNode({ stateRefs: { itemHover: 'light' } }, registry, resolve)).toBe('');
    expect(() => compileNode({ ref: 'dark', stateRefs: { hover: 'light' } }, registry, resolve)).toThrow();
  });

  it('canonicalizes stateRefs as PHP does: canonical key order, uids only', () => {
    const settings = canonicalize({ nodes: { button: { stateRefs: { 'lg:itemHover': 'uid-light', groupHover: 'uid-dark', md: '' } } } }, { registry, manifest: manifest('hero'), variant: 'default' });
    expect(Object.keys(settings.nodes.button?.stateRefs ?? {})).toEqual(['groupHover', 'lg:itemHover']);
    expect(canonicalize({ nodes: { button: { stateRefs: { itemHover: '' } } } }, { registry, manifest: manifest('hero'), variant: 'default' }).nodes.button).toBeUndefined();
  });

  it('reads a hover style as a value of its state, and moves it with the state', () => {
    expect(holdsState({ stateRefs: { 'lg:itemHover': 'uid-light' } }, ITEM_HOVER, registry)).toBe(true);
    expect(holdsState({ stateRefs: { 'lg:itemHover': 'uid-light' } }, 'groupHover', registry)).toBe(false);
    const draft = { nodes: { button: { stateRefs: { 'lg:itemHover': 'uid-light' } } }, toggles: {}, options: {}, refs: {}, samples: {} };
    moveState('button', 'itemHover', 'groupHover').apply(draft as never, { registry } as never);
    expect(draft.nodes.button.stateRefs).toEqual({ 'lg:groupHover': 'uid-light' });
    moveState('button', 'groupHover', 'hover').apply(draft as never, { registry } as never);
    expect(draft.nodes.button).toEqual({});
  });

  it('forces hover on the selection\'s item while The item is the edit state', () => {
    expect(forceTarget('itemHover', 'body', 'root', itemOf).nodeId).toBe('card');
    expect(forceTarget('itemHover', 'heading', 'root', itemOf).nodeId).toBe('heading');
    expect(forceTarget('itemHover', null, 'root', itemOf).nodeId).toBeNull();
    // Another item hovered forces the item itself: the frame marks every copy but the one it points at.
    expect(forceTarget('siblingHover', 'card', 'root', itemOf)).toEqual({ nodeId: 'card', kind: 'siblingHover' });
  });

  it('offers The item inside an item, or on a node that holds item hover values', () => {
    const display = completeDisplay(undefined);
    const ctx = (inItem: boolean, settings?: ChoiceContext['settings']): ChoiceContext => ({
      registry,
      display,
      category: 'modules',
      rootId: 'root',
      node: { id: 'body' },
      settings,
      inItem,
    });
    expect(offersState(ITEM_HOVER, ctx(true))).toBe(true);
    expect(offersState(ITEM_HOVER, ctx(false))).toBe(false);
    expect(offersState(ITEM_HOVER, ctx(false, { style: { textColor: { itemHover: 'white' } } }))).toBe(true);
  });

  it('takes the item focus as the item hover\'s keyboard twin: the item\'s group, its focus inside forced, the same offer', () => {
    const focused = settingsWith({ body: { style: { opacity: { itemFocus: '60' } } } });
    const display = completeDisplay(undefined);
    const ctx = (inItem: boolean): ChoiceContext => ({ registry, display, category: 'modules', rootId: 'root', node: { id: 'body' }, settings: undefined, inItem });
    expect(registry.states.find((st) => st.key === ITEM_FOCUS)).toEqual({ key: 'itemFocus', prefix: 'group-fl-focus-visible-within/item:', label: 'Item focus' });
    expect(usesItemState(focused, 'card', itemOf, registry)).toBe(true);
    expect(groupedItems(nodes, focused, itemOf, registry)).toEqual(['card']);
    expect(forceTarget(ITEM_FOCUS, 'body', 'root', itemOf)).toEqual({ nodeId: 'card', kind: 'focusWithin' });
    expect(forceTarget(ITEM_FOCUS, 'heading', 'root', itemOf)).toEqual({ nodeId: 'heading', kind: 'focusWithin' });
    // Focus inside is the selected box's own: the preview forces focus-within on it.
    expect(forceTarget('focusInside', 'body', 'root', itemOf)).toEqual({ nodeId: 'body', kind: 'focusWithin' });
    expect([offersState(ITEM_FOCUS, ctx(true)), offersState(ITEM_FOCUS, ctx(false))]).toEqual([true, false]);
  });
});
