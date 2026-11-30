import { PINNED_ATTR } from './hooks';
import { BAR, DROPDOWN, PREVIEW_STATES, TOGGLE, applyDropdown, decorateToggle, showToggleTarget, toggleTarget } from '../../../runtime/nav.js';

/**
 * Preview-state pinning in the frame (P4-CONTRACTS §4.3 `states`), the client twin of the nav templates'
 * preview states (HOOKS.md §1.5): the same open marks and `data-fl-pinned` the server renders, so a state
 * toggle shows at once; the server render that follows confirms it. The state names, the hooks and the
 * marks (a panel's data-fl-open, a toggle's aria-expanded) are the runtime's own (resources/runtime/nav.js); what
 * they look like is the presets'. A pinned element names the state that pinned it, so one the server pinned under
 * another name (an imported menu's `menuOpen`) follows that state.
 */

/**
 * @pre el is an element of the frame document.
 * @post el carries data-fl-pinned naming state when state is given, and none when it is null.
 */
function setPinned(el: Element, state: string | null): void {
  if (state !== null) {
    el.setAttribute(PINNED_ATTR, state);
  } else {
    el.removeAttribute(PINNED_ATTR);
  }
}

/**
 * @pre none.
 * @post Returns the state el's data-fl-pinned names, else fallback (an element not pinned, or pinned unnamed).
 */
function pinnedState(el: Element, fallback: string): string {
  const state = el.getAttribute(PINNED_ATTR);
  return state === null || state === '' ? fallback : state;
}

/**
 * @pre dropdown carries data-fl-dropdown; state is the preview state it follows.
 * @post The dropdown is pinned open under state with the runtime's open marks (the panel's data-fl-open, the
 *       toggles' aria-expanded) when open; a dropdown pinned earlier is unpinned and closed when not; an unpinned
 *       dropdown is left to the runtime.
 */
function pinDropdown(dropdown: Element, state: string, open: boolean): void {
  if (!open && !dropdown.hasAttribute(PINNED_ATTR)) {
    return;
  }
  applyDropdown(dropdown, open);
  setPinned(dropdown, open ? state : null);
}

/**
 * @pre button carries data-fl-toggle; target is the element it names; state is the preview state it follows.
 * @post target is pinned open under state (data-fl-open, data-fl-pinned) and the button expanded when open; a target
 *       pinned earlier is unpinned, closed and the button collapsed when not; an unpinned target is left to the
 *       runtime.
 */
function pinToggle(button: Element, target: Element, state: string, open: boolean): void {
  if (!open && !target.hasAttribute(PINNED_ATTR)) {
    return;
  }
  showToggleTarget(target, open);
  setPinned(target, open ? state : null);
  decorateToggle(button, open);
}

/**
 * @pre doc holds component markup with the HOOKS.md nav hooks (or none); scope is doc or an element of it.
 * @post Each dropdown and toggle under scope follows its preview state: the one its data-fl-pinned names, else the
 *       nav's (the runtime's PREVIEW_STATES) for its kind. In `states` → it is pinned open as the server renders
 *       it; absent → one pinned for it is unpinned and closed. Idempotent.
 */
export function applyPreviewStates(doc: Document, states: ReadonlyArray<string>, scope: ParentNode = doc): void {
  const on = new Set(states);
  for (const dropdown of scope.querySelectorAll(DROPDOWN)) {
    const state = pinnedState(dropdown, PREVIEW_STATES.dropdowns);
    pinDropdown(dropdown, state, on.has(state));
  }
  for (const button of scope.querySelectorAll(TOGGLE)) {
    const target = toggleTarget(doc, button);
    if (target === null) {
      continue;
    }
    const state = pinnedState(target, button.querySelector(BAR) !== null ? PREVIEW_STATES.menu : PREVIEW_STATES.subLists);
    pinToggle(button, target, state, on.has(state));
  }
}
