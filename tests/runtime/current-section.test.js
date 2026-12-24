// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, $$, mount, reset } from './fixtures.js';

// A menu link the Brand marks as the current one (HOOKS.md §27, docs/specs/MOTION-SYSTEM.md §7.4): of a nav's links to
// the page's Sections, the one to the Section in view carries aria-current="true", and a link to the page itself
// aria-current="page". happy-dom lays nothing out: each Section's top is stubbed.

const ANCHORS = ['features', 'pricing', 'faq'];

/**
 * @pre none.
 * @post Mounts a nav whose links the Brand marks, to the page itself, to another page and to three Sections written as the
 *       site-wide header writes them (/#id), a link to the last Section the Brand does not mark, and the Sections, whose
 *       tops the returned setter moves.
 * @returns {(tops: number[]) => void}
 */
function mountMenu() {
  const links = ANCHORS.map((anchor) => `<a href="/#${anchor}" data-fl-current>${anchor}</a>`).join('');
  mount(`<nav><a href="/" id="home" data-fl-current>Home</a><a href="/docs" id="docs" data-fl-current>Docs</a>${links}<a href="#faq" id="plain">FAQ</a></nav>`
    + ANCHORS.map((anchor) => `<section id="${anchor}"></section>`).join(''));
  return (tops) => {
    ANCHORS.forEach((anchor, i) => {
      $(`#${anchor}`).getBoundingClientRect = () => /** @type {DOMRect} */ ({ top: tops[i] ?? 0 });
    });
  };
}

/**
 * @pre a menu is mounted.
 * @post Returns the hrefs of the links marked aria-current="true".
 * @returns {string[]}
 */
function current() {
  return $$('[aria-current="true"]').map((link) => link.getAttribute('href') ?? '');
}

beforeEach(() => {
  history.replaceState(null, '', '/');
  Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
  window.requestAnimationFrame = (callback) => {
    callback(0);
    return 0;
  };
  document.documentElement.style.setProperty('scroll-padding-top', '64px');
});

afterEach(() => {
  reset();
  document.documentElement.style.removeProperty('scroll-padding-top');
  vi.restoreAllMocks();
});

describe('a menu link the Brand marks as current (HOOKS.md §27)', () => {
  it('marks the link to the page itself as the page, once, and leaves a link to another page alone', () => {
    const tops = mountMenu();
    tops([400, 1200, 2000]);
    init();

    expect($('#home').getAttribute('aria-current')).toBe('page');
    expect($('#docs').hasAttribute('aria-current')).toBe(false);
  });

  it('takes a link to a Section of this page under another query for a link to another page', () => {
    mount('<nav><a href="/?ref=1#faq" id="query" data-fl-current>FAQ</a></nav><section id="faq"></section>');
    init();

    expect($('#query').hasAttribute('aria-current')).toBe(false);
  });

  it('keeps the aria-current a link already carries', () => {
    mount('<nav><a href="/" id="home" data-fl-current aria-current="location">Home</a></nav>');
    init();

    expect($('#home').getAttribute('aria-current')).toBe('location');
  });

  it('marks the link to the last Section whose top has reached the reading line, and moves it as the page scrolls', () => {
    const tops = mountMenu();
    tops([400, 1200, 2000]);
    init();
    // The line: 64 px of header, plus 8, plus a fifth of the 800 px viewport, 232 px.
    expect(current()).toEqual([]);

    tops([232, 1032, 1832]);
    window.dispatchEvent(new Event('scroll'));
    expect(current()).toEqual(['/#features']);

    tops([-900, 100, 900]);
    window.dispatchEvent(new Event('scroll'));
    expect(current()).toEqual(['/#pricing']);
  });

  it('marks only links the Brand flags, each nav on its own', () => {
    const tops = mountMenu();
    mount('<nav><a href="#pricing" id="second" data-fl-current>Pricing</a></nav>');
    tops([-900, 100, 900]);
    init();

    expect($('#plain').hasAttribute('aria-current')).toBe(false);
    expect(current()).toEqual(['/#pricing', '#pricing']);
  });

  it('leaves the table of contents\' marks as they were: an index still marks its link to the Section in view', () => {
    const tops = mountMenu();
    mount('<nav data-fl-toc><a href="#faq" data-fl-toc-link id="toc-faq">FAQ</a></nav>');
    tops([-2000, -1000, 100]);
    init();

    expect($('#toc-faq').getAttribute('aria-current')).toBe('true');
    expect(current()).toEqual(['/#faq', '#faq']);
  });
});
