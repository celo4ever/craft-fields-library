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
 * @post Binds, once per document, delegated mouseover and focusin listeners that measure how far a text swap's layers
 *       travel as the pointer or the focus enters it, the element's height: read on entry rather than at init, so one
 *       first laid out inside a hidden container (the closed mobile menu) travels its real height, and on focus too,
 *       so a keyboard rolls a padded button's whole label. The slide itself is its classes'.
 * @param {Document} doc
 * @returns {void}
 */
export function bindTextSwap(doc) {
  bindOnce(doc, 'fx.textSwap', () => {
    for (const type of ['mouseover', 'focusin']) {
      doc.addEventListener(type, (event) => {
        const el = closestTo(event.target, TEXT_SWAP);
        if (el !== null && !holds(el, /** @type {MouseEvent | FocusEvent} */ (event).relatedTarget)) {
          /** @type {HTMLElement} */ (el).style.setProperty(TRAVEL, `${/** @type {HTMLElement} */ (el).offsetHeight}px`);
        }
      });
    }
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
 *       assistive technology with duplicate id attributes removed, the in layer; their looks are the text-swap value's
 *       classes on el. A second call, or an element with no content, changes nothing.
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
  inner.removeAttribute('id');
  for (const dup of inner.querySelectorAll('[id]')) {
    dup.removeAttribute('id');
  }
  inner.setAttribute(LAYER, 'in');
  inner.setAttribute('aria-hidden', 'true');
  el.appendChild(inner);
}
