// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, mount, reset } from './fixtures.js';

// Motion (HOOKS.md §19, docs/specs/MOTION.md): an element whose motion plays When in view waits for the visitor to scroll
// to it. happy-dom has no layout, so the observer is replaced and its entries handed in.

/** @type {Array<(entries: Array<{ target: Element, isIntersecting: boolean }>) => void>} */
let observers = [];
/** @type {Element[]} */
let watched = [];

beforeEach(() => {
  observers = [];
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
});
