import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { expect, test, type Page } from '@playwright/test';

// A template's slot changes reaching the page that follows it (docs/specs/PAGE-TEMPLATES.md §4.6, phase B2), WRITES the
// database and Project Config: run it only between the fixture checkout's scripts/db.sh snapshot and restore. On
// /fixture-linked, which follows the fixture template: a block added to the template appears on the page, empty and in
// its place; a block moved moves; an empty slot removed goes. The page renders after each change. A slot holding content
// refuses its removal: TemplateManager's port in Pest, and Craft's own content in the B2 record (written by console, since
// a nested edit in the entry editor does not script reliably).
const TEMPLATE = 'c0ffee00-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const SITE_FACTS = process.env.FL_E2E_SITE_ROOT ? join(process.env.FL_E2E_SITE_ROOT, 'storage/e2e-fixture-site.json') : null;
const LINKED_ID = SITE_FACTS !== null && existsSync(SITE_FACTS) ? Number(JSON.parse(readFileSync(SITE_FACTS, 'utf8')).linkedPageId ?? 0) : 0;
const ADDED = 'c0ffee0a-7e3a-4f1b-9c2d-1a2b3c4d5e6f';
const HERO = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';

test.describe.configure({ mode: 'serial' });

interface Slot { id: string; component?: string; preset: string; modules?: Slot[] }
interface StoredTemplate { uid: string; handle: string; name: string; sections: Slot[]; version: string }

/**
 * @pre a CP page is open.
 * @post Returns the API's answer to a call of the plugin's API.
 */
async function api(page: Page, path: string, body?: unknown): Promise<{ ok: boolean; data?: StoredTemplate; errors?: Array<{ code: string; message: string }> }> {
  return page.evaluate(async ({ path, body }) => {
    const craft = (window as unknown as { Craft: { getCpUrl(p: string): string; csrfTokenValue: string } }).Craft;
    const response = await fetch(craft.getCpUrl(`fields-library/api/${path}`), {
      method: body === undefined ? 'GET' : 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': craft.csrfTokenValue },
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    return response.json();
  }, { path, body });
}

/**
 * @pre a CP page is open.
 * @post The fixture template's sections are edit()'s, saved at the stored version; returns the save's answer.
 */
async function change(page: Page, edit: (sections: Slot[]) => Slot[]): Promise<Awaited<ReturnType<typeof api>>> {
  const current = (await api(page, `templates/${TEMPLATE}`)).data!;
  return api(page, 'templates', { uid: current.uid, handle: current.handle, name: current.name, sections: edit(structuredClone(current.sections)), expectedVersion: current.version });
}

/**
 * @pre a CP page is open; the linked page exists.
 * @post Returns its second Section's blocks in order, as '<component · preset>#<element id>', read from the page drawn
 *       around its Hero (the preset editor's context page, PAGE-TEMPLATES.md §4.4), which names every other block and,
 *       unlike opening a Section in the entry editor, makes no draft.
 */
async function secondSectionBlocks(page: Page): Promise<string[]> {
  const contexts = await page.evaluate(async (hero) => {
    const craft = (window as unknown as { Craft: { getCpUrl(p: string): string } }).Craft;
    return (await (await fetch(craft.getCpUrl(`fields-library/api/presets/${hero}/contexts`), { headers: { Accept: 'application/json' } })).json()).data as Array<{ kind: string; id: string; slot: string }>;
  }, HERO);
  const context = contexts.find((c) => c.kind === 'entry' && Number(c.id) === LINKED_ID)!;
  return page.evaluate(async ({ hero, context }) => {
    const craft = (window as unknown as { Craft: { getCpUrl(p: string, params?: Record<string, string>): string } }).Craft;
    const html = await (await fetch(craft.getCpUrl(`fields-library/preview/${hero}`, { context: `entry:${context.id}`, slot: context.slot }))).text();
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const section = doc.querySelectorAll('[data-fl-block-component="section"]')[1];
    return [...(section?.querySelectorAll('[data-fl-block]') ?? [])].map((el) => `${el.getAttribute('data-fl-block-label')}#${el.getAttribute('data-fl-block')}`);
  }, { hero: HERO, context });
}

test.beforeEach(() => {
  test.skip(LINKED_ID === 0, 'The fixture has no linked page (seed-fixture-content.php).');
});

test('a block added to the template appears on the page, empty and in its place, and the page renders', async ({ page }) => {
  await page.goto('/admin/fields-library/templates');
  const cta = (await api(page, `templates/${TEMPLATE}`)).data!.sections[1]!.modules![1]!;
  const saved = await change(page, (sections) => {
    sections[1]!.modules!.splice(1, 0, { id: ADDED, component: 'cta', preset: cta.preset });
    return sections;
  });
  expect(saved.ok, JSON.stringify(saved.errors)).toBe(true);
  expect(await secondSectionBlocks(page)).toHaveLength(3);
  expect((await page.context().newPage().then((site) => site.goto('/fixture-linked')))?.status()).toBe(200);
});

test('a block moved in the template moves on the page', async ({ page }) => {
  await page.goto('/admin/fields-library/templates');
  const before = await secondSectionBlocks(page);
  const saved = await change(page, (sections) => {
    sections[1]!.modules!.reverse();
    return sections;
  });
  expect(saved.ok, JSON.stringify(saved.errors)).toBe(true);
  expect(await secondSectionBlocks(page)).toEqual([...before].reverse());
});

test('an empty slot removed from the template goes from the page', async ({ page }) => {
  await page.goto('/admin/fields-library/templates');
  const saved = await change(page, (sections) => {
    sections[1]!.modules = sections[1]!.modules!.filter((module) => module.id !== ADDED);
    return sections;
  });
  expect(saved.ok, JSON.stringify(saved.errors)).toBe(true);
  expect(await secondSectionBlocks(page)).toHaveLength(2);
});
