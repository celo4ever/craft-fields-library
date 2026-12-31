// A form's submit at the end of its last row (a newsletter on one line) lined up with that row's field: the forms
// adapter marks its wrapper data-fl-form-inline (HOOKS.md §12), and the offset is measured, since the label above the
// field and the field's height follow the Brand and the preset, which no stylesheet can read off another element.
import { docOf, docState, inlineStyle, isRendered, peekState, queryAll } from './dom.js';

const HOOK = '[data-fl-form-inline]';
const CONTROL = 'input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button]):not([type=reset]), select, textarea';
const BUTTON = 'button, input[type=submit]';
const OFFSET = '--fl-form-inline-offset';
// The alignments under which the wrapper's top is its row's, whatever its own height: any other a preset gives it
// would move the wrapper with the padding it measures, so the preset keeps the alignment.
const TOP_ALIGNED = ['', 'auto', 'normal', 'stretch', 'start', 'flex-start', 'self-start'];

/**
 * @typedef {object} InlineRow
 * @property {HTMLElement} hook the submit's wrapper
 * @property {Element[]} watched what its offset never resizes: the row's other children and the button
 */

/**
 * @typedef {object} InlineState
 * @property {Map<Element, InlineRow>} rows each watched row
 * @property {ResizeObserver} observer
 * @property {number} frame the animation frame a placement waits for, 0 when none
 */

/**
 * @pre root's markup follows HOOKS.md §12.
 * @post Every [data-fl-form-inline] under root is placed (place()); the document's single ResizeObserver watches its
 *       row's other children and its button, which the offset never resizes, and places it again when one changes size
 *       (a breakpoint, a font, an error under the field, a field shown or hidden), on the next animation frame
 *       (schedule()); it is placed again once the document's fonts are ready. A wrapper is watched once however often this runs; without ResizeObserver nothing
 *       changes.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initInlineSubmits(root) {
  const doc = docOf(root);
  const view = doc.defaultView;
  const Observer = view?.ResizeObserver;
  const hooks = /** @type {HTMLElement[]} */ (queryAll(root, HOOK));
  if (view === null || hooks.length === 0 || typeof Observer !== 'function') {
    return;
  }
  /** @type {InlineState} */
  const state = docState(doc, 'inline-submit', () => {
    /** @type {InlineState} */
    const created = { rows: new Map(), frame: 0, observer: new Observer(() => schedule(created, view)) };
    return created;
  });
  for (const hook of hooks) {
    const row = hook.parentElement;
    if (row === null || state.rows.has(row)) {
      continue;
    }
    const button = hook.querySelector(BUTTON);
    const watched = [...row.children].filter((child) => child !== hook).concat(button ?? []);
    state.rows.set(row, { hook, watched });
    watched.forEach((el) => state.observer.observe(el));
    place(row, hook);
  }
  doc.fonts?.ready.then(() => placeAll(state));
}

/**
 * @pre state is the document's inline state (initInlineSubmits); view is its window.
 * @post placeAll(state) runs on the next animation frame, once however many resizes come before it. Placed inside the
 *       observer's callback, the offset would resize the row's ancestors within the frame the browser delivers sizes
 *       in, and another observer of them (the editor's preview, measuring its block) could then not be told of it:
 *       a ResizeObserver loop error.
 * @param {InlineState} state
 * @param {Window} view
 * @returns {void}
 */
function schedule(state, view) {
  if (state.frame !== 0) {
    return;
  }
  state.frame = view.requestAnimationFrame(() => {
    state.frame = 0;
    placeAll(state);
  });
}

/**
 * @pre state is the document's inline state (initInlineSubmits).
 * @post Every watched row still in the document has its submit placed again; a row that left it (the editor's preview
 *       replaces the form on every server render) is dropped and what it watched no longer observed.
 * @param {InlineState} state
 * @returns {void}
 */
function placeAll(state) {
  for (const [row, { hook, watched }] of state.rows) {
    if (!row.isConnected) {
      state.rows.delete(row);
      watched.forEach((el) => state.observer.unobserve(el));
    } else {
      place(row, hook);
    }
  }
}

/**
 * @pre hook is row's submit wrapper.
 * @post hook carries --fl-form-inline-offset, the distance from its top to the top of the first rendered text control
 *       of the nearest field before it plus half of how much taller that control is than hook's button, in px, at
 *       least 0, and data-fl-form-inline="placed"; unchanged when no field before it has a rendered text control or
 *       hook has no button; unplaced (no offset, no value) when the preset aligns hook otherwise than to the row's top.
 * @param {Element} row
 * @param {HTMLElement} hook
 * @returns {void}
 */
function place(row, hook) {
  const view = hook.ownerDocument.defaultView;
  if (view !== null && !TOP_ALIGNED.includes(view.getComputedStyle(hook).alignSelf)) {
    inlineStyle(hook).removeProperty(OFFSET);
    hook.setAttribute('data-fl-form-inline', '');
    return;
  }
  const control = fieldControl(hook);
  const button = hook.querySelector(BUTTON);
  if (control === null || button === null) {
    return;
  }
  const field = control.getBoundingClientRect();
  const offset = field.top - hook.getBoundingClientRect().top + (field.height - button.getBoundingClientRect().height) / 2;
  inlineStyle(hook).setProperty(OFFSET, `${Math.max(0, Math.round(offset * 100) / 100)}px`);
  hook.setAttribute('data-fl-form-inline', 'placed');
}

/**
 * @pre hook is a submit wrapper in its row.
 * @post Returns the first rendered text control of the nearest sibling before hook that holds one (the field the
 *       button sits beside), or null.
 * @param {Element} hook
 * @returns {Element | null}
 */
function fieldControl(hook) {
  for (let field = hook.previousElementSibling; field !== null; field = field.previousElementSibling) {
    const control = [...field.querySelectorAll(CONTROL)].find(isRendered);
    if (control !== undefined) {
      return control;
    }
  }
  return null;
}

/**
 * @pre none.
 * @post Unobserves and forgets every [data-fl-form-inline] row under root.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyInlineSubmits(root) {
  /** @type {InlineState | undefined} */
  const state = peekState(docOf(root), 'inline-submit');
  if (state === undefined) {
    return;
  }
  for (const hook of queryAll(root, HOOK)) {
    const row = hook.parentElement;
    const entry = row === null ? undefined : state.rows.get(row);
    if (row !== null && entry !== undefined) {
      entry.watched.forEach((el) => state.observer.unobserve(el));
      state.rows.delete(row);
    }
  }
}
