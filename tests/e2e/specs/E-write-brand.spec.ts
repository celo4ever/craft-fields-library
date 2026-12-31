import { execFileSync } from 'node:child_process';
import { expect, retryNetworkChanges, serveRemoteCopies, test, type Page } from '../test';
import { pick } from '../select-menu';
import { siteRoot } from '../site';

// Brand v2 save (docs/specs/P4-BRAND.md §5, §7), WRITES: it saves a brand change through the page, checks it
// persisted and reached _fl-brand.css, then saves the original brand back. Run by the orchestrator, with the
// BrandController::cpUrlRules() merged into BaseFields, around a DB snapshot. Project Config YAML and the CSS
// file are files, not DB: the final restore saves the original brand back, which rewrites both as they were
// (project.yaml's dateModified moves).

test.describe.configure({ mode: 'serial' });

const PAGE = '/admin/fields-library/brand';

/**
 * @pre DDEV runs the site.
 * @post Returns the site's generated brand CSS as the container sees it.
 */
function brandCss(): string {
  return execFileSync('ddev', ['exec', 'cat', 'src/css/_fl-brand.css'], { cwd: siteRoot, encoding: 'utf8' });
}

/**
 * @pre the Brand page is open.
 * @post Returns its boot data.
 */
async function boot(page: Page): Promise<{ brand: Record<string, unknown>; version: string; urls: { api: string }; csrfToken: string }> {
  return JSON.parse((await page.locator('#fl-brand').getAttribute('data-boot')) ?? '{}');
}

let original: Record<string, unknown> | null = null;

test.afterAll(async ({ browser }) => {
  if (original === null) {
    return;
  }
  const page = await browser.newPage();
  await serveRemoteCopies(page.context());
  retryNetworkChanges(page.context());
  await page.goto(PAGE);
  const data = await boot(page);
  const status = await page.evaluate(
    async ({ url, token, brand, expectedVersion }) => (await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify({ brand, expectedVersion }) })).status,
    { url: `${data.urls.api}/brand`, token: data.csrfToken, brand: original, expectedVersion: data.version },
  );
  expect(status).toBe(200);
  const neutral = (original.colors as { slug: string; hex: string }[]).find((c) => c.slug === 'neutral-500')?.hex;
  await expect.poll(() => brandCss()).toContain(`--fl-neutral-500: ${neutral};`);
  await page.close();
});

test('saves a colour, clears dirty only after the response, and writes the CSS with the 300 stops', async ({ page }) => {
  await page.goto(PAGE);
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
  const data = await boot(page);
  original = data.brand;

  await page.locator('#fl-brand-neutral-hex').fill('aa5500');
  await expect(page.locator('[data-dirty]')).toBeVisible();
  const response = page.waitForResponse((r) => r.url().endsWith('/api/brand') && r.request().method() === 'POST');
  await page.locator('[data-action="save"]').click();
  const saved = await (await response).json();
  expect({ ok: saved.ok, warnings: saved.warnings ?? [] }, 'the save writes the Brand and its CSS, with no warning').toEqual({ ok: true, warnings: [] });
  await expect(page.locator('[data-fl-toast]')).toBeVisible();
  await expect(page.locator('[data-dirty]')).toHaveCount(0);

  await page.reload();
  await expect(page.locator('#fl-brand-neutral-hex')).toHaveValue('aa5500');
  await expect.poll(() => brandCss()).toContain('--fl-neutral-500: #aa5500;');
  expect(brandCss()).toContain('--fl-neutral-300:');
  expect(brandCss()).not.toMatch(/\d{4}-\d{2}-\d{2} \d{2}:\d{2}/);
});

test('saves a timing token from the Motion tab\'s Rhythm block and writes it to the CSS, which an «Only what changes» node reads', async ({ page }) => {
  await page.goto(PAGE);
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
  original ??= (await boot(page)).brand;

  await page.getByRole('tab', { name: 'Motion' }).click();
  // The detailed choices and timing tokens are folded until opened.
  const details = page.locator('[data-fold="motion-details"] > .fl-brand-fold__heading > .fl-brand-fold__head');
  if ((await details.getAttribute('aria-expanded')) !== 'true') {
    await details.click();
  }
  await page.locator('[data-motion-group="rhythm"] [data-fold="timing-tokens"] .fl-brand-fold__head').click();
  await page.locator('#fl-brand-timing-fast').fill('150');
  await expect(page.locator('[data-timing-token="fast"] [data-action="timing-library"]')).toBeVisible();
  const response = page.waitForResponse((r) => r.url().endsWith('/api/brand') && r.request().method() === 'POST');
  await page.locator('[data-action="save"]').click();
  expect((await (await response).json()).ok).toBe(true);

  await page.reload();
  await page.getByRole('tab', { name: 'Motion' }).click();
  const detailsAgain = page.locator('[data-fold="motion-details"] > .fl-brand-fold__heading > .fl-brand-fold__head');
  if ((await detailsAgain.getAttribute('aria-expanded')) !== 'true') {
    await detailsAgain.click();
  }
  await page.locator('[data-motion-group="rhythm"] [data-fold="timing-tokens"] .fl-brand-fold__head').click();
  await expect(page.locator('#fl-brand-timing-fast')).toHaveValue('150');
  // The variable the transition «Only what changes» names at Brand fast (S-motion's /fixture-motions hover).
  await expect.poll(() => brandCss()).toContain('--fl-duration-fast: 150ms;');
});

test('a linked font is measured when the Brand is saved: its fallback face is Arial sized to it, near what Capsize gives', async ({ page }) => {
  test.setTimeout(60_000);
  await page.goto(PAGE);
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
  original ??= (await boot(page)).brand;

  await page.locator('#fl-brand-tab-typography').click();
  await pick(page.locator('#fl-brand-font-principal-source'), 'link');
  await page.locator('#fl-brand-font-principal-link-name').fill('Lobster');
  await page.locator('#fl-brand-font-principal-url').fill('https://fonts.googleapis.com/css2?family=Lobster&display=swap');
  await page.locator('[data-action="save"]').click();
  await expect(page.locator('[data-fl-toast]')).toBeVisible({ timeout: 20_000 });

  await page.reload();
  const fonts = (await boot(page)).brand.fonts as { slug: string; fallback: { local: string; sizeAdjust: number; ascent: number; descent: number } | null }[];
  const fallback = fonts.find((f) => f.slug === 'principal')?.fallback;
  expect(fallback?.local).toBe('Arial');
  // Capsize's metrics give Lobster 87.93 %, 113.72 % and 28.43 %: a browser measures within a few points of them.
  expect(Math.abs((fallback?.sizeAdjust ?? 0) - 87.93)).toBeLessThan(5);
  expect(Math.abs((fallback?.ascent ?? 0) - 113.72)).toBeLessThan(8);
  expect(Math.abs((fallback?.descent ?? 0) - 28.43)).toBeLessThan(8);
  await expect.poll(() => brandCss()).toContain("font-family: 'Lobster Fallback';");
  expect(brandCss()).toContain(`size-adjust: ${fallback?.sizeAdjust}%;`);
  expect(brandCss()).toContain("--fl-font-principal: 'Lobster', 'Lobster Fallback', sans-serif;");
});

test('«Apply letter spacing to all styles» sets every text style\'s letter spacing in one change, written to the CSS', async ({ page }) => {
  await page.goto(PAGE);
  await expect(page.locator('[data-fl-brand]')).toBeVisible();
  original ??= (await boot(page)).brand;

  await page.locator('#fl-brand-tab-typography').click();
  await page.locator('#fl-brand-spacing-all').fill('-0.015');
  await page.locator('[data-action="apply-letter-spacing"]').click();
  for (const slug of ['h1', 'caption']) {
    await page.locator(`.fl-brand-ts[data-style="${slug}"] [data-action="toggle-style"]`).click();
    await expect(page.locator(`[data-style="${slug}"] [data-field="letterSpacings"]`)).toHaveValue('-0.015');
  }
  await page.locator('[data-action="save"]').click();
  await expect(page.locator('[data-fl-toast]')).toBeVisible();
  await expect(page.locator('[data-dirty]')).toHaveCount(0);

  await page.reload();
  const styles = (await boot(page)).brand.textStyles as { slug: string; letterSpacings: { base: number } }[];
  expect(styles.map((s) => s.letterSpacings.base)).toEqual(styles.map(() => -0.015));
  await expect.poll(() => brandCss()).toContain('--fl-text-h1-tracking: -0.015em;');
  expect(brandCss()).toContain('--fl-text-caption-tracking: -0.015em;');
});

test('a refused save keeps the page dirty and shows the error at its field', async ({ page }) => {
  await page.goto(PAGE);
  await page.locator('#fl-brand-tab-spacing').click();
  await page.locator('#fl-brand-spacing-md').fill('16');
  await page.locator('[data-action="save"]').click();
  await expect(page.locator('#fl-brand-spacing-md-desc')).toContainText('Use 0 or a number');
  await expect(page.locator('[data-dirty]')).toBeVisible();
});

test('Cmd/Ctrl+S saves, and an edit made in another tab is reported as a conflict', async ({ page, context }) => {
  await page.goto(PAGE);
  const other = await context.newPage();
  await other.goto(PAGE);
  await other.locator('#fl-brand-primary-role').fill('Changed elsewhere');
  await other.keyboard.press('ControlOrMeta+s');
  await expect(other.locator('[data-fl-toast]')).toBeVisible();

  await page.locator('#fl-brand-primary-role').fill('Changed here');
  await page.keyboard.press('ControlOrMeta+s');
  await expect(page.locator('[data-conflict]')).toBeVisible();
  await page.locator('[data-action="reload"]').click();
  await expect(page.locator('#fl-brand-primary-role')).toHaveValue('Changed elsewhere');
  await other.close();
});
