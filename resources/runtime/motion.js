// Motion (HOOKS.md §19, docs/specs/MOTION.md): an element whose preset plays its motion When in view, [data-fl-motion], is
// held at its first keyframe (resources/css/motion.css) until it first scrolls into view, when it carries
// data-fl-in-view and plays. The page carries data-fl-motion-ready once the runtime runs, so a page without it plays every
// motion on load; one the stylesheet started before the runtime ran, out of view, is taken back to its first keyframe. A
// staggered item (its preset's Stagger), or one that enters with the Brand's Reveal on scroll (its part Picture or
// Block), takes its place among the items of its list that come into view with it (--fl-motion-index), so the first of
// them starts at once wherever the list was scrolled to; the stylesheet's place in the whole list stays for a page
// without the runtime. It writes nothing else.
import { docOf, docState, queryAll } from './dom.js';

const MOTION = '[data-fl-motion]';
const IN_VIEW = 'data-fl-in-view';
const READY = 'data-fl-motion-ready';
const STAGGERED = '[class*="fl-motion-stagger-"], .fl-role-media, .fl-role-block';
const INDEX = '--fl-motion-index';

/**
 * @typedef {object} MotionState
 * @property {WeakSet<Element>} seen The elements set up, each once.
 * @property {WeakSet<Element>} reported The elements the observer has reported at least once.
 * @property {IntersectionObserver | null} observer The observer that marks an element in view, null without one.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's motion state, created once with an observer that marks each element it sees enter the viewport
 *       (a sixth of it showing, above the viewport's lowest tenth) in view and stops watching it, a staggered one (its
 *       Stagger, or the Brand's reveal part) with its index among its list's items entering in the same report, and rewinds the CSS animations of one its first
 *       report finds out of view; null as the observer where the browser has no IntersectionObserver.
 * @param {Document} doc
 * @returns {MotionState}
 */
function stateOf(doc) {
  return docState(doc, 'motion', () => {
    const win = doc.defaultView;
    /** @type {IntersectionObserver | null} */
    let observer = null;
    /** @type {WeakSet<Element>} */
    const reported = new WeakSet();
    if (win !== null && typeof win.IntersectionObserver === 'function') {
      observer = new win.IntersectionObserver((entries) => {
        // The staggered items of each list that come into view together, counted in the order they were watched: the
        // page's.
        /** @type {Map<Element | null, number>} */
        const batch = new Map();
        for (const entry of entries) {
          const first = !reported.has(entry.target);
          reported.add(entry.target);
          if (entry.isIntersecting) {
            if (entry.target.matches(STAGGERED)) {
              const list = entry.target.parentElement;
              const index = batch.get(list) ?? 0;
              batch.set(list, index + 1);
              /** @type {HTMLElement} */ (entry.target).style.setProperty(INDEX, String(index));
            }
            entry.target.setAttribute(IN_VIEW, '');
            observer?.unobserve(entry.target);
          } else if (first) {
            rewind(entry.target);
          }
        }
      }, { rootMargin: '0px 0px -10% 0px', threshold: 0.15 });
    }
    return { seen: new WeakSet(), reported, observer };
  });
}

/**
 * @pre el is an element that plays When in view, out of view.
 * @post Its own animations stand at their start, where the paused play state holds them: a deferred module may run after
 *       the stylesheet has played them through; a browser without getAnimations() leaves them as they are.
 * @param {Element} el
 * @returns {void}
 */
function rewind(el) {
  if (typeof el.getAnimations !== 'function') {
    return;
  }
  for (const animation of el.getAnimations()) {
    animation.currentTime = 0;
  }
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post The page carries data-fl-motion-ready; every element under root that plays When in view is watched once, and
 *       marked in view as it first scrolls into view; at once where the browser cannot watch. A root with none creates
 *       no observer.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initMotion(root) {
  const doc = docOf(root);
  doc.documentElement.setAttribute(READY, '');
  const els = queryAll(root, MOTION);
  if (els.length === 0) {
    return;
  }
  const state = stateOf(doc);
  for (const el of els) {
    if (state.seen.has(el)) {
      continue;
    }
    state.seen.add(el);
    if (state.observer === null) {
      el.setAttribute(IN_VIEW, '');
    } else {
      state.observer.observe(el);
    }
  }
}
