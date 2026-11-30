import type { Registry, StyleValue, VisibleWhen, VisibleWhenCondition, VisibleWhenMatch } from './types';
import type { Settings } from '../types/settings';

/** What visibleWhen needs besides the rule and the settings. */
export interface VisibilityContext {
  readonly registry: Registry;
  /** The tree parent of a node in the edited variant, null at the root. */
  readonly parentOf: (nodeId: string) => string | null;
  /**
   * The computed display of a node as the preview renders it (`getComputedStyle().display`), or null when
   * unknown: a parent's containerDisplay the settings leave unset is read from it (P11), since a template
   * may make the parent a flex or grid container itself.
   */
  readonly renderedDisplay?: (nodeId: string) => string | null;
  /**
   * The containerDisplay a node's manifest declares its template always draws it with (`display`, P13), or null: a
   * node's own containerDisplay the settings leave unset is read from it, never from the render (P11).
   */
  readonly declaredDisplay?: (nodeId: string) => string | null;
}

/** A computed display => the containerDisplay value that renders it. */
const DISPLAY_VALUES: Readonly<Record<string, string>> = Object.freeze({
  block: 'block',
  'inline-block': 'inline-block',
  'inline-flex': 'inline',
  flex: 'flex',
  grid: 'grid',
  'inline-grid': 'grid',
  none: 'none',
});

/**
 * @pre none.
 * @post Returns the value key a style value has at breakpoint, mobile-first (§0.2.8): a scalar applies to
 *       every breakpoint; in a map, the nearest set breakpoint key at or below `breakpoint` in
 *       registry.breakpoints order, state keys ignored. The base tab (or an unknown breakpoint) reads base
 *       only. Null when nothing applies.
 */
export function cascadedValue(value: StyleValue | null | undefined, breakpoint: string, registry: Registry): string | null {
  if (value === null || value === undefined) {
    return null;
  }
  if (typeof value === 'string') {
    return value;
  }
  const keys = registry.breakpoints.map((bp) => bp.key);
  const at = keys.indexOf(breakpoint);
  for (let i = Math.max(at, 0); i >= 0; i--) {
    const key = keys[i];
    if (key !== undefined && Object.hasOwn(value, key)) {
      const found = value[key];
      if (found !== undefined && found !== '') {
        return found;
      }
    }
  }
  return null;
}

/**
 * @pre none.
 * @post Returns the cascaded value of group on node nodeId, or null when the node or group is unset.
 */
function groupValueAt(settings: Settings, nodeId: string | null, group: string, breakpoint: string, registry: Registry): string | null {
  if (nodeId === null || !Object.hasOwn(settings.nodes, nodeId)) {
    return null;
  }
  const style = settings.nodes[nodeId]?.style;
  if (style === undefined || !Object.hasOwn(style, group)) {
    return null;
  }
  return cascadedValue(style[group], breakpoint, registry);
}

/** A condition's value that matches a group holding any value but `none`, at any breakpoint or state (Registry::CONDITION_ANY). */
export const CONDITION_ANY = '*';

/**
 * @pre none.
 * @post Returns true when nodeId's own style holds group at some breakpoint or state with a value other than `none`.
 */
function holdsAny(settings: Settings, nodeId: string | null, group: string): boolean {
  const value = nodeId === null ? undefined : settings.nodes[nodeId]?.style?.[group];
  if (value === undefined || value === null) {
    return false;
  }
  return (typeof value === 'string' ? [value] : Object.values(value)).some((held) => held !== 'none');
}

/**
 * @pre none.
 * @post Returns true when every listed group of match has, on nodeId at breakpoint, one of its listed
 *       values (an unset one read from fallback, when it knows it); a `null` entry matches an unset group, and
 *       CONDITION_ANY a group that holds any value but `none` anywhere (holdsAny()).
 */
function matches(
  match: VisibleWhenMatch,
  settings: Settings,
  nodeId: string | null,
  breakpoint: string,
  registry: Registry,
  fallback: (group: string) => string | null = () => null,
): boolean {
  for (const [group, accepted] of Object.entries(match)) {
    if (accepted.includes(CONDITION_ANY) && holdsAny(settings, nodeId, group)) {
      continue;
    }
    const value = groupValueAt(settings, nodeId, group, breakpoint, registry) ?? fallback(group);
    if (!accepted.includes(value)) {
      return false;
    }
  }
  return true;
}

/**
 * @pre condition is a registry visibleWhen condition (P1 §1.4).
 * @post Returns its truth for nodeId at breakpoint.
 */
function evaluate(condition: VisibleWhenCondition, settings: Settings, nodeId: string, breakpoint: string, ctx: VisibilityContext): boolean {
  if ('self' in condition) {
    return matches(condition.self, settings, nodeId, breakpoint, ctx.registry, (group) => (group === 'containerDisplay' ? (ctx.declaredDisplay?.(nodeId) ?? null) : null));
  }
  if ('parent' in condition) {
    const parent = ctx.parentOf(nodeId);
    return matches(condition.parent, settings, parent, breakpoint, ctx.registry, (group) => {
      const rendered = parent === null || group !== 'containerDisplay' ? null : (ctx.renderedDisplay?.(parent) ?? null);
      return rendered === null ? null : (DISPLAY_VALUES[rendered] ?? null);
    });
  }
  if ('any' in condition) {
    return condition.any.some((inner) => evaluate(inner, settings, nodeId, breakpoint, ctx));
  }
  return condition.all.every((inner) => evaluate(inner, settings, nodeId, breakpoint, ctx));
}

/**
 * TS4: the registry `visibleWhen` rule of a group (P1 §1.4), evaluated at the active breakpoint tab with
 * the mobile-first cascade (P4 §0.2.8).
 *
 * @pre ctx.parentOf answers for the variant settings belong to.
 * @post Returns true for a null rule. Otherwise: `self` matches against nodeId's own style (a containerDisplay its
 *       settings leave unset read from ctx.declaredDisplay, P13), `parent` against its tree parent's (a root node
 *       has every group unset; a containerDisplay its settings leave unset is read from ctx.renderedDisplay, P11), `any`/`all` combine their conditions; each group value is
 *       read with cascadedValue at breakpoint.
 */
export function visibleWhen(rule: VisibleWhen, settings: Settings, nodeId: string, breakpoint: string, ctx: VisibilityContext): boolean {
  return rule === null ? true : evaluate(rule, settings, nodeId, breakpoint, ctx);
}

/**
 * @pre none.
 * @post Returns true when condition (recursively) tests `group` on the node itself (`self`).
 */
function testsSelf(condition: VisibleWhenCondition, group: string): boolean {
  if ('self' in condition) {
    return Object.hasOwn(condition.self, group);
  }
  if ('parent' in condition) {
    return false;
  }
  const inner = 'any' in condition ? condition.any : condition.all;
  return inner.some((item) => testsSelf(item, group));
}

/**
 * @pre none.
 * @post Returns, in registry.order, the groups whose visibleWhen tests `group` on the node itself, e.g.
 *       the containerDisplay dependents (flexDirection, gap, gridCols, …).
 */
export function selfDependents(registry: Registry, group: string): string[] {
  return registry.order.filter((name) => {
    const rule = Object.hasOwn(registry.groups, name) ? registry.groups[name]?.visibleWhen : null;
    return rule !== null && rule !== undefined && testsSelf(rule, group);
  });
}
