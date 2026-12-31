// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, $$, mount, mouseClick, navHtml, reset } from './fixtures.js';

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

/**
 * @pre none.
 * @post Resolves after the tasks already queued, the runtime's promise callbacks among them.
 * @returns {Promise<void>}
 */
function tick() {
  return new Promise((resolve) => setTimeout(resolve));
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
    const nav = /** @type {HTMLElement} */ ($$('nav')[0]);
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
    const nav = /** @type {HTMLElement} */ ($$('nav')[0]);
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

describe('a link from the phone menu to an anchor of the page stops below the closed bar (HOOKS.md §1.3)', () => {
  /**
   * @pre none.
   * @post Mounts an open phone menu in a sticky nav as tall as the open menu, holding a link to the page's own
   *       #pricing written with its address, as a site-wide header writes it, and returns the nav and every padding
   *       the page's scroll had when the section was scrolled to.
   * @returns {{ nav: HTMLElement, paddings: string[] }}
   */
  function openMenu() {
    history.replaceState(null, '', '/');
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    const nav = $('nav');
    nav.style.position = 'sticky';
    $('.menu').insertAdjacentHTML('beforeend', '<a href="/#pricing" class="anchor">Pricing</a>');
    heights([nav], [392]);
    init();
    /** @type {string[]} */
    const paddings = [];
    vi.spyOn($('#pricing'), 'scrollIntoView').mockImplementation(() => {
      paddings.push(document.documentElement.style.scrollPaddingTop);
    });
    return { nav, paddings };
  }

  it('scrolls once the bar\'s closing transitions end, with the closed bar\'s padding', async () => {
    const { nav, paddings } = openMenu();
    /** @type {(value?: unknown) => void} */
    let end = () => {};
    const fade = { transitionProperty: 'opacity', finished: new Promise((resolve) => { end = resolve; }) };
    nav.getAnimations = () => [/** @type {Animation} */ (/** @type {unknown} */ (fade))];

    mouseClick($('.anchor'));
    await tick();
    const whileClosing = [...paddings];
    heights([nav], [68]);
    end();
    await tick();

    expect(whileClosing).toEqual([]);
    expect(paddings).toEqual(['68px']);
  });

  it('waits for transitions only, so a motion that loops in the bar never holds the scroll', async () => {
    const { nav, paddings } = openMenu();
    const loop = { animationName: 'spin', finished: new Promise(() => {}) };
    nav.getAnimations = () => [/** @type {Animation} */ (/** @type {unknown} */ (loop))];
    heights([nav], [68]);

    mouseClick($('.anchor'));
    await tick();

    expect(paddings).toEqual(['68px']);
  });
});
