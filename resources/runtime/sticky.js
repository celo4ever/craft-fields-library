// Sticky elements (HOOKS.md §15, docs/specs/STICKY.md): an element its preset makes sticky carries data-fl-sticky
// (fl.attrs), and the runtime marks it data-fl-stuck while it sticks, which its Stuck look and its children's Inside a
// stuck element look style. It writes nothing else.
import { bindOnce, docOf, docState, peekState, queryAll } from './dom.js';

const HOOK = 'data-fl-sticky';
const STUCK = 'data-fl-stuck';
/** The event nav.js sends when the header's offset changes, which moves the line a sticky element sticks at. */
export const HEADER_OFFSET_EVENT = 'fl:header-offset';
/** How far the observed area reaches past the side an element does not stick to, so one below the fold counts as in. */
const FAR = '100000px';

/**
 * @typedef {object} StickyState
 * @property {Map<Element, IntersectionObserver | null>} observers Each sticky element's observer, for the line it sticks
 *           at now; null for one that does not stick at this width, kept so a resize observes it again.
 * @property {Map<Element, 'top' | 'bottom'>} cut The elements its line cuts now, by the edge they stick at.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's sticky state, created empty once.
 * @param {Document} doc
 * @returns {StickyState}
 */
function stateOf(doc) {
  return docState(doc, 'sticky', () => ({ observers: new Map(), cut: new Map() }));
}

/**
 * @pre doc is a document.
 * @post A resize of its window (debounced to at most once per animation frame), or a change of the header's offset,
 *       observes every sticky element again at its new line; a scroll marks again the elements their line cuts, which
 *       stay cut, so no observer reports it.
 * @param {Document} doc
 * @returns {void}
 */
export function bindSticky(doc) {
  bindOnce(doc, 'sticky', () => {
    const win = doc.defaultView;
    if (win === null) {
      return;
    }
    const again = () => {
      for (const el of [...stateOf(doc).observers.keys()]) {
        watch(doc, el);
      }
    };
    let queued = false;
    win.addEventListener('resize', () => {
      if (!queued) {
        queued = true;
        win.requestAnimationFrame(() => {
          queued = false;
          again();
        });
      }
    }, { passive: true });
    win.addEventListener('scroll', () => {
      for (const el of stateOf(doc).cut.keys()) {
        mark(doc, el);
      }
    }, { passive: true });
    doc.addEventListener(HEADER_OFFSET_EVENT, again);
  });
}

/**
 * @pre el carries the sticky hook.
 * @post el carries data-fl-stuck while its line cuts it and the page has scrolled away from where its own place is that
 *       line: past the top for one stuck to the top (a header at the top of the page sits at its line unscrolled), short
 *       of the end for one stuck to the bottom; not otherwise.
 * @param {Document} doc
 * @param {Element} el
 * @returns {void}
 */
function mark(doc, el) {
  const edge = stateOf(doc).cut.get(el);
  const win = doc.defaultView;
  const away =
    win === null ? false : edge === 'top' ? win.scrollY > 0 : edge === 'bottom' ? win.scrollY + win.innerHeight < doc.documentElement.scrollHeight - 1 : false;
  el.toggleAttribute(STUCK, away);
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every sticky element under root is observed once, and marked data-fl-stuck while it sticks.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initSticky(root) {
  const doc = docOf(root);
  const state = stateOf(doc);
  for (const el of queryAll(root, `[${HOOK}]`)) {
    if (!state.observers.has(el)) {
      watch(doc, el);
    }
  }
}

/**
 * @pre el carries the sticky hook.
 * @post el is observed at the line it sticks at now: its computed top (else bottom) taken 1 px inside the viewport, so
 *       it is marked data-fl-stuck while that line cuts it; an element not sticky at this width, or with no top or
 *       bottom, is unmarked and not observed; nothing happens without IntersectionObserver.
 * @param {Document} doc
 * @param {Element} el
 * @returns {void}
 */
function watch(doc, el) {
  const state = stateOf(doc);
  state.observers.get(el)?.disconnect();
  state.observers.delete(el);
  state.cut.delete(el);
  const win = doc.defaultView;
  const Observer = win?.IntersectionObserver;
  if (!win || typeof Observer !== 'function' || !el.isConnected) {
    return;
  }
  const style = win.getComputedStyle(el);
  const top = Number.parseFloat(style.top);
  const bottom = Number.parseFloat(style.bottom);
  const edge = style.position !== 'sticky' ? null : Number.isFinite(top) ? 'top' : Number.isFinite(bottom) ? 'bottom' : null;
  if (edge === null) {
    el.removeAttribute(STUCK);
    state.observers.set(el, null);
    return;
  }
  const cut = `${-(Math.ceil(edge === 'top' ? top : bottom) + 1)}px`;
  const observer = new Observer(
    (entries) => {
      const entry = entries.at(-1);
      if (entry === undefined) {
        return;
      }
      const box = entry.boundingClientRect;
      const area = entry.rootBounds;
      if (entry.intersectionRatio < 1 && area !== null && (edge === 'top' ? box.top < area.top : box.bottom > area.bottom)) {
        state.cut.set(el, edge);
      } else {
        state.cut.delete(el);
      }
      mark(doc, el);
    },
    { rootMargin: edge === 'top' ? `${cut} 0px ${FAR} 0px` : `${FAR} 0px ${cut} 0px`, threshold: [1] },
  );
  observer.observe(el);
  state.observers.set(el, observer);
}

/**
 * @pre none.
 * @post Disconnects and removes sticky observers for every [data-fl-sticky] element under root.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroySticky(root) {
  /** @type {StickyState | undefined} */
  const state = peekState(docOf(root), 'sticky');
  if (state === undefined) {
    return;
  }
  for (const el of queryAll(root, `[${HOOK}]`)) {
    const observer = state.observers.get(el);
    if (observer !== undefined) {
      observer?.disconnect();
      state.observers.delete(el);
    }
    state.cut.delete(el);
  }
}
