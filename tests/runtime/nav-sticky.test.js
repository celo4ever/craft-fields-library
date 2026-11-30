// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $$, mount, reset } from './fixtures.js';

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

/**
 * @pre none.
 * @post Reports a size change of every watched element, as the first layout and a breakpoint do.
 * @returns {void}
 */
function resize() {
  onResize?.([...observed].map((target) => /** @type {ResizeObserverEntry} */ (/** @type {unknown} */ ({ target }))), /** @type {ResizeObserver} */ (/** @type {unknown} */ (null)));
}

/**
 * @pre navs are elements of the document.
 * @post Each nav reports the height at the same index, as a laid-out bar would.
 * @param {Element[]} navs
 * @param {number[]} heights
 * @returns {void}
 */
function heights(navs, heights) {
  navs.forEach((nav, i) => {
    nav.getBoundingClientRect = () => /** @type {DOMRect} */ ({ height: heights[i] ?? 0 });
  });
}

afterEach(() => {
  reset();
  document.documentElement.style.removeProperty('scroll-padding-top');
  document.documentElement.style.removeProperty('--fl-header-offset');
});

describe('a nav that stays on screen keeps a fragment jump below its bar (its preset\'s sticky or fixed position, HOOKS.md §1.1)', () => {
  it('pads the page\'s scroll at the top by the tallest sticky or fixed nav, rounded up, from the start', () => {
    mount('<nav data-fl-nav style="position: sticky"></nav><nav data-fl-nav style="position: fixed"></nav><nav data-fl-nav></nav><section id="contact"></section>');
    heights($$('nav'), [64, 72.4, 120]);
    init();

    // Set before any resize, so a browser's jump to /#contact on load already stops below the bar.
    expect(document.documentElement.style.scrollPaddingTop).toBe('73px');
  });

  it('follows the bar\'s height when it changes, and drops a nav that left the page', () => {
    mount('<nav data-fl-nav style="position: sticky"></nav>');
    const [nav] = $$('nav');
    heights([nav], [64]);
    init();
    resize();
    heights([nav], [96]);
    resize();
    const padded = document.documentElement.style.scrollPaddingTop;
    nav.remove();
    resize();

    expect(padded).toBe('96px');
    expect(document.documentElement.style.scrollPaddingTop).toBe('');
    expect(observed.has(nav)).toBe(false);
  });

  it('leaves the page\'s scroll alone without a nav that stays on screen', () => {
    mount('<nav data-fl-nav></nav><section id="contact"></section>');
    heights($$('nav'), [64]);
    init();
    resize();

    expect(document.documentElement.style.scrollPaddingTop).toBe('');
  });
});

describe('the header\'s offset, which a sticky element below the header reads (HOOKS.md §1.1, §15)', () => {
  it('is the tallest sticky or fixed nav\'s height, 0 while it hides on scroll, and says when it changes', () => {
    mount('<nav data-fl-nav style="position: sticky"></nav>');
    const [nav] = $$('nav');
    heights([nav], [63.2]);
    let changes = 0;
    document.addEventListener('fl:header-offset', () => changes++);
    init();
    const shown = document.documentElement.style.getPropertyValue('--fl-header-offset');
    nav.setAttribute('data-fl-scroll-hidden', '');
    resize();

    expect(shown).toBe('64px');
    expect(document.documentElement.style.getPropertyValue('--fl-header-offset')).toBe('');
    expect(changes).toBe(2);
  });

  it('sets none without a nav that stays on screen', () => {
    mount('<nav data-fl-nav></nav>');
    heights($$('nav'), [64]);
    init();

    expect(document.documentElement.style.getPropertyValue('--fl-header-offset')).toBe('');
  });
});

