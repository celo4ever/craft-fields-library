import { expect, test, type Page } from '@playwright/test';

// Structure mode without writing (docs/specs/STRUCTURE-MODE.md §4.6, §9): the editor offers Look | Structure only on a
// component Structure mode made (the seed's pricing-cards), never on a library component, an import or a hand-written
// package, nor while read-only; in Structure mode the tree and the panel change the draft only, the preview shows it,
// and Discard brings back the applied structure. Every write request is recorded and aborted, and must not happen:
// the draft's preview (POST structure/preview) writes nothing but a scratch folder, so it is let through.

const PRESETS = '/admin/fields-library/presets';
const HERO_SPLIT = `${PRESETS}/hero/de2cb205-d3a0-4dca-8ebd-d0872887cdf7`;
const HOME_HERO = `${PRESETS}/home-hero/26b7a719-2cb5-44b6-bbe2-c32fe23c4bae`;

test.use({ actionTimeout: 10_000 });

/**
 * @pre none.
 * @post Every POST to the plugin's API other than a draft's preview is recorded and aborted; returns the list.
 */
async function guardWrites(page: Page): Promise<string[]> {
  const writes: string[] = [];
  await page.route(/\/admin\/(actions\/)?fields-library\//, async (route) => {
    const url = route.request().url();
    if (route.request().method() === 'POST' && !/structure\/preview|format=json/.test(url)) {
      writes.push(url);
      await route.abort();
      return;
    }
    await route.fallback();
  });
  return writes;
}

/**
 * @pre component's presets grid lists at least one preset.
 * @post The editor of the grid's first preset is open, its preview ready.
 */
async function openFirstPreset(page: Page, component: string): Promise<void> {
  await page.goto(`${PRESETS}/${component}`);
  const href = await page.locator('.fl-pl-card__link').first().getAttribute('href');
  expect(href).not.toBeNull();
  await openEditor(page, href!);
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

test('offers Structure mode only on a component Structure mode made', async ({ page }) => {
  const writes = await guardWrites(page);
  await openFirstPreset(page, 'pricing-cards');
  await expect(page.locator('[data-action="mode-structure"]')).toBeVisible();

  for (const url of [HERO_SPLIT, HOME_HERO]) {
    await openEditor(page, url);
    await expect(page.locator('[data-action="mode-structure"]')).toHaveCount(0);
  }
  await openFirstPreset(page, 'key-figures');
  await expect(page.locator('[data-action="mode-structure"]')).toHaveCount(0);
  expect(writes).toEqual([]);
});

test('offers neither Structure mode nor New component while read-only', async ({ page }) => {
  const writes = await guardWrites(page);
  await page.addInitScript(() => {
    // The CP's boots with canEdit false, as V-readonly-ui patches them before the apps start.
    new MutationObserver(() => {
      for (const el of document.querySelectorAll('[data-boot]:not([data-ro])')) {
        const data = JSON.parse(el.getAttribute('data-boot') ?? '{}');
        data.canEdit = false;
        el.setAttribute('data-boot', JSON.stringify(data));
        el.setAttribute('data-ro', '');
      }
    }).observe(document, { childList: true, subtree: true });
  });
  await page.goto(PRESETS);
  await expect(page.locator('[data-fl-index]')).toBeVisible();
  await expect(page.locator('[data-action="new-component"]')).toHaveCount(0);
  await openFirstPreset(page, 'pricing-cards');
  await expect(page.locator('[data-action="mode-structure"]')).toHaveCount(0);
  expect(writes).toEqual([]);
});

test('changes only the draft in Structure mode, previews it, and Discard brings the applied structure back', async ({ page }) => {
  const writes = await guardWrites(page);
  await openFirstPreset(page, 'pricing-cards');
  await page.click('[data-action="mode-structure"]');
  const tree = page.locator('[data-fl-structure-tree]');
  await expect(tree).toBeVisible();
  const ids = () => tree.locator('[role="treeitem"]').evaluateAll((rows) => rows.map((row) => row.getAttribute('data-element-id')));
  const applied = await ids();

  await tree.locator('[data-element-id="headline"]').click();
  const preview = page.waitForResponse((response) => response.url().includes('/structure/preview') && response.status() === 200);
  await page.click('[data-fl-structure-panel] [data-add="text"]');
  await preview;
  expect(await ids()).toEqual([...applied.slice(0, 2), 'text', ...applied.slice(2)]);
  await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="text"]')).toHaveCount(1);
  await expect(page.locator('[data-fl-structure-actions] [role="status"]')).toContainText('Unapplied changes');

  // Look waits while the draft differs from the applied structure.
  await page.click('[data-action="mode-look"]');
  await expect(page.locator('[data-fl-view-notice]')).toContainText('Apply or discard the structure changes first');

  await page.click('[data-action="discard-structure"]');
  await page.click('[data-action="confirm-discard"]');
  expect(await ids()).toEqual(applied);
  await expect(page.frameLocator('iframe[data-fl-frame]').locator('[data-fl-node="text"]')).toHaveCount(0);
  await page.click('[data-action="mode-look"]');
  await expect(page.locator('[data-fl-tree]')).toBeVisible();
  expect(writes).toEqual([]);
});
