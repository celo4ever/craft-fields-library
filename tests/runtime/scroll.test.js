// @vitest-environment happy-dom
import { beforeEach, describe, expect, it, vi } from 'vitest';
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
    expect(scroll).toHaveBeenCalledWith({ behavior: 'auto', block: 'start' });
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
    expect(focus).toHaveBeenCalledWith({ preventScroll: true });
    expect(document.activeElement).toBe(section);
  });
});
