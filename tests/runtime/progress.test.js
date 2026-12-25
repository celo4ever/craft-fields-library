// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { percentText, scrollAt, scrollProgress } from '../../resources/runtime/progress.js';
import { $, mount, reset } from './fixtures.js';

// The Brand's scroll indicator (HOOKS.md §25, docs/specs/MOTION-SYSTEM.md §7.2) follows how far the page has scrolled.
// happy-dom lays nothing out: the page's height and its scroll are stubbed.

const INDICATOR = '<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-fill"></span></div>';
const PERCENT = '<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true" id="pct"><span class="fl-sys-progress-text" data-fl-scroll-percent>00%</span></div>';

/**
 * @pre none.
 * @post The page is height px tall and scrolled to y, in an 800 px viewport.
 * @param {number} height
 * @param {number} y
 * @returns {void}
 */
function page(height, y) {
  Object.defineProperty(document.documentElement, 'scrollHeight', { value: height, configurable: true });
  Object.defineProperty(window, 'scrollY', { value: y, configurable: true });
}

beforeEach(() => {
  Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
  window.requestAnimationFrame = (callback) => {
    callback(0);
    return 0;
  };
});

afterEach(() => {
  reset();
  page(0, 0);
});

describe('the scroll indicator (HOOKS.md §25)', () => {
  it('measures the scroll over the height the page can scroll, 0 for a page that cannot', () => {
    page(2800, 500);
    expect(scrollProgress(document)).toBe(0.25);
    page(2800, 2400);
    expect(scrollProgress(document)).toBe(1);
    page(600, 0);
    expect(scrollProgress(document)).toBe(0);
  });

  it('writes whole percents of at least two digits', () => {
    expect([0, 0.08, 0.5, 0.996, 1].map(percentText)).toEqual(['00%', '08%', '50%', '100%', '100%']);
  });

  it('gives every indicator the progress as the page loads and as it scrolls, and the percentage its text', () => {
    page(2800, 0);
    mount(INDICATOR + PERCENT);
    init();
    const bar = /** @type {HTMLElement} */ (document.querySelector('[data-fl-scroll-progress]'));
    expect(bar.style.getPropertyValue('--fl-scroll-progress')).toBe('0.0000');

    page(2800, 1000);
    window.dispatchEvent(new Event('scroll'));
    expect(bar.style.getPropertyValue('--fl-scroll-progress')).toBe('0.5000');
    expect($('#pct').style.getPropertyValue('--fl-scroll-progress')).toBe('0.5000');
    expect($('#pct [data-fl-scroll-percent]').textContent).toBe('50%');
  });

  it('stops following an indicator taken off the page', () => {
    page(2800, 0);
    const host = mount(INDICATOR);
    init();
    const bar = /** @type {HTMLElement} */ (host.firstElementChild);
    host.remove();
    page(2800, 1000);
    window.dispatchEvent(new Event('scroll'));

    expect(bar.style.getPropertyValue('--fl-scroll-progress')).toBe('0.0000');
  });

  it('scrolls the page to the share of the rail under a press, follows a drag, and lets go with the press', () => {
    page(2800, 0);
    const host = mount(INDICATOR);
    init();
    const rail = /** @type {HTMLElement} */ (host.firstElementChild);
    // The rail stands 100 px tall from 300 px down the viewport.
    rail.getBoundingClientRect = () => /** @type {DOMRect} */ ({ top: 300, height: 100, bottom: 400, left: 0, right: 3, width: 3, x: 0, y: 300 });
    /** @type {number[]} */
    const tops = [];
    window.scrollTo = /** @type {typeof window.scrollTo} */ ((/** @type {ScrollToOptions} */ to) => tops.push(Number(to.top)));
    const press = (/** @type {string} */ type, /** @type {number} */ y, button = 0) => rail.dispatchEvent(new PointerEvent(type, { clientY: y, button, bubbles: true, cancelable: true }));

    expect(scrollAt(document, 0.25)).toBe(500);
    press('pointerdown', 325);
    expect([tops, rail.hasAttribute('data-fl-dragging')]).toEqual([[500], true]);
    press('pointermove', 375);
    press('pointermove', 450);
    expect(tops).toEqual([500, 1500, 2000]);
    press('pointerup', 450);
    press('pointermove', 300);
    expect([tops.length, rail.hasAttribute('data-fl-dragging')]).toEqual([3, false]);

    // A secondary button leaves the page where it is.
    press('pointerdown', 350, 2);
    expect([tops.length, rail.hasAttribute('data-fl-dragging')]).toEqual([3, false]);
  });
});
