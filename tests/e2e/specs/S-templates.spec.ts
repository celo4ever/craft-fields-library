import { expect, test } from '../test';

// Page templates (docs/specs/PAGE-TEMPLATES.md §4.2, §4.3), READ-ONLY: the list shows the fixture's template with its page's
// miniature; its page previews the whole page (the site's header, its two Sections and their blocks, the footer); a
// draft edit previews again, undo leaves the page clean, and nothing is saved.
const LIST = '/admin/fields-library/templates';
const UID = 'c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f';

test('the list shows the fixture template with its page\'s miniature and what it holds', async ({ page }) => {
  await page.goto(LIST);
  const card = page.locator('[data-template="fixture-landing"]');
  await expect(card).toContainText('2 Sections, 3 blocks');
  await expect(card.locator('iframe')).toHaveAttribute('src', new RegExp(`/templates/${UID}/preview$`));
  await expect(card.locator('.fl-tl__name')).toHaveAttribute('href', new RegExp(`/templates/${UID}$`));
});

test('a template\'s page previews its whole page, and a draft edit previews again without saving', async ({ page }) => {
  const writes: string[] = [];
  const previews: string[] = [];
  page.on('request', (request) => {
    if (request.method() === 'POST' && /\/api\/templates/.test(request.url())) {
      writes.push(request.url());
    }
    if (request.method() === 'POST' && /\/templates\/preview$/.test(request.url())) {
      previews.push(request.url());
    }
  });
  await page.goto(`${LIST}/${UID}`);
  const frame = page.frameLocator('iframe.fl-tp__frame');
  await expect(frame.locator('[data-fl-component="hero"]')).toBeVisible({ timeout: 20_000 });
  // The page's own elements: the frame adds scripts and the Brand's focus-ring templates, which render nothing.
  const order = await frame.locator('body').evaluate((body) =>
    [...body.children].filter((el) => el.tagName !== 'SCRIPT' && el.tagName !== 'TEMPLATE').map((el) => el.tagName.toLowerCase()),
  );
  expect(order).toEqual(['nav', 'section', 'section', 'footer']);
  await expect(frame.locator('section').nth(1).locator('[data-fl-component]')).toHaveCount(2);

  const before = previews.length;
  await page.locator('[data-action="add-block"]').first().click();
  await page.locator('.fl-tb__choice[data-component="cta"]').click();
  await expect(page.locator('.fl-te__module')).toHaveCount(4);
  await expect(page.locator('[data-action="save"]')).toHaveAttribute('data-dirty', '');
  await expect.poll(() => previews.length).toBeGreaterThan(before);
  await expect(frame.locator('[data-fl-component="cta"]')).toHaveCount(2);

  await page.locator('[data-action="undo"]').click();
  await expect(page.locator('.fl-te__module')).toHaveCount(3);
  await expect(page.locator('[data-action="save"][data-dirty]')).toHaveCount(0);
  expect(writes).toEqual([]);
});

test('a phone width previews the page at 390 px', async ({ page }) => {
  await page.goto(`${LIST}/${UID}`);
  const frame = page.locator('iframe.fl-tp__frame');
  await expect(page.frameLocator('iframe.fl-tp__frame').locator('[data-fl-component="hero"]')).toBeVisible({ timeout: 20_000 });
  await page.locator('[data-device="phone"]').click();
  await expect(page.locator('[data-device="phone"]')).toHaveAttribute('aria-pressed', 'true');
  await expect(frame).toHaveCSS('width', '390px');
});
