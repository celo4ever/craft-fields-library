import { expect, test, type Locator, type Page } from '@playwright/test';

// The moving blocks on the E2E fixture site's motion page as a visitor meets them (resources/runtime/HOOKS.md §14,
// docs/specs/A11Y.md, WCAG 2.2.2), in each engine: each strip moves only once the runtime shows its pause control, stops
// while the pointer is over it, stays paused from its control until played again, and stands still, its control
// pressed, when the visitor asks for reduced motion. Read-only. Runs against the E2E fixture site
// (tests/e2e/README.md); its motion page carries Brands › Scroll, Testimonials › Scroll and Testimonials › Vertical, in
// this order (tests/e2e/scripts/seed-fixture-content.php).
const PAGE = '/fixture-motion';

/** The motion page's moving blocks, in page order, and how many tracks move in each. */
const BLOCKS = [['Brands · Scroll', 1], ['Testimonials · Scroll', 2], ['Testimonials · Vertical', 3]] as const;

/**
 * @pre page is open on PAGE.
 * @post Returns the marquee of block index n.
 */
function marquee(page: Page, n: number): Locator {
  return page.locator('[data-fl-marquee]').nth(n);
}

/**
 * @pre strip is a marquee.
 * @post Returns the animation play state of each of its tracks.
 */
async function playStates(strip: Locator): Promise<string[]> {
  return strip.locator('[data-fl-marquee-track]').evaluateAll((tracks) => tracks.map((track) => getComputedStyle(track).animationPlayState));
}

/**
 * @pre page is open on PAGE; strip is one of its marquees, named name.
 * @post The strip is in the viewport and the pointer rests beside it, 8 px below its box where the viewport has room, else
 *       8 px above. A fixed point such as a corner is not enough: once a scroll has passed the strip under it, and the
 *       fixture's header has hidden on that scroll, the strip lies under the pointer and is rightly held.
 */
async function pointerOff(page: Page, strip: Locator, name: string): Promise<void> {
  await strip.scrollIntoViewIfNeeded();
  const box = await strip.boundingBox();
  const height = page.viewportSize()?.height ?? 0;
  const below = box === null ? null : box.y + box.height + 8;
  const above = box === null ? null : box.y - 8;
  const y = below !== null && below < height ? below : above !== null && above >= 0 ? above : null;
  expect(y, `${name}: a point of the viewport beside the strip`).not.toBeNull();
  await page.mouse.move(1, y as number);
}

/**
 * @pre none.
 * @post PAGE is open at a desktop width, its network quiet.
 */
async function open(page: Page): Promise<void> {
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto(PAGE);
  await page.waitForLoadState('networkidle');
}

test.describe('moving blocks (WCAG 2.2.2)', () => {
  test('each strip moves once its pause control shows, named and not pressed', async ({ page }) => {
    await open(page);
    await expect(page.locator('[data-fl-marquee]')).toHaveCount(BLOCKS.length);
    for (const [n, [name, tracks]] of BLOCKS.entries()) {
      const strip = marquee(page, n);
      const control = strip.locator('[data-fl-marquee-control]');
      await expect(control, name).toBeVisible();
      await expect(control, name).toHaveAccessibleName('Pause animation');
      await expect(control, name).toHaveAttribute('aria-pressed', 'false');
      await expect(strip, name).toHaveAttribute('data-fl-marquee', 'playing');
      await pointerOff(page, strip, name);
      expect(await playStates(strip), name).toEqual(Array(tracks).fill('running'));
    }
  });

  test('a strip stops while the pointer is over it, and moves again once it leaves', async ({ page }) => {
    await open(page);
    for (const [n, [name, tracks]] of BLOCKS.entries()) {
      const strip = marquee(page, n);
      // A point inside the block, not a track's centre, which an overflowing track carries out of sight.
      await strip.hover({ position: { x: 40, y: 40 } });
      await expect.poll(() => playStates(strip), { message: name }).toEqual(Array(tracks).fill('paused'));
      await pointerOff(page, strip, name);
      await expect.poll(() => playStates(strip), { message: name }).toEqual(Array(tracks).fill('running'));
    }
  });

  test('its control pauses it for good, by keyboard, until it plays it again', async ({ page }) => {
    await open(page);
    for (const [n, [name, tracks]] of BLOCKS.entries()) {
      const strip = marquee(page, n);
      const control = strip.locator('[data-fl-marquee-control]');
      await control.focus();
      await page.keyboard.press('Enter');
      await expect(control, name).toHaveAttribute('aria-pressed', 'true');
      await expect(strip, name).toHaveAttribute('data-fl-marquee', 'paused');
      await control.blur();
      await pointerOff(page, strip, name);
      expect(await playStates(strip), name).toEqual(Array(tracks).fill('paused'));

      await control.focus();
      await page.keyboard.press('Space');
      await control.blur();
      await expect(control, name).toHaveAttribute('aria-pressed', 'false');
      await expect.poll(() => playStates(strip), { message: name }).toEqual(Array(tracks).fill('running'));
    }
  });

  test('with reduced motion every strip stands still, its control pressed, until the visitor plays it', async ({ page }) => {
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await open(page);
    for (const [n, [name, tracks]] of BLOCKS.entries()) {
      const strip = marquee(page, n);
      await pointerOff(page, strip, name);
      await expect(strip.locator('[data-fl-marquee-control]'), name).toHaveAttribute('aria-pressed', 'true');
      await expect(strip, name).toHaveAttribute('data-fl-marquee', 'paused');
      expect(await playStates(strip), name).toEqual(Array(tracks).fill('paused'));
    }
    const first = marquee(page, 0);
    await first.locator('[data-fl-marquee-control]').click();
    await pointerOff(page, first, BLOCKS[0][0]);
    await expect(first).toHaveAttribute('data-fl-marquee', 'playing');
    await expect.poll(() => playStates(first)).toEqual(['running']);
  });
});
