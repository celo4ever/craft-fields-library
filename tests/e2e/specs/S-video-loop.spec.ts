import { expect, test, type Locator, type Page } from '../test';

// The looping videos on the E2E fixture site's motion page as a visitor meets them (resources/runtime/HOOKS.md §10,
// docs/specs/A11Y.md §7, WCAG 2.2.2), in each engine: a Hero's video and a Section's background video play by
// themselves, muted, each with a pause control the runtime shows, named for what it pauses, which pauses and plays it
// by keyboard; with reduced motion each starts paused, its control pressed; and a loop beyond half a viewport downloads
// nothing until the visitor scrolls near it (docs/specs/PERFORMANCE.md §4). Read-only. Runs against the E2E fixture
// site (tests/e2e/README.md); its motion page carries both, from fixtures/loop.webm
// (tests/e2e/scripts/seed-fixture-content.php).
const PAGE = '/fixture-motion';

/** HTMLMediaElement.NETWORK_EMPTY: the element has chosen no source and fetched nothing. */
const HTMLMediaElement_NETWORK_EMPTY = 0;

/** The motion page's loops, in page order: a Hero's video, then a Section's background. */
const LOOPS = ['Hero video', 'Section background'] as const;

/** Each loop's pause control's name: a background's says so, so a block with both tells them apart (WCAG 2.4.6). */
const CONTROL_NAMES: Record<(typeof LOOPS)[number], string> = {
  'Hero video': 'Pause video',
  'Section background': 'Pause background video',
};

/**
 * @pre page is open on PAGE.
 * @post Returns the loop of index n.
 */
function loop(page: Page, n: number): Locator {
  return page.locator('video[data-fl-video="loop"]').nth(n);
}

/**
 * @pre video is a loop.
 * @post Returns its pause control, the one whose aria-controls names it.
 */
async function controlOf(page: Page, video: Locator): Promise<Locator> {
  return page.locator(`[data-fl-video-pause][aria-controls="${await video.getAttribute('id')}"]`);
}

/**
 * @pre video is a loop.
 * @post Returns whether it is playing: not paused, and its time moved over 400 ms.
 */
async function playing(video: Locator): Promise<boolean> {
  return video.evaluate(async (el: HTMLVideoElement) => {
    const t = el.currentTime;
    await new Promise((resolve) => setTimeout(resolve, 400));
    return !el.paused && el.currentTime !== t;
  });
}

/**
 * @pre none.
 * @post PAGE is open, its network quiet.
 */
async function open(page: Page): Promise<void> {
  await page.goto(PAGE);
  await page.waitForLoadState('networkidle');
}

test.describe('looping videos (WCAG 2.2.2)', () => {
  test('each loop plays by itself, muted, its pause control shown, named and not pressed', async ({ page }) => {
    await open(page);
    await expect(page.locator('video[data-fl-video="loop"]')).toHaveCount(LOOPS.length);
    for (const [n, name] of LOOPS.entries()) {
      const video = loop(page, n);
      const control = await controlOf(page, video);
      // In view, as a visitor sees it: Chrome holds a muted loop paused while it is offscreen.
      await video.scrollIntoViewIfNeeded();
      await expect(control, name).toBeVisible();
      await expect(control, name).toHaveAccessibleName(CONTROL_NAMES[name]);
      await expect(control, name).toHaveAttribute('aria-pressed', 'false');
      expect(await video.evaluate((el: HTMLVideoElement) => el.muted), name).toBe(true);
      await expect.poll(() => playing(video), { message: name }).toBe(true);
    }
  });

  test('its control pauses it and plays it again, by keyboard', async ({ page }) => {
    await open(page);
    for (const [n, name] of LOOPS.entries()) {
      const video = loop(page, n);
      const control = await controlOf(page, video);
      await control.focus();
      await page.keyboard.press('Enter');
      await expect(control, name).toHaveAttribute('aria-pressed', 'true');
      expect(await video.evaluate((el: HTMLVideoElement) => el.paused), name).toBe(true);

      await page.keyboard.press('Space');
      await expect(control, name).toHaveAttribute('aria-pressed', 'false');
      await expect.poll(() => playing(video), { message: name }).toBe(true);
    }
  });

  test('a loop beyond half a viewport downloads nothing until the visitor scrolls near it, then plays', async ({ page }) => {
    // Short enough that the page's loops sit beyond the runtime's reach, half a viewport below it.
    await page.setViewportSize({ width: 1280, height: 400 });
    await open(page);
    const beyond: number[] = [];
    for (const n of LOOPS.keys()) {
      if (await loop(page, n).evaluate((el) => el.getBoundingClientRect().top > innerHeight * 1.5)) {
        beyond.push(n);
      }
    }
    expect(beyond.length, 'a loop beyond the runtime\'s reach').toBeGreaterThan(0);
    // Every one first: scrolling to one may bring the next within reach. A media element with no source is
    // NETWORK_EMPTY: it has fetched nothing, in every engine (Firefox and WebKit report no media request to Playwright).
    for (const n of beyond) {
      expect(await loop(page, n).evaluate((el: HTMLVideoElement) => [el.hasAttribute('src'), el.networkState]), LOOPS[n]).toEqual([false, HTMLMediaElement_NETWORK_EMPTY]);
    }
    for (const n of beyond) {
      const video = loop(page, n);
      await video.scrollIntoViewIfNeeded();
      await expect(video, LOOPS[n]).toHaveAttribute('src', /./);
      await expect.poll(() => playing(video), { message: LOOPS[n] }).toBe(true);
    }
  });

  test('with reduced motion each loop starts paused, its control pressed, until the visitor plays it', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(page);
    for (const [n, name] of LOOPS.entries()) {
      const video = loop(page, n);
      await expect(await controlOf(page, video), name).toHaveAttribute('aria-pressed', 'true');
      expect(await video.evaluate((el: HTMLVideoElement) => el.paused), name).toBe(true);
    }
    const first = loop(page, 0);
    // As a visitor meets it: scrolled to, it shows its still (its poster, else its first frame), its box at its size.
    await first.scrollIntoViewIfNeeded();
    await expect.poll(() => first.evaluate((el: HTMLVideoElement) => el.hasAttribute('poster') || el.readyState >= HTMLMediaElement.HAVE_METADATA)).toBe(true);
    await (await controlOf(page, first)).click();
    await expect.poll(() => playing(first)).toBe(true);
  });
});
