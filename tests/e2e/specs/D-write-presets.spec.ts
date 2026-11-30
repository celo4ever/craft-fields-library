import { expect, test, type Page } from '@playwright/test';

// D write-mode specs (P4-CONTRACTS §7.2, §7.4; EI N2–N5, N7, E3, E60): create, duplicate, delete (blocked
// and allowed), import dry run and review, through the presets pages. They write Project Config and the DB,
// so the orchestrator runs them between `tests/e2e/scripts/db.sh snapshot` and `restore`. The review steps
// need the reviews table (created by the plugin's Install migration).
//
// The listing pages are reached through their action URLs until PresetsCpController::cpUrlRules() is merged;
// set FL_E2E_PRETTY=1 afterwards to use admin/fields-library/presets/<component>.

test.describe.configure({ mode: 'serial' });

const pretty = process.env.FL_E2E_PRETTY === '1';
const API = '/admin/fields-library/api';
const STAMP = Date.now().toString(36);
const HANDLE = `e2e-hero-${STAMP}`;

/**
 * @pre none.
 * @post Returns the URL of component's preset grid.
 */
function gridUrl(component: string): string {
  return pretty ? `/admin/fields-library/presets/${component}` : `/admin/actions/fields-library/presets-cp/component?component=${component}`;
}

/**
 * @pre the grid of the card's component is open.
 * @post The action `key` of the card of preset handle was chosen from its menu.
 */
async function cardAction(page: Page, handle: string, key: string): Promise<void> {
  const card = page.locator(`[data-preset="${handle}"]`);
  await card.locator('[data-action="menu"]').click();
  await card.locator(`[data-menu-item="${key}"]`).click();
}

/**
 * @pre page is logged in.
 * @post Returns the stored preset of component with handle, or null.
 */
async function presetByHandle(page: Page, component: string, handle: string): Promise<{ uid: string; name: string; handle: string; variant: string } | null> {
  const response = await page.request.get(`${API}/presets?component=${component}&handle=${handle}`, { headers: { Accept: 'application/json' } });
  const body = (await response.json()) as { data?: Array<{ uid: string; name: string; handle: string; variant: string }> };
  return body.data?.[0] ?? null;
}

test('create: a new preset from a variant opens in the editor (N2, E3)', async ({ page }) => {
  await page.goto(gridUrl('hero'));
  await page.locator('[data-action="new"]').click();
  const dialog = page.locator('[role="dialog"]');
  await dialog.locator('input[data-field="name"]').fill(`E2E Hero ${STAMP}`);
  await dialog.locator('input[data-field="handle"]').fill('split');
  await expect(dialog).toContainText('already uses this handle');
  await dialog.locator('input[data-field="handle"]').fill(HANDLE);
  await dialog.locator('[data-action="create"]').click();
  await page.waitForURL(/\/admin\/fields-library\/presets\/hero\/[0-9a-f-]{36}/);
  await expect(page.locator('.fl-ed-header__handle')).toHaveText(HANDLE);
  const stored = await presetByHandle(page, 'hero', HANDLE);
  expect(stored?.name).toBe(`E2E Hero ${STAMP}`);
});

test('duplicate: a copy with a free handle appears in the grid (N3)', async ({ page }) => {
  await page.goto(gridUrl('hero'));
  await cardAction(page, HANDLE, 'duplicate');
  const dialog = page.locator('[role="dialog"]');
  await expect(dialog.locator('input[data-field="handle"]')).toHaveValue(`${HANDLE}-copy`);
  await dialog.locator('[data-action="save-details"]').click();
  await expect(page.locator(`[data-preset="${HANDLE}-copy"]`)).toBeVisible();
  await expect(page.locator('[data-fl-notice]')).toContainText('a copy of');
});

test('rename and default: the details are saved with the preset version (E3, E60, N12)', async ({ page }) => {
  await page.goto(gridUrl('hero'));
  await cardAction(page, `${HANDLE}-copy`, 'details');
  const dialog = page.locator('[role="dialog"]');
  await dialog.locator('input[data-field="name"]').fill(`E2E Hero copy ${STAMP}`);
  await dialog.locator('[data-action="save-details"]').click();
  await expect(page.locator(`[data-preset="${HANDLE}-copy"] h3`)).toHaveText(`E2E Hero copy ${STAMP}`);

  await cardAction(page, `${HANDLE}-copy`, 'default');
  await expect(page.locator(`[data-preset="${HANDLE}-copy"] [data-badge="default"]`)).toBeVisible();
  await cardAction(page, `${HANDLE}-copy`, 'default');
  await expect(page.locator(`[data-preset="${HANDLE}-copy"] [data-badge="default"]`)).toHaveCount(0);
});

test('delete is blocked for a preset that content uses (owner decision §0.1.4)', async ({ page }) => {
  await page.goto(gridUrl('hero'));
  await cardAction(page, 'split', 'delete');
  const dialog = page.locator('[role="alertdialog"]');
  await expect(dialog.locator('[data-fl-delete-blocked]')).toBeVisible();
  await expect(dialog.locator('[data-action="confirm-delete"]')).toHaveCount(0);
  const split = await presetByHandle(page, 'hero', 'split');
  const refused = await page.evaluate(
    async ({ uid, api }) => {
      const token = (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue;
      const r = await fetch(`${api}/presets/${uid}/delete`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: '{}' });
      return { status: r.status, body: await r.json() };
    },
    { uid: split!.uid, api: API },
  );
  expect(refused.status).toBe(409);
  expect(refused.body.errors[0].code).toBe('in_use');
  expect(refused.body.data.content.length).toBeGreaterThan(0);
  expect(await presetByHandle(page, 'hero', 'split')).not.toBeNull();
});

test('delete is blocked for the default style preset while presets fall back to it (P4-CONTRACTS §11)', async ({ page }) => {
  await page.goto(gridUrl('button-style'));
  await cardAction(page, 'primary', 'delete');
  const dialog = page.locator('[role="alertdialog"]');
  await expect(dialog.locator('[data-fl-delete-blocked]')).toBeVisible();
  await expect(dialog.locator('[data-usage-type="preset"] [data-usage-via="default"]').first()).toContainText('default style');
  await expect(dialog.locator('[data-fl-usage-default]')).toContainText('the button-style default');
  await expect(dialog.locator('[data-action="confirm-delete"]')).toHaveCount(0);
  const primary = await presetByHandle(page, 'button-style', 'primary');
  const refused = await page.evaluate(
    async ({ uid, api }) => {
      const token = (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue;
      const r = await fetch(`${api}/presets/${uid}/delete`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: '{}' });
      return { status: r.status, body: await r.json() };
    },
    { uid: primary!.uid, api: API },
  );
  expect(refused.status).toBe(409);
  expect(refused.body.errors[0].code).toBe('in_use');
  const implicit = (refused.body.data.presets as Array<{ uid: string; component: string; handle: string; via: string }>).filter((user) => user.via === 'default');
  expect(implicit.length).toBeGreaterThan(0);
  expect(Object.keys(implicit[0]!)).toEqual(expect.arrayContaining(['uid', 'component', 'handle', 'via']));
  expect(await presetByHandle(page, 'button-style', 'primary')).not.toBeNull();
});

test('default: removing it from the default button style is refused while presets fall back to it (block and list)', async ({ page }) => {
  await page.goto(gridUrl('button-style'));
  await cardAction(page, 'primary', 'default');
  const notice = page.locator('[data-fl-notice]');
  await expect(notice).toContainText('stays the default');
  await expect(notice).toContainText('Make another button-style preset the default first.');
  await expect(notice.locator('[data-usage-via="default"]').first()).toContainText('default style');
  await expect(notice.locator('[data-fl-usage-default]')).toContainText('the button-style default');
  await expect(page.locator('[data-preset="primary"] [data-badge="default"]')).toBeVisible();
  const primary = await presetByHandle(page, 'button-style', 'primary');
  const refused = await page.evaluate(
    async ({ uid, api }) => {
      const token = (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue;
      const r = await fetch(`${api}/presets/${uid}`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify({ isDefault: false }) });
      return { status: r.status, body: await r.json() };
    },
    { uid: primary!.uid, api: API },
  );
  expect(refused.status).toBe(409);
  expect(refused.body.errors[0]).toMatchObject({ path: 'isDefault', code: 'in_use' });
  expect((refused.body.data.presets as Array<{ via: string }>).every((user) => user.via === 'default')).toBe(true);
  expect(refused.body.data.presets.length).toBeGreaterThan(0);
  expect(await presetByHandle(page, 'button-style', 'primary')).toMatchObject({ isDefault: true });
});

test('delete is allowed for unused presets (N4)', async ({ page }) => {
  await page.goto(gridUrl('hero'));
  for (const handle of [`${HANDLE}-copy`, HANDLE]) {
    await cardAction(page, handle, 'delete');
    const dialog = page.locator('[role="alertdialog"]');
    await expect(dialog.locator('[data-action="confirm-delete"]')).toBeEnabled();
    await dialog.locator('[data-action="confirm-delete"]').click();
    await expect(page.locator(`[data-preset="${handle}"]`)).toHaveCount(0);
    expect(await presetByHandle(page, 'hero', handle)).toBeNull();
  }
});

test('import: a dry run shows the report and writes nothing (N5)', async ({ page }) => {
  const split = await presetByHandle(page, 'hero', 'split');
  await page.goto(gridUrl('hero'));
  await page.locator('[data-action="import"]').click();
  const dialog = page.locator('[role="dialog"]');
  const payload = { presets: [{ component: 'hero', variant: split!.variant, handle: `e2e-import-${STAMP}`, name: 'E2E import', settings: {} }] };
  await dialog.locator('textarea[data-field="payload"]').fill(JSON.stringify(payload));
  await dialog.locator('[data-action="dry-run"]').click();
  await expect(dialog.locator('[data-fl-report]')).toContainText('Dry run');
  await expect(dialog.locator('[data-fl-report]')).toContainText(`e2e-import-${STAMP}`);
  await expect(dialog.locator('[data-action="apply-import"]')).toBeEnabled();
  expect(await presetByHandle(page, 'hero', `e2e-import-${STAMP}`)).toBeNull();
  await dialog.locator('[data-action="close-dialog"]').click();
});

test('review: mark for review and resolve, from the grid and the editor (N7, E112)', async ({ page }) => {
  await page.goto(gridUrl('hero'));
  await cardAction(page, 'centered', 'review');
  const dialog = page.locator('[role="dialog"]');
  await dialog.locator('textarea[data-field="note"]').fill(`E2E note ${STAMP}`);
  await dialog.locator('[data-action="open-review"]').click();
  await expect(page.locator('[data-preset="centered"] [data-badge="review-open"]')).toBeVisible();

  const centered = await presetByHandle(page, 'hero', 'centered');
  await page.goto(`/admin/fields-library/presets/hero/${centered!.uid}`);
  await page.locator('[data-fl-review-button] > button').click();
  const form = page.locator('[data-fl-review-form]');
  await expect(form).toContainText('Marked for review');
  await expect(form.locator('textarea[data-field="note"]')).toHaveValue(`E2E note ${STAMP}`);
  await form.locator('[data-action="resolve-review"]').click();
  await expect(page.locator('[data-fl-review-button]')).toContainText('Review resolved.');

  const reviews = await page.request.get(`${API}/reviews?status=open`, { headers: { Accept: 'application/json' } });
  const open = ((await reviews.json()) as { data: Array<{ presetUid: string }> }).data;
  expect(open.some((review) => review.presetUid === centered!.uid)).toBe(false);
});
