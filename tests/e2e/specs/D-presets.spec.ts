import { expect, test, type Page } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

// D (P4-CONTRACTS §2 API3/API5/§7.4, §7.1–7.5): read-only checks of the presets API additions, the presets
// listing pages, the editor header slots and the PresetField picker. Nothing here saves or writes.
//
// The listing pages are reached through their action URLs (admin/actions/fields-library/presets-cp/…) until
// the orchestrator merges PresetsCpController::cpUrlRules(); after that, set FL_E2E_PRETTY=1 to use
// admin/fields-library/presets[/<component>].

const API = '/admin/fields-library/api';
const HERO_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const LINK_PRIMARY = 'a0b79920-3572-49c4-9078-0a1c0d279bd9';
const SAMPLE_ASSET = '41a4497d-f427-4030-8443-7e332b792c6f';
// The sample's element id on the site under test: what its seed recorded (seed-fixture-content.php), else
// FL_E2E_ASSET_ID, else fields-library-web's.
const SITE_FACTS = process.env.FL_E2E_SITE_ROOT ? join(process.env.FL_E2E_SITE_ROOT, 'storage/e2e-fixture-site.json') : null;
const SAMPLE_ASSET_ID = SITE_FACTS !== null && existsSync(SITE_FACTS)
  ? String(JSON.parse(readFileSync(SITE_FACTS, 'utf8')).sampleAssetId)
  : (process.env.FL_E2E_ASSET_ID ?? '1208');
const pretty = process.env.FL_E2E_PRETTY === '1';
const shots = process.env.FL_E2E_SHOTS ?? null;

/**
 * @pre none.
 * @post When FL_E2E_SHOTS names a directory, a full-page screenshot <name>.png is written there.
 */
async function shot(page: Page, name: string): Promise<void> {
  if (shots !== null) {
    await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
  }
}

/**
 * @pre none.
 * @post Returns the URL of the presets index, or of component's grid.
 */
function listingUrl(component?: string): string {
  if (pretty) {
    return component === undefined ? '/admin/fields-library/presets' : `/admin/fields-library/presets/${component}`;
  }
  return component === undefined ? '/admin/actions/fields-library/presets-cp/index' : `/admin/actions/fields-library/presets-cp/component?component=${component}`;
}

/**
 * @pre page is a logged-in CP page.
 * @post Returns the JSON envelope and status of GET url, asked as AJAX.
 */
async function getJson(page: Page, url: string): Promise<{ status: number; body: { ok: boolean; data?: unknown; errors?: Array<{ code: string }> } }> {
  const response = await page.request.get(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
  return { status: response.status(), body: await response.json() };
}

/**
 * @pre none.
 * @post Returns the page's console errors and page errors, collected from now on.
 */
function collectErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => {
    // A resource that fails to load is no page error, nor a font load Firefox cancels as the page navigates away
    // (NS_BINDING_ABORTED, status 2152398850).
    if (message.type() === 'error' && !/Failed to load resource|status=2152398850/.test(message.text())) {
      errors.push(message.text());
    }
  });
  return errors;
}

test.describe('API additions (read)', () => {
  test('GET presets/<uid>/usage lists content and preset users', async ({ page }) => {
    const split = await getJson(page, `${API}/presets/${HERO_SPLIT}/usage`);
    expect(split.status).toBe(200);
    const usage = split.body.data as { content: Array<{ type: string; field: string; cpEditUrl: string | null }>; presets: unknown[] };
    expect(usage.content.length).toBeGreaterThan(0);
    expect(usage.content[0]).toMatchObject({ type: 'entry', field: 'fl_hero_dropdown' });
    expect(usage.content[0]!.cpEditUrl).toContain('/admin/');

    const link = await getJson(page, `${API}/presets/${LINK_PRIMARY}/usage`);
    const linkUsers = (link.body.data as { presets: Array<{ handle: string; via: string }> }).presets;
    // The shipped presets that reference it; a site's own presets (an import's mapped link) may too.
    expect(linkUsers.map((u) => u.handle)).toEqual(expect.arrayContaining(['split']));
    expect(linkUsers.every((u) => u.via === 'ref')).toBe(true);

    const missing = await getJson(page, `${API}/presets/11111111-1111-4111-8111-111111111111/usage`);
    expect(missing.status).toBe(404);
    expect(missing.body.errors?.[0]?.code).toBe('not_found');
  });

  test('GET reviews answers a list and refuses an unknown status', async ({ page }) => {
    const all = await getJson(page, `${API}/reviews`);
    expect(all.status).toBe(200);
    expect(Array.isArray(all.body.data)).toBe(true);
    const bad = await getJson(page, `${API}/reviews?status=pending`);
    expect(bad.status).toBe(400);
  });

  test('GET assets/<uid> and assets/<id> answer the same payload', async ({ page }) => {
    const byUid = await getJson(page, `${API}/assets/${SAMPLE_ASSET}`);
    expect(byUid.status).toBe(200);
    const asset = byUid.body.data as { uid: string; url: string | null; thumbUrl: string | null; title: string; kind: string; width: number | null };
    expect(asset).toMatchObject({ uid: SAMPLE_ASSET, kind: 'image' });
    expect(typeof asset.width).toBe('number');

    const byId = await getJson(page, `${API}/assets/${SAMPLE_ASSET_ID}`);
    expect(byId.status).toBe(200);
    expect(byId.body.data).toEqual(byUid.body.data);
    expect((await getJson(page, `${API}/assets/99999999`)).status).toBe(404);
  });
});

test.describe('presets listing pages', () => {
  test('the index groups components by category, each card its sketch opening its grid', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(listingUrl());
    const index = page.locator('[data-fl-index]');
    await expect(index).toBeVisible();
    // The library's four categories and Custom; what came from Figma is a block per file (F-imports).
    await expect(index.locator('[data-category]:not([data-category^="imported:"])')).toHaveCount(5);
    await expect(index.locator('[data-category="modules"] [data-component="hero"] [data-fl-skeleton="hero"]')).toBeVisible();
    await expect(index.locator('[data-category="modules"] [data-component="hero"] [data-link="grid"]')).toHaveAttribute('href', /\/fields-library\/presets\/hero$/);
    await expect(index.locator('[data-category="styles"] [data-component="testimonials-card"]')).toBeVisible();
    await expect(page.locator('#sidebar [data-fl-component="hero"]')).toBeVisible();
    await expect(index.locator('[data-action="import"]')).toBeVisible();
    await index.getByLabel('Search components').fill('hero');
    await expect(index.locator('[data-category="modules"] [data-component]')).toHaveCount(2);
    await expect(index.locator('[data-category="globals"]')).toHaveCount(0);
    await expect(index.locator('[data-fl-index-count]')).toHaveText(/^\d+ of \d+ components$/);
    await index.getByLabel('Search components').fill('');
    await shot(page, 'index');
    expect(errors).toEqual([]);
  });

  test('the hero grid shows thumbnails and the card actions; delete is blocked for a used preset', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(listingUrl('hero'));
    const card = page.locator('[data-preset="split"]');
    await expect(card).toBeVisible();
    await expect(card.locator('iframe')).toHaveAttribute('src', new RegExp(`/preview/${HERO_SPLIT}`));
    await expect(card.locator('h3 a')).toHaveAttribute('href', new RegExp(`fields-library/presets/hero/${HERO_SPLIT}`));
    await page.waitForTimeout(1500);
    await shot(page, 'grid-hero');

    await card.evaluate((element) => element.scrollIntoView({ block: 'start' }));
    await card.locator('[data-action="menu"]').click();
    await expect(card.locator('[role="menu"] [role="menuitem"]')).toHaveText(['Edit', 'Rename…', 'Duplicate…', 'New preset from this…', 'Remove as default', 'Mark for review…', 'Export', 'Delete…']);
    // The list overflows its card, which sits at the top of the window: nothing may clip or cover its last item.
    const last = card.locator('[role="menu"] [role="menuitem"]').last();
    expect(await last.evaluate((item) => {
      const box = item.getBoundingClientRect();
      const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
      return hit !== null && item.contains(hit);
    })).toBe(true);
    await page.keyboard.press('Escape');
    await expect(card.locator('[role="menu"]')).toHaveCount(0);

    await card.locator('[data-action="menu"]').click();
    await card.locator('[data-menu-item="delete"]').click();
    const dialog = page.locator('[role="alertdialog"]');
    await expect(dialog.locator('[data-fl-delete-blocked]')).toBeVisible();
    await expect(dialog.locator('[data-usage-type="entry"] a').first()).toHaveAttribute('href', /\/admin\//);
    await expect(dialog.locator('[data-action="confirm-delete"]')).toHaveCount(0);
    await shot(page, 'delete-blocked');
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);

    await page.locator('[data-action="new"]').click();
    const create = page.locator('[role="dialog"]');
    await expect(create.locator('input[data-field="handle"]')).toHaveValue(/^new-hero-preset/);
    await create.locator('input[data-field="handle"]').fill('Bad Handle');
    await expect(create.locator('[data-action="create"]')).toBeDisabled();
    await shot(page, 'create-dialog');
    await create.locator('[data-action="close-dialog"]').click();
    expect(errors).toEqual([]);
  });

  test('Export downloads the hero presets with the styles they use, and Import… checks that file back as updates, writing nothing', async ({ page }) => {
    await page.goto(listingUrl('hero'));
    const download = page.waitForEvent('download');
    await page.locator('[data-action="export"]').click();
    const file = await download;
    expect(file.suggestedFilename()).toMatch(/^presets-hero-\d{4}-\d{2}-\d{2}\.json$/);
    const path = await file.path();
    const saved = JSON.parse(readFileSync(path, 'utf8'));
    expect(saved.schema).toBe('fields-library-presets@1');
    expect(saved.schemaVersion).toMatch(/^\d+\.\d+\.\d+$/);
    expect(saved.presets.map((preset: { uid: string }) => preset.uid)).toContain(HERO_SPLIT);
    expect(saved.presets.some((preset: { isDefault?: boolean }) => 'isDefault' in preset)).toBe(false);

    await page.locator('[data-action="import"]').click();
    const dialog = page.getByRole('dialog');
    await dialog.locator('[data-field="file"]').setInputFiles(path);
    const check = page.waitForResponse((r) => r.url().includes('/api/presets/import'));
    await dialog.locator('[data-action="dry-run"]').click();
    const report = (await (await check).json()).data;
    expect(report.dryRun).toBe(true);
    expect(report.counts).toEqual({ update: saved.presets.length });
  });

  test('section presets are grouped as Default and Band, with no heading switch; the popups have a grid of their own', async ({ page }) => {
    await page.goto(listingUrl('section'));
    await expect(page.locator('[data-group]')).toHaveCount(2);
    await expect(page.locator('[data-group="band"] [data-preset="band-slant"]')).toBeVisible();
    await expect(page.locator('[data-preset="popup-centered"]')).toHaveCount(0);
    await expect(page.locator('#sidebar a[data-fl-variant="popup"]')).toHaveAttribute('href', /\/section[?&]variant=popup$/);
    await page.locator('#sidebar a[data-fl-variant="popup"]').click();
    await expect(page.locator('.fl-pl-grid__title')).toHaveText('Popup presets');
    for (const handle of ['popup-centered', 'popup-side', 'popup-full']) {
      await expect(page.locator(`[data-preset="${handle}"]`)).toBeVisible();
    }
    await expect(page.locator('[data-preset="vertical-none"]')).toHaveCount(0);
    await expect(page.locator('#sidebar a[data-fl-variant="popup"]')).toHaveAttribute('aria-current', 'page');
    await page.goto(listingUrl('section'));
    await expect(page.locator('[data-preset="vertical-none"]')).toBeVisible();
    await expect(page.locator('[data-action="without-heading"]')).toHaveCount(0);
    await page.waitForTimeout(1500);
    await shot(page, 'grid-section');
  });

  test('styles list as rows with element thumbnails', async ({ page }) => {
    await page.goto(listingUrl('button-style'));
    await expect(page.locator('.fl-pl-grid__items--list [data-preset="primary"]')).toBeVisible();
    await expect(page.locator('[data-preset="primary"] .fl-pl-thumb--element')).toBeVisible();
    await expect(page.locator('[data-preset="primary"] .fl-pl-thumb--element iframe')).toHaveAttribute('src', /transparent=1/);
    await expect(page.locator('[data-preset="primary"] [data-badge="default"]')).toBeVisible();
    await page.waitForTimeout(1500);
    await shot(page, 'list-button-style');
  });

  test('the create form page renders without writing', async ({ page }) => {
    await page.goto(pretty ? '/admin/fields-library/presets/footer/new?variant=form' : '/admin/actions/fields-library/presets-cp/new?component=footer&variant=form');
    await expect(page.locator('form[data-fl-preset-new] input[name="handle"]')).toHaveValue('new-with-form-preset');
    await expect(page.locator('form[data-fl-preset-new] select[name="variant"]')).toHaveValue('form');
  });
});

test.describe('editor header slots', () => {
  test('no read-only notice while editable; Details and Review popovers open', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto(`/admin/fields-library/presets/hero/${HERO_SPLIT}`);
    await expect(page.locator('[data-action="save"]')).toBeVisible();
    await expect(page.locator('[data-fl-readonly]')).toHaveCount(0);

    await page.getByRole('button', { name: 'Details' }).click();
    await expect(page.locator('[data-fl-preset-details] input[data-field="handle"]')).toHaveValue('split');
    await page.keyboard.press('Escape');

    const review = page.locator('[data-fl-review-button] > button');
    await review.click();
    await expect(page.locator('[data-fl-review-form]')).toBeVisible();
    await shot(page, 'editor-review');
    await page.keyboard.press('Escape');
    await expect(review).toHaveAttribute('aria-expanded', 'false');
    expect(errors).toEqual([]);
  });
});

test.describe('PresetField picker', () => {
  test('enhances the nav preset field of the global set and keeps the select as the value', async ({ page }) => {
    const errors = collectErrors(page);
    await page.goto('/admin/globals/fl_global_nav');
    const wrapper = page.locator('[data-fl-preset-picker]').first();
    await expect(wrapper).toBeVisible();
    const select = wrapper.locator('select');
    await expect(select).toBeHidden();
    const before = await select.inputValue();
    const trigger = wrapper.locator('[data-action="open-picker"]');
    await expect(trigger).toBeVisible();
    await trigger.click();
    await expect(wrapper.locator('[role="listbox"] [role="option"]').first()).toBeVisible();
    await expect(wrapper.locator('[role="listbox"] [role="option"] iframe').first()).toHaveAttribute('src', /fields-library\/preview\//);
    await page.waitForTimeout(1500);
    await shot(page, 'picker-open');
    await wrapper.locator('input[data-field="picker-search"]').fill('zzz-no-match');
    await expect(wrapper.locator('[role="option"]')).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    expect(await select.inputValue()).toBe(before);
    expect(errors).toEqual([]);
  });
});
