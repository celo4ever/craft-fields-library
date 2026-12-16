import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Locator, type Page } from '../test';

// A carousel's controls by pointer, on every shipped preset of both carousels, at a phone's and a desktop's width: each
// control a visitor sees takes a click or a tap at its centre (Playwright clicks there only once nothing else is what
// the pointer would hit), the rotation control stopping and starting the rotation, the next arrow moving the track and
// a dot making its slide the current one; and the row of dots, which spans the carousel's width above its slides and
// its rotation control, catches no click outside its dots. The presets are the files of the plugin the fixture site
// runs, rendered by the CP's preview from a POST (the editor's own render, which writes nothing). READ-ONLY.

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(plugin, '../..');
const COMPONENTS = resolve(siteRoot, 'plugins/fields-library/src/components');
const CAROUSELS = ['carousel', 'hero-carousel'];
const RENDER = '/fl-carousel-controls/';
const WIDTHS = [390, 1280];

test.use({ actionTimeout: 5_000 });

type Shipped = { component: string; handle: string; uid: string; variant: string; settings: unknown };

/**
 * @pre the fixture site's plugin is at plugins/fields-library.
 * @post Returns every preset that plugin ships for the two carousels, from src/components/<component>/presets/*.json.
 */
function shipped(): Shipped[] {
  return CAROUSELS.flatMap((c) =>
    readdirSync(resolve(COMPONENTS, c, 'presets'))
      .filter((f) => f.endsWith('.json'))
      .sort()
      .map((f) => JSON.parse(readFileSync(resolve(COMPONENTS, c, 'presets', f), 'utf8')) as Shipped),
  );
}

/**
 * @pre page is signed in to the CP.
 * @post A request to RENDER<component>/<handle> answers the CP preview of that shipped preset's settings, posted with
 *       the session's CSRF token.
 */
async function servePreviews(page: Page, presets: Shipped[]): Promise<void> {
  await page.goto('/admin/fields-library/presets');
  const token = await page.evaluate(() => (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue);
  const byPath = new Map(presets.map((p) => [`${RENDER}${p.component}/${p.handle}`, p]));
  await page.route(`**${RENDER}**`, async (route) => {
    const preset = byPath.get(new URL(route.request().url()).pathname)!;
    const response = await route.fetch({
      url: new URL('/admin/fields-library/preview', route.request().url()).toString(),
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'text/html', 'X-CSRF-Token': token },
      postData: JSON.stringify({ component: preset.component, variant: preset.variant, settings: preset.settings, presetUid: preset.uid }),
    });
    await route.fulfill({ response });
  });
}

/**
 * @pre row is a carousel's row of dots, shown.
 * @post Returns the element the pointer hits at four points of the row outside its dots (a few pixels in from each
 *       end, and halfway between each end and the dots), with whether it is the row or inside it.
 */
async function rowHits(row: Locator): Promise<{ x: number; inRow: boolean; hit: string }[]> {
  return row.evaluate((el) => {
    const box = el.getBoundingClientRect();
    const dots = [...el.children].map((dot) => dot.getBoundingClientRect());
    const first = Math.min(...dots.map((d) => d.left));
    const last = Math.max(...dots.map((d) => d.right));
    const y = box.top + box.height / 2;
    return [box.left + 4, (box.left + first) / 2, (last + box.right) / 2, box.right - 4]
      .filter((x) => !dots.some((d) => x >= d.left && x <= d.right))
      .map((x) => {
        const hit = document.elementFromPoint(x, y);
        return { x: Math.round(x), inRow: hit !== null && el.contains(hit), hit: hit === null ? 'nothing' : `${hit.tagName.toLowerCase()}${hit.getAttribute('data-fl-node') ? `[${hit.getAttribute('data-fl-node')}]` : ''}` };
      });
  });
}

test('every shipped carousel takes a click on each control it shows, and its row of dots none outside its dots', async ({ page }) => {
  test.setTimeout(300_000);
  const presets = shipped();
  // The carousels shipped six presets at 1.11.0.
  expect(presets.length).toBeGreaterThanOrEqual(6);
  await servePreviews(page, presets);
  const clicked = { rotation: 0, next: 0, dot: 0, row: 0 };
  for (const preset of presets) {
    const name = `${preset.component}/${preset.handle}`;
    for (const width of WIDTHS) {
      const at = `${name} at ${width} px`;
      await page.setViewportSize({ width, height: 900 });
      await page.goto(`${RENDER}${name}`, { waitUntil: 'networkidle' });
      const carousel = page.locator('[data-fl-carousel]').first();
      const control = (which: string) => carousel.locator(`[data-fl-carousel-control="${which}"]`).first();
      // The runtime shows the controls once the carousel runs.
      await expect.poll(() => carousel.locator('[data-fl-carousel-control]:not([hidden])').count(), at).toBeGreaterThan(0);

      const rotation = control('rotation');
      if (await rotation.isVisible()) {
        const paused = () => rotation.evaluate((el) => el.hasAttribute('data-fl-paused'));
        const before = await paused();
        await rotation.click();
        await expect.poll(paused, `${at}: the rotation control's click`).toBe(!before);
        await rotation.click();
        await expect.poll(paused, `${at}: the rotation control's second click`).toBe(before);
        clicked.rotation++;
      }

      const next = control('next');
      if (await next.isVisible()) {
        // Where the library has moved the track, to the pixel (its glide settles by fractions of one).
        const selected = () => carousel.locator('[data-fl-carousel-track]').evaluate((track) => Math.round(new DOMMatrix(getComputedStyle(track).transform).m41));
        const before = await selected();
        await next.click();
        await expect.poll(selected, `${at}: the next arrow's click`).not.toBe(before);
        clicked.next++;
      }

      const row = control('dots');
      const dots = row.locator(':scope > button');
      if ((await row.isVisible()) && (await dots.count()) > 1) {
        await row.scrollIntoViewIfNeeded();
        const hits = await rowHits(row);
        expect(hits.length, `${at}: the row has room beside its dots`).toBeGreaterThan(0);
        expect(hits.filter((h) => h.inRow), `${at}: the row of dots catches a click outside its dots`).toEqual([]);
        clicked.row++;
        // The second dot: a carousel shows its controls only while it has two places to go, and a dot past the last
        // place (more slides in view than one) scrolls no further than it.
        const dot = dots.nth(1);
        await dot.click();
        await expect(dot, `${at}: the second dot's click`).toHaveAttribute('aria-current', 'true');
        clicked.dot++;
      }
    }
  }
  // Each kind of control was clicked somewhere: a preset that hides it is no proof that it takes a click.
  expect(Object.entries(clicked).filter(([, count]) => count === 0)).toEqual([]);
});
