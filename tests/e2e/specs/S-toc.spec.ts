import { expect, test, type Page } from '@playwright/test';

// The Table of contents (docs/specs/TOC.md, resources/runtime/HOOKS.md §17) on the fixture site's /fixture-toc: a Bar index
// in a Section on Sticky bar, over four anchored Sections and one without an anchor. READ-ONLY.

const ANCHORS = ['overview', 'features', 'pricing', 'questions'];

/**
 * @pre /fixture-toc is open.
 * @post Returns the anchors whose link is marked current.
 */
async function current(page: Page): Promise<string[]> {
  return page.locator('[data-fl-toc] a[aria-current="true"]').evaluateAll((links) => links.map((link) => (link.getAttribute('href') ?? '').slice(1)));
}

for (const width of [1280, 375]) {
  test.describe(`at ${width} px`, () => {
    test.beforeEach(async ({ page }) => {
      await page.setViewportSize({ width, height: 800 });
      await page.goto('/fixture-toc');
    });

    test('lists the anchored Sections in order, each labelled by its title, and not the one without an anchor', async ({ page }) => {
      const links = page.locator('nav[data-fl-toc] ol > li > a[data-fl-toc-link]');

      await expect(page.locator('nav[data-fl-toc]')).toHaveAccessibleName('On this page');
      await expect(links).toHaveCount(4);
      expect(await links.evaluateAll((all) => all.map((link) => link.getAttribute('href')))).toEqual(ANCHORS.map((anchor) => `#${anchor}`));
      await expect(links).toHaveText(['Overview', 'Features', 'Pricing', 'Questions']);
      // The first Section starts close under the bar, so it is the one in view at the top of the page.
      await expect.poll(() => current(page)).toEqual(['overview']);
    });

    test('follows a link: its Section comes to rest just below the bar, never under it, its link marked, and the bar sticks with its Stuck look', async ({ page }) => {
      const bar = page.locator('section[data-fl-sticky]').filter({ has: page.locator('[data-fl-toc]') });
      for (const anchor of ['pricing', 'features', 'questions']) {
        await page.locator(`[data-fl-toc] a[href="#${anchor}"]`).click();
        const section = page.locator(`#${anchor}`);
        // Smooth scroll: wait until the Section stands still.
        let last = Number.NaN;
        await expect
          .poll(async () => {
            const top = (await section.boundingBox())!.y;
            const still = Math.abs(top - last) < 0.5;
            last = top;
            return still;
          }, { timeout: 5000, intervals: [150] })
          .toBe(true);
        const barBottom = (await bar.boundingBox())!.y + (await bar.boundingBox())!.height;
        const top = (await section.boundingBox())!.y;
        expect(top, `${anchor}: not under the bar`).toBeGreaterThanOrEqual(barBottom - 1);
        expect(top - barBottom, `${anchor}: just below it`).toBeLessThan(90);
        await expect.poll(() => current(page)).toEqual([anchor]);
        await expect(bar).toHaveAttribute('data-fl-stuck', '');
      }
    });

    test('marks each Section in turn as the page scrolls, and the first again back at the top', async ({ page }) => {
      for (const anchor of ANCHORS) {
        await page.locator(`#${anchor}`).evaluate((section) => window.scrollTo(0, section.getBoundingClientRect().top + window.scrollY - 150));
        await expect.poll(() => current(page)).toEqual([anchor]);
      }
      await page.evaluate(() => window.scrollTo(0, 0));
      await expect.poll(() => current(page)).toEqual(['overview']);
    });
  });
}
