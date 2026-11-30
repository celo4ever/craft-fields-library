import { expect, test } from '@playwright/test';

// Agent C (preview), read-only: the editor's frame with classic scrollbars. Headless Chromium hides scrollbars,
// while a Mac set to show them always takes their width off the page, so these tests launch it showing them.
const HERO_SPLIT = '/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7';

test.use({ launchOptions: { ignoreDefaultArgs: ['--hide-scrollbars'] } });

test('keeps the frame free of a scrollbar while its content outgrows it, so the component keeps its width', async ({ page }) => {
  await page.goto(HERO_SPLIT);
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
  await page.locator('iframe[data-fl-frame]').evaluate((element: HTMLIFrameElement) => { element.style.height = '200px'; });
  const frame = await page.frameLocator('iframe[data-fl-frame]').locator('html').evaluate(async (root) => {
    await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    return { overflows: root.scrollHeight > window.innerHeight, gutter: window.innerWidth - root.clientWidth };
  });

  expect(frame).toEqual({ overflows: true, gutter: 0 });
});
