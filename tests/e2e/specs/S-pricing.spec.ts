import { expect, test, type Locator, type Page } from '@playwright/test';

// The library's Pricing on the E2E fixture site's kit page as a visitor uses it (docs/specs/PRICING.md,
// resources/runtime/HOOKS.md §13), in each engine: the billing switch by pointer and keyboard, its pressed state, the
// prices it swaps and the plan it leaves, and the comparison table's headers and its sideways scroll on a phone.
// Read-only. Runs against the E2E fixture site (tests/e2e/README.md); its kit page carries a «Monthly and yearly»
// block and a «Comparison» block, in this order, with the same three plans (tests/e2e/scripts/seed-fixture-content.php).
const PAGE = '/fixture-kit';

/**
 * @pre page is at width.
 * @post PAGE is open, its fonts loaded and its network quiet.
 */
async function open(page: Page, width: number): Promise<void> {
  await page.setViewportSize({ width, height: 900 });
  await page.goto(PAGE);
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/**
 * @pre block is a pricing block.
 * @post Returns the text of every price row the visitor sees, in page order.
 */
async function shownPrices(block: Locator): Promise<string[]> {
  return (await block.locator('h3 ~ div:visible').filter({ hasText: /\$|Custom/ }).allInnerTexts()).map((text) => text.replace(/\s+/g, ' ').trim());
}

/**
 * @pre switchGroup is a billing switch.
 * @post Fails unless the button of period alone is pressed.
 */
async function expectPressed(switchGroup: Locator, period: 'monthly' | 'yearly'): Promise<void> {
  for (const name of ['monthly', 'yearly']) {
    await expect(switchGroup.locator(`[data-fl-pricing-period="${name}"]`)).toHaveAttribute('aria-pressed', name === period ? 'true' : 'false');
  }
}

test.describe('the library Pricing on the site', () => {
  for (const width of [1280, 375]) {
    test(`at ${width} px, the billing switch swaps the prices by pointer and keyboard and keeps a plan with one price`, async ({ page, browserName }) => {
      await open(page, width);
      const block = page.locator('[data-fl-pricing]');
      await expect(block).toHaveCount(1);
      const control = block.getByRole('group', { name: 'Billing period' });
      await control.scrollIntoViewIfNeeded();
      await expect(control).toBeVisible();
      await expectPressed(control, 'monthly');
      expect(await shownPrices(block)).toEqual(['$9 /month', '$29 /month', 'Custom']);

      await control.getByRole('button', { name: 'Yearly' }).click();
      await expectPressed(control, 'yearly');
      expect(await shownPrices(block)).toEqual(['$90 /year', '$290 /year', 'Custom']);

      await control.getByRole('button', { name: 'Monthly' }).focus();
      await page.keyboard.press('Enter');
      await expectPressed(control, 'monthly');
      await expect(control.getByRole('button', { name: 'Monthly' })).toBeFocused();
      // WebKit's Tab reaches text fields only, as Safari does with macOS «Keyboard navigation» off: the order is measured
      // in Chromium and Firefox, and WebKit presses the button it focuses.
      if (browserName === 'webkit') {
        await control.getByRole('button', { name: 'Yearly' }).focus();
      } else {
        await page.keyboard.press('Tab');
      }
      await expect(control.getByRole('button', { name: 'Yearly' })).toBeFocused();
      await page.keyboard.press('Space');
      await expectPressed(control, 'yearly');
      expect(await shownPrices(block)).toEqual(['$90 /year', '$290 /year', 'Custom']);
    });
  }

  test('the comparison table names each cell by its plan and its feature', async ({ page }) => {
    await open(page, 1280);
    const table = page.getByRole('region', { name: 'Comparison' }).getByRole('table', { name: 'Comparison' });
    await table.scrollIntoViewIfNeeded();
    await expect(table.getByRole('columnheader')).toHaveText(['Solo', 'Most popular Team', 'Agency']);
    await expect(table.getByRole('rowheader', { name: 'Figma imports' })).toBeVisible();
    const row = table.getByRole('row').filter({ has: page.getByRole('rowheader', { name: 'Figma imports' }) });
    await expect(row.getByRole('cell')).toHaveText(['Not included', 'Included', 'Included']);
    await expect(table.locator('th[scope="rowgroup"]')).toHaveText(['Basics', 'Imports', 'Support']);
  });

  test('at 375 px, the comparison table scrolls sideways in its area, and the page does not', async ({ page, browserName }) => {
    await open(page, 375);
    const area = page.getByRole('region', { name: 'Comparison' });
    await area.scrollIntoViewIfNeeded();
    const sizes = await area.evaluate((el) => ({ scroll: el.scrollWidth, client: el.clientWidth, page: document.documentElement.scrollWidth, viewport: window.innerWidth }));
    expect(sizes.scroll).toBeGreaterThan(sizes.client);
    expect(sizes.page).toBeLessThanOrEqual(sizes.viewport);
    await area.focus();
    await expect(area).toBeFocused();
    // Playwright's WebKit scrolls no focused element with the arrow keys: the keys are measured in Chromium and Firefox.
    if (browserName !== 'webkit') {
      await page.keyboard.press('ArrowRight');
      await expect.poll(() => area.evaluate((el) => el.scrollLeft)).toBeGreaterThan(0);
    }
  });
});
