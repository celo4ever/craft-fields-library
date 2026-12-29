// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { App } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { checkPresets, contrastIn, findingsOf, type ContrastResult } from '../../src/brand/contrast';
import { useBrandStore } from '../../src/brand/store';
import { mountBrand } from '../../src/pages/brand/mount';
import { brandBoot, fakeServer } from './support';
import type { BrandBoot } from '../../src/brand/types';

// The Brand contrast check (docs/specs/A11Y.md §3): axe's color-contrast results as findings, the live line under the
// component preview and the Contrast card. axe itself runs only in a browser: the browser suite (E-brand) runs it.

vi.mock('../../src/brand/contrast', async (original) => ({
  ...(await original<typeof import('../../src/brand/contrast')>()),
  checkPresets: vi.fn(),
  contrastIn: vi.fn(),
}));
vi.mock('../../../figma/fidelity.js', () => ({ settleIn: vi.fn(async () => undefined) }));

const HERO = '22222222-2222-4222-8222-222222222222';
const FAILING: ContrastResult = { failing: [{ node: 'button', ratio: 1.53, required: 4.5, fg: '#ffffff', bg: '#facc15', count: 2 }], unmeasured: 1 };

let app: App | null = null;

beforeEach(() => {
  vi.mocked(contrastIn).mockResolvedValue({ failing: [], unmeasured: 0 });
});

afterEach(() => {
  app?.unmount();
  app = null;
  document.body.innerHTML = '';
  vi.mocked(checkPresets).mockReset();
  vi.mocked(contrastIn).mockReset();
});

/**
 * @pre none.
 * @post Returns the Brand page mounted from boot over a fake server, and its store.
 */
async function page(overrides: Partial<BrandBoot> = {}) {
  const el = document.createElement('div');
  el.id = 'fl-brand';
  el.setAttribute('data-boot', JSON.stringify(brandBoot(overrides)));
  document.body.append(el);
  app = mountBrand(el, { fetch: fakeServer().fetch, toastMs: 10 });
  await flushPromises();
  return { el, brand: useBrandStore(app.config.globalProperties.$pinia) };
}

/**
 * @pre target selects one node; data is a color-contrast check's data.
 * @post Returns an axe node result of the color-contrast rule.
 */
function axeNode(target: string, data: Record<string, unknown>) {
  return { target: [target], any: [{ id: 'color-contrast', data }], all: [], none: [], html: '', impact: 'serious' } as never;
}

describe('findingsOf', () => {
  it('groups failing texts by element and colours, takes the ratio AA asks, and counts the undecided ones', () => {
    const fail = { fgColor: '#ffffff', bgColor: '#facc15', contrastRatio: 1.53, expectedContrastRatio: '4.5:1' };
    const results = {
      violations: [
        { id: 'color-contrast', nodes: [axeNode('.a', fail), axeNode('.b', fail), axeNode('.c', { ...fail, fgColor: '#eeeeee', contrastRatio: 2.9, expectedContrastRatio: '3:1' })] },
        { id: 'image-alt', nodes: [axeNode('img', {})] },
      ],
      incomplete: [{ id: 'color-contrast', nodes: [axeNode('.d', {}), axeNode('.e', {})] }],
    } as never;
    const nodes: Record<string, string | null> = { '.a': 'button', '.b': 'button', '.c': null };

    expect(findingsOf(results, (selector) => nodes[selector] ?? null)).toEqual({
      failing: [
        { node: 'button', ratio: 1.53, required: 4.5, fg: '#ffffff', bg: '#facc15', count: 2 },
        { node: null, ratio: 2.9, required: 3, fg: '#eeeeee', bg: '#facc15', count: 1 },
      ],
      unmeasured: 2,
    });
  });
});

describe('the Contrast card', () => {
  it('checks the presets whose Brand is active and links each failing element to its editor', async () => {
    const presets = [...brandBoot().previewPresets, { uid: '33333333-3333-4333-8333-333333333333', component: 'area-hero', handle: 'default', name: 'Area hero', active: false }];
    vi.mocked(checkPresets).mockImplementation(async (list) => list.map((preset) => ({ preset, result: preset.uid === HERO ? FAILING : { failing: [], unmeasured: 0 } })));
    const { el } = await page({ previewPresets: presets });

    (el.querySelector('[data-action="check-contrast"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(vi.mocked(checkPresets).mock.calls[0]?.[0].map((p) => p.uid)).toEqual(['11111111-1111-4111-8111-111111111111', HERO]);
    expect(el.querySelector('[data-contrast-summary]')?.textContent).toContain('2 texts below WCAG AA in 1 of 2 presets.');
    expect(el.querySelector('[data-contrast-summary]')?.textContent).toContain('1 text sits over an image or a gradient');
    const links = el.querySelectorAll<HTMLAnchorElement>(`[data-contrast-preset="${HERO}"] [data-action="edit-contrast"]`);
    expect(Array.from(links).map((a) => a.getAttribute('href'))).toEqual([`/admin/fields-library/presets/hero/${HERO}?node=button`]);
    expect(links[0]?.getAttribute('aria-label')).toBe('Edit button in Split');
    expect(el.querySelector('[data-contrast-stale]')).toBeNull();
  });

  it('says a result is of earlier colours once the draft changes', async () => {
    vi.mocked(checkPresets).mockImplementation(async (list) => list.map((preset) => ({ preset, result: { failing: [], unmeasured: 0 } })));
    const { el, brand } = await page();
    (el.querySelector('[data-action="check-contrast"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(el.querySelector('[data-contrast-summary]')?.textContent).toContain('All 2 presets meet WCAG AA');

    brand.setGroupColor('primary', '#facc15');
    await flushPromises();
    expect(el.querySelector('[data-contrast-stale]')?.textContent).toContain('earlier colours');
  });

  it('aborts an in-flight preset check on unmount and ignores the abort error', async () => {
    let passedSignal: AbortSignal | undefined;
    vi.mocked(checkPresets).mockImplementation((_list, _url, _style, _doc, _onPreset, signal) => {
      passedSignal = signal;
      return new Promise((_resolve, reject) => {
        signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')), { once: true });
      });
    });
    const { el } = await page();
    (el.querySelector('[data-action="check-contrast"]') as HTMLButtonElement).click();
    await flushPromises();
    expect(passedSignal?.aborted).toBe(false);

    app?.unmount();
    app = null;
    await flushPromises();
    expect(passedSignal?.aborted).toBe(true);
  });

  it('stops checkPresets early and removes its measuring frame when aborted', async () => {
    const actual = await vi.importActual<typeof import('../../src/brand/contrast')>('../../src/brand/contrast');
    const controller = new AbortController();
    const doc = document.implementation.createHTMLDocument('host');
    const presets = brandBoot().previewPresets;
    const seen: number[] = [];

    const promise = actual.checkPresets(presets, '/admin/fields-library/preview', () => {}, doc, (i) => {
      seen.push(i);
      controller.abort();
    }, controller.signal);

    await expect(promise).rejects.toMatchObject({ name: 'AbortError' });
    expect(seen).toEqual([0]);
    expect(doc.querySelectorAll('iframe')).toHaveLength(0);
  });
});

describe('the live contrast line', () => {
  it('measures the shown preset after each injection', async () => {
    vi.mocked(contrastIn).mockResolvedValue(FAILING);
    const { el } = await page();
    const frame = el.querySelector('[data-brand-frame]') as HTMLIFrameElement;
    frame.dispatchEvent(new Event('load'));
    await flushPromises();

    const line = el.querySelector('[data-contrast-live]');
    expect(vi.mocked(contrastIn)).toHaveBeenCalledWith(frame.contentDocument);
    expect(line?.textContent).toContain('Contrast: 2 texts below WCAG AA.');
    expect(line?.querySelector('[data-node="button"]')?.textContent).toContain('1.53:1, needs 4.5:1');
  });

  it('keeps no error of a document the frame has left', async () => {
    let fail: (reason: Error) => void = () => undefined;
    // The first measure fails late; the next one, of the document shown since, has not answered yet.
    vi.mocked(contrastIn)
      .mockReturnValueOnce(new Promise((_resolve, reject) => (fail = reject)))
      .mockReturnValue(new Promise(() => undefined));
    const { el } = await page();
    const frame = el.querySelector('[data-brand-frame]') as HTMLIFrameElement;
    frame.dispatchEvent(new Event('load'));
    await flushPromises();
    const next = document.implementation.createHTMLDocument('next preset');
    Object.defineProperty(frame, 'contentDocument', { configurable: true, get: () => next });
    fail(new Error('measured on the preset shown before'));
    await flushPromises();

    expect(el.querySelector('[data-contrast-live]')?.textContent).toBe('Measuring contrast…');
  });

  it('does not measure a preset whose Brand is not active', async () => {
    const presets = brandBoot().previewPresets.map((p) => ({ ...p, active: false }));
    const { el } = await page({ previewPresets: presets });
    (el.querySelector('[data-brand-frame]') as HTMLIFrameElement).dispatchEvent(new Event('load'));
    await flushPromises();

    expect(vi.mocked(contrastIn)).not.toHaveBeenCalled();
    expect(el.querySelector('[data-contrast-live]')?.textContent).toContain('Its Brand is not active');
  });
});
