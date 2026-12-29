// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, mount, mouseClick, pointer, popupHtml, reset } from './fixtures.js';

// Popups (HOOKS.md §18, docs/specs/POPUPS.md): a Section drawn as a native dialog that a link, the address or its trigger
// opens. happy-dom's dialog only sets and removes open (no top layer, no Escape), so the tests drive its close and
// cancel themselves; the modal behaviour itself is S-popup's, in real browsers.

/**
 * @pre a popup is mounted.
 * @post Returns whether the dialog and its panel carry the open mark.
 * @param {string} [id]
 * @returns {[boolean, boolean]}
 */
function marks(id = 'news') {
  const dialog = $(`#${id}`);
  return [dialog.hasAttribute('data-fl-open'), $('.panel', dialog).hasAttribute('data-fl-open')];
}

beforeEach(() => {
  window.requestAnimationFrame = (callback) => {
    callback(0);
    return 0;
  };
  window.sessionStorage.clear();
  window.localStorage.clear();
  history.replaceState(null, '', '/');
});

afterEach(() => {
  reset();
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('a popup opens by its link and closes by its own controls (HOOKS.md §18)', () => {
  it('opens as a modal from a link to its id, marked open, and the page\'s smooth scroll does not run', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml()}`);
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    // A preset hides a popup without its marks, so they come before showModal(), which focuses a control of a shown one.
    const markedFirst = vi.fn(() => dialog.hasAttribute('data-fl-open'));
    const modal = vi.spyOn(dialog, 'showModal').mockImplementation(function showModal() {
      markedFirst();
      dialog.setAttribute('open', '');
    });
    const smooth = vi.spyOn(HTMLElement.prototype, 'scrollIntoView').mockImplementation(() => {});

    const click = mouseClick($('.opener'));

    expect(modal).toHaveBeenCalledOnce();
    expect(markedFirst).toHaveReturnedWith(true);
    expect(dialog.open).toBe(true);
    expect(marks()).toEqual([true, true]);
    expect(click.defaultPrevented).toBe(true);
    expect(smooth).not.toHaveBeenCalled();
  });

  it('closes by its Close button, its marks off and the focus back on the link, which WebKit does not focus on a click', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml()}`);
    init();
    $('.opener').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true }));
    expect(document.activeElement).not.toBe($('.opener'));

    mouseClick($('.close'));

    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(false);
    expect(marks()).toEqual([false, false]);
    expect(document.activeElement).toBe($('.opener'));
  });

  it('closes by a click on its layer outside the panel, never by a press inside it released there', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml()}`);
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    mouseClick($('.opener'));

    pointer($('.inside'), 'pointerdown');
    dialog.dispatchEvent(new MouseEvent('click', { bubbles: true }));
    expect(dialog.open).toBe(true);

    mouseClick(dialog);
    expect(dialog.open).toBe(false);
  });

  it('takes its marks off on a close of its own (Escape, a form of method dialog)', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml()}`);
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    mouseClick($('.opener'));

    dialog.close();

    expect(marks()).toEqual([false, false]);
  });

  it('opens the one the page\'s address names, on load and when the address changes', () => {
    history.replaceState(null, '', '/#news');
    mount(popupHtml() + popupHtml({ id: 'other' }));
    init();
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);

    /** @type {HTMLDialogElement} */ ($('#news')).close();
    history.replaceState(null, '', '/#other');
    window.dispatchEvent(new HashChangeEvent('hashchange'));
    expect(/** @type {HTMLDialogElement} */ ($('#other')).open).toBe(true);
  });

  it('leaves a pinned popup (the editor\'s preview) alone: its link does not drive it, and it keeps its marks', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml({ pinned: true, opens: 'delay', delay: '3' })}`);
    vi.useFakeTimers();
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    const modal = vi.spyOn(dialog, 'showModal');

    mouseClick($('.opener'));
    vi.advanceTimersByTime(4000);
    mouseClick($('.close'));

    expect(modal).not.toHaveBeenCalled();
    expect(marks()).toEqual([true, true]);
  });
});

describe('a popup\'s trigger fires once, as often as its frequency allows (HOOKS.md §18)', () => {
  it('opens after its delay, never over another open popup', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml({ id: 'news', opens: 'delay', delay: '3' })}${popupHtml({ id: 'other', opens: 'delay', delay: '10' })}`);
    vi.useFakeTimers();
    init();

    vi.advanceTimersByTime(2900);
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(false);
    vi.advanceTimersByTime(200);
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);
    vi.advanceTimersByTime(10_000);
    expect(/** @type {HTMLDialogElement} */ ($('#other')).open).toBe(false);
  });

  it('opens at its scroll depth, once', () => {
    mount(popupHtml({ opens: 'scroll', depth: '50' }));
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 3000, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: 1000, configurable: true });
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    /** @param {number} y */
    const at = (y) => {
      Object.defineProperty(window, 'scrollY', { value: y, configurable: true });
      window.dispatchEvent(new Event('scroll'));
    };

    at(900);
    expect(dialog.open).toBe(false);
    at(1000);
    expect(dialog.open).toBe(true);
    dialog.close();
    at(1500);
    expect(dialog.open).toBe(false);
  });

  it('opens when the pointer leaves the page by its top edge, once', () => {
    mount(popupHtml({ opens: 'exit' }));
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));

    document.dispatchEvent(new MouseEvent('mouseout', { clientY: 200, relatedTarget: null }));
    expect(dialog.open).toBe(false);
    document.dispatchEvent(new MouseEvent('mouseout', { clientY: 0, relatedTarget: null }));
    expect(dialog.open).toBe(true);
    dialog.close();
    document.dispatchEvent(new MouseEvent('mouseout', { clientY: 0, relatedTarget: null }));
    expect(dialog.open).toBe(false);
  });

  it('shows once per session, keeping its showing in the session storage, a link opening it still', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml({ opens: 'delay', delay: '3', shows: 'session' })}`);
    vi.useFakeTimers();
    init();
    vi.advanceTimersByTime(3000);
    expect(window.sessionStorage.getItem('fl-popup:news')).not.toBeNull();
    /** @type {HTMLDialogElement} */ ($('#news')).close();
    reset();

    mount(`<a class="opener" href="#news">Join</a>${popupHtml({ opens: 'delay', delay: '3', shows: 'session' })}`);
    init();
    vi.advanceTimersByTime(3000);
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(false);
    mouseClick($('.opener'));
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);
  });

  it('shows once every few days, from the timestamp it keeps in the local storage', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-11-01T10:00:00Z'));
    window.localStorage.setItem('fl-popup:news', String(Date.parse('2026-10-30T10:00:00Z')));
    mount(popupHtml({ opens: 'delay', delay: '3', shows: 'days', days: '7' }));
    init();
    vi.advanceTimersByTime(3000);
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(false);
    reset();

    window.localStorage.setItem('fl-popup:news', String(Date.parse('2026-10-20T10:00:00Z')));
    mount(popupHtml({ opens: 'delay', delay: '3', shows: 'days', days: '7' }));
    init();
    vi.advanceTimersByTime(3000);
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);
    expect(Number(window.localStorage.getItem('fl-popup:news'))).toBe(Date.parse('2026-11-01T10:00:06Z'));
  });

  it('shows when the browser refuses its storage', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('blocked');
    });
    mount(popupHtml({ opens: 'delay', delay: '3', shows: 'session' }));
    vi.useFakeTimers();
    init();
    vi.advanceTimersByTime(3000);

    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);
  });

  it('fires no trigger on a page Craft renders for a preview, where a link still opens it', () => {
    history.replaceState(null, '', '/?x-craft-live-preview=abc&token=t');
    mount(`<a class="opener" href="#news">Join</a>${popupHtml({ opens: 'delay', delay: '3' })}`);
    vi.useFakeTimers();
    init();
    vi.advanceTimersByTime(5000);
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(false);

    mouseClick($('.opener'));
    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);
  });
});

describe('a popup opens only where it shows (launch bug R1)', () => {
  it('closes again at once where its preset hides it, its showing not counted, the focus back on its link', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml({ opens: 'delay', delay: '3', shows: 'session' })}`);
    vi.useFakeTimers();
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    // Visible on hides the dialog itself at this width (display none), which a modal would leave inert and empty.
    dialog.style.setProperty('display', 'none', 'important');

    vi.advanceTimersByTime(3000);
    expect(dialog.open).toBe(false);
    expect(marks()).toEqual([false, false]);
    expect(window.sessionStorage.getItem('fl-popup:news')).toBeNull();

    mouseClick($('.opener'));
    expect(dialog.open).toBe(false);
  });

  it('does nothing when its delay ends after it was taken off the page', () => {
    mount(popupHtml({ opens: 'delay', delay: '3' }));
    vi.useFakeTimers();
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    // Browsers throw InvalidStateError on showModal() of a dialog that is not connected.
    vi.spyOn(dialog, 'showModal').mockImplementation(() => {
      throw new DOMException('not connected', 'InvalidStateError');
    });
    dialog.remove();

    expect(() => vi.advanceTimersByTime(3000)).not.toThrow();
  });

  it('prunes disconnected popups and cancels pending delay timers and load listeners', () => {
    vi.useFakeTimers();
    const clearTimeoutSpy = vi.spyOn(window, 'clearTimeout');
    const removeLoadSpy = vi.spyOn(window, 'removeEventListener');
    Object.defineProperty(document, 'readyState', { value: 'loading', configurable: true });
    mount(popupHtml({ id: 'delayed', opens: 'delay', delay: '3' }) + popupHtml({ id: 'scrolled', opens: 'scroll', depth: '50' }) + popupHtml({ id: 'exited', opens: 'exit' }));
    init();
    const delayed = /** @type {HTMLDialogElement} */ ($('#delayed'));
    const scrolled = /** @type {HTMLDialogElement} */ ($('#scrolled'));
    const exited = /** @type {HTMLDialogElement} */ ($('#exited'));
    delayed.remove();
    scrolled.remove();
    exited.remove();

    init();
    expect(clearTimeoutSpy).toHaveBeenCalled();
    expect(removeLoadSpy.mock.calls.some(([type]) => type === 'load')).toBe(true);

    // Reattaching after pruning will not fire stale triggers.
    document.body.append(delayed, scrolled, exited);
    vi.advanceTimersByTime(5000);
    window.dispatchEvent(new Event('load'));
    document.dispatchEvent(new MouseEvent('mouseout', { clientY: 0, relatedTarget: null }));
    expect([delayed.open, scrolled.open, exited.open]).toEqual([false, false, false]);
    Reflect.deleteProperty(document, 'readyState');
  });
});

describe('a link inside an open popup to the page (launch bug R3)', () => {
  it('closes the popup, so the page scrolls to what it names', () => {
    mount(`<a class="opener" href="#news">Join</a>${popupHtml()}<section id="pricing"></section>`);
    init();
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    $('.panel', dialog).insertAdjacentHTML('beforeend', '<a href="#pricing" class="to-page">Plans</a>');
    mouseClick($('.opener'));
    expect(dialog.open).toBe(true);
    const scroll = vi.spyOn(/** @type {HTMLElement} */ (document.getElementById('pricing')), 'scrollIntoView').mockImplementation(() => {});

    mouseClick($('.to-page'));

    expect(dialog.open).toBe(false);
    expect(scroll).toHaveBeenCalledOnce();
  });
});

describe('a Scroll-depth popup on a page too short to scroll (launch decision 13)', () => {
  it('opens once the page has loaded, since the visitor already sees all of it', () => {
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 600, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
    mount(popupHtml({ opens: 'scroll', depth: '60' }));
    init();

    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(true);
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 0, configurable: true });
  });

  it('waits for its depth on a page that can scroll', () => {
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 3000, configurable: true });
    Object.defineProperty(window, 'innerHeight', { value: 800, configurable: true });
    mount(popupHtml({ opens: 'scroll', depth: '60' }));
    init();

    expect(/** @type {HTMLDialogElement} */ ($('#news')).open).toBe(false);
    Object.defineProperty(document.documentElement, 'scrollHeight', { value: 0, configurable: true });
  });
});
