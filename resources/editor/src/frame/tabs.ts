import { NODE_ATTR, nodeElements } from './hooks';
import { revealTab, showTab, shownTab } from '../../../runtime/tabs.js';

/**
 * The tabs of the preview (docs/specs/TABS.md): the tab a person opened in the frame stays open across the server
 * render that follows each edit, and selecting an element that only a closed panel holds opens that panel. The
 * groups and panels are the runtime's (resources/runtime/tabs.js), so imported tabs work the same.
 */

const GROUP = '[data-fl-tabs]';
const CLOSED_PANEL = '[data-fl-tab-panel][hidden]';

/**
 * @pre none.
 * @post Returns the key every tab group under doc shows, by the group's node id and its position among the
 *       groups of that node, in document order.
 */
export function shownTabs(doc: ParentNode): Map<string, string> {
  const shown = new Map<string, string>();
  for (const [place, group] of groupsByPlace(doc)) {
    const key = shownTab(group);
    if (key !== null) {
      shown.set(place, key);
    }
  }
  return shown;
}

/**
 * @pre shown came from shownTabs() on the markup this one replaced.
 * @post Each group under doc at a place shown names shows that key, when it still has it; the other groups
 *       keep their start key.
 */
export function restoreTabs(doc: ParentNode, shown: ReadonlyMap<string, string>): void {
  for (const [place, group] of groupsByPlace(doc)) {
    const key = shown.get(place);
    if (key !== undefined) {
      showTab(group, key);
    }
  }
}

/**
 * @pre none.
 * @post When every element of node nodeId lies in a closed panel, the panels around its first element are
 *       open; otherwise nothing changes, so an element the shown tab already holds keeps that tab.
 */
export function revealNode(doc: ParentNode, nodeId: string): void {
  const elements = nodeElements(doc, nodeId);
  const first = elements[0];
  if (first !== undefined && elements.every((el) => el.closest(CLOSED_PANEL) !== null)) {
    revealTab(first);
  }
}

/**
 * @pre none.
 * @post Returns the tab groups under doc keyed by `<node id>#<n>`, n counting the groups of that node from 0.
 */
function groupsByPlace(doc: ParentNode): Map<string, Element> {
  const groups = new Map<string, Element>();
  const seen = new Map<string, number>();
  for (const group of doc.querySelectorAll(GROUP)) {
    const node = group.getAttribute(NODE_ATTR) ?? '';
    const n = seen.get(node) ?? 0;
    seen.set(node, n + 1);
    groups.set(`${node}#${n}`, group);
  }
  return groups;
}
