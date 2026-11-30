import { expect, test, type Locator, type Page } from '@playwright/test';

// Popups (docs/specs/POPUPS.md, resources/runtime/HOOKS.md §18) on the fixture site: /fixture-popup's Centered popup and
// the site-wide one its links open, and one page per automatic trigger (a delay once per session, a scroll depth, the
// exit edge). READ-ONLY.

/**
 * @pre the popup is on the page.
 * @post Resolves once it is open as a modal, marked open on its layer and its panel.
 */
async function expectOpen(popup: Locator): Promise<void> {
  await expect(popup).toHaveAttribute('open', '');
  await expect(popup).toHaveAttribute('data-fl-open', '');
  await expect(popup.locator(':scope > div')).toHaveAttribute('data-fl-open', '');
  expect(await popup.evaluate((dialog) => dialog.matches(':modal'))).toBe(true);
}

/**
 * @pre the popup is on the page.
 * @post Resolves once it is closed and no longer shown, its marks off.
 */
async function expectClosed(popup: Locator): Promise<void> {
  await expect(popup).not.toHaveAttribute('open', '');
  await expect(popup).not.toHaveAttribute('data-fl-open', '');
  await expect(popup).toBeHidden();
}

/**
 * @pre page is open.
 * @post Returns the root element's computed overflow.
 */
async function pageOverflow(page: Page): Promise<string> {
  return page.evaluate(() => getComputedStyle(document.documentElement).overflow);
}

for (const width of [1280, 375]) {
  test.describe(`at ${width} px`, () => {
    test.beforeEach(async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
    });

    test('a link opens it as a modal, focus on Close and the page kept still; Escape closes it, the focus back on the link', async ({ page }) => {
      await page.goto('/fixture-popup');
      const popup = page.locator('dialog#newsletter');
      await expectClosed(popup);
      expect(await popup.getAttribute('aria-label')).toBe('Join the newsletter');

      const link = page.locator('a[href="#newsletter"]');
      await link.click();
      await expectOpen(popup);
      await expect(popup.locator('button[data-fl-popup-close]')).toBeFocused();
      expect(await pageOverflow(page)).toBe('hidden');
      expect(page.url()).not.toContain('#newsletter');

      await page.keyboard.press('Escape');
      await expectClosed(popup);
      await expect(link).toBeFocused();
      expect(await pageOverflow(page)).not.toBe('hidden');
    });

    test('its Close button and a click on its layer outside the panel close it', async ({ page }) => {
      await page.goto('/fixture-popup');
      const popup = page.locator('dialog#newsletter');

      await page.locator('a[href="#newsletter"]').click();
      await expectOpen(popup);
      await popup.locator('button[data-fl-popup-close]').click();
      await expectClosed(popup);

      await page.locator('a[href="#newsletter"]').click();
      await expectOpen(popup);
      await page.mouse.click(5, 5);
      await expectClosed(popup);
    });

    test('the page\'s address opens it on load', async ({ page }) => {
      await page.goto('/fixture-popup#newsletter');
      await expectOpen(page.locator('dialog#newsletter'));
    });

    test('a link opens the site-wide popup, which every page holds', async ({ page }) => {
      await page.goto('/fixture-popup');
      const popup = page.locator('dialog#site-offer');
      await page.locator('a[href="#site-offer"]').click();
      await expectOpen(popup);
      await expect(popup.locator('h2')).toHaveText('A site-wide offer');

      await page.goto('/fixture-toc');
      await expect(page.locator('dialog#site-offer')).toHaveCount(1);
    });
  });
}

test('a delay opens it once per session', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/fixture-popup-delay');
  const popup = page.locator('dialog#details');
  await page.waitForTimeout(1500);
  await expectClosed(popup);
  await expect(popup).toHaveAttribute('open', '', { timeout: 4000 });
  await expectOpen(popup);
  await page.keyboard.press('Escape');

  await page.reload();
  await page.waitForTimeout(4500);
  await expectClosed(page.locator('dialog#details'));
});

test('a scroll depth opens it once half the page has scrolled by', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/fixture-popup-scroll');
  const popup = page.locator('dialog#deep');
  await page.evaluate(() => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * 0.3));
  await page.waitForTimeout(300);
  await expectClosed(popup);
  await page.evaluate(() => window.scrollTo(0, (document.documentElement.scrollHeight - innerHeight) * 0.6));
  await expectOpen(popup);
});

test('the pointer leaving the page by its top edge opens it', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/fixture-popup-exit');
  const popup = page.locator('dialog#leaving');
  await page.mouse.move(640, 300);
  await expectClosed(popup);
  // A browser driven by a test cannot move the pointer out of its window: this is the event that leaving dispatches.
  await page.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { clientY: 0, relatedTarget: null, bubbles: true })));
  await expectOpen(popup);
});
