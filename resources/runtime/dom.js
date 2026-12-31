// State lives on the document under a Symbol.for key rather than in module scope, so two copies of the
// runtime evaluated in one document (the site bundle and a separately published copy) share it and never
// attach the delegated handlers twice.
const STATE_KEY = Symbol.for('fields-library.runtime.state');

/**
 * @typedef {Document | Element | DocumentFragment} Root
 */

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Returns the Document that owns root (root itself for a Document).
 * @param {Root} root
 * @returns {Document}
 */
export function docOf(root) {
  return /** @type {Document} */ (root.nodeType === 9 ? root : root.ownerDocument);
}

/**
 * @pre create returns a fresh value of the state shape stored under name.
 * @post Returns the value stored on doc under name, creating it with create() on first use.
 * @template T
 * @param {Document} doc
 * @param {string} name
 * @param {() => T} create
 * @returns {T}
 */
export function docState(doc, name, create) {
  const holder = /** @type {Record<symbol, Map<string, unknown> | undefined>} */ (/** @type {unknown} */ (doc));
  const all = holder[STATE_KEY] ??= new Map();
  if (!all.has(name)) {
    all.set(name, create());
  }
  return /** @type {T} */ (all.get(name));
}

/**
 * @pre none.
 * @post Returns the value stored on doc under name, or undefined without creating it.
 * @template T
 * @param {Document} doc
 * @param {string} name
 * @returns {T | undefined}
 */
export function peekState(doc, name) {
  const holder = /** @type {Record<symbol, Map<string, unknown> | undefined>} */ (/** @type {unknown} */ (doc));
  return /** @type {T | undefined} */ (holder[STATE_KEY]?.get(name));
}

/**
 * @pre bind attaches listeners to doc or its window and is safe to run exactly once per document.
 * @post bind(doc) has run exactly once for this doc and name, across every call and runtime copy.
 * @param {Document} doc
 * @param {string} name
 * @param {(doc: Document) => void} bind
 * @returns {void}
 */
export function bindOnce(doc, name, bind) {
  const bound = docState(doc, 'bound', () => /** @type {Set<string>} */ (new Set()));
  if (bound.has(name)) {
    return;
  }
  bound.add(name);
  bind(doc);
}

/**
 * @pre selector is a valid CSS selector.
 * @post Returns root itself when it is an Element matching selector, followed by every matching descendant,
 *       in document order.
 * @param {Root} root
 * @param {string} selector
 * @returns {Element[]}
 */
export function queryAll(root, selector) {
  const found = Array.from(root.querySelectorAll(selector));
  if (root.nodeType === 1 && /** @type {Element} */ (root).matches(selector)) {
    found.unshift(/** @type {Element} */ (root));
  }
  return found;
}

/**
 * @pre none.
 * @post Returns target when it is an Element, its parent element when it is another node, and null otherwise.
 * @param {EventTarget | null} target
 * @returns {Element | null}
 */
export function elementOf(target) {
  if (target === null || typeof target !== 'object' || !('nodeType' in target)) {
    return null;
  }
  const node = /** @type {Node} */ (target);
  return node.nodeType === 1 ? /** @type {Element} */ (node) : node.parentElement;
}

/**
 * @pre selector is a valid CSS selector.
 * @post Returns the closest ancestor-or-self of the event target matching selector, or null.
 * @param {EventTarget | null} target
 * @param {string} selector
 * @returns {Element | null}
 */
export function closestTo(target, selector) {
  return elementOf(target)?.closest(selector) ?? null;
}

/**
 * @pre none.
 * @post Returns true when related is a Node inside container (container included).
 * @param {Element} container
 * @param {EventTarget | null} related
 * @returns {boolean}
 */
export function holds(container, related) {
  return container.contains(elementOf(related));
}

/**
 * @pre none.
 * @post Returns the whitespace-separated tokens of value, without empty strings; [] for null.
 * @param {string | null | undefined} value
 * @returns {string[]}
 */
export function tokens(value) {
  return (value ?? '').split(/\s+/).filter(Boolean);
}

/**
 * @pre none.
 * @post Returns false only when the browser can tell el is not rendered (display none on it or an ancestor, as a
 *       per-breakpoint visibility gives a node): a tab trigger arrow keys skip, a carousel's hidden rotation control.
 * @param {Element} el
 * @returns {boolean}
 */
export function isRendered(el) {
  return el.checkVisibility?.() !== false;
}

/**
 * @pre el is an HTML or SVG element.
 * @post Returns el's inline style declaration.
 * @param {Element} el
 * @returns {CSSStyleDeclaration}
 */
export function inlineStyle(el) {
  return /** @type {HTMLElement} */ (el).style;
}

/**
 * @pre none.
 * @post Returns whether the visitor asks for reduced motion.
 * @param {Document} doc
 * @returns {boolean}
 */
export function reducedMotion(doc) {
  return doc.defaultView?.matchMedia?.('(prefers-reduced-motion: reduce)').matches === true;
}

/**
 * @pre control is a pause control element.
 * @post Sets control's aria-pressed to String(paused) and toggles data-fl-paused to paused.
 * @param {Element} control
 * @param {boolean} paused
 * @returns {void}
 */
export function setPaused(control, paused) {
  control.setAttribute('aria-pressed', String(paused));
  control.toggleAttribute('data-fl-paused', paused);
}
