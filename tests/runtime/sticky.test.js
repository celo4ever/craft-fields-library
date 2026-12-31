// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { HEADER_OFFSET_EVENT } from '../../resources/runtime/sticky.js';
import { $$, mount, reset } from './fixtures.js';

/** @type {FrameRequestCallback[]} */
let frames = [];

/**
 * @pre none.
 * @post Runs the frames requested so far, in order, and forgets them.
 * @returns {void}
 */
function flush() {
  const due = frames;
  frames = [];
  for (const run of due) {
    run(0);
  }
}

/**
 * @typedef {object} Watch
 * @property {IntersectionObserverCallback} callback
 * @property {IntersectionObserverInit} options
 * @property {Element[]} targets
 * @property {boolean} live
 */

/** Every IntersectionObserver the runtime made, in order: happy-dom lays nothing out. */
let watches = /** @type {Watch[]} */ ([]);
window.IntersectionObserver = /** @type {typeof IntersectionObserver} */ (
  /** @type {unknown} */ (
    class {
      /**
       * @param {IntersectionObserverCallback} callback
       * @param {IntersectionObserverInit} options
       */
      constructor(callback, options) {
        this.watch = { callback, options, targets: /** @type {Element[]} */ ([]), live: true };
        watches.push(this.watch);
      }

      /** @param {Element} el */
      observe(el) {
        this.watch.targets.push(el);
      }

      disconnect() {
        this.watch.live = false;
      }
    }
  )
);

/**
 * @pre the runtime observes el.
 * @post Reports el's last observer an entry: how much of it is inside the observed area, its top and bottom, and the
 *       area's (the viewport's, cut at the line it sticks at).
 * @param {Element} el
 * @param {{ ratio: number, top: number, bottom: number, areaTop: number, areaBottom: number }} at
 * @returns {void}
 */
function report(el, at) {
  const watch = [...watches].reverse().find((w) => w.live && w.targets.includes(el));
  watch?.callback(
    [/** @type {IntersectionObserverEntry} */ (/** @type {unknown} */ ({ target: el, intersectionRatio: at.ratio, boundingClientRect: { top: at.top, bottom: at.bottom }, rootBounds: { top: at.areaTop, bottom: at.areaBottom } }))],
    /** @type {IntersectionObserver} */ (/** @type {unknown} */ (null)),
  );
}

beforeEach(() => {
  frames = [];
  vi.spyOn(window, 'requestAnimationFrame').mockImplementation((run) => {
    frames.push(run);
    return frames.length;
  });
});

afterEach(() => {
  flush();
  reset();
  watches = [];
  scrollTo(0);
  vi.restoreAllMocks();
});

/**
 * @pre none.
 * @post The window reports scrollY y, and a scroll event went out.
 * @param {number} y
 * @returns {void}
 */
function scrollTo(y) {
  Object.defineProperty(window, 'scrollY', { value: y, configurable: true });
  window.dispatchEvent(new Event('scroll'));
}

describe('a sticky element is marked while it sticks (HOOKS.md §15)', () => {
  it('observes it 1 px inside its top, and marks it while that line cuts it', () => {
    mount('<div data-fl-sticky style="position: sticky; top: 24px"></div>');
    const el = /** @type {HTMLElement} */ ($$('[data-fl-sticky]')[0]);
    init();

    expect(watches).toHaveLength(1);
    expect(watches[0]?.options.rootMargin).toBe('-25px 0px 100000px 0px');
    report(el, { ratio: 1, top: 300, bottom: 360, areaTop: 25, areaBottom: 100800 });
    expect(el.hasAttribute('data-fl-stuck')).toBe(false);
    scrollTo(400);
    report(el, { ratio: 0.98, top: 24, bottom: 84, areaTop: 25, areaBottom: 100800 });
    expect(el.hasAttribute('data-fl-stuck')).toBe(true);
    report(el, { ratio: 1, top: 200, bottom: 260, areaTop: 25, areaBottom: 100800 });
    expect(el.hasAttribute('data-fl-stuck')).toBe(false);
  });

  it('is not stuck where it sits at its line before the page scrolls, as a header at the top does, and is once it scrolls', () => {
    mount('<div data-fl-sticky style="position: sticky; top: 0px"></div>');
    const el = /** @type {HTMLElement} */ ($$('[data-fl-sticky]')[0]);
    init();
    // At the top of the page its own place is its line: cut by 1 px, yet not stuck.
    report(el, { ratio: 0.98, top: 0, bottom: 64, areaTop: 1, areaBottom: 100800 });
    expect(el.hasAttribute('data-fl-stuck')).toBe(false);
    // Scrolling keeps it at its line, which no observer reports: the scroll does.
    scrollTo(120);
    expect(el.hasAttribute('data-fl-stuck')).toBe(true);
    scrollTo(0);
    expect(el.hasAttribute('data-fl-stuck')).toBe(false);
  });

  it('observes one stuck to the bottom 1 px inside its bottom', () => {
    mount('<div data-fl-sticky style="position: sticky; bottom: 0px"></div>');
    const el = /** @type {HTMLElement} */ ($$('[data-fl-sticky]')[0]);
    init();

    expect(watches[0]?.options.rootMargin).toBe('100000px 0px -1px 0px');
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 5000, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
    report(el, { ratio: 0.97, top: 740, bottom: 800, areaTop: -100000, areaBottom: 799 });
    expect(el.hasAttribute('data-fl-stuck')).toBe(true);
    // At the end of the page its own place is its line again.
    scrollTo(4200);
    expect(el.hasAttribute('data-fl-stuck')).toBe(false);
  });

  it('leaves alone an element that does not stick at this width, and observes it once it does', () => {
    mount('<div data-fl-sticky style="position: relative; top: 0px"></div>');
    const el = /** @type {HTMLElement} */ ($$('[data-fl-sticky]')[0]);
    el.setAttribute('data-fl-stuck', '');
    init();

    expect(watches).toHaveLength(0);
    expect(el.hasAttribute('data-fl-stuck')).toBe(false);
    /** @type {HTMLElement} */ (el).style.position = 'sticky';
    window.dispatchEvent(new Event('resize'));
    flush();
    expect(watches).toHaveLength(1);
  });

  it('debounces resize with requestAnimationFrame so multiple resizes re-observe once per frame', () => {
    mount('<div data-fl-sticky style="position: sticky; top: 24px"></div>');
    init();
    expect(watches).toHaveLength(1);

    window.dispatchEvent(new Event('resize'));
    window.dispatchEvent(new Event('resize'));
    window.dispatchEvent(new Event('resize'));
    expect(frames).toHaveLength(1);
    expect(watches).toHaveLength(1);

    flush();
    expect(watches).toHaveLength(2);
    expect(watches.filter((w) => w.live)).toHaveLength(1);
  });

  it('observes again at the new line when the header\'s offset changes, and once per element however often init runs', () => {
    mount('<div data-fl-sticky style="position: sticky; top: 64px"></div>');
    init();
    init();
    expect(watches.filter((w) => w.live)).toHaveLength(1);
    /** @type {HTMLElement} */ ($$('[data-fl-sticky]')[0]).style.top = '0px';
    document.dispatchEvent(new Event(HEADER_OFFSET_EVENT));

    expect(watches.filter((w) => w.live)).toHaveLength(1);
    expect(watches.at(-1)?.options.rootMargin).toBe('-1px 0px 100000px 0px');
  });
});
