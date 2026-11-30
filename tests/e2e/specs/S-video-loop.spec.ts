import { expect, test, type Locator, type Page } from '@playwright/test';

// The looping videos on the E2E fixture site's motion page as a visitor meets them (resources/runtime/HOOKS.md §10,
// docs/specs/A11Y.md §7, WCAG 2.2.2), in each engine: a Hero's video and a Section's background video play by themselves,
// muted, each with a pause control the runtime shows, which pauses and plays it by keyboard; with reduced motion each
// starts paused, its control pressed. Read-only. Runs against the E2E fixture site (tests/e2e/README.md); its motion
// page carries both, from fixtures/loop.webm (tests/e2e/scripts/seed-fixture-content.php).
const PAGE = '/fixture-motion';

/** The motion page's loops, in page order: a Hero's video, then a Section's background. */
const LOOPS = ['Hero video', 'Section background'] as const;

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
      await expect(control, name).toHaveAccessibleName('Pause video');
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

  test('with reduced motion each loop starts paused, its control pressed, until the visitor plays it', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(page);
    for (const [n, name] of LOOPS.entries()) {
      const video = loop(page, n);
      await expect(await controlOf(page, video), name).toHaveAttribute('aria-pressed', 'true');
      expect(await video.evaluate((el: HTMLVideoElement) => el.paused), name).toBe(true);
    }
    const first = loop(page, 0);
    await (await controlOf(page, first)).click();
    await expect.poll(() => playing(first)).toBe(true);
  });
});
