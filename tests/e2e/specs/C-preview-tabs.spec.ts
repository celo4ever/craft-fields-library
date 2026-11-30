import { expect, test, type ConsoleMessage, type FrameLocator, type Page } from '@playwright/test';
import { pick } from '../select-menu';

// The editor's preview of tabs (docs/specs/TABS.md), for the library's Tabs and for an import's (Ilumnia Steps),
// read-only: nothing here saves. A tab opened in the frame stays open across the server render that follows,
// the Active look shows on the open tab with nothing forced, and an accordion preset previews its headers at the base
// breakpoint.
const UNDERLINE = '/admin/fields-library/presets/tabs/db63ffa9-64a1-4b84-bcb4-82c629067851';
const ACCORDION = '/admin/fields-library/presets/tabs/afc9a700-9ffb-4301-ba48-5ee4cd03ef65';
const STEPS = '/admin/fields-library/presets/ilumnia-steps/71d12f88-4190-43a3-ba58-6fa7802b450d';

/**
 * @pre none.
 * @post Returns the console errors and page errors the page (and its frames) produce.
 */
function watchConsole(page: Page): { problems: string[] } {
  const problems: string[] = [];
  page.on('console', (message: ConsoleMessage) => {
    if (message.type() === 'error') {
      problems.push(`${message.type()}: ${message.text()}`);
    }
  });
  page.on('pageerror', (error) => problems.push(`pageerror: ${error.message}`));
  return { problems };
}

/**
 * @pre the editor page is open.
 * @post Returns the preview frame once its bridge reported ready.
 */
async function frame(page: Page): Promise<FrameLocator> {
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
  return page.frameLocator('iframe[data-fl-frame]');
}

/**
 * @pre the editor shows a preset with nodeId; the edit must cause a server render.
 * @post nodeId is selected and its text colour changed through the panel; resolves once the server render that
 *       follows has reached the frame.
 */
async function editColour(page: Page, nodeId: string): Promise<void> {
  await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${nodeId}"]`).click();
  const rendered = serverRender(page);
  const typography = page.locator('#fl-panel-section-typography-head');
  if ((await typography.getAttribute('aria-expanded')) !== 'true') {
    await typography.click();
  }
  await pick(page.locator('#fl-ed-panel [data-group="textColor"]').first(), 'primary-700');
  await rendered;
}

/**
 * @pre the editor shows a component with a repeat config.
 * @post The preview holds count items, typed into the field with the pointer on it, as a person does; resolves once
 *       the server render that follows has reached the frame.
 */
async function repeat(page: Page, count: number): Promise<void> {
  const rendered = serverRender(page);
  const field = page.locator('#fl-pv-repeat');
  await field.click();
  await field.fill(String(count));
  await field.press('Tab');
  await rendered;
}

/**
 * @pre none.
 * @post Resolves once the next server render of the preview has answered and had time to reach the frame.
 */
async function serverRender(page: Page): Promise<void> {
  await page.waitForResponse((response) => response.url().includes('fields-library/preview') && response.request().method() === 'POST');
  await page.waitForTimeout(500);
}

// An import whose Brand is not the active one refuses a save, so its server render comes from the preview's item count,
// which edits nothing. Steps opens a tab on hover (data-fl-tabs-activate="hover") and at the base breakpoint lays its
// cards in a scrolling track that a server render puts back at its start: the pointer is on the panel's field during
// the render, as a person's is, since one resting over the frame would hover the card the track then puts under it.
for (const [name, url, trigger, panel, render] of [
  ['the library Tabs', UNDERLINE, 'tab', 'panel', (page: Page) => editColour(page, 'title')],
  ['an imported tabs component (Ilumnia Steps)', STEPS, 'cardStep', 'phasePanel', (page: Page) => repeat(page, 4)],
] as const) {
  test(`${name}: a tab opened in the preview stays open across a server render`, async ({ page }) => {
    const { problems } = watchConsole(page);
    await page.goto(url);
    const preview = await frame(page);
    await preview.locator(`[data-fl-node="${trigger}"][data-fl-tab="2"]`).click();
    await expect(preview.locator(`[data-fl-node="${panel}"][data-fl-tab-panel="2"]`)).toBeVisible();
    await render(page);
    await expect(preview.locator(`[data-fl-node="${panel}"][data-fl-tab-panel="2"]`)).toBeVisible();
    await expect(preview.locator(`[data-fl-node="${panel}"][data-fl-tab-panel="1"]`)).toBeHidden();
    await expect(preview.locator(`[data-fl-node="${trigger}"][data-fl-tab="2"]`)).toHaveAttribute('aria-selected', 'true');
    expect(problems).toEqual([]);
  });

  test(`${name}: the Active look shows on the open tab, with no hover forced`, async ({ page }) => {
    const { problems } = watchConsole(page);
    await page.goto(url);
    const preview = await frame(page);
    await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${trigger}"]`).click();
    await page.locator('#fl-ed-panel .fl-panel__state[data-state="active"]').click();
    await expect(page.locator('#fl-ed-panel [data-fl-state-note]')).toContainText('Click a tab in the preview to open it.');
    await expect(preview.locator('[data-fl-force-hover]')).toHaveCount(0);
    await expect(preview.locator(`[data-fl-node="${trigger}"][data-active]`)).toHaveCount(1);
    expect(problems).toEqual([]);
  });
}

test('Accordion on phones previews its headers at the base breakpoint, the first one open', async ({ page }) => {
  const { problems } = watchConsole(page);
  await page.goto(`${ACCORDION}?node=headerButton&breakpoint=base`);
  const preview = await frame(page);
  const headers = preview.locator('[data-fl-node="headerButton"]');
  await expect(headers.first()).toBeVisible();
  await expect(preview.locator('[data-fl-node="tabList"]')).toBeHidden();
  await expect(headers.first()).toHaveAttribute('aria-expanded', 'true');
  await headers.nth(2).click();
  await expect(preview.locator('[data-fl-node="panel"][data-fl-tab-panel="3"]')).toBeVisible();
  await expect(preview.locator('[data-fl-node="panel"][data-fl-tab-panel="3"]')).toHaveAttribute('role', 'region');
  expect(problems).toEqual([]);
});
