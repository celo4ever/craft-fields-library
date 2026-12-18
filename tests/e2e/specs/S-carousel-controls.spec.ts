import { readFileSync, readdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test, type Locator, type Page } from '../test';
import { siteRoot } from '../site';

// A carousel's controls by pointer, on every shipped preset of both carousels, at a phone's and a desktop's width: each
// control a visitor sees takes a click or a tap at its centre (Playwright clicks there only once nothing else is what
// the pointer would hit), the rotation control stopping and starting the rotation, the next arrow moving the track and
// a dot making its slide the current one; and the row of dots, which spans the carousel's width above its slides and
// its rotation control, catches no click outside its dots. The presets are the files of the plugin the fixture site
// runs, rendered by the CP's preview from a POST (the editor's own render, which writes nothing). And on a page where
// another Section follows the carousel's, each dot takes the pointer at its centre and a click, the row and its ring
// inside the carousel's Section (SECTIONS_PAGE, seeded by tests/e2e/scripts/seed-fixture-content.php). READ-ONLY.

const COMPONENTS = resolve(siteRoot, 'plugins/fields-library/src/components');
const CAROUSELS = ['carousel', 'hero-carousel'];
const RENDER = '/fl-carousel-controls/';
const WIDTHS = [390, 1280];
// The fixture's page where the shipped Standard carousel is the last block of a default Section (top padding only) and
// another Section follows: each Section closes its own stacking context, so the next one lies over anything that hangs
// past the carousel's Section (docs/specs/CAROUSEL.md).
const SECTIONS_PAGE = '/fixture-carousel-sections';
// A dot target's focus ring past its box on the shipped carousels: a 2 px outline 2 px out.
const RING = 4;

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

test('a carousel\'s dots take a click, their ring inside its Section, where another Section follows it', async ({ page }) => {
  for (const width of WIDTHS) {
    const at = `Standard on the default Section, a Section after it, at ${width} px`;
    await page.setViewportSize({ width, height: 900 });
    await page.goto(SECTIONS_PAGE, { waitUntil: 'networkidle' });
    await expect(page.locator('[data-fl-carousel]'), `${at}: the page's one carousel`).toHaveCount(1);
    const row = page.locator('[data-fl-carousel] > [data-fl-carousel-control="dots"]');
    await expect(row, at).toBeVisible();
    await row.scrollIntoViewIfNeeded();
    // The page's case, without which the checks below prove nothing: a positioned Section right after the carousel's.
    const after = await row.evaluate((el) => {
      const own = el.closest('section')!;
      const next = own.nextElementSibling;
      return {
        section: next?.tagName === 'SECTION',
        adjoins: next !== null && Math.abs(next.getBoundingClientRect().top - own.getBoundingClientRect().bottom) <= 1,
        positioned: next !== null && getComputedStyle(next).position !== 'static',
      };
    });
    expect(after, `${at}: the page's case, a positioned Section right after the carousel's`).toEqual({ section: true, adjoins: true, positioned: true });
    // What the pointer meets at each dot's centre: the dot's own target, not the Section that follows.
    const hits = await row.evaluate((el) =>
      [...el.children].map((dot) => {
        const box = dot.getBoundingClientRect();
        const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
        return hit === null ? 'nothing' : dot.contains(hit) ? 'its dot' : `${hit.tagName.toLowerCase()}.${hit.getAttribute('class')}`;
      }),
    );
    expect(hits.filter((hit) => hit !== 'its dot'), `${at}: what lies over a dot's centre`).toEqual([]);
    const past = await row.evaluate((el, ring) => Math.round(el.getBoundingClientRect().bottom + ring - el.closest('section')!.getBoundingClientRect().bottom), RING);
    expect(past, `${at}: px of the row and its ring past the carousel's Section`).toBeLessThanOrEqual(0);
    const dot = row.locator(':scope > button').nth(1);
    await dot.click();
    await expect(dot, `${at}: the second dot's click`).toHaveAttribute('aria-current', 'true');
  }
});
