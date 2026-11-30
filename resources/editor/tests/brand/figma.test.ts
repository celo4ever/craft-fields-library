// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import type { App } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { useBrandFigmaStore } from '../../src/brand/figma';
import { formatValue, rowLabel } from '../../src/brand/figmaFormat';
import { useBrandStore } from '../../src/brand/store';
import { mountBrand } from '../../src/pages/brand/mount';
import { brandBoot, brandData, fakeServer, siteModel, type FakeServer } from './support';
import type { BrandBoot, FigmaRow, FigmaView } from '../../src/brand/types';

// The Brand page's «Figma» tab (docs/specs/BRAND-TOKENS.md §5, phase 5): the Brand's source, the export on disk, the rows
// a load would write with their choices, and a load through POST api/brand/figma, refused while the page has unsaved
// changes, a «both» row is unchosen or the page is read-only; a 409 shows the fresh rows.

let app: App | null = null;
let server: FakeServer;

const SOURCE = { fileKey: 'K', fileName: 'Kit', exportedAt: '2026-11-12T12:00:00Z', fingerprint: null, loadedAt: null };

/**
 * @pre none.
 * @post Returns a row of key with status, values and choices as the server gives them.
 */
function row(key: string, status: FigmaRow['status'], figma: unknown, brand: unknown, extra: Partial<FigmaRow> = {}): FigmaRow {
  const [kind, rest] = key.split(':') as [FigmaRow['kind'], string];
  const [slug, field] = rest.split('.');
  const defaults: Record<FigmaRow['status'], FigmaRow['default']> = { new: 'take', figma: 'take', brand: 'keep', both: null, removed: 'keep' };
  const choices: Record<FigmaRow['status'], FigmaRow['choices']> = { new: ['keep', 'take'], figma: ['keep', 'take'], brand: ['keep', 'take'], both: ['keep', 'take'], removed: ['keep', 'remove'] };
  return { key, kind, slug: slug as string, field: field ?? null, figma, brand, status, default: defaults[status], choices: choices[status], ...extra };
}

/**
 * @pre none.
 * @post Returns a Figma view for version v1 of a newer export of the Brand's file, with three rows.
 */
function view(overrides: Partial<FigmaView> = {}): FigmaView {
  return {
    source: SOURCE,
    export: { state: 'ready', file: { fileKey: 'K', fileName: 'Kit', exportedAt: '2026-11-20T10:00:00Z' }, fingerprint: 'abc', stamp: 'stamp-1', lines: [], errors: [], sameFile: true, loaded: false },
    rows: [
      row('color:primary-500', 'figma', '#112233', '#051b1d'),
      row('textStyle:h1.sizes', 'both', { base: 36, lg: 56 }, { base: 40 }),
      row('radius:md', 'removed', null, '8px'),
    ],
    errors: [],
    notes: [],
    unfilled: [],
    version: 'v1',
    ...overrides,
  };
}

/**
 * @pre replies are the GET api/brand/figma replies to queue.
 * @post Returns the mounted page with its Figma tab open, and its store.
 */
async function figmaTab(boot: Partial<BrandBoot> = {}, ...replies: Array<[number, unknown]>) {
  server = fakeServer();
  server.queue(...(replies.length > 0 ? replies : [[200, { ok: true, data: view() }] as [number, unknown]]));
  const el = document.createElement('div');
  el.id = 'fl-brand';
  el.setAttribute('data-boot', JSON.stringify(brandBoot(boot)));
  document.body.append(el);
  app = mountBrand(el, { fetch: server.fetch, toastMs: 10 });
  await flushPromises();
  const tab = Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Figma');
  tab?.click();
  // The tab is a chunk of its own: wait until it rendered and read its view.
  await vi.waitFor(() => expect(el.querySelector('[data-fl-figma-tab]')).not.toBeNull());
  await vi.waitFor(() => expect(el.querySelector('[data-fl-figma-tab] [data-fl-figma-export], [data-fl-figma-errors]')).not.toBeNull());
  await flushPromises();
  return { el, brand: useBrandStore(app.config.globalProperties.$pinia) };
}

/**
 * @pre el is the page root.
 * @post Returns the Load button.
 */
function loadButton(el: HTMLElement): HTMLButtonElement {
  return el.querySelector<HTMLButtonElement>('[data-action="figma-load"]') as HTMLButtonElement;
}

/**
 * @pre el is the page root.
 * @post The radio of the row's choice is checked.
 */
async function choose(el: HTMLElement, key: string, choice: string): Promise<void> {
  const input = el.querySelector<HTMLInputElement>(`[data-row="${key}"] [data-choice="${choice}"]`) as HTMLInputElement;
  input.checked = true;
  input.dispatchEvent(new Event('change', { bubbles: true }));
  await flushPromises();
}

afterEach(() => {
  app?.unmount();
  app = null;
  // The page writes its open tab in the URL: each test starts from none.
  window.history.replaceState(null, '', '/');
  document.body.innerHTML = '';
});

describe('the Figma tab', () => {
  it('is the last tab, reads the view, and shows the source, the export and the rows by kind with their defaults, without the live preview', async () => {
    const { el } = await figmaTab();

    expect(Array.from(el.querySelectorAll('[role="tab"]')).map((t) => t.textContent?.trim())).toEqual(['Colours', 'Typography', 'Spacing', 'Motion', 'Figma']);
    expect(server.requests.at(-1)).toMatchObject({ method: 'GET', url: '/admin/fields-library/api/brand/figma' });
    expect(el.querySelector('[data-fl-figma-source]')?.textContent).toContain('Kit');
    expect(el.querySelector('[data-fl-figma-export]')?.getAttribute('data-state')).toBe('ready');
    expect(Array.from(el.querySelectorAll('[data-fl-figma-rows] table')).map((t) => t.getAttribute('data-kind'))).toEqual(['color', 'textStyle', 'radius']);
    expect(el.querySelector<HTMLInputElement>('[data-row="color:primary-500"] [data-choice="take"]')?.checked).toBe(true);
    expect(el.querySelector<HTMLInputElement>('[data-row="radius:md"] [data-choice="keep"]')?.checked).toBe(true);
    expect(el.querySelectorAll('[data-row="radius:md"] [data-choice]')).toHaveLength(2);
    expect(el.querySelector('[data-row="textStyle:h1.sizes"]')?.className).toContain('open');
    expect(el.querySelector('aside[aria-label="Live preview"]')).toBeNull();
  });

  it('waits for a «both» row to be chosen, then loads the choices for the view\'s version and export stamp', async () => {
    const { el, brand } = await figmaTab();

    expect(loadButton(el).disabled).toBe(true);
    expect(el.querySelector('[data-fl-figma-blocker]')?.textContent).toContain('changed both in Figma and in the Brand');

    await choose(el, 'textStyle:h1.sizes', 'take');
    expect(loadButton(el).disabled).toBe(false);

    const loaded = siteModel();
    server.queue([200, { ok: true, data: { ...brandData(loaded, { version: 'v2' }), status: 'saved', figma: view({ rows: [], version: 'v2', export: { ...view().export, loaded: true } }) } }]);
    loadButton(el).click();
    for (let i = 0; i < 4; i++) {
      await flushPromises();
    }

    expect(server.requests.at(-1)).toMatchObject({
      method: 'POST',
      url: '/admin/fields-library/api/brand/figma',
      body: { choices: { 'color:primary-500': 'take', 'textStyle:h1.sizes': 'take', 'radius:md': 'keep' }, expectedVersion: 'v1', exportStamp: 'stamp-1' },
    });
    expect(brand.version).toBe('v2');
    expect(el.querySelector('[data-fl-figma-notice]')?.textContent).toContain('2 taken from Figma, 1 kept, 0 removed');
    expect(el.querySelector('[data-fl-figma-rows]')).toBeNull();
  });

  it('sets every row it can with Take all and Keep all', async () => {
    const { el } = await figmaTab();
    el.querySelector<HTMLButtonElement>('[data-action="figma-take-all"]')?.click();
    await flushPromises();

    expect(Array.from(el.querySelectorAll<HTMLInputElement>('[data-choice]:checked')).map((i) => i.closest('tr')?.getAttribute('data-row') + ':' + i.value)).toEqual([
      'color:primary-500:take',
      'textStyle:h1.sizes:take',
      'radius:md:keep',
    ]);

    el.querySelector<HTMLButtonElement>('[data-action="figma-keep-all"]')?.click();
    await flushPromises();
    expect(Array.from(el.querySelectorAll<HTMLInputElement>('[data-choice]:checked')).map((i) => i.value)).toEqual(['keep', 'keep', 'keep']);
  });

  it('will not load while the page has unsaved changes, or while read-only', async () => {
    const { el, brand } = await figmaTab();
    await choose(el, 'textStyle:h1.sizes', 'keep');
    brand.edit((d) => {
      d.colors[0]!.hex = '#000000';
    });
    await flushPromises();

    expect(loadButton(el).disabled).toBe(true);
    expect(el.querySelector('[data-fl-figma-blocker]')?.textContent).toContain('Save or discard the changes on this page first');

    app?.unmount();
    document.body.innerHTML = '';
    const readOnly = await figmaTab({ canEdit: false });

    expect(loadButton(readOnly.el).disabled).toBe(true);
    expect(readOnly.el.querySelector<HTMLFieldSetElement>('[data-row="color:primary-500"] fieldset')?.disabled).toBe(true);
    expect(readOnly.el.querySelector('[data-fl-figma-blocker]')?.textContent).toContain('Read-only');
  });

  it('shows the fresh rows on a 409: the Brand now for a version conflict, the new export for an export that changed', async () => {
    const { el, brand } = await figmaTab();
    await choose(el, 'textStyle:h1.sizes', 'keep');
    const fresh = view({ version: 'v9', rows: [row('color:primary-500', 'figma', '#998877', '#051b1d')] });
    server.queue([409, { ok: false, errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Brand was changed elsewhere.' }], data: { ...brandData(siteModel(), { version: 'v9' }), figma: fresh } }]);
    loadButton(el).click();
    for (let i = 0; i < 4; i++) {
      await flushPromises();
    }

    expect(brand.version).toBe('v9');
    expect(el.querySelector('[data-fl-figma-notice]')?.textContent).toContain('changed elsewhere');
    expect(el.querySelectorAll('[data-fl-figma-rows] tbody tr')).toHaveLength(1);
    expect(el.querySelector('[data-row="color:primary-500"] [data-side="figma"]')?.textContent).toContain('#998877');

    server.queue([409, { ok: false, errors: [{ path: 'exportStamp', code: 'export_changed', message: 'The export changed.' }], data: { ...brandData(siteModel(), { version: 'v9' }), figma: view({ version: 'v9', rows: [] }) } }]);
    loadButton(el).click();
    for (let i = 0; i < 4; i++) {
      await flushPromises();
    }

    expect(el.querySelector('[data-fl-figma-notice]')?.textContent).toContain('The Figma export changed');
    expect(el.querySelector('[data-fl-figma-rows]')).toBeNull();
  });

  it('reads its rows again after a save on the page, so a load never posts a version its rows were not computed for', async () => {
    const { brand } = await figmaTab();
    brand.edit((d) => {
      d.colors[0]!.hex = '#000000';
    });
    server.queue([200, { ok: true, data: brandData(siteModel(), { version: 'v2' }) }], [200, { ok: true, data: view({ version: 'v2' }) }]);
    await brand.save();
    for (let i = 0; i < 4; i++) {
      await flushPromises();
    }

    expect(server.requests.filter((r) => r.method === 'GET' && r.url.endsWith('/brand/figma'))).toHaveLength(2);
  });

  it('reads the export again on every visit and on «Check again», keeping the choices made while the export is the same', async () => {
    const { el } = await figmaTab();
    await choose(el, 'textStyle:h1.sizes', 'take');
    const gets = () => server.requests.filter((r) => r.method === 'GET' && r.url.endsWith('/brand/figma')).length;
    const tabNamed = (name: string) => Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === name) as HTMLButtonElement;

    server.queue([200, { ok: true, data: view() }]);
    tabNamed('Colours').click();
    await flushPromises();
    tabNamed('Figma').click();
    await vi.waitFor(() => expect(gets()).toBe(2));
    await flushPromises();
    expect(loadButton(el).disabled).toBe(false);

    server.queue([200, { ok: true, data: view({ export: { ...view().export, stamp: 'stamp-2' } }) }]);
    (el.querySelector('[data-action="figma-check"]') as HTMLButtonElement).click();
    for (let i = 0; i < 3; i++) {
      await flushPromises();
    }

    expect(gets()).toBe(3);
    expect(loadButton(el).disabled).toBe(true);
  });

  it('reads once more when asked while a read runs, so its rows are never older than the request', async () => {
    await figmaTab();
    const figma = useBrandFigmaStore(app!.config.globalProperties.$pinia);
    server.queue([200, { ok: true, data: view() }], [200, { ok: true, data: view({ version: 'v1', rows: [] }) }]);
    const first = figma.load();
    void figma.load();
    await first;
    for (let i = 0; i < 3; i++) {
      await flushPromises();
    }

    expect(server.requests.filter((r) => r.method === 'GET' && r.url.endsWith('/brand/figma'))).toHaveLength(3);
    expect(figma.view?.rows).toEqual([]);
  });

  it('takes no edit on the page while a load runs, since its answer replaces the Brand the page holds', async () => {
    const { el, brand } = await figmaTab();
    await choose(el, 'textStyle:h1.sizes', 'take');
    server.queue([200, { ok: true, data: { ...brandData(siteModel(), { version: 'v2' }), status: 'saved', figma: view({ rows: [], version: 'v2' }) } }]);
    const before = JSON.parse(JSON.stringify(brand.draft));
    loadButton(el).click();

    expect(brand.busy).toBe(true);
    brand.edit((d) => {
      d.layout.sectionMax = '1200px';
    });
    expect(brand.draft).toEqual(before);
    for (let i = 0; i < 4; i++) {
      await flushPromises();
    }
    expect(brand.busy).toBe(false);
    expect(brand.editable).toBe(true);
  });

  it('asks before it loads another Figma file than the Brand\'s own', async () => {
    const other = view({ rows: [row('color:primary-500', 'figma', '#112233', '#051b1d')], export: { ...view().export, file: { fileKey: 'O', fileName: 'Other kit', exportedAt: '2026-11-20T10:00:00Z' }, sameFile: false } });
    const { el } = await figmaTab({}, [200, { ok: true, data: other }]);

    expect(el.querySelector('[data-fl-figma-other-file]')?.textContent).toContain('another Figma file');
    loadButton(el).click();
    await flushPromises();
    const posts = (): number => server.requests.filter((r) => r.method === 'POST').length;

    expect(posts()).toBe(0);
    expect(document.querySelector('[data-action="figma-confirm-other"]')).not.toBeNull();

    server.queue([200, { ok: true, data: { ...brandData(siteModel(), { version: 'v2' }), status: 'saved', figma: view({ rows: [], version: 'v2' }) } }]);
    document.querySelector<HTMLButtonElement>('[data-action="figma-confirm-other"]')?.click();
    for (let i = 0; i < 4; i++) {
      await flushPromises();
    }
    expect(posts()).toBe(1);
  });

  it('says what each export state means, and shows what refuses every load', async () => {
    const states: Record<string, string> = {};
    for (const state of ['missing', 'refused', 'invalid'] as const) {
      const { el } = await figmaTab({}, [200, { ok: true, data: view({ rows: [], export: { ...view().export, state, stamp: null, errors: state === 'invalid' ? ['No Mobile mode.'] : [] } }) }]);
      states[state] = el.querySelector('[data-fl-figma-export]')?.textContent ?? '';
      app?.unmount();
      document.body.innerHTML = '';
    }
    const { el } = await figmaTab({}, [200, { ok: true, data: view({ errors: ['The colour «x» is reserved.'] }) }]);

    expect(states['missing']).toContain('figma-prepare');
    expect(states['refused']).toContain('not the export Figma gave');
    expect(states['invalid']).toContain('does not read');
    expect(el.querySelector('[data-fl-figma-blocking]')?.textContent).toContain('reserved');
    expect(loadButton(el).disabled).toBe(true);
  });
});

describe('the URL', () => {
  it('opens the tab its `tab` parameter names, and names the open tab, so a link opens it and a reload keeps it', async () => {
    window.history.replaceState(null, '', '/admin/fields-library/brand?tab=figma');
    server = fakeServer();
    server.queue([200, { ok: true, data: view() }]);
    const el = document.createElement('div');
    el.id = 'fl-brand';
    el.setAttribute('data-boot', JSON.stringify(brandBoot()));
    document.body.append(el);
    app = mountBrand(el, { fetch: server.fetch, toastMs: 10 });
    await vi.waitFor(() => expect(el.querySelector('[data-fl-figma-tab]')).not.toBeNull());

    expect(el.querySelector('[role="tab"][aria-selected="true"]')?.textContent?.trim()).toBe('Figma');

    (Array.from(el.querySelectorAll<HTMLButtonElement>('[role="tab"]')).find((t) => t.textContent?.trim() === 'Spacing') as HTMLButtonElement).click();
    await flushPromises();
    expect(new URLSearchParams(window.location.search).get('tab')).toBe('spacing');
    window.history.replaceState(null, '', '/');
  });
});

describe('how a row reads', () => {
  it('names the token and its field, and reads values per breakpoint, italic and named tokens', () => {
    expect(rowLabel(row('textStyle:h1.sizes', 'figma', null, null))).toBe('h1 · size');
    expect(rowLabel(row('layout:sectionMax', 'figma', null, null))).toBe('Content width');
    expect(formatValue({ base: 16, md: 18 })).toBe('base 16 · md 18');
    expect(formatValue(true, 'italic')).toBe('Italic');
    expect(formatValue({ name: 'Accent', fill: {} })).toBe('Accent');
    expect(formatValue(null)).toBe('—');
  });
});
