/**
 * The box a motion played With the scroll would follow instead of the page (#369, docs/specs/MOTION.md): a view
 * timeline follows its element's nearest scroll container, and Overflow Hidden, Auto or Scroll each make a box one even
 * with nothing to scroll (CSS Overflow 3), where Clip does not; the motion then stands at one point of its travel.
 */
import { splitTokens } from '../core/compile';
import { cascadedValue } from '../core/visibleWhen';
import type { Registry } from '../core/types';
import type { FlatNode } from '../types/manifest';
import type { Settings } from '../types/settings';

/** The groups whose Hidden, Auto or Scroll make a box a scroll container. */
const OVERFLOW_GROUPS = ['overflow', 'overflowX', 'overflowY'] as const;

/** Those groups' values that do. */
const SCROLLING = new Set(['hidden', 'auto', 'scroll']);

/** A class of a node's own classes that does, at any width or state. */
const SCROLLING_CLASS = /^(?:[^:]+:)*overflow-(?:[xy]-)?(?:hidden|auto|scroll)$/;

/**
 * @pre nodes are the edited variant's, each with its parent; registry is the one the settings were made with.
 * @post Returns the id of the nearest box around nodeId, up to the variant's root, that is a scroll container at a
 *       breakpoint where nodeId plays a motion With the scroll: its Overflow, Overflow X or Overflow Y is Hidden, Auto
 *       or Scroll there, or one of its own classes sets one. Null when there is none, or nodeId plays no motion With
 *       the scroll. A box outside the component (the page's Section, a site's template) is not seen.
 */
export function scrollBoxAround(nodeId: string, nodes: ReadonlyArray<FlatNode>, settings: Settings | null, registry: Registry): string | null {
  if (settings === null) {
    return null;
  }
  const own = (id: string) => (Object.hasOwn(settings.nodes, id) ? settings.nodes[id] : undefined);
  const style = own(nodeId)?.style;
  const plays = registry.breakpoints.map((bp) => bp.key).filter((bp) => {
    const motion = cascadedValue(style?.motion, bp, registry);
    return motion !== null && motion !== 'none' && cascadedValue(style?.motionTrigger, bp, registry) === 'scroll';
  });
  if (plays.length === 0) {
    return null;
  }
  const parentOf = new Map(nodes.map((node) => [node.id, node.parent]));
  for (let id = parentOf.get(nodeId) ?? null; id !== null; id = parentOf.get(id) ?? null) {
    const box = own(id);
    const scrolls = plays.some((bp) => OVERFLOW_GROUPS.some((group) => SCROLLING.has(cascadedValue(box?.style?.[group], bp, registry) ?? '')));
    if (scrolls || splitTokens(box?.extra ?? '').some((token) => SCROLLING_CLASS.test(token))) {
      return id;
    }
  }
  return null;
}
