import { bindOnce, closestTo } from './dom.js';

const FRAGMENT_LINK = 'a[href^="#"]';

/**
 * @pre none.
 * @post Binds, once per document, a delegated click handler: a click on an `a[href^="#"]` whose fragment
 *       names an element of doc is prevented and scrolls that element to the top, smoothly unless the visitor asks for
 *       reduced motion, then arrives there (arrive()); `#`, an empty or unknown fragment is left to the browser (N12),
 *       and a click another handler already prevented (a table of contents' link, a popup's) is left alone.
 * @param {Document} doc
 * @returns {void}
 */
export function bindSmoothScroll(doc) {
  bindOnce(doc, 'smoothScroll', () => {
    doc.addEventListener('click', (event) => {
      const anchor = event.defaultPrevented ? null : closestTo(event.target, FRAGMENT_LINK);
      if (anchor === null) {
        return;
      }
      const target = fragmentTarget(doc, anchor.getAttribute('href') ?? '');
      if (target === null) {
        return;
      }
      event.preventDefault();
      target.scrollIntoView({ behavior: reducedMotion(doc) ? 'auto' : 'smooth', block: 'start' });
      arrive(doc, target, anchor.getAttribute('href') ?? '');
    });
  });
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
 * @pre target is the element href (a fragment) names, already scrolled to.
 * @post What the browser's own jump does, which a prevented click loses: the address takes the fragment (a new history
 *       entry), and the target takes the focus without scrolling again, a target that takes none made focusable by
 *       script only (tabindex -1), so the next Tab continues from it.
 * @param {Document} doc
 * @param {HTMLElement} target
 * @param {string} href
 * @returns {void}
 */
export function arrive(doc, target, href) {
  doc.defaultView?.history.pushState(null, '', href);
  if (target.tabIndex < 0 && !target.hasAttribute('tabindex')) {
    target.setAttribute('tabindex', '-1');
  }
  target.focus({ preventScroll: true });
}

/**
 * @pre href starts with '#'.
 * @post Returns the element of doc whose id is the fragment, else whose id is the percent-decoded fragment
 *       (the HTML "indicated element" lookup, so ids that are not valid CSS selectors still match), or null
 *       for an empty fragment or no such element. Never throws.
 * @param {Document} doc
 * @param {string} href
 * @returns {HTMLElement | null}
 */
export function fragmentTarget(doc, href) {
  const raw = href.slice(1);
  if (raw === '') {
    return null;
  }
  const direct = doc.getElementById(raw);
  if (direct !== null) {
    return direct;
  }
  let decoded;
  try {
    decoded = decodeURIComponent(raw);
  } catch {
    return null;
  }
  return decoded === raw ? null : doc.getElementById(decoded);
}
