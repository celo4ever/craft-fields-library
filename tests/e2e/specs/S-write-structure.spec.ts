import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync, rmSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { annotate, clickToNavigate, gotoFresh } from '../network-change';
import { expect, test, type Page } from '../test';
import { pick } from '../select-menu';
import { siteRoot } from '../site';

// Structure mode end to end (docs/specs/STRUCTURE-MODE.md §9, §11): a component made from a blank canvas in the CP,
// built element by element, applied, migrated, validated, filled on a page, rendered on the site and styled in Look
// mode; a second Apply that writes no migration for a template-only change and one for a content change; a removal
// with content refused, and the element hidden instead. It writes files, the database and Project Config: run it
// only between `tests/e2e/scripts/db.sh snapshot` and `restore`. Its teardown removes the package folder and the
// migration files it wrote, so the restored database is never handed an orphan migration.

const here = dirname(fileURLToPath(import.meta.url));
const shots = process.env.FL_E2E_SHOTS ?? null;
// The guide's example (docs/guide/extending/structure-mode.md), whose screenshots this spec takes under its own handle,
// so what Apply lists is the guide's; a run that takes none uses a handle no other run shares.
const NAME = 'News cards';
const HANDLE = shots !== null ? 'news-cards' : `e2e-structure-${Date.now().toString(36)}`;
const PAGE_TITLE = `Structure check ${HANDLE.slice(-6)}`;

test.describe.configure({ mode: 'serial' });
test.use({ actionTimeout: 15_000 });
// Its own session, opened by elevate(): logging in again inside the batch's shared one (the global setup's storage
// state) would switch that session's identity, which regenerates its id and logs every later spec out.
test.use({ storageState: { cookies: [], origins: [] } });

/**
 * @pre none.
 * @post Returns the output of `ddev craft <args>` run in the fixture site.
 */
function craft(...args: string[]): string {
  return execFileSync('ddev', ['craft', ...args], { cwd: siteRoot, encoding: 'utf8' });
}

/**
 * @pre selector names one visible element.
 * @post When FL_E2E_SHOTS names a directory, that element is saved there as <name>.png once the preview has settled
 *       (the guide's screenshots, cropped to the editor as its others are).
 */
async function shot(page: Page, name: string, selector: string): Promise<void> {
  if (shots !== null) {
    await expect(page.getByText('Updating…')).toHaveCount(0);
    await page.locator(selector).screenshot({ path: `${shots}/${name}.png` });
  }
}

/**
 * @pre url is a preset's editor.
 * @post The editor is open, its preview ready.
 */
async function openEditor(page: Page, url: string): Promise<void> {
  await page.goto(url);
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

/**
 * @pre the editor is open.
 * @post The editor is in Structure mode.
 */
async function structureMode(page: Page): Promise<void> {
  await page.click('[data-action="mode-structure"]');
  await expect(page.locator('[data-fl-structure-tree]')).toBeVisible();
}

/**
 * @pre the editor is in Structure mode.
 * @post Element id is selected in the structure tree.
 */
async function select(page: Page, id: string): Promise<void> {
  await page.click(`[data-fl-structure-tree] [data-element-id="${id}"]`);
}

/**
 * @pre the editor is in Structure mode with an element selected.
 * @post An element of kind is added at the selection, named label when given.
 */
async function add(page: Page, kind: string, label: string | null = null): Promise<void> {
  await page.click(`[data-fl-structure-panel] [data-add="${kind}"]`);
  if (label !== null) {
    await page.fill('[data-fl-structure-name]', label);
    await page.press('[data-fl-structure-name]', 'Enter');
  }
}

/**
 * @pre the draft differs from the applied structure and the preset is saved.
 * @post Apply ran; returns the text of the dialog its answer opened, left open.
 */
async function apply(page: Page): Promise<string> {
  await page.click('[data-action="apply-structure"]');
  const dialog = page.locator('[role="dialog"], [role="alertdialog"]');
  await expect(dialog).toBeVisible({ timeout: 30_000 });
  return (await dialog.innerText()).replace(/\s+/g, ' ');
}

/**
 * @pre the Apply dialog is open on a success.
 * @post The editor reloaded, its preview ready.
 */
async function reload(page: Page): Promise<void> {
  // Both reload buttons end in navigation.reload(), a GET of the editor's own URL, which a network change may abort.
  await clickToNavigate(page, () => page.click('[data-action="reload"]'), annotate);
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

/**
 * @pre The fixture site's user FL_E2E_USER (default 'admin') exists.
 * @post page's context, which starts with no session, is logged in through `craft users/impersonate`, as the global
 *       setup logs it in, so it holds a fresh elevated session of its own (Craft opens one for elevatedSessionDuration,
 *       300 s, on every login): Create and Apply require one, and the global setup's has expired when this spec runs
 *       late in a batch.
 */
async function elevate(page: Page): Promise<void> {
  const impersonation = (): string => {
    const output = craft('users/impersonate', process.env.FL_E2E_USER ?? 'admin');
    const url = output.match(/https?:\/\/\S+/)?.[0];
    if (!url) {
      throw new Error(`No impersonation URL in: ${output}`);
    }
    return new URL(url).pathname + new URL(url).search;
  };
  await gotoFresh(page, impersonation, 'the impersonation URL', annotate);
}

let editorUrl = '';
let pageUrl = '';
let pageId = '';

test.afterAll(() => {
  // The package folder and migration files this run wrote, and nothing else (the plan's deletion X1).
  if (!/^(e2e-structure-[a-z0-9]+|news-cards)$/.test(HANDLE)) {
    return;
  }
  execFileSync('ddev', ['mutagen', 'sync'], { cwd: siteRoot });
  const components = resolve(siteRoot, 'fields-library/components');
  const dir = resolve(components, HANDLE);
  if (dirname(dir) === components) {
    rmSync(dir, { recursive: true, force: true });
  }
  const migrations = resolve(siteRoot, 'migrations');
  const own = new RegExp(`^m\\d{6}_\\d{6}_fl_component_${HANDLE.replace(/-/g, '_')}\\.php$`);
  for (const file of readdirSync(migrations).filter((name) => own.test(name))) {
    rmSync(join(migrations, file));
  }
  execFileSync('ddev', ['mutagen', 'sync'], { cwd: siteRoot });
});

test('a component made in the CP, applied, migrated, filled, rendered and styled', async ({ page }) => {
  test.setTimeout(300_000);
  page.on('dialog', (dialog) => void dialog.dismiss());
  await elevate(page);
  if (shots !== null) {
    // The guide's screenshots are taken at 1440 × 900 (docs/guide/OUTLINE.md, Images).
    await page.setViewportSize({ width: 1440, height: 900 });
  }

  await test.step('New component from the presets index opens its default preset', async () => {
    await page.goto('/admin/fields-library/presets');
    await page.click('[data-action="new-component"]');
    await page.fill('[data-fl-new-component] [data-field="name"]', NAME);
    await page.fill('[data-fl-new-component] [data-field="handle"]', HANDLE);
    await page.click('[data-action="create-component"]');
    await page.waitForURL(new RegExp(`/presets/${HANDLE}/[0-9a-f-]{36}`));
    editorUrl = page.url();
    await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
  });

  await test.step('the elements added in Structure mode preview on their starting look', async () => {
    await structureMode(page);
    await select(page, 'root');
    for (const kind of ['title', 'text', 'image', 'button', 'list']) {
      await add(page, kind);
    }
    await select(page, 'item');
    await add(page, 'title', 'Article title');
    await select(page, 'item');
    await add(page, 'text', 'Summary');
    await select(page, 'list');
    const preview = page.waitForResponse((r) => r.url().includes('/structure/preview') && r.status() === 200);
    await page.fill('[data-fl-structure-name]', 'Articles');
    await page.press('[data-fl-structure-name]', 'Enter');
    await preview;
    const frame = page.frameLocator('iframe[data-fl-frame]');
    await expect(frame.locator('[data-fl-node="articleTitle"]')).toHaveCount(3);
    await expect(frame.locator('[data-fl-node="linkOrButton"]')).toHaveCount(1);
    await shot(page, 'structure-mode', '[data-fl-editor]');
  });

  await test.step('Apply writes the package and its migration', async () => {
    const text = await apply(page);
    expect(text).toContain('Structure applied');
    expect(text).toMatch(new RegExp(`migrations/m\\d{6}_\\d{6}_fl_component_${HANDLE.replace(/-/g, '_')}\\.php`));
    await shot(page, 'structure-applied', '[role="dialog"]');
    await reload(page);
  });

  await test.step('craft up installs it, and components/validate finds its files as its document generates them', async () => {
    expect(craft('up', '--interactive=0')).toContain('applied');
    expect(craft('fields-library/components/validate', HANDLE)).toContain(`${HANDLE}: valid.`);
  });

  await test.step('a page holding the block shows its fields filled, and the site renders them', async () => {
    const code = `$handle = '${HANDLE}'; $title = '${PAGE_TITLE}';\n${readFileSync(resolve(here, '../scripts/structure-page.php'), 'utf8').replace(/^<\?php\s*/, '')}`;
    const saved = craft('exec', code).match(/(https?:\/\/\S+) #(\d+)/);
    expect(saved, 'the page was saved').not.toBeNull();
    [, pageUrl, pageId] = saved!;
    await page.goto(`/admin/entries/pages/${pageId}`);
    await page.locator('.element.card').first().dblclick();
    await page.locator('.slideout [role="tab"]', { hasText: 'Modules' }).first().click();
    await expect(page.locator('.slideout input[value="Text 1"]').first()).toBeVisible();
    await page.goto(new URL(pageUrl).pathname);
    for (const text of ['Title 1', 'Text 1', 'Link or button 1', 'Article title 1', 'Summary 3']) {
      await expect(page.getByText(text, { exact: true }).first()).toBeVisible();
    }
  });

  await test.step('a value set in Look mode and saved reaches the site', async () => {
    await openEditor(page, editorUrl);
    await page.click('#fl-ed-tree [role="treeitem"][data-node-id="headline"]');
    const head = page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-typography"]');
    if ((await head.getAttribute('aria-expanded')) !== 'true') {
      await head.click();
    }
    await page.click('#fl-panel-section-typography .fl-grow[data-group="textAlign"] [data-widget] button[data-value="center"]');
    const saved = page.waitForResponse((r) => r.url().includes('/fields-library/api/presets/') && r.request().method() === 'POST');
    await page.click('[data-action="save"]');
    expect((await saved).status()).toBe(200);
    await page.goto(new URL(pageUrl).pathname);
    await expect(page.getByText('Title 1', { exact: true })).toHaveClass(/\btext-center\b/);
  });

  await test.step('a second Apply: a template-only change writes no migration, a content change one', async () => {
    await openEditor(page, editorUrl);
    await structureMode(page);
    await select(page, 'headline');
    await pick(page.locator('[data-fl-structure-tag]'), 'h3');
    await select(page, 'root');
    await add(page, 'box');
    let text = await apply(page);
    expect(text).toContain('Structure applied');
    expect(text).not.toContain('migration is written');
    await reload(page);

    await structureMode(page);
    await select(page, 'root');
    await add(page, 'text', 'Footnote');
    await select(page, 'summary');
    await page.click('[data-fl-structure-tree] [data-action="move-up"]');
    text = await apply(page);
    expect(text).toContain('migration is written');
    await reload(page);
    expect(craft('up', '--interactive=0')).toContain('applied');
    await page.goto(new URL(pageUrl).pathname);
    for (const text of ['Title 1', 'Article title 2', 'Summary 2']) {
      await expect(page.getByText(text, { exact: true }).first()).toBeVisible();
    }
  });

  await test.step('removing an element that holds content is refused with its page, and hiding it takes it off the site', async () => {
    await openEditor(page, editorUrl);
    await structureMode(page);
    await select(page, 'summary');
    await page.click('[data-fl-structure-tree] [data-action="remove"]');
    const text = await apply(page);
    expect(text).toContain('Content would be lost');
    expect(text).toContain(PAGE_TITLE);
    await page.click('[data-action="close-dialog"]');
    await page.click('[data-action="discard-structure"]');
    await page.click('[data-action="confirm-discard"]');
    await page.click('[data-action="mode-look"]');
    const advanced = page.locator('#fl-ed-panel [data-fl-panel-depth] [data-depth="advanced"]');
    await advanced.click();
    await expect(advanced).toHaveAttribute('aria-pressed', 'true');

    // Hidden on every breakpoint, from its Visible on chips: the tree's eye hides it at the previewed one only.
    await page.click('#fl-ed-tree [role="treeitem"][data-node-id="summary"]');
    const head = page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-visibility"]');
    if ((await head.getAttribute('aria-expanded')) !== 'true') {
      await head.click();
    }
    const shown = page.locator('#fl-panel-section-visibility .fl-vis__chip[aria-pressed="true"]');
    while ((await shown.count()) > 0) {
      await shown.first().click();
    }
    const saved = page.waitForResponse((r) => r.url().includes('/fields-library/api/presets/') && r.request().method() === 'POST');
    await page.click('[data-action="save"]');
    expect((await saved).status()).toBe(200);
    await page.goto(new URL(pageUrl).pathname);
    await expect(page.getByText('Article title 1', { exact: true })).toBeVisible();
    await expect(page.getByText('Summary 1', { exact: true })).toBeHidden();
  });
});
