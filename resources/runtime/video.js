import { bindOnce, closestTo, docOf, docState, peekState, queryAll, reducedMotion, setPaused } from './dom.js';

const PLAY = '[data-fl-video-play]';
const PAUSE = '[data-fl-video-pause]';
const SOURCES = 'data-fl-video-sources';
// How far beyond the viewport a loop starts loading, so a visitor scrolling to it finds it playing.
const AHEAD = '50% 0px';
// The density a poster is chosen for, at most: on a 3x phone a 2x picture still looks sharp, and a 3x one has 2.25
// times its pixels.
const MAX_DENSITY = 2;
// What an embed's iframe may do: play once the visitor asked (autoplay), protected media, fullscreen.
const EMBED_ALLOW = 'autoplay; encrypted-media; fullscreen; picture-in-picture';
// The codecs strings of a source's type (RFC 6381), by codec.
const AV1 = /codecs="av01\./;
const H264 = /codecs="avc[13]\./;

/**
 * @typedef {object} VideoSource A file of a video with renditions (HOOKS.md §video, data-fl-video-sources).
 * @property {string} src
 * @property {string} type Its MIME type with its exact codecs: video/mp4; codecs="…".
 * @property {number} width
 * @property {number} height
 * @property {number} bitrate
 * @property {number} framerate
 */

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
 * @property {WeakSet<Element>} seen The loops and players set up, each once.
 * @property {WeakSet<Element>} untabbed The players the runtime gave tabindex -1 while their play control shows, so it
 *           takes back its own and never one their markup gives.
 * @property {WeakMap<Element, Promise<string>>} choices The source each video with sources plays, chosen once.
 * @property {WeakMap<Element, boolean>} nearby Whether each loop is within reach of the viewport, as its observer last said.
 * @property {IntersectionObserver | null} observer The observer that starts a loop near the viewport and pauses it out
 *           of it, and readies a player the first time it comes near; null without one.
 */

/**
 * @pre doc is a document.
 * @post Returns doc's video state, created once with an observer that tells each loop it watches when it comes within
 *       half a viewport of it and when it leaves, and readies each player it watches (ready()) the first time it comes
 *       within it, watching it no more; null as the observer where the browser has no IntersectionObserver.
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
          const video = /** @type {HTMLVideoElement} */ (entry.target);
          if (video.getAttribute('data-fl-video') !== 'player') {
            near(doc, video, entry.isIntersecting);
          } else if (entry.isIntersecting) {
            observer?.unobserve(video);
            ready(doc, video);
          }
        }
      }, { rootMargin: AHEAD });
    }
    return { seen: new WeakSet(), untabbed: new WeakSet(), choices: new WeakMap(), nearby: new WeakMap(), observer };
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
  return id === '' ? [] : queryAll(doc, '[aria-controls]').filter((element) => element.getAttribute('aria-controls') === id);
}

/**
 * @pre root is a Document, or an Element or DocumentFragment owned by one, whose markup follows HOOKS.md §video.
 * @post Under root, a player whose play control is in the document has no native controls and, unless its markup gives
 *       it a tabindex, tabindex -1, recorded as the runtime's (untabbed): Firefox makes a keyboard stop of a video
 *       without native controls, which does nothing there, its play control being its control. One with sources or
 *       poster candidates is watched once, readied as it first nears the viewport (ready()): a player in a panel hidden
 *       when the page starts measures nothing until the panel shows, so it chooses then; at once where the browser
 *       cannot watch. An embed that is not playing shows its play controls; a loop's pause controls show, under
 *       prefers-reduced-motion pressed, and the loop is watched once, started as it nears the viewport (near()), at
 *       once where the browser cannot watch. A root with no loop and no such player creates no observer. Running it
 *       again changes nothing.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function initVideos(root) {
  const doc = docOf(root);
  const reduce = reducedMotion(doc);
  for (const video of queryAll(root, '[data-fl-video]')) {
    const kind = video.getAttribute('data-fl-video');
    const controls = controlsOf(doc, video.id);
    if (kind === 'embed') {
      if (video.querySelector('iframe') === null) {
        for (const control of controls) {
          if (control.matches(PLAY)) {
            /** @type {HTMLElement} */ (control).hidden = false;
          }
        }
      }
      continue;
    }
    if (kind === 'player') {
      if (controls.some((control) => control.matches(PLAY) && !(/** @type {HTMLElement} */ (control)).hidden)) {
        video.removeAttribute('controls');
        if (!video.hasAttribute('tabindex')) {
          video.setAttribute('tabindex', '-1');
          stateOf(doc).untabbed.add(video);
        }
      }
      if (video.hasAttribute(SOURCES) || video.hasAttribute('data-fl-video-poster')) {
        watchVideo(doc, video, () => ready(doc, /** @type {HTMLVideoElement} */ (video)));
      }
      continue;
    }
    const pauses = controls.filter((control) => control.matches(PAUSE));
    for (const pause of pauses) {
      /** @type {HTMLElement} */ (pause).hidden = false;
    }
    if (stateOf(doc).seen.has(video)) {
      continue;
    }
    if (reduce) {
      pressed(pauses, true);
    }
    watchVideo(doc, video, () => near(doc, /** @type {HTMLVideoElement} */ (video), true));
  }
}

/**
 * @pre video is a loop or player of doc.
 * @post Watches video once via doc's observer, or runs fallback immediately without one.
 * @param {Document} doc
 * @param {Element} video
 * @param {() => void} fallback
 * @returns {void}
 */
function watchVideo(doc, video, fallback) {
  const state = stateOf(doc);
  if (state.seen.has(video)) {
    return;
  }
  state.seen.add(video);
  if (state.observer !== null) {
    state.observer.observe(video);
  } else {
    fallback();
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
  stateOf(doc).nearby.set(video, isNear);
  if (!isNear) {
    video.pause();
    return;
  }
  if (!held(doc, video)) {
    start(doc, video);
    return;
  }
  video.pause();
  setPoster(doc, video, true);
  if (!video.hasAttribute('poster') && !video.hasAttribute('src')) {
    video.setAttribute('preload', 'metadata');
    if (video.hasAttribute(SOURCES)) {
      void pickSource(doc, video).then((src) => setSource(video, src));
    } else {
      setSource(video, video.getAttribute('data-fl-video-src'));
    }
  }
}

/**
 * @pre player is a player <video> of doc, laid out.
 * @post Where the page gave it no poster, it takes the one its box needs (setPoster()); with sources, it plays the one
 *       pickSource() chooses, swapped in only while the visitor has not started it (paused, at 0, nothing loaded).
 * @param {Document} doc
 * @param {HTMLVideoElement} player
 * @returns {void}
 */
function ready(doc, player) {
  setPoster(doc, player, true);
  if (!player.hasAttribute(SOURCES)) {
    return;
  }
  void pickSource(doc, player).then((src) => {
    // A player the visitor has started keeps the file it plays.
    if (player.paused && player.currentTime === 0 && player.readyState === 0) {
      setSource(player, src);
    }
  });
}

/**
 * @pre video is a loop of doc.
 * @post Returns whether its pause control holds it paused: the visitor's, or reduced motion's.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @returns {boolean}
 */
function held(doc, video) {
  return controlsOf(doc, video.id).some((control) => control.matches(PAUSE) && control.getAttribute('aria-pressed') === 'true');
}

/**
 * @pre video is a loop of doc.
 * @post video holds a poster (setPoster()) and its source, and plays; where the browser refuses to play it (a phone
 *       saving power), its poster stays its still, the one its box needs. Its source is its data-fl-video-src, at once;
 *       with sources, the one pickSource() chooses, once chosen, and then it plays only if it is still near the
 *       viewport and its control does not hold it paused.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @returns {void}
 */
function start(doc, video) {
  setPoster(doc, video, false);
  const play = () => video.play()?.catch?.(() => setPoster(doc, video, true));
  if (!video.hasAttribute(SOURCES)) {
    setSource(video, video.getAttribute('data-fl-video-src'));
    play();
    return;
  }
  void pickSource(doc, video).then((src) => {
    setSource(video, src);
    if (stateOf(doc).nearby.get(video) !== false && !held(doc, video)) {
      play();
    }
  });
}

/**
 * @pre none.
 * @post video's src is src, unless it is already or src is null or empty.
 * @param {HTMLVideoElement} video
 * @param {string | null} src
 * @returns {void}
 */
function setSource(video, src) {
  if (src !== null && src !== '' && video.getAttribute('src') !== src) {
    video.setAttribute('src', src);
  }
}

/**
 * @pre video is a loop or a player of doc.
 * @post Resolves to the source video plays, chosen once (later calls resolve to the same): of its data-fl-video-sources,
 *       the narrowest of a codec at least as wide as its picture draws at the screen's density (needed()), else the
 *       widest of that codec; in AV1 where the device decodes that one smoothly and power-efficiently
 *       (mediaCapabilities), so a laptop without AV1 hardware does not decode it in software, else in H.264 where the
 *       browser plays it, else in AV1 where it plays that. Its data-fl-video-src, else its src, where it lists no source
 *       or plays none.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @returns {Promise<string>}
 */
function pickSource(doc, video) {
  const { choices } = stateOf(doc);
  let choice = choices.get(video);
  if (choice === undefined) {
    choice = choose(doc, video);
    choices.set(video, choice);
  }
  return choice;
}

/**
 * @pre as pickSource().
 * @post Resolves to the source pickSource() describes.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @returns {Promise<string>}
 */
async function choose(doc, video) {
  const fallback = video.getAttribute('data-fl-video-src') ?? video.getAttribute('src') ?? '';
  const sources = sourcesOf(video);
  if (sources.length === 0) {
    return fallback;
  }
  const first = /** @type {{ width: number, height: number }} */ (sources[0]);
  const need = needed(doc, video, first.width / first.height);
  const narrowest = (/** @type {RegExp} */ codec) => {
    const of = sources.filter((source) => codec.test(source.type)).sort((a, b) => a.width - b.width);
    return of.find((source) => source.width >= need) ?? of.at(-1) ?? null;
  };
  const av1 = narrowest(AV1);
  const h264 = narrowest(H264);
  if (av1 !== null && await efficient(doc, av1)) {
    return av1.src;
  }
  return [h264, av1].find((source) => source !== null && video.canPlayType(source.type) !== '')?.src ?? fallback;
}

/**
 * @pre none.
 * @post Returns video's data-fl-video-sources, those with a src, a type and a size; [] where it has none or they do
 *       not parse.
 * @param {HTMLVideoElement} video
 * @returns {VideoSource[]}
 */
function sourcesOf(video) {
  try {
    const list = JSON.parse(video.getAttribute(SOURCES) ?? '[]');
    return Array.isArray(list)
      ? list.filter((source) => typeof source?.src === 'string' && source.src !== '' && typeof source.type === 'string' && source.width > 0 && source.height > 0)
      : [];
  } catch {
    return [];
  }
}

/**
 * @pre none.
 * @post Resolves to whether doc's browser decodes source smoothly and power-efficiently, as its mediaCapabilities says;
 *       false without mediaCapabilities or where it fails.
 * @param {Document} doc
 * @param {VideoSource} source
 * @returns {Promise<boolean>}
 */
async function efficient(doc, source) {
  const capabilities = doc.defaultView?.navigator.mediaCapabilities;
  if (typeof capabilities?.decodingInfo !== 'function') {
    return false;
  }
  try {
    const info = await capabilities.decodingInfo({
      type: 'file',
      video: { contentType: source.type, width: source.width, height: source.height, bitrate: source.bitrate, framerate: source.framerate },
    });
    return info.supported && info.smooth && info.powerEfficient;
  } catch {
    return false;
  }
}

/**
 * @pre video is laid out in doc.
 * @post Returns how many pixels wide its picture needs to be: as wide as it draws, its box's width or, under
 *       object-fit: cover, the wider of that and its box's height times ratio (its picture's width over its height;
 *       infinite where a covering picture has none), times the screen's density, at most MAX_DENSITY.
 * @param {Document} doc
 * @param {HTMLVideoElement} video
 * @param {number} ratio
 * @returns {number}
 */
function needed(doc, video, ratio) {
  const win = doc.defaultView;
  const rect = video.getBoundingClientRect();
  const cover = win?.getComputedStyle(video).objectFit === 'cover';
  const drawn = !cover ? rect.width : (ratio > 0 ? Math.max(rect.width, rect.height * ratio) : Infinity);
  return drawn * Math.min(win?.devicePixelRatio || 1, MAX_DENSITY);
}

/**
 * @pre video is a loop or a player of doc.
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
    const [url = '', size = ''] = entry.trim().split(/\s+/);
    return { url, width: size.endsWith('w') ? Number.parseInt(size, 10) : Infinity };
  }).sort((a, b) => a.width - b.width);
  const win = doc.defaultView;
  const need = needed(doc, video, Number.parseFloat(video.getAttribute('data-fl-video-ratio') ?? ''));
  const chosen = /** @type {{ url: string, width: number }} */ (candidates.find((candidate) => candidate.width >= need) ?? candidates.at(-1));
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
 *       (data-fl-video-layer): the design's overlay over it. A <video> has controls, no tabindex the runtime gave it
 *       (a tabindex of -1 would take its controls out of the Tab order in every engine) and plays, with focus. An
 *       embed holds its provider's player, an iframe over its poster made from its data-fl-video-src (https only) and
 *       data-fl-video-title, once, with focus. Does nothing when the slot is missing.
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
    for (const child of slot.parentElement.children) {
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
  if (stateOf(doc).untabbed.delete(video)) {
    video.removeAttribute('tabindex');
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
  return slot?.hasAttribute('data-fl-video') ? slot : null;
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
    setPaused(control, value);
  }
}

/**
 * @pre none.
 * @post Unobserves and pauses every video slot under root, clearing its tracked state so init() can re-attach.
 * @param {import('./dom.js').Root} root
 * @returns {void}
 */
export function destroyVideos(root) {
  /** @type {VideoState | undefined} */
  const state = peekState(docOf(root), 'videos');
  if (state === undefined) {
    return;
  }
  for (const el of queryAll(root, '[data-fl-video]')) {
    state.observer?.unobserve(el);
    state.seen.delete(el);
    state.nearby.delete(el);
    state.choices.delete(el);
    if (el.tagName === 'VIDEO') {
      /** @type {HTMLVideoElement} */ (el).pause?.();
    }
  }
}
