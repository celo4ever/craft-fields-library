// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, mount, reset } from './fixtures.js';

// Motion (HOOKS.md §19, docs/specs/MOTION.md): an element whose motion plays When in view waits for the visitor to scroll
// to it. happy-dom has no layout, so the observer is replaced and its entries handed in.

/**
 * The observers' callbacks: the runtime makes one per document and keeps it, so the first test's serves every test.
 * @type {Array<(entries: Array<{ target: Element, isIntersecting: boolean }>) => void>}
 */
const observers = [];
/** @type {Element[]} */
let watched = [];

beforeEach(() => {
  watched = [];
  vi.stubGlobal('IntersectionObserver', class {
    /** @param {(entries: Array<{ target: Element, isIntersecting: boolean }>) => void} callback */
    constructor(callback) {
      observers.push(callback);
    }
    /** @param {Element} el */
    observe(el) {
      watched.push(el);
    }
    /** @param {Element} el */
    unobserve(el) {
      watched = watched.filter((w) => w !== el);
    }
  });
});

afterEach(() => {
  reset();
  vi.unstubAllGlobals();
});

describe('a motion played When in view (HOOKS.md §19)', () => {
  it('marks the page ready and an element in view once it scrolls into view, then stops watching it', () => {
    mount('<p class="fl-motion-rise fl-motion-on-view" data-fl-motion>Rise</p><p class="fl-motion-rise">Now</p>');
    init();
    const el = $('[data-fl-motion]');

    expect(document.documentElement.hasAttribute('data-fl-motion-ready')).toBe(true);
    expect(watched).toContain(el);
    expect(el.hasAttribute('data-fl-in-view')).toBe(false);

    observers.at(-1)?.([{ target: el, isIntersecting: false }]);
    expect(el.hasAttribute('data-fl-in-view')).toBe(false);
    observers.at(-1)?.([{ target: el, isIntersecting: true }]);
    expect(el.hasAttribute('data-fl-in-view')).toBe(true);
    expect(watched).not.toContain(el);
  });

  it('sets up an element once, however often init runs', () => {
    mount('<p data-fl-motion>Rise</p>');
    init();
    init();

    expect(watched.filter((w) => w === $('[data-fl-motion]'))).toHaveLength(1);
  });

  it('takes an element first seen out of view back to its first keyframe, once, and leaves one seen in view as it is (R12)', () => {
    mount('<p data-fl-motion>Below</p><p data-fl-motion>Above</p>');
    init();
    const items = document.querySelectorAll('[data-fl-motion]');
    const below = /** @type {Element} */ (items[0]);
    const above = /** @type {Element} */ (items[1]);
    // A motion the stylesheet started before the script ran, as a slow network may deliver it.
    const animation = (/** @type {Element} */ el) => {
      const played = { currentTime: 480 };
      Object.assign(el, { getAnimations: () => [played] });
      return played;
    };
    const belowMotion = animation(below);
    const aboveMotion = animation(above);

    observers.at(-1)?.([{ target: below, isIntersecting: false }, { target: above, isIntersecting: true }]);
    expect(belowMotion.currentTime).toBe(0);
    expect(aboveMotion.currentTime).toBe(480);

    belowMotion.currentTime = 120;
    observers.at(-1)?.([{ target: below, isIntersecting: false }]);
    expect(belowMotion.currentTime).toBe(120);
  });

  it('rewinds animations on split char/word descendants (getAnimations({ subtree: true })) for titleEntrance', () => {
    mount('<h2 data-fl-motion><span class="fl-sys-w"><span class="fl-sys-c">Hi</span></span></h2>');
    init();
    const heading = $('[data-fl-motion]');
    const charAnim = { currentTime: 320 };
    const getAnimations = vi.fn(() => [charAnim]);
    Object.assign(heading, { getAnimations });

    observers.at(-1)?.([{ target: heading, isIntersecting: false }]);
    expect(getAnimations).toHaveBeenCalledWith({ subtree: true });
    expect(charAnim.currentTime).toBe(0);
  });

  it('counts a staggered item from the first of its list to come into view with it, and leaves an unstaggered one unindexed', () => {
    mount(`
      <ul><li class="fl-motion-stagger-brand" data-fl-motion>1</li><li class="fl-motion-stagger-brand" data-fl-motion>2</li>
        <li class="fl-motion-stagger-brand" data-fl-motion>3</li><li class="fl-motion-stagger-brand" data-fl-motion>4</li></ul>
      <ol><li class="fl-motion-stagger-60" data-fl-motion>a</li><li class="fl-motion-stagger-60" data-fl-motion>b</li></ol>
      <p data-fl-motion>Alone</p>`);
    init();
    const ulItems = document.querySelectorAll('ul > li');
    const olItems = document.querySelectorAll('ol > li');
    const one = /** @type {Element} */ (ulItems[0]);
    const two = /** @type {Element} */ (ulItems[1]);
    const three = /** @type {Element} */ (ulItems[2]);
    const four = /** @type {Element} */ (ulItems[3]);
    const a = /** @type {Element} */ (olItems[0]);
    const b = /** @type {Element} */ (olItems[1]);
    const alone = $('p');
    const index = (/** @type {Element} */ el) => /** @type {HTMLElement} */ (el).style.getPropertyValue('--fl-motion-index');

    // A list scrolled to partway: its third and fourth items enter first, each list counted on its own.
    observers.at(-1)?.([
      { target: one, isIntersecting: false }, { target: two, isIntersecting: false }, { target: three, isIntersecting: true },
      { target: four, isIntersecting: true }, { target: a, isIntersecting: true }, { target: b, isIntersecting: true },
      { target: alone, isIntersecting: true },
    ]);
    expect([index(three), index(four), index(a), index(b)]).toEqual(['0', '1', '0', '1']);
    expect(index(alone)).toBe('');
    expect(alone.getAttribute('style')).toBeNull();

    // Scrolled back up, the first two enter together and count from 0 again.
    observers.at(-1)?.([{ target: one, isIntersecting: true }, { target: two, isIntersecting: true }]);
    expect([index(one), index(two)]).toEqual(['0', '1']);
  });

  it('counts the pictures and blocks the Brand\'s reveal brings into view together across the page, one in each card', () => {
    mount(`
      <ul><li><img class="fl-role-media" data-fl-motion alt=""></li><li><img class="fl-role-media" data-fl-motion alt=""></li>
        <li><img class="fl-role-media" data-fl-motion alt=""></li></ul>
      <div><article class="fl-role-block" data-fl-motion>Design</article><article class="fl-role-block" data-fl-motion>Import</article></div>
      <ol><li class="fl-motion-stagger-1" data-fl-motion>One</li><li class="fl-motion-stagger-1" data-fl-motion>Two</li></ol>
      <p class="fl-role-item" data-fl-motion>Hover only</p>`);
    init();
    const parts = [...document.querySelectorAll('img, article')];
    const listed = [...document.querySelectorAll('ol > li')];
    const item = $('p');
    const index = (/** @type {Element} */ el) => /** @type {HTMLElement} */ (el).style.getPropertyValue('--fl-motion-index');

    observers.at(-1)?.([...parts, ...listed, item].map((target) => ({ target, isIntersecting: true })));
    expect(parts.map(index)).toEqual(['0', '1', '2', '3', '4']);
    expect(listed.map(index)).toEqual(['0', '1']);
    expect(index(item)).toBe('');
  });
});
