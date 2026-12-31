import { bindOnce, closestTo, docOf, docState, holds, inlineStyle, peekState, queryAll } from './dom.js';
import { arrive, fragmentTarget, opensElsewhere, pageFragment, topOf, travel } from './scroll.js';
import { HEADER_OFFSET_EVENT } from './sticky.js';

/** The desktop dropdown wrapper hook (HOOKS.md §1.2). */
export const DROPDOWN = '[data-fl-dropdown]';
const DROPDOWN_TOGGLE = '[data-fl-dropdown-toggle]';
const DROPDOWN_PANEL = '[data-fl-dropdown-panel]';
/** The mobile menu and sub-list toggle hook (HOOKS.md §1.3, §1.4). */
export const TOGGLE = '[data-fl-toggle]';
/** The hamburger bar hook: a toggle holding bars opens the mobile menu (HOOKS.md §1.3). */
export const BAR = '[data-fl-bar]';
/** A nav the runtime marks as the page scrolls (HOOKS.md §1.1). */
const NAV = '[data-fl-nav]';
const PINNED = 'data-fl-pinned';
/** The mark of an open panel: a dropdown's, the mobile menu, a sub-list (HOOKS.md §1.2–§1.4). */
const OPEN = 'data-fl-open';
/** The marks of a nav as the page scrolls (HOOKS.md §1.1). */
const SCROLLED = 'data-fl-scrolled';
/** The header's offset, which a sticky element's top «Below the header» reads (HOOKS.md §1.1, §15). */
const HEADER_OFFSET = '--fl-header-offset';
const SCROLL_HIDDEN = 'data-fl-scroll-hidden';

/**
 * The nav preview states (HOOKS.md §1.5), named as the nav manifest's editor.previewStates keys, by what
 * each one pins open: every desktop dropdown, the mobile menu, every mobile sub-list.
 * @type {Readonly<{dropdowns: string, menu: string, subLists: string}>}
 */
export const PREVIEW_STATES = Object.freeze({
  dropdowns: 'dropdownOpen',
  menu: 'mobileMenuOpen',
  subLists: 'mobileDropdownOpen',
});

// How far the page scrolls before a nav is marked, where its preset gives no distance of its own (its options «Scrolled
// after», data-fl-nav-scrolled-after, and «Hide on scroll after», data-fl-nav-hide-after): scrolled past BG_AFTER_Y,
// hidden while scrolling down past HIDE_AFTER_Y, so a small scroll at the top neither hides it nor repaints it.
const HIDE_AFTER_Y = 80;
const BG_AFTER_Y = 20;

// Touch focuses a button on the compatibility mousedown, which comes after pointerup, so "focus caused by a
// pointer" is any focus shortly after a pointerdown that has not yet produced its click.
const POINTER_FOCUS_MS = 1000;

/**
 * Why each desktop dropdown is open. A dropdown is open while its set is non-empty:
 * 'hover' (mouse or pen inside it), 'focus' (keyboard focus inside it, hover mode only),
 * 'click' (opened from its toggle), 'initial' (rendered open by the template).
 * @typedef {object} DropdownState
 * @property {WeakMap<Element, Set<string>>} reasons
 * @property {Set<Element>} open
 * @property {number} pointerDownAt
 * @property {string} pointerType
 */

/**
 * @typedef {object} ScrollState
 * @property {Map<Element, {scrolledAfter: number, hideAfter: number}>} navs each nav and the distances it is marked at
 * @property {number} lastY
 */

/**
 * @typedef {object} StickyState
 * @property {Set<Element>} navs
 * @property {ResizeObserver} observer
 */

/**
 * @pre none.
 * @post Returns whether el carries the open mark.
 * @param {Element} el
 * @returns {boolean}
 */
function isOpen(el) {
  return el.hasAttribute(OPEN);
}

/**
 * @pre none.
 * @post Binds, once per document, the delegated dropdown controller and the menu/sub-list toggles.
 * @param {Document} doc
 * @returns {void}
 */
export function bindNav(doc) {
  bindOnce(doc, 'nav.dropdowns', bindDropdowns);
  bindOnce(doc, 'nav.toggles', bindToggles);
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every [data-fl-nav] under root is marked as the window scrolls, and one that stays on screen keeps a fragment
 *       jump below its bar (registerStickyNavs); every dropdown under root rendered open has its toggles'
 *       aria-expanded synced to that state; every toggle under root whose target exists has its aria-expanded synced
 *       to the target's open mark, and names the target in aria-controls when the template did not.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initNav(root) {
  const doc = docOf(root);
  const state = dropdownState(doc);
  for (const dropdown of queryAll(root, DROPDOWN)) {
    if (reasonsOf(state, dropdown).size > 0) {
      applyDropdown(dropdown, true);
    }
  }
  for (const button of queryAll(root, TOGGLE)) {
    const target = toggleTarget(doc, button);
    if (target !== null) {
      if (!button.hasAttribute('aria-controls')) {
        button.setAttribute('aria-controls', target.id);
      }
      decorateToggle(button, isOpen(target));
    }
  }
  const navs = queryAll(root, NAV);
  registerScrollNavs(doc, navs);
  registerStickyNavs(doc, navs);
}

/**
 * @pre none.
 * @post Returns doc's shared dropdown state, created empty on first use.
 * @param {Document} doc
 * @returns {DropdownState}
 */
function dropdownState(doc) {
  return docState(doc, 'nav.dropdowns', () => ({
    reasons: new WeakMap(),
    open: new Set(),
    pointerDownAt: 0,
    pointerType: '',
  }));
}

/**
 * @pre dropdown carries data-fl-dropdown.
 * @post Returns true when its value is 'click'; any other value is hover mode, the default.
 * @param {Element} dropdown
 * @returns {boolean}
 */
function isClickMode(dropdown) {
  return dropdown.getAttribute('data-fl-dropdown') === 'click';
}

/**
 * @pre none.
 * @post Returns true when el carries data-fl-pinned.
 * @param {Element} el
 * @returns {boolean}
 */
function isPinned(el) {
  return el.hasAttribute(PINNED);
}

/**
 * @pre dropdown carries data-fl-dropdown.
 * @post Returns the dropdown's reason set, seeded on first use with 'initial' when its toggle was rendered
 *       with aria-expanded="true"; an open dropdown is recorded in state.open.
 * @param {DropdownState} state
 * @param {Element} dropdown
 * @returns {Set<string>}
 */
function reasonsOf(state, dropdown) {
  let reasons = state.reasons.get(dropdown);
  if (reasons === undefined) {
    const toggle = dropdown.querySelector(DROPDOWN_TOGGLE);
    reasons = new Set(toggle !== null && toggle.getAttribute('aria-expanded') === 'true' ? ['initial'] : []);
    state.reasons.set(dropdown, reasons);
    if (reasons.size > 0) {
      state.open.add(dropdown);
    }
  }
  return reasons;
}

/**
 * @pre dropdown carries data-fl-dropdown.
 * @post The panel carries the open mark while open and none while closed, and every toggle's aria-expanded matches;
 *       the panel's and the chevrons' looks are their presets' (Closed, Open).
 * @param {Element} dropdown
 * @param {boolean} open
 * @returns {void}
 */
export function applyDropdown(dropdown, open) {
  dropdown.querySelector(DROPDOWN_PANEL)?.toggleAttribute(OPEN, open);
  for (const toggle of dropdown.querySelectorAll(DROPDOWN_TOGGLE)) {
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
}

/**
 * @pre dropdown carries data-fl-dropdown.
 * @post Unless dropdown is pinned: change has edited its reason set, and its DOM and state.open reflect
 *       whether any reason remains.
 * @param {DropdownState} state
 * @param {Element} dropdown
 * @param {(reasons: Set<string>) => void} change
 * @returns {void}
 */
function changeDropdown(state, dropdown, change) {
  if (isPinned(dropdown)) {
    return;
  }
  const reasons = reasonsOf(state, dropdown);
  change(reasons);
  const open = reasons.size > 0;
  if (open) {
    state.open.add(dropdown);
  } else {
    state.open.delete(dropdown);
  }
  applyDropdown(dropdown, open);
}

/**
 * @pre none.
 * @post Returns the hover-mode dropdown the pointer event concerns, or null for touch pointers, click-mode
 *       dropdowns and targets outside any dropdown.
 * @param {PointerEvent} event
 * @returns {Element | null}
 */
function hoverTarget(event) {
  if (event.pointerType === 'touch') {
    return null;
  }
  const dropdown = closestTo(event.target, DROPDOWN);
  return dropdown !== null && !isClickMode(dropdown) ? dropdown : null;
}

/**
 * @pre none.
 * @post Returns true while a pointerdown has not yet produced its click (or been cancelled), within
 *       POINTER_FOCUS_MS.
 * @param {DropdownState} state
 * @returns {boolean}
 */
function focusFromPointer(state) {
  return state.pointerDownAt !== 0 && Date.now() - state.pointerDownAt < POINTER_FOCUS_MS;
}

/**
 * @pre event is a click.
 * @post Returns 'keyboard' for a click with detail 0 (keyboard activation or element.click()), otherwise the
 *       click's pointerType, falling back to the last pointerdown's type and then 'mouse'.
 * @param {DropdownState} state
 * @param {MouseEvent} event
 * @returns {string}
 */
function clickKind(state, event) {
  if (event.detail === 0) {
    return 'keyboard';
  }
  const type = /** @type {Partial<PointerEvent>} */ (event).pointerType;
  if (typeof type === 'string' && type !== '') {
    return type;
  }
  return state.pointerType !== '' ? state.pointerType : 'mouse';
}

/**
 * @pre event is a click on one of dropdown's [data-fl-dropdown-toggle] elements.
 * @post Click mode: the dropdown toggles. Hover mode: keyboard and touch clicks toggle it, while mouse and pen
 *       clicks leave it to hover.
 * @param {DropdownState} state
 * @param {Element} dropdown
 * @param {MouseEvent} event
 * @returns {void}
 */
function toggleDropdown(state, dropdown, event) {
  if (!isClickMode(dropdown)) {
    const kind = clickKind(state, event);
    if (kind !== 'keyboard' && kind !== 'touch') {
      return;
    }
  }
  event.preventDefault();
  changeDropdown(state, dropdown, (reasons) => {
    if (reasons.size > 0) {
      reasons.clear();
    } else {
      reasons.add('click');
    }
  });
}

/**
 * @pre Runs once per document (bindOnce).
 * @post Delegated listeners on doc open and close every desktop dropdown: hover (mouse/pen) and keyboard
 *       focus in hover mode, toggle clicks, outside clicks and Escape in both modes.
 * @param {Document} doc
 * @returns {void}
 */
function bindDropdowns(doc) {
  const state = dropdownState(doc);

  doc.addEventListener('pointerdown', (event) => {
    state.pointerDownAt = Date.now();
    state.pointerType = event.pointerType !== '' ? event.pointerType : 'mouse';
  }, true);
  doc.addEventListener('pointercancel', () => {
    state.pointerDownAt = 0;
  }, true);

  doc.addEventListener('pointerover', (event) => {
    const dropdown = hoverTarget(event);
    if (dropdown !== null && !holds(dropdown, event.relatedTarget)) {
      changeDropdown(state, dropdown, (reasons) => reasons.add('hover'));
    }
  });
  doc.addEventListener('pointerout', (event) => {
    const dropdown = hoverTarget(event);
    if (dropdown !== null && !holds(dropdown, event.relatedTarget)) {
      changeDropdown(state, dropdown, (reasons) => reasons.delete('hover'));
    }
  });

  doc.addEventListener('focusin', (event) => {
    const dropdown = closestTo(event.target, DROPDOWN);
    if (dropdown === null || isClickMode(dropdown) || holds(dropdown, event.relatedTarget) || focusFromPointer(state)) {
      return;
    }
    changeDropdown(state, dropdown, (reasons) => reasons.add('focus'));
  });
  doc.addEventListener('focusout', (event) => {
    const dropdown = closestTo(event.target, DROPDOWN);
    if (dropdown === null || isClickMode(dropdown) || holds(dropdown, event.relatedTarget)) {
      return;
    }
    changeDropdown(state, dropdown, (reasons) => {
      reasons.delete('focus');
      reasons.delete('click');
    });
  });

  doc.addEventListener('click', (event) => {
    const toggle = closestTo(event.target, DROPDOWN_TOGGLE);
    const dropdown = toggle === null ? null : toggle.closest(DROPDOWN);
    if (dropdown !== null) {
      toggleDropdown(state, dropdown, event);
    }
    for (const open of [...state.open]) {
      if (!open.isConnected) {
        state.open.delete(open);
      } else if (!holds(open, event.target)) {
        changeDropdown(state, open, (reasons) => reasons.clear());
      }
    }
    state.pointerDownAt = 0;
  });

  doc.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
      return;
    }
    for (const open of [...state.open]) {
      if (!open.isConnected) {
        state.open.delete(open);
        continue;
      }
      if (isPinned(open)) {
        continue;
      }
      const hadFocus = holds(open, doc.activeElement);
      changeDropdown(state, open, (reasons) => reasons.clear());
      const toggle = open.querySelector(DROPDOWN_TOGGLE);
      if (hadFocus && toggle !== null) {
        /** @type {HTMLElement} */ (toggle).focus();
      }
    }
  });
}

/**
 * @pre button carries data-fl-toggle.
 * @post Returns the element of doc whose id is the button's data-fl-toggle value, or null.
 * @param {Document} doc
 * @param {Element} button
 * @returns {HTMLElement | null}
 */
export function toggleTarget(doc, button) {
  const id = button.getAttribute('data-fl-toggle');
  return id ? doc.getElementById(id) : null;
}

/**
 * @pre button carries data-fl-toggle.
 * @post The button's aria-expanded is open; its bars' and chevron's looks follow it (their presets' Open look).
 * @param {Element} button
 * @param {boolean} open
 * @returns {void}
 */
export function decorateToggle(button, open) {
  button.setAttribute('aria-expanded', String(open));
}

/**
 * @pre target is the element a [data-fl-toggle] names.
 * @post target carries the open mark when open and none when not; its look, a fade included, is its preset's (Closed,
 *       Appearing).
 * @param {Element} target
 * @param {boolean} open
 * @returns {void}
 */
export function showToggleTarget(target, open) {
  target.toggleAttribute(OPEN, open);
}

/**
 * @pre Runs once per document (bindOnce).
 * @post A delegated click on any [data-fl-toggle] flips its target's open mark and the button's aria-expanded; a pinned
 *       target never changes. A link to an anchor of the page followed from an open target (the phone menu) closes it,
 *       and the page scrolls to what it names once it has closed (followFromMenu). Escape closes, as a disclosure does
 *       (WAI-ARIA): the innermost open target that holds the focus, or whose button has it, with the focus back on its
 *       button (a sub-list inside the menu first, the menu on the next Escape); with the focus elsewhere, every open target,
 *       the focus left where it is; with the focus in an open dialog (a popup opened from the menu), none, as the Escape
 *       is the dialog's. The keyboard moving the focus from a target or its button to an element outside
 *       both closes it, so it never leaves a panel open behind the focus: a sub-list when the focus moves on through
 *       the menu, the menu and its sub-lists when it leaves the menu. A focus a pointer moves (a click or a tap
 *       elsewhere, which closes no disclosure), one that goes nowhere (the browser's own interface) and one moving
 *       into an open dialog (a popup opened from the menu, which gives the focus back to its opener on close) close
 *       nothing.
 * @param {Document} doc
 * @returns {void}
 */
function bindToggles(doc) {
  doc.addEventListener('click', (event) => {
    const anchor = closestTo(event.target, 'a[href]');
    const fragment = anchor === null ? null : pageFragment(doc, anchor);
    if (anchor !== null && fragment !== null) {
      followFromMenu(doc, event, anchor, fragment);
      return;
    }
    const button = closestTo(event.target, TOGGLE);
    if (button === null) {
      return;
    }
    const target = toggleTarget(doc, button);
    if (target === null || isPinned(target)) {
      return;
    }
    const open = !isOpen(target);
    showToggleTarget(target, open);
    decorateToggle(button, open);
  });

  doc.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || closestTo(doc.activeElement, 'dialog[open]') !== null) {
      return;
    }
    const open = [];
    for (const button of queryAll(doc, TOGGLE)) {
      const target = toggleTarget(doc, button);
      if (target !== null && isOpen(target) && !isPinned(target)) {
        open.push({ button, target });
      }
    }
    const focused = open.filter(({ button, target }) => button === doc.activeElement || holds(target, doc.activeElement));
    const innermost = focused.find(({ target }) => focused.every((other) => other.target === target || !target.contains(other.target)));
    for (const { button, target } of innermost === undefined ? open : [innermost]) {
      showToggleTarget(target, false);
      decorateToggle(button, false);
    }
    if (innermost !== undefined) {
      /** @type {HTMLElement} */ (innermost.button).focus();
    }
  });

  const pointer = dropdownState(doc);
  doc.addEventListener('focusout', (event) => {
    const next = event.relatedTarget;
    if (next === null || focusFromPointer(pointer) || closestTo(next, 'dialog[open]') !== null) {
      return;
    }
    for (const button of queryAll(doc, TOGGLE)) {
      const target = toggleTarget(doc, button);
      if (target === null || !isOpen(target) || isPinned(target)) {
        continue;
      }
      const left = holds(target, event.target) || holds(button, event.target);
      if (left && !holds(target, next) && !holds(button, next)) {
        showToggleTarget(target, false);
        decorateToggle(button, false);
      }
    }
  });
}

/**
 * @pre event is a click on anchor, a link to fragment on doc's own page (pageFragment()).
 * @post Nothing changes for a click that opens the link elsewhere (opensElsewhere()) or a link to an element inside a
 *       dialog: a popup opens over the target, which stays open behind it, so the focus can go back to the link when
 *       the popup closes. Otherwise every open, unpinned toggle target holding anchor is closed, its button no longer
 *       expanded. When one was, the click is not yet prevented, and fragment names an element, the click is prevented,
 *       and once the closing is over (settled()) the scroll padding is measured again and the page goes to that element
 *       as any in-page link takes it (travel()), then arrives there (arrive()). The browser's
 *       jump and the smooth scroll would both run at once, below the open menu, which the padding still measures and
 *       the page still lays out.
 * @param {Document} doc
 * @param {MouseEvent} event
 * @param {Element} anchor
 * @param {string} fragment
 * @returns {void}
 */
function followFromMenu(doc, event, anchor, fragment) {
  const named = fragmentTarget(doc, fragment);
  if (opensElsewhere(event, anchor) || (named !== null && named.closest('dialog') !== null)) {
    return;
  }
  /** @type {Element[]} */
  const closed = [];
  for (const toggle of queryAll(doc, TOGGLE)) {
    const target = toggleTarget(doc, toggle);
    if (target !== null && !isPinned(target) && isOpen(target) && target.contains(anchor)) {
      showToggleTarget(target, false);
      decorateToggle(toggle, false);
      closed.push(target);
    }
  }
  if (closed.length === 0 || event.defaultPrevented || named === null) {
    return;
  }
  event.preventDefault();
  const pointer = event.detail > 0;
  void settled(closed).then(() => {
    registerStickyNavs(doc, queryAll(doc, NAV));
    travel(doc, () => topOf(doc, named), (behavior) => named.scrollIntoView({ behavior, block: 'start' }));
    arrive(doc, named, fragment, pointer);
  });
}

/**
 * @pre targets were closed in this task.
 * @post Resolves once every CSS transition running in the nav that holds each target, or in the target outside a nav,
 *       has ended or been cancelled; at once with none, or in a browser that lists no animations. The nav, since its
 *       height is what the jump stops below. Transitions only: a motion that loops inside never ends.
 * @param {Element[]} targets
 * @returns {Promise<unknown>}
 */
function settled(targets) {
  const transitions = targets
    .map((target) => target.closest(NAV) ?? target)
    .flatMap((box) => (typeof box.getAnimations === 'function' ? box.getAnimations({ subtree: true }) : []))
    .filter((animation) => 'transitionProperty' in animation);
  return Promise.all(transitions.map((transition) => transition.finished.catch(() => null)));
}

/**
 * @pre none.
 * @post Returns the whole number of px el's attribute name gives (a preset's option), else fallback.
 * @param {Element} el
 * @param {string} name
 * @param {number} fallback
 * @returns {number}
 */
function distance(el, name, fallback) {
  const value = el.getAttribute(name) ?? '';
  return /^\d+$/.test(value) ? Number(value) : fallback;
}

/**
 * @pre navs carry data-fl-nav and belong to doc.
 * @post navs are tracked by doc's single passive window scroll listener (bound on first use), and marked for the
 *       current scroll at once.
 * @param {Document} doc
 * @param {Element[]} navs
 * @returns {void}
 */
function registerScrollNavs(doc, navs) {
  const win = doc.defaultView;
  if (navs.length === 0 || win === null) {
    return;
  }
  /** @type {ScrollState} */
  const state = docState(doc, 'nav.scroll', () => ({ navs: new Map(), lastY: win.scrollY }));
  for (const nav of navs) {
    state.navs.set(nav, { scrolledAfter: distance(nav, 'data-fl-nav-scrolled-after', BG_AFTER_Y), hideAfter: distance(nav, 'data-fl-nav-hide-after', HIDE_AFTER_Y) });
  }
  bindOnce(doc, 'nav.scroll', () => {
    win.addEventListener('scroll', () => onScroll(win, state), { passive: true });
  });
  onScroll(win, state);
}

/**
 * @pre navs carry data-fl-nav and belong to doc.
 * @post navs are watched by doc's single ResizeObserver (created on first use), which keeps the page's top scroll
 *       padding at the tallest one that stays on screen (padBelow), so a jump to a fragment, the browser's or the smooth
 *       scroll's (scroll.js), stops below the bar; the padding is set at once too, since the browser's jump to the
 *       page's own fragment may come before the observer's first report. Does nothing without ResizeObserver.
 * @param {Document} doc
 * @param {Element[]} navs
 * @returns {void}
 */
function registerStickyNavs(doc, navs) {
  const Observer = doc.defaultView?.ResizeObserver;
  if (navs.length === 0 || typeof Observer !== 'function') {
    return;
  }
  /** @type {StickyState} */
  const state = docState(doc, 'nav.sticky', () => {
    /** @type {Set<Element>} */
    const watched = new Set();
    /** @type {StickyState} */
    const created = { navs: watched, observer: new Observer(() => padBelow(doc, created)) };
    return created;
  });
  for (const nav of navs) {
    if (!state.navs.has(nav)) {
      state.navs.add(nav);
      // Its border box, the height padBelow() reads: a Scrolled look that changes its padding leaves its content alone.
      state.observer.observe(nav, { box: 'border-box' });
    }
  }
  padBelow(doc, state);
}

/**
 * @pre state is doc's sticky state (registerStickyNavs).
 * @post doc's root carries scroll-padding-top of the tallest connected nav's height among those whose position keeps
 *       them on screen (sticky or fixed, the preset's), rounded up to a pixel, or none without one; a nav that left
 *       the document is dropped and no longer observed (the editor's preview replaces the nav on every server render).
 * @param {Document} doc
 * @param {StickyState} state
 * @returns {void}
 */
function padBelow(doc, state) {
  let height = 0;
  for (const nav of [...state.navs]) {
    if (!nav.isConnected) {
      state.navs.delete(nav);
      state.observer.unobserve(nav);
      continue;
    }
    const position = doc.defaultView?.getComputedStyle(nav).position;
    if (position === 'sticky' || position === 'fixed') {
      height = Math.max(height, nav.getBoundingClientRect().height);
    }
  }
  const style = inlineStyle(doc.documentElement);
  if (height > 0) {
    style.setProperty('scroll-padding-top', `${wholePixels(height)}px`);
  } else {
    style.removeProperty('scroll-padding-top');
  }
  headerOffset(doc);
}

/**
 * @pre height is a measured height in px.
 * @post Returns it rounded up to a whole pixel, past the sub-pixel noise a moving transform leaves on a measure (70.0001
 *       while a bar slides back in is 70), which no resize reports.
 * @param {number} height
 * @returns {number}
 */
function wholePixels(height) {
  return Math.ceil(height - 0.01);
}

/**
 * @pre none.
 * @post doc's root carries --fl-header-offset, the tallest connected nav's height, rounded up to a pixel, among those
 *       whose position keeps them on screen (sticky or fixed) and that do not hide on scroll now; none without one. A
 *       change sends HEADER_OFFSET_EVENT on doc, so a sticky element below the header sticks at the new line.
 * @param {Document} doc
 * @returns {void}
 */
function headerOffset(doc) {
  let height = 0;
  for (const nav of queryAll(doc, NAV)) {
    const position = doc.defaultView?.getComputedStyle(nav).position;
    if (!nav.hasAttribute(SCROLL_HIDDEN) && (position === 'sticky' || position === 'fixed')) {
      height = Math.max(height, nav.getBoundingClientRect().height);
    }
  }
  const style = inlineStyle(doc.documentElement);
  const value = height > 0 ? `${wholePixels(height)}px` : '';
  if (style.getPropertyValue(HEADER_OFFSET) === value) {
    return;
  }
  if (value === '') {
    style.removeProperty(HEADER_OFFSET);
  } else {
    style.setProperty(HEADER_OFFSET, value);
  }
  doc.dispatchEvent(new Event(HEADER_OFFSET_EVENT));
}

/**
 * @pre state was built by registerScrollNavs for win's document.
 * @post Every nav carries data-fl-scroll-hidden while the page scrolls down past its hide distance and data-fl-scrolled
 *       past its scrolled distance, and neither otherwise; their looks are the nav's preset's (Hidden on scroll,
 *       Scrolled); disconnected navs are dropped. A nav that hides or shows again moves the header's offset.
 * @param {Window} win
 * @param {ScrollState} state
 * @returns {void}
 */
function onScroll(win, state) {
  const y = win.scrollY;
  let moved = false;
  for (const [nav, at] of [...state.navs]) {
    if (!nav.isConnected) {
      state.navs.delete(nav);
      continue;
    }
    const hidden = nav.hasAttribute(SCROLL_HIDDEN);
    moved = nav.toggleAttribute(SCROLL_HIDDEN, y > state.lastY && y > at.hideAfter) !== hidden || moved;
    nav.toggleAttribute(SCROLLED, y > at.scrolledAfter);
  }
  state.lastY = y;
  if (moved) {
    headerOffset(win.document);
  }
}

/**
 * @pre none.
 * @post Unobserves and forgets every [data-fl-nav] bar under root from sticky and scroll tracking.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyNav(root) {
  const doc = docOf(root);
  /** @type {StickyState | undefined} */
  const sticky = peekState(doc, 'nav.sticky');
  /** @type {ScrollState | undefined} */
  const scroll = peekState(doc, 'nav.scroll');
  if (sticky === undefined && scroll === undefined) {
    return;
  }
  for (const nav of queryAll(root, NAV)) {
    if (sticky?.navs.delete(nav)) {
      sticky.observer.unobserve(nav);
    }
    scroll?.navs.delete(nav);
  }
}
