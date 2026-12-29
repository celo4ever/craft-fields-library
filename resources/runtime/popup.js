// Popups (HOOKS.md §18, docs/specs/POPUPS.md): a Section drawn as a native dialog, [data-fl-popup], opened modally by a
// link to its id, by the page's address, or by the trigger its preset names, as often as its preset allows. While open,
// the dialog and its panel carry data-fl-open, which their Closed and Appearing looks read. A pinned popup (the editor's
// preview) is left alone. It writes nothing else but its storage key, fl-popup:<id>.
import { bindOnce, closestTo, docOf, docState, queryAll } from './dom.js';
import { fragmentTarget } from './scroll.js';

const POPUP = 'dialog[data-fl-popup]';
const OPEN = 'data-fl-open';
const CLOSE = '[data-fl-popup-close]';
const KEY = 'fl-popup:';
const DAY = 86_400_000;
/** The fallbacks of the preset's options: seconds of delay, a scroll depth in %, days between two showings. */
const FALLBACK = { delay: 5, depth: 50, days: 7 };

/**
 * @typedef {object} PopupState
 * @property {WeakSet<HTMLDialogElement>} tracked The popups set up, each once.
 * @property {Set<HTMLDialogElement>} atDepth The popups waiting for their scroll depth.
 * @property {Set<HTMLDialogElement>} onExit The popups waiting for the pointer to leave the page.
 * @property {Map<HTMLDialogElement, number>} timers Pending delay timers keyed by popup, cancelled if disconnected.
 * @property {Map<HTMLDialogElement, () => void>} onLoad Pending load listeners for scroll-depth popups, removed if disconnected.
 * @property {WeakMap<HTMLDialogElement, Element | null>} openers What had focus when each popup opened.
 * @property {EventTarget | null} down Where the last pointer press began, so a press inside a panel released on its
 *           layer (a text selection) does not close it.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's popup state, created empty once.
 * @param {Document} doc
 * @returns {PopupState}
 */
function stateOf(doc) {
  return docState(doc, 'popups', () => ({
    tracked: new WeakSet(),
    atDepth: new Set(),
    onExit: new Set(),
    timers: new Map(),
    onLoad: new Map(),
    openers: new WeakMap(),
    down: null,
  }));
}

/**
 * @pre doc is a document; state is its popup state.
 * @post Any disconnected popup is removed from atDepth and onExit, and any pending delay timer or load listener for it
 *       is cancelled and cleared.
 * @param {Document} doc
 * @param {PopupState} state
 * @returns {void}
 */
function prune(doc, state) {
  const win = doc.defaultView;
  for (const dialog of [...state.atDepth]) {
    if (!dialog.isConnected) {
      state.atDepth.delete(dialog);
    }
  }
  for (const dialog of [...state.onExit]) {
    if (!dialog.isConnected) {
      state.onExit.delete(dialog);
    }
  }
  for (const [dialog, timer] of [...state.timers]) {
    if (!dialog.isConnected) {
      win?.clearTimeout(timer);
      state.timers.delete(dialog);
    }
  }
  for (const [dialog, listener] of [...state.onLoad]) {
    if (!dialog.isConnected) {
      win?.removeEventListener('load', listener);
      state.onLoad.delete(dialog);
    }
  }
}

/**
 * @pre none.
 * @post Returns el when it is a popup the runtime drives (not pinned by the editor's preview), else null.
 * @param {Element | null} el
 * @returns {HTMLDialogElement | null}
 */
function driven(el) {
  return el !== null && el.matches(POPUP) && !el.hasAttribute('data-fl-pinned') ? /** @type {HTMLDialogElement} */ (el) : null;
}

/**
 * @pre dialog is a popup.
 * @post The dialog and its element children (its panel) carry data-fl-open when open is true, and none when false.
 * @param {HTMLDialogElement} dialog
 * @param {boolean} open
 * @returns {void}
 */
function mark(dialog, open) {
  for (const el of [dialog, ...dialog.children]) {
    if (open) {
      el.setAttribute(OPEN, '');
    } else {
      el.removeAttribute(OPEN);
    }
  }
}

/**
 * @pre dialog is a driven popup of doc; opener is the control that opens it, null for what has focus.
 * @post Any other open popup is closed, then dialog is open as a modal with both marks, and opener is kept to get the
 *       focus back on close (a clicked link, which WebKit does not focus); nothing changes when it is already open. The
 *       marks come first: a preset hides a popup without them, and showModal() focuses the first control only of a
 *       dialog that shows. A dialog off the page stays closed, and one its preset hides at this width (Visible on) is
 *       closed again at once, since a modal that doesn't show leaves the page inert. Returns whether it is open.
 * @param {Document} doc
 * @param {HTMLDialogElement} dialog
 * @param {Element | null} [opener]
 * @returns {boolean}
 */
function open(doc, dialog, opener = null) {
  if (dialog.open) {
    return true;
  }
  if (!dialog.isConnected) {
    return false;
  }
  opener ??= doc.activeElement;
  for (const other of queryAll(doc, `${POPUP}[open]`)) {
    close(/** @type {HTMLDialogElement} */ (other));
  }
  stateOf(doc).openers.set(dialog, opener);
  mark(dialog, true);
  dialog.showModal();
  // Visible on hides the dialog itself with display none; its computed style says so in every engine at once, where
  // WebKit's checkVisibility() can still answer false for a dialog shown while the page loads.
  if (doc.defaultView?.getComputedStyle(dialog).display === 'none') {
    close(dialog);
    return false;
  }
  return true;
}

/**
 * @pre dialog is a popup.
 * @post It is closed without its marks; its own close event gives the focus back (bindPopup()).
 * @param {HTMLDialogElement} dialog
 * @returns {void}
 */
function close(dialog) {
  mark(dialog, false);
  if (dialog.open) {
    dialog.close();
  }
}

/**
 * @pre value is a data attribute's value, or null.
 * @post Returns it as a whole positive number, or fallback when it is none.
 * @param {string | null} value
 * @param {number} fallback
 * @returns {number}
 */
function count(value, fallback) {
  return value !== null && /^\d+$/.test(value) && Number(value) > 0 ? Number(value) : fallback;
}

/**
 * @pre dialog is a popup with an id.
 * @post Returns the storage its frequency keeps its showings in (session or local), or null for every page view.
 * @param {HTMLDialogElement} dialog
 * @returns {'sessionStorage' | 'localStorage' | null}
 */
function storeOf(dialog) {
  const shows = dialog.getAttribute('data-fl-popup-shows');
  return shows === 'session' ? 'sessionStorage' : shows === 'days' ? 'localStorage' : null;
}

/**
 * @pre dialog is a popup with an id of doc.
 * @post Returns true when its frequency lets an automatic trigger show it: every page view; once per session when the
 *       session holds no showing; once every few days when the last showing is older than its days. Storage the
 *       browser refuses lets it show (once per page, as every trigger fires once).
 * @param {Document} doc
 * @param {HTMLDialogElement} dialog
 * @returns {boolean}
 */
function allowed(doc, dialog) {
  const store = storeOf(dialog);
  if (store === null) {
    return true;
  }
  try {
    const seen = doc.defaultView?.[store].getItem(KEY + dialog.id) ?? null;
    if (seen === null) {
      return true;
    }
    return store === 'localStorage' && Date.now() - Number(seen) >= count(dialog.getAttribute('data-fl-popup-days'), FALLBACK.days) * DAY;
  } catch {
    return true;
  }
}

/**
 * @pre dialog is a popup with an id of doc.
 * @post Its showing is kept where its frequency reads it (a timestamp in local storage, a mark in session storage);
 *       nothing for every page view or when the browser refuses storage.
 * @param {Document} doc
 * @param {HTMLDialogElement} dialog
 * @returns {void}
 */
function remember(doc, dialog) {
  const store = storeOf(dialog);
  if (store === null) {
    return;
  }
  try {
    doc.defaultView?.[store].setItem(KEY + dialog.id, String(Date.now()));
  } catch {
    // Storage refused: the popup may show again on a later page.
  }
}

/**
 * @pre dialog is a driven popup of doc whose automatic trigger has fired.
 * @post It opens and its showing is kept, unless another popup is open or its frequency forbids it; a popup that didn't
 *       open (off the page, or hidden at this width) counts no showing.
 * @param {Document} doc
 * @param {HTMLDialogElement} dialog
 * @returns {void}
 */
function trigger(doc, dialog) {
  if (!dialog.isConnected || queryAll(doc, `${POPUP}[open]`).length > 0 || !allowed(doc, dialog)) {
    return;
  }
  if (open(doc, dialog)) {
    remember(doc, dialog);
  }
}

/**
 * @pre doc is a document.
 * @post Returns true on a page Craft renders for a preview (Live Preview, a preview link), where no automatic trigger
 *       fires, so an author's edits never count as showings.
 * @param {Document} doc
 * @returns {boolean}
 */
function previewing(doc) {
  const search = doc.defaultView?.location.search ?? '';
  return /[?&]x-craft-(live-)?preview=/.test(search);
}

/**
 * @pre doc is a document.
 * @post Returns the driven popup the page's address names, or null.
 * @param {Document} doc
 * @returns {HTMLDialogElement | null}
 */
function addressed(doc) {
  const hash = doc.defaultView?.location.hash ?? '';
  return hash.length > 1 ? driven(fragmentTarget(doc, hash)) : null;
}

/**
 * @pre doc is a document.
 * @post Once per document:
 *       - a click on a link to a popup's id opens it (the click prevented, so the page's smooth scroll does not run);
 *       - a click on a link from an open popup to an element of the page closes the popup;
 *       - a click on a popup's Close button, or on its layer outside the panel (pressed there too), closes it;
 *       - an address change to a popup's id opens it;
 *       - a scroll at a waiting popup's depth, or the pointer leaving the page's top edge, fires its trigger once.
 * @param {Document} doc
 * @returns {void}
 */
export function bindPopups(doc) {
  bindOnce(doc, 'popups', () => {
    const win = doc.defaultView;
    const state = stateOf(doc);
    doc.addEventListener('pointerdown', (event) => {
      state.down = event.target;
    }, true);
    doc.addEventListener('pointercancel', () => {
      state.down = null;
    }, true);
    doc.addEventListener('click', (event) => {
      prune(doc, state);
      const down = state.down;
      state.down = null;
      const link = closestTo(event.target, 'a[href^="#"]');
      const named = link === null ? null : fragmentTarget(doc, link.getAttribute('href') ?? '');
      const target = driven(named);
      if (link !== null && target !== null) {
        event.preventDefault();
        open(doc, target, link);
        return;
      }
      // A link from an open popup to the page closes it, before the page's smooth scroll runs.
      const holder = link === null || named === null ? null : driven(link.closest(POPUP));
      if (holder !== null && holder.open && !holder.contains(named)) {
        close(holder);
        return;
      }
      const button = closestTo(event.target, CLOSE);
      const dialog = driven(button?.closest(POPUP) ?? null) ?? driven(event.target instanceof Element ? event.target : null);
      if (dialog !== null && (button !== null || (event.target === dialog && down === dialog))) {
        close(dialog);
      }
    });
    win?.addEventListener('hashchange', () => {
      const target = addressed(doc);
      if (target !== null) {
        open(doc, target);
      }
    });
    let queued = false;
    win?.addEventListener('scroll', () => {
      prune(doc, state);
      if (queued || state.atDepth.size === 0) {
        return;
      }
      queued = true;
      win.requestAnimationFrame(() => {
        queued = false;
        const room = doc.documentElement.scrollHeight - win.innerHeight;
        const depth = room > 0 ? (win.scrollY / room) * 100 : 100;
        for (const dialog of [...state.atDepth]) {
          if (!dialog.isConnected) {
            state.atDepth.delete(dialog);
            continue;
          }
          if (depth >= count(dialog.getAttribute('data-fl-popup-depth'), FALLBACK.depth)) {
            state.atDepth.delete(dialog);
            trigger(doc, dialog);
          }
        }
      });
    }, { passive: true });
    doc.addEventListener('mouseout', (event) => {
      if (event.relatedTarget === null && event.clientY <= 0) {
        prune(doc, state);
        for (const dialog of [...state.onExit]) {
          state.onExit.delete(dialog);
          trigger(doc, dialog);
        }
      }
    });
  });
}

/**
 * @pre dialog is a driven popup of doc, set up once.
 * @post Its own close (Escape, the Close button, a click outside, a form of method dialog) takes its marks off and
 *       gives the focus back to what had it; its trigger waits (a delay, a depth, the exit edge), unless Craft renders
 *       a preview. A depth trigger fires once the page has loaded when the page is too short to scroll.
 * @param {Document} doc
 * @param {HTMLDialogElement} dialog
 * @returns {void}
 */
function bindPopup(doc, dialog) {
  const state = stateOf(doc);
  dialog.addEventListener('close', () => {
    mark(dialog, false);
    const opener = state.openers.get(dialog);
    state.openers.delete(dialog);
    // A link to the page moved the focus there already (scroll.js's arrive()).
    const active = doc.activeElement;
    const left = active !== null && active !== doc.body && !dialog.contains(active);
    if (opener instanceof HTMLElement && opener.isConnected && opener !== doc.body && !left) {
      opener.focus({ preventScroll: true });
    }
  });
  if (previewing(doc)) {
    return;
  }
  const opens = dialog.getAttribute('data-fl-popup-opens');
  const win = doc.defaultView;
  if (opens === 'delay') {
    if (win !== null) {
      const timer = win.setTimeout(() => {
        state.timers.delete(dialog);
        if (dialog.isConnected) {
          trigger(doc, dialog);
        }
      }, count(dialog.getAttribute('data-fl-popup-delay'), FALLBACK.delay) * 1000);
      state.timers.set(dialog, timer);
    }
  } else if (opens === 'scroll') {
    state.atDepth.add(dialog);
    // A page too short to scroll shows all of itself already, so its depth is reached once it has loaded.
    const short = () => {
      state.onLoad.delete(dialog);
      const view = doc.defaultView;
      if (view !== null && dialog.isConnected && state.atDepth.has(dialog) && doc.documentElement.scrollHeight - view.innerHeight <= 0) {
        state.atDepth.delete(dialog);
        trigger(doc, dialog);
      }
    };
    if (doc.readyState === 'complete') {
      short();
    } else if (win !== null) {
      state.onLoad.set(dialog, short);
      win.addEventListener('load', short, { once: true });
    }
  } else if (opens === 'exit') {
    state.onExit.add(dialog);
  }
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Disconnected popups are pruned; every driven popup under root is set up once (bindPopup()), and opens when it is
 *       set up while the page's address names it.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initPopups(root) {
  const doc = docOf(root);
  const state = stateOf(doc);
  prune(doc, state);
  for (const el of queryAll(root, POPUP)) {
    const dialog = driven(el);
    if (dialog !== null && !state.tracked.has(dialog)) {
      state.tracked.add(dialog);
      bindPopup(doc, dialog);
      if (addressed(doc) === dialog) {
        open(doc, dialog);
      }
    }
  }
}
