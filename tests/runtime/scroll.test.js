// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { fragmentTarget } from '../../resources/runtime/scroll.js';
import { $, mount, reset } from './fixtures.js';

/**
 * @pre anchor is in the document.
 * @post Dispatches a cancelable primary click on el and returns it.
 * @param {Element} el
 * @returns {MouseEvent}
 */
function click(el) {
  const event = new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1 });
  el.dispatchEvent(event);
  return event;
}

/**
 * @pre id names an element of the document.
 * @post Returns that element with scrollIntoView replaced by a spy.
 * @param {string} id
 * @returns {import('vitest').MockInstance<(arg?: boolean | ScrollIntoViewOptions) => void>}
 */
function spyScroll(id) {
  const target = /** @type {HTMLElement} */ (document.getElementById(id));
  return vi.spyOn(target, 'scrollIntoView').mockImplementation(() => {});
}

beforeEach(() => {
  reset();
});

describe('smooth scroll', () => {
  it('scrolls smoothly to the fragment target and prevents the jump, as v1', () => {
    mount('<a href="#pricing" id="link"><span id="label">Pricing</span></a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    const event = click($('#label'));
    expect(event.defaultPrevented).toBe(true);
    expect(scroll).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' });
  });

  it('leaves a bare # to the browser instead of throwing (N12)', () => {
    mount('<a href="#" id="link">Top</a>');
    init();
    /** @type {unknown[]} */
    const errors = [];
    const onError = (/** @type {ErrorEvent} */ e) => errors.push(e.error);
    window.addEventListener('error', onError);
    const event = click($('#link'));
    window.removeEventListener('error', onError);
    expect(errors).toEqual([]);
    expect(event.defaultPrevented).toBe(false);
  });

  it('leaves an unknown fragment to the browser', () => {
    mount('<a href="#nowhere" id="link">Nowhere</a>');
    init();
    expect(click($('#link')).defaultPrevented).toBe(false);
  });

  it('finds ids that are not valid CSS selectors, and percent-encoded ids', () => {
    mount('<a href="#1-intro" id="a">1</a><div id="1-intro"></div><a href="#caf%C3%A9" id="b">2</a><div id="café"></div>');
    init();
    const intro = spyScroll('1-intro');
    const cafe = spyScroll('café');
    expect(click($('#a')).defaultPrevented).toBe(true);
    expect(intro).toHaveBeenCalledTimes(1);
    expect(click($('#b')).defaultPrevented).toBe(true);
    expect(cafe).toHaveBeenCalledTimes(1);
  });

  it('resolves fragments without ever throwing', () => {
    mount('<div id="a%zz"></div><div id="x.y"></div>');
    expect(fragmentTarget(document, '#')).toBeNull();
    expect(fragmentTarget(document, '#%E0%A4%A')).toBeNull();
    expect(fragmentTarget(document, '#a%zz')?.id).toBe('a%zz');
    expect(fragmentTarget(document, '#x.y')?.id).toBe('x.y');
    expect(fragmentTarget(document, '#a:hover')).toBeNull();
  });

  it('scrolls for a link written with the page\'s own address, as a site-wide header writes it', () => {
    history.replaceState(null, '', '/?ref=1');
    mount('<a href="/?ref=1#pricing" id="link">Pricing</a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    expect(click($('#link')).defaultPrevented).toBe(true);
    expect(scroll).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' });
    expect(window.location.href).toBe(`${window.location.origin}/?ref=1#pricing`);
  });

  it('leaves a link to another page, or to this one with another query, to the browser', () => {
    history.replaceState(null, '', '/');
    mount('<a href="/other#pricing" id="away">Away</a><a href="/?q=1#pricing" id="query">Query</a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    /** @type {boolean[]} */
    const prevented = [];
    const stop = (/** @type {Event} */ event) => {
      prevented.push(event.defaultPrevented);
      event.preventDefault();
    };
    window.addEventListener('click', stop);
    click($('#away'));
    click($('#query'));
    window.removeEventListener('click', stop);
    expect(prevented).toEqual([false, false]);
    expect(scroll).not.toHaveBeenCalled();
  });

  it('leaves a click that opens a link with the page\'s address elsewhere to the browser: Ctrl, Cmd, Shift, Alt, another button, a target', () => {
    history.replaceState(null, '', '/');
    mount('<a href="/#pricing" id="link">Pricing</a><a href="/#pricing" target="_blank" id="tab">Pricing</a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    /** @type {boolean[]} */
    const prevented = [];
    const stop = (/** @type {Event} */ event) => {
      prevented.push(event.defaultPrevented);
      event.preventDefault();
    };
    window.addEventListener('click', stop);
    for (const kind of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
      $('#link').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1, ...kind }));
    }
    click($('#tab'));
    window.removeEventListener('click', stop);
    expect(prevented).toEqual([false, false, false, false, false, false]);
    expect(scroll).not.toHaveBeenCalled();
  });

  it('leaves a click that opens a bare #fragment link elsewhere to the browser: Ctrl, Cmd, Shift, Alt, middle-click, target', () => {
    mount('<a href="#pricing" id="link">Pricing</a><a href="#pricing" target="_blank" id="tab">Pricing</a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    /** @type {boolean[]} */
    const prevented = [];
    const stop = (/** @type {Event} */ event) => {
      prevented.push(event.defaultPrevented);
      event.preventDefault();
    };
    window.addEventListener('click', stop);
    for (const kind of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
      $('#link').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1, ...kind }));
    }
    click($('#tab'));
    window.removeEventListener('click', stop);
    expect(prevented).toEqual([false, false, false, false, false, false]);
    expect(scroll).not.toHaveBeenCalled();
  });

  it('handles links inserted after init, once per click', () => {
    init();
    init();
    mount('<a href="#faq" id="link">FAQ</a><div id="faq"></div>');
    const scroll = spyScroll('faq');
    click($('#link'));
    expect(scroll).toHaveBeenCalledTimes(1);
  });

  it('is not bound when smoothScroll is false', () => {
    const doc = document.implementation.createHTMLDocument('fresh');
    doc.body.innerHTML = '<a href="#t" id="link">T</a><div id="t"></div>';
    init(doc, { smoothScroll: false });
    const target = /** @type {HTMLElement} */ (doc.getElementById('t'));
    const scroll = vi.spyOn(target, 'scrollIntoView').mockImplementation(() => {});
    const event = new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1 });
    /** @type {HTMLElement} */ (doc.getElementById('link')).dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
    expect(scroll).not.toHaveBeenCalled();
  });
});

describe('an in-page link arrives as the browser\'s own jump does (launch bug R4)', () => {
  it('jumps without the smooth scroll under reduced motion', () => {
    mount('<a href="#pricing" id="link">Pricing</a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    const media = window.matchMedia;
    window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (() => ({ matches: true })));
    click($('#link'));
    window.matchMedia = media;
    expect(scroll).toHaveBeenCalledWith({ behavior: 'instant', block: 'start' });
  });

  it('gives the address the fragment and the target the focus, without scrolling again', () => {
    history.replaceState(null, '', '/');
    mount('<a href="#pricing" id="link">Pricing</a><section id="pricing"></section>');
    init();
    spyScroll('pricing');
    const section = $('#pricing');
    const focus = vi.spyOn(section, 'focus');
    click($('#link'));
    expect(window.location.hash).toBe('#pricing');
    expect(section.getAttribute('tabindex')).toBe('-1');
    expect(document.activeElement).toBe(section);
  });

  it('focuses the target with no ring after a pointer\'s click, and as the browser does from the keyboard', () => {
    mount('<a href="#pricing" id="link">Pricing</a><section id="pricing"></section>');
    init();
    spyScroll('pricing');
    const focus = vi.spyOn($('#pricing'), 'focus');
    click($('#link'));
    $('#link').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 0 }));
    expect(focus.mock.calls).toEqual([[{ preventScroll: true, focusVisible: false }], [{ preventScroll: true }]]);
  });
});

describe('an in-page link glides at the Brand\'s scroll pace, or jumps', () => {
  afterEach(() => {
    document.documentElement.removeAttribute('style');
  });

  it('jumps there at once while the Brand\'s link glide is off', () => {
    document.documentElement.style.setProperty('--fl-sys-link-glide', '0');
    document.documentElement.style.setProperty('--fl-sys-pace', '0.5');
    mount('<a href="#pricing" id="link">Pricing</a><section id="pricing"></section>');
    init();
    const scroll = spyScroll('pricing');
    click($('#link'));
    expect(scroll).toHaveBeenCalledWith({ behavior: 'instant', block: 'start' });
  });

  it('glides to where the block start stops it, below the scroll padding and the target\'s margin, at the pace in force', () => {
    document.documentElement.style.setProperty('--fl-sys-pace', '0.5');
    document.documentElement.style.scrollPaddingTop = '80px';
    mount('<a href="#pricing" id="link">Pricing</a><section id="pricing" style="scroll-margin-top: 20px"></section>');
    init();
    const section = $('#pricing');
    const scroll = spyScroll('pricing');
    section.getBoundingClientRect = () => /** @type {DOMRect} */ ({ top: 1200, height: 400, bottom: 1600, left: 0, right: 0, width: 0, x: 0, y: 1200 });
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 5000, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
    /** @type {number[]} */
    const tops = [];
    const scrollTo = window.scrollTo;
    const frame = window.requestAnimationFrame;
    window.scrollTo = /** @type {typeof window.scrollTo} */ ((/** @type {ScrollToOptions} */ to) => tops.push(Number(to.top)));
    window.requestAnimationFrame = (callback) => {
      queueMicrotask(() => callback(0));
      return 1;
    };
    click($('#link'));
    return new Promise((done) => setTimeout(done, 20)).then(() => {
      window.scrollTo = scrollTo;
      window.requestAnimationFrame = frame;
      expect(scroll).not.toHaveBeenCalled();
      expect(tops[0]).toBe(550);
      expect(tops.at(-1)).toBe(1100);
      expect(tops.every((top, i) => i === 0 || top > /** @type {number} */ (tops[i - 1]))).toBe(true);
    });
  });
});
