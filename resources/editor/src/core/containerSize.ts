/**
 * The size container (docs/figma/J4B-LAYOUT.md §6): a node that sizes by the component's width (a cqw value,
 * Figma's Scale constraint) needs one, so the variant root then takes `registry.system.sizeContainer`. Only then:
 * size containment would collapse a root that shrinks to its content, and it holds the fixed descendants of a
 * nav overlay. These rules mirror PHP (`Registry::CONTAINER_SIZE_GROUPS`, `Registry::CONTAINER_UNIT` and
 * `NodeClasses::usesContainerSize()`).
 */
import type { Settings } from '../types/settings';

/** The groups whose values size by the component's width (`Registry::CONTAINER_SIZE_GROUPS`). */
export const CONTAINER_SIZE_GROUPS: ReadonlyArray<string> = Object.freeze(['textScale']);

/** A number in a container query unit, inside a class (`Registry::CONTAINER_UNIT`). */
export const CONTAINER_UNIT = /\d(?:cqw|cqh|cqi|cqb|cqmin|cqmax)\b/;

/**
 * @pre none.
 * @post Returns whether a node of settings sizes by the component's width: it sets a CONTAINER_SIZE_GROUPS group,
 *       or holds an extra token in a container query unit (an Advanced class); the condition for the variant
 *       root's size container (`NodeClasses::usesContainerSize()`).
 */
export function usesContainerSize(settings: Settings): boolean {
  return Object.values(settings.nodes).some(
    (node) => CONTAINER_SIZE_GROUPS.some((group) => Object.hasOwn(node.style ?? {}, group)) || CONTAINER_UNIT.test(node.extra ?? ''),
  );
}
