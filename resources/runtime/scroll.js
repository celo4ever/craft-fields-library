import { bindOnce, closestTo, reducedMotion } from './dom.js';
import { glideTo } from './pace.js';

export { reducedMotion };

const LINK_GLIDE = '--fl-sys-link-glide';

/**
 * @pre none.
 * @post Binds, once per document, a delegated click handler: a click on a link to a fragment of the page (pageFragment())
 *       that names an element of doc is prevented and takes the page to that element (travel(), to where the browser's
 *       block start stops it: topOf()), then arrives there (arrive()), with no focus ring after a pointer's click;
 *       `#`, an empty or unknown fragment is left to the browser (N12),
 *       and so is a click that opens the link elsewhere (opensElsewhere()); a click another handler already prevented (a
 *       table of contents' link, a popup's) is left alone.
 * @param {Document} doc
 * @returns {void}
 */
export function bindSmoothScroll(doc) {
  bindOnce(doc, 'smoothScroll', () => {
    doc.addEventListener('click', (event) => {
      const anchor = event.defaultPrevented ? null : closestTo(event.target, 'a[href]');
      const fragment = anchor === null || opensElsewhere(event, anchor) ? null : pageFragment(doc, anchor);
      const target = fragment === null ? null : fragmentTarget(doc, fragment);
      if (target === null) {
        return;
      }
      event.preventDefault();
      travel(doc, () => topOf(doc, target), (behavior) => target.scrollIntoView({ behavior, block: 'start' }));
      arrive(doc, target, /** @type {string} */ (fragment), event.detail > 0);
    });
  });
}

/**
 * @pre none.
 * @post Returns href parsed relative to doc.baseURI when its origin and pathname (and search if matchSearch) match
 *       doc.URL, else null. Never throws.
 * @param {Document} doc
 * @param {string} href
 * @param {boolean} [matchSearch]
 * @returns {URL | null}
 */
export function samePageUrl(doc, href, matchSearch = false) {
  try {
    const link = new URL(href, doc.baseURI);
    const page = new URL(doc.URL);
    return link.origin === page.origin && link.pathname === page.pathname && (!matchSearch || link.search === page.search) ? link : null;
  } catch {
    return null;
  }
}

/**
 * @pre anchor carries an href.
 * @post Returns the fragment, '#' included, of a link to doc's own page: written as one (`#pricing`), or as an address that
 *       is the page's but for its fragment (`/#pricing` on the Home, as a site-wide header writes it to work from every
 *       page). Origin, path and query all count, as for the browser, which jumps within the page only then and loads
 *       the address otherwise. Returns null for any other link, an empty fragment of an address included. Never throws.
 * @param {Document} doc
 * @param {Element} anchor
 * @returns {string | null}
 */
export function pageFragment(doc, anchor) {
  const href = anchor.getAttribute('href') ?? '';
  if (href.startsWith('#')) {
    return href;
  }
  const hash = samePageUrl(doc, href, true)?.hash ?? '';
  return hash === '' ? null : hash;
}

/**
 * @pre event is a click on anchor.
 * @post Returns whether the click opens anchor (including bare #fragment links) in another tab or window, which the
 *       browser does: a button other than the main one, Alt, Ctrl, Meta or Shift held, or a target other than _self.
 * @param {MouseEvent} event
 * @param {Element} anchor
 * @returns {boolean}
 */
export function opensElsewhere(event, anchor) {
  const target = (anchor.getAttribute('target') ?? '').toLowerCase();
  return event.button !== 0 || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey || (target !== '' && target !== '_self');
}


/**
 * @pre top returns where the page should stand; native(behavior) scrolls it there as the browser does.
 * @post The page goes there for an in-page link: at once under reduced motion or with the Brand's link glide off
 *       (--fl-sys-link-glide 0 on the root), gliding at the Brand's scroll pace while one is in force (glideTo()), else
 *       in the browser's smooth scroll. A browser that refuses the instant behavior (a TypeError) takes it as auto.
 * @param {Document} doc
 * @param {() => number} top
 * @param {(behavior: ScrollBehavior) => void} native
 * @returns {void}
 */
export function travel(doc, top, native) {
  const win = doc.defaultView;
  const off = win !== null && win.getComputedStyle(doc.documentElement).getPropertyValue(LINK_GLIDE).trim() === '0';
  if (reducedMotion(doc) || off) {
    try {
      native('instant');
    } catch {
      native('auto');
    }
    return;
  }
  if (!glideTo(doc, top())) {
    native('smooth');
  }
}

/**
 * @pre target is an element of doc.
 * @post Returns the scroll position at which target stands where a scroll to its block start stops it: its top, less the
 *       root's scroll padding (the header's height, nav.js) and its own scroll margin.
 * @param {Document} doc
 * @param {HTMLElement} target
 * @returns {number}
 */
export function topOf(doc, target) {
  const win = doc.defaultView;
  if (win === null) {
    return 0;
  }
  const padding = Number.parseFloat(win.getComputedStyle(doc.documentElement).scrollPaddingTop) || 0;
  const margin = Number.parseFloat(win.getComputedStyle(target).scrollMarginTop) || 0;
  return target.getBoundingClientRect().top + win.scrollY - padding - margin;
}

/**
 * @pre target is the element href (a fragment) names, already scrolled to; pointer whether a pointer's click (a mouse,
 *      a pen, a finger) followed the link rather than the keyboard.
 * @post What the browser's own jump does, which a prevented click loses: the address takes the fragment (a new history
 *       entry), and the target takes the focus without scrolling again, a target that takes none made focusable by
 *       script only (tabindex -1), so the next Tab and a screen reader continue from it. After a pointer's click the
 *       focus draws no ring (focusVisible false), which WebKit would otherwise draw round the whole Section; from the
 *       keyboard the browser draws it, where the visitor now is.
 * @param {Document} doc
 * @param {HTMLElement} target
 * @param {string} href
 * @param {boolean} [pointer]
 * @returns {void}
 */
export function arrive(doc, target, href, pointer = false) {
  doc.defaultView?.history.pushState(null, '', href);
  if (target.tabIndex < 0 && !target.hasAttribute('tabindex')) {
    target.setAttribute('tabindex', '-1');
  }
  target.focus(pointer ? { preventScroll: true, focusVisible: false } : { preventScroll: true });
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
