import { expect, type Page, test } from '@playwright/test';

// Read-only checks of a button style's «Icon» element (docs/specs/P13-STYLE-ICON.md) in the live CP editor: the icon is
// a node of the style's tree and of its preview, its drawing, size and colour are its own panel's, the button's gap
// spaces it, and its hover may be the button's. Edits stay in the page's store: nothing is saved.
const PRIMARY = '/admin/fields-library/presets/button-style/427378fc-e682-4fdc-9d80-7f551f488c8e';

/**
 * @pre none.
 * @post The editor page at url is open, its tree drawn and its preview frame ready; page errors go into errors.
 */
async function open(page: Page, url: string, errors: string[]): Promise<void> {
  page.on('pageerror', (error) => errors.push(error.message));
  await page.goto(url);
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('#fl-ed-tree [role="tree"]')).toBeVisible();
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
}

/**
 * @pre the editor page is open.
 * @post Returns the tree row of node id.
 */
function row(page: Page, id: string) {
  return page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`);
}

/**
 * @pre the editor page is open with a node selected.
 * @post Every section of the panel is expanded.
 */
async function expandAll(page: Page): Promise<void> {
  const heads = page.locator('#fl-ed-panel button[aria-controls^="fl-panel-section-"][aria-expanded="false"]');
  while ((await heads.count()) > 0) {
    await heads.first().click();
  }
}

test.describe('a style\'s icon element (read-only, P13)', () => {
  let errors: string[] = [];

  test.beforeEach(() => {
    errors = [];
  });

  test.afterEach(() => {
    expect(errors).toEqual([]);
  });

  test('the icon is the button\'s child in the tree, hidden in the shipped style, and shown here it draws in the preview', async ({ page }) => {
    await open(page, PRIMARY, errors);
    const frame = page.frameLocator('iframe[data-fl-frame]');
    await expect(row(page, 'button')).toHaveAttribute('aria-level', '1');
    await expect(row(page, 'icon')).toHaveAttribute('aria-level', '2');
    await expect(frame.locator('a[data-fl-node="button"] svg')).toHaveCount(0);

    await row(page, 'icon').click();
    await page.locator('#fl-ed-panel [data-action="show-here"]').click();
    const icon = frame.locator('a[data-fl-node="button"] > svg[data-fl-node="icon"]');
    await expect(icon).toHaveCount(1);
    await expect(icon).toHaveAttribute('width', '1em');
  });

  test('the icon\'s panel holds its drawing, its size, its colour and its place in the row; the button\'s holds the gap', async ({ page }) => {
    await open(page, PRIMARY, errors);
    await row(page, 'icon').click();
    await expandAll(page);
    await expect(page.locator('#fl-ed-panel [data-option="icon"]')).toHaveCount(1);
    for (const group of ['imageWidth', 'imageHeight', 'textColor', 'order']) {
      await expect(page.locator(`#fl-ed-panel .fl-grow[data-group="${group}"]`), group).toBeVisible();
    }
    await row(page, 'button').click();
    await expandAll(page);
    await expect(page.locator('#fl-ed-panel [data-option="icon"]')).toHaveCount(0);
    await expect(page.locator('#fl-ed-panel .fl-grow[data-group="gap"]')).toBeVisible();
  });

  test('the icon\'s hover may be the button\'s: «Activates on: This element | The button»', async ({ page }) => {
    await open(page, PRIMARY, errors);
    await row(page, 'icon').click();
    await page.locator('#fl-ed-panel [data-fl-state-tabs] [data-state="hover"]').click();
    const choice = page.locator('#fl-ed-panel [data-fl-state-choice]');
    await expect(choice).toContainText('This element');
    await expect(choice).toContainText('The button');
    await row(page, 'button').click();
    await expect(page.locator('#fl-ed-panel [data-fl-state-choice]')).toHaveCount(0);
  });
});
