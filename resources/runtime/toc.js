// Tables of contents (HOOKS.md §17, docs/specs/TOC.md): a [data-fl-toc] navigation of links to the page's Sections marks
// aria-current="true" on the link to the Section in view, which its Current look styles, and scrolls a Section to just
// below the header, and below the index's own sticky bar, when one of its links is followed. It writes nothing else.
import { bindOnce, closestTo, docOf, docState, isRendered, queryAll } from './dom.js';
import { arrive, fragmentTarget, reducedMotion } from './scroll.js';

const TOC = '[data-fl-toc]';
const LINK = '[data-fl-toc-link]';
/** The room between the line a Section scrolls to and what sticks above it, in px. */
const GAP = 8;
/** How far below its line a Section's top may be and still count as the one in view, as a share of the viewport, so a
 *  header that hides on scrolling down, which moves the line up, never marks the Section before the one followed. */
const READING = 0.2;

/**
 * @pre doc is a document.
 * @post Returns doc's tables of contents, created empty once.
 * @param {Document} doc
 * @returns {Set<Element>}
 */
function tocsOf(doc) {
  return docState(doc, 'tocs', () => new Set());
}

/**
 * @pre doc is a document.
 * @post Once per document: a scroll, a resize or the page's load marks every index again, once per frame; a click on an
 *       index's link scrolls its Section to the index's line, handled at capture and prevented, so the page's general
 *       smooth scroll, which leaves a prevented click alone, does not also run, and the page's other click handlers (the
 *       nav closing its open dropdowns) still do.
 * @param {Document} doc
 * @returns {void}
 */
export function bindToc(doc) {
  bindOnce(doc, 'toc', () => {
    const win = doc.defaultView;
    let queued = false;
    const update = () => {
      queued = false;
      markAll(doc);
    };
    const schedule = () => {
      if (!queued && win !== null) {
        queued = true;
        win.requestAnimationFrame(update);
      }
    };
    win?.addEventListener('scroll', schedule, { passive: true });
    win?.addEventListener('resize', schedule, { passive: true });
    win?.addEventListener('load', schedule);
    doc.addEventListener(
      'click',
      (event) => {
        const link = closestTo(event.target, LINK);
        const toc = link?.closest(TOC) ?? null;
        const target = link === null ? null : fragmentTarget(doc, link.getAttribute('href') ?? '');
        if (link === null || toc === null || target === null || win === null) {
          return;
        }
        event.preventDefault();
        win.scrollTo({ top: target.getBoundingClientRect().top + win.scrollY - line(doc, toc), behavior: reducedMotion(doc) ? 'auto' : 'smooth' });
        arrive(doc, target, link.getAttribute('href') ?? '');
      },
      true,
    );
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every index under root is tracked, and every tracked index marks the link to the Section in view.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initToc(root) {
  const doc = docOf(root);
  const tocs = tocsOf(doc);
  for (const toc of queryAll(root, TOC)) {
    tocs.add(toc);
  }
  markAll(doc);
}

/**
 * @pre doc is a document.
 * @post Every tracked index on the page is marked (mark()); one taken off the page (a preview's server render) is no
 *       longer tracked.
 * @param {Document} doc
 * @returns {void}
 */
function markAll(doc) {
  const tocs = tocsOf(doc);
  for (const toc of tocs) {
    if (toc.isConnected) {
      mark(doc, toc);
    } else {
      tocs.delete(toc);
    }
  }
}

/**
 * @pre toc is an index of doc.
 * @post Returns the line its Sections scroll to, in px from the viewport's top: the header's height while it shows (the
 *       root's scroll-padding-top, which nav.js keeps at that height even while the header hides on scrolling down, so a
 *       Section followed upwards, which brings the header back, lands below it), plus the height of the sticky element
 *       holding the index while it is sticky, plus GAP.
 * @param {Document} doc
 * @param {Element} toc
 * @returns {number}
 */
function line(doc, toc) {
  const root = doc.documentElement.style;
  const header = Math.max(Number.parseFloat(root.getPropertyValue('scroll-padding-top')) || 0, Number.parseFloat(root.getPropertyValue('--fl-header-offset')) || 0);
  const holder = toc.closest('[data-fl-sticky]');
  const sticks = holder !== null && doc.defaultView?.getComputedStyle(holder).position === 'sticky';
  return header + (sticks && holder !== null ? holder.getBoundingClientRect().height : 0) + GAP;
}

/**
 * @pre toc is an index of doc, its links in the order of their Sections on the page.
 * @post Its link to the last Section whose top has reached the reading line (its line, plus READING of the viewport)
 *       carries aria-current="true", and no other link; none while the first Section is still below it. A Section that
 *       doesn't render at this width counts as never reached, and once the page is scrolled to its bottom the last
 *       Section that renders is current, though a short one's top never reaches the line.
 * @param {Document} doc
 * @param {Element} toc
 * @returns {void}
 */
function mark(doc, toc) {
  const win = doc.defaultView;
  const at = line(doc, toc) + (win?.innerHeight ?? 0) * READING;
  const bottom = win !== null && win.scrollY > 0 && Math.ceil(win.scrollY + win.innerHeight) >= doc.documentElement.scrollHeight;
  const links = queryAll(toc, LINK);
  let current = null;
  for (const link of links) {
    const target = fragmentTarget(doc, link.getAttribute('href') ?? '');
    if (target !== null && isRendered(target) && (bottom || target.getBoundingClientRect().top <= at)) {
      current = link;
    }
  }
  for (const link of links) {
    if (link === current) {
      link.setAttribute('aria-current', 'true');
    } else {
      link.removeAttribute('aria-current');
    }
  }
}
