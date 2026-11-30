import { expect, test } from '@playwright/test';

test('the CP opens logged in', async ({ page }) => {
  await page.goto('/admin/dashboard');
  await expect(page).not.toHaveURL(/login/);
  await expect(page.locator('#global-sidebar')).toBeVisible();
});
