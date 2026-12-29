// The scroll indicator (HOOKS.md §25, docs/specs/MOTION-SYSTEM.md §7.2): the indicator the Brand's Scroll indicator
// draws after the header follows how far the page has scrolled. The runtime gives it that measure and the percentage's
// text, and scrolls the page from a press on it where the Brand lets it take the pointer; how it draws it is the Brand's.
import { bindOnce, docOf, docState, queryAll } from './dom.js';
import { jump } from './pace.js';

const INDICATOR = '[data-fl-scroll-progress]';
const PERCENT = '[data-fl-scroll-percent]';
const PROGRESS = '--fl-scroll-progress';
const DRAGGING = 'data-fl-dragging';

/**
 * @pre doc is a document.
 * @post Returns how many px doc can scroll beyond its viewport (0 when it cannot scroll).
 * @param {Document} doc
 * @returns {number}
 */
function roomOf(doc) {
  return Math.max(0, doc.documentElement.scrollHeight - (doc.defaultView?.innerHeight ?? 0));
}

/**
 * @pre doc is a document.
 * @post Returns how far the page has scrolled, from 0 at its top to 1 at its bottom: its scroll over the height it can
 *       scroll; 0 for a page that cannot scroll.
 * @param {Document} doc
 * @returns {number}
 */
export function scrollProgress(doc) {
  const win = doc.defaultView;
  const room = roomOf(doc);
  return win === null || room <= 0 ? 0 : Math.min(1, Math.max(0, win.scrollY / room));
}

/**
 * @pre doc is a document; share is between 0 and 1.
 * @post Returns the scroll position at which the page's progress is share, the inverse of scrollProgress(): share of the
 *       height it can scroll, 0 for a page that cannot.
 * @param {Document} doc
 * @param {number} share
 * @returns {number}
 */
export function scrollAt(doc, share) {
  return roomOf(doc) * share;
}

/**
 * @pre progress is between 0 and 1.
 * @post Returns it as the indicator's text, in whole percents of at least two digits: 00% to 100%.
 * @param {number} progress
 * @returns {string}
 */
export function percentText(progress) {
  return `${String(Math.round(progress * 100)).padStart(2, '0')}%`;
}

/**
 * @pre doc is a document.
 * @post Returns doc's indicators, created empty once.
 * @param {Document} doc
 * @returns {Set<HTMLElement>}
 */
function indicatorsOf(doc) {
  return docState(doc, 'progress', () => new Set());
}

/**
 * @pre doc is a document.
 * @post Once per document: a scroll, a resize or the page's load updates every indicator, once per frame.
 * @param {Document} doc
 * @returns {void}
 */
export function bindProgress(doc) {
  bindOnce(doc, 'progress', () => {
    const win = doc.defaultView;
    let queued = false;
    const schedule = () => {
      if (!queued && win !== null) {
        queued = true;
        win.requestAnimationFrame(() => {
          queued = false;
          paint(doc);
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
 * @post Every indicator under root is tracked, a press on it bound once (bindDrag()), and every tracked indicator shows
 *       the page's progress.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initProgress(root) {
  const doc = docOf(root);
  const indicators = indicatorsOf(doc);
  for (const indicator of queryAll(root, INDICATOR)) {
    if (!indicators.has(/** @type {HTMLElement} */ (indicator))) {
      indicators.add(/** @type {HTMLElement} */ (indicator));
      bindDrag(/** @type {HTMLElement} */ (indicator));
    }
  }
  paint(doc);
}

/**
 * @pre indicator is an indicator, not yet bound.
 * @post A primary press on it scrolls the page at once to the share of its height under the pointer, and while the press
 *       lasts (the pointer captured) each move follows it, the indicator marked data-fl-dragging until the press ends.
 *       It fires only where the Brand's CSS lets the indicator take the pointer: the side rail standing in for the
 *       browser's scrollbar (BrandMotionSystem::RAIL_SCROLLBAR); every other indicator lets the pointer through.
 * @param {HTMLElement} indicator
 * @returns {void}
 */
function bindDrag(indicator) {
  const doc = indicator.ownerDocument;
  const win = doc.defaultView;
  /** @param {PointerEvent} event */
  const follow = (event) => {
    const box = indicator.getBoundingClientRect();
    const share = box.height > 0 ? Math.min(1, Math.max(0, (event.clientY - box.top) / box.height)) : 0;
    if (win !== null) {
      jump(win, scrollAt(doc, share));
    }
  };
  indicator.addEventListener('pointerdown', (event) => {
    if (event.button !== 0) {
      return;
    }
    event.preventDefault();
    indicator.setPointerCapture?.(event.pointerId);
    indicator.setAttribute(DRAGGING, '');
    follow(event);
  });
  indicator.addEventListener('pointermove', (event) => {
    if (indicator.hasAttribute(DRAGGING)) {
      follow(event);
    }
  });
  for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
    indicator.addEventListener(type, () => indicator.removeAttribute(DRAGGING));
  }
}

/**
 * @pre doc is a document.
 * @post Every tracked indicator carries --fl-scroll-progress, the page's progress (scrollProgress()) to 4 decimals, and
 *       its percentage's text, when it has one, reads it (percentText()); one taken off the page is no longer tracked.
 * @param {Document} doc
 * @returns {void}
 */
function paint(doc) {
  const indicators = indicatorsOf(doc);
  if (indicators.size === 0) {
    return;
  }
  const progress = scrollProgress(doc);
  for (const indicator of indicators) {
    if (!indicator.isConnected) {
      indicators.delete(indicator);
      continue;
    }
    indicator.style.setProperty(PROGRESS, progress.toFixed(4));
    const text = indicator.querySelector(PERCENT);
    if (text !== null && text.textContent !== percentText(progress)) {
      text.textContent = percentText(progress);
    }
  }
}
