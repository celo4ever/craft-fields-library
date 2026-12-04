import { describe, expect, it } from 'vitest';
import { completeDisplay } from '../../src/store/boot';
import type { SectionModel } from '../../src/panels/model';
import { matchesTerms, replacedMatches, searchForm, searchPanel, searchTerms } from '../../src/panels/search';
import { registry } from '../core/support';

const labels = { registry, display: completeDisplay(registry.display) };

/**
 * @pre rows are partial row models: a group row's kind, group and label, or a box-model row's kind, domain and groups.
 * @post Returns a section of id with them, its label the registry's, and the toggles, options and slots given.
 */
function section(id: string, label: string, rows: ReadonlyArray<Record<string, unknown>>, rest: Partial<Pick<SectionModel, 'toggles' | 'options' | 'bg'>> = {}): SectionModel {
  return { id, label, icon: '', rows: rows as unknown as SectionModel['rows'], toggles: rest.toggles ?? [], options: rest.options ?? [], bg: rest.bg ?? [], badge: 0 };
}

const PANEL: ReadonlyArray<SectionModel> = [
  section('typography', 'Typography', [
    { kind: 'group', group: 'textColor', label: 'Text color' },
    { kind: 'group', group: 'textSize', label: 'Text size' },
    { kind: 'group', group: 'textDecorationColor', label: 'Underline color', heading: 'Underline' },
  ]),
  section('spacing', 'Spacing', [
    { kind: 'boxModel', domain: 'padding', groups: ['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft'] },
    { kind: 'boxModel', domain: 'margin', groups: ['marginTop', 'marginBottom'] },
    { kind: 'group', group: 'spaceY', label: 'Stack spacing', advanced: true },
  ]),
  section('background', 'Background', [{ kind: 'group', group: 'bgColor', label: 'Background color' }], { bg: ['image', 'hover'] }),
  section('border', 'Border', [
    { kind: 'group', group: 'borderColor', label: 'Border color' },
    { kind: 'boxModel', domain: 'radius', groups: ['borderRadius'] },
  ]),
  section('interactions', 'Interactions', [], {
    toggles: [{ name: 'sticky', label: 'Sticky', on: false }],
    options: [{ name: 'scrolledAfter', label: 'Scrolled after', value: '20', values: [] }],
  }),
];

/**
 * @pre query is a search.
 * @post Returns each kept section's id with its kept rows' group or domain, toggles', options' names and slots.
 */
function found(query: string): Record<string, string[]> {
  const result = searchPanel(PANEL, query, labels);
  return Object.fromEntries(
    result.sections.map((kept) => [
      kept.id,
      [...kept.rows.map((row) => (row.kind === 'group' ? row.group : row.domain)), ...kept.toggles.map((toggle) => toggle.name), ...kept.options.map((option) => option.name), ...kept.bg.map((slot) => `bg:${slot}`)],
    ]),
  );
}

describe('search: the words a query and a property are compared by', () => {
  it('splits a key into words, drops accents and case, and reads colour as color', () => {
    expect(searchForm('bgColor')).toBe('bg color');
    expect(searchForm('Fill colour')).toBe('fill color');
    expect(searchForm('Flex / Grid')).toBe('flex grid');
    expect(searchForm('Tamaño ÉXITO')).toBe('tamano exito');
    expect(searchTerms('  Border   COLOUR ')).toEqual(['border', 'color']);
    expect(searchTerms(' / ')).toEqual([]);
  });

  it('finds a text that holds every word, each at any place, a word inside a longer one too', () => {
    expect(matchesTerms(['pad'], 'Spacing', 'Top padding')).toBe(true);
    expect(matchesTerms(['color', 'border'], 'Border', 'Border color', 'borderColor')).toBe(true);
    expect(matchesTerms(['border', 'radius'], 'Typography', 'Text color')).toBe(false);
  });
});

describe('search: what a query keeps of the panel', () => {
  it('keeps every section whole for a query with no word', () => {
    expect(searchPanel(PANEL, '  ', labels)).toEqual({ sections: PANEL, count: 13 });
  });

  it('keeps the box-model row of padding by its domain or a group’s label, and nothing else', () => {
    expect(found('padding')).toEqual({ spacing: ['padding'] });
    expect(found('top padding')).toEqual({ spacing: ['padding'] });
    expect(found('margin')).toEqual({ spacing: ['margin'] });
  });

  it('finds the colours of every section, spelt either way, and narrows them with a second word', () => {
    expect(found('colour')).toEqual({ typography: ['textColor', 'textDecorationColor'], background: ['bgColor'], border: ['borderColor'] });
    expect(found('border color')).toEqual({ border: ['borderColor'] });
    expect(searchPanel(PANEL, 'color', labels).count).toBe(4);
  });

  it('keeps a whole section by its label, and a run by its heading', () => {
    expect(found('spacing')).toEqual({ spacing: ['padding', 'margin', 'spaceY'] });
    expect(found('underline')).toEqual({ typography: ['textDecorationColor'] });
  });

  it('finds a property by the key a developer knows, and the radius by its group', () => {
    expect(found('bg')).toEqual({ background: ['bgColor'] });
    expect(found('radius')).toEqual({ border: ['radius'] });
  });

  it('keeps a developer’s property, marked as one, the toggles, options and background images', () => {
    const stack = searchPanel(PANEL, 'stack', labels).sections[0]?.rows[0];
    expect(stack).toMatchObject({ group: 'spaceY', advanced: true });
    expect(found('scrolled')).toEqual({ interactions: ['scrolledAfter'] });
    expect(found('sticky')).toEqual({ interactions: ['sticky'] });
    expect(found('background image')).toEqual({ background: ['bg:image', 'bg:hover'] });
  });

  it('keeps nothing for words no property holds', () => {
    expect(searchPanel(PANEL, 'zebra', labels)).toEqual({ sections: [], count: 0 });
  });
});

describe('search: what the style preset sets', () => {
  it('names the replaced groups the words find, in their order, and none without a word', () => {
    expect(replacedMatches(['bgColor', 'borderRadius', 'textColor'], 'color', labels)).toEqual(['Background color', 'Text color']);
    expect(replacedMatches(['bgColor'], '', labels)).toEqual([]);
  });
});
