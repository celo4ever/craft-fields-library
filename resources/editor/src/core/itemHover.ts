/**
 * The item hover (docs/specs/P10-ITEM-HOVER.md): a node's value under the state ITEM_HOVER applies while the
 * pointer is on the item around it, a node the manifest marks `item` (a card of a list), which then takes
 * `registry.system.itemGroup`. These rules mirror PHP: `ComponentDefinition::itemOf()` and
 * `NodeClasses::usesItemState()`.
 */
import { usesState } from './componentHover';
import { ITEM_HOVER, ITEM_STATES } from './states';
import type { Registry } from './types';
import type { Settings } from '../types/settings';

export { ITEM_HOVER } from './states';

/** A node as itemOf reads it: its id, its parent's and whether it is an item (or a form field, for markLookup). */
export interface ItemNode {
  readonly id: string;
  readonly parent: string | null;
  readonly item?: boolean;
  readonly field?: boolean;
}

/** Returns the id of the item a node is in, or null. */
export type ItemLookup = (nodeId: string) => string | null;

/**
 * @pre nodes are one variant's flattened nodes.
 * @post Returns the lookup of the closest node strictly above a node that is an item (`ComponentDefinition::
 *       itemOf()`): null for a node in none, or unknown.
 */
export function itemLookup(nodes: ReadonlyArray<ItemNode>): ItemLookup {
  return markLookup(nodes, 'item');
}

/**
 * @pre nodes are one variant's flattened nodes.
 * @post Returns the lookup of the closest node strictly above a node that the manifest marks mark: an item
 *       (`ComponentDefinition::itemOf()`) or a form field (`ComponentDefinition::fieldOf()`); null for a node in
 *       none, or unknown.
 */
export function markLookup(nodes: ReadonlyArray<ItemNode>, mark: 'item' | 'field'): ItemLookup {
  const byId = new Map(nodes.map((node) => [node.id, node]));
  return (nodeId: string): string | null => {
    for (let at = byId.get(nodeId)?.parent ?? null; at !== null; at = byId.get(at)?.parent ?? null) {
      if (byId.get(at)?.[mark] === true) {
        return at;
      }
    }
    return null;
  };
}

/**
 * @pre registry is the registry the settings were made with; itemOf comes from itemLookup() over the variant.
 * @post Returns whether a node of settings whose item is item uses a state of its item, its hover or its even
 *       position (`ITEM_STATES`; `usesState()`: a style value, an Advanced class or a stateRefs preset;
 *       `NodeClasses::usesItemState()`): the condition for item's item group.
 */
export function usesItemState(settings: Settings, item: string, itemOf: ItemLookup, registry: Registry): boolean {
  return Object.entries(settings.nodes).some(([id, node]) => itemOf(id) === item && ITEM_STATES.some((state) => usesState(node, state, registry)));
}

/**
 * @pre as usesItemState.
 * @post Returns the ids of the items of nodes that take the item group under settings, in nodes' order.
 */
export function groupedItems(nodes: ReadonlyArray<ItemNode>, settings: Settings, itemOf: ItemLookup, registry: Registry): string[] {
  return nodes.filter((node) => node.item === true && usesItemState(settings, node.id, itemOf, registry)).map((node) => node.id);
}
