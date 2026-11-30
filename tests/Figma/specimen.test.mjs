// What figma-verify checks of a style set (resources/figma/specimen.js): each button or link style's preset,
// rendered with its Figma variant's «Label», against that variant: its height always, its width only where Figma
// lets the variant fit its label (a fixed width is its host's), its background and its label's colour and size.
import { compareSpecimen } from '../../resources/figma/specimen.js';

const spec = (over = {}) => ({
  preset: 'button-primary', variant: '56:8345', figma: { width: 137, height: 54 }, sizing: 'HUG',
  label: { text: 'Contact', fontSize: 18, color: '#ffffff' }, background: '#0a0577', ...over,
});
const measured = (over = {}) => ({ width: 137.4, height: 54.2, background: 'rgb(10, 5, 119)', color: 'rgb(255, 255, 255)', fontSize: '18px', ...over });
const check = (result, name) => result.checks.find((c) => c.check === name);

describe('a style specimen against its Figma variant (compareSpecimen)', () => {
  it('holds within 1 px and the look thresholds', () => {
    const result = compareSpecimen(spec(), measured());
    expect(result.ok).toBe(true);
    expect(result.checks.map((c) => c.check)).toEqual(['height', 'width', 'background', 'label colour', 'label size']);
  });

  it('fails a height more than 1 px off, and a width that fits its label', () => {
    const result = compareSpecimen(spec(), measured({ height: 52, width: 139 }));
    expect(result.ok).toBe(false);
    expect(check(result, 'height').ok).toBe(false);
    expect(check(result, 'width').ok).toBe(false);
  });

  it('reports a width Figma fixes without failing it, since the style has no width of its own', () => {
    const result = compareSpecimen(spec({ sizing: 'FIXED', figma: { width: 191.27, height: 52 } }), measured({ width: 126.52, height: 52 }));
    expect(result.ok).toBe(true);
    expect(check(result, 'width')).toMatchObject({ ok: true, note: 'fixed in Figma: its host sets it' });
  });

  it('fails a preset whose Figma variant was not found, instead of dropping it', () => {
    const result = compareSpecimen(spec({ variant: null, figma: null }), measured());
    expect(result.ok).toBe(false);
    expect(result.checks[0]).toMatchObject({ check: 'variant', ok: false });
  });

  it('fails a label of another colour or size, and skips a background Figma leaves empty', () => {
    const result = compareSpecimen(spec({ background: null }), measured({ color: 'rgb(0, 0, 0)', fontSize: '16px' }));
    expect(result.ok).toBe(false);
    expect(check(result, 'label colour').ok).toBe(false);
    expect(check(result, 'label size').ok).toBe(false);
    expect(check(result, 'background')).toBeUndefined();
  });
});
