// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { init } from '../../resources/runtime/index.js';
import { $, keyActivate, mount, mouseClick, reset, videoHtml } from './fixtures.js';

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
  });

  it('plays from its control, which steps aside for the native controls and gives the video focus', () => {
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
    expect(video.getAttribute('tabindex')).toBe('-1');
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
});

describe('a loop', () => {
  it('shows its pause control at init and leaves the video playing', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { pause } = stubMedia(video, false);
    init(document);
    const control = $('[data-fl-video-pause]');

    expect(control.hidden).toBe(false);
    expect(control.getAttribute('aria-pressed')).toBe('false');
    expect(pause).not.toHaveBeenCalled();
  });

  it('pauses and plays again from its control, which says so with aria-pressed and keeps its name', () => {
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { play, pause } = stubMedia(video, false);
    init(document);
    const control = $('[data-fl-video-pause]');
    mouseClick(control);

    expect(pause).toHaveBeenCalledTimes(1);
    expect(control.getAttribute('aria-pressed')).toBe('true');
    expect(control.hasAttribute('data-fl-paused')).toBe(true);
    mouseClick(control);
    expect(play).toHaveBeenCalledTimes(1);
    expect(control.getAttribute('aria-pressed')).toBe('false');
    expect(control.hasAttribute('data-fl-paused')).toBe(false);
    expect(control.getAttribute('aria-label')).toBe('Pause video');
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

  it('starts paused under reduced motion, and init again changes nothing', () => {
    reducedMotion(true);
    mount(videoHtml('1', 'loop'));
    const video = /** @type {HTMLVideoElement} */ ($('video'));
    const { pause } = stubMedia(video, false);
    init(document);
    init(document);

    expect(pause).toHaveBeenCalledTimes(1);
    expect($('[data-fl-video-pause]').getAttribute('aria-pressed')).toBe('true');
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
    expect($('#fl-teaser-1-video template').content.querySelector('iframe')).not.toBeNull();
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
    keyActivate($('[data-fl-video-play]'), 'Enter');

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
