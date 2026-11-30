import { bindOnce, closestTo, docOf, queryAll } from './dom.js';

const PLAY = '[data-fl-video-play]';
const PAUSE = '[data-fl-video-pause]';
// What an embed's iframe may do: play once the visitor asked (autoplay), protected media, fullscreen.
const EMBED_ALLOW = 'autoplay; encrypted-media; fullscreen; picture-in-picture';

/**
 * @pre none.
 * @post One delegated click handler drives every video slot of doc, present or inserted later: a play control
 *       starts its player or its embed, a pause control pauses or plays its loop (HOOKS.md §video).
 * @param {Document} doc
 * @returns {void}
 */
export function bindVideos(doc) {
  bindOnce(doc, 'videos', () => {
    doc.addEventListener('click', (event) => {
      const play = closestTo(event.target, PLAY);
      if (play !== null) {
        startPlayer(doc, play);
        return;
      }
      const pause = closestTo(event.target, PAUSE);
      if (pause !== null) {
        togglePause(doc, pause);
      }
    });
  });
}

/**
 * @pre none.
 * @post Returns the elements of doc whose aria-controls is id, compared as text so that no id can break a selector; []
 *       for an empty id.
 * @param {Document} doc
 * @param {string} id
 * @returns {Element[]}
 */
function controlsOf(doc, id) {
  return id === '' ? [] : Array.from(doc.querySelectorAll('[aria-controls]')).filter((element) => element.getAttribute('aria-controls') === id);
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one, whose markup follows HOOKS.md §video.
 * @post Under root, a player whose play control is in the document has no native controls; an embed that is not
 *       playing shows its play controls; a loop's pause controls show, and under prefers-reduced-motion a loop that
 *       still autoplays stops autoplaying and is paused, its controls aria-pressed. Running it again changes nothing.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initVideos(root) {
  const doc = docOf(root);
  const reduce = doc.defaultView?.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
  for (const video of queryAll(root, '[data-fl-video]')) {
    const controls = controlsOf(doc, video.id);
    if (video.getAttribute('data-fl-video') === 'embed') {
      if (video.querySelector('iframe') === null) {
        for (const control of controls.filter((control) => control.matches(PLAY))) {
          /** @type {HTMLElement} */ (control).hidden = false;
        }
      }
      continue;
    }
    if (video.getAttribute('data-fl-video') === 'player') {
      if (controls.some((control) => control.matches(PLAY) && !(/** @type {HTMLElement} */ (control)).hidden)) {
        video.removeAttribute('controls');
      }
      continue;
    }
    const pauses = controls.filter((control) => control.matches(PAUSE));
    for (const pause of pauses) {
      /** @type {HTMLElement} */ (pause).hidden = false;
    }
    if (reduce && video.hasAttribute('autoplay') && pauses.length > 0) {
      video.removeAttribute('autoplay');
      /** @type {HTMLVideoElement} */ (video).pause();
      pressed(pauses, true);
    }
  }
}

/**
 * @pre control is a play control whose aria-controls names a player <video> or an embed of doc.
 * @post The control is hidden, and so is every other child of the slot's box when the video is its layer
 *       (data-fl-video-layer): the design's overlay over it. A <video> has controls and plays, with focus (tabindex -1
 *       when it had none). An embed holds its provider's player, an iframe over its poster made from its
 *       data-fl-video-src (https only) and data-fl-video-title, once, with focus. Does nothing when the slot is missing.
 * @param {Document} doc
 * @param {Element} control
 * @returns {void}
 */
function startPlayer(doc, control) {
  const slot = slotOf(doc, control);
  if (slot === null) {
    return;
  }
  /** @type {HTMLElement} */ (control).hidden = true;
  if (slot.hasAttribute('data-fl-video-layer') && slot.parentElement !== null) {
    for (const child of Array.from(slot.parentElement.children)) {
      if (child !== slot) {
        /** @type {HTMLElement} */ (child).hidden = true;
      }
    }
  }
  if (slot.tagName !== 'VIDEO') {
    startEmbed(doc, slot);
    return;
  }
  const video = /** @type {HTMLVideoElement} */ (slot);
  video.setAttribute('controls', '');
  if (!video.hasAttribute('tabindex')) {
    video.setAttribute('tabindex', '-1');
  }
  video.focus();
  video.play()?.catch?.(() => {});
}

/**
 * @pre slot is an embed (data-fl-video="embed").
 * @post slot holds one iframe of its provider's player, with focus: the one its <template data-fl-video-frame> holds,
 *       whose look is its node's (the video fragment), else a plain one; nothing when its source is not an https URL.
 * @param {Document} doc
 * @param {Element} slot
 * @returns {void}
 */
function startEmbed(doc, slot) {
  const src = slot.getAttribute('data-fl-video-src') ?? '';
  if (!src.startsWith('https://')) {
    return;
  }
  let frame = slot.querySelector('iframe');
  if (frame === null) {
    // Checked by tag, not instanceof: the CP preview runs this in an iframe, whose elements are another window's.
    const held = /** @type {HTMLTemplateElement | null} */ (slot.querySelector('template[data-fl-video-frame]'))?.content?.firstElementChild ?? null;
    frame = /** @type {HTMLIFrameElement} */ (held !== null && held.tagName === 'IFRAME' ? doc.importNode(held, true) : doc.createElement('iframe'));
    frame.src = src;
    frame.title = slot.getAttribute('data-fl-video-title') ?? '';
    frame.setAttribute('allow', EMBED_ALLOW);
    frame.setAttribute('allowfullscreen', '');
    frame.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
    slot.append(frame);
  }
  frame.focus();
}

/**
 * @pre control is a pause control whose aria-controls names a <video> of doc.
 * @post As the control says, not as the video's paused state: a control not pressed pauses the video, a pressed one
 *       plays it again, and every pause control of it says so with aria-pressed. The browser may hold a loop paused
 *       on its own (Chrome, while it is offscreen), so a visitor who tabs to the control and presses it at once
 *       still pauses it. Does nothing when the video is missing.
 * @param {Document} doc
 * @param {Element} control
 * @returns {void}
 */
function togglePause(doc, control) {
  const video = videoOf(doc, control);
  if (video === null) {
    return;
  }
  const controls = controlsOf(doc, video.id).filter((element) => element.matches(PAUSE));
  if (control.getAttribute('aria-pressed') === 'true') {
    video.play()?.catch?.(() => {});
    pressed(controls, false);
  } else {
    video.pause();
    pressed(controls, true);
  }
}

/**
 * @pre none.
 * @post Returns the video slot (data-fl-video) control's aria-controls names in doc, or null.
 * @param {Document} doc
 * @param {Element} control
 * @returns {Element | null}
 */
function slotOf(doc, control) {
  const id = control.getAttribute('aria-controls');
  const slot = id ? doc.getElementById(id) : null;
  return slot !== null && slot.hasAttribute('data-fl-video') ? slot : null;
}

/**
 * @pre none.
 * @post Returns the <video> control's aria-controls names in doc, or null.
 * @param {Document} doc
 * @param {Element} control
 * @returns {HTMLVideoElement | null}
 */
function videoOf(doc, control) {
  const video = slotOf(doc, control);
  // Checked by tag, not instanceof: the CP preview runs this in an iframe, whose elements are another window's.
  return video !== null && video.tagName === 'VIDEO' ? /** @type {HTMLVideoElement} */ (video) : null;
}

/**
 * @pre none.
 * @post Every control has aria-pressed set to value, and carries data-fl-paused while it is true: the mark a preset's
 *       Paused looks style.
 * @param {Element[]} controls
 * @param {boolean} value
 * @returns {void}
 */
function pressed(controls, value) {
  for (const control of controls) {
    control.setAttribute('aria-pressed', String(value));
    control.toggleAttribute('data-fl-paused', value);
  }
}
