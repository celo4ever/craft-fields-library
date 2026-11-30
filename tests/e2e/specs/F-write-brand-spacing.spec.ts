import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

// An import follows the Brand's spacing (docs/specs/BRAND-TOKENS.md §8, phase 6): area-footer's content gap is bound in
// Figma to Area's spacing variable space/80, so it draws the Brand's token space-80, and a person who changes that
// token on the Brand page and builds the site's CSS moves the footer on /area, and nothing the token does not reach.
// WRITES: it saves the Brand to a file, saves the edit through the Brand page and builds the CSS, then loads the saved
// Brand back and builds again, which rewrites Project Config and _fl-brand.css as they were. Run it between
// `db.sh snapshot` and `restore`.
test.describe.configure({ mode: 'serial' });

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(plugin, '../..');
const WORK = 'storage/fields-library/brand-spacing';
const TOKEN = 'space-80';
// The footer's content row, which names the token, and its credits row, which names another one.
const CONTENT = `footer [class~="gap-[var(--fl-spacing-${TOKEN})]"]`;
const CREDITS = 'footer [class~="gap-[var(--fl-spacing-space-40)]"]';

/**
 * @pre DDEV runs the site.
 * @post Runs `ddev <args>` in the site and returns what it printed; throws when it fails.
 */
function ddev(...args: string[]): string {
  return execFileSync('ddev', args, { cwd: siteRoot, encoding: 'utf8', stdio: 'pipe' });
}

/**
 * @pre /area is open at 1280 px.
 * @post Returns the computed gap of the footer's content and credits rows.
 */
async function gaps(page: Page): Promise<{ content: string; credits: string }> {
  await expect(page.locator(CONTENT)).toHaveCount(1);
  await expect(page.locator(CREDITS)).toHaveCount(1);
  const gap = (selector: string): Promise<string> => page.locator(selector).evaluate((element) => getComputedStyle(element).columnGap);
  return { content: await gap(CONTENT), credits: await gap(CREDITS) };
}

test.beforeAll(() => {
  ddev('exec', 'mkdir', '-p', WORK);
  ddev('craft', 'fields-library/brand/save', `${WORK}/saved.json`);
  const file = JSON.parse(ddev('exec', 'cat', `${WORK}/saved.json`));
  expect(file.brand.spacing[TOKEN]?.value, `the Brand has Area's ${TOKEN}`).toBe('80px');
});

test.afterAll(() => {
  ddev('craft', 'fields-library/brand/load', `${WORK}/saved.json`);
  ddev('npm', 'run', 'build');
});

test('a spacing token edited on the Brand page moves the import that Figma bound to it, and only that', async ({ page }) => {
  test.setTimeout(180_000);
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/area');
  expect(await gaps(page)).toEqual({ content: '80px', credits: '40px' });

  await page.goto('/admin/fields-library/brand?tab=spacing');
  await page.locator(`#fl-brand-spacing-${TOKEN}`).fill('120px');
  await expect(page.locator('[data-dirty]')).toBeVisible();
  const response = page.waitForResponse((r) => r.url().endsWith('/api/brand') && r.request().method() === 'POST');
  await page.locator('[data-action="save"]').click();
  const saved = await (await response).json();
  expect({ ok: saved.ok, warnings: saved.warnings ?? [] }, 'the save writes the Brand and its CSS, with no warning').toEqual({ ok: true, warnings: [] });
  await expect.poll(() => ddev('exec', 'cat', 'src/css/_fl-brand.css')).toContain(`--fl-spacing-${TOKEN}: 120px;`);

  ddev('npm', 'run', 'build');
  await page.goto('/area');
  expect(await gaps(page)).toEqual({ content: '120px', credits: '40px' });
});
