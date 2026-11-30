// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, keyActivate, marqueeHtml, mount, mouseClick, movePointer, reset } from './fixtures.js';

/**
 * @pre none.
 * @post window.matchMedia answers prefers-reduced-motion: reduce with reduce, and anything else with false.
 * @param {boolean} reduce
 * @returns {void}
 */
function reducedMotion(reduce) {
  window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (vi.fn((query) => ({
    matches: reduce && query.includes('prefers-reduced-motion: reduce'),
    media: query,
    addEventListener() {},
    removeEventListener() {},
  }))));
}

const state = () => $('[data-fl-marquee]').getAttribute('data-fl-marquee');
const control = () => $('[data-fl-marquee-control]');

beforeEach(() => {
  reset();
  reducedMotion(false);
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('a marquee (WCAG 2.2.2)', () => {
  it('stands still until the runtime shows its pause control, then moves', () => {
    mount(marqueeHtml());
    expect(state()).toBe('');
    expect(control().hidden).toBe(true);

    init(document);

    expect(control().hidden).toBe(false);
    expect(control().getAttribute('aria-pressed')).toBe('false');
    expect(state()).toBe('playing');
  });

  it('pauses and plays again from its control, by pointer and by keyboard', () => {
    mount(marqueeHtml());
    init(document);

    mouseClick(control());
    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(control().hasAttribute('data-fl-paused')).toBe(true);
    expect(state()).toBe('paused');

    keyActivate(control());
    expect(control().getAttribute('aria-pressed')).toBe('false');
    expect(control().hasAttribute('data-fl-paused')).toBe(false);
    expect(state()).toBe('playing');
  });

  it('stops while a mouse is over it, also over its control, and moves again once it leaves', () => {
    mount(marqueeHtml());
    init(document);
    const track = $('.track');

    movePointer(null, track);
    expect(state()).toBe('paused');
    movePointer(track, control());
    expect(state()).toBe('paused');
    movePointer(control(), null);
    expect(state()).toBe('playing');
  });

  it('keeps moving under a passing touch, which pauses it from its control instead', () => {
    mount(marqueeHtml());
    init(document);

    movePointer(null, $('.track'), 'touch');
    expect(state()).toBe('playing');
  });

  it('stops while focus is inside it on anything but its control, and moves again once focus leaves', () => {
    mount(marqueeHtml({ link: true }));
    init(document);
    const link = $('.logo');

    link.focus();
    expect(state()).toBe('paused');
    control().focus();
    expect(state()).toBe('playing');
    link.focus();
    link.blur();
    expect(state()).toBe('playing');
  });

  it('holds the reader\'s pause once the pointer that pressed the control leaves', () => {
    mount(marqueeHtml());
    init(document);

    movePointer(null, control());
    mouseClick(control());
    movePointer(control(), null);
    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(state()).toBe('paused');
  });

  it('starts paused, its control pressed, when the reader asks for reduced motion, and plays when asked', () => {
    reducedMotion(true);
    mount(marqueeHtml());
    init(document);

    expect(control().hidden).toBe(false);
    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(state()).toBe('paused');

    mouseClick(control());
    expect(state()).toBe('playing');
  });

  it('keeps moving where its preset hides its control: hiding it is a look, not a pause', () => {
    mount(marqueeHtml());
    control().checkVisibility = () => false;
    init(document);

    expect(state()).toBe('playing');
    movePointer(null, $('.track'));
    expect(state()).toBe('paused');
  });

  it('keeps moving with its control left out, and stands still then when the reader asks for reduced motion', () => {
    mount(marqueeHtml({ control: false }));
    init(document);
    expect(state()).toBe('playing');

    reset();
    reducedMotion(true);
    mount(marqueeHtml({ control: false }));
    init(document);
    expect(state()).toBe('paused');
  });

  it('stands still under reduced motion where its preset hides its control, which starts pressed', () => {
    reducedMotion(true);
    mount(marqueeHtml());
    control().checkVisibility = () => false;
    init(document);

    expect(control().getAttribute('aria-pressed')).toBe('true');
    expect(state()).toBe('paused');
  });

  it('keeps the reader\'s pause, and a second init changes nothing', () => {
    mount(marqueeHtml());
    init(document);
    mouseClick(control());
    expect(state()).toBe('paused');

    init(document);
    expect(state()).toBe('paused');
    mouseClick(control());
    expect(control().getAttribute('aria-pressed')).toBe('false');
    expect(state()).toBe('playing');
  });

  it('starts a marquee inserted later when init runs on it, as the editor\'s server render does', () => {
    init(document);
    const host = mount(marqueeHtml());
    init(host);

    expect(state()).toBe('playing');
    mouseClick(control());
    expect(state()).toBe('paused');
  });
});

describe('a marquee\'s loop copies (launch bug R13)', () => {
  it('hides the list\'s second rendering from assistive technology and takes its links out of the Tab order', () => {
    const item = (/** @type {number} */ n) => `<div class="slot"><a href="/client-${n}">Client ${n}</a></div>`;
    mount(`<div data-fl-marquee><div class="track" data-fl-marquee-track>${item(1)}${item(2)}${item(1)}${item(2)}</div></div>`);
    init();

    const slots = [...document.querySelectorAll('.slot')];
    expect(slots.map((slot) => slot.getAttribute('aria-hidden'))).toEqual([null, null, 'true', 'true']);
    expect(slots.map((slot) => slot.querySelector('a')?.getAttribute('tabindex') ?? null)).toEqual([null, null, '-1', '-1']);
  });

  it('takes the links of a track its template hides (a row that repeats another) out of the Tab order', () => {
    mount('<div data-fl-marquee><div class="track" data-fl-marquee-track aria-hidden="true"><div><a href="/a" class="dup">A</a></div></div></div>');
    init();

    expect($('.dup').getAttribute('tabindex')).toBe('-1');
  });

  it('leaves a list rendered once as it is', () => {
    mount('<div data-fl-marquee><div class="track" data-fl-marquee-track><div class="one">1</div><div class="two">2</div></div></div>');
    init();

    expect($('.two').hasAttribute('aria-hidden')).toBe(false);
  });
});
