// The cursor label (HOOKS.md §23, docs/specs/MOTION.md): while a mouse is over an element a preset gives a Cursor label
// (data-fl-cursor, the label's name: drag on a carousel's viewport, view on a card's link as a whole), and not over a
// text, a form field or a control inside it, the page's cursor layer
// (data-fl-cursor-layer, a Section on a Cursor label preset) shows that label by the pointer. The runtime writes the
// pointer's place (--fl-cursor-x and --fl-cursor-y) at most once a frame, the label's text that the layer carries
// translated (data-fl-cursor-text-<name>), and data-fl-open on the layer and its label, which the label's preset fades
// with and the stylesheet follows the pointer with (resources/css/motion.css). Only where the device hovers with a fine
// pointer and the visitor has not asked for reduced motion, in a browser with the translate property; never for a touch or
// a pen. It never touches the system cursor.
import { bindOnce, closestTo, docState } from './dom.js';

const HOOK = '[data-fl-cursor]';
const LAYER = '[data-fl-cursor-layer]:not([data-fl-pinned])';
const LABEL = '[data-fl-cursor-label]';
const OPEN = 'data-fl-open';
const CURSOR_X = '--fl-cursor-x';
const CURSOR_Y = '--fl-cursor-y';
const FINE = '(hover: hover) and (pointer: fine)';
const REDUCED = '(prefers-reduced-motion: reduce)';
const NAME = /^[a-z]+$/;

// A text, a form field or a control says what it is itself; the label stays away from it inside the hook. The hook
// itself is never quiet: a card's link as a whole (docs/specs/CARD-LINK.md) is the control whose click the label names.
const QUIET = 'p, h1, h2, h3, h4, h5, h6, li, blockquote, figcaption, label, input, select, textarea, button, a, [contenteditable]:not([contenteditable="false"])';

/**
 * @typedef {object} CursorState
 * @property {number} x The pointer's last horizontal place in the viewport, in px.
 * @property {number} y Its last vertical place, in px.
 * @property {EventTarget | null} target What the pointer was last over; null once it left the page or is no mouse.
 * @property {boolean} fromPoint Whether the next frame reads what lies under the pointer again (after a scroll).
 * @property {number} frame The frame requested, 0 when none is.
 */

/**
 * @pre target is null or an event's target.
 * @post Returns the name of the label to show over target: its hook's data-fl-cursor when that is a name and target is no
 *       text, form field or control inside the hook, the hook itself not counted; null otherwise.
 * @param {EventTarget | null} target
 * @returns {string | null}
 */
export function labelAt(target) {
  const hook = closestTo(target, HOOK);
  if (hook === null) {
    return null;
  }
  const quiet = closestTo(target, QUIET);
  if (quiet !== null && quiet !== hook && hook.contains(quiet)) {
    return null;
  }
  const name = hook.getAttribute('data-fl-cursor') ?? '';
  return NAME.test(name) ? name : null;
}

/**
 * @pre layer is the page's cursor layer and label its label, or either null.
 * @post Neither carries data-fl-open.
 * @param {Element | null} layer
 * @param {Element | null} label
 * @returns {void}
 */
function close(layer, label) {
  layer?.removeAttribute(OPEN);
  label?.removeAttribute(OPEN);
}

/**
 * @pre doc is a document; state is its cursor state.
 * @post The layer stands at the pointer with the text of the label to show and data-fl-open on it and its label, placed
 *       before it opens so that it appears where the pointer is; or, where no label is to show (no layer, a pointer that
 *       is no mouse or not over a hook, a device without a fine hovering pointer, reduced motion), it is closed.
 * @param {Document} doc
 * @param {CursorState} state
 * @returns {void}
 */
function update(doc, state) {
  state.frame = 0;
  const win = doc.defaultView;
  const layer = doc.querySelector(LAYER);
  const label = layer?.querySelector(LABEL) ?? null;
  if (layer === null || label === null || win === null) {
    state.fromPoint = false;
    close(layer, label);
    return;
  }
  if (state.fromPoint) {
    state.fromPoint = false;
    state.target = state.target === null ? null : doc.elementFromPoint(state.x, state.y);
  }
  const allowed = win.matchMedia(FINE).matches && !win.matchMedia(REDUCED).matches;
  const name = allowed ? labelAt(state.target) : null;
  const text = name === null ? null : label.getAttribute(`data-fl-cursor-text-${name}`) ?? null;
  if (text === null) {
    close(layer, label);
    return;
  }
  /** @type {HTMLElement} */ (layer).style.setProperty(CURSOR_X, `${state.x}px`);
  /** @type {HTMLElement} */ (layer).style.setProperty(CURSOR_Y, `${state.y}px`);
  if (label.textContent !== text) {
    label.textContent = text;
  }
  if (!layer.hasAttribute(OPEN)) {
    // The closed layer takes its place without the follow, before it opens.
    void win.getComputedStyle(layer).translate;
    layer.setAttribute(OPEN, '');
    label.setAttribute(OPEN, '');
  }
}

/**
 * @pre doc is a document.
 * @post Returns doc's cursor state, created once.
 * @param {Document} doc
 * @returns {CursorState}
 */
function stateOf(doc) {
  return docState(doc, 'cursor', () => ({ x: 0, y: 0, target: null, fromPoint: false, frame: 0 }));
}

/**
 * @pre doc is a document; state is its cursor state.
 * @post One update of the layer is requested for the next frame, unless one already is.
 * @param {Document} doc
 * @param {CursorState} state
 * @returns {void}
 */
function schedule(doc, state) {
  const win = doc.defaultView;
  if (state.frame === 0 && win !== null) {
    state.frame = win.requestAnimationFrame(() => update(doc, state));
  }
}

/**
 * @pre doc is a document.
 * @post In a browser with the translate property and an unpinned cursor layer in doc, a mouse moving over doc shows,
 *       moves and hides the page's cursor layer, at most once a frame; a touch or a pen, the pointer leaving the page,
 *       and a change to reduced motion or to the pointer close it; a scroll reads what then lies under a still pointer.
 *       Without the translate property or without a cursor layer in doc, nothing is bound. Bound once per document once
 *       a layer is present.
 * @param {Document} doc
 * @returns {void}
 */
export function bindCursor(doc) {
  const win = doc.defaultView;
  if (win === null || win.CSS?.supports('translate', '0px') !== true || doc.querySelector(LAYER) === null) {
    return;
  }
  bindOnce(doc, 'cursor', () => {
    // A browser without the translate property could not move the layer; every browser with it has a media query
    // list's addEventListener.
    const state = stateOf(doc);
    doc.addEventListener('pointermove', (event) => {
      state.x = event.clientX;
      state.y = event.clientY;
      state.target = event.pointerType === 'mouse' ? event.target : null;
      schedule(doc, state);
    }, { passive: true });
    doc.addEventListener('pointerout', (event) => {
      if (event.relatedTarget === null) {
        state.target = null;
        schedule(doc, state);
      }
    }, { passive: true });
    doc.addEventListener('scroll', () => {
      if (state.target !== null) {
        state.fromPoint = true;
        schedule(doc, state);
      }
    }, { passive: true, capture: true });
    for (const query of [FINE, REDUCED]) {
      win.matchMedia(query).addEventListener('change', () => schedule(doc, state));
    }
  });
}
