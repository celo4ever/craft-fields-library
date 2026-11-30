/**
 * Reading a group's style map at a scope: the scope's own value and the mobile-first cascaded value the
 * widget shows dimmed when the scope has none (E40, §0.2.8).
 */
import { scopeKey } from '../commands/factories';
import { classFor } from '../core/normalize';
import { styleMap } from '../core/styleValue';
import type { Registry, StyleValue } from '../core/types';
import type { InheritedValue, WidgetScope } from './types';

// The cascade reads a group's value through the one style-map reader, and offers it to the widgets.
export { styleMap };

/**
 * @pre none.
 * @post Returns the value key set exactly at scope (no cascade), or null.
 */
export function ownValue(value: StyleValue | null | undefined, scope: WidgetScope): string | null {
  const found = styleMap(value)[scopeKey(scope)];
  return found === undefined || found === '' ? null : found;
}

/**
 * @pre none.
 * @post Returns the style-map key of breakpoint bp with state (null for none), as scopeKey does.
 */
function keyOf(bp: string, state: string | null): string {
  return scopeKey({ bp, state });
}

/**
 * @pre registry lists the breakpoints in mobile-first order.
 * @post Returns the value the scope shows when it holds none of its own, with the key it comes from:
 *       - state scope: the nearest state value at or below the scope's breakpoint, else the nearest plain
 *         value at or below it (a state class outranks a plain one, so a plain value only shows through
 *         when no state value applies);
 *       - plain scope: the nearest plain value below the scope's breakpoint.
 *       Null when the scope has its own value or nothing applies.
 */
export function inheritedValue(value: StyleValue | null | undefined, scope: WidgetScope, registry: Registry): InheritedValue | null {
  const map = styleMap(value);
  if (ownValue(value, scope) !== null) {
    return null;
  }
  const keys = registry.breakpoints.map((bp) => bp.key);
  const at = Math.max(keys.indexOf(scope.bp === '' ? 'base' : scope.bp), 0);
  const walk = (state: string | null, from: number): InheritedValue | null => {
    for (let i = from; i >= 0; i--) {
      const bp = keys[i];
      if (bp === undefined) {
        continue;
      }
      const key = keyOf(bp, state);
      const found = map[key];
      if (found !== undefined && found !== '') {
        return { value: found, from: key };
      }
    }
    return null;
  };
  const state = scope.state === null || scope.state === 'base' || scope.state === '' ? null : scope.state;
  if (state !== null) {
    return walk(state, at - 1) ?? walk(null, at);
  }
  return walk(null, at - 1);
}

/**
 * @pre none.
 * @post Returns the value the scope shows: its own value, else the inherited one; null when neither.
 */
export function effectiveValue(value: StyleValue | null | undefined, scope: WidgetScope, registry: Registry): string | null {
  return ownValue(value, scope) ?? inheritedValue(value, scope, registry)?.value ?? null;
}

/**
 * @pre none.
 * @post Returns the display name of a style-map key: `Base` for base, the registry label of a breakpoint,
 *       and `<breakpoint> <state>` for a state key (`Base Hover`, `Tablet Hover`).
 */
export function scopeLabel(key: string, registry: Registry): string {
  const bpLabel = (bp: string): string => (bp === 'base' ? 'Base' : (registry.breakpoints.find((item) => item.key === bp)?.label ?? bp));
  const stateLabel = (state: string): string => registry.states.find((item) => item.key === state)?.label ?? state;
  if (key === 'base' || registry.breakpoints.some((bp) => bp.key === key)) {
    return bpLabel(key);
  }
  if (registry.states.some((st) => st.key === key)) {
    return `${bpLabel('base')} ${stateLabel(key)}`;
  }
  const colon = key.indexOf(':');
  return colon > 0 ? `${bpLabel(key.slice(0, colon))} ${stateLabel(key.slice(colon + 1))}` : key;
}

/**
 * @pre none.
 * @post Returns the dimmed caption of an inherited value: `inherited from <name>`.
 */
export function inheritedText(fromName: string): string {
  return `inherited from ${fromName}`;
}

/**
 * @pre none.
 * @post Returns the class string group's value compiles to at style-map key: every token of the value's
 *       registry class (or, for a custom value, of its filled template) prefixed with the key's breakpoint and
 *       state prefixes (`md:hover:text-…`, `md:w-[547px]`); null when the group, the value or the key is unknown.
 */
export function prefixedClass(group: string, key: string, valueKey: string, registry: Registry): string | null {
  const def = registry.groups[group];
  const cls = def === undefined ? null : classFor(def, valueKey);
  if (cls === null) {
    return null;
  }
  const colon = key.indexOf(':');
  const bpKey = colon > 0 ? key.slice(0, colon) : registry.breakpoints.some((bp) => bp.key === key) ? key : 'base';
  const stateKey = colon > 0 ? key.slice(colon + 1) : registry.states.some((st) => st.key === key) ? key : null;
  const bp = registry.breakpoints.find((item) => item.key === bpKey);
  const state = stateKey === null ? null : registry.states.find((item) => item.key === stateKey);
  if (bp === undefined || state === undefined) {
    return null;
  }
  const prefix = bp.prefix + (state?.prefix ?? '');
  return cls
    .split(/\s+/)
    .filter((token) => token !== '')
    .map((token) => prefix + token)
    .join(' ');
}
