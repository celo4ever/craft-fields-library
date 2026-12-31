// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $$, mount, reset } from './fixtures.js';

// A table of contents (HOOKS.md §17, docs/specs/TOC.md) marks the link to the Section in view and scrolls a followed
// Section to just below the header and its own sticky bar. happy-dom lays nothing out: each Section's top is stubbed.

const ANCHORS = ['overview', 'pricing', 'faq'];

/**
 * @pre none.
 * @post Mounts an index of links to three Sections, inside a sticky bar 48 px tall when sticky, and the Sections, whose
 *       tops the returned setter moves.
 * @param {{ sticky?: boolean }} [options]
 * @returns {(tops: number[]) => void}
 */
function mountToc({ sticky = false } = {}) {
  const links = ANCHORS.map((anchor) => `<li><a href="#${anchor}" data-fl-toc-link>${anchor}</a></li>`).join('');
  const sections = ANCHORS.map((anchor) => `<section id="${anchor}"></section>`).join('');
  mount(`<section data-fl-sticky style="position: ${sticky ? 'sticky' : 'relative'}"><nav data-fl-toc><ol>${links}</ol></nav></section>${sections}`);
  const bar = /** @type {HTMLElement} */ ($$('[data-fl-sticky]')[0]);
  bar.getBoundingClientRect = () => /** @type {DOMRect} */ ({ top: 64, height: 48, bottom: 112 });
  return (tops) => {
    ANCHORS.forEach((anchor, i) => {
      const section = /** @type {HTMLElement} */ (document.getElementById(anchor));
      section.getBoundingClientRect = () => /** @type {DOMRect} */ ({ top: tops[i] ?? 0 });
    });
  };
}

/**
 * @pre an index is mounted.
 * @post Returns the anchors whose link is marked current.
 * @returns {string[]}
 */
function current() {
  return $$('[data-fl-toc-link][aria-current="true"]').map((link) => (link.getAttribute('href') ?? '').slice(1));
}

beforeEach(() => {
  Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
  window.requestAnimationFrame = (callback) => {
    callback(0);
    return 0;
  };
  // nav.js keeps the header's height here, even while the header hides on scroll.
  document.documentElement.style.setProperty('scroll-padding-top', '64px');
});

afterEach(() => {
  reset();
  document.documentElement.style.removeProperty('scroll-padding-top');
  vi.restoreAllMocks();
});

describe('a table of contents follows the page (HOOKS.md §17)', () => {
  it('marks no link while the first Section is below its reading line, then the last Section whose top has reached it', () => {
    const tops = mountToc();
    tops([400, 1200, 2000]);
    init();
    expect(current()).toEqual([]);

    // Its line is the header (64 px) plus 8, and the reading line a fifth of the 800 px viewport below it: 232 px.
    tops([230, 900, 1700]);
    window.dispatchEvent(new Event('scroll'));
    expect(current()).toEqual(['overview']);
    tops([-900, 200, 900]);
    window.dispatchEvent(new Event('scroll'));
    expect(current()).toEqual(['pricing']);
  });

  it('counts the sticky bar holding it in its line while the bar is sticky', () => {
    const tops = mountToc({ sticky: true });
    init();

    // 64 + 48 + 8 = 120, and 160 more: a Section at 270 px has reached it, one at 290 px not.
    tops([270, 900, 1700]);
    window.dispatchEvent(new Event('scroll'));
    expect(current()).toEqual(['overview']);
    tops([290, 900, 1700]);
    window.dispatchEvent(new Event('scroll'));
    expect(current()).toEqual([]);
  });

  it('scrolls a followed Section to its line; the page\'s smooth scroll does not also run, its other click handlers do', () => {
    const tops = mountToc({ sticky: true });
    tops([400, 1200, 2000]);
    init();
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
    const smooth = vi.spyOn(HTMLElement.prototype, 'scrollIntoView').mockImplementation(() => {});
    const other = vi.fn();
    document.addEventListener('click', other);
    window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (() => ({ matches: false })));

    $$('[data-fl-toc-link]')[1]?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

    expect(scrollTo).toHaveBeenCalledWith({ top: 1200 - 120, behavior: 'smooth' });
    expect(smooth).not.toHaveBeenCalled();
    expect(other).toHaveBeenCalledOnce();
    document.removeEventListener('click', other);
  });

  it('jumps without the smooth scroll under reduced motion', () => {
    const tops = mountToc();
    tops([400, 1200, 2000]);
    init();
    const scrollTo = vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
    window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (() => ({ matches: true })));

    $$('[data-fl-toc-link]')[2]?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

    expect(scrollTo).toHaveBeenCalledWith({ top: 2000 - 72, behavior: 'instant' });
  });
});

describe('a followed Section takes the focus and the address its fragment (launch bug R4)', () => {
  it('as the browser\'s own jump does', () => {
    history.replaceState(null, '', '/');
    const tops = mountToc();
    tops([400, 1200, 2000]);
    init();
    vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
    window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (() => ({ matches: false })));

    $$('[data-fl-toc-link]')[1]?.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));

    const anchor = /** @type {string} */ (ANCHORS[1]);
    const target = /** @type {HTMLElement} */ (document.getElementById(anchor));
    expect(window.location.hash).toBe(`#${anchor}`);
    expect(document.activeElement).toBe(target);
  });
});

describe('a table of contents at the page\'s edges (launch bugs R6, R11)', () => {
  /**
   * @pre none.
   * @post The window is scrolled to y of a page height tall in an 800 px viewport.
   * @param {number} y
   * @param {number} height
   * @returns {void}
   */
  function scrolled(y, height) {
    Object.defineProperty(window, 'scrollY', { value: y, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: height, configurable: true });
  }

  afterEach(() => {
    scrolled(0, 0);
  });

  it('marks the last Section at the bottom of the page, though its top never reaches the reading line', () => {
    const tops = mountToc();
    tops([-1500, -600, 500]);
    scrolled(1000, 1800);
    init();
    expect(current()).toEqual(['faq']);
  });

  it('skips a Section that doesn\'t render at this width, which would count as reached', () => {
    const tops = mountToc();
    tops([-900, 200, 0]);
    scrolled(400, 4000);
    const hidden = /** @type {HTMLElement} */ (document.getElementById('faq'));
    hidden.checkVisibility = () => false;
    init();
    expect(current()).toEqual(['pricing']);
  });

  it('stops following an index taken off the page', () => {
    const tops = mountToc();
    tops([230, 900, 1700]);
    init();
    expect(current()).toEqual(['overview']);
    const toc = /** @type {HTMLElement} */ ($$('[data-fl-toc]')[0]);
    toc.remove();

    tops([-900, 200, 900]);
    window.dispatchEvent(new Event('scroll'));

    expect($$('[data-fl-toc-link][aria-current="true"]', toc).map((link) => link.getAttribute('href'))).toEqual(['#overview']);
  });
});
