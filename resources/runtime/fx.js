import { bindOnce, closestTo, holds, queryAll } from './dom.js';

const TEXT_SWAP = '.fx-text-swap';
const LAYER = 'data-fl-fx-layer';
/** The element's height, which its hover effect's layers travel (the text-swap value's classes read it). */
const TRAVEL = '--fl-fx-travel';

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every .fx-text-swap element under root holds its two text-swap layers (built once).
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initTextSwaps(root) {
  for (const el of queryAll(root, TEXT_SWAP)) {
    buildLayers(el);
  }
}

/**
 * @pre none.
 * @post Binds, once per document, a delegated mouseover listener that measures how far a text swap's layers travel
 *       as the pointer enters it: the element's height, read on entry rather than at init, so one first laid out
 *       inside a hidden container (the closed mobile menu) travels its real height. The slide itself is its classes'.
 * @param {Document} doc
 * @returns {void}
 */
export function bindTextSwap(doc) {
  bindOnce(doc, 'fx.textSwap', () => {
    doc.addEventListener('mouseover', (event) => {
      const el = closestTo(event.target, TEXT_SWAP);
      if (el !== null && !holds(el, event.relatedTarget)) {
        /** @type {HTMLElement} */ (el).style.setProperty(TRAVEL, `${/** @type {HTMLElement} */ (el).offsetHeight}px`);
      }
    });
  });
}

/**
 * @pre none.
 * @post Returns whether el holds its out layer.
 * @param {Element} el
 * @returns {boolean}
 */
function hasLayers(el) {
  return [...el.children].some((child) => child.getAttribute(LAYER) === 'out');
}

/**
 * @pre el wears the fx-text-swap marker class.
 * @post el's content (except CP .fl-tag annotation chrome) sits in an out layer, followed by a copy of it, hidden from
 *       assistive technology, the in layer; their looks are the text-swap value's classes on el. A second call, or an
 *       element with no content, changes nothing.
 * @param {Element} el
 * @returns {void}
 */
function buildLayers(el) {
  if (hasLayers(el)) {
    return;
  }
  const content = Array.from(el.childNodes).filter(
    (node) => !(node.nodeType === 1 && /** @type {Element} */ (node).classList.contains('fl-tag')),
  );
  if (content.length === 0) {
    return;
  }
  const out = /** @type {Document} */ (el.ownerDocument).createElement('span');
  out.setAttribute(LAYER, 'out');
  for (const node of content) {
    out.appendChild(node);
  }
  el.appendChild(out);

  const inner = /** @type {HTMLElement} */ (out.cloneNode(true));
  inner.setAttribute(LAYER, 'in');
  inner.setAttribute('aria-hidden', 'true');
  el.appendChild(inner);
}
