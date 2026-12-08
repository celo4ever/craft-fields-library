import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';

// The licence lock (docs/guide/reference/compatibility.md § Your licence, src/licence/DesignAccess.php), WRITES Craft's
// cache and an entry: run only between the fixture checkout's db.sh snapshot and db.sh restore. It simulates an
// unlicensed production as Craft keeps it, the plugin's licence info at trial and the domain not one Craft lets plugins
// be tried on, then checks that the design tools are read-only with the notice, a design write answers 403 unlicensed,
// and the site and content editing keep working. Both cache values are written back after it, or deleted again where
// Craft had none.
const here = dirname(fileURLToPath(import.meta.url));
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(here, '../../../../..');
const SITE_URL = process.env.FL_E2E_BASE_URL ?? 'https://fields-library.ddev.site';
const HOST = new URL(SITE_URL).hostname;
const TEXT_CENTER = '1a194a03-e0da-4669-b744-af57b030444d';

/**
 * @pre DDEV runs the site; code is PHP after the opening tag.
 * @post Returns the trimmed output of code run with Craft's console app booted.
 */
function craftPhp(code: string): string {
  const php = `<?php\nrequire '/var/www/html/bootstrap.php';\n$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';\n${code}\n`;
  return execFileSync('ddev', ['exec', 'php'], { cwd: siteRoot, input: php, encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'] }).trim();
}

let saved = '';

test.beforeAll(() => {
  // A key Craft has not cached stays absent: a testable domain absent is allowed, written as false it is not.
  saved = craftPhp(`$c = Craft::$app->getCache(); $k = 'editionTestableDomain@${HOST}'; echo json_encode(['info' => $c->exists('licenseInfo') ? $c->get('licenseInfo') : null, 'testable' => $c->exists($k) ? $c->get($k) : null]);`);
  craftPhp(`$c = Craft::$app->getCache(); $i = $c->get('licenseInfo') ?: []; $i['plugin-fields-library'] = ['id' => null, 'edition' => 'standard', 'status' => 'trial']; $c->set('licenseInfo', $i, 31536000); $c->set('editionTestableDomain@${HOST}', 0, 31536000);`);
});

test.afterAll(() => {
  if (saved !== '') {
    craftPhp(`$w = json_decode(${JSON.stringify(saved)}, true); $c = Craft::$app->getCache(); $k = 'editionTestableDomain@${HOST}'; $w['info'] === null ? $c->delete('licenseInfo') : $c->set('licenseInfo', $w['info'], 31536000); $w['testable'] === null ? $c->delete($k) : $c->set($k, $w['testable'], 31536000);`);
  }
});

/**
 * @pre page is logged in to the CP.
 * @post page shows path; Craft's own licensing screen, which an unlicensed production shows once a day, is passed as an
 *       admin passes it, by its continue link once its countdown ends.
 */
async function open(page: Page, path: string): Promise<void> {
  await page.goto(path);
  // The screen is a page of its own; once passed, the CP keeps only Craft's licensing banner.
  if ((await page.title()).includes('License purchase required')) {
    await page.getByText('Continue to the control panel', { exact: true }).click({ timeout: 60_000 });
    await page.goto(path);
  }
}

test('makes the design tools read-only with a notice on an unlicensed production, the site and content untouched', async ({ page }) => {
  test.setTimeout(180_000);
  const notice = page.locator('[data-fl-licence-notice]');

  await open(page, `/admin/fields-library/presets/cta/${TEXT_CENTER}`);
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(notice).toContainText('Fields Library isn’t licensed for this site');
  await expect(notice.locator('a')).toHaveAttribute('href', /\/admin\/plugin-store\/fields-library$/);
  await expect(page.locator('[data-action="save"]')).toHaveCount(0);

  const write = await page.evaluate(async (uid) => {
    const response = await fetch(`/admin/fields-library/api/presets/${uid}`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue },
      body: JSON.stringify({ name: 'Unlicensed' }),
    });
    return [response.status, ((await response.json()) as { errors?: Array<{ code: string }> }).errors?.[0]?.code];
  }, TEXT_CENTER);
  expect(write).toEqual([403, 'unlicensed']);

  for (const path of ['/admin/fields-library/presets', '/admin/fields-library/templates', '/admin/fields-library/imports', '/admin/fields-library/brand']) {
    await open(page, path);
    await expect(notice, path).toBeVisible();
  }

  expect((await page.request.get(`${SITE_URL}/fixture-kit`)).status()).toBe(200);

  const entry = craftPhp(`echo craft\\elements\\Entry::find()->uri('fixture-contact')->status(null)->one()?->getCpEditUrl();`);
  await open(page, new URL(entry).pathname);
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.locator('#notifications')).toContainText(/saved/i);
});
