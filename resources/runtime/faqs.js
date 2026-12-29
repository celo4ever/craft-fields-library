import { bindOnce, closestTo, docOf, queryAll } from './dom.js';

const TOGGLE = '[data-fl-faq-toggle]';
/** The mark of an open answer panel (HOOKS.md §2). */
const OPEN = 'data-fl-open';

/**
 * @pre none.
 * @post One delegated click handler drives every FAQ accordion of doc, present or inserted later.
 * @param {Document} doc
 * @returns {void}
 */
export function bindFaqs(doc) {
  bindOnce(doc, 'faqs', () => {
    doc.addEventListener('click', (event) => {
      const button = closestTo(event.target, TOGGLE);
      if (button !== null) {
        toggleFaq(doc, button);
      }
    });
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every FAQ panel under root whose toggle is closed carries inert so closed content is unreachable by focus, and
 *       any open panel has inert removed.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initFaqs(root) {
  const doc = docOf(root);
  for (const button of queryAll(root, TOGGLE)) {
    const id = button.getAttribute('aria-controls');
    const panel = id ? doc.getElementById(id) : null;
    if (panel !== null) {
      const open = button.getAttribute('aria-expanded') === 'true';
      panel.toggleAttribute('inert', !open);
    }
  }
}

/**
 * @pre button carries data-fl-faq-toggle, aria-expanded and aria-controls naming its panel's id in doc.
 * @post Flips the item: the button's aria-expanded, the panel's aria-hidden, its inert state and its open mark; how the
 *       panel opens and the icon turns are their presets' (Closed, Open). Does nothing when the panel is missing.
 * @param {Document} doc
 * @param {Element} button
 * @returns {void}
 */
function toggleFaq(doc, button) {
  const id = button.getAttribute('aria-controls');
  const panel = id ? doc.getElementById(id) : null;
  if (panel === null) {
    return;
  }
  const open = button.getAttribute('aria-expanded') !== 'true';
  button.setAttribute('aria-expanded', String(open));
  panel.setAttribute('aria-hidden', String(!open));
  panel.toggleAttribute(OPEN, open);
  panel.toggleAttribute('inert', !open);
}
