import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it, vi } from 'vitest';
import type { LineMeasureSpec } from '../../src/line/types';

// «Check automatically» measures in a frame of the reviewer's page (measure.ts). Here the frame is a stand-in whose
// document settles at once, so what it does with fonts that did not load is read without a browser.
const frame = vi.hoisted(() => ({ style: {} as Record<string, string>, contentDocument: null as unknown, remove: vi.fn() }));
vi.mock('../../src/preview/measuringFrame', () => ({ measuringFrame: () => frame, frameLoaded: async () => undefined }));

const { measureImport } = await import('../../src/line/measure');

const structure = JSON.parse(readFileSync(resolve(dirname(fileURLToPath(import.meta.url)), '../../../../tests/fixtures/figma/home-nav/expected/structure.json'), 'utf8'));

describe('«Check automatically» with a font that did not load', () => {
  it.each([
    ['a face whose file failed', [{ family: '"Manrope"', weight: '400', style: 'normal', status: 'error' }], /not measured.*Manrope 400 normal/],
    ['a declared family whose stylesheet failed, so it has no face', [], /not measured.*Manrope, which has no font face/],
  ])('rejects on %s, so the check records nothing, and removes its frame', async (_, faces, message) => {
    frame.remove.mockClear();
    frame.contentDocument = {
      defaultView: { requestAnimationFrame: (callback: () => void) => callback() },
      fonts: Object.assign(faces, { ready: Promise.resolve() }),
      images: [],
      getAnimations: () => [],
      head: { append: () => undefined },
      createElement: () => ({ textContent: '' }),
      querySelectorAll: () => [],
      querySelector: (selector: string) => (selector === 'meta[name="fl-fonts"]' ? { getAttribute: () => '["Manrope"]' } : null),
    };
    const spec = { structure, previewUrl: 'about:blank' } as unknown as LineMeasureSpec;

    await expect(measureImport(spec, {} as Document, () => undefined)).rejects.toThrow(message);
    expect(frame.remove).toHaveBeenCalled();
  });
});
