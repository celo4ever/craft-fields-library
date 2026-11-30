import { expect, test, type Locator, type Page } from '@playwright/test';

// The library's Tabs on the E2E fixture site's kit page as a visitor uses them (docs/specs/TABS.md,
// resources/runtime/HOOKS.md §9), in each engine: the WAI-ARIA tabs pattern where the tab list renders and the
// accordion pattern where only the headers do, the keys of each, the list's orientation, a width change that keeps
// the open tab, and the panel's fade only when the visitor allows motion. Read-only. Runs against the E2E fixture
// site (tests/e2e/README.md); its kit page carries one Tabs block per shipped preset, in this order
// (tests/e2e/scripts/seed-fixture-content.php).
const PAGE = '/fixture-kit';

/** The fixture kit page's Tabs blocks, in page order: one per shipped preset. */
const PRESETS = ['underline', 'pills', 'side', 'accordion'] as const;

/**
 * @pre page shows the fixture kit page.
 * @post Returns the tab group of the block of preset handle.
 */
function group(page: Page, handle: (typeof PRESETS)[number]): Locator {
  return page.locator('[data-fl-tabs]').nth(PRESETS.indexOf(handle));
}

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
 * @pre tabs is a group in tabs mode.
 * @post Fails unless key's tab alone is selected and in the tab sequence, and key's panel alone shows, labelled by
 *       its tab.
 */
async function expectTab(tabs: Locator, key: string): Promise<void> {
  for (const tab of await tabs.locator('[role="tab"]').all()) {
    const on = (await tab.getAttribute('data-fl-tab')) === key;
    await expect(tab).toHaveAttribute('aria-selected', on ? 'true' : 'false');
    await expect(tab).toHaveAttribute('tabindex', on ? '0' : '-1');
  }
  const panel = tabs.locator(`[data-fl-tab-panel="${key}"]`);
  await expect(panel).toBeVisible();
  await expect(panel).toHaveAttribute('role', 'tabpanel');
  await expect(panel).toHaveAttribute('aria-labelledby', (await tabs.locator(`[data-fl-tab="${key}"]`).getAttribute('id')) ?? '');
  await expect(tabs.locator('[data-fl-tab-panel]:visible')).toHaveCount(1);
}

test.describe('the library Tabs on the site', () => {
  for (const width of [1280, 375]) {
    test(`at ${width} px, every tab group follows the WAI-ARIA tabs pattern by pointer and keyboard`, async ({ page }) => {
      await open(page, width);
      for (const handle of PRESETS) {
        if (handle === 'accordion' && width < 768) {
          continue;
        }
        const tabs = group(page, handle);
        await tabs.scrollIntoViewIfNeeded();
        await expect(tabs.locator('[role="tablist"]')).toBeVisible();
        await expectTab(tabs, '1');
        await tabs.locator('[data-fl-tab="2"]').click();
        await expectTab(tabs, '2');
        await page.keyboard.press('ArrowRight');
        await expect(tabs.locator('[data-fl-tab="3"]')).toBeFocused();
        await expectTab(tabs, '3');
        await page.keyboard.press('Home');
        await expectTab(tabs, '1');
        await page.keyboard.press('End');
        await expectTab(tabs, '3');
        await page.keyboard.press('ArrowRight');
        await expectTab(tabs, '1');
        const vertical = handle === 'side' && width >= 768;
        if (vertical) {
          await expect(tabs.locator('[role="tablist"]')).toHaveAttribute('aria-orientation', 'vertical');
        } else {
          await expect(tabs.locator('[role="tablist"]')).not.toHaveAttribute('aria-orientation', /.+/);
        }
      }
    });
  }

  test('at 375 px, Accordion on phones follows the WAI-ARIA accordion pattern', async ({ page }) => {
    await open(page, 375);
    const tabs = group(page, 'accordion');
    await tabs.scrollIntoViewIfNeeded();
    await expect(tabs.locator('[role="tablist"]')).toBeHidden();
    const headers = tabs.locator('[data-fl-tab-header]');
    await expect(headers).toHaveCount(3);
    await expect(headers.nth(0)).toHaveAttribute('aria-expanded', 'true');
    await expect(headers.nth(0)).toHaveAttribute('aria-disabled', 'true');
    await headers.nth(1).focus();
    await page.keyboard.press('Enter');
    for (const [n, header] of (await headers.all()).entries()) {
      await expect(header).toHaveAttribute('aria-expanded', n === 1 ? 'true' : 'false');
    }
    await expect(headers.nth(0)).not.toHaveAttribute('aria-disabled', /.+/);
    const panel = tabs.locator('[data-fl-tab-panel="2"]');
    await expect(panel).toBeVisible();
    await expect(panel).toHaveAttribute('role', 'region');
    await expect(panel).toHaveAttribute('aria-labelledby', (await headers.nth(1).getAttribute('id')) ?? '');
    await expect(panel).not.toHaveAttribute('tabindex', /.+/);
    await expect(tabs.locator('[data-fl-tab-panel]:visible')).toHaveCount(1);
    await expect(headers.nth(1)).toBeFocused();
    await page.keyboard.press('ArrowDown');
    await expect(headers.nth(1)).toBeFocused();
  });

  test('a width change between tabs and accordion keeps the open tab', async ({ page }) => {
    await open(page, 1280);
    const tabs = group(page, 'accordion');
    await tabs.scrollIntoViewIfNeeded();
    await tabs.locator('[data-fl-tab="3"]').click();
    await expectTab(tabs, '3');
    await page.setViewportSize({ width: 375, height: 900 });
    await expect(tabs.locator('[data-fl-tab-header="3"]')).toHaveAttribute('aria-expanded', 'true');
    await expect(tabs.locator('[data-fl-tab-panel="3"]')).toHaveAttribute('role', 'region');
    await tabs.locator('[data-fl-tab-header="1"]').click();
    await page.setViewportSize({ width: 1280, height: 900 });
    await expect(tabs.locator('[data-fl-tab-panel="1"]')).toHaveAttribute('role', 'tabpanel');
    await expectTab(tabs, '1');
  });

  for (const reducedMotion of ['reduce', 'no-preference'] as const) {
    test(`a panel ${reducedMotion === 'reduce' ? 'shows at once when the visitor asks for reduced motion' : 'fades in when the visitor allows motion'}`, async ({ page }) => {
      await page.emulateMedia({ reducedMotion });
      await open(page, 1280);
      const tabs = group(page, 'underline');
      await tabs.scrollIntoViewIfNeeded();
      // Read two frames after the click, as the visitor sees it: an engine may start the transition at the next frame.
      const opacity = await tabs.evaluate(async (root) => {
        (root.querySelector('[data-fl-tab="2"]') as HTMLElement).click();
        await new Promise((done) => requestAnimationFrame(() => requestAnimationFrame(done)));
        return Number(getComputedStyle(root.querySelector('[data-fl-tab-panel="2"]') as Element).opacity);
      });
      if (reducedMotion === 'reduce') {
        expect(opacity).toBe(1);
      } else {
        expect(opacity).toBeLessThan(1);
        await expect.poll(() => tabs.locator('[data-fl-tab-panel="2"]').evaluate((panel) => Number(getComputedStyle(panel).opacity))).toBe(1);
      }
    });
  }
});
