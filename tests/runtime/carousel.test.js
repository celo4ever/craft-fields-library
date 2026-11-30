// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { autoplayOptions, carouselOptions, destroyCarousels } from '../../resources/runtime/carousel.js';
import { init } from '../../resources/runtime/index.js';
import { $, mount, reset } from './fixtures.js';

/**
 * @typedef {{ playing: boolean, plays: number, play(): void, stop(): void }} FakeAutoplay
 * @typedef {{ viewport: HTMLElement, options: Record<string, unknown>, plugins: unknown[], calls: string[],
 *   selected: number, canPrev: boolean, canNext: boolean, destroyed: boolean, emit(event: string): void }} Built
 */

/**
 * @pre none.
 * @post Returns an Embla Carousel stand-in recording every construction and call, and an Autoplay stand-in whose
 *       plugin the carousel hands back from plugins(); emit() fires a library event, as Embla does on select,
 *       reInit and pointerDown.
 */
function fakeLibrary() {
  /** @type {Built[]} */
  const built = [];
  /** @param {Record<string, unknown>} options */
  const Autoplay = (options) => {
    /** @type {FakeAutoplay & { name: string, options: Record<string, unknown> }} */
    const plugin = {
      name: 'autoplay',
      options,
      playing: false,
      plays: 0,
      play() { this.playing = true; this.plays++; },
      stop() { this.playing = false; },
    };
    return plugin;
  };
  /**
   * @param {HTMLElement} viewport
   * @param {Record<string, unknown>} options
   * @param {unknown[]} plugins
   */
  const EmblaCarousel = (viewport, options, plugins) => {
    /** @type {Record<string, (() => void)[]>} */
    const handlers = {};
    const slides = viewport.firstElementChild?.children.length ?? 0;
    /** @type {Built} */
    const record = {
      viewport, options, plugins, calls: [], selected: 0, canPrev: true, canNext: true, destroyed: false,
      emit: (event) => (handlers[event] ?? []).forEach((h) => h()),
    };
    built.push(record);
    return {
      destroy: () => { record.destroyed = true; },
      scrollPrev: (/** @type {boolean} */ jump) => record.calls.push(`prev:${jump}`),
      scrollNext: (/** @type {boolean} */ jump) => record.calls.push(`next:${jump}`),
      scrollTo: (/** @type {number} */ i, /** @type {boolean} */ jump) => record.calls.push(`to ${i}:${jump}`),
      selectedScrollSnap: () => record.selected,
      scrollSnapList: () => Array.from({ length: slides }, (_, i) => i / Math.max(slides, 1)),
      canScrollPrev: () => record.canPrev,
      canScrollNext: () => record.canNext,
      on: (/** @type {string} */ event, /** @type {() => void} */ handler) => { (handlers[event] ??= []).push(handler); },
      plugins: () => ({ autoplay: /** @type {FakeAutoplay | undefined} */ (plugins.find((p) => /** @type {{ name?: string }} */ (p).name === 'autoplay')) }),
    };
  };
  return { library: { EmblaCarousel, Autoplay }, built };
}

/**
 * @pre tokens names the toggles that are on (wrapAround, autoPlay) and the controls the preset shows (arrows, dots).
 * @post Returns a carousel as the carousel template renders it (HOOKS.md §3): its hook with its toggles, its controls,
 *       hidden, before the viewport, the track and count slides.
 * @param {string} id
 * @param {string} tokens
 * @param {number} [count]
 */
function carouselHtml(id, tokens, count = 3) {
  const on = tokens.split(' ');
  const hook = on.filter((token) => token !== 'arrows' && token !== 'dots').join(' ');
  const rotation = on.includes('autoPlay')
    ? '<button type="button" data-fl-carousel-control="rotation" data-fl-label-stop="Stop slide rotation" data-fl-label-start="Start slide rotation" aria-label="Stop slide rotation" hidden></button>'
    : '';
  const arrows = on.includes('arrows')
    ? '<button type="button" data-fl-carousel-control="prev" aria-label="Previous slide" hidden></button><button type="button" data-fl-carousel-control="next" aria-label="Next slide" hidden></button>'
    : '';
  const dots = on.includes('dots')
    ? `<div data-fl-carousel-control="dots" hidden>${Array.from({ length: count }, (_, i) => `<button type="button" aria-label="Go to slide ${i + 1}"></button>`).join('')}</div>`
    : '';
  const slides = Array.from({ length: count }, (_, i) => `<div role="group" aria-roledescription="slide" aria-label="${i + 1} of ${count}"><img src="/${i + 1}.jpg" alt=""></div>`).join('');
  return `<div class="relative" data-fl-carousel="${hook}" id="${id}">${rotation}${arrows}${dots}`
    + `<div data-fl-carousel-viewport><div data-fl-carousel-track aria-live="polite" aria-atomic="false">${slides}</div></div></div>`;
}

/**
 * @pre none.
 * @post window.matchMedia answers prefers-reduced-motion with reduce until the mocks are restored.
 * @param {boolean} reduce
 */
function reducedMotion(reduce) {
  vi.spyOn(window, 'matchMedia').mockImplementation((query) => /** @type {MediaQueryList} */ (/** @type {unknown} */ ({
    matches: reduce && query.includes('prefers-reduced-motion'), media: query,
  })));
}

const rotation = () => $('[data-fl-carousel-control="rotation"]');
const live = () => $('[data-fl-carousel-track]').getAttribute('aria-live');

beforeEach(() => {
  reset();
  // The library a test passes stays on the document for later calls; each test starts without one.
  /** @type {Record<symbol, Map<string, unknown> | undefined>} */ (/** @type {unknown} */ (document))[Symbol.for('fields-library.runtime.state')]?.delete('carousels');
  reducedMotion(false);
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('carousel options', () => {
  it('loops with wrapAround and centres every slide, the first and the last too', () => {
    expect(carouselOptions('dots arrows wrapAround autoPlay')).toEqual({ loop: true, align: 'center', containScroll: false });
    expect(carouselOptions('fill dots')).toEqual({ loop: false, align: 'center', containScroll: false });
    expect(carouselOptions(null)).toEqual(carouselOptions(''));
  });

  it('lines the slides up as the preset says, centred without a known alignment', () => {
    expect(carouselOptions('wrapAround', 'start')).toEqual({ loop: true, align: 'start', containScroll: false });
    expect(carouselOptions('', 'end').align).toBe('end');
    expect(carouselOptions('', 'sideways').align).toBe('center');
  });

  it('gives Autoplay a slide every 3000 ms, or the preset\'s delay, and leaves its starting and stopping to the runtime', () => {
    expect(autoplayOptions()).toEqual({ delay: 3000, playOnInit: false, stopOnInteraction: true, stopOnMouseEnter: false, stopOnFocusIn: false });
    expect(autoplayOptions('5000').delay).toBe(5000);
    expect(autoplayOptions('soon').delay).toBe(3000);
  });
});

describe('carousel bootstrap', () => {
  it('starts each carousel once on its viewport, with Autoplay only for autoPlay, however many times init runs', () => {
    mount(carouselHtml('c1', 'dots arrows') + carouselHtml('c2', 'fill wrapAround autoPlay'));
    const { library, built } = fakeLibrary();
    init(document, library);
    init(document, library);
    expect(built.map((b) => b.viewport.parentElement?.id)).toEqual(['c1', 'c2']);
    expect(built[0]?.options).toEqual(carouselOptions('dots arrows'));
    expect(built[0]?.plugins).toEqual([]);
    expect(built[1]?.plugins).toHaveLength(1);
    expect([...document.querySelectorAll('[data-fl-carousel-control]')].every((c) => !c.hasAttribute('hidden'))).toBe(true);
  });

  it('leaves carousels alone without a library, and keeps the one a call gives for later calls without it', () => {
    mount(carouselHtml('c1', 'dots'));
    expect(() => init()).not.toThrow();
    expect($('[data-fl-carousel-control="dots"]').hasAttribute('hidden')).toBe(true);
    const { library, built } = fakeLibrary();
    init(document, library);
    const inserted = mount(carouselHtml('c2', 'arrows'));
    init(inserted);
    expect(built.map((b) => b.viewport.parentElement?.id)).toEqual(['c1', 'c2']);
  });

  it('starts a carousel that is the inserted root itself', () => {
    const { library, built } = fakeLibrary();
    init(document, library);
    const host = mount(carouselHtml('c1', 'dots'));
    const root = /** @type {Element} */ (host.firstElementChild);
    init(root);
    expect(built).toHaveLength(1);
  });

  it('stops a carousel on destroy, hides its controls, and starts it again on the next init', () => {
    mount(carouselHtml('c1', 'arrows autoPlay'));
    const { library, built } = fakeLibrary();
    init(document, library);
    destroyCarousels(document);
    expect(built[0]?.destroyed).toBe(true);
    expect(rotation().hasAttribute('hidden')).toBe(true);
    $('[data-fl-carousel-control="next"]').click();
    expect(built[0]?.calls).toEqual([]);
    init(document);
    expect(built).toHaveLength(2);
  });
});

describe('carousel controls', () => {
  it('scrolls with the arrows and the dots, marks the selected dot and disables an arrow at an end', () => {
    mount(carouselHtml('c1', 'dots arrows'));
    const { library, built } = fakeLibrary();
    init(document, library);
    const carousel = /** @type {Built} */ (built[0]);
    $('[data-fl-carousel-control="next"]').click();
    $('[data-fl-carousel-control="prev"]').click();
    /** @type {HTMLElement} */ (document.querySelectorAll('[data-fl-carousel-control="dots"] > button')[2]).click();
    expect(carousel.calls).toEqual(['next:false', 'prev:false', 'to 2:false']);
    carousel.selected = 2;
    carousel.canNext = false;
    carousel.emit('select');
    const dots = [...document.querySelectorAll('[data-fl-carousel-control="dots"] > button')];
    expect(dots.map((d) => d.getAttribute('aria-current'))).toEqual([null, null, 'true']);
    expect($('[data-fl-carousel-control="next"]').hasAttribute('disabled')).toBe(true);
    expect($('[data-fl-carousel-control="prev"]').hasAttribute('disabled')).toBe(false);
  });

  it('jumps instead of gliding when the reader asks for reduced motion', () => {
    reducedMotion(true);
    mount(carouselHtml('c1', 'arrows'));
    const { library, built } = fakeLibrary();
    init(document, library);
    $('[data-fl-carousel-control="next"]').click();
    expect(built[0]?.calls).toEqual(['next:true']);
  });

  it('hides the rotation control of a carousel too short to rotate', () => {
    mount(carouselHtml('c1', 'autoPlay', 1));
    const { library } = fakeLibrary();
    init(document, library);
    expect(rotation().hasAttribute('hidden')).toBe(true);
  });
});

describe('carousel rotation (WAI-ARIA carousel pattern, WCAG 2.2.2)', () => {
  /**
   * @pre none.
   * @post A carousel with autoPlay is started; returns its Autoplay stand-in.
   * @returns {FakeAutoplay}
   */
  function rotating() {
    mount(carouselHtml('c1', 'arrows wrapAround autoPlay'));
    const { library, built } = fakeLibrary();
    init(document, library);
    return /** @type {FakeAutoplay} */ (built[0]?.plugins[0]);
  }

  it('rotates from the start, its control labelled to stop it and the slides\' live region off', () => {
    const autoplay = rotating();
    expect(autoplay.playing).toBe(true);
    expect(rotation().getAttribute('aria-label')).toBe('Stop slide rotation');
    expect(rotation().hasAttribute('data-fl-paused')).toBe(false);
    expect(live()).toBe('off');
  });

  it('pauses while the pointer is over the carousel, without calling it stopped', () => {
    const autoplay = rotating();
    $('#c1').dispatchEvent(new MouseEvent('mouseenter'));
    expect(autoplay.playing).toBe(false);
    expect(rotation().getAttribute('aria-label')).toBe('Stop slide rotation');
    expect(live()).toBe('polite');
    $('#c1').dispatchEvent(new MouseEvent('mouseleave'));
    expect(autoplay.playing).toBe(true);
  });

  it('stops and starts on its rotation control, which names what pressing it does', () => {
    const autoplay = rotating();
    rotation().click();
    expect(autoplay.playing).toBe(false);
    expect(rotation().getAttribute('aria-label')).toBe('Start slide rotation');
    expect(rotation().hasAttribute('data-fl-paused')).toBe(true);
    expect(live()).toBe('polite');
    rotation().click();
    expect(autoplay.playing).toBe(true);
    expect(rotation().getAttribute('aria-label')).toBe('Stop slide rotation');
  });

  it('stops for good when focus enters the carousel, but not when it lands on the rotation control', () => {
    const autoplay = rotating();
    rotation().focus();
    expect(autoplay.playing).toBe(true);
    $('[data-fl-carousel-control="next"]').focus();
    expect(autoplay.playing).toBe(false);
    expect(rotation().getAttribute('aria-label')).toBe('Start slide rotation');
    $('[data-fl-carousel-control="next"]').blur();
    expect(autoplay.playing).toBe(false);
  });

  it('stops for good on a drag', () => {
    mount(carouselHtml('c1', 'arrows autoPlay'));
    const { library, built } = fakeLibrary();
    init(document, library);
    const carousel = /** @type {Built} */ (built[0]);
    carousel.emit('pointerDown');
    expect(/** @type {FakeAutoplay} */ (carousel.plugins[0]).playing).toBe(false);
    expect(rotation().getAttribute('aria-label')).toBe('Start slide rotation');
  });

  it('stops for good on an arrow or a dot pressed with the pointer, which takes no focus in Safari', () => {
    mount(carouselHtml('c1', 'dots arrows autoPlay'));
    const { library, built } = fakeLibrary();
    init(document, library);
    const autoplay = /** @type {FakeAutoplay} */ (built[0]?.plugins[0]);
    $('[data-fl-carousel-control="next"]').dispatchEvent(new MouseEvent('click', { bubbles: true }));
    expect(autoplay.playing).toBe(false);
    expect(rotation().getAttribute('aria-label')).toBe('Start slide rotation');
  });

  it('keeps rotating after the library re-initialises (a resize), whose Autoplay comes back stopped', () => {
    mount(carouselHtml('c1', 'autoPlay'));
    const { library, built } = fakeLibrary();
    init(document, library);
    const carousel = /** @type {Built} */ (built[0]);
    const autoplay = /** @type {FakeAutoplay} */ (carousel.plugins[0]);
    autoplay.stop();
    carousel.emit('reInit');
    expect(autoplay.playing).toBe(true);
  });

  it('rotates only while its rotation control renders, as a preset hiding it at a width asks, and again once it shows', () => {
    mount(carouselHtml('c1', 'autoPlay'));
    const control = rotation();
    const shown = vi.fn(() => false);
    control.checkVisibility = shown;
    const { library, built } = fakeLibrary();
    init(document, library);
    const carousel = /** @type {Built} */ (built[0]);
    const autoplay = /** @type {FakeAutoplay} */ (carousel.plugins[0]);
    expect(autoplay.playing).toBe(false);
    expect(live()).toBe('polite');
    expect(rotation().getAttribute('aria-label')).toBe('Stop slide rotation');
    shown.mockReturnValue(true);
    carousel.emit('reInit');
    expect(autoplay.playing).toBe(true);
    expect(live()).toBe('off');
  });

  it('does not start under reduced motion, its control offering to start it', () => {
    reducedMotion(true);
    const autoplay = rotating();
    expect(autoplay.playing).toBe(false);
    expect(rotation().getAttribute('aria-label')).toBe('Start slide rotation');
    expect(live()).toBe('polite');
  });
});

describe('a carousel with one slide (launch bug R8)', () => {
  it('keeps its arrows and dots hidden: there is nowhere to go', () => {
    const { library } = fakeLibrary();
    mount(carouselHtml('one', 'arrows dots', 1));
    init(document, library);

    expect($('[data-fl-carousel-control="prev"]').hasAttribute('hidden')).toBe(true);
    expect($('[data-fl-carousel-control="next"]').hasAttribute('hidden')).toBe(true);
    expect($('[data-fl-carousel-control="dots"]').hasAttribute('hidden')).toBe(true);
  });
});
