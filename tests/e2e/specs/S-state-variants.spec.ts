import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { compile } from 'tailwindcss';
import { expect, test, type Page } from '../test';

// The state variants a site's CSS takes from the plugin (resources/css/variants.css, through _fl-sources.css) and the
// in-* variant the look inside a scrolled header uses, in the engine: a page of the spec's own, styled by the plugin's
// Tailwind (package.json's, the version the site's build pins) with the plugin's variants. It reads no fixture data.
// READ-ONLY.

const VARIANTS = readFileSync(fileURLToPath(new URL('../../../resources/css/variants.css', import.meta.url)), 'utf8');
const DIM = 'opacity-100 fl-sibling-hover:opacity-60';
const BAR = 'bg-[rgb(0,0,255)] in-data-fl-scrolled:bg-[rgb(255,0,0)]';

/**
 * @pre none.
 * @post page shows a heading and a list of three items, each dimmed while another is pointed at, and a nav holding a
 *       bar that turns red once the nav is marked scrolled, under the CSS Tailwind writes for their classes.
 */
async function stage(page: Page): Promise<void> {
  const css = (await compile(`@tailwind utilities;\n${VARIANTS}`)).build([...DIM.split(' '), ...BAR.split(' ')]);
  const item = (n: number) => `<li class="${DIM}" style="width:100px;height:100px">${n}</li>`;
  await page.setContent(`<style>${css}</style>
    <section style="padding:40px">
      <h2 id="heading" style="height:40px;margin:0 0 40px">Heading</h2>
      <ul id="list" style="display:flex;gap:40px;list-style:none;margin:0;padding:0">${item(1)}${item(2)}${item(3)}</ul>
    </section>
    <nav id="nav"><div id="bar" class="${BAR}" style="height:20px"></div></nav>`);
}

/** @pre the list is staged. @post Returns each item's computed opacity, in order. */
const opacities = (page: Page): Promise<string[]> => page.locator('#list li').evaluateAll((items) => items.map((item) => getComputedStyle(item).opacity));

test.describe('another item hovered', () => {
  test('dims every item of the list but the one pointed at, and none while the pointer is on the heading, a gap or away', async ({ page }) => {
    await stage(page);
    const first = (await page.locator('#list li').first().boundingBox())!;
    await page.mouse.move(first.x + 50, first.y + 50);
    await expect.poll(() => opacities(page)).toEqual(['1', '0.6', '0.6']);

    // The 40 px gap after the first item: the list is under the pointer, no item is.
    await page.mouse.move(first.x + 120, first.y + 50);
    await expect.poll(() => opacities(page)).toEqual(['1', '1', '1']);
    await page.locator('#heading').hover();
    await expect.poll(() => opacities(page)).toEqual(['1', '1', '1']);
    await page.mouse.move(1, 1);
    await expect.poll(() => opacities(page)).toEqual(['1', '1', '1']);
  });
});

test.describe('another item hovered on a touch screen', () => {
  test.use({ hasTouch: true, isMobile: true });

  test('dims nothing after a tap: the variant, as a hover, needs a device that hovers', async ({ page }) => {
    await stage(page);
    await page.locator('#list li').first().tap();
    await expect.poll(() => opacities(page)).toEqual(['1', '1', '1']);
  });
});

test.describe('the look inside a scrolled header', () => {
  test('applies to an element inside the nav once the runtime marks the nav scrolled, and goes with the mark', async ({ page }) => {
    await stage(page);
    const background = () => page.locator('#bar').evaluate((bar) => getComputedStyle(bar).backgroundColor);
    await expect.poll(background).toBe('rgb(0, 0, 255)');
    await page.locator('#nav').evaluate((nav) => nav.setAttribute('data-fl-scrolled', ''));
    await expect.poll(background).toBe('rgb(255, 0, 0)');
    await page.locator('#nav').evaluate((nav) => nav.removeAttribute('data-fl-scrolled'));
    await expect.poll(background).toBe('rgb(0, 0, 255)');
  });
});
