import { describe, expect, it } from 'vitest';
import {
  categoryCounts,
  componentsLabel,
  countsLine,
  figmaFileUrl,
  figmaNodeUrl,
  findImport,
  formatChanged,
  gridUrl,
  importComponentUrl,
  importSource,
  importUrl,
  newestFirst,
} from '../../src/presets/imports';
import type { ListingImport } from '../../src/presets/types';
import { ILUMNIA, URLS } from './support';

// The Figma imports pages' pure logic (P4-CONTRACTS §7.1): URLs, Figma links, order, counts and dates.

const CATEGORIES = [
  { key: 'modules', label: 'Modules' },
  { key: 'sections', label: 'Sections' },
  { key: 'globals', label: 'Globals' },
  { key: 'styles', label: 'Styles' },
];

/**
 * @pre none.
 * @post Returns an import of fileKey named name, changed at lastModified, with components of the given
 *       categories.
 */
function file(fileKey: string, name: string, lastModified: string | null, categories: string[] = ['modules']): ListingImport {
  return { fileKey, name, lastModified, openReviews: 0, components: categories.map((category, i) => ({ handle: `${fileKey.toLowerCase()}-${i}`, nodeId: `1:${i}`, category })) };
}

describe('URLs', () => {
  it('builds the imports pages\' URLs, also in Craft’s ?p= form', () => {
    expect(importUrl(URLS, ILUMNIA)).toBe(`https://cp.test/admin/fields-library/imports/${ILUMNIA}`);
    expect(importComponentUrl(URLS, ILUMNIA, 'ilumnia-hero')).toBe(`https://cp.test/admin/fields-library/imports/${ILUMNIA}/ilumnia-hero`);
    expect(importUrl({ imports: '/index.php?p=admin/fields-library/imports' }, ILUMNIA)).toBe(`/index.php?p=admin%2Ffields-library%2Fimports%2F${ILUMNIA}`);
    expect(importComponentUrl({ imports: '/index.php?p=admin/fields-library/imports' }, ILUMNIA, 'ilumnia-hero')).toBe(
      `/index.php?p=admin%2Ffields-library%2Fimports%2F${ILUMNIA}%2Filumnia-hero`,
    );
  });

  it('links a component to its grid in its own section', () => {
    expect(gridUrl(URLS, { handle: 'hero', import: null })).toBe('https://cp.test/admin/fields-library/presets/hero');
    expect(gridUrl(URLS, { handle: 'ilumnia-hero', import: ILUMNIA })).toBe(`https://cp.test/admin/fields-library/imports/${ILUMNIA}/ilumnia-hero`);
  });

  it('opens a file, and a node with Figma’s dashed node id, in Figma', () => {
    expect(figmaFileUrl(ILUMNIA)).toBe(`https://www.figma.com/design/${ILUMNIA}`);
    expect(figmaNodeUrl(ILUMNIA, '251:917')).toBe(`https://www.figma.com/design/${ILUMNIA}?node-id=251-917`);
  });

  it('says where an imported component came from, and nothing for another file’s or a library one', () => {
    const ilumnia: ListingImport = { fileKey: ILUMNIA, name: 'Ilumnia', lastModified: null, openReviews: 0, components: [{ handle: 'ilumnia-hero', nodeId: '251:917', category: 'modules' }] };
    expect(importSource(URLS, ilumnia, 'ilumnia-hero')).toEqual({
      name: 'Ilumnia',
      url: `https://cp.test/admin/fields-library/imports/${ILUMNIA}`,
      nodeUrl: `https://www.figma.com/design/${ILUMNIA}?node-id=251-917`,
    });
    expect(importSource(URLS, ilumnia, 'hero')).toBeNull();
    expect(importSource(URLS, null, 'hero')).toBeNull();
    expect(findImport([ilumnia], ILUMNIA)).toBe(ilumnia);
    expect(findImport([ilumnia], 'other')).toBeNull();
    expect(findImport([ilumnia], null)).toBeNull();
  });
});

describe('the imports table', () => {
  it('orders the files most recently changed in Figma first, undated last, then by name and key', () => {
    const imports = [
      file('K1', 'Old', '2026-09-01T10:00:00Z'),
      file('K2', 'undated b', null),
      file('K3', 'Newest', '2026-10-22T14:16:43Z'),
      file('K4', 'Undated a', 'not a date'),
      file('K6', 'twin', '2026-10-01T00:00:00Z'),
      file('K5', 'Twin', '2026-10-01T00:00:00Z'),
    ];
    expect(newestFirst(imports).map((entry) => entry.fileKey)).toEqual(['K3', 'K5', 'K6', 'K1', 'K4', 'K2']);
    expect(imports[0]!.fileKey).toBe('K1');
  });

  it('counts the components per category in listing order, singular for one', () => {
    const counts = categoryCounts(file('K', 'File', null, ['globals', 'modules', 'modules', 'widgets', 'modules', 'globals']), CATEGORIES);
    expect(counts).toEqual([
      { key: 'modules', label: 'Modules', count: 3 },
      { key: 'globals', label: 'Globals', count: 2 },
      { key: 'widgets', label: 'widgets', count: 1 },
    ]);
    expect(countsLine(counts)).toBe('3 modules · 2 globals · 1 widgets');
    expect(countsLine(categoryCounts(file('K', 'File', null, ['modules', 'globals', 'sections', 'styles']), CATEGORIES))).toBe('1 module · 1 section · 1 global · 1 style');
    expect(componentsLabel(1)).toBe('1 component');
    expect(componentsLabel(8)).toBe('8 components');
  });

  it('reads a Figma date as a date and time, and nothing for no date', () => {
    expect(formatChanged('2026-10-22T14:16:43Z', 'en-US', 'UTC')).toBe('Oct 22, 2026, 2:16 PM');
    expect(formatChanged(null)).toBe('');
    expect(formatChanged('soon')).toBe('');
  });
});
