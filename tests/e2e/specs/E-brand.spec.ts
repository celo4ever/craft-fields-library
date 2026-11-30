import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';
import { pick } from '../select-menu';

// Brand v2 (docs/specs/P4-BRAND.md), read-only checks: nothing here saves. The page and API are reached through
// their CP URL rules (BrandController::cpUrlRules()); until the orchestrator merges them into BaseFields, the
// same actions are reached through Craft's action URLs.

const PAGE_ROUTE = '/admin/fields-library/brand';
const PAGE_ACTION = '/admin/actions/fields-library/brand/index';
const API_ROUTE = '/admin/fields-library/api/brand';
const API_ACTION = '/admin/actions/fields-library/brand/get';

// The shipped Primary button style: white text on primary-500.
const PRIMARY_BUTTON: string = JSON.parse(readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../../../src/components/button-style/presets/primary.json'), 'utf8')).uid;

/**
 * @pre the session is logged in.
 * @post Returns the URL that serves `route` (the CP rule), or `action` when the rule is not registered yet.
 */
async function reachable(page: Page, route: string, action: string): Promise<string> {
  const response = await page.request.get(route, { headers: { Accept: 'application/json' } });
  return response.status() === 404 ? action : route;
}

/**
 * @pre the session is logged in.
 * @post The Brand page is open and mounted.
 */
async function openBrand(page: Page): Promise<void> {
  await page.goto(await reachable(page, PAGE_ROUTE, PAGE_ACTION));
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
}

test.describe('Brand v2 (read-only)', () => {
  test('GET api/brand answers the stored brand from Project Config', async ({ page }) => {
    const response = await page.request.get(await reachable(page, API_ROUTE, API_ACTION), { headers: { Accept: 'application/json' } });
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(body.ok).toBe(true);
    expect(Object.keys(body.data)).toEqual(['brand', 'version', 'canEdit', 'mayLink', 'assets', 'marks', 'provenance']);
    const brand = body.data.brand as { schema: number; colors: { slug: string; hex: string }[]; textStyles: { slug: string; letterSpacings: { base: number } }[]; marks: unknown[] };
    expect(brand.schema).toBe(2);
    expect(brand.colors.find((c) => c.slug === 'primary-500')?.hex).toMatch(/^#[0-9a-f]{6}$/);
    expect(Array.isArray(brand.marks)).toBe(true);
    expect(brand.textStyles.map((s) => s.slug)).toEqual(expect.arrayContaining(['display', 'h1', 'h2', 'h3', 'body-lg', 'body-md', 'body-sm', 'caption']));
    expect(brand.textStyles.every((s) => typeof s.letterSpacings.base === 'number')).toBe(true);
    expect(typeof body.data.version).toBe('string');
  });

  test('POST api/brand without the CSRF token is refused, writing nothing', async ({ page }) => {
    const url = (await reachable(page, API_ROUTE, API_ACTION)).replace('/brand/get', '/brand/save');
    const response = await page.request.post(url, { data: { brand: {} }, headers: { Accept: 'application/json' } });
    expect(response.status()).toBeGreaterThanOrEqual(400);
  });

  test('the page shows the brand, marks edits dirty and previews them live, unsaved', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await openBrand(page);
    const before = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();

    const primary = page.locator('#fl-brand-primary-hex');
    const stored = await primary.inputValue();
    expect(stored).toMatch(/^[0-9a-f]{6}$/);
    await expect(page.locator('[data-dirty]')).toHaveCount(0);
    await expect(page.locator('[data-scale]').first()).toHaveAttribute('data-scale', 'primary');
    await expect(page.locator('[data-css="colors"]')).toContainText('--fl-primary-300:');

    await primary.fill('ff0000');
    await expect(page.locator('[data-dirty]')).toHaveText('Unsaved changes');
    await expect(page.locator('[data-css="colors"]')).toContainText('--fl-primary-500: #ff0000;');

    const frame = page.frameLocator('[data-brand-frame]');
    await expect(frame.locator('#fl-brand-live')).toHaveCount(1, { timeout: 15000 });
    await expect
      .poll(async () => frame.locator('html').evaluate((el) => getComputedStyle(el).getPropertyValue('--fl-primary-500').trim()), { timeout: 10000 })
      .toBe('#ff0000');

    // Typing the stored 500 back does not undo the edit: the field generates the whole scale from one colour, and the
    // Brand's stops are its Figma file's, designed rather than generated. Leaving the page, its leave prompt accepted,
    // drops the draft.
    page.on('dialog', (dialog) => void dialog.accept());
    await page.reload();
    await expect(page.locator('[data-fl-brand]')).toBeVisible();
    await expect(primary).toHaveValue(stored);
    await expect(page.locator('[data-dirty]')).toHaveCount(0);
    const after = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(after.data.version).toBe(before.data.version);
    expect(errors).toEqual([]);
  });

  test('the Figma tab shows the Brand\'s source and the export on disk, opens from its URL, and reads without writing (BRAND-TOKENS.md phase 5)', async ({ page }) => {
    await page.goto(`${PAGE_ROUTE}?tab=figma`);
    await expect(page.locator('#fl-brand-tab-figma')).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('[data-fl-figma-source]')).toBeVisible();
    await expect(page.locator('[data-fl-figma-export]')).toHaveAttribute('data-state', /^(missing|unreadable|refused|invalid|ready)$/);
    await expect(page.locator('aside[aria-label="Live preview"]')).toHaveCount(0);
    const response = await page.request.get(`${API_ROUTE}/figma`, { headers: { Accept: 'application/json' } });
    expect(response.status()).toBe(200);
    const body = await response.json();
    expect(Object.keys(body.data)).toEqual(['source', 'export', 'rows', 'errors', 'notes', 'unfilled', 'version']);
    const brand = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(body.data.version).toBe(brand.data.version);
  });

  test('the type scale opens a style from the keyboard, and its breakpoint moves with the arrows', async ({ page }) => {
    await page.goto(`${PAGE_ROUTE}?tab=typography`);
    const toggle = page.locator('[data-action="toggle-style"]').first();
    await toggle.focus();
    await page.keyboard.press('Enter');
    await expect(toggle).toHaveAttribute('aria-expanded', 'true');
    await expect(page.locator('.fl-brand-ts__editor').first()).toBeVisible();
    await page.keyboard.press('Space');
    await expect(toggle).toHaveAttribute('aria-expanded', 'false');

    await page.locator('[data-fl-type-breakpoint] [data-bp="base"]').focus();
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('[data-fl-type-breakpoint] [data-bp="sm"]')).toBeChecked();
    // A badge is a tag beside its label, never a bar across its column.
    const badge = page.locator('.fl-brand-badge').first();
    expect((await badge.boundingBox())?.width ?? 0).toBeLessThan(120);
  });

  test('Recalculate marks the page dirty (Q25), and tabs switch with the keyboard', async ({ page }) => {
    await openBrand(page);
    await page.locator('#fl-brand-tab-colors').focus();
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('#fl-brand-tab-typography')).toHaveAttribute('aria-selected', 'true');
    // One specimen row per text style of the Brand, the library's eight and the ones its Figma files add, in order.
    const styles = JSON.parse((await page.locator('#fl-brand').getAttribute('data-boot')) ?? '{}').brand.textStyles as { slug: string }[];
    expect(styles.length).toBeGreaterThanOrEqual(8);
    await expect(page.locator('.fl-brand-pv__specimen-row')).toHaveCount(styles.length);
    expect(await page.locator('.fl-brand-pv__specimen-row').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-style')))).toEqual(styles.map((style) => style.slug));
    await page.keyboard.press('ArrowRight');
    await expect(page.locator('#fl-brand-tab-spacing')).toHaveAttribute('aria-selected', 'true');

    await page.locator('#fl-brand-spacing-base').fill('5px');
    await page.locator('[data-action="recalculate"]').click();
    await expect(page.locator('#fl-brand-spacing-2xl')).toHaveValue('160px');
    await expect(page.locator('[data-dirty]')).toBeVisible();
  });

  test('Export downloads the whole Brand, and importing that file back previews no change and writes nothing', async ({ page }) => {
    await openBrand(page);
    const before = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    const download = page.waitForEvent('download');
    await page.locator('[data-action="export-brand"]').click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^brand-[a-z0-9-]+-\d{4}-\d{2}-\d{2}\.json$/);
    const path = await file.path();
    const saved = JSON.parse(readFileSync(path, 'utf8'));
    expect(saved.schema).toBe('fields-library-brand@2');
    expect(saved.brand.schema).toBe(2);
    // The file holds the Figma file the active Brand was loaded from, whichever design system's it is.
    expect(saved.brand.source?.fileKey ?? null).toBe(before.data.brand.source?.fileKey ?? null);

    const preview = page.waitForResponse((r) => r.url().includes('/api/brand/load'));
    await page.locator('[data-field="brand-file"]').setInputFiles(path);
    const answer = await (await preview).json();
    expect(answer.data.dryRun).toBe(true);
    const dialog = page.getByRole('dialog');
    await expect(dialog).toContainText('It holds the Brand this site already has: loading it changes nothing.');
    await expect(dialog.locator('[data-action="confirm-load"]')).toBeDisabled();
    await dialog.locator('[data-action="cancel-load"]').click();
    await expect(dialog).toHaveCount(0);
    const after = await (await page.request.get(API_ROUTE, { headers: { Accept: 'application/json' } })).json();
    expect(after.data.version).toBe(before.data.version);
  });

  test('a light primary shows the texts it puts below WCAG AA, live on the shown preset and on every preset checked, unsaved', async ({ page }) => {
    test.setTimeout(240_000);
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await openBrand(page);
    await pick(page.locator('#fl-brand-cp-preset'), PRIMARY_BUTTON);
    const live = page.locator('[data-contrast-live]');
    await expect(live).toContainText('Contrast: every text meets WCAG AA.', { timeout: 20_000 });

    // White text on a light yellow is 1.5:1.
    await page.locator('#fl-brand-primary-hex').fill('facc15');
    await expect(live).toContainText('below WCAG AA', { timeout: 20_000 });
    await expect(live.locator('[data-contrast-failures] li').first()).toContainText('needs 4.5:1');

    await page.locator('[data-action="check-contrast"]').click();
    await expect(page.locator('[data-contrast-summary]')).toContainText('below WCAG AA in', { timeout: 200_000 });
    const edit = page.locator('[data-contrast-preset] [data-action="edit-contrast"]').first();
    await expect(edit).toHaveAttribute('href', /\/admin\/fields-library\/presets\/[a-z0-9-]+\/[0-9a-f-]{36}(\?node=.+)?$/);
    await expect(page.locator('[data-contrast-stale]')).toHaveCount(0);

    await page.locator('#fl-brand-primary-hex').fill('ef4444');
    await expect(page.locator('[data-contrast-stale]')).toBeVisible();
    expect(errors).toEqual([]);
  });
});
