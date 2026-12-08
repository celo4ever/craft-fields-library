import { execFileSync } from 'node:child_process';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type APIRequestContext, type Locator, type Page } from '@playwright/test';
import { audit, report, type Finding } from '../a11y';

// Writes the forms plugin's submissions: run between tests/e2e/scripts/db.sh snapshot and restore (docs/specs/A11Y.md §6).
// Runs against the E2E fixture site (tests/e2e/README.md): Contact lives alone on /fixture-contact and the
// newsletter alone in the library footer of the fixture kit page (tests/e2e/scripts/seed-fixture-content.php —
// two pages, not one, so the newsletter's native-postback test keeps a stable render position across its
// redirect; see that script's own header). Sent end to end as a visitor sends them, over the site's own
// address (a page-reload answer redirects there): Contact and the newsletter by keyboard through Formie's Ajax,
// which announces its success in a live region in view (WCAG 4.1.3), and the newsletter through Formie's page-reload
// path, as without JavaScript, with its errors (3.3.1) and its success. Each submission is found saved by a token of
// its own, past Formie's spam guards, and Contact's notification reaches Mailpit once the queue runs.
const here = dirname(fileURLToPath(import.meta.url));
// The site under test: the fixture checkout the run points at, else the one this plugin sits in.
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(here, '../../../../..');

// The address a visitor opens the site at, same switch as playwright.config.ts's own baseURL, and DDEV's mail
// catcher, derived from it unless FL_E2E_MAILPIT_URL names another.
const SITE_URL = process.env.FL_E2E_BASE_URL ?? 'https://fields-library.ddev.site';
const MAILPIT_URL = process.env.FL_E2E_MAILPIT_URL ?? `http://${new URL(SITE_URL).hostname}:8025`;

const FORMS = 'form[data-formie-form]';

// The fixture forms' messages and Contact's notification, as Formie's own default wording has them.
const SUCCESS = 'Submission saved.';
const FAILURE = 'Couldn’t save submission due to errors.';
const SUBJECT = 'A new submission was made on "Contact"';

// A visitor's view: no session.
test.use({ baseURL: SITE_URL, storageState: { cookies: [], origins: [] }, actionTimeout: 10_000 });

/**
 * @pre DDEV runs the site.
 * @post Returns the trimmed output of `ddev <args>` run at the site's root.
 */
function ddev(...args: string[]): string {
  return execFileSync('ddev', args, { cwd: siteRoot, encoding: 'utf8', stdio: 'pipe' }).trim();
}

/**
 * @pre the forms plugin's spam settings exist.
 * @post Returns the seconds Formie's minimum-submit-time guard asks for (0 when it is off): a quicker submission is
 *       refused, silently, with the success shown all the same.
 */
function minimumSubmitTime(): number {
  return Number(ddev('mysql', '-N', '-e', 'SELECT IF(enableMinimumSubmitTime, minimumSubmitTime, 0) FROM formie_spam_settings LIMIT 1'));
}

/**
 * @pre token is alphanumeric.
 * @post Returns how many submissions not marked as spam hold the token.
 */
function saved(token: string): number {
  return Number(ddev('mysql', '-N', '-e', `SELECT COUNT(*) FROM formie_submissions WHERE isSpam = 0 AND isIncomplete = 0 AND content LIKE '%${token}%'`));
}

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded and its network is quiet.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

/**
 * @pre form is a Formie form whose script has started.
 * @post Resolves once the form has been open longer than seconds, as Formie counts it (formStartedAt).
 */
async function waitMinimumTime(page: Page, form: Locator, seconds: number): Promise<void> {
  const root = await form.elementHandle();
  await page.waitForFunction(([el, ms]) => {
    const started = Number((el as HTMLFormElement).querySelector<HTMLInputElement>('[name="formStartedAt"]')?.value);
    return started > 0 && Date.now() - started > ms;
  }, [root, seconds * 1000 + 250] as const, { timeout: seconds * 1000 + 10_000, polling: 100 });
}

/**
 * @pre form is open; values maps a field's name to the text a visitor types in it.
 * @post Each field holds its text, typed after the field took the focus.
 */
async function type(page: Page, form: Locator, values: Readonly<Record<string, string>>): Promise<void> {
  for (const [name, value] of Object.entries(values)) {
    await form.locator(`[name="${name}"]`).focus();
    await page.keyboard.type(value);
  }
}

/**
 * @pre form was submitted by Ajax.
 * @post Resolves once Formie has given the controls back (it disables them while it sends) and the form's transitions
 *       have ended, so a measure sees the form at rest.
 */
async function sent(form: Locator): Promise<void> {
  await expect(form.locator('[data-formie-loading]')).toHaveCount(0);
  await form.evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).map((a) => a.finished)).then(() => undefined));
}

/**
 * @pre page is open.
 * @post Returns whether an element of the page, not the page itself, has the focus.
 */
function focusOnPage(page: Page): Promise<boolean> {
  return page.evaluate(() => document.activeElement !== null && document.activeElement !== document.body);
}

/**
 * @pre token is alphanumeric.
 * @post Returns Mailpit's messages that hold the token.
 */
async function mails(request: APIRequestContext, token: string): Promise<Array<{ ID: string; Subject: string; To: Array<{ Address: string }>; ReplyTo: Array<{ Address: string }> }>> {
  const response = await request.get(`${MAILPIT_URL}/api/v1/search?query=${token}`);
  expect(response.ok(), 'Mailpit answers').toBe(true);
  return (await response.json()).messages;
}

/**
 * @pre form is a Formie form; nothing else navigates the page.
 * @post The form was posted as a browser posts it without JavaScript (its submit event unseen, so neither its
 *       validation nor its Ajax runs) and the answer, after any redirect, is loaded.
 */
async function postNatively(page: Page, form: Locator): Promise<void> {
  const loaded = page.waitForEvent('load');
  await form.evaluate((el) => HTMLFormElement.prototype.submit.call(el));
  await loaded;
  await settle(page);
}

let minimum = 0;

test.beforeAll(() => {
  minimum = minimumSubmitTime();
});

test('Contact sent by keyboard: the success announced in view, the submission saved and its notification in Mailpit', async ({ page, request }) => {
  test.setTimeout(120_000);
  const token = `contact${Date.now()}`;
  const visitor = `visitor.${token}@example.com`;
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/fixture-contact');
  await settle(page);
  const form = page.locator(FORMS).first();
  await expect(form).toHaveAttribute('data-formie-submit-method', 'ajax');
  await form.scrollIntoViewIfNeeded();
  await type(page, form, { 'fields[firstName]': 'Ada', 'fields[lastName]': 'Lovelace', 'fields[emailAddress]': visitor, 'fields[message]': `A message, ${token}.` });
  await form.locator('input[type=checkbox][name="fields[privacy]"]').focus();
  await page.keyboard.press('Space');
  await waitMinimumTime(page, form, minimum);
  const posted = page.waitForResponse((r) => r.request().method() === 'POST');
  await form.locator('button[type=submit]').focus();
  await page.keyboard.press('Enter');
  expect((await posted).ok()).toBe(true);

  const success = page.locator('[role="status"]', { hasText: SUCCESS });
  await expect(success).toHaveAttribute('aria-live', 'polite');
  await expect(success).toBeInViewport();
  await sent(form);
  // Formie disables every control while it sends, and a submit button that had the focus drops it to the page
  // (WCAG 2.4.3; Formie's, docs/specs/A11Y.md §6): pinned, so a Formie release that keeps the focus shows here.
  expect(await focusOnPage(page), 'Formie drops the focused submit button\'s focus to the page').toBe(false);
  const findings: Finding[] = await audit(page, 'forms/sent/contact', { include: [`#${await form.getAttribute('id')}`] });
  expect(findings, report(findings)).toEqual([]);
  expect(saved(token)).toBe(1);

  ddev('craft', 'queue/run');
  await expect.poll(async () => (await mails(request, token)).length, { timeout: 15_000 }).toBe(1);
  const [mail] = await mails(request, token);
  expect(mail.Subject).toBe(SUBJECT);
  expect(mail.To.map((to) => to.Address)).toEqual([ddev('craft', 'project-config/get', 'email.fromEmail')]);
  expect(mail.ReplyTo.map((to) => to.Address)).toEqual([visitor]);
  const body = await (await request.get(`${MAILPIT_URL}/api/v1/message/${mail.ID}`)).json();
  expect(body.Text).toContain('Lovelace');
  expect(body.Text).toContain(token);
});

test('the newsletter sent by keyboard on a phone: the success announced in view and the submission saved, with no mail', async ({ page, request }) => {
  test.setTimeout(120_000);
  const token = `newsletter${Date.now()}`;
  await page.setViewportSize({ width: 375, height: 800 });
  await page.goto('/fixture-kit');
  await settle(page);
  const form = page.locator(`footer ${FORMS}`);
  await expect(form).toHaveAttribute('data-formie-submit-method', 'ajax');
  await form.scrollIntoViewIfNeeded();
  await type(page, form, { 'fields[email]': `reader.${token}@example.com` });
  await waitMinimumTime(page, form, minimum);
  const posted = page.waitForResponse((r) => r.request().method() === 'POST');
  await page.keyboard.press('Enter');
  expect((await posted).ok()).toBe(true);

  const success = page.locator('[role="status"]', { hasText: SUCCESS });
  await expect(success).toHaveAttribute('aria-live', 'polite');
  await expect(success).toBeInViewport();
  await sent(form);
  expect(await focusOnPage(page), 'the field the visitor pressed Enter in keeps the focus').toBe(true);
  const findings: Finding[] = await audit(page, 'forms/sent/newsletter', { include: [`#${await form.getAttribute('id')}`] });
  expect(findings, report(findings)).toEqual([]);
  expect(saved(token)).toBe(1);

  ddev('craft', 'queue/run');
  expect(await mails(request, token)).toEqual([]);
});

// A form shown once on its page: Formie keeps a page-reload answer's state keyed partly to the form's render
// position, so a page holding two different forms (or the same one twice) can answer a redirect with neither
// showing anything (docs/specs/A11Y.md §6) — the footer's newsletter is the only form on every page it renders
// on, the kit page included (seed-fixture-content.php), so this always applies here.
test('the newsletter through Formie\'s page-reload path: errors in an alert with the focus on the first, then the success and the submission saved', async ({ page }) => {
  test.setTimeout(120_000);
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.goto('/fixture-kit');
  await settle(page);
  const form = page.locator(`footer ${FORMS}`);
  await waitMinimumTime(page, form, minimum);
  await postNatively(page, form);

  const failure = form.locator('[data-formie-message-error]');
  await expect(failure).toHaveAttribute('role', 'alert');
  await expect(failure).toContainText(FAILURE);
  const invalid = form.locator('[aria-invalid="true"]:not([type=hidden])');
  await expect(invalid).toHaveCount(1);
  await expect(invalid).toHaveAttribute('name', 'fields[email]');
  await expect(invalid).toBeFocused();
  const findings: Finding[] = await audit(page, 'forms/reload/errors', { include: [`#${await form.getAttribute('id')}`] });
  expect(findings, report(findings)).toEqual([]);

  const token = `reload${Date.now()}`;
  await page.goto('/fixture-kit');
  await settle(page);
  await form.locator('[name="fields[email]"]').fill(`reader.${token}@example.com`);
  await waitMinimumTime(page, form, minimum);
  await postNatively(page, form);

  await expect(form.locator('[data-formie-message-success]')).toHaveAttribute('role', 'alert');
  await expect(form.locator('[data-formie-message-success]')).toContainText(SUCCESS);
  expect(saved(token)).toBe(1);
});
