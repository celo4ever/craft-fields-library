import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test } from '@playwright/test';

// The Brand page's «Figma» tab (docs/specs/BRAND-TOKENS.md §5, phase 5), WRITES: on the fixture site, whose Brand was
// loaded from Area's file, a newer export of that file changes Area's «Accent/Accent 1»; the Brand changes the same
// colour on the Named colours card and saves; the tab then shows the row changed in both, unchosen, and will not load
// until it is chosen; Take Figma and Load write the file's colour into the site's CSS. The Brand is saved to a file
// before and loaded back after (brand/save, brand/load), and the export on disk is written back; run it between the
// fixture checkout's db.sh snapshot and db.sh restore.

test.describe.configure({ mode: 'serial' });

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(plugin, '../..');
const WORK = 'storage/fields-library/brand-figma';
const EXPORT = 'fields-library/figma/foundations.json';
const COLOR = 'accent-accent-1';
const FIGMA_HEX = '#123456';
const BRAND_HEX = '#abcdef';
const PAGE = '/admin/fields-library/brand';

/**
 * @pre DDEV runs the site.
 * @post Runs `craft fields-library/<args>` in the container and returns what it printed; throws when it fails.
 */
function craft(...args: string[]): string {
  return execFileSync('ddev', ['craft', `fields-library/${args[0]}`, ...args.slice(1)], { cwd: siteRoot, encoding: 'utf8', stdio: 'pipe' });
}

/**
 * @pre DDEV runs the site; path is relative to the site's root.
 * @post Writes text to path inside the container, where PHP reads it at once; throws when it fails.
 */
function writeInSite(path: string, text: string): void {
  execFileSync('ddev', ['exec', 'sh', '-c', `mkdir -p "$(dirname '${path}')" && cat > '${path}'`], { cwd: siteRoot, input: text, stdio: ['pipe', 'pipe', 'pipe'] });
}

/**
 * @pre DDEV runs the site.
 * @post Returns the file at path inside the container, or null when there is none.
 */
function readInSite(path: string): string | null {
  try {
    return execFileSync('ddev', ['exec', 'cat', path], { cwd: siteRoot, encoding: 'utf8', stdio: 'pipe' });
  } catch {
    return null;
  }
}

let exportBefore: string | null = null;

test.beforeAll(() => {
  writeInSite(`${WORK}/.keep`, '');
  craft('brand/save', `${WORK}/saved.json`);
  exportBefore = readInSite(EXPORT);
  const area = JSON.parse(readFileSync(resolve(plugin, 'docs/internal/fixtures/figma/foundations-area.json'), 'utf8')) as { variables: Array<{ name: string; values: Record<string, unknown> }> };
  const accent = area.variables.find((v) => v.name === 'Accent/Accent 1');
  expect(accent, 'Area\'s export has Accent/Accent 1').toBeDefined();
  for (const mode of Object.keys(accent!.values)) {
    accent!.values[mode] = FIGMA_HEX;
  }
  writeInSite(EXPORT, JSON.stringify(area, null, 2));
});

test.afterAll(() => {
  craft('brand/load', `${WORK}/saved.json`);
  if (exportBefore !== null) {
    writeInSite(EXPORT, exportBefore);
  } else {
    execFileSync('ddev', ['exec', 'rm', '-f', EXPORT], { cwd: siteRoot, stdio: 'pipe' });
  }
});

test('a colour changed in Figma and in the Brand waits for a choice, then Take Figma loads the file\'s value into the site\'s CSS', async ({ page }) => {
  await page.goto(PAGE);
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
  // A single colour is in Other colours, under More colours, folded until opened.
  await page.locator('[data-fold="more"] .fl-brand-fold__head').click();
  const row = page.locator(`[data-named-color][data-color="${COLOR}"]`);
  await expect(row, `the Brand has Area's ${COLOR}`).toBeVisible();
  await row.locator('input[id$="-hex"]').fill(BRAND_HEX.slice(1));
  await page.locator('[data-action="save"]').click();
  await expect(page.locator('.fl-brand__clean')).toBeVisible();

  await page.locator('#fl-brand-tab-figma').click();
  const both = page.locator(`[data-fl-figma-rows] [data-row="color:${COLOR}"]`);
  await expect(both).toHaveAttribute('data-status', 'both');
  await expect(both.locator('[data-side="figma"]')).toContainText(FIGMA_HEX);
  await expect(both.locator('[data-side="brand"]')).toContainText(BRAND_HEX);
  await expect(page.locator('[data-action="figma-load"]')).toBeDisabled();
  await expect(page.locator('[data-fl-figma-blocker]')).toContainText('changed both in Figma and in the Brand');

  await both.locator('[data-choice="take"]').check();
  await expect(page.locator('[data-action="figma-load"]')).toBeEnabled();
  const load = page.waitForResponse((r) => r.url().includes('/api/brand/figma') && r.request().method() === 'POST');
  await page.locator('[data-action="figma-load"]').click();
  expect((await load).status()).toBe(200);
  await expect(page.locator('[data-fl-figma-notice]')).toContainText('Loaded');
  await expect.poll(() => readInSite('src/css/_fl-brand.css') ?? '').toContain(`: ${FIGMA_HEX};`);
});
