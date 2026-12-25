// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { PREVIEW_STATES } from '../../resources/runtime/nav.js';
import manifests from '../../schemas/manifests.json';
import {
  $,
  $$,
  dropdownHtml,
  keyActivate,
  mount,
  mouseClick,
  movePointer,
  navHtml,
  popupHtml,
  press,
  reset,
  touchTap,
} from './fixtures.js';

const OUTSIDE = '<button type="button" id="outside">Elsewhere</button>';

/**
 * @pre none.
 * @post Resolves after the tasks already queued, the runtime's promise callbacks among them.
 * @returns {Promise<void>}
 */
function tick() {
  return new Promise((resolve) => setTimeout(resolve));
}

/**
 * @pre dropdown carries data-fl-dropdown and holds a panel.
 * @post Fails unless the dropdown is marked open: its panel carries data-fl-open and every toggle aria-expanded="true";
 *       the runtime writes no look (no class or inline style), which is the presets' (HOOKS.md §1.2).
 * @param {HTMLElement} dropdown
 * @returns {void}
 */
function expectOpen(dropdown) {
  const panel = $('[data-fl-dropdown-panel]', dropdown);
  expect(panel.hasAttribute('data-fl-open')).toBe(true);
  expect(panel.className).toBe('dd-panel');
  expect(panel.getAttribute('style')).toBeNull();
  for (const toggle of $$('[data-fl-dropdown-toggle]', dropdown)) {
    expect(toggle.getAttribute('aria-expanded')).toBe('true');
  }
  for (const chevron of $$('[data-fl-chevron]', dropdown)) {
    expect(chevron.getAttribute('style')).toBeNull();
  }
}

/**
 * @pre dropdown carries data-fl-dropdown and holds a panel.
 * @post Fails unless the dropdown is marked closed (the mirror of expectOpen).
 * @param {HTMLElement} dropdown
 * @returns {void}
 */
function expectClosed(dropdown) {
  const panel = $('[data-fl-dropdown-panel]', dropdown);
  expect(panel.hasAttribute('data-fl-open')).toBe(false);
  expect(panel.className).toBe('dd-panel');
  for (const toggle of $$('[data-fl-dropdown-toggle]', dropdown)) {
    expect(toggle.getAttribute('aria-expanded')).toBe('false');
  }
}

/**
 * @pre none.
 * @post Sets the document scroll position to y and dispatches window scroll.
 * @param {number} y
 * @returns {void}
 */
function scrollToY(y) {
  document.documentElement.scrollTop = y;
  window.dispatchEvent(new Event('scroll'));
}

beforeEach(() => {
  reset();
  scrollToY(0);
});

describe('desktop dropdown, hover mode', () => {
  it('opens when the mouse enters, stays open across inner moves and closes when it leaves', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    const link = $('.panel-link', dd);
    expectClosed(dd);

    movePointer($('#outside'), toggle);
    expectOpen(dd);
    movePointer(toggle, link);
    expectOpen(dd);
    movePointer(link, $('#outside'));
    expectClosed(dd);
  });

  it('ignores touch hover', () => {
    mount(OUTSIDE + navHtml());
    init();
    movePointer($('#outside'), $('#dd [data-fl-dropdown-toggle]'), 'touch');
    expectClosed($('#dd'));
  });

  it('leaves a mouse click on the toggle to hover, as v1, and the focus it causes does not pin it open', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    movePointer($('#outside'), toggle);
    mouseClick(toggle);
    expectOpen(dd);
    expect(document.activeElement).toBe(toggle);
    movePointer(toggle, $('#outside'));
    expectClosed(dd);
  });

  it('opens on a touch tap and closes on a second tap (Android focuses the button, iOS does not)', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    for (const focuses of [true, false]) {
      touchTap(toggle, focuses);
      expectOpen(dd);
      touchTap(toggle, focuses);
      expectClosed(dd);
    }
  });

  it('opens on keyboard focus and stays open while focus moves inside it (N7)', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    $('[data-fl-dropdown-toggle]', dd).focus();
    expectOpen(dd);
    $('.panel-link', dd).focus();
    expectOpen(dd);
    $('#outside').focus();
    expectClosed(dd);
  });

  it('opens when keyboard focus reaches the header link of a dropdown whose header has a link', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ rootHasLink: true }] }));
    init();
    const dd = $('#dd');
    $('.dd-link', dd).focus();
    expectOpen(dd);
    expect($('[data-fl-dropdown-toggle]', dd).getAttribute('aria-label')).toBe('Toggle submenu');
    $('#outside').focus();
    expectClosed(dd);
  });

  it('toggles on keyboard activation of the toggle', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    toggle.focus();
    expectOpen(dd);
    keyActivate(toggle);
    expectClosed(dd);
    keyActivate(toggle);
    expectOpen(dd);
    $('#outside').focus();
    expectClosed(dd);
  });

  it('closes on Escape and returns focus to the toggle without reopening (N7)', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    toggle.focus();
    $('.panel-link', dd).focus();
    press('Escape');
    expectClosed(dd);
    expect(document.activeElement).toBe(toggle);

    $('#outside').focus();
    toggle.focus();
    expectOpen(dd);
  });

  it('closes on Escape without moving focus that was outside it', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    $('#outside').focus();
    movePointer($('#outside'), $('[data-fl-dropdown-toggle]', dd));
    expectOpen(dd);
    press('Escape');
    expectClosed(dd);
    expect(document.activeElement).toBe($('#outside'));
  });

  it('closes on a click outside it', () => {
    mount(OUTSIDE + navHtml());
    init();
    const dd = $('#dd');
    touchTap($('[data-fl-dropdown-toggle]', dd), false);
    expectOpen(dd);
    touchTap($('#outside'), false);
    expectClosed(dd);
  });
});

describe('desktop dropdown, click mode', () => {
  it('toggles on click and ignores hover and focus', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ mode: 'click' }] }));
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    movePointer($('#outside'), toggle);
    toggle.focus();
    expectClosed(dd);
    mouseClick(toggle);
    expectOpen(dd);
    movePointer(toggle, $('#outside'));
    expectOpen(dd);
    mouseClick(toggle);
    expectClosed(dd);
  });

  it('toggles on keyboard activation and stays open when focus leaves, as v1', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ mode: 'click' }] }));
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    toggle.focus();
    keyActivate(toggle);
    expectOpen(dd);
    $('#outside').focus();
    expectOpen(dd);
    keyActivate(toggle);
    expectClosed(dd);
  });

  it('closes on an outside click but not on a click inside its panel', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ mode: 'click' }] }));
    init();
    const dd = $('#dd');
    mouseClick($('[data-fl-dropdown-toggle]', dd));
    mouseClick($('[data-fl-dropdown-panel]', dd));
    expectOpen(dd);
    mouseClick($('#outside'));
    expectClosed(dd);
  });

  it('closes an open dropdown when another one opens', () => {
    mount(navHtml({ dropdowns: [{ id: 'a', mode: 'click' }, { id: 'b', mode: 'click' }] }));
    init();
    mouseClick($('#a [data-fl-dropdown-toggle]'));
    expectOpen($('#a'));
    mouseClick($('#b [data-fl-dropdown-toggle]'));
    expectClosed($('#a'));
    expectOpen($('#b'));
  });

  it('closes on Escape, unlike v1, and refocuses the toggle', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ mode: 'click' }] }));
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    mouseClick(toggle);
    $('.panel-link', dd).focus();
    press('Escape');
    expectClosed(dd);
    expect(document.activeElement).toBe(toggle);
  });

  it('marks the panel open and closed and leaves its classes, its look in both states, as they were', () => {
    mount(navHtml({ dropdowns: [{ mode: 'click' }] }));
    init();
    const dd = $('#dd');
    keyActivate($('[data-fl-dropdown-toggle]', dd));
    expectOpen(dd);
    keyActivate($('[data-fl-dropdown-toggle]', dd));
    expectClosed(dd);
  });
});

describe('dropdowns rendered open', () => {
  it('keeps a pinned dropdown (preview state) open whatever happens and syncs its chevron at init', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ open: true, pinned: true }] }));
    init();
    const dd = $('#dd');
    const toggle = $('[data-fl-dropdown-toggle]', dd);
    expectOpen(dd);
    movePointer($('#outside'), toggle);
    movePointer(toggle, $('#outside'));
    keyActivate(toggle);
    mouseClick($('#outside'));
    press('Escape');
    expectOpen(dd);
  });

  it('syncs a dropdown rendered open at init and closes it on an outside click', () => {
    mount(OUTSIDE + navHtml({ dropdowns: [{ open: true }] }));
    init();
    const dd = $('#dd');
    expectOpen(dd);
    movePointer($('#outside'), $('[data-fl-dropdown-toggle]', dd));
    movePointer($('[data-fl-dropdown-toggle]', dd), $('#outside'));
    expectOpen(dd);
    mouseClick($('#outside'));
    expectClosed(dd);
  });
});

describe('mobile menu and mobile dropdowns', () => {
  it('marks the menu open and the hamburger expanded, its bars\' cross being their presets\' Open look', () => {
    mount(navHtml());
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const menu = $('#fl-nav-7-menu');

    mouseClick(hamburger);
    expect(menu.hasAttribute('data-fl-open')).toBe(true);
    expect(hamburger.getAttribute('aria-expanded')).toBe('true');
    expect(menu.className).toBe('menu');
    expect($$('[data-fl-bar]', hamburger).every((bar) => bar.getAttribute('style') === null && bar.className === 'bar')).toBe(true);

    mouseClick(hamburger);
    expect(menu.hasAttribute('data-fl-open')).toBe(false);
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');
  });

  it('toggles each mobile dropdown on its own sub-list only (K4)', () => {
    mount(navHtml());
    init();
    const [services, work] = $$('.mobile-dropdown');
    const servicesList = $('#fl-nav-7-sub-2');
    const workList = $('#fl-nav-7-sub-3');
    if (services === undefined || work === undefined) {
      throw new Error('fixture lost a mobile dropdown');
    }

    mouseClick(work);
    expect(workList.hasAttribute('data-fl-open')).toBe(true);
    expect(servicesList.hasAttribute('data-fl-open')).toBe(false);
    expect(work.getAttribute('aria-expanded')).toBe('true');
    expect(services.getAttribute('aria-expanded')).toBe('false');

    mouseClick(services);
    expect(servicesList.hasAttribute('data-fl-open')).toBe(true);
    expect(workList.hasAttribute('data-fl-open')).toBe(true);

    mouseClick(work);
    expect(workList.hasAttribute('data-fl-open')).toBe(false);
    expect(work.getAttribute('aria-expanded')).toBe('false');
    expect(servicesList.hasAttribute('data-fl-open')).toBe(true);
  });

  it('keeps the aria-expanded of the hamburger and of each sub-list toggle in sync with its target (N10)', () => {
    mount(navHtml());
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const [services, work] = $$('.mobile-dropdown');
    if (services === undefined || work === undefined) {
      throw new Error('fixture lost a mobile dropdown');
    }
    expect([hamburger, services, work].map((b) => b.getAttribute('aria-expanded'))).toEqual(['false', 'false', 'false']);

    mouseClick(hamburger);
    mouseClick(work);
    expect([hamburger, services, work].map((b) => b.getAttribute('aria-expanded'))).toEqual(['true', 'false', 'true']);

    mouseClick(work);
    mouseClick(hamburger);
    expect([hamburger, services, work].map((b) => b.getAttribute('aria-expanded'))).toEqual(['false', 'false', 'false']);
    expect(hamburger.getAttribute('aria-controls')).toBe('fl-nav-7-menu');
    expect(work.getAttribute('aria-controls')).toBe('fl-nav-7-sub-3');
  });

  it('gives a toggle rendered without aria state its aria-controls and aria-expanded at init, then keeps them', () => {
    mount(navHtml({ bareToggles: true }));
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const services = $('.mobile-dropdown');
    expect(hamburger.getAttribute('aria-controls')).toBe('fl-nav-7-menu');
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');
    expect(services.getAttribute('aria-controls')).toBe('fl-nav-7-sub-2');
    expect(services.getAttribute('aria-expanded')).toBe('false');

    mouseClick(hamburger);
    expect(hamburger.getAttribute('aria-expanded')).toBe('true');
  });

  it('marks the hamburger of a menu rendered open expanded at init', () => {
    const host = mount(navHtml({ menuOpen: true }));
    $('[data-fl-toggle="fl-nav-7-menu"]', host).setAttribute('aria-expanded', 'false');
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    expect(hamburger.getAttribute('aria-expanded')).toBe('true');
    mouseClick(hamburger);
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(false);
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');
  });

  it('corrects at init a toggle whose aria-expanded disagrees with its target', () => {
    const host = mount(navHtml());
    $('[data-fl-toggle="fl-nav-7-menu"]', host).setAttribute('aria-expanded', 'true');
    init();
    expect($('[data-fl-toggle="fl-nav-7-menu"]').getAttribute('aria-expanded')).toBe('false');
  });

  it('leaves a pinned target unchanged', () => {
    const host = mount(navHtml({ menuOpen: true }));
    $('#fl-nav-7-menu', host).setAttribute('data-fl-pinned', '');
    init();
    mouseClick($('[data-fl-toggle="fl-nav-7-menu"]'));
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);
  });

  it('does nothing for a toggle whose target id is missing', () => {
    mount('<button data-fl-toggle="fl-nav-9-menu"><span data-fl-bar="1"></span></button>');
    init();
    const button = $('[data-fl-toggle]');
    expect(() => mouseClick(button)).not.toThrow();
    expect(button.getAttribute('aria-expanded')).toBeNull();
  });

  it('closes the menu when the keyboard moves the focus out of it, or from its button', () => {
    mount(navHtml() + OUTSIDE);
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const menu = $('#fl-nav-7-menu');
    hamburger.focus();
    keyActivate(hamburger);
    $('a', menu).focus();
    $('#outside').focus();
    expect(menu.hasAttribute('data-fl-open')).toBe(false);
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');

    hamburger.focus();
    keyActivate(hamburger);
    $('#outside').focus();
    expect(menu.hasAttribute('data-fl-open')).toBe(false);
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');
  });

  it('keeps the menu open while the focus moves inside it or back to its button', () => {
    mount(navHtml() + OUTSIDE);
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const menu = $('#fl-nav-7-menu');
    hamburger.focus();
    keyActivate(hamburger);
    $('a', menu).focus();
    $('[data-fl-toggle="fl-nav-7-sub-2"]').focus();
    hamburger.focus();
    expect(menu.hasAttribute('data-fl-open')).toBe(true);
    expect(hamburger.getAttribute('aria-expanded')).toBe('true');
  });

  it('closes a sub-list when the focus moves on through the menu, and the menu with it when the focus leaves', () => {
    mount(navHtml() + OUTSIDE);
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const services = $('[data-fl-toggle="fl-nav-7-sub-2"]');
    const work = $('[data-fl-toggle="fl-nav-7-sub-3"]');
    keyActivate(hamburger);
    services.focus();
    keyActivate(services);
    $('#fl-nav-7-sub-2 a').focus();
    work.focus();
    expect($('#fl-nav-7-sub-2').hasAttribute('data-fl-open')).toBe(false);
    expect(services.getAttribute('aria-expanded')).toBe('false');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);

    keyActivate(work);
    $('#fl-nav-7-sub-3 a').focus();
    $('#outside').focus();
    expect($('#fl-nav-7-sub-3').hasAttribute('data-fl-open')).toBe(false);
    expect(work.getAttribute('aria-expanded')).toBe('false');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(false);
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');
  });

  it('keeps the menu open when a click or a tap moves the focus elsewhere, or the focus goes nowhere', () => {
    mount(navHtml() + OUTSIDE);
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const menu = $('#fl-nav-7-menu');
    mouseClick(hamburger);
    $('a', menu).focus();
    mouseClick($('#outside'));
    expect(menu.hasAttribute('data-fl-open')).toBe(true);

    $('a', menu).focus();
    touchTap($('#outside'));
    expect(menu.hasAttribute('data-fl-open')).toBe(true);

    $('a', menu).focus();
    $('a', menu).blur();
    expect(document.activeElement).toBe(document.body);
    expect(menu.hasAttribute('data-fl-open')).toBe(true);
    expect(hamburger.getAttribute('aria-expanded')).toBe('true');
  });

  it('keeps the menu open when the focus moves into an open dialog, a popup opened from it', () => {
    mount(navHtml() + '<dialog open><button type="button" id="in-dialog">Close</button></dialog>');
    init();
    const menu = $('#fl-nav-7-menu');
    keyActivate($('[data-fl-toggle="fl-nav-7-menu"]'));
    $('a', menu).focus();
    $('#in-dialog').focus();
    expect(menu.hasAttribute('data-fl-open')).toBe(true);
  });

  it('keeps a pinned target open when the focus leaves it', () => {
    const host = mount(navHtml({ menuOpen: true }) + OUTSIDE);
    $('#fl-nav-7-menu', host).setAttribute('data-fl-pinned', '');
    init();
    $('#fl-nav-7-menu a').focus();
    $('#outside').focus();
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);
  });

  it('keeps a panel that holds a form open while the focus moves between its fields, and closes it after', () => {
    mount('<button type="button" data-fl-toggle="search">Search</button><div id="search"><input id="query"><select id="scope"><option>All</option></select></div>' + OUTSIDE);
    init();
    const button = $('[data-fl-toggle="search"]');
    button.focus();
    keyActivate(button);
    $('#query').focus();
    $('#scope').focus();
    $('#query').focus();
    expect($('#search').hasAttribute('data-fl-open')).toBe(true);

    $('#outside').focus();
    expect($('#search').hasAttribute('data-fl-open')).toBe(false);
    expect(button.getAttribute('aria-expanded')).toBe('false');
  });
});

describe('the phone menu on Escape, a disclosure (WAI-ARIA)', () => {
  it('closes the open menu and gives the focus back to its button', () => {
    mount(navHtml());
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    keyActivate(hamburger);
    $('#fl-nav-7-menu a').focus();
    press('Escape');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(false);
    expect(hamburger.getAttribute('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe(hamburger);
  });

  it('closes a sub-list that holds the focus first, then the menu on the next Escape', () => {
    mount(navHtml());
    init();
    const hamburger = $('[data-fl-toggle="fl-nav-7-menu"]');
    const services = $('[data-fl-toggle="fl-nav-7-sub-2"]');
    mouseClick(hamburger);
    mouseClick(services);
    $('#fl-nav-7-sub-2 a').focus();
    press('Escape');
    expect($('#fl-nav-7-sub-2').hasAttribute('data-fl-open')).toBe(false);
    expect(services.getAttribute('aria-expanded')).toBe('false');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);
    expect(document.activeElement).toBe(services);

    press('Escape');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(false);
    expect(document.activeElement).toBe(hamburger);
  });

  it('closes what is open without moving a focus that is elsewhere', () => {
    mount(OUTSIDE + navHtml());
    init();
    mouseClick($('[data-fl-toggle="fl-nav-7-menu"]'));
    $('#outside').focus();
    press('Escape');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(false);
    expect($('[data-fl-toggle="fl-nav-7-menu"]').getAttribute('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe($('#outside'));
  });

  it('leaves a pinned menu open, and any other key changes nothing', () => {
    const host = mount(navHtml({ menuOpen: true }));
    $('#fl-nav-7-menu', host).setAttribute('data-fl-pinned', '');
    init();
    $('[data-fl-toggle="fl-nav-7-menu"]').focus();
    press('Escape');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);

    $('#fl-nav-7-menu').removeAttribute('data-fl-pinned');
    press('Tab');
    expect($('#fl-nav-7-menu').hasAttribute('data-fl-open')).toBe(true);
  });
});

describe('scroll marks (HOOKS.md §1.1)', () => {
  it('marks every nav hidden while the page scrolls down past 80px, and not while it scrolls up', () => {
    mount(navHtml());
    init();
    const nav = $('nav');
    scrollToY(60);
    expect(nav.hasAttribute('data-fl-scroll-hidden')).toBe(false);
    scrollToY(120);
    expect(nav.hasAttribute('data-fl-scroll-hidden')).toBe(true);
    scrollToY(100);
    expect(nav.hasAttribute('data-fl-scroll-hidden')).toBe(false);
  });

  it('marks every nav scrolled past 20px and not back at the top, and writes no look', () => {
    mount(navHtml());
    init();
    const nav = $('nav');
    scrollToY(21);
    expect(nav.hasAttribute('data-fl-scrolled')).toBe(true);
    scrollToY(20);
    expect(nav.hasAttribute('data-fl-scrolled')).toBe(false);
    expect(nav.className).toBe('nav');
    expect(nav.getAttribute('style')).toBeNull();
  });

  it('marks a nav at its preset\'s own distances, 0 included, and at 20 and 80 px where it gives no whole number', () => {
    mount(navHtml().replace('data-fl-nav', 'data-fl-nav-scrolled-after="100" data-fl-nav-hide-after="300" data-fl-nav'));
    init();
    const nav = $('nav');
    scrollToY(90);
    expect([nav.hasAttribute('data-fl-scrolled'), nav.hasAttribute('data-fl-scroll-hidden')]).toEqual([false, false]);
    scrollToY(250);
    expect([nav.hasAttribute('data-fl-scrolled'), nav.hasAttribute('data-fl-scroll-hidden')]).toEqual([true, false]);
    scrollToY(320);
    expect(nav.hasAttribute('data-fl-scroll-hidden')).toBe(true);

    reset();
    scrollToY(0);
    mount(navHtml().replace('data-fl-nav', 'data-fl-nav-scrolled-after="0" data-fl-nav-hide-after="far" data-fl-nav'));
    init();
    scrollToY(1);
    expect($('nav').hasAttribute('data-fl-scrolled')).toBe(true);
    scrollToY(70);
    expect($('nav').hasAttribute('data-fl-scroll-hidden')).toBe(false);
    scrollToY(120);
    expect($('nav').hasAttribute('data-fl-scroll-hidden')).toBe(true);
  });

  it('tracks a nav inserted after the first init, once, and marks it for the scroll it finds', () => {
    init();
    scrollToY(150);
    const host = mount(navHtml());
    init(host);
    init(host);
    const nav = $('nav', host);
    expect(nav.hasAttribute('data-fl-scrolled')).toBe(true);
    scrollToY(300);
    expect(nav.hasAttribute('data-fl-scroll-hidden')).toBe(true);
  });
});

describe('preview states (HOOKS.md §1.5)', () => {
  it('names the states the nav manifest declares, in its order, so the frame pins what the server renders', () => {
    const declared = manifests.components.nav.editor.previewStates.map((state) => state.key);
    expect(Object.values(PREVIEW_STATES)).toEqual(declared);
  });
});

describe('the phone menu after an in-page link (launch bug R3)', () => {
  it('closes when a link to an anchor of the page is followed from it, its toggle no longer expanded', () => {
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    init();
    const menu = $('.menu');
    menu.insertAdjacentHTML('beforeend', '<a href="#pricing" class="anchor">Pricing</a>');
    vi.spyOn(/** @type {HTMLElement} */ (document.getElementById('pricing')), 'scrollIntoView').mockImplementation(() => {});

    mouseClick($('.anchor'));

    expect(menu.hasAttribute('data-fl-open')).toBe(false);
    expect($('.menu-button').getAttribute('aria-expanded')).toBe('false');
  });

  it('closes for a link written with the page\'s own address, as a site-wide header writes it, and scrolls there once closed', async () => {
    history.replaceState(null, '', '/');
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    init();
    const menu = $('.menu');
    menu.insertAdjacentHTML('beforeend', '<a href="/#pricing" class="anchor">Pricing</a>');
    const section = $('#pricing');
    const scroll = vi.spyOn(section, 'scrollIntoView').mockImplementation(() => {});

    const event = mouseClick($('.anchor'));
    await tick();

    expect(menu.hasAttribute('data-fl-open')).toBe(false);
    expect($('.menu-button').getAttribute('aria-expanded')).toBe('false');
    expect(event.defaultPrevented).toBe(true);
    expect(scroll).toHaveBeenCalledTimes(1);
    expect(scroll).toHaveBeenCalledWith({ behavior: 'smooth', block: 'start' });
    expect(window.location.hash).toBe('#pricing');
    expect(document.activeElement).toBe(section);
  });

  it('jumps without the smooth scroll under reduced motion', async () => {
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    init();
    $('.menu').insertAdjacentHTML('beforeend', '<a href="#pricing" class="anchor">Pricing</a>');
    const scroll = vi.spyOn($('#pricing'), 'scrollIntoView').mockImplementation(() => {});
    const media = window.matchMedia;
    window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (() => ({ matches: true })));

    mouseClick($('.anchor'));
    await tick();
    window.matchMedia = media;

    expect(scroll).toHaveBeenCalledWith({ behavior: 'instant', block: 'start' });
  });

  it('focuses the Section with no ring after a pointer\'s click, and as the browser does from the keyboard', async () => {
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    init();
    $('.menu').insertAdjacentHTML('beforeend', '<a href="#pricing" class="anchor">Pricing</a>');
    vi.spyOn($('#pricing'), 'scrollIntoView').mockImplementation(() => {});
    const focus = vi.spyOn($('#pricing'), 'focus');

    mouseClick($('.anchor'));
    await tick();
    mouseClick($('[data-fl-toggle="fl-nav-7-menu"]'));
    keyActivate($('.anchor'));
    await tick();

    expect(focus.mock.calls).toEqual([[{ preventScroll: true, focusVisible: false }], [{ preventScroll: true }]]);
  });

  it('leaves a link to another page, or to this one with another query, to the browser, the menu open', () => {
    history.replaceState(null, '', '/');
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    init();
    const menu = $('.menu');
    menu.insertAdjacentHTML('beforeend', '<a href="/other#pricing" class="away">Away</a><a href="/?q=1#pricing" class="query">Query</a>');
    /** @type {boolean[]} */
    const prevented = [];
    const stop = (/** @type {Event} */ event) => {
      prevented.push(event.defaultPrevented);
      event.preventDefault();
    };
    window.addEventListener('click', stop);

    mouseClick($('.away'));
    mouseClick($('.query'));
    window.removeEventListener('click', stop);

    expect(prevented).toEqual([false, false]);
    expect(menu.hasAttribute('data-fl-open')).toBe(true);
  });

  it('leaves a link to a popup to the popup, which opens over the menu, open behind it, and scrolls nowhere', async () => {
    mount(navHtml({ menuOpen: true }) + popupHtml());
    init();
    $('.menu').insertAdjacentHTML('beforeend', '<a href="#news" class="anchor">Join</a>');
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    const scroll = vi.spyOn(dialog, 'scrollIntoView').mockImplementation(() => {});

    mouseClick($('.anchor'));
    await tick();

    expect($('.menu').hasAttribute('data-fl-open')).toBe(true);
    expect($('.menu-button').getAttribute('aria-expanded')).toBe('true');
    expect(dialog.open).toBe(true);
    expect(scroll).not.toHaveBeenCalled();
  });

  it('stays open behind a popup the keyboard opened from it: Escape closes the popup alone, and the focus goes back to the link', async () => {
    mount(navHtml({ menuOpen: true }) + popupHtml());
    init();
    $('.menu').insertAdjacentHTML('beforeend', '<a href="#news" class="anchor">Join</a>');
    const link = $('.anchor');
    const dialog = /** @type {HTMLDialogElement} */ ($('#news'));
    link.focus();

    keyActivate(link);
    // Where showModal() puts the focus, then Escape, which the browser answers by closing the modal dialog.
    $('.close', dialog).focus();
    press('Escape');
    dialog.close();
    await tick();

    expect($('.menu').hasAttribute('data-fl-open')).toBe(true);
    expect($('.menu-button').getAttribute('aria-expanded')).toBe('true');
    expect(document.activeElement).toBe(link);
  });

  it('leaves a click that opens a link with the page\'s address elsewhere to the browser, the menu open: Ctrl, Cmd, Shift, Alt, another button, a target', async () => {
    history.replaceState(null, '', '/');
    mount(navHtml({ menuOpen: true }) + '<section id="pricing"></section>');
    init();
    const menu = $('.menu');
    menu.insertAdjacentHTML('beforeend', '<a href="/#pricing" class="anchor">Pricing</a><a href="/#pricing" target="_blank" class="tab">Pricing</a>');
    const scroll = vi.spyOn($('#pricing'), 'scrollIntoView').mockImplementation(() => {});
    /** @type {boolean[]} */
    const prevented = [];
    const stop = (/** @type {Event} */ event) => {
      prevented.push(event.defaultPrevented);
      event.preventDefault();
    };
    window.addEventListener('click', stop);

    for (const kind of [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }]) {
      $('.anchor').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1, ...kind }));
    }
    $('.tab').dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, detail: 1 }));
    window.removeEventListener('click', stop);
    await tick();

    expect(prevented).toEqual([false, false, false, false, false, false]);
    expect(menu.hasAttribute('data-fl-open')).toBe(true);
    expect(scroll).not.toHaveBeenCalled();
  });
});
