import { expect, test, type Locator } from '@playwright/test';

// The Countdown (docs/specs/COUNTDOWN.md, resources/runtime/HOOKS.md §16) on the fixture site's /fixture-motion: one
// running thirty days from the seed, which ticks and whose pause control stops it (WCAG 2.2.2), and one that ended in
// 2020, which the server marks ended. READ-ONLY.

/**
 * @pre the block is on the page.
 * @post Returns the number its seconds unit shows.
 */
async function seconds(block: Locator): Promise<string> {
  return (await block.locator('[data-fl-countdown-unit="seconds"]').textContent()) ?? '';
}

test('a running countdown ticks every second, in a timer, its pause control showing', async ({ page }) => {
  await page.goto('/fixture-motion');
  const block = page.locator('[data-fl-countdown]').filter({ hasText: 'Thirty days left' });
  await expect(block).not.toHaveAttribute('data-fl-ended');
  await expect(block.locator('[role="timer"] [data-fl-countdown-unit]')).toHaveCount(4);
  const days = Number(await block.locator('[data-fl-countdown-unit="days"]').textContent());
  expect(days).toBeGreaterThanOrEqual(1);
  expect(days).toBeLessThanOrEqual(30);

  const before = await seconds(block);
  await expect.poll(() => seconds(block), { timeout: 2500 }).not.toBe(before);
  await expect(block.locator('button[data-fl-countdown-control]')).toBeVisible();
  await expect(block.locator('button[data-fl-countdown-control]')).toHaveAccessibleName('Pause countdown');
});

test('its pause control stops it and starts it again, by pointer and by keyboard', async ({ page }) => {
  await page.goto('/fixture-motion');
  const block = page.locator('[data-fl-countdown]').filter({ hasText: 'Thirty days left' });
  const control = block.locator('button[data-fl-countdown-control]');

  await control.click();
  await expect(control).toHaveAttribute('aria-pressed', 'true');
  await expect(control).toHaveAttribute('data-fl-paused', '');
  const held = await seconds(block);
  await page.waitForTimeout(1500);
  expect(await seconds(block)).toBe(held);

  await control.focus();
  await page.keyboard.press('Enter');
  await expect(control).toHaveAttribute('aria-pressed', 'false');
  await expect.poll(() => seconds(block), { timeout: 2500 }).not.toBe(held);
});

test('a countdown that ended before the page loaded is marked by the server: its message shows, its units and pause control do not', async ({ page }) => {
  await page.goto('/fixture-motion');
  const block = page.locator('[data-fl-countdown]').filter({ hasText: 'A sale that has ended' });

  await expect(block).toHaveAttribute('data-fl-ended', '');
  await expect(block.getByText('The sale has ended. Thank you for coming.')).toBeVisible();
  await expect(block.locator('[role="timer"]')).toBeHidden();
  await expect(block.locator('button[data-fl-countdown-control]')).toHaveCount(0);
});
