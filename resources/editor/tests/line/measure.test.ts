import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it, vi } from 'vitest';
import type { LineMeasureSpec } from '../../src/line/types';

// «Check automatically» measures in a frame of the reviewer's page (measure.ts). Here the frame is a stand-in whose
// document settles at once, so what it does with fonts that did not load is read without a browser.
const frame = vi.hoisted(() => ({ style: {} as Record<string, string>, contentDocument: null as unknown, remove: vi.fn() }));
vi.mock('../../src/preview/measuringFrame', () => ({ measuringFrame: () => frame, frameLoaded: async () => undefined }));
// The walk's in-page readers run as they are unless a test gives them a stand-in's answers: a stand-in document has no
// layout to read a ring from.
vi.mock('../../../figma/fidelity.js', async (importOriginal) => {
  const real = await importOriginal<typeof import('../../../figma/fidelity.js')>();
  return { ...real, focusablesIn: vi.fn(real.focusablesIn), keyboardFocus: vi.fn(real.keyboardFocus), ringIn: vi.fn(real.ringIn), cutIn: vi.fn(real.cutIn), measureIn: vi.fn(real.measureIn), styleIn: vi.fn(real.styleIn), layoutIn: vi.fn(real.layoutIn) };
});

const fidelity = await import('../../../figma/fidelity.js');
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


describe('«Check automatically» walks the keyboard focus', () => {
  const want = { outside: { style: 'solid', width: '2px', offset: '2px', color: 'rgb(12, 95, 214)' }, inside: { style: 'solid', width: '2px', offset: '-2px', color: 'rgb(12, 95, 214)' } };
  const ring = { style: 'solid', width: '2px', offset: '2px', color: 'rgb(12, 95, 214)', shadow: 'none', radii: [0, 0, 0, 0], w: 120, h: 40 };
  const widths = Object.keys(structure.nodes.find((node: { id: string }) => node.id === structure.root).size);
  type Box = { id: string; scrollLeft: number; scrollTop: number; parentElement: Box | null };

  /**
   * @pre order(focused) gives the focus order with focused (an id, or null before the walk) holding the focus;
   *      focus is what keyboardFocus() answers.
   * @post Returns the reviewer's page (its Check button focused, scrolled to 10, 300) and the frame's document
   *       (settling at once, its root scrolled to 0, 40), the in-page readers answering for elements of a strip that
   *       focusing scrolls to 200, the frame's root to 500, and the cta's ring of the wrong width.
   */
  const pages = (order: (focused: string | null) => string[] = () => ['link', 'cta'], focus: 'shown' | 'plain' = 'shown') => {
    const button = { focus: vi.fn() };
    const host = { activeElement: button, defaultView: { scrollX: 10, scrollY: 300, scrollTo: vi.fn() } };
    const html: Box = { id: 'html', scrollLeft: 0, scrollTop: 40, parentElement: null };
    const strip: Box = { id: 'strip', scrollLeft: 0, scrollTop: 0, parentElement: html };
    const elements = new Map<string, Box>();
    const element = (id: string): Box => elements.get(id) ?? elements.set(id, { id, scrollLeft: 0, scrollTop: 0, parentElement: strip }).get(id)!;
    let focused: string | null = null;
    const active = { blur: vi.fn(() => { focused = null; }) };
    frame.contentDocument = {
      defaultView: { requestAnimationFrame: (callback: () => void) => callback(), getComputedStyle: () => ({}) },
      activeElement: active,
      fonts: Object.assign([], { ready: Promise.resolve() }),
      images: [],
      getAnimations: () => [],
      head: { append: () => undefined },
      createElement: () => ({ textContent: '' }),
      querySelectorAll: () => [],
      querySelector: () => null,
    };
    frame.remove.mockClear();
    vi.mocked(fidelity.measureIn).mockReturnValue({});
    vi.mocked(fidelity.styleIn).mockReturnValue({});
    vi.mocked(fidelity.layoutIn).mockReturnValue({ scroll: 0, nodes: [] });
    vi.mocked(fidelity.focusablesIn).mockImplementation(() => order(focused).map(element) as unknown as Element[]);
    vi.mocked(fidelity.keyboardFocus).mockImplementation((element) => {
      focused = (element as unknown as Box).id;
      strip.scrollLeft = 200;
      html.scrollTop = 500;
      return focus;
    });
    vi.mocked(fidelity.ringIn).mockImplementation(() => ({ key: focused!, seen: false, ring: focused === 'cta' ? { ...ring, width: '1px' } : ring, around: null, want }));
    vi.mocked(fidelity.cutIn).mockReturnValue({ px: 0, by: null });
    for (const reader of [fidelity.measureIn, fidelity.layoutIn, fidelity.keyboardFocus]) vi.mocked(reader).mockClear();
    return { host, button, active, html, strip };
  };
  const spec = { structure, previewUrl: 'about:blank' } as unknown as LineMeasureSpec;
  type Report = { breakpoints: Record<string, { focus?: { reached: number; rings: Array<{ key: string; ok: boolean; against?: string; checks: Array<{ prop: string; ok?: boolean }> }>; score: { checks: number; within: number } } }>; focus?: { checks: number; within: number } };

  it('checks each focusable element\'s ring at every design width, as Verify\'s walk does, once every other measure is taken', async () => {
    const { host } = pages();
    const { report, unwalked } = await measureImport(spec, host as unknown as Document, () => undefined) as { report: Report; unwalked: unknown };

    expect(unwalked).toBeNull();
    for (const bp of widths) {
      const focus = report.breakpoints[bp]!.focus!;
      expect(focus.reached).toBe(2);
      expect(focus.rings.map((r) => [r.key, r.ok])).toEqual([['link', true], ['cta', false]]);
      expect(focus.rings[1]!.checks.filter((c) => c.ok === false).map((c) => c.prop)).toEqual(['width']);
      expect(focus.score).toEqual({ checks: 10, within: 9 });
    }
    expect(report.focus).toEqual({ checks: 10 * widths.length, within: 9 * widths.length });
    const last = Math.max(...[fidelity.measureIn, fidelity.layoutIn].flatMap((reader) => vi.mocked(reader).mock.invocationCallOrder));
    expect(Math.min(...vi.mocked(fidelity.keyboardFocus).mock.invocationCallOrder)).toBeGreaterThan(last);
  });

  it('holds a control over a video to the media ring the page holds, by the band it draws beside its black outline', async () => {
    const media = {
      outside: { ...want.outside, color: 'rgb(0, 0, 0)', shadow: 'rgb(255, 255, 255) 0px 0px 0px 2px' },
      inside: { ...want.inside, color: 'rgb(0, 0, 0)', shadow: 'rgb(255, 255, 255) 0px 0px 0px 4px inset' },
    };
    const { host } = pages();
    const read = vi.mocked(fidelity.ringIn).getMockImplementation()!;
    vi.mocked(fidelity.ringIn).mockImplementation((...args) => ({ ...read(...args)!, ring: { ...ring, color: 'rgb(0, 0, 0)', shadow: media.outside.shadow }, want: { ...want, media } }));
    const { report } = await measureImport(spec, host as unknown as Document, () => undefined) as { report: Report; unwalked: unknown };

    for (const bp of widths) {
      expect(report.breakpoints[bp]!.focus!.rings.map((r) => [r.key, r.ok, r.against])).toEqual([['link', true, 'media'], ['cta', true, 'media']]);
    }
  });

  it('goes on in the focus order as it stands after each step, so what a focus opened is reached, and stops where it began', async () => {
    const order = (focused: string | null): string[] => (focused === null ? ['link', 'cta'] : focused === 'cta' ? ['cta', 'link'] : ['link', 'menu', 'cta']);
    const { host } = pages(order);
    const { report } = await measureImport(spec, host as unknown as Document, () => undefined) as { report: Report; unwalked: unknown };

    for (const bp of widths) {
      expect(report.breakpoints[bp]!.focus!.rings.map((r) => r.key)).toEqual(['link', 'menu', 'cta']);
    }
  });

  it('leaves the reviewer\'s page as it was: the frame blurred and its boxes scrolled back after each width, the Check button focused and the page scrolled back', async () => {
    const { host, button, active, html, strip } = pages();
    await measureImport(spec, host as unknown as Document, () => undefined);

    expect(active.blur).toHaveBeenCalledTimes(widths.length);
    expect([strip.scrollLeft, html.scrollTop]).toEqual([0, 40]);
    expect(button.focus).toHaveBeenCalledWith({ preventScroll: true });
    expect(host.defaultView.scrollTo).toHaveBeenCalledWith(10, 300);
    expect(frame.remove).toHaveBeenCalled();
  });

  it('measures no focus at all where the browser cannot show the keyboard\'s look, says so, and still gives the page back', async () => {
    const { host, button } = pages(undefined, 'plain');
    const { report, unwalked } = await measureImport(spec, host as unknown as Document, () => undefined) as { report: Report; unwalked: unknown };

    expect('focus' in report).toBe(false);
    expect(Object.values(report.breakpoints).some((at) => 'focus' in at)).toBe(false);
    expect(unwalked).toEqual({ reason: 'browser' });
    expect(button.focus).toHaveBeenCalledWith({ preventScroll: true });
  });

  it('measures no focus at all past FOCUS_STOPS stops at a width, where the focus keeps opening new elements, and says at which width', async () => {
    const { host, button } = pages((focused) => {
      const n = focused === null ? 0 : Number(focused.slice(1));
      return [`e${n}`, `e${n + 1}`];
    });
    const { report, unwalked } = await measureImport(spec, host as unknown as Document, () => undefined) as { report: Report; unwalked: unknown };
    const first = Object.values(fidelity.widthsOf(structure))[0];

    expect('focus' in report).toBe(false);
    expect(Object.values(report.breakpoints).some((at) => 'focus' in at)).toBe(false);
    expect(unwalked).toEqual({ reason: 'stops', width: first });
    expect(fidelity.keyboardFocus).toHaveBeenCalledTimes(fidelity.FOCUS_STOPS);
    expect(button.focus).toHaveBeenCalledWith({ preventScroll: true });
  });
});
