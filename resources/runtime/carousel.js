import { docOf, docState, isRendered, queryAll, tokens } from './dom.js';

const CAROUSEL = '[data-fl-carousel]';
const VIEWPORT = ':scope > [data-fl-carousel-viewport]';
const TRACK = ':scope > [data-fl-carousel-track]';
const CONTROL = ':scope > [data-fl-carousel-control]';
const DOTS = ':scope > [data-fl-carousel-control="dots"] > button';
const AUTOPLAY_MS = 3000;

/**
 * The carousel library the site passes in (Embla Carousel and its Autoplay plugin, MIT); the runtime never imports it.
 * @typedef {{
 *   destroy(): void,
 *   scrollPrev(jump?: boolean): void,
 *   scrollNext(jump?: boolean): void,
 *   scrollTo(index: number, jump?: boolean): void,
 *   selectedScrollSnap(): number,
 *   scrollSnapList(): number[],
 *   canScrollPrev(): boolean,
 *   canScrollNext(): boolean,
 *   on(event: string, handler: () => void): unknown,
 *   plugins(): { autoplay?: { play(): void, stop(): void } },
 * }} EmblaApiLike
 * @typedef {(viewport: HTMLElement, options: Record<string, unknown>, plugins: unknown[]) => EmblaApiLike} EmblaLike
 * @typedef {(options: Record<string, unknown>) => unknown} AutoplayLike
 * @typedef {{ EmblaCarousel: EmblaLike, Autoplay?: AutoplayLike }} CarouselLibrary
 */

/**
 * @typedef {{ library: CarouselLibrary | null, started: WeakMap<Element, () => void> }} CarouselState
 */

/**
 * @pre none.
 * @post Returns the Embla options for the data-fl-carousel tokens and its preset's alignment (data-fl-carousel-align:
 *       start, center or end, center otherwise): loop for wrapAround, every slide at that alignment, and the first and
 *       last slides too (no contained scroll).
 * @param {string | null} value
 * @param {string | null} [align]
 * @returns {Record<string, unknown>}
 */
export function carouselOptions(value, align = null) {
  return { loop: tokens(value).includes('wrapAround'), align: ['start', 'center', 'end'].includes(align ?? '') ? align : 'center', containScroll: false };
}

/**
 * @pre none.
 * @post Returns the Autoplay options: a slide every delay ms (its preset's, data-fl-carousel-delay; AUTOPLAY_MS
 *       without a positive one), started and stopped by the runtime alone (it pauses on hover, and stops for good on
 *       the rotation control, on focus or on any other interaction).
 * @param {string | null} [delay]
 * @returns {Record<string, unknown>}
 */
export function autoplayOptions(delay = null) {
  const ms = Number.parseInt(delay ?? '', 10);
  return { delay: ms > 0 ? ms : AUTOPLAY_MS, playOnInit: false, stopOnInteraction: true, stopOnMouseEnter: false, stopOnFocusIn: false };
}

/**
 * @pre doc is a Document.
 * @post Returns doc's carousel state, shared by every copy of the runtime in it.
 * @param {Document} doc
 * @returns {CarouselState}
 */
function stateOf(doc) {
  return docState(doc, 'carousels', () => /** @type {CarouselState} */ ({ library: null, started: new WeakMap() }));
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post A library given is kept for the document, so a later call without one (the preview's server renders) uses
 *       it. With a library, each [data-fl-carousel] under root that is not started yet runs as HOOKS.md §3 says:
 *       its controls show, and with autoPlay it moves every 3000 ms unless the reader asks for reduced motion.
 *       Nothing happens without a library.
 * @param {import('./dom.js').Root} root
 * @param {CarouselLibrary | undefined} library
 * @returns {void}
 */
export function initCarousels(root, library) {
  const doc = docOf(root);
  const state = stateOf(doc);
  if (typeof library?.EmblaCarousel === 'function') {
    state.library = library;
  }
  if (state.library === null) {
    return;
  }
  const reduce = doc.defaultView?.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
  for (const el of queryAll(root, CAROUSEL)) {
    if (!state.started.has(el)) {
      const stop = start(el, state.library, reduce);
      if (stop !== null) {
        state.started.set(el, stop);
      }
    }
  }
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every started carousel under root is stopped: its library instance destroyed, its listeners removed, and it
 *       may be started again.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyCarousels(root) {
  const { started } = stateOf(docOf(root));
  for (const el of queryAll(root, CAROUSEL)) {
    started.get(el)?.();
    started.delete(el);
  }
}

/**
 * @pre el is a [data-fl-carousel] root; library holds an Embla constructor.
 * @post el's carousel runs with its controls shown and wired: previous and next scroll (disabled at an end without
 *       loop), each dot scrolls to its slide and the selected one is aria-current. With autoPlay, as the WAI-ARIA
 *       carousel pattern asks: rotation pauses while the pointer is over the carousel, stops for good when focus
 *       enters it (but on the rotation control, which the reader presses to stop or start it) or on a drag, and the
 *       rotation control's label names what pressing it does (its data-fl-label-stop or data-fl-label-start) and
 *       data-fl-paused marks it stopped; the slides' live region is off while they rotate. It rotates only while its
 *       rotation control renders, so a preset that hides the control at a width (its visibility) stops the rotation
 *       there (WCAG 2.2.2). All of it holds when the library re-initialises (a resize). Returns the function that
 *       undoes it, or null when el has no viewport.
 * @param {Element} el
 * @param {CarouselLibrary} library
 * @param {boolean} reduce
 * @returns {(() => void) | null}
 */
function start(el, library, reduce) {
  const viewport = /** @type {HTMLElement | null} */ (el.querySelector(VIEWPORT));
  const track = viewport?.querySelector(TRACK) ?? null;
  if (viewport === null || track === null) {
    return null;
  }
  const autoPlay = tokens(el.getAttribute('data-fl-carousel')).includes('autoPlay') && typeof library.Autoplay === 'function';
  const api = library.EmblaCarousel(viewport, carouselOptions(el.getAttribute('data-fl-carousel'), el.getAttribute('data-fl-carousel-align')), autoPlay && library.Autoplay ? [library.Autoplay(autoplayOptions(el.getAttribute('data-fl-carousel-delay')))] : []);
  const controls = [...el.querySelectorAll(CONTROL)];
  const control = (/** @type {string} */ name) => controls.find((c) => c.getAttribute('data-fl-carousel-control') === name) ?? null;
  const dots = [...el.querySelectorAll(DOTS)];
  const rotation = control('rotation');
  const autoplay = autoPlay && api.scrollSnapList().length > 1 ? api.plugins().autoplay ?? null : null;
  const listening = new AbortController();
  const on = (/** @type {EventTarget} */ target, /** @type {string} */ type, /** @type {(event: Event) => void} */ handler) =>
    target.addEventListener(type, handler, { signal: listening.signal });

  let stopped = reduce;
  let hovered = false;
  const sync = () => {
    const rotating = autoplay !== null && !stopped && !hovered && rotation !== null && isRendered(rotation);
    if (autoplay !== null) {
      rotating ? autoplay.play() : autoplay.stop();
    }
    if (rotation !== null) {
      rotation.setAttribute('aria-label', rotation.getAttribute(stopped ? 'data-fl-label-start' : 'data-fl-label-stop') ?? '');
      rotation.toggleAttribute('data-fl-paused', stopped);
    }
    track.setAttribute('aria-live', rotating ? 'off' : 'polite');
  };
  const take = (/** @type {() => void} */ move) => () => {
    stopped = true;
    move();
    sync();
  };
  const select = () => {
    const current = api.selectedScrollSnap();
    dots.forEach((dot, i) => (i === current ? dot.setAttribute('aria-current', 'true') : dot.removeAttribute('aria-current')));
    control('prev')?.toggleAttribute('disabled', !api.canScrollPrev());
    control('next')?.toggleAttribute('disabled', !api.canScrollNext());
  };

  const prev = control('prev');
  const next = control('next');
  if (prev !== null) on(prev, 'click', take(() => api.scrollPrev(reduce)));
  if (next !== null) on(next, 'click', take(() => api.scrollNext(reduce)));
  dots.forEach((dot, i) => on(dot, 'click', take(() => api.scrollTo(i, reduce))));
  if (rotation !== null) {
    on(rotation, 'click', () => {
      stopped = !stopped;
      sync();
    });
  }
  on(el, 'mouseenter', () => {
    hovered = true;
    sync();
  });
  on(el, 'mouseleave', () => {
    hovered = false;
    sync();
  });
  on(el, 'focusin', (event) => {
    if (event.target !== rotation) {
      stopped = true;
      sync();
    }
  });
  api.on('pointerDown', () => {
    stopped = true;
    sync();
  });
  api.on('select', select);
  // The controls show once the carousel runs, and only while it has somewhere to go: a single slide (or every slide
  // fitting at this width) keeps them hidden.
  const reveal = () => {
    const moves = api.scrollSnapList().length > 1;
    controls.forEach((c) => c.toggleAttribute('hidden', !moves));
    if (autoplay === null) {
      rotation?.setAttribute('hidden', '');
    }
  };
  // A resize re-initialises the library and its Autoplay, which comes back stopped: the runtime's state applies again.
  api.on('reInit', () => {
    reveal();
    select();
    sync();
  });

  reveal();
  select();
  sync();

  return () => {
    listening.abort();
    api.destroy();
    controls.forEach((c) => c.setAttribute('hidden', ''));
  };
}
