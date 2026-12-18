/**
 * The preview-mode editor hooks (P4-CONTRACTS §4.2) as the bridge reads them: node ids, static tokens,
 * component scope and server nodes. Pure DOM helpers, shared by the bridge, the overlay and the tests.
 */

export const NODE_ATTR = 'data-fl-node';
export const STATIC_ATTR = 'data-fl-static';
export const COMPONENT_ATTR = 'data-fl-component';
export const PRESET_ATTR = 'data-fl-preset';
export const SERVER_ATTR = 'data-fl-server';
export const PINNED_ATTR = 'data-fl-pinned';

/** The attribute that marks the bridge's own overlay host, so it is never treated as component markup. */
export const OVERLAY_ATTR = 'data-fl-editor-overlay';

/** A page drawn around the edited block (docs/specs/PAGE-TEMPLATES.md §4.4): the block (the stage, its slot), the page's
 *  other blocks on its preset (mirrors, by slot) and every other block (named by its component, preset and slot). */
export const STAGE_ATTR = 'data-fl-stage';
export const SLOT_ATTR = 'data-fl-slot';
export const MIRROR_ATTR = 'data-fl-mirror';
export const BLOCK_ATTR = 'data-fl-block';
export const BLOCK_COMPONENT_ATTR = 'data-fl-block-component';
export const BLOCK_PRESET_ATTR = 'data-fl-block-preset';
export const BLOCK_LABEL_ATTR = 'data-fl-block-label';

const NODE_SELECTOR = `[${NODE_ATTR}]`;
const COMPONENT_SELECTOR = `[${COMPONENT_ATTR}]`;
const WHITESPACE = /[\t\n\f\r ]+/;

/** Where a hooked element belongs: its component render and preset. */
export interface NodeScope {
  readonly component: string;
  readonly presetUid: string;
}

/**
 * @pre none.
 * @post Returns the distinct non-empty tokens of value, split on ASCII whitespace, in first-seen order.
 */
export function tokensOf(value: string | null | undefined): string[] {
  return value === null || value === undefined ? [] : [...new Set(value.split(WHITESPACE).filter((token) => token !== ''))];
}

/**
 * @pre none.
 * @post Returns value quoted for a CSS attribute selector (backslashes and double quotes escaped).
 */
function quoted(value: string): string {
  return `"${value.replace(/["\\]/g, '\\$&')}"`;
}

/**
 * @pre none.
 * @post Returns true when el belongs to the top-level component render: it is inside no component root,
 *       or its nearest component root has no component root above it (nested renders such as the
 *       testimonials card always mark their own roots, PV4).
 */
export function isTopLevel(el: Element): boolean {
  const root = el.closest(COMPONENT_SELECTOR);
  return root === null || root.parentElement?.closest(COMPONENT_SELECTOR) == null;
}

/**
 * @pre none.
 * @post Returns the top-level component roots under container: elements carrying data-fl-component with
 *       no such ancestor, in document order.
 */
export function topLevelRoots(container: ParentNode): Element[] {
  return [...container.querySelectorAll(COMPONENT_SELECTOR)].filter((el) => el.parentElement?.closest(COMPONENT_SELECTOR) == null);
}

/**
 * @pre none.
 * @post Returns every element of node nodeId in the top-level component, in document order.
 */
export function nodeElements(container: ParentNode, nodeId: string): Element[] {
  return [...container.querySelectorAll(`[${NODE_ATTR}=${quoted(nodeId)}]`)].filter(isTopLevel);
}

/**
 * @pre none.
 * @post Returns every hooked element of the top-level component, in document order.
 */
export function topLevelNodeElements(container: ParentNode): Element[] {
  return [...container.querySelectorAll(NODE_SELECTOR)].filter(isTopLevel);
}

/**
 * @pre none.
 * @post Returns the nearest hooked element at or above target (any scope), or null.
 */
export function hookedAncestor(target: EventTarget | null): Element | null {
  const el = elementOf(target);
  return el === null ? null : el.closest(NODE_SELECTOR);
}

/**
 * @pre none.
 * @post Returns the nearest hooked element at or above target that belongs to the top-level component, or
 *       null; hooked elements of a nested render are skipped up to the top-level node that holds them.
 */
export function topLevelHookedAncestor(target: EventTarget | null): Element | null {
  let el = hookedAncestor(target);
  while (el !== null && !isTopLevel(el)) {
    el = el.parentElement === null ? null : el.parentElement.closest(NODE_SELECTOR);
  }
  return el;
}

/**
 * @pre none.
 * @post Returns target when it is an element, its parent element for other nodes, else null.
 */
export function elementOf(target: EventTarget | null): Element | null {
  if (target === null || typeof target !== 'object' || !('nodeType' in target)) {
    return null;
  }
  const node = target as Node;
  return node.nodeType === 1 ? (node as Element) : node.parentElement;
}

/** A card's link as a whole (docs/specs/CARD-LINK.md): an empty link laid over its card's content. */
export const CARD_LINK_ATTR = 'data-fl-card-link';

/**
 * @pre doc is target's document; x and y are the pointer's place in its viewport.
 * @post Returns what the pointer picks there: target, or, where target is a card's link as a whole, the topmost
 *       element beneath that link at x, y, so a click or a hover on a linked card reaches its title or its picture;
 *       target itself when nothing lies beneath. The Layers list still selects the link.
 */
export function pickedAt(target: EventTarget | null, x: number, y: number, doc: Document): EventTarget | null {
  const link = elementOf(target)?.closest(`[${CARD_LINK_ATTR}]`) ?? null;
  if (link === null) {
    return target;
  }
  return doc.elementsFromPoint(x, y).find((el) => !link.contains(el)) ?? target;
}

/**
 * @pre el is a hooked element.
 * @post Returns el's scope: the component and preset of its nearest component root; for an element outside
 *       every root, those of the first top-level root of its document ('' when there is none).
 */
export function scopeOf(el: Element): NodeScope {
  const root = el.closest(COMPONENT_SELECTOR) ?? topLevelRoots(el.ownerDocument)[0] ?? null;
  return {
    component: root?.getAttribute(COMPONENT_ATTR) ?? '',
    presetUid: root?.getAttribute(PRESET_ATTR) ?? '',
  };
}

/**
 * @pre none.
 * @post Returns the stage of a page drawn around the edited block, or null for a document that holds the component alone.
 */
export function stageOf(doc: Document): Element | null {
  return doc.querySelector(`[${STAGE_ATTR}]`);
}

/** Another block of the page a click names: its component, preset, slot and their names ('Features · Path cards'). */
export interface BlockTarget {
  readonly component: string;
  readonly presetUid: string;
  readonly slot: string;
  readonly label: string;
}

/**
 * @pre none.
 * @post Returns the block of the page target is in when it lies nearer than every hooked element around target (a block
 *       outside the stage, or one inside a staged Section), else null.
 */
export function blockOf(target: EventTarget | null): BlockTarget | null {
  const el = elementOf(target);
  const block = el?.closest(`[${BLOCK_ATTR}]`) ?? null;
  const hooked = hookedAncestor(target);
  if (block === null || (hooked !== null && !hooked.contains(block))) {
    return null;
  }
  return {
    component: block.getAttribute(BLOCK_COMPONENT_ATTR) ?? '',
    presetUid: block.getAttribute(BLOCK_PRESET_ATTR) ?? '',
    slot: block.getAttribute(BLOCK_ATTR) ?? '',
    label: block.getAttribute(BLOCK_LABEL_ATTR) ?? '',
  };
}

/**
 * @pre none.
 * @post Returns true when el is the bridge overlay host.
 */
export function isOverlay(node: Node): boolean {
  return node.nodeType === 1 && (node as Element).hasAttribute(OVERLAY_ATTR);
}
