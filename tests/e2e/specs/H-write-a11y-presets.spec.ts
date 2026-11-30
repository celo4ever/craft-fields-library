import { execFileSync } from 'node:child_process';
import { readFileSync, readdirSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { expect, test, type Page } from '@playwright/test';
import { audit, report } from '../a11y';

// Every preset the plugin ships, under the default Brand, the one a new site starts with (docs/specs/A11Y.md): each one
// in the CP's preview frame, which inlines the stored Brand's CSS, as it starts and in every preview state its
// component declares (a menu open, a form's errors and its success). WRITES: it saves the Brand to a file, loads the
// default one (brand/save --defaults, brand/load) and loads the saved one back at the end, which rewrites Project
// Config and _fl-brand.css as they were (project.yaml's dateModified moves). Run it around a DB snapshot.
test.describe.configure({ mode: 'serial' });

const here = dirname(fileURLToPath(import.meta.url));
const plugin = resolve(here, '../../..');
const siteRoot = process.env.FL_E2E_SITE_ROOT ?? resolve(plugin, '../..');
const WORK = '/var/www/html/storage/fields-library/a11y';

/**
 * @pre DDEV runs the site.
 * @post Runs `craft fields-library/brand/<args>` in the container; throws when it fails.
 */
function brand(...args: string[]): void {
  execFileSync('ddev', ['craft', `fields-library/brand/${args[0]}`, ...args.slice(1)], { cwd: siteRoot, stdio: 'pipe' });
}

/**
 * @pre none.
 * @post Returns every shipped preset, {component, handle, uid}, from src/components/<component>/presets/*.json.
 */
function shipped(): Array<{ component: string; handle: string; uid: string }> {
  const components = resolve(plugin, 'src/components');
  return readdirSync(components)
    .filter((c) => !c.startsWith('_'))
    .flatMap((c) => {
      const dir = resolve(components, c, 'presets');
      let files: string[];
      try {
        files = readdirSync(dir).filter((f) => f.endsWith('.json')).sort();
      } catch {
        return [];
      }
      return files.map((f) => {
        const preset = JSON.parse(readFileSync(resolve(dir, f), 'utf8'));
        return { component: preset.component as string, handle: preset.handle as string, uid: preset.uid as string };
      });
    });
}

/**
 * @pre schemas/manifests.json is current (Pest fails when it is stale).
 * @post Returns each component's preview states, handle => their keys, as the preview's ?states= takes them.
 */
function previewStates(): Record<string, string[]> {
  const manifests = JSON.parse(readFileSync(resolve(plugin, 'schemas/manifests.json'), 'utf8')).components as Record<string, { editor?: { previewStates?: Array<{ key: string }> } }>;
  return Object.fromEntries(Object.entries(manifests).map(([handle, m]) => [handle, (m.editor?.previewStates ?? []).map((state) => state.key)]));
}

/**
 * @pre page is open.
 * @post Resolves once its fonts are loaded and its network is quiet.
 */
async function settle(page: Page): Promise<void> {
  await page.waitForLoadState('networkidle');
  await page.evaluate(() => document.fonts.ready.then(() => undefined));
}

let loaded = false;

test.beforeAll(() => {
  brand('save', `${WORK}/original.json`);
  brand('save', `${WORK}/default.json`, '--defaults');
  brand('load', `${WORK}/default.json`);
  loaded = true;
});

test.afterAll(() => {
  if (loaded) {
    brand('load', `${WORK}/original.json`);
  }
});

test('every shipped preset meets WCAG 2.2 AA under the default Brand', async ({ page }) => {
  test.setTimeout(600_000);
  const presets = shipped();
  const states = previewStates();
  expect(presets.length).toBeGreaterThan(0);
  const remaining = [];
  for (const preset of presets) {
    for (const state of [null, ...(states[preset.component] ?? [])]) {
      await page.goto(`/admin/fields-library/preview/${preset.uid}${state === null ? '' : `?states=${state}`}`);
      await settle(page);
      remaining.push(...(await audit(page, `preset/${preset.component}/${preset.handle}${state === null ? '' : `/${state}`}`)));
    }
  }
  expect(remaining, report(remaining)).toEqual([]);
});

test('the Brand page\'s contrast check agrees: no shipped preset has a text below AA under the default Brand', async ({ page }) => {
  test.setTimeout(300_000);
  const uids = new Set(shipped().map((preset) => preset.uid));
  await page.goto('/admin/fields-library/brand');
  await page.locator('[data-action="check-contrast"]').click();
  await expect(page.locator('[data-contrast-summary]')).toContainText('presets', { timeout: 280_000 });
  const failing = await page.locator('[data-contrast-preset]').evaluateAll((items) => items.map((item) => item.getAttribute('data-contrast-preset')));
  expect(failing.filter((uid) => uid !== null && uids.has(uid))).toEqual([]);
});
