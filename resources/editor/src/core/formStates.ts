/**
 * The form states (docs/integrations/FORMS-PRESET-LOOK.md), mirroring PHP `Registry::CONTROL_STATES`,
 * `Registry::FIELD_STATES`, `ComponentDefinition::fieldOf()` and `NodeClasses::usesFieldState()`: a control's own
 * focus, error and disabled looks, each for the node profiles that draw such a control, and the field states of the
 * parts inside a form field (a node the manifest marks `field`), which then takes `registry.system.fieldGroup`.
 */
import { usesState } from './componentHover';
import { markLookup, type ItemLookup, type ItemNode } from './itemHover';
import { MEDIA_FOCUS } from './states';
import type { Registry } from './types';
import type { FlatNode } from '../types/manifest';
import type { Settings } from '../types/settings';

/**
 * A control's own states, each with the profiles whose nodes may use it (`Registry::CONTROL_STATES`): the form
 * states, a form option's look while its own control has the keyboard focus, a control's focus over an image, a
 * button's or a link's pressed look, and a carousel dot's current slide (docs/specs/CAROUSEL.md).
 */
export const CONTROL_STATES: Readonly<Record<string, ReadonlyArray<string>>> = Object.freeze({
  focus: Object.freeze(['form:control', 'button', 'link', 'tag:a', 'tag:button']),
  optionFocus: Object.freeze(['form:option']),
  mediaFocus: Object.freeze(['form:control', 'button', 'link', 'tag:a', 'tag:button']),
  invalid: Object.freeze(['form:control']),
  disabled: Object.freeze(['form:control', 'button', 'link', 'tag:a', 'tag:button']),
  pressed: Object.freeze(['button', 'link', 'tag:a', 'tag:button', 'carousel:viewport']),
  currentSlide: Object.freeze(['carousel:dot']),
});

/**
 * The elements that take a control state whatever their profile (`Registry::CONTROL_TAGS`): a button or a link drawn
 * with a span's or a div's groups (a tab, a pricing switch's button, a table of contents' link) is still focused and pressed,
 * and a dialog focused (a popup scrolls, and Firefox puts a scroller in the tab order).
 */
export const CONTROL_TAGS: Readonly<Record<string, ReadonlyArray<string>>> = Object.freeze({
  focus: Object.freeze(['a', 'button', 'dialog']),
  mediaFocus: Object.freeze(['a', 'button', 'dialog']),
  pressed: Object.freeze(['a', 'button']),
});

/**
 * @pre state is a key of CONTROL_STATES; focusable is the node's manifest `focusable`.
 * @post Returns whether a node of profile whose element is tag takes the control state (`Registry::takesControlState()`):
 *       by its profile, or for the focus and pressed looks by its element too, and for the focus looks (Focus, Focus
 *       over an image) by its manifest's declaring it focusable (a tab panel, a scroll area the keyboard reaches by its
 *       tabindex).
 */
export function takesControlState(state: string, profile: string, tag: string, focusable = false): boolean {
  return (CONTROL_STATES[state] ?? []).includes(profile) || (CONTROL_TAGS[state] ?? []).includes(tag) || ((state === 'focus' || state === MEDIA_FOCUS) && focusable);
}

/**
 * @pre nodes are one variant's flattened nodes.
 * @post Returns the ids of the nodes that take no focus themselves and hold one a visitor can focus (takesControlState
 *       focus): the boxes Focus inside, the hover's keyboard twin there (`Registry::FOCUS_INSIDE`), fits.
 */
export function focusHolders(nodes: ReadonlyArray<Pick<FlatNode, 'id' | 'parent' | 'profile' | 'tag' | 'focusable'>>): ReadonlySet<string> {
  const byId = new Map(nodes.map((node) => [node.id, node]));
  const takes = (node: Pick<FlatNode, 'profile' | 'tag' | 'focusable'>): boolean => takesControlState('focus', node.profile, node.tag, node.focusable === true);
  const holders = new Set<string>();
  for (const node of nodes.filter(takes)) {
    for (let at = node.parent; at !== null; at = byId.get(at)?.parent ?? null) {
      const holder = byId.get(at);
      if (holder !== undefined && !takes(holder)) {
        holders.add(at);
      }
    }
  }
  return holders;
}

/** The field states (`Registry::FIELD_STATES`): a part's look while a control of its field has the focus or is invalid. */
export const FIELD_STATES: ReadonlyArray<string> = Object.freeze(['fieldFocus', 'fieldInvalid']);

/**
 * @pre none.
 * @post Returns whether state is a form state: a control's own or a field state.
 */
export function isFormState(state: string): boolean {
  return CONTROL_STATES[state] !== undefined || FIELD_STATES.includes(state);
}

/**
 * @pre nodes are one variant's flattened nodes.
 * @post Returns the lookup of the form field a node is in (`ComponentDefinition::fieldOf()`): null for a node in none.
 */
export function fieldLookup(nodes: ReadonlyArray<ItemNode>): ItemLookup {
  return markLookup(nodes, 'field');
}

/**
 * @pre registry is the registry the settings were made with; fieldOf comes from fieldLookup() over the variant.
 * @post Returns whether a node of settings whose field is field uses a field state (`usesState()`;
 *       `NodeClasses::usesFieldState()`): the condition for field's field group.
 */
export function usesFieldState(settings: Settings, field: string, fieldOf: ItemLookup, registry: Registry): boolean {
  return Object.entries(settings.nodes).some(([id, node]) => fieldOf(id) === field && FIELD_STATES.some((state) => usesState(node, state, registry)));
}

/**
 * @pre as usesFieldState.
 * @post Returns the ids of the form fields of nodes that take the field group under settings, in nodes' order.
 */
export function groupedFields(nodes: ReadonlyArray<ItemNode>, settings: Settings, fieldOf: ItemLookup, registry: Registry): string[] {
  return nodes.filter((node) => node.field === true && usesFieldState(settings, node.id, fieldOf, registry)).map((node) => node.id);
}
