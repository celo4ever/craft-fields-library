// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { percentText, scrollProgress } from '../../resources/runtime/progress.js';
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
});
