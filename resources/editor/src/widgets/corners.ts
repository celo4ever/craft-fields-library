/**
 * The radius domain (P7): borderRadius rounds every corner and the four corner groups override one each,
 * read and edited together as Figma's corner radius (one value, or one per corner). Reading follows CSS:
 * at the nearest set breakpoint a corner's own group beats the all-corners group. Edits are lists of
 * `{group, value}` at the edited scope, like the box model's.
 */
import type { BoxModelSlot, Registry, StyleValue } from '../core/types';
import { scopeKey } from '../commands/factories';
import type { BoxModelEdit } from './boxModel';
import { cascadeKeys } from './boxModel';
import { styleMap } from './cascade';
import type { WidgetScope } from './types';

/** The corners, clockwise from the top left (CSS order). */
export const CORNERS = ['tl', 'tr', 'br', 'bl'] as const;

export type Corner = (typeof CORNERS)[number];

/** A radius slot: all corners or one. */
export type CornerSlot = Extract<BoxModelSlot, { readonly domain: 'radius' }>['slot'];

/** The radius group of each slot a node allows. */
export type CornerGroups = Readonly<Partial<Record<CornerSlot, string>>>;

/** What a slot shows: the value in effect, the group and key it comes from, and whether the scope set it on the slot's own group. */
export interface CornerState {
  readonly value: string | null;
  readonly group: string | null;
  readonly key: string | null;
  readonly own: boolean;
}

const EMPTY: CornerState = Object.freeze({ value: null, group: null, key: null, own: false });

/**
 * @pre none.
 * @post Returns the radius group of every slot among groups (the first group of each slot).
 */
export function cornerGroups(groups: ReadonlyArray<string>, registry: Registry): CornerGroups {
  const found: Partial<Record<CornerSlot, string>> = {};
  for (const group of groups) {
    const box = registry.groups[group]?.boxModel ?? null;
    if (box !== null && box.domain === 'radius') {
      found[box.slot] ??= group;
    }
  }
  return found;
}

/**
 * @pre none.
 * @post Returns the slot's state at scope: the first of its own group and (for a corner) the all-corners
 *       group holding a value, walking the cascade keys strongest first. `own` is true when that value sits
 *       at the scope's own key on the slot's own group.
 */
export function cornerState(groups: CornerGroups, slot: CornerSlot, style: Readonly<Record<string, StyleValue>> | null, scope: WidgetScope, registry: Registry): CornerState {
  const own = groups[slot];
  if (own === undefined) {
    return EMPTY;
  }
  const contenders = [own, ...(slot !== 'all' && groups.all !== undefined ? [groups.all] : [])];
  const at = scopeKey(scope);
  for (const key of cascadeKeys(scope, registry)) {
    for (const group of contenders) {
      const value = styleMap(style?.[group])[key];
      if (value !== undefined && value !== '') {
        return { value, group, key, own: key === at && group === own };
      }
    }
  }
  return EMPTY;
}

/**
 * @pre none.
 * @post Returns true when every corner the node allows takes its value from the all-corners group (or
 *       none is set), so one value shows for all.
 */
export function cornersUniform(groups: CornerGroups, style: Readonly<Record<string, StyleValue>> | null, scope: WidgetScope, registry: Registry): boolean {
  return CORNERS.every((corner) => {
    const state = cornerState(groups, corner, style, scope, registry);
    return state.value === null || state.group === groups.all;
  });
}

/**
 * @pre none.
 * @post Returns the edits that split value (the all-corners value in effect, or null) into the corners:
 *       each corner group gets it and the all-corners group is cleared.
 */
export function splitCornerEdits(groups: CornerGroups, value: string | null): BoxModelEdit[] {
  const edits: BoxModelEdit[] = CORNERS.filter((corner) => groups[corner] !== undefined).map((corner) => ({ group: groups[corner]!, value }));
  if (groups.all !== undefined && value !== null) {
    edits.push({ group: groups.all, value: null });
  }
  return edits;
}

/**
 * @pre none.
 * @post Returns the edits that join the corners into one value: the all-corners group gets value and every
 *       corner group is cleared.
 */
export function joinCornerEdits(groups: CornerGroups, value: string | null): BoxModelEdit[] {
  const edits: BoxModelEdit[] = groups.all === undefined ? [] : [{ group: groups.all, value }];
  for (const corner of CORNERS) {
    const group = groups[corner];
    if (group !== undefined) {
      edits.push({ group, value: null });
    }
  }
  return edits;
}
