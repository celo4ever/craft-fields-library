import { expect, test, type Page } from '@playwright/test';

// The preset editor in context (docs/specs/PAGE-TEMPLATES.md §4.4), READ-ONLY: nothing here saves. The editor opened on the
// fixture template's Hero draws the whole page around it, an edit reaches the live block at once and after the server
// render, another block clicked opens its preset in the same page, «View in context» lists the template and the pages
// that use the preset, and a real page draws around its own block with its own content.
const HERO_SPLIT = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const EDITOR = `/admin/fields-library/presets/hero/${HERO_SPLIT}`;
const TEMPLATE = 'c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const HERO_SLOT = 'c0ffee02-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const CTA_SLOT = 'c0ffee05-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const CTA_PRESET = '1a194a03-e0da-4669-b744-af57b030444d';
const IN_TEMPLATE = `${EDITOR}?context=template:${TEMPLATE}&slot=${HERO_SLOT}`;

/**
 * @pre none.
 * @post Returns the preset writes and the console errors the page makes from now on.
 */
function watch(page: Page): { writes: string[]; problems: string[] } {
  const writes: string[] = [];
  const problems: string[] = [];
  page.on('request', (request) => {
    if (request.method() === 'POST' && /\/api\/presets/.test(request.url())) {
      writes.push(request.url());
    }
  });
  page.on('console', (message) => {
    if (message.type() === 'error' || message.text().includes('Preview reconcile')) {
      problems.push(`${message.type()}: ${message.text()}`);
    }
  });
  page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
  return { writes, problems };
}

/**
 * @pre the editor page is open.
 * @post The preview frame's bridge reported ready.
 */
async function frameReady(page: Page): Promise<void> {
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => window.localStorage.setItem('fields-library:reconcile', '1'));
});

test('draws the template\'s whole page around its Hero, which alone carries the editor\'s hooks', async ({ page }) => {
  const { writes, problems } = watch(page);
  await page.goto(IN_TEMPLATE);
  await frameReady(page);
  await expect(page.locator('[data-fl-context]')).toContainText('Template: Fixture landing');
  await expect(page.locator('[data-action="exit-context"]')).toHaveAttribute('href', new RegExp(`/presets/hero/${HERO_SPLIT}$`));
  const frame = page.frameLocator('iframe[data-fl-frame]');
  await expect(frame.locator(`[data-fl-stage][data-fl-slot="${HERO_SLOT}"] [data-fl-component="hero"]`)).toHaveCount(1);
  await expect(frame.locator('[data-fl-block-component="feature"], [data-fl-block-component="cta"]')).toHaveCount(2);
  // The Hero sits inside its Section's wrapper: every hooked element of the page is the stage's.
  const staged = await frame.locator('[data-fl-stage] [data-fl-node]').count();
  expect(staged).toBeGreaterThan(0);
  await expect(frame.locator('[data-fl-node]')).toHaveCount(staged);
  await expect(frame.locator('nav').first()).toBeVisible();
  await expect(frame.locator('footer').first()).toBeAttached();
  expect(writes).toEqual([]);
  expect(problems).toEqual([]);
});

test('an edit reaches the live block at once and after the server render, and leaves the other blocks alone', async ({ page }) => {
  const { writes, problems } = watch(page);
  await page.goto(IN_TEMPLATE);
  await frameReady(page);
  const frame = page.frameLocator('iframe[data-fl-frame]');
  const title = frame.locator('[data-fl-stage] [data-fl-node="heading.title"]');
  const cta = frame.locator('[data-fl-block-component="cta"]');
  const ctaBefore = await cta.innerHTML();
  await title.click();
  await page.locator('#fl-ed-panel [data-section="typography"] button').first().click();
  await expect(title).not.toHaveClass(/(^|\s)text-center(\s|$)/);
  await page.locator('#fl-ed-panel [data-group="textAlign"] [data-value="center"]').first().click();
  await expect(title).toHaveClass(/(^|\s)text-center(\s|$)/, { timeout: 500 });
  await page.waitForTimeout(1_200);
  await expect(title).toHaveClass(/(^|\s)text-center(\s|$)/);
  await expect(frame.locator('[data-fl-stage] [data-fl-component="hero"]')).toHaveCount(1);
  expect(await cta.innerHTML()).toBe(ctaBefore);
  await expect(page.locator('[data-fl-preview] [role="alert"]')).toHaveCount(0);
  expect(writes).toEqual([]);
  expect(problems).toEqual([]);
});

test('another block clicked opens its own preset in the same page', async ({ page }) => {
  const { writes } = watch(page);
  await page.goto(IN_TEMPLATE);
  await frameReady(page);
  const frame = page.frameLocator('iframe[data-fl-frame]');
  await frame.locator('[data-fl-block-component="cta"]').locator('h1, h2, h3, p').first().click();
  const notice = page.locator('[data-fl-elsewhere]');
  await expect(notice).toContainText(/^CTA · .+ is another preset\./);
  const link = notice.locator('[data-action="edit-elsewhere"]');
  await expect(link).toHaveAttribute('href', new RegExp(`/presets/cta/${CTA_PRESET}\\?context=template%3A${TEMPLATE}&slot=${CTA_SLOT}$`));
  await link.click();
  await frameReady(page);
  await expect(page.locator('[data-fl-context]')).toContainText('Template: Fixture landing');
  await expect(page.frameLocator('iframe[data-fl-frame]').locator(`[data-fl-stage][data-fl-slot="${CTA_SLOT}"] [data-fl-component="cta"]`)).toHaveCount(1);
  expect(writes).toEqual([]);
});

test('«View in context» lists the template and the pages that use the preset, and opens a real page around its own block', async ({ page }) => {
  const { writes, problems } = watch(page);
  await page.goto(EDITOR);
  await frameReady(page);
  const menu = page.locator('[data-fl-contexts]');
  await menu.locator('[data-action="menu"]').click();
  const items = menu.locator('[role="menuitem"]');
  await expect(items.first()).toHaveText('Template: Fixture landing');
  const pages = menu.locator('[role="menuitem"]', { hasText: /^Page: / });
  await expect(pages.first()).toBeVisible();
  await pages.first().click();
  await frameReady(page);
  await expect(page).toHaveURL(/context=entry%3A\d+&slot=\d+/);
  await expect(page.locator('[data-fl-context]')).toContainText('Page: ');
  const frame = page.frameLocator('iframe[data-fl-frame]');
  await expect(frame.locator('[data-fl-stage] [data-fl-component="hero"]')).toHaveCount(1);
  await expect(frame.locator('[data-fl-stage] [data-fl-node="heading.title"]').first()).not.toBeEmpty();

  await page.locator('[data-fl-contexts] [data-action="menu"]').click();
  await expect(page.locator('[data-fl-contexts] [role="menuitem"]').first()).toHaveText('The preset alone');
  await page.keyboard.press('Escape');
  expect(writes).toEqual([]);
  expect(problems).toEqual([]);
});

test('an address whose page no longer holds the preset there opens the preset alone, and says so', async ({ page }) => {
  await page.goto(`${EDITOR}?context=template:${TEMPLATE}&slot=${CTA_SLOT}`);
  await frameReady(page);
  await expect(page.locator('[data-fl-context]')).toHaveCount(0);
  await expect(page.getByText('shows the preset alone')).toBeVisible();
});
