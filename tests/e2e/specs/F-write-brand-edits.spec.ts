import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

// An import is checked under the Brand at its Figma file's values (docs/specs/BRAND-TOKENS.md §6, phase 3): after the Brand
// edits a colour and a text style's letter spacing that area-comparison uses, «Check automatically» finds what it found
// before and no more, and the review page and figma/check list both edits as notes. WRITES: it saves the Brand to a
// file, loads it back with the two edits, and loads the saved one at the end, which rewrites Project Config and
// _fl-brand.css as they were; the checks write the line's tables. Run it between `db.sh snapshot` and `restore`.
test.describe.configure({ mode: 'serial' });

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(plugin, '../..');
const WORK = 'storage/fields-library/brand-edits';
const FILE_KEY = 'KrkP1G5sLn8BNfmwEgMTyo';
const HANDLE = 'area-comparison';
const REVIEW = `/admin/fields-library/imports/${FILE_KEY}/${HANDLE}/review`;
// Tokens of Area's file the import draws with: its accent colour and its first heading's style.
const COLOR = 'accent-accent-1';
const STYLE = 'heading-1';

/**
 * @pre DDEV runs the site.
 * @post Runs `craft fields-library/<args>` in the container and returns what it printed; throws when it fails.
 */
function craft(...args: string[]): string {
  return execFileSync('ddev', ['craft', `fields-library/${args[0]}`, ...args.slice(1)], { cwd: siteRoot, encoding: 'utf8', stdio: 'pipe' });
}

/**
 * @pre DDEV runs the site; $path is relative to the site's root.
 * @post Writes $text to $path inside the container, where the console reads it at once (the host's copy may lag behind
 *       DDEV's file sync); throws when it fails.
 */
function writeInSite(path: string, text: string): void {
  execFileSync('ddev', ['exec', 'sh', '-c', `mkdir -p "$(dirname '${path}')" && cat > '${path}'`], { cwd: siteRoot, input: text, stdio: ['pipe', 'pipe', 'pipe'] });
}

/**
 * @pre the review page is freshly loaded, with no notice; the import has its plan.
 * @post «Check automatically» ran, recorded its check and the page shows its result; returns the open problems' codes
 *       and elements, sorted.
 */
async function check(page: Page): Promise<string[]> {
  const response = page.waitForResponse((r) => r.url().includes('/fields-library/api/line/items/') && r.url().includes('/check') && r.request().method() === 'POST');
  await page.locator('[data-action="check"]').click();
  expect((await response).status()).toBe(200);
  // The page takes the check's view and its notice together, so once the notice shows the list is the check's.
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Checked against Figma: /);
  return (await page.locator('[data-fl-problems] [data-target] > ol > [data-problem]').evaluateAll((items) => items.map((item) => item.querySelector('.fl-ln-problem__code')?.textContent?.trim() + ' ' + item.querySelector('.fl-ln-problem__where')?.textContent?.trim()))).sort();
}

test.beforeAll(() => {
  writeInSite(`${WORK}/.keep`, '');
  craft('brand/save', `${WORK}/saved.json`);
  const file = JSON.parse(execFileSync('ddev', ['exec', 'cat', `${WORK}/saved.json`], { cwd: siteRoot, encoding: 'utf8' }));
  expect(file.brand.colors[COLOR], `the Brand has Area's ${COLOR}`).toBeDefined();
  expect(file.brand.textStyles[STYLE], `the Brand has Area's ${STYLE}`).toBeDefined();
  file.brand.colors[COLOR].hex = '#c2185b';
  file.brand.textStyles[STYLE].letterSpacings = { base: 0.08 };
  writeInSite(`${WORK}/edited.json`, JSON.stringify(file, null, 2));
});

test.afterAll(() => {
  craft('brand/load', `${WORK}/saved.json`);
});

test('a colour and a letter spacing the Brand edits are notes, and «Check automatically» finds what it found before', async ({ page }) => {
  await page.goto(REVIEW);
  await expect(page.locator('[data-fl-brand-edits]')).toHaveCount(0);
  const before = await check(page);

  craft('brand/load', `${WORK}/edited.json`);
  await page.goto(REVIEW);
  const edits = page.locator('[data-fl-brand-edits]');
  await expect(edits.locator('h3')).toHaveText('Brand edits (2)');
  await expect(edits.locator(`li[data-key="color:${COLOR}"]`)).toContainText('→ Brand #c2185b');
  await expect(edits.locator(`li[data-key="textStyle:${STYLE}.letterSpacings"]`)).toContainText('→ Brand {"base":0.08}');

  expect(await check(page)).toEqual(before);
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Checked against Figma: 0 new problems, /);
});

test('figma/check lists the Brand\'s edits of the file after the verify report', () => {
  craft('brand/load', `${WORK}/edited.json`);
  const printed = craft('figma/check', HANDLE);

  expect(printed).toContain('Brand edits (notes, no problems: the check measures the Figma file\'s values; the site draws 2 token(s) otherwise):');
  expect(printed).toContain(`color:${COLOR}  Figma `);
  expect(printed).toContain(`textStyle:${STYLE}.letterSpacings  Figma `);
});
