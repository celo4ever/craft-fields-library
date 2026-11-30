/**
 * The component hover (docs/specs/P9-COMPONENT-HOVER.md): a node's value under the state COMPONENT_HOVER applies
 * while the pointer is on its component, whose variant root then takes `registry.system.componentGroup`.
 * These rules mirror PHP: the state and the categories that may use it (`Registry::COMPONENT_HOVER`,
 * `Registry::COMPONENT_HOVER_CATEGORIES`), the values a style holds under a state (`Registry::stateValues()`),
 * whether a node uses a container state (`NodeClasses::usesState()`) and whether a component's settings use the
 * component hover (`NodeClasses::usesComponentHover()`).
 */
import type { Registry, StyleValue } from './types';
import type { NodeSettings, Settings } from '../types/settings';
import { splitTokens } from './compile';
import { hasStateVariant } from './extraConflicts';
import { COMPONENT_HOVER } from './states';

export { COMPONENT_HOVER } from './states';

/**
 * The component categories whose nodes may use the component hover (`Registry::COMPONENT_HOVER_CATEGORIES`):
 * a section holds modules, whose own component hover its group would take over, and a style preset is drawn
 * inside other components.
 */
export const COMPONENT_HOVER_CATEGORIES: ReadonlyArray<string> = Object.freeze(['modules', 'globals']);

/**
 * @pre none.
 * @post Returns whether a component of category may use the component hover.
 */
export function allowsComponentHover(category: string): boolean {
  return COMPONENT_HOVER_CATEGORIES.includes(category);
}

/**
 * The component categories whose nodes may use the style hover (`Registry::STYLE_HOVER_CATEGORIES`, P13): a button or
 * link style's elements below its root, whose hover is the button's.
 */
export const STYLE_HOVER_CATEGORIES: ReadonlyArray<string> = Object.freeze(['styles']);

/**
 * @pre none.
 * @post Returns whether a component of category may use the style hover.
 */
export function allowsStyleHover(category: string): boolean {
  return STYLE_HOVER_CATEGORIES.includes(category);
}

/**
 * @pre none.
 * @post Returns `<group>.<key>` for every value of style under state, alone or with a breakpoint (`hover`,
 *       `md:hover`), in style's order (`Registry::stateValues()`); [] for no style.
 */
export function stateValues(style: Readonly<Record<string, StyleValue>> | undefined, state: string): string[] {
  const found: string[] = [];
  for (const [group, value] of Object.entries(style ?? {})) {
    if (typeof value !== 'object' || value === null) {
      continue;
    }
    for (const key of Object.keys(value)) {
      if (key === state || key.endsWith(`:${state}`)) {
        found.push(`${group}.${key}`);
      }
    }
  }
  return found;
}

/**
 * @pre registry is the registry the node's settings were made with; state is a container state (CONTAINER_STATES).
 * @post Returns whether node takes a look under state (`NodeClasses::usesState()`): a style value under it, at any
 *       breakpoint; an extra token carrying the state's variant (an Advanced class); or a stateRefs key whose
 *       state (`Registry::stateOf()`, the part after the breakpoint) it is, since the compiler writes that
 *       preset's look under the state's prefix.
 */
export function usesState(node: NodeSettings, state: string, registry: Registry): boolean {
  return (
    stateValues(node.style, state).length > 0 ||
    splitTokens(node.extra ?? '').some((token) => hasStateVariant(token, state, registry)) ||
    Object.keys(node.stateRefs ?? {}).some((key) => (key.includes(':') ? key.slice(key.indexOf(':') + 1) : key) === state)
  );
}

/**
 * @pre registry is the registry the settings were made with.
 * @post Returns whether a node of settings uses the component hover (usesState()), in a component of category
 *       that may use it (`NodeClasses::usesComponentHover()`): the condition for the variant root's component group.
 */
export function usesComponentHover(settings: Settings, category: string, registry: Registry): boolean {
  if (!allowsComponentHover(category)) {
    return false;
  }
  return Object.values(settings.nodes).some((node) => usesState(node, COMPONENT_HOVER, registry));
}
