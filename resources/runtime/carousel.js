import { docOf, docState, isRendered, queryAll, tokens } from './dom.js';

const CAROUSEL = '[data-fl-carousel]';
const VIEWPORT = ':scope > [data-fl-carousel-viewport]';
const TRACK = ':scope > [data-fl-carousel-track]';
const CONTROL = ':scope > [data-fl-carousel-control]';
const DOTS = ':scope > [data-fl-carousel-control="dots"] > button';
const DEFERRED = 'img[data-fl-carousel-src]';
const AUTOPLAY_MS = 3000;
// How near the screen a carousel loads the slides it is about to show: half a viewport, as a video loop starts.
const AHEAD = '50% 0px';

/**
 * The carousel library the site passes in (Embla Carousel and its Autoplay plugin, MIT); the runtime never imports it.
 * @typedef {{
 *   destroy(): void,
 *   scrollPrev(jump?: boolean): void,
 *   scrollNext(jump?: boolean): void,
 *   scrollTo(index: number, jump?: boolean): void,
 *   selectedScrollSnap(): number,
 *   scrollSnapList(): number[],
 *   slideNodes(): HTMLElement[],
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
 *       Without one, carousels stay as rendered, every slide's image loading as the page's others.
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
    queryAll(root, DEFERRED).forEach(bring);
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
 * @pre img is an <img> of a carousel's slide.
 * @post img takes its srcset and src from data-fl-carousel-srcset and data-fl-carousel-src (HOOKS.md §3), which it no
 *       longer carries, so it loads; an image without them is left as it is.
 * @param {Element} img
 * @returns {void}
 */
function bring(img) {
  const src = img.getAttribute('data-fl-carousel-src');
  if (src === null) {
    return;
  }
  const srcset = img.getAttribute('data-fl-carousel-srcset');
  if (srcset !== null) {
    img.setAttribute('srcset', srcset);
  }
  img.setAttribute('src', src);
  img.removeAttribute('data-fl-carousel-srcset');
  img.removeAttribute('data-fl-carousel-src');
}

/**
 * @pre imgs are <img> elements; signal ends the wait.
 * @post Resolves once each of imgs has loaded or failed; never, where signal aborts first.
 * @param {Element[]} imgs
 * @param {AbortSignal} signal
 * @returns {Promise<unknown>}
 */
function loaded(imgs, signal) {
  return Promise.all(imgs.map((img) => (/** @type {HTMLImageElement} */ (img).complete ? null : new Promise((done) => {
    img.addEventListener('load', done, { once: true, signal });
    img.addEventListener('error', done, { once: true, signal });
  }))));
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
 *       there (WCAG 2.2.2). While it is within half a viewport of the screen, the images of the slides it shows (more
 *       than a pixel of each) load at once, and those of the slides beside them once these have loaded (HOOKS.md §3,
 *       Slides' images). All of it holds
 *       when the library re-initialises (a resize). Returns the function that undoes it, or null when el has no
 *       viewport, its images then loading at once.
 * @param {Element} el
 * @param {CarouselLibrary} library
 * @param {boolean} reduce
 * @returns {(() => void) | null}
 */
function start(el, library, reduce) {
  const viewport = /** @type {HTMLElement | null} */ (el.querySelector(VIEWPORT));
  const track = viewport?.querySelector(TRACK) ?? null;
  if (viewport === null || track === null) {
    el.querySelectorAll(DEFERRED).forEach(bring);
    return null;
  }
  const autoPlay = tokens(el.getAttribute('data-fl-carousel')).includes('autoPlay') && typeof library.Autoplay === 'function';
  const options = carouselOptions(el.getAttribute('data-fl-carousel'), el.getAttribute('data-fl-carousel-align'));
  const api = library.EmblaCarousel(viewport, options, autoPlay && library.Autoplay ? [library.Autoplay(autoplayOptions(el.getAttribute('data-fl-carousel-delay')))] : []);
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

  // The slide shown first has the bandwidth to itself, and the slides beside the ones shown are ready before a move
  // brings them in: each slide is a scroll position (carouselOptions() groups none), so the selected one is shown.
  // The others shown are read from the layout, not from the library's slidesInView(): its IntersectionObserver counts a
  // slide edge to edge with the viewport as in view, which would load the next slide with the first.
  const Observer = el.ownerDocument.defaultView?.IntersectionObserver;
  let near = typeof Observer !== 'function';
  const show = () => {
    if (!near) {
      return;
    }
    const slides = api.slideNodes();
    const box = viewport.getBoundingClientRect();
    const inView = slides.flatMap((slide, i) => {
      const r = slide.getBoundingClientRect();
      return Math.min(r.right, box.right) - Math.max(r.left, box.left) > 1 ? [i] : [];
    });
    const shown = [...new Set([api.selectedScrollSnap(), ...inView])];
    const imgs = shown.flatMap((i) => [...(slides[i]?.querySelectorAll('img') ?? [])]);
    imgs.forEach(bring);
    void loaded(imgs, listening.signal).then(() => {
      for (const i of shown.flatMap((s) => [s - 1, s + 1])) {
        slides[options.loop ? (i + slides.length) % slides.length : i]?.querySelectorAll(DEFERRED).forEach(bring);
      }
    });
  };
  const watcher = typeof Observer === 'function'
    ? new Observer((entries) => {
      near = entries[entries.length - 1]?.isIntersecting ?? near;
      show();
    }, { rootMargin: AHEAD })
    : null;
  watcher?.observe(viewport);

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
  api.on('select', show);
  api.on('slidesInView', show);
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
    show();
  });

  reveal();
  select();
  sync();
  show();

  return () => {
    watcher?.disconnect();
    listening.abort();
    api.destroy();
    controls.forEach((c) => c.setAttribute('hidden', ''));
  };
}
