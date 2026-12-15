import { expect, retryNetworkChanges, serveRemoteCopies, test, type Browser, type Locator } from '../test';

// A video with renditions as each screen gets it (resources/runtime/HOOKS.md §10, docs/guide/reference/videos.md), in
// each engine: /fixture-video-sources holds a Hero whose loop is fixture-clip.mp4, H.264 at 960 × 540, uploaded beside
// its renditions fixture-clip.h264-480.mp4, .av1-480.mp4 and .av1-960.mp4 (tests/e2e/scripts/seed-fixture-content.php).
// The page lists them all as the loop's sources, its size read from the file; as it nears the viewport the loop plays
// the one the browser and the screen call for, of AV1 where the browser decodes it power-efficiently, else of H.264
// where it plays that, else of AV1, the narrowest at least as wide as it draws times the screen's density up to 2x; and
// it downloads that file and no other video. The same clip as a player (home-teaser's block, which plays it as one):
// in a Centered popup it keeps its own file until the popup opens, then takes the rendition its box calls for; far below
// the first block it asks for no poster on load and takes the one its box needs as the visitor scrolls near. Read-only.
const PAGE = '/fixture-video-sources';

/** The screens, and the width of the rendition each needs from the Hero's loop, narrower than 480 px on a phone. */
const SCREENS = [
  { name: '390 px at 1x', width: 390, height: 844, dpr: 1, needs: 480 },
  { name: '390 px at 3x', width: 390, height: 844, dpr: 3, needs: 960 },
  { name: '1280 px at 2x', width: 1280, height: 800, dpr: 2, needs: 960 },
] as const;

/** A source as the page lists it. */
interface Source {
  src: string;
  type: string;
  width: number;
  height: number;
  bitrate: number;
  framerate: number;
}

/** What the browser says of each codec of the clip at the width the screen needs, and what the loop did with it. */
interface Seen {
  sources: Source[];
  size: [string | null, string | null];
  efficientAv1: boolean;
  playsH264: boolean;
  playsAv1: boolean;
  drawn: number;
  src: string;
  videoWidth: number;
}

/**
 * @pre browser reaches the fixture site; screen is one of SCREENS.
 * @post Opens PAGE on screen, waits for its loop to play, and resolves to what it saw and every video file it asked for.
 */
async function visit(browser: Browser, screen: (typeof SCREENS)[number]): Promise<{ seen: Seen; fetched: string[] }> {
  const context = await browser.newContext({ viewport: { width: screen.width, height: screen.height }, deviceScaleFactor: screen.dpr });
  await serveRemoteCopies(context);
  retryNetworkChanges(context);
  const page = await context.newPage();
  const fetched = new Set<string>();
  page.on('request', (request) => {
    const path = new URL(request.url()).pathname;
    if (/\.(mp4|webm)$/.test(path)) {
      fetched.add(path);
    }
  });
  await page.goto(PAGE);
  const video = page.locator('video[data-fl-video="loop"]');
  await expect(video).toHaveCount(1);
  await expect.poll(() => video.evaluate((el: HTMLVideoElement) => !el.paused && el.currentTime > 0), { timeout: 10_000 }).toBe(true);
  // The AV1 rendition the screen needs, which the browser is asked about: one may decode a small file power-efficiently
  // and not a large one, as Firefox does AV1 in software.
  const seen = await video.evaluate(async (el: HTMLVideoElement, needs: number) => {
    const sources = JSON.parse(el.getAttribute('data-fl-video-sources') ?? '[]') as Source[];
    const av1 = sources.find((source) => source.type.includes('av01.') && source.width === needs);
    let efficientAv1 = false;
    if (av1 !== undefined && navigator.mediaCapabilities !== undefined) {
      const { type, width, height, bitrate, framerate } = av1;
      const info = await navigator.mediaCapabilities.decodingInfo({ type: 'file', video: { contentType: type, width, height, bitrate, framerate } });
      efficientAv1 = info.supported && info.smooth && info.powerEfficient;
    }
    const rect = el.getBoundingClientRect();
    const cover = getComputedStyle(el).objectFit === 'cover';
    const ratio = sources[0].width / sources[0].height;
    return {
      sources,
      size: [el.getAttribute('width'), el.getAttribute('height')] as [string | null, string | null],
      efficientAv1,
      playsH264: el.canPlayType('video/mp4; codecs="avc1.640028"') !== '',
      playsAv1: av1 !== undefined && el.canPlayType(av1.type) !== '',
      drawn: cover ? Math.max(rect.width, rect.height * ratio) : rect.width,
      src: new URL(el.currentSrc).pathname,
      videoWidth: el.videoWidth,
    };
  }, screen.needs);
  await context.close();
  return { seen, fetched: [...fetched] };
}

test.describe('a video with renditions', () => {
  for (const screen of SCREENS) {
    test(`plays the rendition its browser and screen call for, at ${screen.name}`, async ({ browser }) => {
      const { seen, fetched } = await visit(browser, screen);
      const codec = seen.efficientAv1 ? 'av1' : (seen.playsH264 ? 'h264' : 'av1');
      const name = codec === 'h264' && screen.needs === 960 ? 'fixture-clip.mp4' : `fixture-clip.${codec}-${screen.needs}.mp4`;

      expect(seen.sources.map((source) => new URL(source.src, 'https://x').pathname.split('/').pop()))
        .toEqual(['fixture-clip.mp4', 'fixture-clip.av1-480.mp4', 'fixture-clip.av1-960.mp4', 'fixture-clip.h264-480.mp4']);
      expect(seen.size).toEqual(['960', '540']);
      expect(seen.playsH264 || seen.playsAv1, 'the browser plays one of the codecs').toBe(true);
      expect(seen.drawn * Math.min(screen.dpr, 2) > 480 ? 960 : 480, 'the width the loop draws at, times the density').toBe(screen.needs);
      expect(seen.src.split('/').pop()).toBe(name);
      expect(seen.videoWidth).toBe(screen.needs);
      expect(fetched.map((path) => path.split('/').pop())).toEqual([name]);
    });
  }
});

/**
 * @pre player is a video of sources, laid out.
 * @post Resolves to the file the runtime picks for it on this screen, by the rule the loop's test checks: of AV1 where the
 *       browser decodes the width it needs power-efficiently, else of H.264 where it plays that, else of AV1, 480 or 960
 *       wide by the width it draws times the density up to 2x.
 */
async function rendition(player: Locator): Promise<string> {
  return player.evaluate(async (el: HTMLVideoElement) => {
    const sources = JSON.parse(el.getAttribute('data-fl-video-sources') ?? '[]') as Source[];
    const cover = getComputedStyle(el).objectFit === 'cover';
    const rect = el.getBoundingClientRect();
    const drawn = cover ? Math.max(rect.width, rect.height * (sources[0].width / sources[0].height)) : rect.width;
    const needs = drawn * Math.min(window.devicePixelRatio, 2) > 480 ? 960 : 480;
    const av1 = sources.find((source) => source.type.includes('av01.') && source.width === needs);
    let efficientAv1 = false;
    if (av1 !== undefined && navigator.mediaCapabilities !== undefined) {
      const { type, width, height, bitrate, framerate } = av1;
      const info = await navigator.mediaCapabilities.decodingInfo({ type: 'file', video: { contentType: type, width, height, bitrate, framerate } });
      efficientAv1 = info.supported && info.smooth && info.powerEfficient;
    }
    const codec = efficientAv1 ? 'av1' : (el.canPlayType('video/mp4; codecs="avc1.640028"') !== '' ? 'h264' : 'av1');
    return codec === 'h264' && needs === 960 ? 'fixture-clip.mp4' : `fixture-clip.${codec}-${needs}.mp4`;
  });
}

test.describe('a player', () => {
  for (const screen of SCREENS) {
    test(`in a closed popup keeps its own file until the popup opens, then plays the rendition its box calls for, at ${screen.name}`, async ({ browser }) => {
      const context = await browser.newContext({ viewport: { width: screen.width, height: screen.height }, deviceScaleFactor: screen.dpr });
      await serveRemoteCopies(context);
      retryNetworkChanges(context);
      const page = await context.newPage();
      await page.goto(PAGE);
      const player = page.locator('dialog#teaser video[data-fl-video="player"]');
      await expect(player).toHaveCount(1);
      // While the popup is closed the player has no box, so a choice made now would take the narrowest file. Once the
      // Hero's loop plays, the runtime has run its choices for the page's videos.
      await expect.poll(() => page.locator('video[data-fl-video="loop"]').evaluate((el: HTMLVideoElement) => !el.paused && el.currentTime > 0), { timeout: 10_000 }).toBe(true);
      expect(new URL(await player.getAttribute('src') ?? '', 'https://x').pathname.split('/').pop()).toBe('fixture-clip.mp4');

      await page.locator('a[href="#teaser"]').click();
      await expect(page.locator('dialog#teaser')).toHaveJSProperty('open', true);
      const name = await rendition(player);
      await expect.poll(() => player.evaluate((el: HTMLVideoElement) => new URL(el.src).pathname.split('/').pop())).toBe(name);
      await context.close();
    });
  }

  test('far below the first block asks for no poster until the visitor scrolls near it, then the one its box needs', async ({ browser }) => {
    const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3 });
    await serveRemoteCopies(context);
    retryNetworkChanges(context);
    const page = await context.newPage();
    const requested: string[] = [];
    page.on('request', (request) => requested.push(new URL(request.url()).pathname));
    await page.goto(PAGE);
    await page.waitForLoadState('load');
    const player = page.locator('video[data-fl-video="player"]:not(dialog video)');
    await expect(player).toHaveCount(1);
    const candidates = await player.evaluate((el) => (el.getAttribute('data-fl-video-poster') ?? '').split(/,\s+/).map((entry) => {
      const [url, size = ''] = entry.trim().split(/\s+/);
      return { path: new URL(url, document.baseURI).pathname, width: size.endsWith('w') ? Number.parseInt(size, 10) : Number.POSITIVE_INFINITY };
    }));
    expect(candidates.length, 'the player lists the poster widths it may take').toBeGreaterThan(1);
    expect(await player.getAttribute('poster')).toBeNull();
    expect(requested.filter((path) => candidates.some((candidate) => candidate.path === path))).toEqual([]);

    await player.scrollIntoViewIfNeeded();
    await expect.poll(() => player.getAttribute('poster')).not.toBeNull();
    // As wide as its picture draws (under object-fit: cover, the wider of its box's width and its height times the
    // picture's ratio), times the density up to 2x.
    const need = await player.evaluate((el) => {
      const rect = el.getBoundingClientRect();
      const ratio = Number.parseFloat(el.getAttribute('data-fl-video-ratio') ?? '');
      const drawn = getComputedStyle(el).objectFit !== 'cover' ? rect.width : (ratio > 0 ? Math.max(rect.width, rect.height * ratio) : Number.POSITIVE_INFINITY);
      return drawn * Math.min(window.devicePixelRatio, 2);
    });
    const sorted = [...candidates].sort((a, b) => a.width - b.width);
    const chosen = sorted.find((candidate) => candidate.width >= need) ?? sorted[sorted.length - 1];
    expect(new URL(await player.getAttribute('poster') ?? '', 'https://x').pathname).toBe(chosen.path);
    await context.close();
  });
});
