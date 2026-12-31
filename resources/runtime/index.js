// Fields Library site runtime: the behaviour behind the data-fl-* hooks of HOOKS.md. Plain ES modules with no
// package imports, so the site bundle (Vite) and the CP preview frame load the same files.
import { bindAnimations, initAnimations } from './animation.js';
import { initCarousels, destroyCarousels } from './carousel.js';
import { bindCountdowns, destroyCountdowns, initCountdowns } from './countdown.js';
import { bindCursor } from './cursor.js';
import { bindCurrent, initCurrent } from './current-section.js';
import { docOf, queryAll } from './dom.js';
import { bindFaqs } from './faqs.js';
import { destroyHandOff, initHandOff } from './hand-off.js';
import { bindTextSwap, initTextSwaps } from './fx.js';
import { destroyInlineSubmits, initInlineSubmits } from './inline-submit.js';
import { bindMarquees, initMarquees } from './marquee.js';
import { destroyMotion, initMotion } from './motion.js';
import { bindNav, destroyNav, initNav } from './nav.js';
import { bindPace } from './pace.js';
import { bindPopups, destroyPopups, initPopups } from './popup.js';
import { bindPricing, initPricing } from './pricing.js';
import { bindProgress, initProgress } from './progress.js';
import { bindSmoothScroll } from './scroll.js';
import { destroySizes, initSizes } from './sizes.js';
import { bindSticky, destroySticky, initSticky } from './sticky.js';
import { bindTabs, destroyTabs, initTabs } from './tabs.js';
import { bindToc, initToc } from './toc.js';
import { bindVideos, destroyVideos, initVideos } from './video.js';

/**
 * @typedef {object} InitOptions
 * @property {import('./carousel.js').EmblaLike} [EmblaCarousel] Embla Carousel's constructor (embla-carousel); kept
 *           for the document, so a later call without it starts new carousels too. Carousels stay uninitialised until
 *           one call gives it.
 * @property {import('./carousel.js').AutoplayLike} [Autoplay] Embla's Autoplay plugin (embla-carousel-autoplay), for
 *           the carousels with autoPlay.
 * @property {boolean} [smoothScroll] false leaves a click on a link to the page's own anchor to the browser (default
 *           true), but for one followed from the open phone menu, which the nav still scrolls once the menu has closed.
 */

// A stylesheet the page links, which the browser applies once it has loaded.
const SHEET = 'link[rel~="stylesheet"][href]:not([rel~="alternate"]):not([href=""])';

/**
 * @pre doc is a document.
 * @post Returns null when doc's stylesheets have all settled: the document has loaded, or none of its stylesheet links
 *       for this medium (an empty media is every medium) is enabled and still without its sheet. Otherwise returns a
 *       promise kept once each such link has loaded or failed, or the window has loaded, whichever comes first, so a
 *       stylesheet that failed before this call never holds the page.
 * @param {Document} doc
 * @returns {Promise<void> | null}
 */
function sheetsSettled(doc) {
  const win = doc.defaultView;
  if (win === null || doc.readyState === 'complete') {
    return null;
  }
  const pending = /** @type {HTMLLinkElement[]} */ (queryAll(doc, SHEET)).filter(
    (link) => !link.disabled && link.sheet === null && (link.media === '' || win.matchMedia?.(link.media).matches !== false),
  );
  if (pending.length === 0) {
    return null;
  }
  return new Promise((done) => {
    let left = pending.length;
    const one = () => {
      left -= 1;
      if (left === 0) {
        done();
      }
    };
    for (const link of pending) {
      link.addEventListener('load', one, { once: true });
      link.addEventListener('error', one, { once: true });
    }
    win.addEventListener('load', () => done(), { once: true });
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one, whose markup follows HOOKS.md.
 * @post Once the page's stylesheets have settled (sheetsSettled()), at once when they have, as they nearly always have:
 *       a module may run before a stylesheet linked after it applies (WebKit), and a layer built or a box measured then
 *       takes its first style without it, so its transitions would play from that unstyled start once the sheet
 *       applies. Then the document's delegated handlers (nav dropdowns and toggles, FAQ accordion, tabs, pricing switches, marquee
 *       and countdown pause controls, video slots, text-swap, sticky elements' re-observing, tables of contents, popups,
 *       the cursor label, the menu's current links, the scroll indicator, the wheel's pace, smooth scroll unless
 *       options.smoothScroll is false) are bound exactly once; under root,
 *       scroll-behaviour navs are tracked, open dropdowns and toggles are synced, carousels are started and
 *       text-swap layers are built, each at most once, every tab group shows its active key with its ARIA
 *       wiring, every pricing switch shows with its pressed period's prices, every marquee moves only while its pause
 *       control shows unpressed, every video slot is set up, every
 *       inline submit is lined up with its field, every sticky element is marked while it sticks, every countdown
 *       counts down to its end, every table of contents and every menu the Brand marks the link to the section in view
 *       (a menu its link to the page itself), every scroll indicator shows the page's progress, every popup waits for
 *       its link, its address or its trigger, every element whose motion plays When in view waits for it, and every Section
 *       whose colours come from the Section before shows them until its top crosses the middle of the viewport, and
 *       every picture that covers a box taller than its sizes reckon has them raised to the width it is drawn at. Calling it
 *       again, on the document or on HTML inserted later, is safe.
 * @param {import('./dom.js').Root} [root]
 * @param {InitOptions} [options]
 * @returns {void}
 */
export function init(root = document, options = {}) {
  const settled = sheetsSettled(docOf(root));
  if (settled === null) {
    start(root, options);
  } else {
    void settled.then(() => start(root, options));
  }
}

/**
 * @pre as init()'s, the page's stylesheets settled.
 * @post As init()'s, at once.
 * @param {import('./dom.js').Root} root
 * @param {InitOptions} options
 * @returns {void}
 */
function start(root, options) {
  const doc = docOf(root);
  bindNav(doc);
  bindFaqs(doc);
  bindTabs(doc);
  bindPricing(doc);
  bindMarquees(doc);
  bindAnimations(doc);
  bindVideos(doc);
  bindTextSwap(doc);
  bindSticky(doc);
  bindCountdowns(doc);
  bindToc(doc);
  bindPopups(doc);
  bindCursor(doc);
  bindCurrent(doc);
  bindProgress(doc);
  bindPace(doc);
  if (options.smoothScroll !== false) {
    bindSmoothScroll(doc);
  }
  initNav(root);
  initCarousels(root, options.EmblaCarousel ? { EmblaCarousel: options.EmblaCarousel, Autoplay: options.Autoplay } : undefined);
  initTabs(root);
  initPricing(root);
  initMarquees(root);
  initAnimations(root);
  initVideos(root);
  initSizes(root);
  initTextSwaps(root);
  initInlineSubmits(root);
  initSticky(root);
  initCountdowns(root);
  initToc(root);
  initCurrent(root);
  initProgress(root);
  initPopups(root);
  initMotion(root);
  initHandOff(root);
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Tears down timers, observers and carousel instances started under root so markup can be safely replaced
 *       or removed; calling it again is safe, and init(root) can re-attach cleanly afterward.
 * @param {import('./dom.js').Root} [root]
 * @returns {void}
 */
export function destroy(root = document) {
  destroyCarousels(root);
  destroyCountdowns(root);
  destroyPopups(root);
  destroySticky(root);
  destroyVideos(root);
  destroyInlineSubmits(root);
  destroySizes(root);
  destroyMotion(root);
  destroyHandOff(root);
  destroyTabs(root);
  destroyNav(root);
}
