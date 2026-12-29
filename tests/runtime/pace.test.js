// @vitest-environment happy-dom
import { Window } from 'happy-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { bindPace, glideTo, paceOf, step } from '../../resources/runtime/pace.js';
import { $, mount, reset } from './fixtures.js';

// The Brand's scroll speed (HOOKS.md §26, docs/specs/MOTION-SYSTEM.md §7.3): a mouse wheel glides the page at the pace the
// Brand writes on the root. happy-dom lays nothing out and scrolls nothing: the page's height, its scroll, the media
// queries and the frames are stubbed, the frames run one by one.

/** @type {Map<string, { matches: boolean, listeners: Array<() => void>, addEventListener: (type: string, listener: () => void) => void }>} */
const queries = new Map();
/**
 * @pre none.
 * @post Returns the stub of query, the same one each time, so a listener the runtime adds once hears every test's change.
 * @param {string} query
 */
function media(query) {
  if (!queries.has(query)) {
    const list = { matches: false, listeners: /** @type {Array<() => void>} */ ([]), addEventListener: (/** @type {string} */ _type, /** @type {() => void} */ listener) => list.listeners.push(listener) };
    queries.set(query, list);
  }
  return /** @type {NonNullable<ReturnType<typeof queries.get>>} */ (queries.get(query));
}
window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (media));

/** @type {Map<number, FrameRequestCallback>} */
let frames = new Map();
let nextFrame = 1;
/** @type {Array<ScrollToOptions>} */
let writes = [];

/**
 * @pre none.
 * @post Runs the frames requested so far, once each; returns how many ran.
 * @returns {number}
 */
function tick() {
  const due = [...frames];
  frames = new Map();
  for (const [, callback] of due) {
    callback(0);
  }
  return due.length;
}

/**
 * @pre none.
 * @post Runs frames until none is requested, at most 200; returns how many ran.
 * @returns {number}
 */
function settle() {
  let count = 0;
  while (tick() > 0 && count < 200) {
    count += 1;
  }
  return count;
}

/**
 * @pre none.
 * @post The page stands at y.
 * @param {number} y
 * @returns {void}
 */
function at(y) {
  Object.defineProperty(window, 'scrollY', { value: y, configurable: true });
}

/**
 * @pre el is an element of the page.
 * @post Dispatches a cancelable wheel event on it, returns whether the runtime prevented it.
 * @param {Element} el
 * @param {WheelEventInit} init
 * @returns {boolean}
 */
function wheel(el, init) {
  const event = new WheelEvent('wheel', { bubbles: true, cancelable: true, ...init });
  // happy-dom's WheelEvent is a UIEvent, not a MouseEvent as a browser's, and drops the modifier keys.
  for (const key of /** @type {const} */ (['ctrlKey', 'shiftKey'])) {
    Object.defineProperty(event, key, { value: init[key] ?? false });
  }
  el.dispatchEvent(event);
  return event.defaultPrevented;
}

beforeEach(() => {
  Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
  Object.defineProperty(document.documentElement, 'scrollHeight', { value: 2800, configurable: true });
  at(0);
  frames = new Map();
  writes = [];
  window.requestAnimationFrame = (callback) => {
    frames.set(nextFrame, callback);
    return nextFrame++;
  };
  window.cancelAnimationFrame = (id) => {
    frames.delete(id);
  };
  window.scrollTo = /** @type {typeof window.scrollTo} */ ((/** @type {ScrollToOptions} */ options) => {
    writes.push(options);
    at(options.top ?? 0);
  });
  media('(pointer: fine)').matches = true;
  media('(prefers-reduced-motion: reduce)').matches = false;
  document.documentElement.style.setProperty('--fl-sys-pace', '0.5');
});

afterEach(() => {
  settle();
  reset();
  document.documentElement.style.removeProperty('--fl-sys-pace');
  document.documentElement.style.removeProperty('overflow-y');
});

describe('the pace the Brand gives the wheel (HOOKS.md §26)', () => {
  it('reads the pace on the root, and none without it, out of range or under reduced motion', () => {
    expect(paceOf(document)).toBe(0.5);
    document.documentElement.style.setProperty('--fl-sys-pace', '1');
    expect(paceOf(document)).toBeNull();
    document.documentElement.style.removeProperty('--fl-sys-pace');
    expect(paceOf(document)).toBeNull();
    document.documentElement.style.setProperty('--fl-sys-pace', '0.16');
    media('(prefers-reduced-motion: reduce)').matches = true;
    expect(paceOf(document)).toBeNull();
  });

  it('covers its share of the way left each frame, normalized by dt across refresh rates, and lands under 0.6 px from where it heads', () => {
    expect(step(0, 100, 0.16)).toBeCloseTo(16);
    expect(step(99.3, 100, 0.16)).toBe(100);
    // Two 120 Hz frames (8.333 ms each) cover the exact same distance as one 60 Hz frame.
    const halfFrame = 1000 / 120;
    const afterOne = step(0, 100, 0.5, halfFrame);
    expect(step(afterOne, 100, 0.5, halfFrame)).toBeCloseTo(50);
  });

  it('does not attach a non-passive wheel listener when --fl-sys-pace is inactive, and attaches once it becomes active', () => {
    const other = new Window();
    const listen = vi.spyOn(other, 'addEventListener');
    const doc = /** @type {Document} */ (/** @type {unknown} */ (other.document));
    bindPace(doc);
    expect(listen).not.toHaveBeenCalled();

    other.document.documentElement.style.setProperty('--fl-sys-pace', '0.5');
    bindPace(doc);
    expect(listen.mock.calls.some(([type, , opts]) => type === 'wheel' && /** @type {AddEventListenerOptions} */ (opts)?.passive === false)).toBe(true);
    other.close();
  });

  it('normalizes steer() steps by frame timestamp so 120Hz matches 60Hz', () => {
    mount('<main id="page">Text</main>');
    init();
    const now = vi.spyOn(performance, 'now').mockReturnValue(1000);
    glideTo(document, 100);
    const runFrame = (/** @type {number} */ t) => {
      const due = [...frames];
      frames = new Map();
      for (const [, cb] of due) {
        cb(t);
      }
    };
    runFrame(1000 + 1000 / 120);
    runFrame(1000 + 1000 / 60);
    expect(writes.at(-1)?.top).toBeCloseTo(50);
    now.mockRestore();
  });

  it('leaves trackpad smooth/inertia gestures (small pixel deltas, fractional deltas, or 2-axis pixel scrolls) to the browser', () => {
    mount('<main id="page">Text</main>');
    init();

    expect(wheel($('#page'), { deltaY: 12 })).toBe(false);
    expect(wheel($('#page'), { deltaY: -8 })).toBe(false);
    expect(wheel($('#page'), { deltaY: 42.5 })).toBe(false);
    expect(wheel($('#page'), { deltaY: 60, deltaX: 2 })).toBe(false);
    expect(frames.size).toBe(0);
  });

  it('takes a turn of the wheel and glides the page there, each step instant whatever the site\'s scroll-behavior', () => {
    mount('<main id="page">Text</main>');
    init();

    expect(wheel($('#page'), { deltaY: 100 })).toBe(true);
    expect(writes).toEqual([]);
    tick();
    expect(writes).toEqual([{ top: 50, behavior: 'instant' }]);
    settle();
    expect(window.scrollY).toBe(100);
    expect(frames.size).toBe(0);
  });

  it('adds a turn to where a glide heads, counts a line 16 px, and keeps within the page', () => {
    mount('<main id="page">Text</main>');
    init();

    wheel($('#page'), { deltaY: 100 });
    wheel($('#page'), { deltaY: 3, deltaMode: 1 });
    settle();
    expect(window.scrollY).toBe(148);

    wheel($('#page'), { deltaY: 100000 });
    settle();
    expect(window.scrollY).toBe(2000);
  });

  it('leaves a pinch, a sideways scroll, a coarse pointer, an open dialog and a locked page to the browser', () => {
    mount('<main id="page">Text</main>');
    init();

    expect(wheel($('#page'), { deltaY: 100, ctrlKey: true })).toBe(false);
    expect(wheel($('#page'), { deltaY: 100, shiftKey: true })).toBe(false);
    expect(wheel($('#page'), { deltaY: 20, deltaX: 100 })).toBe(false);
    media('(pointer: fine)').matches = false;
    expect(wheel($('#page'), { deltaY: 100 })).toBe(false);
    media('(pointer: fine)').matches = true;
    document.documentElement.style.setProperty('overflow-y', 'hidden');
    expect(wheel($('#page'), { deltaY: 100 })).toBe(false);
    document.documentElement.style.removeProperty('overflow-y');
    mount('<dialog open>Popup</dialog>');
    expect(wheel($('#page'), { deltaY: 100 })).toBe(false);
    expect(frames.size).toBe(0);
  });

  it('leaves the wheel to an element under it that can still scroll that way, and takes it once that one is at its end', () => {
    mount('<div id="list" style="overflow-y: auto"><p id="item">Item</p></div>');
    init();
    const list = $('#list');
    Object.defineProperty(list, 'scrollHeight', { value: 500, configurable: true });
    Object.defineProperty(list, 'clientHeight', { value: 100, configurable: true });

    expect(wheel($('#item'), { deltaY: 100 })).toBe(false);
    list.scrollTop = 400;
    expect(wheel($('#item'), { deltaY: 100 })).toBe(true);
  });

  it('leaves the wheel to the browser under reduced motion', () => {
    mount('<main id="page">Text</main>');
    init();
    media('(prefers-reduced-motion: reduce)').matches = true;

    expect(wheel($('#page'), { deltaY: 100 })).toBe(false);
  });

  it('ends the glide where the page stands on a scroll it did not make, a pointer pressed, a key or a change to reduced motion', () => {
    mount('<main id="page">Text</main>');
    init();
    const ends = [
      () => {
        at(700);
        window.dispatchEvent(new Event('scroll'));
      },
      () => $('#page').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true })),
      () => $('#page').dispatchEvent(new KeyboardEvent('keydown', { bubbles: true, key: 'End' })),
      () => {
        media('(prefers-reduced-motion: reduce)').matches = true;
        media('(prefers-reduced-motion: reduce)').listeners.forEach((listener) => listener());
        media('(prefers-reduced-motion: reduce)').matches = false;
      },
    ];
    for (const end of ends) {
      at(0);
      wheel($('#page'), { deltaY: 400 });
      tick();
      expect(window.scrollY).toBe(200);
      // The scroll its own step makes goes on.
      window.dispatchEvent(new Event('scroll'));
      tick();
      expect(window.scrollY).toBe(300);
      end();
      const before = writes.length;
      settle();
      expect(writes.length).toBe(before);
    }
  });

  it('glides to a top a link asks for as a wheel glides, within the page, until a press ends it; not without a pace', () => {
    mount('<p>Page</p>');
    init();
    expect(glideTo(document, 1500)).toBe(true);
    tick();
    tick();
    expect(writes.map((w) => w.top)).toEqual([750, 1125]);
    window.dispatchEvent(new Event('pointerdown'));
    expect(settle()).toBe(0);

    expect(glideTo(document, 9000)).toBe(true);
    settle();
    expect(writes.at(-1)?.top).toBe(2000);

    document.documentElement.style.removeProperty('--fl-sys-pace');
    expect(glideTo(document, 0)).toBe(false);
  });
});
