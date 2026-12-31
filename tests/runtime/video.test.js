// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { initVideos } from '../../resources/runtime/video.js';
import { $, keyActivate, mount, mouseClick, reset, VIDEO_SOURCES, videoHtml } from './fixtures.js';

/** The element each observer of the runtime watches, with its callback: happy-dom lays nothing out. */
const watching = new Map();
window.IntersectionObserver = /** @type {typeof IntersectionObserver} */ (/** @type {unknown} */ (class {
  /** @param {IntersectionObserverCallback} callback */
  constructor(callback) {
    this.callback = callback;
  }

  /** @param {Element} el */
  observe(el) {
    watching.set(el, this.callback);
  }

  /** @param {Element} el */
  unobserve(el) {
    watching.delete(el);
  }
}));

/**
 * @pre el is watched by an observer of the runtime.
 * @post That observer is told el comes near the viewport (near) or leaves it.
 * @param {Element} el
 * @param {boolean} near
 * @returns {void}
 */
function scroll(el, near) {
  watching.get(el)?.([{ target: el, isIntersecting: near }], null);
}

/**
 * @pre video is a mounted <video>.
 * @post video's play() and pause() are stubs that track a paused state (happy-dom plays no media), starting as
 *       given; returns the stubs.
 * @param {HTMLVideoElement} video
 * @param {boolean} paused
 * @returns {{ play: import('vitest').Mock, pause: import('vitest').Mock }}
 */
function stubMedia(video, paused) {
  const state = { paused };
  const play = vi.fn(() => {
    state.paused = false;
    return Promise.resolve();
  });
  const pause = vi.fn(() => {
    state.paused = true;
  });
  Object.defineProperty(video, 'paused', { configurable: true, get: () => state.paused });
  Object.assign(video, { play, pause });
  return { play, pause };
}

/**
 * @pre none.
 * @post window.matchMedia answers prefers-reduced-motion: reduce with reduce, and anything else with false.
 * @param {boolean} reduce
 * @returns {void}
 */
function reducedMotion(reduce) {
  window.matchMedia = /** @type {typeof window.matchMedia} */ (/** @type {unknown} */ (vi.fn((query) => ({
    matches: reduce && query.includes('prefers-reduced-motion: reduce'),
    media: query,
    addEventListener() {},
    removeEventListener() {},
  }))));
}

beforeEach(() => {
  reset();
  reducedMotion(false);
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe('a player', () => {
  it('gives the start to the design\'s play control: its native controls go at init', () => {
    mount(videoHtml('1', 'player'));
    init(document);
    const video = /** @type {HTMLVideoElement} */ ($('video'));

    expect(video.hasAttribute('controls')).toBe(false);
    expect($('[data-fl-video-play]').hidden).toBe(false);
  });

  it('keeps its native controls when it has no play control', () => {
    mount(videoHtml('1', 'player', { control: false }));
    init(document);

    expect($('video').hasAttribute('controls')).toBe(true);
    expect($('video').hasAttribute('tabindex')).toBe(false);
  });

  it('is no keyboard stop while its play control shows, a video without native controls (Firefox makes one of it), init again changing nothing', () => {
    mount(videoHtml('1', 'player'));
    init(document);
    init(document);
    const video = /** @type {HTMLVideoElement} */ ($('video'));

    expect(video.getAttribute('tabindex')).toBe('-1');
  });

  it('leaves a tabindex its markup gives it, before it plays and after', () => {
    mount(videoHtml('1', 'player').replace('<video ', '<video tabindex="0" '));
    init(document);
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    stubMedia(video, true);

    expect(video.getAttribute('tabindex')).toBe('0');
    mouseClick($('[data-fl-video-play]'));
    expect(video.getAttribute('tabindex')).toBe('0');
    expect(document.activeElement).toBe(video);
  });

  it('plays from its control, which steps aside for the native controls and gives the video focus, the keyboard reaching its controls again', () => {
    mount(videoHtml('1', 'player'));
    init(document);
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play } = stubMedia(video, true);
    const control = $('[data-fl-video-play]');
    mouseClick($('.icon', control));

    expect(play).toHaveBeenCalledTimes(1);
    expect(video.hasAttribute('controls')).toBe(true);
    expect(control.hidden).toBe(true);
    expect(document.activeElement).toBe(video);
    // A tabindex of -1 would take the native controls out of the Tab order in every engine once focus leaves.
    expect(video.hasAttribute('tabindex')).toBe(false);
  });

  it('takes away the design\'s overlay with the control when the video is its slot\'s layer, and only that', () => {
    mount(videoHtml('1', 'player', { layer: true }));
    init(document);
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    stubMedia(video, true);
    mouseClick($('[data-fl-video-play]'));

    expect($('.overlay').hidden).toBe(true);
    expect(video.hidden).toBe(false);
    expect($('.caption').hidden).toBe(false);
    expect(video.hasAttribute('controls')).toBe(true);
  });

  it('plays from the keyboard, Enter or Space on the control being its click', () => {
    mount(videoHtml('1', 'player'));
    init(document);
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play } = stubMedia(video, true);
    keyActivate($('[data-fl-video-play]'));

    expect(play).toHaveBeenCalledTimes(1);
  });

  it('works on markup inserted after init, which init then sets up', () => {
    init(document);
    mount(videoHtml('2', 'player'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play } = stubMedia(video, true);
    mouseClick($('[data-fl-video-play]'));

    expect(play).toHaveBeenCalledTimes(1);
    init(document);
    expect(video.hasAttribute('controls')).toBe(true);
  });

  it('gives a player its page loads lazily the poster its box needs as it nears the viewport, and none before', () => {
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 2 });
    mount(videoHtml('1', 'player', { poster: 'candidates' }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    video.getBoundingClientRect = () => /** @type {DOMRect} */ ({ width: 400, height: 225, top: 0, left: 0, right: 400, bottom: 225, x: 0, y: 0, toJSON() {} });
    stubMedia(video, true);
    init(document);
    expect(video.hasAttribute('poster')).toBe(false);

    scroll(video, true);
    expect(video.getAttribute('poster')).toBe('/uploads/poster@1024.webp');
    expect(video.getAttribute('src'), 'a player keeps its file').toBe('/uploads/demo.webm');
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 1 });
  });
});

describe('a loop', () => {
  /**
   * @pre video is a mounted loop.
   * @post video's box measures width × height CSS px, its picture drawn as fit says (object-fit).
   * @param {HTMLVideoElement} video
   * @param {number} width
   * @param {number} height
   * @param {'cover' | 'contain'} fit
   * @returns {void}
   */
  function box(video, width, height, fit) {
    video.getBoundingClientRect = () => /** @type {DOMRect} */ ({ width, height, top: 0, left: 0, right: width, bottom: height, x: 0, y: 0, toJSON() {} });
    video.style.objectFit = fit;
  }

  it('shows its pause control at init and loads nothing until it nears the viewport (#304)', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play, pause } = stubMedia(video, true);
    init(document);
    const control = $('[data-fl-video-pause]');

    expect(control.hidden).toBe(false);
    expect(control.getAttribute('aria-pressed')).toBe('false');
    expect(video.hasAttribute('src')).toBe(false);
    expect(play).not.toHaveBeenCalled();
    expect(pause).not.toHaveBeenCalled();
  });

  it('loads and plays as it nears the viewport, pauses out of view and plays again back in it', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play, pause } = stubMedia(video, true);
    init(document);
    scroll(video, true);

    expect(video.getAttribute('src')).toBe('/uploads/loop.webm');
    expect(play).toHaveBeenCalledTimes(1);
    scroll(video, false);
    expect(pause).toHaveBeenCalledTimes(1);
    expect($('[data-fl-video-pause]').getAttribute('aria-pressed')).toBe('false');
    scroll(video, true);
    expect(play).toHaveBeenCalledTimes(2);
  });

  it('pauses and plays again from its control, which says so with aria-pressed and keeps its name', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play, pause } = stubMedia(video, true);
    init(document);
    scroll(video, true);
    const control = $('[data-fl-video-pause]');
    mouseClick(control);

    expect(pause).toHaveBeenCalledTimes(1);
    expect(control.getAttribute('aria-pressed')).toBe('true');
    expect(control.hasAttribute('data-fl-paused')).toBe(true);
    mouseClick(control);
    expect(play).toHaveBeenCalledTimes(2);
    expect(control.getAttribute('aria-pressed')).toBe('false');
    expect(control.hasAttribute('data-fl-paused')).toBe(false);
    expect(control.getAttribute('aria-label')).toBe('Pause video');
  });

  it('stays paused when the visitor paused it, out of view and back in it', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play } = stubMedia(video, true);
    init(document);
    scroll(video, true);
    mouseClick($('[data-fl-video-pause]'));
    scroll(video, false);
    scroll(video, true);

    expect(play).toHaveBeenCalledTimes(1);
  });

  it('pauses as its control says, even while the browser holds the loop paused offscreen, as Chrome does to save power', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play, pause } = stubMedia(video, true);
    init(document);
    const control = $('[data-fl-video-pause]');
    keyActivate(control);

    expect(pause).toHaveBeenCalledTimes(1);
    expect(play).not.toHaveBeenCalled();
    expect(control.getAttribute('aria-pressed')).toBe('true');
  });

  it('starts paused under reduced motion, showing its poster and downloading no video, and init again changes nothing', () => {
    reducedMotion(true);
    mount(videoHtml('1', 'loop', { poster: 'candidates' }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play } = stubMedia(video, true);
    init(document);
    init(document);
    scroll(video, true);
    const control = $('[data-fl-video-pause]');

    expect(control.getAttribute('aria-pressed')).toBe('true');
    expect(video.getAttribute('poster')).toMatch(/^\/uploads\/poster@\d+\.webp$/);
    expect(video.hasAttribute('src')).toBe(false);
    expect(play).not.toHaveBeenCalled();
    mouseClick(control);
    expect(video.getAttribute('src')).toBe('/uploads/loop.webm');
    expect(play).toHaveBeenCalledTimes(1);
  });

  it('shows its first frame under reduced motion where it has no poster', () => {
    reducedMotion(true);
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play } = stubMedia(video, true);
    init(document);
    scroll(video, true);

    expect(video.getAttribute('src')).toBe('/uploads/loop.webm');
    expect(video.getAttribute('preload')).toBe('metadata');
    expect(play).not.toHaveBeenCalled();
  });

  it('takes the narrowest poster at least twice as wide as its box draws it, the screen\'s density capped at 2', () => {
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 3 });
    mount(videoHtml('1', 'loop', { poster: 'candidates' }) + videoHtml('2', 'loop', { poster: 'candidates' }) + videoHtml('3', 'loop', { poster: 'candidates' }));
    const videos = /** @type {HTMLVideoElement[]} */ (Array.from(document.querySelectorAll('video')));
    const card = /** @type {HTMLVideoElement} */ (videos[0]);
    const phone = /** @type {HTMLVideoElement} */ (videos[1]);
    const framed = /** @type {HTMLVideoElement} */ (videos[2]);
    box(card, 400, 225, 'cover');
    box(phone, 390, 700, 'cover');
    box(framed, 390, 700, 'contain');
    for (const video of [card, phone, framed]) {
      stubMedia(video, true);
    }
    init(document);
    for (const video of [card, phone, framed]) {
      scroll(video, true);
    }

    // 400 px at 2x: 800. A 16:9 picture covering 390 × 700 draws 1244 px wide: 2489, wider than every candidate.
    expect([card.getAttribute('poster'), phone.getAttribute('poster'), framed.getAttribute('poster')])
      .toEqual(['/uploads/poster@1024.webp', '/uploads/poster@1920.webp', '/uploads/poster@1024.webp']);
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 1 });
  });

  it('keeps the poster its page gave it while it plays: the video soon covers it', () => {
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 2 });
    mount(videoHtml('1', 'loop', { poster: 'page' }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    box(video, 1100, 619, 'cover');
    stubMedia(video, true);
    init(document);
    scroll(video, true);

    expect(video.getAttribute('poster')).toBe('/uploads/poster@1024.webp');
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 1 });
  });

  it('swaps the poster its page gave it for the one its box needs where the poster stays, once that one has decoded', async () => {
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 2 });
    /** @type {Array<{ src: string, decoded: () => void }>} */
    const pictures = [];
    vi.stubGlobal('Image', class {
      src = '';
      decode() {
        return new Promise((resolve) => pictures.push({ src: this.src, decoded: () => resolve(undefined) }));
      }
    });
    reducedMotion(true);
    mount(videoHtml('1', 'loop', { poster: 'page' }) + videoHtml('2', 'loop', { poster: 'page' }));
    const videos = /** @type {HTMLVideoElement[]} */ (Array.from(document.querySelectorAll('video')));
    const still = /** @type {HTMLVideoElement} */ (videos[0]);
    const refused = /** @type {HTMLVideoElement} */ (videos[1]);
    box(still, 1100, 619, 'cover');
    box(refused, 1100, 619, 'cover');
    stubMedia(still, true);
    init(document);
    scroll(still, true);

    // 1100 px at 2x: 2200, wider than every candidate: the widest, shown only once decoded.
    expect(pictures.map((picture) => picture.src)).toEqual(['/uploads/poster@1920.webp']);
    expect(still.getAttribute('poster')).toBe('/uploads/poster@1024.webp');
    pictures[0]?.decoded();
    await vi.waitFor(() => expect(still.getAttribute('poster')).toBe('/uploads/poster@1920.webp'));

    // A loop the browser refuses to play (a phone saving power) keeps its poster as its still.
    reducedMotion(false);
    Object.assign(refused, { play: vi.fn(() => Promise.reject(new Error('NotAllowedError'))), pause: vi.fn() });
    mouseClick(/** @type {HTMLElement} */ (document.querySelector('[aria-controls="fl-teaser-2-video"]')));
    await vi.waitFor(() => expect(pictures.map((picture) => picture.src)).toHaveLength(2));
    pictures[1]?.decoded();
    await vi.waitFor(() => expect(refused.getAttribute('poster')).toBe('/uploads/poster@1920.webp'));
    vi.unstubAllGlobals();
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 1 });
  });

  it('loads and plays at once where the browser cannot watch the viewport', () => {
    const doc = document.implementation.createHTMLDocument('');
    doc.body.innerHTML = videoHtml('1', 'loop');
    const video = /** @type {HTMLVideoElement} */ (doc.querySelector('video'));
    const { play } = stubMedia(video, true);
    initVideos(doc);

    expect(video.getAttribute('src')).toBe('/uploads/loop.webm');
    expect(play).toHaveBeenCalledTimes(1);
  });
});

describe('a video with renditions (#316)', () => {
  /**
   * @pre video is mounted; codecs says which of H.264 and AV1 it plays, and efficient whether mediaCapabilities finds
   *      each AV1 source smooth and power-efficient (null: the browser has no mediaCapabilities).
   * @post video's box measures width × height CSS px, its picture drawn as fit says, on a screen of density dpr;
   *       canPlayType() and mediaCapabilities.decodingInfo() answer as given; returns decodingInfo's mock.
   * @param {HTMLVideoElement} video
   * @param {{ width: number, height?: number, fit?: 'cover' | 'contain', dpr?: number, h264?: boolean, av1?: boolean, efficient?: boolean | null }} screen
   * @returns {import('vitest').Mock}
   */
  function device(video, { width, height = width * 9 / 16, fit = 'contain', dpr = 2, h264 = true, av1 = true, efficient = false }) {
    video.getBoundingClientRect = () => /** @type {DOMRect} */ ({ width, height, top: 0, left: 0, right: width, bottom: height, x: 0, y: 0, toJSON() {} });
    video.style.objectFit = fit;
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: dpr });
    video.canPlayType = (type) => ((type.includes('avc1.') ? h264 : av1) ? 'probably' : '');
    const decodingInfo = vi.fn(async (/** @type {MediaDecodingConfiguration} */ config) => {
      const isAv1 = config.video?.contentType.includes('av01.') ?? false;
      return { supported: isAv1 ? av1 : h264, smooth: true, powerEfficient: isAv1 ? Boolean(efficient) : true };
    });
    Object.defineProperty(window.navigator, 'mediaCapabilities', { configurable: true, value: efficient === null ? undefined : { decodingInfo } });
    return decodingInfo;
  }

  /** @returns {Promise<void>} Resolves once the runtime's pending choices have settled. */
  const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

  /**
   * @pre none.
   * @post Mounts a loop with sources on the screen given, starts the runtime and brings the loop near the viewport;
   *       resolves to its src once its choice has settled, with its play() mock.
   * @param {Parameters<typeof device>[1]} screen
   * @returns {Promise<{ src: string | null, play: import('vitest').Mock, decodingInfo: import('vitest').Mock }>}
   */
  async function loopOn(screen) {
    mount(videoHtml('1', 'loop', { sources: true }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const decodingInfo = device(video, screen);
    const { play } = stubMedia(video, true);
    init(document);
    scroll(video, true);
    await settle();
    return { src: video.getAttribute('src'), play, decodingInfo };
  }

  it('plays the narrowest AV1 rendition its box needs at the screen\'s density where the device decodes AV1 efficiently', async () => {
    const { src, play, decodingInfo } = await loopOn({ width: 400, efficient: true });

    expect(src).toBe('/uploads/clip.av1-960.mp4');
    expect(play).toHaveBeenCalledTimes(1);
    expect(decodingInfo).toHaveBeenCalledWith({ type: 'file', video: { contentType: VIDEO_SOURCES[1]?.type, width: 960, height: 540, bitrate: 600000, framerate: 30 } });
  });

  it('plays H.264 where AV1 would decode in software', async () => {
    expect((await loopOn({ width: 400, efficient: false })).src).toBe('/uploads/clip.h264-960.mp4');
  });

  it('plays H.264 where the browser has no mediaCapabilities to ask', async () => {
    expect((await loopOn({ width: 400, efficient: null })).src).toBe('/uploads/clip.h264-960.mp4');
  });

  it('plays AV1 where the browser plays no H.264, efficiently or not', async () => {
    expect((await loopOn({ width: 400, h264: false, efficient: false })).src).toBe('/uploads/clip.av1-960.mp4');
  });

  it('plays its video where the browser plays none of its sources', async () => {
    expect((await loopOn({ width: 400, h264: false, av1: false })).src).toBe('/uploads/clip.mp4');
  });

  it('takes the widest where none is as wide as the box needs, and counts the box a covering picture overflows', async () => {
    expect((await loopOn({ width: 1000 })).src).toBe('/uploads/clip.mp4');
    expect((await loopOn({ width: 400, height: 400, fit: 'cover' })).src).toBe('/uploads/clip.mp4');
  });

  it('takes no more than twice its box on a denser screen', async () => {
    expect((await loopOn({ width: 400, dpr: 3 })).src).toBe('/uploads/clip.h264-960.mp4');
  });

  it('chooses once, and does not play a loop that left the viewport while it chose', async () => {
    mount(videoHtml('1', 'loop', { sources: true }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const decodingInfo = device(video, { width: 400, efficient: true });
    const { play } = stubMedia(video, true);
    init(document);
    scroll(video, true);
    scroll(video, false);
    await settle();

    expect(video.getAttribute('src')).toBe('/uploads/clip.av1-960.mp4');
    expect(play).not.toHaveBeenCalled();
    scroll(video, true);
    await settle();
    expect(play).toHaveBeenCalledTimes(1);
    expect(decodingInfo).toHaveBeenCalledTimes(1);
  });

  it('gives a player the source its box needs when it first nears the viewport, before anything plays or loads', async () => {
    mount(videoHtml('1', 'player', { sources: true }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    // In a panel hidden when the page starts, its box measures nothing: it chooses only once it is shown and near.
    device(video, { width: 0 });
    const { play } = stubMedia(video, true);
    init(document);
    await settle();
    expect(video.getAttribute('src')).toBe('/uploads/clip.mp4');

    device(video, { width: 400 });
    scroll(video, true);
    await settle();
    expect(video.getAttribute('src')).toBe('/uploads/clip.h264-960.mp4');
    expect(video.getAttribute('preload')).toBe('none');
    expect(play).not.toHaveBeenCalled();
    expect(watching.has(video), 'chosen once, it is no longer watched').toBe(false);
  });

  it('keeps the file of a player the visitor started before it neared the viewport', async () => {
    mount(videoHtml('1', 'player', { sources: true }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    device(video, { width: 400 });
    stubMedia(video, true);
    init(document);
    await video.play();
    scroll(video, true);
    await settle();

    expect(video.getAttribute('src')).toBe('/uploads/clip.mp4');
  });

  it('chooses a player\'s source at init where the browser cannot watch the viewport', async () => {
    const doc = document.implementation.createHTMLDocument('');
    doc.body.innerHTML = videoHtml('1', 'player', { sources: true });
    const video = /** @type {HTMLVideoElement} */ (doc.querySelector('video'));
    device(video, { width: 800 });
    stubMedia(video, true);
    initVideos(doc);
    await settle();

    // Without a window to ask the density of, a box 800 px wide needs 800 px: the 960 rendition.
    expect(video.getAttribute('src')).toBe('/uploads/clip.h264-960.mp4');
  });
});

describe('an embed', () => {
  it('loads nothing of its provider until played, and shows its own play control at init', () => {
    mount(videoHtml('1', 'embed'));
    init(document);

    expect(document.querySelector('iframe')).toBeNull();
    expect(/** @type {HTMLElement} */ ($('[data-fl-video-play]')).hidden).toBe(false);
  });

  it('plays in its provider\'s player once a visitor asks: one iframe over its poster, named, focused, its control gone', () => {
    mount(videoHtml('1', 'embed'));
    init(document);
    mouseClick($('[data-fl-video-play]'));
    const frame = /** @type {HTMLIFrameElement} */ ($('#fl-teaser-1-video iframe'));

    expect(frame.getAttribute('src')).toBe('https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&rel=0&playsinline=1');
    expect(frame.title).toBe('Product demo');
    expect(frame.getAttribute('allow')).toBe('autoplay; encrypted-media; fullscreen; picture-in-picture');
    expect(frame.hasAttribute('allowfullscreen')).toBe(true);
    expect(frame.getAttribute('referrerpolicy')).toBe('strict-origin-when-cross-origin');
    // Its look is its node's, from the template the fragment writes (P15): the runtime sets no style.
    expect(frame.className).toBe('absolute inset-0 size-full');
    expect(frame.getAttribute('style')).toBeNull();
    expect(/** @type {HTMLTemplateElement} */ ($('#fl-teaser-1-video template')).content.querySelector('iframe')).not.toBeNull();
    expect(document.activeElement).toBe(frame);
    expect(/** @type {HTMLElement} */ ($('[data-fl-video-play]')).hidden).toBe(true);
    expect($('#fl-teaser-1-video img')).not.toBeNull();
  });

  it('plays in a plain iframe where the slot holds no template', () => {
    mount(videoHtml('1', 'embed', { frame: false }));
    init(document);
    mouseClick($('[data-fl-video-play]'));
    const frame = /** @type {HTMLIFrameElement} */ ($('#fl-teaser-1-video iframe'));

    expect(frame.getAttribute('src')).toBe('https://www.youtube-nocookie.com/embed/aqz-KE-bpKQ?autoplay=1&rel=0&playsinline=1');
    expect([frame.className, frame.getAttribute('style')]).toEqual(['', null]);
  });

  it('plays from the design\'s control, takes away the design\'s overlay when it is its slot\'s layer, and only that', () => {
    mount(videoHtml('1', 'embed', { control: 'design', layer: true }));
    init(document);
    keyActivate($('[data-fl-video-play]'));

    expect(document.querySelectorAll('iframe')).toHaveLength(1);
    expect(/** @type {HTMLElement} */ ($('.overlay')).hidden).toBe(true);
    expect(/** @type {HTMLElement} */ ($('.caption')).hidden).toBe(false);
  });

  it('holds one iframe however often it is played, and init after it does not show its control again', () => {
    mount(videoHtml('1', 'embed'));
    init(document);
    const control = $('[data-fl-video-play]');
    mouseClick(control);
    /** @type {HTMLElement} */ (control).hidden = false;
    mouseClick(control);
    /** @type {HTMLElement} */ (control).hidden = true;
    init(document);

    expect(document.querySelectorAll('iframe')).toHaveLength(1);
    expect(/** @type {HTMLElement} */ (control).hidden).toBe(true);
  });

  it('creates no iframe from a source that is not https', () => {
    mount(videoHtml('1', 'embed').replace('https://www.youtube-nocookie.com', 'javascript:alert(1)//'));
    init(document);
    mouseClick($('[data-fl-video-play]'));

    expect(document.querySelector('iframe')).toBeNull();
  });
});

describe('an id the runtime does not choose', () => {
  it('finds a video\'s controls whatever its id holds, so a quote in it never stops the runtime', () => {
    mount('<video id="fl-a&quot;b" data-fl-video="player" src="/uploads/demo.webm" controls></video><button type="button" class="play" data-fl-video-play aria-controls="fl-a&quot;b" aria-label="Play video"></button>');
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    stubMedia(video, true);

    expect(() => init(document)).not.toThrow();
    expect(video.hasAttribute('controls')).toBe(false);
  });
});

describe('shared document state across runtime copies', () => {
  it('shares choices and nearby state via docState when another copy of the runtime initializes', async () => {
    mount(videoHtml('1', 'loop', { sources: true }));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    video.getBoundingClientRect = () => /** @type {DOMRect} */ ({ width: 400, height: 225, top: 0, left: 0, right: 400, bottom: 225, x: 0, y: 0, toJSON() {} });
    video.style.objectFit = 'contain';
    Object.defineProperty(window, 'devicePixelRatio', { configurable: true, value: 2 });
    video.canPlayType = () => 'probably';
    const decodingInfo = vi.fn(async () => ({ supported: true, smooth: true, powerEfficient: true }));
    Object.defineProperty(window.navigator, 'mediaCapabilities', { configurable: true, value: { decodingInfo } });
    const { play } = stubMedia(video, true);

    init(document);
    const specifier = '../../resources/runtime/index.js?copy';
    const copy = /** @type {typeof import('../../resources/runtime/index.js')} */ (await import(specifier));
    copy.init(document);

    scroll(video, true);
    scroll(video, false);
    // Toggle pause via control (handled by the shared document click listener) after leaving viewport.
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(video.getAttribute('src')).toBe('/uploads/clip.av1-960.mp4');
    expect(play).not.toHaveBeenCalled();
    expect(decodingInfo).toHaveBeenCalledTimes(1);
  });
});
