// @vitest-environment happy-dom
import { setActivePinia, createPinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createBrandApi } from '../../src/brand/api';
import { fontStack } from '../../src/brand/css';
import { fallbackFrom, measureFallbacks } from '../../src/brand/fontMetrics';
import { useBrandStore } from '../../src/brand/store';
import { brandData, fakeServer, siteModel, type FakeServer } from './support';

// A Brand font's fallback (docs/specs/P4-BRAND.md §6): the measured part of a link or upload font, the stack every font
// takes, and the save that sends the measured fallback. A canvas only measures in a browser: E-write-brand measures.

vi.mock('../../src/brand/fontMetrics', async (original) => ({
  ...(await original<typeof import('../../src/brand/fontMetrics')>()),
  measureFallbacks: vi.fn(),
}));

let server: FakeServer;

beforeEach(() => {
  setActivePinia(createPinia());
  server = fakeServer();
  vi.mocked(measureFallbacks).mockReset();
});

/**
 * @pre none.
 * @post Returns the Brand store initialised with this site's brand over the fake server.
 */
function store() {
  const brand = useBrandStore();
  brand.init(brandData(siteModel()), createBrandApi({ api: '/admin/fields-library/api', csrfToken: 'tok', fetch: server.fetch }));
  return brand;
}

describe('fallbackFrom', () => {
  it('sizes Arial to the font as FontFallback::forMetrics() does: its width ratio, each metric over the adjusted em', () => {
    // DM Sans's capsize metrics per em against Arial's: PHP gives 104.53 %, 94.9 %, 29.66 %.
    expect(fallbackFrom({ ascent: 0.992, descent: 0.31, width: 0.466 }, { ascent: 0.905, descent: 0.212, width: 913 / 2048 })).toEqual({
      local: 'Arial',
      sizeAdjust: 104.53,
      ascent: 94.9,
      descent: 29.66,
      lineGap: 0,
    });
  });
});

describe('the font stack', () => {
  it('names the family, then its fallback face, then sans-serif, as FontFallback::stack()', () => {
    expect(fontStack('Brand Sans')).toBe("'Brand Sans', 'Brand Sans Fallback', sans-serif");
  });
});

describe('saving a link or upload font', () => {
  it('sends the fallback measured for it, and none for a Google font', async () => {
    const fallback = { local: 'Arial' as const, sizeAdjust: 101.2, ascent: 95.1, descent: 25.4, lineGap: 0 };
    vi.mocked(measureFallbacks).mockResolvedValue({ principal: fallback });
    const brand = store();
    brand.setSecondaryFont(true);
    brand.edit((m) => {
      m.fonts[0]!.source = 'upload';
      m.fonts[1]!.fallback = fallback;
    });
    const saved = siteModel();
    saved.fonts[0] = { ...saved.fonts[0]!, source: 'upload', fallback };
    server.queue([200, { ok: true, data: brandData(saved, { version: 'v2' }) }]);
    await brand.save();

    const sent = (server.requests[0]?.body?.brand as { fonts: Array<{ slug: string; fallback: unknown }> }).fonts;
    expect(vi.mocked(measureFallbacks).mock.calls[0]?.[3]).toEqual({ principal: 'Manrope' });
    expect(sent.find((f) => f.slug === 'principal')?.fallback).toEqual(fallback);
    expect(sent.find((f) => f.slug === 'secondary')?.fallback).toBeNull();
  });

  it('cleans up the temporary measure style and font links after measuring', async () => {
    const actual = await vi.importActual<typeof import('../../src/brand/fontMetrics')>('../../src/brand/fontMetrics');
    const doc = document.implementation.createHTMLDocument('measure');
    Object.defineProperty(doc, 'fonts', {
      configurable: true,
      value: { load: vi.fn().mockRejectedValue(new Error('offline')) },
    });
    const result = await actual.measureFallbacks(
      doc,
      [{ slug: 'principal', family: 'Brand Sans', href: 'https://cdn.example/f.css', fileUrl: null }],
      "@font-face { font-family: 'Brand Sans'; src: url('https://cdn.example/f.woff2'); }",
      { principal: 'Brand Sans' },
    );

    expect(result).toEqual({ principal: null });
    expect(doc.getElementById('fl-brand-measure-fonts')).toBeNull();
    expect(doc.querySelectorAll('link[data-fl-brand-live="fl-brand-measure-fonts"]')).toHaveLength(0);
  });
});
