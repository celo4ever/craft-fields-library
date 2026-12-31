// Colour from the Section before (HOOKS.md §22, docs/specs/MOTION.md): a Section that hands off, [data-fl-before] other
// than none, shows the colours of the Section before it while its top is below the middle of the viewport and its own
// once its top is above it; the runtime marks which (data-fl-hand="before" or "own") and the stylesheet times the
// change (resources/css/motion.css). Its first report gives every Section on screen its own colours, so nothing on
// screen changes as the page loads; without the runtime, or without an IntersectionObserver, no Section carries the mark
// and each shows its own colours. It writes nothing else.
import { docOf, docState, peekState, queryAll } from './dom.js';

const HANDS_OFF = '[data-fl-before]:not([data-fl-before="none"])';
const HAND = 'data-fl-hand';

// The observer's root reaches far above the viewport and ends at its middle, so a Section intersects it exactly while
// its top is above the middle, and a jump to an anchor that carries a whole Section past the viewport in one frame
// still reports it.
const ABOVE_THE_MIDDLE = '100000px 0px -50% 0px';

/**
 * @typedef {object} HandOffState
 * @property {WeakSet<Element>} seen The Sections set up, each once.
 * @property {WeakSet<Element>} reported The Sections the observer has reported at least once.
 * @property {IntersectionObserver | null} observer The observer that marks each Section, null without one.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's hand-off state, created once with an observer that marks each Section it reports own while its top
 *       is above the middle of the viewport and before otherwise, except on its first report, which marks own a Section
 *       whose top is above the bottom of the viewport; null as the observer where the browser has no
 *       IntersectionObserver.
 * @param {Document} doc
 * @returns {HandOffState}
 */
function stateOf(doc) {
  return docState(doc, 'handOff', () => {
    const win = doc.defaultView;
    /** @type {IntersectionObserver | null} */
    let observer = null;
    /** @type {WeakSet<Element>} */
    const reported = new WeakSet();
    if (win !== null && typeof win.IntersectionObserver === 'function') {
      observer = new win.IntersectionObserver((entries) => {
        for (const entry of entries) {
          const first = !reported.has(entry.target);
          reported.add(entry.target);
          const own = entry.isIntersecting || (first && entry.boundingClientRect.top < win.innerHeight);
          entry.target.setAttribute(HAND, own ? 'own' : 'before');
        }
      }, { rootMargin: ABOVE_THE_MIDDLE, threshold: 0 });
    }
    return { seen: new WeakSet(), reported, observer };
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every Section under root that hands off is watched once and marked as its top crosses the middle of the
 *       viewport; none is marked where the browser cannot watch. A root with none creates no observer.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initHandOff(root) {
  const els = queryAll(root, HANDS_OFF);
  const state = els.length === 0 ? null : stateOf(docOf(root));
  if (state === null || state.observer === null) {
    return;
  }
  for (const el of els) {
    if (!state.seen.has(el)) {
      state.seen.add(el);
      state.observer.observe(el);
    }
  }
}

/**
 * @pre none.
 * @post Unobserves every hand-off Section under root and clears its seen mark.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyHandOff(root) {
  /** @type {HandOffState | undefined} */
  const state = peekState(docOf(root), 'handOff');
  if (state === undefined) {
    return;
  }
  for (const el of queryAll(root, HANDS_OFF)) {
    state.observer?.unobserve(el);
    state.seen.delete(el);
  }
}
