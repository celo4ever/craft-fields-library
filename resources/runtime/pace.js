// The scroll's pace (HOOKS.md §26, docs/specs/MOTION-SYSTEM.md §7.3): where the Brand's Scroll speed is smooth or inertia
// it writes --fl-sys-pace on the root, inside its motion query, and a mouse wheel then glides the page towards where it
// would have jumped, each frame covering that share of the way left. Everything else stays the browser's: touch, keys,
// a pinch, a scrollable element under the pointer, an open dialog, a locked page, and the visitor who asks for reduced
// motion, for whom the Brand writes no pace and the runtime checks it again.
import { bindOnce, docState, reducedMotion } from './dom.js';

const PACE = '--fl-sys-pace';
/** Under this distance from where it heads, in px, a glide lands there and stops. */
export const SETTLE = 0.6;
/** A wheel's line, in px, for a wheel that counts in lines (Firefox's): the root's 16 px text. */
const LINE = 16;
/** The 60 Hz reference frame duration (ms) for which the Brand's pace is calibrated. */
const FRAME_MS = 1000 / 60;
/** Minimum pixel deltaY for a discrete wheel turn; smaller, fractional or 2-axis pixel scrolls are trackpad inertia. */
const TRACKPAD_DELTA_MIN = 40;

/**
 * @pre doc is a document.
 * @post Returns the share of the way left a glide covers each frame: the root's --fl-sys-pace when it is a number above 0
 *       and below 1 and the visitor does not ask for reduced motion, else null, which leaves the wheel to the browser.
 * @param {Document} doc
 * @returns {number | null}
 */
export function paceOf(doc) {
  const win = doc.defaultView;
  if (win === null || reducedMotion(doc)) {
    return null;
  }
  const pace = Number.parseFloat(win.getComputedStyle(doc.documentElement).getPropertyValue(PACE));
  return pace > 0 && pace < 1 ? pace : null;
}

/**
 * @pre current and target are scroll positions in px; pace is between 0 and 1; dt is elapsed frame time in ms.
 * @post Returns the position one frame of a glide reaches: current plus pace (normalized to 60 Hz by dt) of the way to
 *       target, or target itself once it is less than SETTLE away.
 * @param {number} current
 * @param {number} target
 * @param {number} pace
 * @param {number} [dt]
 * @returns {number}
 */
export function step(current, target, pace, dt = FRAME_MS) {
  const factor = dt === FRAME_MS ? pace : 1 - Math.pow(1 - pace, Math.max(0, dt) / FRAME_MS);
  const next = current + (target - current) * factor;
  return Math.abs(target - next) < SETTLE ? target : next;
}

/**
 * @pre event is a wheel event.
 * @post Returns whether event looks like a trackpad / smooth-scroll gesture that already carries OS momentum
 *       (pixel-mode scroll with non-zero horizontal component, fractional deltaY, or small deltaY).
 * @param {WheelEvent} event
 * @returns {boolean}
 */
function isTrackpad(event) {
  return event.deltaMode === 0 && (event.deltaX !== 0 || !Number.isInteger(event.deltaY) || Math.abs(event.deltaY) < TRACKPAD_DELTA_MIN);
}

/**
 * @pre event is a wheel event on doc.
 * @post Returns whether the page's glide may take it: a discrete vertical turn of a wheel with a fine pointer, no
 *       trackpad inertia gesture, no pinch (Ctrl) and no sideways scroll (Shift), nothing having handled it, no dialog
 *       open, the page not locked (its root's overflow hidden, as an open popup leaves it), and no element between its
 *       target and the page that can still scroll that way.
 * @param {Document} doc
 * @param {WheelEvent} event
 * @returns {boolean}
 */
export function takes(doc, event) {
  const win = doc.defaultView;
  if (win === null || event.defaultPrevented || event.ctrlKey || event.shiftKey || event.deltaY === 0 || Math.abs(event.deltaX) > Math.abs(event.deltaY) || isTrackpad(event)) {
    return false;
  }
  if (win.matchMedia?.('(pointer: fine)').matches !== true || doc.querySelector('dialog[open]') !== null || win.getComputedStyle(doc.documentElement).overflowY === 'hidden') {
    return false;
  }
  for (let el = event.target instanceof win.Element ? event.target : null; el !== null && el !== doc.body && el !== doc.documentElement; el = el.parentElement) {
    if (scrollsThatWay(win, el, event.deltaY)) {
      return false;
    }
  }
  return true;
}

/**
 * @pre el is an element of win's document.
 * @post Returns whether el scrolls vertically (overflow auto or scroll, content taller than its box) and can still move
 *       the way delta points.
 * @param {Window} win
 * @param {Element} el
 * @param {number} delta
 * @returns {boolean}
 */
function scrollsThatWay(win, el, delta) {
  if (el.scrollHeight <= el.clientHeight || !/^(auto|scroll|overlay)$/.test(win.getComputedStyle(el).overflowY)) {
    return false;
  }
  return delta > 0 ? el.scrollTop + el.clientHeight < el.scrollHeight - 1 : el.scrollTop > 0;
}

/**
 * @pre doc is a document.
 * @post When --fl-sys-pace is active on doc (paceOf(doc) !== null), binds once per document: a wheel the glide takes
 *       (takes()) is prevented and moves where the page heads by its delta, within the page; each frame then scrolls
 *       the page a step there (step()), at the pace read as the glide starts (paceOf()), until it lands. A scroll it
 *       did not make (find in the page, a script), a pointer pressed (a link to a Section, the scrollbar), a key or a
 *       touch ends the glide where the page stands, and so does the visitor asking for reduced motion. Without an active
 *       pace, no non-passive wheel listener is attached.
 * @param {Document} doc
 * @returns {void}
 */
export function bindPace(doc) {
  if (paceOf(doc) === null) {
    return;
  }
  bindOnce(doc, 'pace', () => {
    const win = doc.defaultView;
    if (win === null) {
      return;
    }
    const glide = glideOf(doc);
    const stop = () => {
      if (glide.frame !== 0) {
        win.cancelAnimationFrame(glide.frame);
        glide.frame = 0;
      }
    };
    win.addEventListener(
      'wheel',
      (event) => {
        const pace = glide.frame === 0 ? paceOf(doc) : glide.pace;
        if (pace === null || !takes(doc, event)) {
          return;
        }
        event.preventDefault();
        const delta = event.deltaY * (event.deltaMode === 1 ? LINE : event.deltaMode === 2 ? win.innerHeight : 1);
        steer(doc, win, pace, (target) => target + delta);
      },
      { passive: false },
    );
    win.addEventListener(
      'scroll',
      () => {
        if (glide.frame !== 0 && Math.abs(win.scrollY - glide.written) > 1) {
          stop();
        }
      },
      { passive: true },
    );
    for (const type of ['pointerdown', 'keydown', 'touchstart']) {
      win.addEventListener(type, stop, { passive: true });
    }
    win.matchMedia?.('(prefers-reduced-motion: reduce)').addEventListener?.('change', stop);
  });
}

/**
 * @pre doc is a document.
 * @post Returns doc's glide, made at rest once: its pace, where the page stands and heads, the position it last wrote,
 *       its frame (0 at rest) and the timestamp of its last frame.
 * @param {Document} doc
 * @returns {{ pace: number, current: number, target: number, written: number, frame: number, lastTime: number }}
 */
function glideOf(doc) {
  return docState(doc, 'paceGlide', () => ({ pace: 0, current: 0, target: 0, written: Number.NaN, frame: 0, lastTime: 0 }));
}

/**
 * @pre win is doc's window; pace is between 0 and 1; to maps where the glide heads to where it heads next.
 * @post The glide heads where to says, held within the page: a glide at rest starts from where the page stands, at pace;
 *       each frame then scrolls the page a step there (step()) normalized by elapsed frame time until it lands.
 * @param {Document} doc
 * @param {Window} win
 * @param {number} pace
 * @param {(target: number) => number} to
 * @returns {void}
 */
function steer(doc, win, pace, to) {
  const glide = glideOf(doc);
  if (glide.frame === 0) {
    glide.pace = pace;
    glide.current = win.scrollY;
    glide.target = win.scrollY;
    glide.written = win.scrollY;
    glide.lastTime = win.performance?.now?.() ?? 0;
  }
  glide.target = Math.min(Math.max(0, doc.documentElement.scrollHeight - win.innerHeight), Math.max(0, to(glide.target)));
  if (glide.frame === 0) {
    /** @param {number} now */
    const frame = (now) => {
      const dt = now > glide.lastTime && glide.lastTime > 0 ? Math.min(now - glide.lastTime, 100) : FRAME_MS;
      if (now > 0) {
        glide.lastTime = now;
      }
      glide.current = step(glide.current, glide.target, glide.pace, dt);
      glide.written = glide.current;
      jump(win, glide.current);
      glide.frame = glide.current === glide.target ? 0 : win.requestAnimationFrame(frame);
    };
    glide.frame = win.requestAnimationFrame(frame);
  }
}

/**
 * @pre doc is a document; top a scroll position in px.
 * @post While the Brand's scroll pace is in force (paceOf()), the page glides to top as a wheel glides it (steer()), and
 *       what ends a wheel's glide ends it (bindPace()); returns whether it does, false leaving the page as it stands.
 * @param {Document} doc
 * @param {number} top
 * @returns {boolean}
 */
export function glideTo(doc, top) {
  const win = doc.defaultView;
  const pace = win === null ? null : paceOf(doc);
  if (win === null || pace === null) {
    return false;
  }
  steer(doc, win, glideOf(doc).frame === 0 ? pace : glideOf(doc).pace, () => top);
  return true;
}

/**
 * @pre win is a window; top a scroll position in px.
 * @post The page stands at top at once, whatever the site's scroll-behavior, which would make each step of the glide a
 *       smooth scroll of its own; a browser that refuses the instant behavior (a TypeError, before any scroll) takes it
 *       as an ordinary scroll.
 * @param {Window} win
 * @param {number} top
 * @returns {void}
 */
export function jump(win, top) {
  try {
    win.scrollTo({ top, behavior: 'instant' });
  } catch {
    win.scrollTo(0, top);
  }
}
