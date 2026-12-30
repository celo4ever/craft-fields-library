import { expect, test, type Page } from '../test';
import { pick } from '../select-menu';

// The component hover (P9, docs/specs/P9-COMPONENT-HOVER.md). WRITES a preset (Project Config and the DB): run it
// between tests/e2e/scripts/db.sh snapshot and restore.
//
// CTA · text-center, its title: Hover tab → "Activates on: The component" → a text colour. The frame forces
// the component's root, which takes the group, and the title shows the colour; the root's own choice is not
// offered. Save → reload → The component is still chosen and the value is stored under groupHover. The
// original settings are then put back through the API, from afterEach too when a step fails.

const API = '/admin/fields-library/api';
const TITLE = 'heading.title';

interface StoredPreset {
  uid: string;
  handle: string;
  name: string;
  isDefault: boolean;
  version: string | null;
  settings: { nodes: Record<string, { style?: Record<string, string | Record<string, string>> }> } & Record<string, unknown>;
}

let original: StoredPreset | null = null;

/**
 * @pre page is logged in.
 * @post Returns the stored CTA preset of handle (with its version).
 */
async function ctaPreset(page: Page, handle: string): Promise<StoredPreset> {
  const response = await page.request.get(`${API}/presets?component=cta`, { headers: { Accept: 'application/json' } });
  expect(response.status()).toBe(200);
  const preset = ((await response.json()) as { data: StoredPreset[] }).data.find((p) => p.handle === handle);
  expect(preset, `cta/${handle} exists`).toBeDefined();
  return preset!;
}

/**
 * @pre page shows a CP page; preset is a stored preset as it was before the test.
 * @post Its name, handle, isDefault and settings are stored again (POST api/presets/<uid> with the current
 *       version).
 */
async function restore(page: Page, preset: StoredPreset): Promise<void> {
  if (!page.url().includes('/admin/')) {
    await page.goto('/admin/fields-library/presets');
  }
  const current = await ctaPreset(page, preset.handle);
  const result = await page.evaluate(
    async ({ url, body }) => {
      const token = (window as unknown as { Craft: { csrfTokenValue: string } }).Craft.csrfTokenValue;
      const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token }, body: JSON.stringify(body) });
      return { status: r.status, text: await r.text() };
    },
    { url: `${API}/presets/${preset.uid}`, body: { name: preset.name, handle: preset.handle, isDefault: preset.isDefault, settings: preset.settings, expectedVersion: current.version } },
  );
  expect(result.status, result.text).toBe(200);
}

/**
 * @pre the editor page is open.
 * @post The editor and its frame are ready and no preview render is pending.
 */
async function ready(page: Page): Promise<void> {
  await expect(page.locator('[data-fl-editor]')).toBeVisible();
  await expect(page.locator('iframe[data-fl-frame].is-ready')).toBeVisible({ timeout: 20_000 });
  await expect(page.locator('.fl-pv-bar__pending')).toHaveCount(0, { timeout: 10_000 });
}

/**
 * @pre the frame is ready.
 * @post Returns the class tokens, the force-hover flag and the computed colour of the first element of node
 *       id (the component's root for null), in the frame.
 */
async function inFrame(page: Page, id: string | null): Promise<{ classes: string[]; forced: boolean; color: string }> {
  return page.evaluate((nodeId) => {
    const doc = (document.querySelector('iframe[data-fl-frame]') as HTMLIFrameElement).contentDocument!;
    const el = doc.querySelector(nodeId === null ? '[data-fl-component="cta"]' : `[data-fl-node="${nodeId}"]`)!;
    return { classes: (el.getAttribute('class') ?? '').split(/\s+/).filter(Boolean), forced: el.hasAttribute('data-fl-force-hover'), color: doc.defaultView!.getComputedStyle(el).color };
  }, id);
}

/**
 * @pre the editor page is open.
 * @post node id is selected and the panel shows its Hover tab.
 */
async function hoverTabOf(page: Page, id: string): Promise<void> {
  await page.locator(`#fl-ed-tree [role="treeitem"][data-node-id="${id}"]`).click();
  await page.locator('[data-fl-state-tabs] [data-state="hover"]').click();
}

test.afterEach(async ({ page }) => {
  if (original !== null) {
    await restore(page, original);
    original = null;
  }
});

test('the component hover: The component, a colour on the forced root, saved and reloaded (P9)', async ({ page }) => {
  original = await ctaPreset(page, 'text-center');
  await page.goto(`/admin/fields-library/presets/cta/${original.uid}`);
  await ready(page);
  await page.locator('[data-fl-panel-depth] [data-depth="advanced"]').click();
  const rootId = (await page.locator('#fl-ed-tree [role="treeitem"]').first().getAttribute('data-node-id'))!;

  // The root has no choice: its own hover already is the component's.
  await hoverTabOf(page, rootId);
  await expect(page.locator('[data-fl-state-choice]')).toHaveCount(0);

  // The title starts on This element; choosing The component forces the root in the frame.
  await hoverTabOf(page, TITLE);
  const choice = page.locator('[data-fl-state-choice]');
  await expect(choice.locator('[data-choice="hover"]')).toHaveAttribute('aria-pressed', 'true');
  await choice.locator('[data-choice="groupHover"]').click();
  await expect(choice.locator('[data-choice="groupHover"]')).toHaveAttribute('aria-pressed', 'true');
  await expect.poll(async () => (await inFrame(page, null)).forced).toBe(true);
  await expect(page.locator('[data-section="advanced-hover"]')).toContainText('Advanced (component hover)');

  // A colour under The component: the title takes group-hover/fl:, the root the group, and the forced root
  // shows it on the title.
  const head = page.locator('#fl-ed-panel button[aria-controls="fl-panel-section-typography"]');
  if ((await head.getAttribute('aria-expanded')) !== 'true') {
    await head.click();
  }
  await pick(page.locator('#fl-panel-section-typography .fl-grow[data-group="textColor"] [data-widget]'), 'white');
  await expect.poll(async () => (await inFrame(page, TITLE)).classes).toContain('group-hover/fl:text-white');
  await expect.poll(async () => (await inFrame(page, null)).classes).toContain('group/fl');
  await expect.poll(async () => (await inFrame(page, TITLE)).color).toBe('rgb(255, 255, 255)');
  await ready(page);

  // Save, then reload: the value is stored under groupHover and The component is still chosen.
  const saved = page.waitForResponse((r) => r.url().includes(`/fields-library/api/presets/${original!.uid}`) && r.request().method() === 'POST', { timeout: 15_000 });
  await page.locator('[data-action="save"]').click();
  expect((await saved).status()).toBe(200);
  const stored = await ctaPreset(page, 'text-center');
  expect(stored.settings.nodes[TITLE]?.style?.textColor).toMatchObject({ groupHover: 'white' });
  await page.reload();
  await ready(page);
  await hoverTabOf(page, TITLE);
  await expect(page.locator('[data-fl-state-choice] [data-choice="groupHover"]')).toHaveAttribute('aria-pressed', 'true');
  await expect.poll(async () => (await inFrame(page, null)).classes).toContain('group/fl');

  // Back to This element in one undoable step: the value moves to hover.
  await page.locator('[data-fl-state-choice] [data-choice="hover"]').click();
  await expect.poll(async () => (await inFrame(page, TITLE)).classes).toContain('hover:text-white');
  await expect.poll(async () => (await inFrame(page, TITLE)).classes).not.toContain('group-hover/fl:text-white');
});
