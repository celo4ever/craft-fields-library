import { expect, test, type Page } from '@playwright/test';

// Pages that follow a template (docs/specs/PAGE-TEMPLATES.md §4.6), WRITES the database and Project Config: run it only
// between the fixture checkout's scripts/db.sh snapshot and restore. A page made from the fixture template is published
// and drawn with its presets; a preset changed in the template reaches the linked pages (its slot changes are
// S-write-template-changes'); Detach frees the page and keeps its look; a template made from the free page links it again.
const TEMPLATE = 'c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const EDITOR = `/admin/fields-library/templates/${TEMPLATE}`;

test.describe.configure({ mode: 'serial' });

/**
 * @pre a page of the site is open.
 * @post Returns the background colour of the page's second Section.
 */
function secondBand(page: Page): Promise<string> {
  return page.locator('body section').nth(1).evaluate((el) => getComputedStyle(el).backgroundColor);
}

test('a page made from the template is published and drawn with the template\'s presets', async ({ page }) => {
  await page.goto(EDITOR);
  await page.locator('[data-fl-new-page] [data-action="menu"]').click();
  await page.locator('[data-fl-new-page] [role="menuitem"]', { hasText: 'In Pages' }).click();
  await page.waitForURL(/\/entries\/pages\//);
  await expect(page.locator('[data-fl-page-template]').first()).toContainText('Linked to Fixture landing');
  await page.locator('#title').fill('Linked by spec');
  await page.locator('#enabled').click();
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.locator('#notifications')).toContainText('Entry saved');

  const site = await page.context().newPage();
  expect((await site.goto('/linked-by-spec'))?.status()).toBe(200);
  expect(await secondBand(site)).not.toBe('rgba(0, 0, 0, 0)');
});

test('a preset changed in the template reaches the linked pages', async ({ page }) => {
  const site = await page.context().newPage();
  await site.goto('/fixture-linked');
  const before = await secondBand(site);

  await page.goto(EDITOR);
  await page.locator('.fl-te__section').nth(1).locator('> .fl-te__row .fl-te__preset [data-select-trigger]').click();
  await page.locator('[data-select-menu] [role="option"]', { hasText: 'Space above' }).first().click();
  await page.locator('[data-action="save"]').click();
  await expect(page.locator('.fl-te__status')).toHaveText('Saved.');
  await site.goto('/fixture-linked');
  expect(await secondBand(site)).not.toBe(before);
});

test('Detach frees the page and keeps its look; a template made from it links it again', async ({ page }) => {
  page.on('dialog', (dialog) => void dialog.accept());
  await page.goto('/admin/entries/pages');
  await page.locator('a', { hasText: 'Linked by spec' }).first().click();
  const site = await page.context().newPage();
  await site.goto('/linked-by-spec');
  const look = await secondBand(site);

  await page.locator('[data-fl-page-action="detach"]').click();
  await expect(page.locator('[data-fl-page-template="free"]')).toBeVisible();
  await expect(page.locator('[data-attribute="fl_sections_engine"] .btn.dashed')).toBeVisible();
  await site.goto('/linked-by-spec');
  expect(await secondBand(site)).toBe(look);

  await page.locator('[data-fl-page-template-name]').fill('Made from a page');
  await page.locator('[data-fl-page-action="template"]').click();
  await expect(page.locator('[data-fl-page-template]').first()).toContainText('Linked to Made from a page');
  await page.goto('/admin/fields-library/templates');
  await expect(page.locator('[data-template="made-from-a-page"]')).toContainText('2 Sections, 3 blocks');
});
