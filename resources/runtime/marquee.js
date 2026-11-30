import { bindOnce, closestTo, docOf, docState, holds, queryAll } from './dom.js';

const ROOT = '[data-fl-marquee]';
const CONTROL = '[data-fl-marquee-control]';
const TRACK = '[data-fl-marquee-track]';
const FOCUSABLE = 'a[href], button, input, select, textarea, iframe, [tabindex]';

/**
 * The marquees the runtime started, those a mouse is over and those focus is inside, on anything but their control:
 * a strip moves only once started, and stands still while held. The runtime tracks the pointer and the focus rather
 * than a CSS :hover rule, which a Safari kept running under the pointer.
 * @typedef {object} HeldState
 * @property {WeakSet<Element>} started
 * @property {WeakSet<Element>} pointer
 * @property {WeakSet<Element>} focus
 */

/**
 * @pre none.
 * @post Delegated handlers drive every marquee of doc, present or inserted later (HOOKS.md §14): a click on its pause
 *       control flips the control's pressed state (press()); a mouse or pen over the marquee, and focus inside it on anything but
 *       its control, hold it still until they leave (a touch passes over it: its control pauses it); each sets the
 *       marquee's state.
 * @param {Document} doc
 * @returns {void}
 */
export function bindMarquees(doc) {
  bindOnce(doc, 'marquees', () => {
    const held = heldState(doc);
    doc.addEventListener('pointerover', (event) => {
      const marquee = closestTo(event.target, ROOT);
      if (marquee !== null && event.pointerType !== 'touch' && !held.pointer.has(marquee)) {
        held.pointer.add(marquee);
        update(marquee);
      }
    });
    doc.addEventListener('pointerout', (event) => {
      const marquee = closestTo(event.target, ROOT);
      if (marquee !== null && !holds(marquee, event.relatedTarget) && held.pointer.has(marquee)) {
        held.pointer.delete(marquee);
        update(marquee);
      }
    });
    doc.addEventListener('focusin', (event) => {
      const marquee = closestTo(event.target, ROOT);
      if (marquee === null) {
        return;
      }
      if (closestTo(event.target, CONTROL) === null) {
        held.focus.add(marquee);
      } else {
        held.focus.delete(marquee);
      }
      update(marquee);
    });
    doc.addEventListener('focusout', (event) => {
      const marquee = closestTo(event.target, ROOT);
      if (marquee !== null && !holds(marquee, event.relatedTarget)) {
        held.focus.delete(marquee);
        update(marquee);
      }
    });
    doc.addEventListener('click', (event) => {
      const control = closestTo(event.target, CONTROL);
      if (control === null) {
        return;
      }
      press(control, control.getAttribute('aria-pressed') !== 'true');
      const marquee = control.closest(ROOT);
      if (marquee !== null) {
        update(marquee);
      }
    });
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one, whose markup follows HOOKS.md §14.
 * @post Under root, each marquee is started: its pause control shows, pressed when the reader asks for reduced motion,
 *       and its state is set (update()). Running it again changes nothing: a control already shown keeps its pressed
 *       state, the reader's choice.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initMarquees(root) {
  const doc = docOf(root);
  const reduce = reducesMotion(doc);
  const { started } = heldState(doc);
  for (const marquee of queryAll(root, ROOT)) {
    const control = /** @type {HTMLElement | null} */ (marquee.querySelector(CONTROL));
    if (control !== null && control.hidden) {
      control.hidden = false;
      if (reduce) {
        press(control, true);
      }
    }
    for (const track of queryAll(marquee, TRACK)) {
      hideCopies(track);
    }
    started.add(marquee);
    update(marquee);
  }
}

/**
 * @pre track is a marquee's moving track, whose template renders its list twice for the loop (§14).
 * @post Assistive technology and the keyboard meet each item once: the second rendering's children are aria-hidden
 *       (when the halves are equal; a list a site's template renders once is left as it is), and whatever takes the
 *       focus inside them, or inside a track its template hides (a row that repeats another), is out of the Tab order.
 *       Not inert, so their hover looks still apply.
 * @param {Element} track
 * @returns {void}
 */
function hideCopies(track) {
  const items = [...track.children];
  const half = items.length / 2;
  if (half >= 1 && Number.isInteger(half) && items.slice(0, half).every((item, i) => item.isEqualNode(items[i + half]))) {
    for (const copy of items.slice(half)) {
      copy.setAttribute('aria-hidden', 'true');
    }
  }
  for (const hidden of [track, ...items].filter((el) => el.getAttribute('aria-hidden') === 'true')) {
    for (const focusable of queryAll(hidden, FOCUSABLE)) {
      focusable.setAttribute('tabindex', '-1');
    }
  }
}

/**
 * @pre none.
 * @post Returns the document's held state, creating it on first use.
 * @param {Document} doc
 * @returns {HeldState}
 */
function heldState(doc) {
  return docState(doc, 'marquee.held', () => ({ started: new WeakSet(), pointer: new WeakSet(), focus: new WeakSet() }));
}

/**
 * @pre none.
 * @post Returns whether doc's reader asks for reduced motion.
 * @param {Document} doc
 * @returns {boolean}
 */
function reducesMotion(doc) {
  return doc.defaultView?.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
}

/**
 * @pre control is a marquee's pause control.
 * @post Its aria-pressed is value, and it carries data-fl-paused while pressed: the mark a preset's Paused looks style
 *       (its icons' Inside a paused control).
 * @param {Element} control
 * @param {boolean} value
 * @returns {void}
 */
function press(control, value) {
  control.setAttribute('aria-pressed', String(value));
  control.toggleAttribute('data-fl-paused', value);
}

/**
 * @pre marquee is a [data-fl-marquee] element.
 * @post Its data-fl-marquee is 'playing' once the runtime started it, unless the reader pressed its pause control, a
 *       mouse is over it, focus is inside it on anything but that control, or, with the control left out, the reader
 *       asks for reduced motion; else 'paused'. A preset that hides the control keeps the strip moving: hiding it is a
 *       look (WCAG 2.2.2 then asks the site for another way to stop it). The CSS (resources/css/animations.css) runs
 *       its tracks only while 'playing'.
 * @param {Element} marquee
 * @returns {void}
 */
function update(marquee) {
  const control = marquee.querySelector(CONTROL);
  const doc = docOf(marquee);
  const held = heldState(doc);
  const stopped = control === null ? reducesMotion(doc) : control.getAttribute('aria-pressed') === 'true';
  const moves = held.started.has(marquee) && !stopped && !held.pointer.has(marquee) && !held.focus.has(marquee);
  marquee.setAttribute('data-fl-marquee', moves ? 'playing' : 'paused');
}
