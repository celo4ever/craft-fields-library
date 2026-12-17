// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { initHandOff } from '../../resources/runtime/hand-off.js';
import { $, mount, reset } from './fixtures.js';

// Colour from the Section before (HOOKS.md §21, docs/specs/MOTION.md): a Section that hands off shows the colours of the
// Section before while its top is below the middle of the viewport. happy-dom has no layout, so the observer is
// replaced and its entries handed in; its window is 768 px high.

/**
 * The observers made, with their options: the runtime makes one per document and keeps it, so the first test's serves
 * every test.
 * @type {Array<{ callback: (entries: Array<{ target: Element, isIntersecting: boolean, boundingClientRect: { top: number } }>) => void, options: IntersectionObserverInit }>}
 */
const observers = [];
/** @type {Element[]} */
let watched = [];

/**
 * @pre init has run on a page holding el, with the stub in place.
 * @post The observer has reported el, intersecting or not, its top at top px.
 * @param {Element} el
 * @param {boolean} isIntersecting
 * @param {number} top
 * @returns {string | null} el's data-fl-hand after the report
 */
function report(el, isIntersecting, top) {
  observers[0]?.callback([{ target: el, isIntersecting, boundingClientRect: { top } }]);
  return el.getAttribute('data-fl-hand');
}

beforeEach(() => {
  watched = [];
  vi.stubGlobal('IntersectionObserver', class {
    /**
     * @param {(entries: Array<{ target: Element, isIntersecting: boolean, boundingClientRect: { top: number } }>) => void} callback
     * @param {IntersectionObserverInit} options
     */
    constructor(callback, options) {
      observers.push({ callback, options });
    }
    /** @param {Element} el */
    observe(el) {
      watched.push(el);
    }
  });
});

afterEach(() => {
  reset();
  vi.unstubAllGlobals();
});

describe('a Section whose colours come from the Section before (HOOKS.md §21)', () => {
  it('watches each Section that hands off once, however often init runs, with a root that ends at the middle of the viewport', () => {
    mount('<section class="fl-hand-off" data-fl-before="dark">A</section><section class="fl-hand-off" data-fl-before="none">B</section><section>C</section>');
    init();
    init();

    expect(watched).toEqual([$('[data-fl-before="dark"]')]);
    expect(observers).toHaveLength(1);
    expect(observers[0]?.options).toEqual({ rootMargin: '100000px 0px -50% 0px', threshold: 0 });
    expect($('[data-fl-before="dark"]').hasAttribute('data-fl-hand')).toBe(false);
  });

  it('shows its own colours at load wherever it is on screen, and the colours before only off screen below', () => {
    mount('<section data-fl-before="dark" id="above">A</section><section data-fl-before="dark" id="lower">B</section><section data-fl-before="dark" id="below">C</section>');
    initHandOff(document);

    expect(report($('#above'), true, 120)).toBe('own');
    // Its top between the middle and the bottom: it reads own, and stays so until it goes back below the line.
    expect(report($('#lower'), false, 600)).toBe('own');
    expect(report($('#below'), false, 900)).toBe('before');
  });

  it('takes the colours before as its top goes below the middle and its own as it crosses back, a jump past it included', () => {
    mount('<section data-fl-before="tinted" id="s">A</section>');
    initHandOff(document);

    expect(report($('#s'), false, 600)).toBe('own');
    expect(report($('#s'), true, 380)).toBe('own');
    expect(report($('#s'), false, 400)).toBe('before');
    expect(report($('#s'), true, 300)).toBe('own');
    expect(report($('#s'), false, 2000)).toBe('before');
    // An anchor that carries the whole Section above the viewport in one frame: it still intersects the root above.
    expect(report($('#s'), true, -3000)).toBe('own');
  });

  it('marks nothing where the document cannot watch, so each Section shows its own colours', () => {
    const doc = document.implementation.createHTMLDocument('');
    doc.body.innerHTML = '<section data-fl-before="dark">A</section>';
    const count = observers.length;
    initHandOff(doc);

    expect(observers).toHaveLength(count);
    expect(doc.querySelector('section')?.hasAttribute('data-fl-hand')).toBe(false);
  });
});
