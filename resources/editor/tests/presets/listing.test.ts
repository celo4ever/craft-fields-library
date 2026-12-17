import { describe, expect, it } from 'vitest';
import { splitErrors } from '../../src/presets/errors';
import { freeHandle, handleProblem, nameProblem, slugify } from '../../src/presets/handle';
import {
  originGroups,
  componentUrl,
  editorUrl,
  isSingleNode,
  listedEntries,
  listedPresets,
  listingLayout,
  newPresetUrl,
  passesReviewFilter,
  presetsUrl,
  previewUrl,
  reviewOf,
  searchPresets,
  sectionGroups,
  sortPresets,
  usageBadge,
} from '../../src/presets/listing';
import type { Preset } from '../../src/types/preset';
import { listingManifest, presetsOf, reviewFor, URLS } from './support';

// Pure listing logic (P4-CONTRACTS §7.1, §7.2; EI E3, E88–E92, N12).

describe('handles (E3, N12)', () => {
  it('slugs names to kebab handles like the server', () => {
    expect(slugify('Split Hero')).toBe('split-hero');
    expect(slugify('Évènement 2 · Wide!')).toBe('evenement-2-wide');
    expect(slugify('2 columns')).toBe('p-2-columns');
    expect(slugify('  --  ')).toBe('');
    expect(slugify('x'.repeat(80))).toHaveLength(64);
  });

  it('frees a handle against the taken ones, within 64 characters', () => {
    expect(freeHandle('split', [])).toBe('split');
    expect(freeHandle('split', ['split', 'split-2'])).toBe('split-3');
    expect(freeHandle('', [])).toBe('preset');
    const long = freeHandle('a'.repeat(70), ['a'.repeat(64)]);
    expect(long).toHaveLength(64);
    expect(long.endsWith('-2')).toBe(true);
  });

  it('says why a handle or name cannot be saved', () => {
    expect(handleProblem('split-hero', ['split'])).toBeNull();
    expect(handleProblem('', [])).toBe('Enter a handle.');
    expect(handleProblem('Split', [])).toContain('lower-case');
    expect(handleProblem('2col', [])).toContain('starting with a letter');
    expect(handleProblem('a_b', [])).not.toBeNull();
    expect(handleProblem('a'.repeat(65), [])).toBe('Use at most 64 characters.');
    expect(handleProblem('split', ['split'])).toContain('already uses');
    expect(handleProblem('split', ['split'], 'split')).toBeNull();
    expect(nameProblem('  ')).toBe('Enter a name.');
    expect(nameProblem('Split')).toBeNull();
    expect(nameProblem('x'.repeat(256))).toContain('255');
  });
});

describe('URLs', () => {
  it('builds the grid, editor, create and preview URLs, also in Craft’s ?p= form', () => {
    expect(componentUrl(URLS, 'hero')).toBe('https://cp.test/admin/fields-library/presets/hero');
    expect(editorUrl(URLS, 'hero', 'abc')).toBe('https://cp.test/admin/fields-library/presets/hero/abc');
    expect(newPresetUrl(URLS, 'content', { variant: 'card' })).toBe('https://cp.test/admin/fields-library/presets/content/new?variant=card');
    expect(newPresetUrl(URLS, 'content', { from: 'abc' })).toBe('https://cp.test/admin/fields-library/presets/content/new?from=abc');
    expect(previewUrl(URLS.preview, 'abc')).toBe('https://cp.test/admin/fields-library/preview/abc');
    expect(editorUrl({ presets: '/index.php?p=admin/fields-library/presets' }, 'hero', 'abc')).toBe('/index.php?p=admin%2Ffields-library%2Fpresets%2Fhero%2Fabc');
    expect(presetsUrl('https://cp.test/admin/fields-library/')).toBe('https://cp.test/admin/fields-library/presets');
    expect(presetsUrl('/index.php?p=admin/fields-library')).toBe('/index.php?p=admin%2Ffields-library%2Fpresets');
    expect(previewUrl('/index.php?p=admin/fields-library/preview', 'abc', { thumb: 1 })).toBe('/index.php?p=admin%2Ffields-library%2Fpreview%2Fabc&thumb=1');
  });
});

describe('layout per component (E88, E89, E91, E92)', () => {
  it('lists styles, groups section, and grids the rest', () => {
    expect(listingLayout(listingManifest('button-style'))).toBe('list');
    expect(listingLayout(listingManifest('testimonials-card'))).toBe('list');
    expect(listingLayout(listingManifest('section'))).toBe('sections');
    expect(listingLayout(listingManifest('hero'))).toBe('grid');
    expect(listingLayout(listingManifest('hero-carousel'))).toBe('grid');
  });

  it('shows single-node styles as unscaled elements', () => {
    expect(isSingleNode(listingManifest('button-style'), 'default')).toBe(true);
    expect(isSingleNode(listingManifest('link-style'), 'default')).toBe(true);
    expect(isSingleNode(listingManifest('testimonials-card'), 'dark')).toBe(false);
    expect(isSingleNode(listingManifest('hero'), 'default')).toBe(false);
  });

  it('groups the section presets as Default and Band, a preset that hides its heading among them, the layers last (E91)', () => {
    const manifest = listingManifest('section');
    const presets = presetsOf('section');
    const none = presets.find((p) => p.handle === 'vertical-none')!;
    const hidden = { ...none, uid: 'u0', handle: 'site-no-heading', name: 'Site · No heading', settings: { ...none.settings, nodes: { ...none.settings.nodes, heading: { style: { visibility: 'hidden' } } } } };
    expect(sectionGroups([...presets, hidden], manifest).map((g) => [g.label, g.presets.map((p) => p.handle)])).toEqual([
      ['Default', ['vertical-none', 'site-no-heading', 'vertical-default', 'vertical-wide', 'sticky-bar']],
      ['Band', ['band-dark-wave', 'band-slant']],
      ['Popup', ['popup-centered', 'popup-side', 'popup-full']],
      ['Cursor label', ['cursor-label']],
    ]);
  });

  it('calls a band a root with a Background tone other than Page, or a colour and no tone', () => {
    const manifest = listingManifest('section');
    const base = presetsOf('section').find((p) => p.handle === 'vertical-none')!;
    const withRoot = (handle: string, style: Record<string, unknown>) => ({ ...base, uid: `u-${handle}`, handle, settings: { ...base.settings, nodes: { ...base.settings.nodes, section: { style } } } });
    const unset = { ...base, uid: 'u1', handle: 'unset', settings: { ...base.settings, nodes: {} } };
    const groups = sectionGroups([
      unset,
      withRoot('page-white', { ground: 'page', bgColor: 'white' }),
      withRoot('tone', { ground: 'tinted' }),
      withRoot('colour', { bgColor: { base: 'neutral-50', md: 'neutral-100' } }),
    ], manifest);
    expect(groups.map((g) => [g.key, g.presets.map((p) => p.handle)])).toEqual([
      ['default', ['page-white', 'unset']],
      ['band', ['colour', 'tone']],
    ]);
  });
});

describe('reviews, search and order', () => {
  it('finds a preset’s review and filters by review state', () => {
    const [a, b] = presetsOf('hero');
    const reviews = [reviewFor(a!, 'open'), reviewFor(b!, 'resolved')];
    expect(reviewOf(reviews, a!.uid)?.status).toBe('open');
    expect(reviewOf(reviews, 'nope')).toBeNull();
    expect(passesReviewFilter(reviewOf(reviews, a!.uid), 'open')).toBe(true);
    expect(passesReviewFilter(reviewOf(reviews, a!.uid), 'resolved')).toBe(false);
    expect(passesReviewFilter(null, 'none')).toBe(true);
    expect(passesReviewFilter(reviewOf(reviews, b!.uid), 'none')).toBe(false);
    expect(passesReviewFilter(null, 'all')).toBe(true);
  });

  it('searches names and handles and sorts by sortOrder then name', () => {
    const presets = presetsOf('hero');
    expect(searchPresets(presets, ' SPLIT ').map((p) => p.handle)).toEqual(['split']);
    expect(searchPresets(presets, '')).toHaveLength(presets.length);
    const shuffled = [...presets].reverse();
    expect(sortPresets(shuffled).map((p) => p.handle)).toEqual(presets.map((p) => p.handle));
  });

  it('maps API errors to fields', () => {
    const fields = splitErrors(
      [
        { path: 'handle', code: 'handle_taken', message: 'Taken.' },
        { path: 'settings.nodes.x', code: 'unknown_node', message: 'No node.' },
        { path: 'name', code: 'required', message: 'Required.' },
      ],
      ['name', 'handle'] as const,
    );
    expect(fields).toEqual({ name: ['Required.'], handle: ['Taken.'], other: ['No node.'] });
  });
});

describe('originGroups', () => {
  const preset = (uid: string, name: string, sortOrder: number): Preset => ({ ...presetsOf('button-style')[0]!, uid, name, handle: uid, sortOrder });

  it('keeps the library\'s presets first, then a group per Figma file by its name, each sorted as a grid sorts', () => {
    const presets = [preset('b', 'Filled', 101), preset('lib', 'Primary', 0), preset('a', 'Outline', 100), preset('c', 'Dark', 100)];
    const origins = { a: { fileKey: 'GUIDE', fileName: 'Editor style guide' }, b: { fileKey: 'GUIDE', fileName: 'Editor style guide' }, c: { fileKey: 'AREA', fileName: 'Area' } };
    const groups = originGroups(presets, origins);

    expect(groups.map((group) => [group.key, group.label, group.presets.map((p) => p.uid)])).toEqual([
      ['', '', ['lib']],
      ['imported:AREA', 'Imported · Area', ['c']],
      ['imported:GUIDE', 'Imported · Editor style guide', ['a', 'b']],
    ]);
  });

  it('gives one unlabelled group when nothing came from Figma, and no library group when everything did', () => {
    const presets = [preset('lib', 'Primary', 0)];

    expect(originGroups(presets, {}).map((group) => [group.key, group.label])).toEqual([['', '']]);
    expect(originGroups(presets, []).map((group) => [group.key, group.label])).toEqual([['', '']]);
    expect(originGroups(presets, { lib: { fileKey: 'GUIDE', fileName: 'Editor style guide' } }).map((group) => group.key)).toEqual(['imported:GUIDE']);
  });
});

describe('layer variants, listed apart (popups, the cursor label)', () => {
  it('lists each layer variant as an entry of its own after its component, drawn, counted and previewed as the layer', () => {
    const section = { handle: 'section', name: 'Section', category: 'sections', icon: 'section', variants: [], presetCount: 6, openReviews: 2, import: null, preview: { uid: 's', variant: 'default' }, layers: [{ name: 'popup', label: 'Popup', icon: 'popup', presetCount: 3, preview: { uid: 'p', variant: 'popup' } }] };
    const hero = { handle: 'hero', name: 'Hero', category: 'modules', icon: 'hero', variants: [], presetCount: 4, openReviews: 0, import: null };
    expect(listedEntries([hero, section]).map((item) => [item.handle, item.variant ?? null, item.name, item.icon, item.presetCount, item.openReviews, item.preview?.uid ?? null])).toEqual([
      ['hero', null, 'Hero', 'hero', 4, 0, null],
      ['section', null, 'Section', 'section', 6, 2, 's'],
      ['section', 'popup', 'Popup', 'popup', 3, 0, 'p'],
    ]);
  });

  it('gives a component\'s grid every preset but its layers\', and a layer\'s grid its presets alone', () => {
    const manifest = listingManifest('section');
    const presets = presetsOf('section');
    expect(listedPresets(presets, manifest, null).every((preset) => preset.variant === 'default')).toBe(true);
    expect(listedPresets(presets, manifest, null)).toHaveLength(presets.filter((preset) => preset.variant === 'default').length);
    expect(listedPresets(presets, manifest, 'popup').map((preset) => preset.handle)).toEqual(['popup-centered', 'popup-full', 'popup-side'].filter((h) => presets.some((p) => p.handle === h)).sort((a, b) => presets.findIndex((p) => p.handle === a) - presets.findIndex((p) => p.handle === b)));
    expect(listedPresets(presets, manifest, 'cursor').map((preset) => preset.handle)).toEqual(['cursor-label']);
  });
});

describe('the usage badge', () => {
  it('names one or two places, counts more, falls back to the presets that reference it, and is absent when nothing uses it', () => {
    expect(usageBadge({ places: ['Home'], presets: [] })).toEqual({ text: 'Home', title: 'Used on Home' });
    expect(usageBadge({ places: ['Home', 'About'], presets: ['Hero · Split'] })).toEqual({ text: 'Home, About', title: 'Used on Home, About. Used by the preset Hero · Split' });
    expect(usageBadge({ places: ['Home', 'About', 'Library · Footer'], presets: [] })?.text).toBe('3 places');
    expect(usageBadge({ places: [], presets: ['Hero · Split', 'CTA · Default', 'Nav · Solid'] })).toEqual({ text: '3 presets', title: 'Used by the presets Hero · Split, CTA · Default, Nav · Solid' });
    expect(usageBadge({ places: [], presets: [] })).toBeNull();
    expect(usageBadge(undefined)).toBeNull();
  });
});

