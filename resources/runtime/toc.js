// Tables of contents (HOOKS.md §17, docs/specs/TOC.md): a [data-fl-toc] navigation of links to the page's Sections marks
// aria-current="true" on the link to the Section in view, which its Current look styles, and scrolls a Section to just
// below the header, and below the index's own sticky bar, when one of its links is followed. It writes nothing else.
// Which link is current is current-section.js's, which the menu's links share.
import { currentLink, headerLine, markCurrent } from './current-section.js';
import { bindOnce, closestTo, docOf, docState, queryAll } from './dom.js';
import { arrive, fragmentTarget, travel } from './scroll.js';

const TOC = '[data-fl-toc]';
const LINK = '[data-fl-toc-link]';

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
        const top = target.getBoundingClientRect().top + win.scrollY - line(doc, toc);
        travel(doc, () => top, (behavior) => win.scrollTo({ top, behavior }));
        arrive(doc, target, link.getAttribute('href') ?? '', /** @type {MouseEvent} */ (event).detail > 0);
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
 * @post Returns the line its Sections scroll to, in px from the viewport's top: the header's (headerLine(), so a Section
 *       followed upwards, which brings a hidden header back, lands below it), plus the height of the sticky element
 *       holding the index while it is sticky.
 * @param {Document} doc
 * @param {Element} toc
 * @returns {number}
 */
function line(doc, toc) {
  const holder = toc.closest('[data-fl-sticky]');
  const sticks = holder !== null && doc.defaultView?.getComputedStyle(holder).position === 'sticky';
  return headerLine(doc) + (sticks && holder !== null ? holder.getBoundingClientRect().height : 0);
}

/**
 * @pre toc is an index of doc, its links in the order of their Sections on the page.
 * @post Its link to the Section in view at its line (currentLink()) carries aria-current="true", and no other link.
 * @param {Document} doc
 * @param {Element} toc
 * @returns {void}
 */
function mark(doc, toc) {
  const links = queryAll(toc, LINK);
  markCurrent(links, currentLink(doc, links, line(doc, toc)));
}
