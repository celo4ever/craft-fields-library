// Optional selector-gated loader for the Fields Library site runtime.
// Loads each behaviour module via dynamic import() only when matching hooks exist under root,
// keeping sites that use a small subset of modules lighter while matching index.js semantics.
import { docOf, docState, queryAll } from './dom.js';

/**
 * @typedef {import('./dom.js').Root} Root
 * @typedef {import('./index.js').InitOptions} InitOptions
 * @typedef {(root: Root) => void} Destroyer
 */

/**
 * @pre doc is a document.
 * @post Returns the set of teardown callbacks registered by modules lazy.js loaded into doc.
 * @param {Document} doc
 * @returns {Set<Destroyer>}
 */
function loadedDestroyers(doc) {
  return docState(doc, 'lazy.destroyers', () => new Set());
}

/**
 * @pre root contains at least one matching element for selector (or always is true).
 * @post Returns true when any matching element exists under root.
 * @param {Root} root
 * @param {string} selector
 * @returns {boolean}
 */
function has(root, selector) {
  return queryAll(root, selector).length > 0;
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Loads and initializes only the runtime modules whose hooks exist under root, recording each
 *       module's teardown hook for destroy(root). Safe to call repeatedly.
 * @param {Root} [root]
 * @param {InitOptions} [options]
 * @returns {Promise<void>}
 */
export async function init(root = document, options = {}) {
  const doc = docOf(root);
  const destroyers = loadedDestroyers(doc);
  /** @type {Promise<void>[]} */
  const tasks = [];

  if (has(root, '[data-fl-nav], [data-fl-dropdown], [data-fl-toggle]')) {
    tasks.push(import('./nav.js').then((m) => {
      m.bindNav(doc);
      m.initNav(root);
      destroyers.add(m.destroyNav);
    }));
  }
  if (has(root, '[data-fl-faq-toggle]')) {
    tasks.push(import('./faqs.js').then((m) => {
      m.bindFaqs(doc);
    }));
  }
  if (has(root, '[data-fl-carousel]')) {
    tasks.push(import('./carousel.js').then((m) => {
      m.initCarousels(root, options.EmblaCarousel ? { EmblaCarousel: options.EmblaCarousel, Autoplay: options.Autoplay } : undefined);
      destroyers.add(m.destroyCarousels);
    }));
  }
  if (has(root, '[data-fl-tabs]')) {
    tasks.push(import('./tabs.js').then((m) => {
      m.bindTabs(doc);
      m.initTabs(root);
      destroyers.add(m.destroyTabs);
    }));
  }
  if (has(root, '[data-fl-pricing]')) {
    tasks.push(import('./pricing.js').then((m) => {
      m.bindPricing(doc);
      m.initPricing(root);
    }));
  }
  if (has(root, '[data-fl-marquee]')) {
    tasks.push(import('./marquee.js').then((m) => {
      m.bindMarquees(doc);
      m.initMarquees(root);
    }));
  }
  if (has(root, '[data-fl-animation]')) {
    tasks.push(import('./animation.js').then((m) => {
      m.bindAnimations(doc);
      m.initAnimations(root);
    }));
  }
  if (has(root, '[data-fl-video], [data-fl-video-play], [data-fl-video-pause]')) {
    tasks.push(import('./video.js').then((m) => {
      m.bindVideos(doc);
      m.initVideos(root);
      destroyers.add(m.destroyVideos);
    }));
  }
  if (has(root, 'img[data-fl-cover-ratio][sizes]')) {
    tasks.push(import('./sizes.js').then((m) => {
      m.initSizes(root);
      destroyers.add(m.destroySizes);
    }));
  }
  if (has(root, '.fx-text-swap')) {
    tasks.push(import('./fx.js').then((m) => {
      m.bindTextSwap(doc);
      m.initTextSwaps(root);
    }));
  }
  if (has(root, '[data-fl-form-inline]')) {
    tasks.push(import('./inline-submit.js').then((m) => {
      m.initInlineSubmits(root);
      destroyers.add(m.destroyInlineSubmits);
    }));
  }
  if (has(root, '[data-fl-sticky]')) {
    tasks.push(import('./sticky.js').then((m) => {
      m.bindSticky(doc);
      m.initSticky(root);
      destroyers.add(m.destroySticky);
    }));
  }
  if (has(root, '[data-fl-countdown]')) {
    tasks.push(import('./countdown.js').then((m) => {
      m.bindCountdowns(doc);
      m.initCountdowns(root);
      destroyers.add(m.destroyCountdowns);
    }));
  }
  if (has(root, '[data-fl-toc]')) {
    tasks.push(import('./toc.js').then((m) => {
      m.bindToc(doc);
      m.initToc(root);
    }));
  }
  if (has(root, '[data-fl-current]')) {
    tasks.push(import('./current-section.js').then((m) => {
      m.bindCurrent(doc);
      m.initCurrent(root);
    }));
  }
  if (has(root, '[data-fl-progress]')) {
    tasks.push(import('./progress.js').then((m) => {
      m.bindProgress(doc);
      m.initProgress(root);
    }));
  }
  if (has(root, 'dialog[data-fl-popup]')) {
    tasks.push(import('./popup.js').then((m) => {
      m.bindPopups(doc);
      m.initPopups(root);
      destroyers.add(m.destroyPopups);
    }));
  }
  if (has(root, '[data-fl-motion]')) {
    tasks.push(import('./motion.js').then((m) => {
      m.initMotion(root);
      destroyers.add(m.destroyMotion);
    }));
  } else {
    doc.documentElement.setAttribute('data-fl-motion-ready', '');
  }
  if (has(root, '[data-fl-before]:not([data-fl-before="none"])')) {
    tasks.push(import('./hand-off.js').then((m) => {
      m.initHandOff(root);
      destroyers.add(m.destroyHandOff);
    }));
  }
  if (has(root, '[data-fl-cursor], [data-fl-cursor-layer]')) {
    tasks.push(import('./cursor.js').then((m) => {
      m.bindCursor(doc);
    }));
  }
  if (options.smoothScroll !== false && has(root, 'a[href*="#"]')) {
    tasks.push(import('./scroll.js').then((m) => {
      m.bindSmoothScroll(doc);
    }));
  }
  const paceValue = doc.defaultView?.getComputedStyle(doc.documentElement).getPropertyValue('--fl-sys-pace').trim() ?? '';
  if (paceValue !== '' && paceValue !== '0') {
    tasks.push(import('./pace.js').then((m) => {
      m.bindPace(doc);
    }));
  }

  await Promise.all(tasks);
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Calls teardown on every loaded runtime module under root; safe when no module has loaded yet.
 * @param {Root} [root]
 * @returns {void}
 */
export function destroy(root = document) {
  for (const fn of loadedDestroyers(docOf(root))) {
    fn(root);
  }
}
