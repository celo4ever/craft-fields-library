/// <reference types="node" />
// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import type { App } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { useBrandStore } from '../../src/brand/store';
import { mountBrand } from '../../src/pages/brand/mount';
import type { BrandBoot, BrandFile, BrandLoad } from '../../src/brand/types';
import { brandBoot, fakeServer, hexOf, siteModel, type FakeServer } from './support';

// The Brand file on the Brand page (docs/specs/P4-BRAND.md §9): Export downloads the whole Brand; Import previews what
// a file changes (the server writes nothing) and loads it on confirm. The answers are the API's pins
// (tests/golden/api/brand.*.txt), so the page meets the wire format the server sends.

const GOLDEN = resolve(__dirname, '../../../../tests/golden/api');

/**
 * @pre tests/golden/api/<name>.txt exists.
 * @post Returns [status, envelope] as pinned.
 */
function pinned(name: string): [number, { ok: boolean; data?: unknown; errors?: unknown[]; warnings?: unknown[] }] {
  const [status, body] = readFileSync(resolve(GOLDEN, `${name}.txt`), 'utf8').split('\n', 2) as [string, string];
  return [Number(status), JSON.parse(body)];
}

const FILE = pinned('brand.file')[1].data as BrandFile;
const DRY_RUN = pinned('brand.load.dry-run');

let app: App | null = null;
let server: FakeServer;

/**
 * @pre none.
 * @post Returns the mounted Brand page over a fresh fake server, its root and its store.
 */
async function page(overrides: Partial<BrandBoot> = {}) {
  server = fakeServer();
  const el = document.createElement('div');
  el.setAttribute('data-boot', JSON.stringify(brandBoot(overrides)));
  document.body.append(el);
  app = mountBrand(el, { fetch: server.fetch, toastMs: 10 });
  await flushPromises();
  return { el, brand: useBrandStore(app.config.globalProperties.$pinia) };
}

/**
 * @pre el is the page root; text is a file's content.
 * @post The Import input holds a file named name with text, and its change event ran.
 */
async function choose(el: HTMLElement, name: string, text: string): Promise<void> {
  const input = el.querySelector<HTMLInputElement>('[data-field="brand-file"]')!;
  Object.defineProperty(input, 'files', { configurable: true, value: [new File([text], name, { type: 'application/json' })] });
  input.dispatchEvent(new Event('change', { bubbles: true }));
  await flushPromises();
  await flushPromises();
}


afterEach(() => {
  app?.unmount();
  app = null;
  document.body.innerHTML = '';
  document.head.innerHTML = '';
  vi.restoreAllMocks();
});

describe('the Brand file', () => {
  it('exports the whole Brand as a download named for the site and the day', async () => {
    const { el } = await page();
    const created: Blob[] = [];
    vi.spyOn(URL, 'createObjectURL').mockImplementation((blob) => {
      created.push(blob as Blob);
      return 'blob:brand';
    });
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => undefined);
    const clicked: HTMLAnchorElement[] = [];
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      clicked.push(this);
    });
    server.queue(pinned('brand.file'));
    el.querySelector<HTMLButtonElement>('[data-action="export-brand"]')!.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'GET' });
    expect(server.requests.at(-1)!.url).toBe('/admin/fields-library/api/brand/file');
    expect(clicked).toHaveLength(1);
    expect(clicked[0]!.download).toBe('brand-craft-base-2026-10-23.json');
    expect(JSON.parse(await created[0]!.text())).toEqual(FILE);
  });

  it('previews what a file changes, writing nothing, and loads it on confirm', async () => {
    const { el, brand } = await page();
    server.queue(DRY_RUN);
    await choose(el, 'area.json', JSON.stringify(FILE));

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', body: { file: FILE, dryRun: true, expectedVersion: 'v1' } });
    const dialog = document.querySelector<HTMLElement>('[role="dialog"]')!;
    expect(dialog.textContent).toContain('Load the Brand of “area.json”?');
    expect([...dialog.querySelectorAll('[data-fl-brand-changes] li')].map((li) => li.textContent)).toEqual([...(DRY_RUN[1].data as BrandLoad).changes]);

    const area = siteModel();
    area.colors.find((c) => c.slug === 'primary-500')!.hex = '#3d4a1c';
    const loaded = { ...(DRY_RUN[1].data as BrandLoad), dryRun: false, version: 'v9', brand: area };
    server.queue([200, { ok: true, data: loaded, warnings: [] }]);
    dialog.querySelector<HTMLButtonElement>('[data-action="confirm-load"]')!.click();
    await flushPromises();

    expect(server.requests.at(-1)).toMatchObject({ method: 'POST', body: { file: FILE, dryRun: false, expectedVersion: 'v1' } });
    expect(brand.version).toBe('v9');
    expect(hexOf(brand.saved, 'primary-500')).toBe('#3d4a1c');
    expect(brand.dirty).toBe(false);
    expect(document.querySelector('[role="dialog"]')).toBeNull();
    expect(el.querySelector('[data-fl-brand-loaded]')?.textContent).toContain('Loaded the Brand of “area.json”.');
  });

  it('says why a file is refused: not JSON, or no Brand file', async () => {
    const { el } = await page();
    await choose(el, 'notes.txt', 'not json');
    expect(el.textContent).toContain('“notes.txt” is not a JSON file, so it holds no Brand.');
    expect(server.requests).toHaveLength(0);

    server.queue(pinned('brand.load.not-a-file'));
    await choose(el, 'foundations.json', JSON.stringify({ schema: 'figma-foundations@1' }));
    expect(el.textContent).toContain('This is not a Brand file');
    expect(document.querySelector('[role="dialog"]')).toBeNull();
  });

  it('keeps nothing when the person cancels, and warns that unsaved changes are discarded', async () => {
    const { el, brand } = await page();
    brand.setGroupColor('neutral', '#111111');
    server.queue(DRY_RUN);
    await choose(el, 'area.json', JSON.stringify(FILE));
    const dialog = document.querySelector<HTMLElement>('[role="dialog"]')!;

    expect(dialog.querySelector('[data-fl-brand-dirty-note]')?.textContent).toBe('The unsaved changes on this page are discarded.');
    dialog.querySelector<HTMLButtonElement>('[data-action="cancel-load"]')!.click();
    await flushPromises();
    expect(brand.pendingFile).toBeNull();
    expect(server.requests).toHaveLength(1);
    expect(hexOf(brand.draft, 'neutral-500')).toBe('#111111');
  });

  it('exports while read-only, and imports only where the Brand can be changed', async () => {
    const { el } = await page({ canEdit: false });

    expect(el.querySelector('[data-action="export-brand"]')).not.toBeNull();
    expect(el.querySelector('[data-action="import-brand"]')).toBeNull();
  });
});
