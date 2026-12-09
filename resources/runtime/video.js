import { bindOnce, closestTo, docOf, docState, queryAll } from './dom.js';

const PLAY = '[data-fl-video-play]';
const PAUSE = '[data-fl-video-pause]';
// How far beyond the viewport a loop starts loading, so a visitor scrolling to it finds it playing.
const AHEAD = '50% 0px';
// The density a poster is chosen for, at most: on a 3x phone a 2x picture still looks sharp, and a 3x one has 2.25
// times its pixels.
const MAX_DENSITY = 2;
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
 * @typedef {object} VideoState
 * @property {WeakSet<Element>} seen The loops set up, each once.
 * @property {IntersectionObserver | null} observer The observer that starts a loop near the viewport and pauses it out
 *           of it, null without one.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's video state, created once with an observer that tells each loop it watches when it comes within
 *       half a viewport of it and when it leaves; null as the observer where the browser has no IntersectionObserver.
 * @param {Document} doc
 * @returns {VideoState}
 */
function stateOf(doc) {
  return docState(doc, 'videos', () => {
    const win = doc.defaultView;
    /** @type {IntersectionObserver | null} */
    let observer = null;
    if (win !== null && typeof win.IntersectionObserver === 'function') {
      observer = new win.IntersectionObserver((entries) => {
        for (const entry of entries) {
          near(doc, /** @type {HTMLVideoElement} */ (entry.target), entry.isIntersecting);
        }
      }, { rootMargin: AHEAD });
    }
    return { seen: new WeakSet(), observer };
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
 *       playing shows its play controls; a loop's pause controls show, under prefers-reduced-motion pressed, and the
 *       loop is watched once, started as it nears the viewport (near()), at once where the browser cannot watch. A
 *       root with no loop creates no observer. Running it again changes nothing.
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
    const state = stateOf(doc);
    if (state.seen.has(video)) {
      continue;
    }
    state.seen.add(video);
    if (reduce) {
      pressed(pauses, true);
    }
    if (state.observer !== null) {
      state.observer.observe(video);
    } else {
      near(doc, /** @type {HTMLVideoElement} */ (video), true);
    }
  }
}

/**
 * @pre video is a loop of doc.
 * @post Out of the viewport's reach the loop is paused. Near it, a loop its pause control holds paused (the visitor, or
 *       reduced motion) shows a still: its poster, the one its box needs (setPoster()), downloading no video; else,
 *       with no poster, its first frame (its source with preload="metadata", which Firefox and WebKit download whole).
 *       Any other loop is started (start()).
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @param {boolean} isNear
 * @returns {void}
 */
function near(doc, video, isNear) {
  if (!isNear) {
    video.pause();
    return;
  }
  if (!controlsOf(doc, video.id).some((control) => control.matches(PAUSE) && control.getAttribute('aria-pressed') === 'true')) {
    start(doc, video);
    return;
  }
  video.pause();
  setPoster(doc, video, true);
  if (!video.hasAttribute('poster') && !video.hasAttribute('src')) {
    video.setAttribute('preload', 'metadata');
    video.setAttribute('src', video.getAttribute('data-fl-video-src') ?? '');
  }
}

/**
 * @pre video is a loop of doc.
 * @post video holds a poster (setPoster()) and its source, its data-fl-video-src, and plays; where the browser refuses
 *       to play it (a phone saving power), its poster stays its still, the one its box needs.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @returns {void}
 */
function start(doc, video) {
  setPoster(doc, video, false);
  const src = video.getAttribute('data-fl-video-src');
  if (src !== null && video.getAttribute('src') !== src) {
    video.setAttribute('src', src);
  }
  video.play()?.catch?.(() => setPoster(doc, video, true));
}

/**
 * @pre video is a loop of doc.
 * @post The poster its box needs is, of its data-fl-video-poster candidates ('<url> <width>w' joined by ', ', or one
 *       URL), the narrowest at least as wide as its picture draws times the screen's density (at most MAX_DENSITY):
 *       its box's width, or under object-fit: cover the wider of that and its box's height times data-fl-video-ratio
 *       (its picture's width over its height); the widest where none is, or where a picture that covers its box has
 *       no ratio. A loop with no poster takes it. One whose poster the page gave (a first block's, its src()) takes it
 *       only where the poster stays its still (still), once it has decoded, so the poster never blanks; while it plays
 *       the video soon covers the poster, which would be downloaded for nothing. No candidates: nothing changes.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @param {boolean} still
 * @returns {void}
 */
function setPoster(doc, video, still) {
  const list = video.getAttribute('data-fl-video-poster') ?? '';
  const current = video.getAttribute('poster');
  if (list === '' || (current !== null && !still)) {
    return;
  }
  const candidates = list.split(/,\s+/).map((entry) => {
    const [url, size = ''] = entry.trim().split(/\s+/);
    return { url, width: size.endsWith('w') ? Number.parseInt(size, 10) : Number.POSITIVE_INFINITY };
  }).sort((a, b) => a.width - b.width);
  const win = doc.defaultView;
  const rect = video.getBoundingClientRect();
  const ratio = Number.parseFloat(video.getAttribute('data-fl-video-ratio') ?? '');
  const cover = win?.getComputedStyle(video).objectFit === 'cover';
  const drawn = !cover ? rect.width : (ratio > 0 ? Math.max(rect.width, rect.height * ratio) : Number.POSITIVE_INFINITY);
  const needed = drawn * Math.min(win?.devicePixelRatio || 1, MAX_DENSITY);
  const chosen = candidates.find((candidate) => candidate.width >= needed) ?? candidates[candidates.length - 1];
  if (current === null) {
    video.setAttribute('poster', chosen.url);
    return;
  }
  if ((candidates.find((candidate) => candidate.url === current)?.width ?? 0) >= chosen.width || win === null) {
    return;
  }
  const picture = new win.Image();
  picture.src = chosen.url;
  picture.decode().then(() => video.setAttribute('poster', chosen.url), () => {});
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
 *       plays it again (start(): loading it first where it has not loaded yet), and every pause control of it says
 *       so with aria-pressed. The browser may hold a loop paused on its own (Chrome, while it is offscreen), so a
 *       visitor who tabs to the control and presses it at once still pauses it. Does nothing when the video is
 *       missing.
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
    pressed(controls, false);
    start(doc, video);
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
