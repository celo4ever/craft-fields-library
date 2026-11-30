import { existsSync, readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';
import { pick } from '../select-menu';

// F write-mode specs of the import line (docs/figma/ASSEMBLY-LINE.md §7): «Check Figma» on the imports table, and
// on ilumnia-services' review page «Check automatically», two problems a person reports, shown by target with their
// links and opened in the editor's Review tab, a problem added, moved, resolved, another dismissed, Needs changes with
// a note, and the report copied. The problems are the specs' own: the import may have none. They write the line's DB tables (never Project Config), so the orchestrator runs them between
// `tests/e2e/scripts/db.sh snapshot` and `restore`. «Check Figma» reads Figma with the site's FIGMA_TOKEN: it is skipped
// on a site without one, as the E2E fixture site is (no network, tests/e2e/README.md).

test.describe.configure({ mode: 'serial' });

const FILE_KEY = 'aBO6tKTGKPyZFnKAWRG9Vn';
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(dirname(fileURLToPath(import.meta.url)), '../../../../..');
const env = join(siteRoot, '.env');
const figmaToken = existsSync(env) && /^FIGMA_TOKEN=["']?[^\s"']+/m.test(readFileSync(env, 'utf8'));
const REVIEW = `/admin/fields-library/imports/${FILE_KEY}/ilumnia-services/review`;
const STAMP = Date.now().toString(36);
const MESSAGE = `E2E ${STAMP}: the title wraps too early at lg.`;
const PRESET_PROBLEM = `E2E ${STAMP}: the title is too tight at lg.`;
const IMPORTER_PROBLEM = `E2E ${STAMP}: the cards stack 8 px too tall on phones.`;
const shots = process.env.FL_E2E_SHOTS ?? null;

/**
 * @pre none.
 * @post When FL_E2E_SHOTS names a directory, a full-page screenshot <name>.png is written there.
 */
async function shot(page: Page, name: string): Promise<void> {
  if (shots !== null) {
    await page.screenshot({ path: `${shots}/${name}.png`, fullPage: true });
  }
}

/**
 * @pre none.
 * @post Returns the page's console errors and page errors, collected from now on.
 */
function collectErrors(page: Page): string[] {
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));
  page.on('console', (message) => {
    if (message.type() === 'error' && !/Failed to load resource/.test(message.text())) {
      errors.push(message.text());
    }
  });
  return errors;
}

test('«Check Figma» syncs the file: busy while it runs, then the notice says what it read and the chips follow', async ({ page }) => {
  test.skip(!figmaToken, 'The site has no FIGMA_TOKEN: the sync reads Figma.');
  await page.goto('/admin/fields-library/imports');
  const row = page.locator(`table[data-fl-imports-table] tbody tr[data-import="${FILE_KEY}"]`);
  const button = row.locator('[data-action="sync"]');
  const response = page.waitForResponse((r) => r.url().includes(`/fields-library/api/line/files/${FILE_KEY}/sync`));
  // Pressed from the keyboard, the way focus matters: WebKit, as Safari, does not focus a button a click presses.
  await button.focus();
  await button.press('Enter');
  await expect(button).toHaveAttribute('aria-busy', 'true');
  expect((await response).status()).toBe(200);
  await expect(button).not.toHaveAttribute('aria-busy', 'true');
  await expect(button).toBeFocused();
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Checked “Ilumnia Duplicate claude code” in Figma: \d+ component sets? read; /);
  await expect(row.locator('[data-fl-station-counts] [data-station]').first()).toBeVisible();
});

test('«Check automatically» measures the import in the page, records the check and leaves no frame behind', async ({ page }) => {
  await page.goto(REVIEW);
  const response = page.waitForResponse((r) => r.url().includes('/fields-library/api/line/items/') && r.url().includes('/check') && r.request().method() === 'POST');
  await page.locator('[data-action="check"]').click();
  expect((await response).status()).toBe(200);
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Checked against Figma: \d+ new problems?, \d+ problems? resolved, \d+ problems? still found\.$/);
  await expect(page.locator('[data-fl-measuring]')).toHaveText('');
  await expect(page.locator('[data-fl-history] li').first()).toContainText('Checked:');
  await expect(page.locator('iframe[aria-hidden="true"]')).toHaveCount(0);
});

test('a person reports two problems on the review page: one for the preset editor, one for the importer', async ({ page }) => {
  await page.goto(REVIEW);
  const form = page.locator('[data-fl-add-problem]');
  for (const [message, target, node, breakpoint, where] of [[PRESET_PROBLEM, 'preset', 'title', 'lg', 'the preset editor'], [IMPORTER_PROBLEM, 'importer', 'cards', 'base', 'the importer']]) {
    await form.locator('[data-field="message"]').fill(message);
    await pick(form.locator('[data-field="target"]'), target);
    await pick(form.locator('[data-field="node"]'), node);
    await pick(form.locator('[data-field="breakpoint"]'), breakpoint);
    await form.locator('[data-action="add-problem"]').click();
    await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(new RegExp(`^Problem #\\d+ added, to fix in ${where}\\.$`));
  }
});

test('the review page shows the open problems by target, each with its links, and refuses Ok while one is open', async ({ page }) => {
  const errors = collectErrors(page);
  await page.goto(REVIEW);
  const review = page.locator('[data-fl-review]');
  const open = review.locator('[data-fl-problems] [data-problem][data-status="open"]');
  await expect(open.filter({ hasText: PRESET_PROBLEM }).locator('xpath=ancestor::*[@data-target][1]')).toHaveAttribute('data-target', 'preset');
  await expect(open.filter({ hasText: IMPORTER_PROBLEM }).locator('xpath=ancestor::*[@data-target][1]')).toHaveAttribute('data-target', 'importer');
  await expect(review.locator('[data-fl-problems] [data-target="importer"] h4')).toContainText('In the importer');
  await expect(open.filter({ hasText: PRESET_PROBLEM }).locator('[data-link="editor"]')).toHaveAttribute('href', /\?node=title&breakpoint=lg$/);
  await expect(review.locator('[data-action="ok"]')).toBeDisabled();
  await expect(review.locator('[data-fl-ok-reason]')).toHaveText(/^Resolve or dismiss its \d+ problems? to fix first\.$/);
  await shot(page, 'line-review');
  expect(errors).toEqual([]);
});

test('a problem\'s editor link opens the preset editor on its element, at its breakpoint', async ({ page }) => {
  const errors = collectErrors(page);
  await page.goto(REVIEW);
  // The spec's own preset problem names an element and a breakpoint; another open problem may name neither.
  const link = page.locator('[data-fl-problems] [data-problem][data-status="open"]').filter({ hasText: PRESET_PROBLEM }).locator('[data-link="editor"]');
  const href = (await link.getAttribute('href')) ?? '';
  const node = new URL(href, 'https://x').searchParams.get('node');
  const breakpoint = new URL(href, 'https://x').searchParams.get('breakpoint');
  expect(node).not.toBeNull();
  expect(breakpoint).not.toBeNull();
  await link.click();
  await expect(page.locator('[data-action="save"]')).toBeVisible();
  await expect(page.locator(`[role="treeitem"][data-node-id="${node}"]`)).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator(`#fl-ed-panel .fl-bps__tabs [data-bp="${breakpoint}"]`)).toHaveAttribute('aria-pressed', 'true');
  // The element and its breakpoint exist: no notice about them (one about an inactive Brand may show).
  await expect(page.locator('body')).not.toContainText('This preset has no element');
  await expect(page.locator('body')).not.toContainText('The editor has no breakpoint');
  await shot(page, 'line-editor-node');

  await page.goto(`${href.split('?')[0]}?node=ghost`);
  await expect(page.locator('[data-fl-view-notice]')).toContainText('This preset has no element “ghost”');
  expect(errors).toEqual([]);
});

test('the editor of an import reviews it in its panel: Design | Review, the tree\'s marks, an element\'s problems, the others', async ({ page }) => {
  const errors = collectErrors(page);
  await page.goto(`/admin/fields-library/imports/${FILE_KEY}/ilumnia-services/da92d1a4-f1c1-43f2-858d-c08f56d542ac`);
  await expect(page.locator('[data-action="save"]')).toBeVisible();
  const tabs = page.locator('#fl-ed-panel [role="tablist"][aria-label="Panel"] [role="tab"]');
  await expect(tabs.first()).toHaveAccessibleName('Design');
  await expect(tabs.nth(1)).toHaveAccessibleName(/^Review \d+ to fix$/);
  await expect(tabs.first()).toHaveAttribute('aria-selected', 'true');
  await expect(page.locator('[data-fl-review-button]')).toHaveCount(0);
  const marked = page.locator('#fl-ed-tree [role="treeitem"]:has([data-fl-tree-problems])');
  await expect(marked.first()).toBeVisible();
  const element = (await marked.first().getAttribute('data-node-id')) ?? '';

  await tabs.nth(1).click();
  const tab = page.locator('[data-fl-review-tab]');
  await expect(tab.locator('[data-station]')).toBeVisible();
  await expect(tab.locator('[data-link="review-page"]')).toHaveAttribute('href', new RegExp(`${REVIEW}$`));
  // The import has problems to fix (its tab's count), so Ok is refused and says why; it is never clicked: it writes.
  await expect(tab.locator('[data-fl-verdict-state]')).not.toBeEmpty();
  await expect(tab.locator('[data-fl-review-verdict] [data-action="ok"]')).toBeDisabled();
  await expect(tab.locator('[data-fl-ok-reason]')).toContainText('to fix first');
  await marked.first().click();
  await expect(tab.locator('[data-fl-review-element] h3')).toContainText(element);
  await expect(tab.locator('[data-fl-problems] [data-problem][data-status="open"]').first()).toBeVisible();
  await expect(tab.locator('[data-link="editor"]')).toHaveCount(0);
  await expect(tab.locator('[data-fl-add-element]')).toContainText(element);
  await expect(tab.locator('[data-fl-review-report] [data-field="breakpoint"] [data-select-trigger]')).toHaveAttribute('data-selected', 'base');
  await page.locator('#fl-ed-panel [data-fl-panel-review] [data-bp="lg"]').click();
  await expect(tab.locator('[data-fl-review-report] [data-field="breakpoint"] [data-select-trigger]')).toHaveAttribute('data-selected', 'lg');
  await expect(tab.locator('[data-fl-review-others] [data-element]').first()).toBeVisible();
  await shot(page, 'line-editor-review');

  const other = tab.locator('[data-fl-review-others] [data-element]').first();
  const next = (await other.getAttribute('data-element')) ?? '';
  await other.click();
  await expect(page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${next}"]`)).toHaveAttribute('aria-selected', 'true');
  await tab.locator('[data-link="review-page"]').click();
  await expect(page).toHaveURL(new RegExp(`${REVIEW}$`));
  expect(errors).toEqual([]);
});


test('a problem added on an element at a breakpoint shows under its target, then moves, and is resolved', async ({ page }) => {
  await page.goto(REVIEW);
  const form = page.locator('[data-fl-add-problem]');
  await form.locator('[data-field="message"]').fill(MESSAGE);
  await pick(form.locator('[data-field="target"]'), 'preset');
  await pick(form.locator('[data-field="node"]'), 'title');
  await pick(form.locator('[data-field="breakpoint"]'), 'lg');
  await form.locator('[data-action="add-problem"]').click();
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Problem #\d+ added, to fix in the preset editor\.$/);
  await expect(form.locator('[data-field="message"]')).toHaveValue('');

  const problem = page.locator('[data-fl-problems] [data-problem]', { hasText: MESSAGE });
  await expect(problem).toHaveCount(1);
  await expect(problem.locator('xpath=ancestor::*[@data-target][1]')).toHaveAttribute('data-target', 'preset');
  await expect(problem.locator('.fl-ln-problem__where')).toHaveText('Element: Title (title) · Breakpoint: lg · Source: manual');
  await expect(problem.locator('[data-link="editor"]')).toHaveAttribute('href', /\?node=title&breakpoint=lg$/);

  await pick(problem.locator('[data-field="target"]'), 'figma');
  await problem.locator('[data-action="move"]').click();
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/moved: it is fixed in Figma\.$/);
  await expect(problem.locator('xpath=ancestor::*[@data-target][1]')).toHaveAttribute('data-target', 'figma');

  await problem.locator('[data-action="resolve"]').click();
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Problem #\d+ resolved\.$/);
  await expect(problem).toHaveAttribute('data-status', 'resolved');
  await expect(page.locator('[data-fl-history] li').first()).toContainText('resolved');
});

test('dismissing a problem moves the focus to the next control, and the count of those to fix follows', async ({ page }) => {
  await page.goto(REVIEW);
  const counts = page.locator('[data-fl-problem-counts]');
  const before = Number(((await counts.textContent()) ?? '').match(/^(\d+)/)?.[1] ?? '0');
  const dismiss = page.locator('[data-fl-problems] [data-problem][data-status="open"] [data-action="dismiss"]').first();
  // Pressed from the keyboard, whose focus the page moves: WebKit, as Safari, takes the focus off a button a click presses.
  await dismiss.focus();
  await dismiss.press('Enter');
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText(/^Problem #\d+ dismissed\.$/);
  await expect(counts).toContainText(`${before - 1} to fix`);
  expect(await page.evaluate(() => (document.activeElement as HTMLElement | null)?.closest<HTMLElement>('[data-focus]')?.dataset.focus ?? null)).not.toBeNull();
});

test('Needs changes with a note puts the import at Review and in its history; Ok stays refused', async ({ page }) => {
  await page.goto(REVIEW);
  const badge = page.locator('[data-fl-review] header [data-station]');
  // A verdict counts for the current import (§1 rule 3): when the sync found the design moved on since the import
  // (rule 2), the station stays where Figma puts it.
  const before = (await badge.getAttribute('data-station')) ?? '';
  const expected = ['check', 'review', 'ok'].includes(before) ? 'review' : before;
  await page.locator('[data-fl-verdict] [data-field="note"]').fill(`E2E ${STAMP}: the cards overlap.`);
  await page.locator('[data-action="needs-changes"]').click();
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText('Needs changes: this import is at Review.');
  await expect(badge).toHaveAttribute('data-station', expected);
  await expect(page.locator('[data-fl-verdict-state]')).toContainText(`Needs changes, by`);
  await expect(page.locator('[data-fl-history] li').first()).toContainText(`Needs changes: E2E ${STAMP}: the cards overlap.`);
  await expect(page.locator('[data-action="ok"]')).toBeDisabled();

  await page.goto(`/admin/fields-library/imports/${FILE_KEY}?station=${expected}`);
  await expect(page.locator('[data-component="ilumnia-services"] [data-station]')).toHaveAttribute('data-station', expected);
});

test('«Copy report» puts the report\'s Markdown on the clipboard', async ({ page }) => {
  // What the page writes to the clipboard, recorded in every engine: only Chromium lets a test read the clipboard.
  await page.addInitScript(() => {
    const copied: string[] = [];
    Object.assign(window, { flCopied: copied });
    navigator.clipboard.writeText = async (text: string) => { copied.push(text); };
  });
  await page.goto(REVIEW);
  await page.locator('[data-action="copy-report"]').click();
  await expect(page.locator('[data-fl-notice] .fl-pl__notice-text')).toHaveText('Copied the report: paste it to Claude Code.');
  const copied = (await page.evaluate(() => (window as unknown as { flCopied: string[] }).flCopied.at(-1)))!;
  expect(copied).toMatch(/^# Import review: “03 \/ Services” \(ilumnia-services\)\n/);
  expect(copied).toContain('## In the importer');
});

test('a problem reported in the editor\'s Review tab is on the selected element at the previewed breakpoint, marked in the tree', async ({ page }) => {
  await page.goto(`/admin/fields-library/imports/${FILE_KEY}/ilumnia-services/da92d1a4-f1c1-43f2-858d-c08f56d542ac`);
  await expect(page.locator('[data-action="save"]')).toBeVisible();
  await page.locator('#fl-ed-tree [role="treeitem"][data-node-id="title"]').click();
  await page.locator('#fl-ed-panel [role="tab"][data-mode="review"]').click();
  await page.locator('#fl-ed-panel [data-fl-panel-review] [data-bp="md"]').click();
  const tab = page.locator('[data-fl-review-tab]');
  const mark = page.locator('#fl-ed-tree [role="treeitem"][data-node-id="title"] [data-fl-tree-problems]');
  const before = Number(((await mark.count()) > 0 ? await mark.textContent() : '0')?.match(/\d+/)?.[0] ?? '0');
  const message = `E2E ${STAMP}: the title's tracking is wider than Figma's at md.`;

  await tab.locator('[data-field="message"]').fill(message);
  await pick(tab.locator('[data-fl-review-report] [data-field="target"]'), 'preset');
  await tab.locator('[data-action="add-problem"]').click();
  await expect(tab.locator('[data-fl-review-status]')).toHaveText(/^Problem #\d+ added, to fix in the preset editor\.$/);
  const problem = tab.locator('[data-fl-problems] [data-problem]', { hasText: message });
  await expect(problem).toHaveCount(1);
  await expect(problem.locator('.fl-ln-problem__where')).toHaveText('Element: Title (title) · Breakpoint: md · Source: manual');
  await expect(mark).toHaveText(new RegExp(`^\\s*${before + 1} to fix\\s*$`));

  await problem.locator('[data-action="dismiss"]').click();
  await expect(tab.locator('[data-fl-review-status]')).toHaveText(/^Problem #\d+ dismissed\.$/);
});
