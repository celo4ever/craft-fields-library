import { splitTokens } from './compile';
import { classFor, lookupGroup, parseStyleKey } from './normalize';
import { registryPattern } from './pattern';
import { styleEntries } from './styleValue';
import type { Breakpoint, Registry, State, StyleNode, StyleValue } from './types';

/** An `extra` token that a structured group set on the node already covers. */
export interface ExtraConflict {
  readonly token: string;
  readonly group: string;
  /** The style-map key the token applies at: `base`, a breakpoint, a state or `<bp>:<state>`. */
  readonly key: string;
}

/**
 * @pre none.
 * @post Returns the token's variant segments and its utility, splitting on the colons outside `[…]` and
 *       `(…)`, e.g. `md:hover:[font-size:1px]` → `[['md','hover'], '[font-size:1px]']`.
 */
export function splitVariants(token: string): { readonly variants: string[]; readonly utility: string } {
  const parts: string[] = [];
  let depth = 0;
  let start = 0;
  for (let i = 0; i < token.length; i++) {
    const ch = token[i];
    if (ch === '[' || ch === '(') {
      depth++;
    } else if ((ch === ']' || ch === ')') && depth > 0) {
      depth--;
    } else if (ch === ':' && depth === 0) {
      parts.push(token.slice(start, i));
      start = i + 1;
    }
  }
  return { variants: parts, utility: token.slice(start) };
}

/**
 * @pre none.
 * @post Returns the variant segment of a class prefix (`hover:` → `hover`, `group-hover/fl:` →
 *       `group-hover/fl`, '' for the empty prefix of base).
 */
export function prefixVariant(prefix: string): string {
  return prefix.endsWith(':') ? prefix.slice(0, -1) : prefix;
}

/**
 * @pre none.
 * @post Returns the registry state whose prefix is the variant segment (`group-hover/fl` → the component
 *       hover), or null.
 */
export function stateOfVariant(variant: string, registry: Registry): State | null {
  return registry.states.find((st) => prefixVariant(st.prefix) === variant) ?? null;
}

/**
 * @pre none.
 * @post Returns the variant segment of state key's prefix (`groupHover` → `group-hover/fl`), or null when
 *       the registry has no such state.
 */
export function stateVariant(state: string, registry: Registry): string | null {
  const found = registry.states.find((st) => st.key === state);
  return found === undefined ? null : prefixVariant(found.prefix);
}

/**
 * @pre none.
 * @post Returns true when token carries the variant of state key's prefix (false for a key the registry
 *       lacks).
 */
export function hasStateVariant(token: string, state: string, registry: Registry): boolean {
  const variant = stateVariant(state, registry);
  return variant !== null && splitVariants(token).variants.includes(variant);
}

/**
 * @pre none.
 * @post Returns the non-base registry breakpoint whose prefix is the variant segment (`md`), or null.
 */
export function breakpointOfVariant(variant: string, registry: Registry): Breakpoint | null {
  return registry.breakpoints.find((bp) => bp.key !== 'base' && prefixVariant(bp.prefix) === variant) ?? null;
}

/**
 * @pre from and to are registry state keys.
 * @post Returns token with the variant of from's prefix replaced by to's (`md:hover:shadow` →
 *       `md:group-hover/fl:shadow`); token unchanged when it does not carry from's variant or the registry
 *       lacks either state.
 */
export function moveStateVariant(token: string, from: string, to: string, registry: Registry): string {
  const source = stateVariant(from, registry);
  const target = stateVariant(to, registry);
  const { variants, utility } = splitVariants(token);
  if (source === null || target === null || !variants.includes(source)) {
    return token;
  }
  return [...variants.map((variant) => (variant === source ? target : variant)), utility].join(':');
}

/**
 * @pre none.
 * @post Returns the style-map key a variant chain stands for, reading each variant through the registry
 *       prefixes (`base` for none, `md`, `hover`, `groupHover` for `group-hover/fl`, `md:hover`, in either
 *       order), or null when it holds anything else (e.g. `max-lg`, `group-hover`).
 */
function keyOfVariants(variants: ReadonlyArray<string>, registry: Registry): string | null {
  let bp: string | null = null;
  let state: string | null = null;
  for (const variant of variants) {
    const breakpoint: Breakpoint | null = bp === null ? breakpointOfVariant(variant, registry) : null;
    const found: State | null = breakpoint === null && state === null ? stateOfVariant(variant, registry) : null;
    if (breakpoint !== null) {
      bp = breakpoint.key;
    } else if (found !== null) {
      state = found.key;
    } else {
      return null;
    }
  }
  if (bp === null && state === null) {
    return 'base';
  }
  return bp !== null && state !== null ? `${bp}:${state}` : (bp ?? state);
}

/**
 * TS5: the `extra` tokens a structured group already covers (P4 §6.1, N15).
 *
 * @pre node.style is canonical for registry.
 * @post Returns one conflict per distinct token of tokens (in input order) that a group set on the node
 *       covers at the token's own key: either the token equals one of the tokens that group compiles to
 *       there (bundles included), or the group has a `match` pattern that matches the token's utility and
 *       the group holds a value at that key. A token whose variants are not a registry breakpoint and/or
 *       state, or that no set group covers, is not reported. The first group in registry.order wins.
 */
export function extraConflicts(tokens: string | ReadonlyArray<string>, node: StyleNode, registry: Registry): ExtraConflict[] {
  const list = typeof tokens === 'string' ? splitTokens(tokens) : tokens;
  const style = node.style ?? {};
  const set = registry.order.filter((group) => Object.hasOwn(style, group));
  const conflicts: ExtraConflict[] = [];
  const seen = new Set<string>();

  for (const token of list) {
    if (seen.has(token)) {
      continue;
    }
    seen.add(token);
    const { variants, utility } = splitVariants(token);
    const key = keyOfVariants(variants, registry);
    const bare = utility.replace(/^!|!$/g, '');

    for (const group of set) {
      const def = lookupGroup(registry, group);
      const value = style[group];
      if (def === null || value === undefined) {
        continue;
      }
      let hit = false;
      for (const [styleKey, valueKey] of styleEntries(value)) {
        const parsed = parseStyleKey(styleKey, registry);
        const cls = classFor(def, valueKey);
        if (parsed === null || cls === null) {
          continue;
        }
        const prefix = (parsed.breakpoint?.prefix ?? '') + (parsed.state?.prefix ?? '');
        if (splitTokens(cls).some((part) => prefix + part === token)) {
          conflicts.push({ token, group, key: styleKey });
          hit = true;
          break;
        }
        if (key !== null && styleKey === key && def.match !== null && registryPattern(def.match)?.test(bare) === true) {
          conflicts.push({ token, group, key });
          hit = true;
          break;
        }
      }
      if (hit) {
        break;
      }
    }
  }
  return conflicts;
}
