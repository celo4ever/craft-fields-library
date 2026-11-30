import { describe, expect, it } from 'vitest';
import { menuRows, placement, step, typeahead, type SelectMenuOption } from '../../src/presets/ui/selectMenu';

const OPTIONS: ReadonlyArray<SelectMenuOption> = [
  { value: 'text-sm', label: 'Small', detail: '14px' },
  { value: 'h1--base', label: 'Base', detail: '40px', group: 'Heading 1' },
  { value: 'text-base', label: 'Base', detail: '16px' },
  { value: 'h1--lg', label: 'Desktop', detail: '56px', group: 'Heading 1' },
  { value: 'h2--base', label: 'Base', detail: '32px', group: 'Heading 2', disabled: true },
  { value: 'h2--lg', label: 'Desktop', detail: '40px', group: 'Heading 2' },
];

describe('menuRows', () => {
  it('lists the empty choice, the options without a heading, then each heading\'s, in the order they come', () => {
    const menu = menuRows(OPTIONS, '—', '');
    expect(menu.rows.map((row) => row.value)).toEqual([null, 'text-sm', 'text-base', 'h1--base', 'h1--lg', 'h2--base', 'h2--lg']);
    expect(menu.sections.map((section) => [section.label, section.rows.map((row) => row.index)])).toEqual([
      [null, [0, 1, 2]],
      ['Heading 1', [3, 4]],
      ['Heading 2', [5, 6]],
    ]);
    expect(menuRows(OPTIONS, null, '').rows[0]?.value).toBe('text-sm');
  });

  it('filters by label, detail and heading, case-insensitively, leaving the empty choice out', () => {
    expect(menuRows(OPTIONS, '—', 'heading 2').rows.map((row) => row.value)).toEqual(['h2--base', 'h2--lg']);
    expect(menuRows(OPTIONS, '—', '40').rows.map((row) => row.value)).toEqual(['h1--base', 'h2--lg']);
    expect(menuRows(OPTIONS, '—', 'small').rows.map((row) => row.value)).toEqual(['text-sm']);
    expect(menuRows(OPTIONS, '—', 'nothing').rows).toEqual([]);
  });

  it('carries each option\'s swatch, and makes a heading a strip when all its options are strips and nothing is searched', () => {
    const colours: SelectMenuOption[] = [
      { value: 'ink', label: 'Text', group: 'Follows the background', swatch: 'var(--fl-ink)' },
      { value: 'primary-50', label: 'primary / 50', group: 'Primary', swatch: 'var(--fl-primary-50)', strip: true },
      { value: 'primary-500', label: 'primary / 500', group: 'Primary', swatch: 'var(--fl-primary-500)', strip: true },
    ];
    const menu = menuRows(colours, 'No colour', '');
    expect(menu.rows.map((row) => row.swatch)).toEqual([null, 'var(--fl-ink)', 'var(--fl-primary-50)', 'var(--fl-primary-500)']);
    expect(menu.sections.map((section) => [section.label, section.strip])).toEqual([
      [null, false],
      ['Follows the background', false],
      ['Primary', true],
    ]);
    expect(menuRows(colours, 'No colour', '500').sections.map((section) => [section.label, section.strip])).toEqual([['Primary', false]]);
  });
});

describe('step', () => {
  const rows = menuRows(OPTIONS, '—', '').rows;

  it('moves to the next or previous enabled row, stopping at the ends', () => {
    expect(step(rows, 4, 1)).toBe(6);
    expect(step(rows, 6, -1)).toBe(4);
    expect(step(rows, 6, 1)).toBe(6);
    expect(step(rows, 0, -1)).toBe(0);
  });

  it('moves by a page and to the first or last enabled row', () => {
    expect(step(rows, 0, 10)).toBe(6);
    expect(step(rows, 6, -10)).toBe(0);
    expect(step(rows, 3, -Infinity)).toBe(0);
    expect(step(rows, 3, Infinity)).toBe(6);
  });
});

describe('typeahead', () => {
  const rows = menuRows(OPTIONS, '—', '').rows;

  it('finds the next enabled row after the active one whose label starts with the typed text, wrapping', () => {
    expect(typeahead(rows, 0, 'b')).toBe(2);
    expect(typeahead(rows, 2, 'b')).toBe(3);
    expect(typeahead(rows, 3, 'ba')).toBe(2);
    expect(typeahead(rows, 0, 'de')).toBe(4);
    expect(typeahead(rows, 0, 'zz')).toBeNull();
  });
});

describe('placement', () => {
  const viewport = { width: 1200, height: 800 };

  it('opens below the trigger, as wide as it and at least 220 px, its height what the list needs up to 320 px', () => {
    expect(placement({ top: 100, bottom: 130, left: 40, width: 180 }, viewport, 200)).toEqual({ top: 134, left: 40, width: 220, maxHeight: 320, above: false });
  });

  it('opens above when there is no room below and more above, keeping inside the viewport', () => {
    const near = placement({ top: 700, bottom: 730, left: 1100, width: 260 }, viewport, 400);
    expect(near.above).toBe(true);
    expect(near.maxHeight).toBe(320);
    expect(near.top).toBe(700 - 4 - 320);
    expect(near.left).toBe(1200 - 8 - 260);
  });

  it('keeps the side it opened on, so a search that shrinks the list leaves it there', () => {
    const trigger = { top: 700, bottom: 730, left: 100, width: 260 };
    expect(placement(trigger, viewport, 60, true)).toMatchObject({ above: true, top: 700 - 4 - 60, maxHeight: 320 });
    expect(placement({ top: 100, bottom: 130, left: 100, width: 260 }, viewport, 900, false)).toMatchObject({ above: false, top: 134, maxHeight: 320 });
  });

  it('takes a taller limit when given one', () => {
    expect(placement({ top: 100, bottom: 130, left: 40, width: 260 }, viewport, 600, undefined, 420)).toMatchObject({ above: false, maxHeight: 420 });
  });

  it('stays below when it fits there, even near the bottom', () => {
    expect(placement({ top: 600, bottom: 630, left: 0, width: 300 }, viewport, 120)).toMatchObject({ above: false, top: 634, left: 8, maxHeight: 158 });
  });
});
