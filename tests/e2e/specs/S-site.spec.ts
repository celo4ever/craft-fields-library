import { expect, test, type Page } from '../test';
import { watchConsole } from '../console-errors';

// The site's pages as a visitor's browser lays them out and runs them, in each engine (Chromium daily, WebKit in the
// release gate, engines.json): no sideways scroll, no script error, every section drawn, and the
// runtime's menu, FAQ, carousel and tabs working. Pixel fidelity per engine is Verify's (bin/figma-bench --engine).
// Read-only. Runs against the E2E fixture site (tests/e2e/README.md): its kit page carries the menu/carousel/tabs
// content this spec needs (tests/e2e/scripts/seed-fixture-content.php); no FAQ, so that check never opens here.
const PAGES = ['/fixture-kit'];

const WIDTHS = [375, 800, 1280];

test.use({ actionTimeout: 5_000 });

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded and its network is quiet.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

for (const path of PAGES) {
  for (const width of WIDTHS) {
    test(`${path} at ${width} px lays out with no sideways scroll or script error, and its runtime works`, async ({ page, browserName }) => {
      const errors = watchConsole(page);
      await page.setViewportSize({ width, height: 900 });
      await page.goto(path);
      await settle(page);

      const layout = await page.evaluate(() => ({
        sideways: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        empty: [...document.querySelectorAll('main > *')].filter((section) => section.getBoundingClientRect().height === 0).map((section) => section.outerHTML.slice(0, 80)),
      }));
      expect(layout.sideways, 'the page scrolls sideways').toBeLessThanOrEqual(0);
      expect(layout.empty, 'a section draws nothing').toEqual([]);

      const toggle = page.locator('button[data-fl-toggle][aria-controls$="-menu"]').first();
      if (await toggle.isVisible()) {
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(page.locator(`#${await toggle.getAttribute('aria-controls')}`)).toBeVisible();
        await toggle.click();
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        // Escape closes it as a disclosure does, the focus back on its button (WAI-ARIA), for the keyboard user it is for:
        // opened from its focused button by Enter, as WebKit gives a clicked button no focus.
        await toggle.focus();
        await page.keyboard.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await page.keyboard.press('Escape');
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(toggle).toBeFocused();
        // The keyboard leaving it closes it, so the focus never goes on to the page under the open menu: Tab from its
        // button reaches its first item (the bar, then the menu), Shift+Tab back to its button keeps it open, and Tab
        // from its last item closes it. WebKit tabs to a link only with Alt, as in H-focus.
        const menu = page.locator(`#${await toggle.getAttribute('aria-controls')}`);
        const items = menu.locator('a:visible, button:visible');
        const tab = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
        await page.keyboard.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(items, "the fixture's phone menu has no items (seed: fl_global_nav.fl_nav)").not.toHaveCount(0);
        await page.keyboard.press(tab);
        await expect(items.first()).toBeFocused();
        await page.keyboard.press(`Shift+${tab}`);
        await expect(toggle).toBeFocused();
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await items.last().focus();
        await page.keyboard.press(tab);
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(menu.locator(':focus')).toHaveCount(0);
      }

      const faq = page.locator('[data-fl-faq-toggle]').first();
      if ((await faq.count()) > 0) {
        await faq.scrollIntoViewIfNeeded();
        await faq.click();
        await expect(faq).toHaveAttribute('aria-expanded', 'true');
        await expect(page.locator(`#${await faq.getAttribute('aria-controls')}`)).toBeVisible();
      }

      const carousel = page.locator('[data-fl-carousel]:has([data-fl-carousel-control="next"])').first();
      const next = carousel.locator('[data-fl-carousel-control="next"]');
      if ((await carousel.count()) > 0 && (await next.isVisible())) {
        // Where the library has moved the track, to the pixel (its glide settles by fractions of one).
        const selected = () => carousel.locator('[data-fl-carousel-track]').evaluate((track) => Math.round(new DOMMatrix(getComputedStyle(track).transform).m41));
        const before = await selected();
        await next.scrollIntoViewIfNeeded();
        await next.click();
        await expect.poll(selected).not.toBe(before);
      }

      for (const group of await page.locator('[data-fl-tabs]').all()) {
        const tab = group.locator('[data-fl-tab="2"]:visible, [data-fl-tab-header="2"]:visible').first();
        if ((await tab.count()) === 0) {
          continue;
        }
        await tab.scrollIntoViewIfNeeded();
        await tab.hover();
        await tab.click();
        await expect(group.locator('[data-fl-tab-panel="2"]').first()).toBeVisible();
      }

      expect(errors, 'the page logged errors').toEqual([]);
    });
  }
}

// A link from the phone menu to a Section, written with the page's address as a site-wide header writes it (/path#x),
// closes the menu and stops below the closed bar (HOOKS.md §1.3), under either motion setting. The kit's menu drops over
// the page (Links Left's, absolute), which leaves the bar's height alone. So the page lays it out inside the bar, as a
// menu inside a pill is, with a fade that keeps it laid out until the fade ends: the jump waits for both. DOM only.
for (const motion of ['no-preference', 'reduce'] as const) {
  test(`a link from the phone menu to a Section of the page closes it and stops below the closed bar (${motion} motion)`, async ({ page }) => {
    const errors = watchConsole(page);
    await page.emulateMedia({ reducedMotion: motion });
    await page.setViewportSize({ width: 375, height: 900 });
    await page.goto(PAGES[0]);
    await settle(page);
    const nav = page.locator('[data-fl-nav]').first();
    const toggle = nav.locator('button[data-fl-toggle][aria-controls$="-menu"]').first();
    await expect(toggle).toBeVisible();
    const menuId = (await toggle.getAttribute('aria-controls')) ?? '';
    const section = await page.evaluate((id) => {
      const menu = document.getElementById(id);
      const target = [...document.querySelectorAll('main > *')].find((el) => {
        const top = el.getBoundingClientRect().top + window.scrollY;
        return top > 1000 && document.documentElement.scrollHeight - top > window.innerHeight;
      });
      if (menu === null || target === undefined) {
        return null;
      }
      target.id ||= 'fl-e2e-menu-anchor';
      const style = document.createElement('style');
      const sel = `#${CSS.escape(id)}`;
      style.textContent = `${sel} { position: static; }`
        + ` @media (prefers-reduced-motion: no-preference) { ${sel} { transition: opacity 300ms, display 300ms allow-discrete; } ${sel}:not([data-fl-open]) { opacity: 0; } }`;
      document.head.append(style);
      const link = document.createElement('a');
      link.className = 'fl-e2e-menu-anchor';
      link.setAttribute('href', `${location.pathname}#${target.id}`);
      link.textContent = 'To the Section';
      menu.append(link);
      return target.id;
    }, menuId);
    expect(section, 'the kit page has a Section to scroll to, with the page going on a screen below it').not.toBeNull();
    // The bar's height as the runtime pads the page's scroll by it (nav.js wholePixels).
    const height = () => nav.evaluate((el) => Math.ceil(el.getBoundingClientRect().height - 0.01));
    const padding = () => page.evaluate(() => getComputedStyle(document.documentElement).scrollPaddingTop);
    const closed = await height();

    await toggle.click();
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    const open = await height();
    expect(open, 'the open menu makes the bar taller').toBeGreaterThan(closed);
    await expect.poll(padding).toBe(`${open}px`);
    await page.locator(`#${menuId} a.fl-e2e-menu-anchor`).click();

    await expect(toggle).toHaveAttribute('aria-expanded', 'false');
    // Its top meets the closed bar, which its Scrolled look may make shorter as the page moves: between the bar's height
    // now and before, never the open menu's.
    const top = () => page.evaluate((id) => document.getElementById(id)!.getBoundingClientRect().top, section ?? '');
    await expect.poll(async () => {
      const [at, bar] = [await top(), await height()];
      return at >= Math.min(bar, closed) - 1 && at <= Math.max(bar, closed) + 1 ? 'below the closed bar' : `at ${at} px, the bar ${bar} px, closed ${closed} px`;
    }, { timeout: 5_000 }).toBe('below the closed bar');
    expect(new URL(page.url()).hash).toBe(`#${section}`);
    expect(errors, 'the page logged errors').toEqual([]);
  });
}
