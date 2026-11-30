import { expect, test, type Locator, type Page } from '@playwright/test';

// The Timeline (docs/specs/TIMELINE.md) on the fixture site's /fixture-kit, on its Alternating preset with four events:
// an ordered list along a line, its events on both sides of the line from md and on one side on phones, each marker
// centred on the line. READ-ONLY.

const EVENTS = ['2016', '2019', '2022', '2024'];

/**
 * @pre /fixture-kit is open.
 * @post Returns the Timeline's list, its line and the centre of the line, in px from the viewport's left.
 */
async function timeline(page: Page): Promise<{ list: Locator; line: number }> {
  const list = page.locator('ol').filter({ has: page.locator('li', { hasText: 'The studio opens' }) });
  await expect(list).toBeVisible();
  const track = list.locator('xpath=preceding-sibling::div[@aria-hidden="true"]');
  const box = (await track.boundingBox())!;
  return { list, line: box.x + box.width / 2 };
}

for (const width of [1280, 375]) {
  test(`its events read in order along the line, each marker on it, at ${width} px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/fixture-kit');
    const { list, line } = await timeline(page);
    const items = list.locator(':scope > li');

    await expect(items).toHaveCount(4);
    for (const [i, when] of EVENTS.entries()) {
      const item = items.nth(i);
      await expect(item.locator(':scope > p')).toHaveText(when);
      const marker = (await item.locator(':scope > span[aria-hidden="true"]').boundingBox())!;
      expect(Math.abs(marker.x + marker.width / 2 - line), `${when}: its marker on the line`).toBeLessThan(1.5);
      const card = (await item.locator(':scope > div').boundingBox())!;
      if (width === 1280) {
        // From md, odd events lie left of the line and even ones right of it.
        expect(i % 2 === 0 ? card.x + card.width <= line : card.x >= line, `${when}: on its side`).toBe(true);
      } else {
        expect(card.x > line, `${when}: right of the line on a phone`).toBe(true);
      }
    }
  });
}
