// Countdowns (HOOKS.md §16, docs/specs/COUNTDOWN.md): a [data-fl-countdown] block counts down to its
// data-fl-countdown-end, an ISO time, writing each [data-fl-countdown-unit] number every second, and marks itself
// data-fl-ended at zero, which its Ended look and its children's Inside an ended countdown look style. Its pause control
// ([data-fl-countdown-control], WCAG 2.2.2) stops and resumes it. It writes nothing else.
import { bindOnce, closestTo, docOf, docState, isRendered, peekState, queryAll, setPaused } from './dom.js';

const ROOT = '[data-fl-countdown]';
const END = 'data-fl-countdown-end';
const UNIT = 'data-fl-countdown-unit';
const CONTROL = '[data-fl-countdown-control]';
const ENDED = 'data-fl-ended';

/**
 * @typedef {object} Clock
 * @property {number} end When it reaches zero, in milliseconds since the epoch.
 * @property {ReturnType<typeof setTimeout> | null} timer The next tick, while it runs.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's countdowns by their block, created empty once.
 * @param {Document} doc
 * @returns {Map<Element, Clock>}
 */
function clocksOf(doc) {
  return docState(doc, 'countdowns', () => new Map());
}

/**
 * @pre doc is a document.
 * @post A click on a countdown's pause control presses or releases it: pressed, the countdown stands still; released, it
 *       catches up at once and runs on.
 * @param {Document} doc
 * @returns {void}
 */
export function bindCountdowns(doc) {
  bindOnce(doc, 'countdowns', () => {
    doc.addEventListener('click', (event) => {
      const control = closestTo(event.target, CONTROL);
      const block = control?.closest(ROOT) ?? null;
      const clock = block === null ? undefined : clocksOf(doc).get(block);
      if (control === null || block === null || clock === undefined) {
        return;
      }
      const pressed = control.getAttribute('aria-pressed') !== 'true';
      setPaused(control, pressed);
      if (pressed) {
        stop(clock);
      } else {
        tick(doc, block, clock);
      }
    });
  });
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one.
 * @post Every countdown under root with a readable end runs once: its pause control shows, and it writes its units now
 *       and each time the time left drops a whole second, until it ends.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initCountdowns(root) {
  const doc = docOf(root);
  const clocks = clocksOf(doc);
  for (const block of queryAll(root, ROOT)) {
    const end = Date.parse(block.getAttribute(END) ?? '');
    if (clocks.has(block) || !Number.isFinite(end)) {
      continue;
    }
    const clock = { end, timer: null };
    clocks.set(block, clock);
    const control = /** @type {HTMLElement | null} */ (block.querySelector(CONTROL));
    if (control !== null && control.hidden && !block.hasAttribute(ENDED)) {
      control.hidden = false;
    }
    tick(doc, block, clock);
  }
}

/**
 * @pre clock is block's.
 * @post block's units show the time left: the days as they are, the hours, minutes and seconds padded to two digits,
 *       the hours every hour left where no days unit renders (a preset hides it, at a width or at every width).
 *       At zero, block is marked data-fl-ended, its pause control hidden, and it stops; else its next tick is set just
 *       past the moment the time left drops a whole second. A block taken off the page (a preview's server render)
 *       stops and is no longer tracked.
 * @param {Document} doc
 * @param {Element} block
 * @param {Clock} clock
 * @returns {void}
 */
function tick(doc, block, clock) {
  stop(clock);
  if (!block.isConnected) {
    clocksOf(doc).delete(block);
    return;
  }
  const ms = clock.end - Date.now();
  const left = Math.max(0, Math.floor(ms / 1000));
  const days = block.querySelector(`[${UNIT}="days"]`);
  const pad = (/** @type {number} */ n) => String(n).padStart(2, '0');
  const parts = {
    days: String(Math.floor(left / 86400)),
    hours: pad(days !== null && isRendered(days) ? Math.floor((left % 86400) / 3600) : Math.floor(left / 3600)),
    minutes: pad(Math.floor((left % 3600) / 60)),
    seconds: pad(left % 60),
  };
  for (const unit of queryAll(block, `[${UNIT}]`)) {
    const value = parts[/** @type {keyof typeof parts} */ (unit.getAttribute(UNIT))];
    if (value !== undefined && unit.textContent !== value) {
      unit.textContent = value;
    }
  }
  if (left === 0) {
    block.setAttribute(ENDED, '');
    const control = /** @type {HTMLElement | null} */ (block.querySelector(CONTROL));
    if (control !== null) {
      control.hidden = true;
    }
    return;
  }
  clock.timer = setTimeout(() => tick(doc, block, clock), (ms % 1000) + 1);
}

/**
 * @pre none.
 * @post clock has no tick set.
 * @param {Clock} clock
 * @returns {void}
 */
function stop(clock) {
  if (clock.timer !== null) {
    clearTimeout(clock.timer);
    clock.timer = null;
  }
}

/**
 * @pre none.
 * @post Every countdown under root stops its timer and is no longer tracked; calling it again is safe.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyCountdowns(root) {
  const clocks = peekState(docOf(root), 'countdowns');
  if (clocks === undefined) {
    return;
  }
  for (const block of queryAll(root, ROOT)) {
    const clock = clocks.get(block);
    if (clock !== undefined) {
      stop(clock);
      clocks.delete(block);
    }
  }
}
