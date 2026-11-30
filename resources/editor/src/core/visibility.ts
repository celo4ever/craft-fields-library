/**
 * The visibility of a node (P8, docs/specs/P8-VISIBILITY.md): the `visibility` style group, a range group whose
 * value per breakpoint is `visible` or `hidden`, each breakpoint taking the value set at it or below it
 * (visible below base). Pure helpers over that value: which breakpoints it hides, the canonical value that
 * hides a given set of them, and the value with one breakpoint flipped, as the Visible on chips and the
 * tree's eye edit it. The canonical value is the one the normalizer keeps: only the keys where the value
 * changes, a lone base collapsed to a scalar, null when nothing is hidden.
 */
import { styleMap } from './styleValue';
import type { StyleValue } from './types';

/** The style group that shows or hides a node. */
export const VISIBILITY_GROUP = 'visibility';

/** The value keys of the visibility group. */
export const VISIBLE = 'visible';
export const HIDDEN = 'hidden';

/**
 * @pre breakpoints are the registry breakpoint keys in order, 'base' first.
 * @post Returns, per breakpoint in order, whether value hides the node there: the value set at that
 *       breakpoint or the nearest one below it is `hidden`; nothing set below means visible.
 */
export function hiddenFlags(value: StyleValue | null | undefined, breakpoints: ReadonlyArray<string>): boolean[] {
  const map = styleMap(value);
  let current = false;
  return breakpoints.map((bp) => {
    const own = Object.hasOwn(map, bp) ? map[bp] : undefined;
    if (own !== undefined) {
      current = own === HIDDEN;
    }
    return current;
  });
}

/**
 * @pre breakpoints as hiddenFlags(); flags has one entry per breakpoint.
 * @post Returns the canonical value that hides exactly the breakpoints whose flag is true: the keys where
 *       the flag changes (from visible below base), a lone base as a scalar, null when no flag is set.
 */
export function valueFromFlags(flags: ReadonlyArray<boolean>, breakpoints: ReadonlyArray<string>): StyleValue | null {
  const map: Record<string, string> = {};
  let previous = false;
  breakpoints.forEach((bp, index) => {
    const flag = flags[index] === true;
    if (flag !== previous) {
      map[bp] = flag ? HIDDEN : VISIBLE;
      previous = flag;
    }
  });
  const keys = Object.keys(map);
  if (keys.length === 0) {
    return null;
  }
  return keys.length === 1 && keys[0] === 'base' ? (map.base ?? null) : map;
}

/**
 * @pre breakpoints as hiddenFlags(); bp is one of them.
 * @post Returns the canonical value with bp alone flipped (hidden there when it was shown, shown when it was
 *       hidden), every other breakpoint keeping what value gives it.
 */
export function toggleAt(value: StyleValue | null | undefined, bp: string, breakpoints: ReadonlyArray<string>): StyleValue | null {
  const flags = hiddenFlags(value, breakpoints);
  const index = breakpoints.indexOf(bp);
  if (index >= 0) {
    flags[index] = !flags[index];
  }
  return valueFromFlags(flags, breakpoints);
}

/**
 * @pre breakpoints as hiddenFlags().
 * @post Returns whether value hides the node at bp (false for a breakpoint that is not listed).
 */
export function hiddenAt(value: StyleValue | null | undefined, bp: string, breakpoints: ReadonlyArray<string>): boolean {
  const index = breakpoints.indexOf(bp);
  return index >= 0 && hiddenFlags(value, breakpoints)[index] === true;
}

/**
 * @pre breakpoints as hiddenFlags(), not empty.
 * @post Returns whether value hides the node on every breakpoint (the renderer then leaves it out).
 */
export function hiddenEverywhere(value: StyleValue | null | undefined, breakpoints: ReadonlyArray<string>): boolean {
  return breakpoints.length > 0 && hiddenFlags(value, breakpoints).every((flag) => flag);
}
