// The guide's screenshots of the Control Panel's type settings, taken on the E2E fixture site under the default Brand,
// at twice their size: a page shows each at half its pixels (tests/Docs/GuideTest.php), sharp on a high-density screen
// and in its usual room. The default Brand is loaded between the fixture checkout's db.sh snapshot and restore, and the
// Brand's stylesheet, which loading a Brand writes, is exported again from the restored one, so the site is left as it
// was; a failed snapshot writes nothing.
//
// Usage (host, Node 26, from the plugin's tests/e2e, the fixture site's plugin at the commit the shots show):
//   FL_E2E_SITE_ROOT=<fixture checkout> node scripts/guide-shots.mjs [--base=https://fields-library-e2e.ddev.site]
import { chromium, devices } from 'playwright';
import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const site = process.env.FL_E2E_SITE_ROOT;
if (!site) {
  console.error('Set FL_E2E_SITE_ROOT to the E2E fixture site checkout.');
  process.exit(64);
}
const base = process.argv.find((arg) => arg.startsWith('--base='))?.slice(7) ?? 'https://fields-library-e2e.ddev.site';
const images = resolve(dirname(fileURLToPath(import.meta.url)), '../../../docs/guide/images');
const db = resolve(site, 'plugins/fields-library/tests/e2e/scripts/db.sh');
const BRAND_FILE = '/tmp/fl-guide-shots-brand.json';
const HERO_SPLIT = '/admin/fields-library/presets/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
// 1440 px wide gives the Brand page's settings column the 662 px the guide has always shown it at; the height holds
// each crop whole, so the editor's panel needs no scrolling.
const VIEWPORT = { width: 1440, height: 2400 };

/**
 * @pre the fixture site runs; args are a craft command's.
 * @post Runs `ddev craft` there and returns its output; throws when it fails.
 */
function craft(...args) {
  return execFileSync('ddev', ['craft', ...args, '--interactive=0'], { cwd: site, encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] });
}

/**
 * @pre top, bottom and the box come from boundingBox() on the page.
 * @post Returns the clip from top to bottom across box, on whole CSS pixels, so the image is exactly twice its size.
 */
function clip(box, top, bottom) {
  const x = Math.floor(box.x);
  const y = Math.floor(top);
  return { x, y, width: Math.ceil(box.x + box.width) - x, height: Math.ceil(bottom) - y };
}

/**
 * @pre page is signed in.
 * @post Writes brand-typography.png: the Brand page's Typography tab with Heading 2 open, from its tabs to its last card.
 */
async function brandTypography(page) {
  await page.goto(`${base}/admin/fields-library/brand?tab=typography`);
  const h2 = page.locator('.fl-brand-ts[data-style="h2"]');
  await h2.locator('[data-action="toggle-style"]').click();
  await h2.locator('.fl-brand-ts__editor').waitFor();
  const column = await page.locator('.fl-brand__fields').boundingBox();
  const tabs = await page.locator('.fl-brand__tabs').boundingBox();
  const panel = await page.locator('#fl-brand-panel-typography .fl-brand-tab').boundingBox();
  // The tab's content sits inside the panel's padding, which the crop keeps below it as above it.
  return clip(column, tabs.y, panel.y + panel.height + (panel.y - tabs.y - tabs.height));
}

/**
 * @pre page is signed in.
 * @post Writes editor-typography.png: Hero › Split's title at lg in the preset editor, from the breakpoint tabs to
 *       Letter case of its Typography section.
 */
async function editorTypography(page) {
  await page.goto(`${base}${HERO_SPLIT}`);
  await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="heading.title"]').click();
  await page.locator('.fl-bps__tab[data-bp="lg"]').click();
  const head = page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-typography"]');
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
  const last = page.locator('#fl-panel-section-typography .fl-grow[data-group="textTransform"]');
  await last.waitFor();
  const panel = await page.locator('#fl-ed-panel').boundingBox();
  const tabs = await page.locator('#fl-ed-panel .fl-bps').boundingBox();
  const end = await last.boundingBox();
  return clip(panel, tabs.y - 8, end.y + end.height + 12);
}

const SHOTS = { 'brand-typography.png': brandTypography, 'editor-typography.png': editorTypography };

execFileSync(db, ['snapshot'], { stdio: 'inherit' });
try {
  craft('fields-library/brand/save', BRAND_FILE, '--defaults');
  craft('fields-library/brand/load', BRAND_FILE);
  const link = craft('users/impersonate', 'admin').match(/https?:\/\/\S+/)?.[0];
  if (!link) {
    throw new Error('users/impersonate printed no link');
  }
  const browser = await chromium.launch();
  // Craft binds a session to the browser's user agent: the context signs in itself, as Desktop Chrome at 2x.
  const context = await browser.newContext({ ...devices['Desktop Chrome'], viewport: VIEWPORT, deviceScaleFactor: 2, ignoreHTTPSErrors: true });
  const page = await context.newPage();
  await page.goto(link.replace(/^https?:\/\/[^/]+/, base));
  for (const [file, shoot] of Object.entries(SHOTS)) {
    const area = await shoot(page);
    // No hover look, no caret, every font in.
    await page.mouse.move(0, 0);
    await page.evaluate(() => document.fonts.ready);
    await page.waitForTimeout(500);
    await page.screenshot({ path: resolve(images, file), clip: area, caret: 'hide', animations: 'disabled' });
    console.log(`${file}: ${area.width}×${area.height} px, written at ${area.width * 2}×${area.height * 2}`);
  }
  await browser.close();
} finally {
  execFileSync(db, ['restore'], { stdio: 'inherit' });
  craft('fields-library/brand/export');
}
