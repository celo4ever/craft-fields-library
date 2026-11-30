import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Page } from '@playwright/test';

// A page that follows a template (docs/specs/PAGE-TEMPLATES.md §4.6, decision 2), READ-ONLY: the fixture's /fixture-linked,
// made from the fixture template by New page from template. Its editor shows what it follows and offers no way to add,
// move, delete or duplicate a Section; a tampered reorder is refused; a Section's preset reads «From the template»; the
// site draws the template's presets. A free page offers Link and a template from it. Nothing is saved.
const SITE_FACTS = process.env.FL_E2E_SITE_ROOT ? join(process.env.FL_E2E_SITE_ROOT, 'storage/e2e-fixture-site.json') : null;
const LINKED_ID = SITE_FACTS !== null && existsSync(SITE_FACTS) ? Number(JSON.parse(readFileSync(SITE_FACTS, 'utf8')).linkedPageId ?? 0) : 0;
const SECTIONS = '[data-attribute="fl_sections_engine"]';

/**
 * @pre a CP page is open.
 * @post Returns how many elements matching selector are visible.
 */
function shown(page: Page, selector: string): Promise<number> {
  return page.locator(selector).evaluateAll((els) => els.filter((el) => (el as HTMLElement).offsetParent !== null).length);
}

/**
 * @pre the linked page's editor is open.
 * @post Returns the POST writes the page sent from now on.
 */
function watchWrites(page: Page): string[] {
  const writes: string[] = [];
  page.on('request', (request) => {
    if (request.method() === 'POST' && !/nested-elements\/reorder|render|preview|elements\/get|card/.test(request.url())) {
      writes.push(request.url());
    }
  });
  return writes;
}

test.beforeEach(() => {
  test.skip(LINKED_ID === 0, 'The fixture has no linked page (seed-fixture-content.php).');
});

test('the linked page\'s editor says what it follows, and offers no way to add, move, delete or duplicate a Section', async ({ page }) => {
  await page.goto(`/admin/entries/pages/${LINKED_ID}`);
  await expect(page.locator('[data-fl-page-template]').first()).toContainText('Linked to Fixture landing');
  await expect(page.locator('[data-fl-page-action="detach"]')).toBeVisible();
  await expect(page.locator(`${SECTIONS} .element.card`)).toHaveCount(2);
  expect(await shown(page, `${SECTIONS} .btn.dashed`)).toBe(0);
  expect(await shown(page, `${SECTIONS} .move-btn`)).toBe(0);

  await page.locator(`${SECTIONS} .element.card`).first().locator('.action-btn').click();
  const menu = page.locator('.menu--disclosure:visible');
  await expect(menu).toBeVisible();
  await expect(menu.getByRole('button', { name: /^Delete/ })).toHaveCount(0);
  await expect(menu.getByRole('button', { name: /^Duplicate/ })).toHaveCount(0);
});

test('a tampered reorder of the linked page\'s Sections is refused with the reason', async ({ page }) => {
  await page.goto(`/admin/entries/pages/${LINKED_ID}`);
  const ids = await page.locator(`${SECTIONS} .element.card`).evaluateAll((els) => els.map((el) => el.getAttribute('data-id')));
  const answer = await page.evaluate(async ({ ids, owner }) => {
    const response = await fetch((window as unknown as { Craft: { getActionUrl(a: string): string } }).Craft.getActionUrl('nested-elements/reorder'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue },
      body: JSON.stringify({ ownerElementType: 'craft\\elements\\Entry', ownerId: owner, ownerSiteId: 1, attribute: 'fl_sections_engine', elementIds: [...ids].reverse(), offset: 0 }),
    });
    return { status: response.status, text: await response.text() };
  }, { ids, owner: LINKED_ID });
  expect(answer.status).toBe(403);
  expect(answer.text).toContain('follows the template Fixture landing');
});

test('a linked Section\'s preset reads «From the template», posts nothing, and its modules offer no New', async ({ page }) => {
  const writes = watchWrites(page);
  await page.goto(`/admin/entries/pages/${LINKED_ID}`);
  await page.locator(`${SECTIONS} .element.card`).nth(1).locator('.edit-btn').click();
  const slideout = page.locator('.slideout:visible').last();
  await expect(slideout.locator('[data-fl-preset-linked]').first()).toContainText('From the template Fixture landing: Wave band');
  await expect(slideout.locator('select[name*="fl_section_dropdown"]')).toHaveCount(0);
  await slideout.getByRole('tab', { name: 'Modules' }).click();
  const blocks = '.slideout [data-attribute="fl_modules_engine"] > .input > .matrix-field';
  await expect(page.locator(`${blocks} > .blocks > .matrixblock`).first()).toBeVisible();
  expect(await shown(page, `${blocks} > .buttons`)).toBe(0);
  expect(await shown(page, `${blocks} > .blocks > .matrixblock > .actions > .move-btn`)).toBe(0);
  expect(writes).toEqual([]);
});

test('the site draws the linked page with its template\'s presets', async ({ page }) => {
  const response = await page.goto('/fixture-linked');
  expect(response?.status()).toBe(200);
  // The template's second Section is on Wave band, whose root has a background of its own and a shape divider.
  const sections = page.locator('body section');
  expect(await sections.count()).toBeGreaterThanOrEqual(2);
  expect(await page.content()).toContain('fl-shape-');
});

test('a free page offers Link only to a template of its shape, and a template made from it', async ({ page }) => {
  await page.goto('/admin/entries/fixtureKit');
  await page.locator('#main a.title, .element a[href*="/fixtureKit/"]').first().click();
  const field = page.locator('[data-fl-page-template="free"]');
  await expect(field).toContainText('Free');
  await expect(field.locator('[data-fl-page-action="link"]')).toHaveCount(0);
  await expect(field).toContainText('No template has this page\'s Sections and blocks.');
  await expect(field.locator('[data-fl-page-action="template"]')).toBeVisible();
});
