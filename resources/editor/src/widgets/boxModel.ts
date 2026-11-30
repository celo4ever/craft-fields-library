/**
 * The box model (E35): the padding, margin or border width groups of a node read as one widget, from the registry
 * `boxModel {domain, slot}` of each group. Reading follows CSS: at a breakpoint the nearest set
 * breakpoint wins, and at the same breakpoint a side beats its axis, which beats all sides. Edits are
 * lists of `{group, value}` at the edited scope, which the panel turns into setStyle / clearStyle commands.
 */
import { scopeKey } from '../commands/factories';
import type { BoxModelSlot, Registry, StyleValue } from '../core/types';
import { styleMap } from './cascade';
import type { WidgetScope } from './types';

/** The placement of a padding, margin, border width or inset group (the radius domain has its own widget, CornerRadius). */
type SpacingSlot = Extract<BoxModelSlot, { readonly domain: 'padding' | 'margin' | 'border' | 'inset' }>;

/** A box-model slot: a side, an axis or all sides. */
export type BoxSlot = SpacingSlot['slot'];

/** A box-model domain: padding, margin, border width or inset (P15: where a positioned element sits). */
export type BoxDomainName = SpacingSlot['domain'];

/** The four sides, in CSS order (also the order a collapse takes its value from). */
export const SIDES = ['top', 'right', 'bottom', 'left'] as const;

export type Side = (typeof SIDES)[number];

/** The axis slot of each side, and the opposite side sharing it. */
export const AXIS_OF: Readonly<Record<Side, 'x' | 'y'>> = { top: 'y', bottom: 'y', left: 'x', right: 'x' };
export const PAIR_OF: Readonly<Record<Side, Side>> = { top: 'bottom', bottom: 'top', left: 'right', right: 'left' };

/** One domain of a node: its name and the group of each slot the node allows. */
export interface BoxDomain {
  readonly domain: BoxDomainName;
  readonly groups: Readonly<Partial<Record<BoxSlot, string>>>;
}

/** One change the widget asks for, at the edited scope: a value key, or null to clear it. */
export interface BoxModelEdit {
  readonly group: string;
  readonly value: string | null;
}

/** What a slot shows: the value in effect, the group and style key it comes from, and whether the scope set it on that slot's own group. */
export interface SlotState {
  readonly value: string | null;
  readonly group: string | null;
  readonly key: string | null;
  readonly own: boolean;
}

/** The domain read at one scope. */
export interface BoxState {
  readonly slots: Readonly<Partial<Record<BoxSlot, SlotState>>>;
  /** True when every side in effect comes from the all-sides group (or nothing is set). */
  readonly uniform: boolean;
  readonly hasValue: boolean;
}

const EMPTY: SlotState = Object.freeze({ value: null, group: null, key: null, own: false });

/**
 * @pre none.
 * @post Returns the padding, margin and border width domains among groups, in the order their first group appears, each
 *       with the group of every slot present; groups without registry `boxModel`, and the radius groups,
 *       are skipped.
 */
export function boxModelDomains(groups: ReadonlyArray<string>, registry: Registry): BoxDomain[] {
  const found = new Map<BoxDomainName, Partial<Record<BoxSlot, string>>>();
  for (const group of groups) {
    const box = registry.groups[group]?.boxModel ?? null;
    if (box === null || box.domain === 'radius') {
      continue;
    }
    const slots = found.get(box.domain) ?? {};
    slots[box.slot] ??= group;
    found.set(box.domain, slots);
  }
  return [...found].map(([domain, slots]) => ({ domain, groups: slots }));
}

/**
 * @pre none.
 * @post Returns true when group is a box-model group of the registry.
 */
export function isBoxModelGroup(group: string, registry: Registry): boolean {
  return (registry.groups[group]?.boxModel ?? null) !== null;
}

/**
 * @pre none.
 * @post Returns the style-map keys to read for scope, strongest first: for a state scope its state keys
 *       from the scope's breakpoint down to base, then the plain keys likewise; for a plain scope the plain
 *       keys from its breakpoint down.
 */
export function cascadeKeys(scope: WidgetScope, registry: Registry): string[] {
  const keys = registry.breakpoints.map((bp) => bp.key);
  const at = Math.max(keys.indexOf(scope.bp === '' ? 'base' : scope.bp), 0);
  const down = keys.slice(0, at + 1).reverse();
  const state = scope.state === null || scope.state === 'base' || scope.state === '' ? null : scope.state;
  const plain = down.map((bp) => scopeKey({ bp, state: null }));
  return state === null ? plain : [...down.map((bp) => scopeKey({ bp, state })), ...plain];
}

/**
 * @pre none.
 * @post Returns the groups that can set slot, strongest first: a side reads side, axis, all; an axis
 *       reads axis, all; all reads all. Groups the domain lacks are left out.
 */
function contenders(domain: BoxDomain, slot: BoxSlot): string[] {
  const order: BoxSlot[] = slot === 'all' ? ['all'] : slot === 'x' || slot === 'y' ? [slot, 'all'] : [slot, AXIS_OF[slot], 'all'];
  return order.map((name) => domain.groups[name]).filter((group): group is string => group !== undefined);
}

/**
 * @pre none.
 * @post Returns the slot's state at scope: the first contender group holding a value, walking the cascade
 *       keys strongest first and, at each key, the contenders strongest first. `own` is true when that
 *       value sits at the scope's own key on the slot's own group.
 */
export function slotState(domain: BoxDomain, slot: BoxSlot, style: Readonly<Record<string, StyleValue>> | null, scope: WidgetScope, registry: Registry): SlotState {
  const own = domain.groups[slot];
  if (own === undefined) {
    return EMPTY;
  }
  const at = scopeKey(scope);
  const groups = contenders(domain, slot);
  for (const key of cascadeKeys(scope, registry)) {
    for (const group of groups) {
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
 * @post Returns the domain read at scope: the state of every slot the domain has; uniform when each side
 *       slot (or, without sides, each axis slot) in effect comes from the all-sides group or is unset;
 *       hasValue when any slot shows a value.
 */
export function boxState(domain: BoxDomain, style: Readonly<Record<string, StyleValue>> | null, scope: WidgetScope, registry: Registry): BoxState {
  const slots: Partial<Record<BoxSlot, SlotState>> = {};
  for (const slot of Object.keys(domain.groups) as BoxSlot[]) {
    slots[slot] = slotState(domain, slot, style, scope, registry);
  }
  const edges = sideSlots(domain).length > 0 ? sideSlots(domain) : axisSlots(domain);
  const allGroup = domain.groups.all ?? null;
  const uniform = edges.every((slot) => {
    const state = slots[slot] ?? EMPTY;
    return state.value === null || state.group === allGroup;
  });
  const hasValue = Object.values(slots).some((state) => state.value !== null);
  return { slots, uniform, hasValue };
}

/**
 * @pre none.
 * @post Returns the sides the domain has, in CSS order.
 */
export function sideSlots(domain: BoxDomain): Side[] {
  return SIDES.filter((side) => domain.groups[side] !== undefined);
}

/**
 * @pre none.
 * @post Returns the axis slots the domain has (y, then x).
 */
export function axisSlots(domain: BoxDomain): Array<'x' | 'y'> {
  return (['y', 'x'] as const).filter((axis) => domain.groups[axis] !== undefined);
}

/**
 * @pre none.
 * @post Returns true when the domain can switch between all sides and separate sides: it has the
 *       all-sides group and all four side groups.
 */
export function canLink(domain: BoxDomain): boolean {
  return domain.groups.all !== undefined && SIDES.every((side) => domain.groups[side] !== undefined);
}

/**
 * @pre none.
 * @post Returns a comparable summary of the state: the all-sides value when uniform, else the side (or
 *       axis) values joined by `/`, `–` for unset; '' when nothing is set.
 */
export function boxSummary(domain: BoxDomain, state: BoxState): string {
  if (!state.hasValue) {
    return '';
  }
  if (state.uniform && domain.groups.all !== undefined) {
    return state.slots.all?.value ?? '–';
  }
  const edges = sideSlots(domain).length > 0 ? sideSlots(domain) : axisSlots(domain);
  return edges.map((slot) => state.slots[slot]?.value ?? '–').join('/');
}

/**
 * Separate sides ("unlink"): the all-sides value in effect is written to each side at the scope, and
 * the scope's own all-sides value is cleared.
 *
 * @pre canLink(domain).
 * @post Returns the edits; [] when no all-sides value is in effect.
 */
export function explodeEdits(domain: BoxDomain, state: BoxState): BoxModelEdit[] {
  const all = state.slots.all ?? EMPTY;
  const allGroup = domain.groups.all;
  if (all.value === null || allGroup === undefined) {
    return [];
  }
  const edits: BoxModelEdit[] = all.own ? [{ group: allGroup, value: null }] : [];
  for (const side of SIDES) {
    const group = domain.groups[side];
    if (group !== undefined) {
      edits.push({ group, value: all.value });
    }
  }
  return edits;
}

/**
 * Join the sides ("link"): the scope's own side and axis values are cleared and the all-sides group is
 * set to the first side value in effect, top → right → bottom → left.
 *
 * @pre canLink(domain).
 * @post Returns the edits; only groups holding an own value at the scope are cleared; no all-sides value is
 *       written when no side shows one.
 */
export function collapseEdits(domain: BoxDomain, state: BoxState, style: Readonly<Record<string, StyleValue>> | null, scope: WidgetScope): BoxModelEdit[] {
  const at = scopeKey(scope);
  const edits: BoxModelEdit[] = [];
  for (const slot of [...SIDES, 'y', 'x'] as BoxSlot[]) {
    const group = domain.groups[slot];
    const own = group === undefined ? undefined : styleMap(style?.[group])[at];
    if (group !== undefined && own !== undefined && own !== '') {
      edits.push({ group, value: null });
    }
  }
  const canonical = SIDES.map((side) => state.slots[side]?.value ?? null).find((value) => value !== null) ?? null;
  if (canonical !== null && domain.groups.all !== undefined) {
    edits.push({ group: domain.groups.all, value: canonical });
  }
  return edits;
}

/**
 * Set one side: when the scope's axis value also covers the opposite side and
 * that side has no own value, the opposite side first gets the axis value as its own; the scope's axis
 * value is then cleared, and the side is set (or cleared for null).
 *
 * @pre domain.groups[side] exists.
 * @post Returns the edits at the scope.
 */
export function sideEdits(domain: BoxDomain, side: Side, value: string | null, style: Readonly<Record<string, StyleValue>> | null, scope: WidgetScope): BoxModelEdit[] {
  const at = scopeKey(scope);
  const group = domain.groups[side];
  if (group === undefined) {
    return [];
  }
  const ownAt = (name: string | undefined): string | null => {
    if (name === undefined) {
      return null;
    }
    const found = styleMap(style?.[name])[at];
    return found === undefined || found === '' ? null : found;
  };
  const edits: BoxModelEdit[] = [];
  const axisGroup = domain.groups[AXIS_OF[side]];
  const pairGroup = domain.groups[PAIR_OF[side]];
  const axisValue = ownAt(axisGroup);
  if (axisGroup !== undefined && axisValue !== null && pairGroup !== undefined) {
    if (ownAt(pairGroup) === null) {
      edits.push({ group: pairGroup, value: axisValue });
    }
    edits.push({ group: axisGroup, value: null });
  }
  if (value !== null || ownAt(group) !== null) {
    edits.push({ group, value });
  }
  return edits;
}
