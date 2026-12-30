import { expect, test } from '../test';

// A sticky element's stuck mark and the header's offset (docs/specs/STICKY.md, resources/runtime/HOOKS.md §1.1, §15) on
// the fixture site's /fixture-kit, whose nav is the library's Links Left, sticky at the top. READ-ONLY.

test.describe('a sticky element on the page', () => {
  test('the sticky nav is marked stuck once the page scrolls, not at the top, and gives the page its offset', async ({ page }) => {
    await page.goto('/fixture-kit');
    const nav = page.locator('[data-fl-nav][data-fl-sticky]').first();
    await expect(nav).toBeVisible();
    await expect(nav).not.toHaveAttribute('data-fl-stuck');

    const offset = await page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--fl-header-offset').trim());
    const height = await nav.evaluate((el) => Math.ceil(el.getBoundingClientRect().height));
    expect(offset).toBe(`${height}px`);

    // Scrolling down: it sticks, and hides (Links Left's Hide on scroll), so the offset below it drops to none.
    await page.mouse.wheel(0, 600);
    await expect(nav).toHaveAttribute('data-fl-stuck', '');
    await expect(nav).toHaveAttribute('data-fl-scroll-hidden', '');
    const headerOffset = () => page.evaluate(() => getComputedStyle(document.documentElement).getPropertyValue('--fl-header-offset').trim());
    await expect.poll(headerOffset).toBe('');

    // Scrolling up: it shows again, still stuck, and the offset follows its height again (its Scrolled look's, which its
    // transition reaches a moment later).
    await page.mouse.wheel(0, -100);
    await expect(nav).not.toHaveAttribute('data-fl-scroll-hidden');
    await expect(nav).toHaveAttribute('data-fl-stuck', '');
    const both = async () => `${(await headerOffset()) || 'none'} ${await nav.evaluate((el) => Math.ceil(el.getBoundingClientRect().height))}px`;
    await expect.poll(both).toMatch(/^(\d+px) \1$/);

    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(nav).not.toHaveAttribute('data-fl-stuck');
  });

  test('an element that is never sticky takes no hook', async ({ page }) => {
    await page.goto('/fixture-kit');
    await expect(page.locator('[data-fl-sticky]')).toHaveCount(1);
  });
});

test.describe('the editor\'s Stuck tab', () => {
  // Nav › Links Left, sticky at the top, its CTA inside it; Hero › Split, which sticks nowhere.
  const LINKS_LEFT = '/admin/fields-library/presets/nav/66f46f17-7ee5-48b8-9012-27d78ac53af3';
  const HERO_SPLIT = '/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7';

  test('is offered on a sticky element and inside it, and previews its look, and nowhere that sticks nowhere', async ({ page }) => {
    await page.goto(LINKS_LEFT);
    await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
    await page.locator('[data-fl-panel-depth] [data-depth="advanced"]').click();
    const frame = page.frameLocator('iframe[data-fl-frame]');
    const nav = frame.locator('[data-fl-node="nav"]');
    const stuck = page.locator('#fl-ed-panel .fl-panel__state[data-state="stuck"]');

    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="nav"]').click();
    await stuck.click();
    await expect(nav).toHaveAttribute('data-fl-stuck', '');
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="base"]').click();
    await expect(nav).not.toHaveAttribute('data-fl-stuck');

    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="cta"]').click();
    await expect(stuck).toBeVisible();

    await page.goto(HERO_SPLIT);
    await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
    await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="section"]').click();
    await expect(page.locator('#fl-ed-panel .fl-panel__state[data-state="hover"]')).toBeVisible();
    await expect(stuck).toHaveCount(0);
  });
});
