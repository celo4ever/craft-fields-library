import { expect, test } from '@playwright/test';

// Page templates (docs/specs/PAGE-TEMPLATES.md §4.3), WRITES Project Config: run only between the fixture checkout's
// db.sh snapshot and db.sh restore. A new template is named (its handle following), given a Section and a Hero, saved,
// found again at its own address after a reload, then deleted from the list.
const LIST = '/admin/fields-library/templates';

test('a new template: named, a Section and a block added, saved, reloaded at its address, then deleted', async ({ page }) => {
  await page.goto(`${LIST}/new`);
  await page.locator('#fl-te-name').fill('Spec template');
  await expect(page.locator('#fl-te-handle')).toHaveValue('spec-template');
  await page.locator('[data-action="add-section"]').click();
  await expect(page.locator('.fl-te__section')).toHaveCount(1);
  await page.locator('[data-action="add-block"]').click();
  await page.locator('.fl-tb__choice[data-component="hero"]').click();
  await expect(page.locator('.fl-te__module')).toHaveCount(1);
  await page.locator('[data-action="save"]').click();
  await expect(page.locator('.fl-te__status')).toHaveText('Saved.');
  await expect(page).toHaveURL(/\/templates\/[0-9a-f-]{36}$/);

  await page.reload();
  await expect(page.locator('#fl-te-name')).toHaveValue('Spec template');
  await expect(page.locator('.fl-te__module[data-component="hero"]')).toHaveCount(1);

  await page.goto(LIST);
  await page.locator('[data-template="spec-template"] [data-action="delete"]').click();
  await page.locator('[data-action="confirm-delete"]').click();
  await expect(page.locator('[data-template="spec-template"]')).toHaveCount(0);
  await page.reload();
  await expect(page.locator('[data-template="spec-template"]')).toHaveCount(0);
});
