// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { initSizes, slotOf } from '../../resources/runtime/sizes.js';
import { $, mount, reset } from './fixtures.js';

/** The elements the runtime's ResizeObserver watches, and its callback: happy-dom lays nothing out. */
const observed = new Set();
/** @type {ResizeObserverCallback | null} */
let onResize = null;
window.ResizeObserver = class {
  /** @param {ResizeObserverCallback} callback */
  constructor(callback) {
    onResize = callback;
  }

  /** @param {Element} el */
  observe(el) {
    observed.add(el);
  }

  /** @param {Element} el */
  unobserve(el) {
    observed.delete(el);
  }

  disconnect() {
    observed.clear();
  }
};

/** The media conditions that match, the rest not: happy-dom evaluates none. */
const matching = new Set();
window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ ((/** @type {string} */ query) => ({
  matches: matching.has(query),
  media: query,
  addEventListener() {},
  removeEventListener() {},
})));

/** What /fixture-hand-off's band over the sample photo (1600 × 900) carries: its cover of the viewport's height. */
const BAND = '(max-aspect-ratio: 8889/5000) 177.78vh, 100vw';

/**
 * @pre none.
 * @post The window is width × height CSS px.
 * @param {number} width
 * @param {number} height
 * @returns {void}
 */
function viewport(width, height) {
  Object.defineProperty(window, 'innerWidth', { configurable: true, value: width });
  Object.defineProperty(window, 'innerHeight', { configurable: true, value: height });
}

/**
 * @pre image is mounted.
 * @post image's box is width × height CSS px.
 * @param {HTMLElement} image
 * @param {number} width
 * @param {number} height
 * @returns {void}
 */
function box(image, width, height) {
  image.getBoundingClientRect = () => /** @type {DOMRect} */ ({ x: 0, y: 0, top: 0, left: 0, right: width, bottom: height, width, height, toJSON() {} });
}

/**
 * @pre none.
 * @post Reports a size change of every watched element, as a layout, a font or a breakpoint does.
 * @returns {void}
 */
function resize() {
  onResize?.([...observed].map((target) => /** @type {ResizeObserverEntry} */ (/** @type {unknown} */ ({ target }))), /** @type {ResizeObserver} */ (/** @type {unknown} */ (null)));
}

beforeEach(() => {
  reset();
  matching.clear();
  viewport(390, 844);
});

afterEach(() => {
  observed.clear();
});

describe('a picture that covers a box taller than its sizes reckon (HOOKS.md §24)', () => {
  it('takes sizes as wide as it is drawn, so the browser loads the file the drawing needs', () => {
    // 390 × 844: the band's 177.78vh is 1500.5 px, and its box, 2059.6 px high, draws the photo 3661.6 px wide.
    matching.add('(max-aspect-ratio: 8889/5000)');
    mount(`<img data-fl-cover-ratio="1.7778" sizes="${BAND}" srcset="a-480.webp 480w, a-1600.webp 1600w" alt="">`);
    box($('img'), 390, 2059.6);
    init(document);

    expect($('img').getAttribute('sizes')).toBe('3662px');
  });

  it('keeps its sizes where its box draws it within them, so it loads what it did', () => {
    matching.add('(max-aspect-ratio: 8889/5000)');
    mount(`<img data-fl-cover-ratio="1.7778" sizes="${BAND}" alt="">`);
    box($('img'), 390, 600);
    initSizes(document);

    expect($('img').getAttribute('sizes')).toBe(BAND);
  });

  it('raises them again when its box grows, and lets go of a picture the page removed', () => {
    matching.add('(max-aspect-ratio: 8889/5000)');
    mount(`<img data-fl-cover-ratio="1.7778" sizes="${BAND}" alt="">`);
    const image = $('img');
    box(image, 390, 600);
    initSizes(document);
    // A font loads and the text under the band wraps on more lines.
    box(image, 390, 1200);
    resize();

    expect(image.getAttribute('sizes')).toBe('2134px');
    image.remove();
    resize();
    expect(observed.has(image)).toBe(false);
  });

  it('touches no picture without a ratio, none hidden on this breakpoint and none whose sizes it cannot read', () => {
    mount(`<img class="plain" sizes="100vw" alt=""><img class="hidden" data-fl-cover-ratio="1.5" sizes="100vw" alt=""><img class="other" data-fl-cover-ratio="1.5" sizes="min(100vw, 50em)" alt="">`);
    box($('.plain'), 390, 2000);
    box($('.hidden'), 0, 0);
    box($('.other'), 390, 2000);
    initSizes(document);

    expect([$('.plain'), $('.hidden'), $('.other')].map((image) => image.getAttribute('sizes'))).toEqual(['100vw', '100vw', 'min(100vw, 50em)']);
  });
});

describe('the slot a sizes attribute gives', () => {
  const sizes = '(min-width: 80rem) 1232px, (min-width: 40rem) calc(100vw - 48px), calc(65vw + 224px)';

  it('is the length of the first entry whose condition matches, a calc() read whole', () => {
    viewport(700, 800);
    matching.add('(min-width: 40rem)');

    expect(slotOf(window, sizes)).toBe(652);
  });

  it('is the last entry\'s where no condition matches, and 100vw where there is none', () => {
    expect(slotOf(window, sizes)).toBeCloseTo(477.5, 5);
    expect(slotOf(window, '')).toBeCloseTo(390, 5);
  });

  it('reads a rem as SlotWidths does, 16 px, and a vh of the viewport\'s height', () => {
    expect(slotOf(window, '13.2rem')).toBeCloseTo(211.2, 5);
    expect(slotOf(window, 'calc(-10vw + 150vh)')).toBeCloseTo(-39 + 1266, 5);
  });

  it('is none for a length SlotWidths never writes', () => {
    expect(slotOf(window, 'min(100vw, 50em)')).toBeNull();
    expect(slotOf(window, 'auto')).toBeNull();
  });
});
