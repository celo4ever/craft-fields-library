/**
 * The Advanced box of each panel tab (P7, P9): a node's `extra` holds one class list, which the Base tab and
 * each edit state show in parts. A state shows the tokens that carry its variant, the variant of its registry
 * prefix, written without it (`md:hover:shadow-lg` shows as `md:shadow-lg` in Hover, and
 * `group-hover/fl:text-white` as `text-white` in The component), and the Base tab the tokens with no state
 * variant; editing one part keeps the others. Pure: it reads the registry only.
 */
import { splitTokens } from '../core/compile';
import { breakpointOfVariant, hasStateVariant, splitVariants, stateOfVariant, stateVariant } from '../core/extraConflicts';
import type { Registry } from '../core/types';

/**
 * @pre none.
 * @post Returns true when token carries the variant of a registry state (`hover:`, `md:hover:`,
 *       `group-hover/fl:`).
 */
export function hasState(token: string, registry: Registry): boolean {
  return splitVariants(token).variants.some((variant) => stateOfVariant(variant, registry) !== null);
}

/**
 * @pre none.
 * @post Returns the tokens of extra with no state variant, in order.
 */
export function baseTokens(extra: string, registry: Registry): string[] {
  return splitTokens(extra).filter((token) => !hasState(token, registry));
}

/**
 * @pre state is a registry state key.
 * @post Returns the tokens of extra that carry the state's variant, each without it, in order.
 */
export function extraTokensAt(extra: string, state: string, registry: Registry): string[] {
  const variant = stateVariant(state, registry);
  const found: string[] = [];
  if (variant === null) {
    return found;
  }
  for (const token of splitTokens(extra)) {
    const { variants, utility } = splitVariants(token);
    if (variants.includes(variant)) {
      found.push([...variants.filter((item) => item !== variant), utility].join(':'));
    }
  }
  return found;
}

/**
 * @pre state is null (Base) or a registry state key.
 * @post Returns how many classes the Advanced box of that tab shows: Base's tokens with no state variant
 *       (baseTokens), a state's tokens carrying its variant (extraTokensAt).
 */
export function tabTokenCount(extra: string, state: string | null, registry: Registry): number {
  return state === null ? baseTokens(extra, registry).length : extraTokensAt(extra, state, registry).length;
}

/**
 * @pre state is a registry state key.
 * @post Returns token with the state's variant added after its breakpoint variant (`md:shadow` →
 *       `md:hover:shadow`, `shadow` → `group-hover/fl:shadow`), unchanged when it carries the variant already
 *       or the registry has no such state.
 */
export function withState(token: string, state: string, registry: Registry): string {
  const variant = stateVariant(state, registry);
  const { variants, utility } = splitVariants(token);
  if (variant === null || variants.includes(variant)) {
    return token;
  }
  const bp = variants.findIndex((item) => breakpointOfVariant(item, registry) !== null);
  const next = [...variants];
  next.splice(bp + 1, 0, variant);
  return [...next, utility].join(':');
}

/**
 * @pre state is null (Base) or a registry state key; tokens are written as that tab shows them.
 * @post Returns the extra class list with the part of that tab replaced by tokens (a state's tokens given
 *       its variant) and every other token kept, in order: the Base part, then each state's.
 */
export function replaceTabTokens(extra: string, state: string | null, tokens: ReadonlyArray<string>, registry: Registry): string[] {
  const all = splitTokens(extra);
  if (state === null) {
    return [...tokens, ...all.filter((token) => hasState(token, registry))];
  }
  const others = all.filter((token) => !hasStateVariant(token, state, registry));
  return [...others, ...tokens.map((token) => withState(token, state, registry))];
}
