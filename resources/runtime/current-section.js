// The link to the page or the Section in view (HOOKS.md §17, §27): a table of contents (toc.js) and a menu link the
// Brand's navigation hover draws as current (data-fl-current) both mark the link to the last Section whose top has
// reached their reading line. A menu link to the page itself is marked once. It writes aria-current and nothing else.
import { bindOnce, docOf, docState, isRendered, queryAll } from './dom.js';
import { fragmentTarget, pageFragment } from './scroll.js';

const CURRENT = '[data-fl-current]';
/** The room between the line a Section scrolls to and what sticks above it, in px. */
export const GAP = 8;
/** How far below its line a Section's top may be and still count as the one in view, as a share of the viewport, so a
 *  header that hides on scrolling down, which moves the line up, never marks the Section before the one followed. */
export const READING = 0.2;

/**
 * @pre doc is a document.
 * @post Returns the line a Section scrolls to below the header, in px from the viewport's top: the header's height while
 *       it shows (the root's scroll-padding-top, which nav.js keeps at that height even while the header hides on
 *       scrolling down, or its --fl-header-offset), plus GAP.
 * @param {Document} doc
 * @returns {number}
 */
export function headerLine(doc) {
  const root = doc.documentElement.style;
  return Math.max(Number.parseFloat(root.getPropertyValue('scroll-padding-top')) || 0, Number.parseFloat(root.getPropertyValue('--fl-header-offset')) || 0) + GAP;
}

/**
 * @pre links are links of doc, in the order of their Sections on the page; line is the line their Sections scroll to,
 *      in px from the viewport's top.
 * @post Returns the link to the last Section whose top has reached the reading line (line, plus READING of the
 *       viewport), null while the first is still below it. A link is to a Section when it names a fragment of this page
 *       (pageFragment()) that an element of doc carries; a Section that doesn't render at this width counts as never
 *       reached, and once the page is scrolled to its bottom the last Section that renders is current, though a short
 *       one's top never reaches the line.
 * @param {Document} doc
 * @param {Element[]} links
 * @param {number} line
 * @returns {Element | null}
 */
export function currentLink(doc, links, line) {
  const win = doc.defaultView;
  const at = line + (win?.innerHeight ?? 0) * READING;
  const bottom = win !== null && win.scrollY > 0 && Math.ceil(win.scrollY + win.innerHeight) >= doc.documentElement.scrollHeight;
  let current = null;
  for (const link of links) {
    const fragment = pageFragment(doc, link);
    const target = fragment === null ? null : fragmentTarget(doc, fragment);
    if (target !== null && isRendered(target) && (bottom || target.getBoundingClientRect().top <= at)) {
      current = link;
    }
  }
  return current;
}

/**
 * @pre links are elements; current is one of them, or null.
 * @post current carries aria-current="true", and no other link of links carries it.
 * @param {Element[]} links
 * @param {Element | null} current
 * @returns {void}
 */
export function markCurrent(links, current) {
  for (const link of links) {
    if (link === current) {
      link.setAttribute('aria-current', 'true');
    } else {
      link.removeAttribute('aria-current');
    }
  }
}

/**
 * @pre doc is a document.
 * @post Returns doc's menu links to its Sections, grouped by the nav that holds them (the root element for one in none),
 *       created empty once.
 * @param {Document} doc
 * @returns {Map<Element, Set<Element>>}
 */
function menusOf(doc) {
  return docState(doc, 'currentMenus', () => new Map());
}

/**
 * @pre doc is a document.
 * @post Once per document: a scroll, a resize or the page's load marks every menu's link to the Section in view again,
 *       once per frame.
 * @param {Document} doc
 * @returns {void}
 */
export function bindCurrent(doc) {
  bindOnce(doc, 'current', () => {
    const win = doc.defaultView;
    let queued = false;
    const schedule = () => {
      if (!queued && win !== null) {
        queued = true;
        win.requestAnimationFrame(() => {
          queued = false;
          markMenus(doc);
        });
      }
    };
    win?.addEventListener('scroll', schedule, { passive: true });
    win?.addEventListener('resize', schedule, { passive: true });
    win?.addEventListener('load', schedule);
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every [data-fl-current] link under root that links to this page itself (its origin and path, no fragment)
 *       carries aria-current="page", unless it carries aria-current already; every one that links to a fragment of this
 *       page is tracked with its nav's, and every tracked menu marks its link to the Section in view (currentLink()).
 *       A link to another page is left alone.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initCurrent(root) {
  const doc = docOf(root);
  const menus = menusOf(doc);
  for (const link of queryAll(root, CURRENT)) {
    if (pageFragment(doc, link) !== null) {
      const menu = link.closest('nav') ?? doc.documentElement;
      menus.set(menu, (menus.get(menu) ?? new Set()).add(link));
    } else if (isPage(doc, link) && !link.hasAttribute('aria-current')) {
      link.setAttribute('aria-current', 'page');
    }
  }
  markMenus(doc);
}

/**
 * @pre doc is a document.
 * @post Each tracked menu's link to the Section in view carries aria-current="true", and its others none; a link taken
 *       off the page (a preview's server render) is no longer tracked.
 * @param {Document} doc
 * @returns {void}
 */
function markMenus(doc) {
  const line = headerLine(doc);
  for (const [menu, set] of menusOf(doc)) {
    for (const link of set) {
      if (!link.isConnected) {
        set.delete(link);
      }
    }
    if (set.size === 0) {
      menusOf(doc).delete(menu);
      continue;
    }
    const links = [...set];
    markCurrent(links, currentLink(doc, links, line));
  }
}

/**
 * @pre link is an element.
 * @post Returns whether its href is this page itself: the same origin and path, and no fragment. Never throws.
 * @param {Document} doc
 * @param {Element} link
 * @returns {boolean}
 */
function isPage(doc, link) {
  const href = link.getAttribute('href');
  if (href === null) {
    return false;
  }
  try {
    const to = new URL(href, doc.baseURI);
    const page = new URL(doc.URL);
    return to.origin === page.origin && to.pathname === page.pathname && to.hash === '';
  } catch {
    return false;
  }
}
