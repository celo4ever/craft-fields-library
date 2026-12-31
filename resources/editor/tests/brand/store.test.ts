import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { createBrandApi } from '../../src/brand/api';
import { colorScale } from '../../src/brand/scale';
import { sortedJson, useBrandStore } from '../../src/brand/store';
import type { BrandModel } from '../../src/brand/types';
import { brandData, fakeServer, hexOf, newMark, siteModel, type FakeServer } from './support';

// The Brand page store: dirty from the draft/saved difference (Q25), the edits the page makes to the model (a group's
// stops from one colour, a new group's slug, the secondary font, one letter spacing for every style), save with the
// version, conflicts, read-only.

let server: FakeServer;

/**
 * @pre a Pinia is active.
 * @post Returns the store initialized with a fixture Brand (default: this site's) over the fake server.
 */
function store(canEdit = true, model: BrandModel = siteModel()) {
  const brand = useBrandStore();
  brand.init(brandData(model, { canEdit }), createBrandApi({ api: '/admin/fields-library/api', csrfToken: 'tok', fetch: server.fetch }));
  return brand;
}

/**
 * @pre model is a Brand model.
 * @post Returns stop → hex of the group's colours.
 */
function stops(model: BrandModel | null, group: string): Record<string, string> {
  return Object.fromEntries((model?.colors ?? []).filter((c) => c.group === group).map((c) => [c.slug.slice(group.length + 1), c.hex]));
}

beforeEach(() => {
  setActivePinia(createPinia());
  server = fakeServer();
});

describe('dirty', () => {
  it('is false on load and true as soon as the draft differs, false again when it is put back', () => {
    const brand = store();
    expect(brand.dirty).toBe(false);
    brand.setGroupColor('primary', '#ff0000');
    expect(brand.dirty).toBe(true);
    brand.setGroupColor('primary', '#4000ff');
    expect(brand.dirty).toBe(false);
  });

  it('is set by Recalculate when it changes a value (Q25)', () => {
    const brand = store();
    brand.recalculate();
    expect(Object.fromEntries(brand.draft!.spacing.map((e) => [e.slug, e.value]))).toMatchObject({ xs: '4px', xl: '64px', '2xl': '128px' });
    expect(brand.dirty).toBe(true);
  });

  it('ignores key order', () => {
    expect(sortedJson({ b: 1, a: { d: 2, c: [3, { f: 4, e: 5 }] } })).toBe(sortedJson({ a: { c: [3, { e: 5, f: 4 }], d: 2 }, b: 1 }));
    expect(sortedJson({ a: 1, b: undefined })).toBe('{"a":1}');
  });
});

describe('colour groups', () => {
  it('regenerates a group\'s ten stops from one colour, and nothing else', () => {
    const brand = store(true, siteModel('rich'));
    const before = JSON.parse(JSON.stringify(brand.draft)) as BrandModel;
    brand.setGroupColor('sand', '#ff0000');
    expect(stops(brand.draft, 'sand')).toEqual(colorScale('#ff0000'));
    expect(brand.draft!.colors.filter((c) => c.group !== 'sand')).toEqual(before.colors.filter((c) => c.group !== 'sand'));
    expect(hexOf(brand.draft, 'accent'), 'a named colour, which the page does not edit, is kept').toBe('#ff6600');

    brand.setGroupColor('sand', 'ff00');
    expect(stops(brand.draft, 'sand'), 'an invalid hex changes nothing').toEqual(colorScale('#ff0000'));
  });

  it('switches the secondary group on and off and sets a role, keeping its colours', () => {
    const brand = store();
    brand.setGroup('secondary', { enabled: false });
    brand.setGroup('primary', { role: 'Calls to action' });
    expect(brand.draft!.colorGroups.map((g) => [g.slug, g.enabled, g.role])).toEqual([
      ['primary', true, 'Calls to action'],
      ['secondary', false, 'Acento cálido — materiales'],
      ['neutral', true, ''],
    ]);
    expect(stops(brand.draft, 'secondary')).toEqual(stops(siteModel(), 'secondary'));
  });

  it('adds a group whose slug follows its name until it is saved, its colours and the references to them with it', () => {
    const brand = store();
    brand.addGroup();
    expect(brand.draft!.colorGroups.at(-1)).toEqual({ slug: 'color-1', name: 'Color 1', role: '', enabled: true });
    expect(stops(brand.draft, 'color-1')).toEqual(colorScale('#888888'));

    brand.edit((m) => {
      m.gradient = { enabled: true, from: 'primary-500', to: 'color-1-500' };
      m.marks.push(newMark({ name: 'Grey', color: 'color-1-700' }));
    });
    brand.renameGroup('color-1', 'Warm Sand');
    expect(brand.draft!.colorGroups.at(-1)).toMatchObject({ slug: 'warm-sand', name: 'Warm Sand' });
    expect(brand.draft!.colors.filter((c) => c.group === 'warm-sand').map((c) => c.slug)).toEqual(Object.keys(colorScale('#888888')).map((stop) => `warm-sand-${stop}`));
    expect(brand.draft!.colors.some((c) => c.group === 'color-1')).toBe(false);
    expect(brand.draft!.gradient).toMatchObject({ from: 'primary-500', to: 'warm-sand-500' });
    expect(brand.draft!.marks[0]?.color).toBe('warm-sand-700');

    brand.renameGroup('warm-sand', 'Primary');
    expect(brand.draft!.colorGroups.at(-1)?.slug, 'never a library group\'s slug').toBe('primary-2');
  });

  it('keeps a stored group\'s slug when it is renamed, and removes only the Brand\'s own groups', () => {
    const brand = store(true, siteModel('rich'));
    brand.renameGroup('sand', 'Desert');
    expect(brand.draft!.colorGroups.find((g) => g.name === 'Desert')?.slug).toBe('sand');
    brand.removeGroup('primary');
    expect(brand.draft!.colorGroups.some((g) => g.slug === 'primary')).toBe(true);
    brand.removeGroup('sand');
    expect(brand.draft!.colorGroups.map((g) => g.slug)).toEqual(['primary', 'secondary', 'neutral', 'sky']);
    expect(brand.draft!.colors.some((c) => c.group === 'sand')).toBe(false);

    brand.addGroup();
    brand.renameGroup(brand.draft!.colorGroups.at(-1)!.slug, 'Sand');
    expect(brand.draft!.colorGroups.at(-1)?.slug, 'not the slug of a group removed before the save').toBe('sand-2');
  });
});

describe('fonts and text styles', () => {
  it('adds a secondary font after the principal, and removing it moves its styles to principal and its marks to no font', () => {
    const brand = store();
    brand.setSecondaryFont(true);
    expect(brand.draft!.fonts.map((f) => f.slug)).toEqual(['principal', 'secondary']);
    expect(brand.draft!.fonts[1]).toEqual({ slug: 'secondary', family: 'Inter', source: 'google', url: '', assetUid: null, fallback: null });

    brand.edit((m) => {
      m.textStyles[0]!.font = 'secondary';
      m.textStyles[1]!.font = 'secondary';
      m.marks.push(newMark({ name: 'Serif', color: 'primary-500', italic: true, font: 'secondary' }));
    });
    brand.pickFontFile('secondary', { id: 9, label: 'Serif', url: 'https://cdn.example/s.woff2' });
    brand.setSecondaryFont(false);
    expect(brand.draft!.fonts.map((f) => f.slug)).toEqual(['principal']);
    expect(brand.draft!.textStyles.every((s) => s.font === 'principal')).toBe(true);
    expect(brand.draft!.marks[0]?.font).toBeNull();
    expect(brand.pendingFiles).toEqual({});
  });

  it('turns the stored secondary font back on as it was stored', () => {
    const brand = store(true, siteModel('rich'));
    brand.setSecondaryFont(false);
    brand.setSecondaryFont(true);
    expect(brand.draft!.fonts).toEqual(siteModel('rich').fonts);
  });

  it('applies one letter spacing to every style at every breakpoint in one change, keeping its other values', () => {
    const brand = store(true, siteModel('rich'));
    brand.applyLetterSpacing(0.02);
    expect(brand.draft!.textStyles.map((s) => s.letterSpacings)).toEqual(Array(8).fill({ base: 0.02 }));
    expect(brand.draft!.textStyles.find((s) => s.slug === 'h1')?.sizes).toEqual({ base: 40, md: 56 });
    brand.applyLetterSpacing(Number.NaN);
    expect(brand.draft!.textStyles[0]?.letterSpacings.base).toBe(0.02);
  });
});

describe('save', () => {
  it('posts the draft with the version, then clears dirty only on success', async () => {
    const brand = store();
    brand.setGroupColor('primary', '#ff0000');
    const release = server.hold();
    const saving = brand.save();
    expect(brand.saving).toBe(true);
    expect(brand.dirty).toBe(true);
    release();
    await saving;
    const request = server.requests[0];
    expect(request?.method).toBe('POST');
    expect(request?.url).toBe('/admin/fields-library/api/brand');
    expect(request?.headers['X-CSRF-Token']).toBe('tok');
    expect(request?.body).toMatchObject({ expectedVersion: 'v1' });
    expect(hexOf(request?.body?.brand as BrandModel, 'primary-500')).toBe('#ff0000');
    expect(hexOf(request?.body?.brand as BrandModel, 'primary-900')).toBe(colorScale('#ff0000')['900']);
    expect(brand.dirty).toBe(false);
    expect(brand.version).toBe('v2');
    expect(brand.savedAt).not.toBeNull();
  });

  it('sends what the page does not edit as it came', async () => {
    const brand = store(true, siteModel('rich'));
    brand.applyLetterSpacing(0);
    await brand.save();
    const sent = server.requests[0]?.body?.brand as BrandModel;
    expect(sent.colors).toEqual(siteModel('rich').colors);
    expect(sent.textStyles.find((s) => s.slug === 'display')).toMatchObject({ sizes: { base: 56, md: 80, xl: 105 } });
    expect(sent.spacing).toEqual(siteModel('rich').spacing);
  });

  it('keeps the draft dirty and lists the errors when the save is refused', async () => {
    const brand = store();
    brand.edit((m) => (m.spacing[3]!.value = '16'));
    server.queue([400, { ok: false, errors: [{ path: 'brand.spacing.3.value', code: 'invalid_value', message: 'Use 0 or a number with px, rem, em or % (e.g. 16px).' }] }]);
    await brand.save();
    expect(brand.dirty).toBe(true);
    expect(brand.errorFor('spacing.3.value')).toBe('Use 0 or a number with px, rem, em or % (e.g. 16px).');
    expect(brand.savedAt).toBeNull();
    brand.clearMessages();
    expect(brand.errors).toEqual([]);
  });

  it('turns a version conflict into a reload-or-overwrite choice', async () => {
    const brand = store();
    brand.setGroupColor('neutral', '#000000');
    const current = siteModel();
    current.colors.find((c) => c.slug === 'primary-500')!.hex = '#00ff00';
    server.queue([409, { ok: false, data: brandData(current, { version: 'v9' }), errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Brand was changed elsewhere since this page loaded it.' }] }]);
    await brand.save();
    expect(brand.conflict?.version).toBe('v9');
    expect(brand.dirty).toBe(true);

    await brand.save(true);
    expect(server.requests[1]?.body).toMatchObject({ expectedVersion: 'v9' });
    expect(brand.conflict).toBeNull();
    expect(brand.dirty).toBe(false);
  });

  it('reloads the stored brand from a conflict, discarding the draft', async () => {
    const brand = store();
    brand.setGroupColor('neutral', '#000000');
    const current = siteModel();
    current.colors.find((c) => c.slug === 'primary-500')!.hex = '#00ff00';
    server.queue([409, { ok: false, data: brandData(current, { version: 'v9' }), errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'x' }] }]);
    await brand.save();
    brand.reloadFromConflict();
    expect(hexOf(brand.draft, 'primary-500')).toBe('#00ff00');
    expect(hexOf(brand.draft, 'neutral-500')).toBe('#8a8478');
    expect(brand.version).toBe('v9');
    expect(brand.dirty).toBe(false);
  });

  it('keeps edits made while saving, adopting the uids of the marks it created', async () => {
    const brand = store();
    brand.addMark();
    const saved = siteModel();
    saved.marks = [newMark({ uid: 'new-uid', name: 'Mark 1', slug: 'mark-1', color: 'primary-500' })];
    server.queue([200, { ok: true, data: brandData(saved, { version: 'v2' }) }]);
    const release = server.hold();
    const saving = brand.save();
    brand.edit((m) => (m.marks[0]!.weight = 700));
    release();
    await saving;
    expect(brand.draft?.marks[0]).toMatchObject({ uid: 'new-uid', slug: 'mark-1', weight: 700 });
    expect(brand.dirty).toBe(true);
  });

  it('turns read-only when the server refuses with read_only', async () => {
    const brand = store();
    brand.setGroupColor('neutral', '#000000');
    server.queue([403, { ok: false, errors: [{ path: '', code: 'read_only', message: 'Read-only.' }] }]);
    await brand.save();
    expect(brand.canEdit).toBe(false);
  });
});

describe('motion system (docs/specs/MOTION-SYSTEM.md)', () => {
  it('holds the server\'s empty values as an object, so setting one and resetting it leaves nothing to save', () => {
    const brand = store();
    expect(brand.draft?.motionValues).toEqual({});
    brand.setMotionValue('navMs', 450);
    expect([brand.draft?.motionValues, brand.dirty]).toEqual([{ navMs: 450 }, true]);
    brand.resetMotionValues(['navMs']);
    expect([brand.draft?.motionValues, brand.dirty]).toEqual([{}, false]);
  });

  it('stores a value only while it differs from what the rhythm gives', () => {
    const brand = store();
    brand.setMotionChoice('rhythm', 'quiet');
    brand.setMotionValue('navMs', 380);
    brand.setMotionValue('dimOpacity', 0.3);
    brand.setMotionValue('ink', 'ink-body');
    expect(brand.draft?.motionValues).toEqual({ dimOpacity: 0.3, ink: 'ink-body' });
    brand.setMotionValue('dimOpacity', 0.42);
    expect(brand.draft?.motionValues).toEqual({ ink: 'ink-body' });
  });

  it('drops the rhythm values set over the rhythm when another is picked, and keeps the others', () => {
    const brand = store();
    brand.setMotionValue('enterMs', 700);
    brand.setMotionValue('ease', 'ease-out');
    brand.setMotionValue('lineThickness', 3);
    brand.setMotionChoice('rhythm', 'crisp');
    expect(brand.draft?.motionSystem.rhythm).toBe('crisp');
    expect(brand.draft?.motionValues).toEqual({ lineThickness: 3 });
  });

  it('sets a choice without touching the others, and keeps the page transition in step with a chosen view transition', () => {
    const brand = store();
    const before = { ...brand.draft!.motionSystem };
    brand.setMotionChoice('navHover', 'dot');
    expect(brand.draft?.motionSystem).toEqual({ ...before, navHover: 'dot' });

    brand.setMotionChoice('viewTransition', 'slide');
    expect(brand.draft?.pageTransition).toBe(true);
    brand.setMotionChoice('viewTransition', 'auto');
    expect([brand.draft?.motionSystem.viewTransition, brand.draft?.pageTransition]).toEqual(['auto', false]);
    brand.setMotionChoice('viewTransition', 'curtain');
    expect(brand.draft?.pageTransition).toBe(true);
    brand.setMotionChoice('viewTransition', 'instant');
    expect(brand.draft?.pageTransition).toBe(false);
    expect('setPageTransition' in brand).toBe(false);
  });

  it('removes only the values named', () => {
    const brand = store();
    brand.setMotionValue('dotSize', 6);
    brand.setMotionValue('dotOffset', 8);
    brand.setMotionValue('railWidth', 4);
    brand.resetMotionValues(['dotSize', 'dotOffset']);
    expect(brand.draft?.motionValues).toEqual({ railWidth: 4 });
  });

  it('sends the choices and values with the Brand', async () => {
    const brand = store();
    brand.setMotionChoice('titleEntrance', 'words');
    brand.setMotionValue('wordOffset', 0.5);
    await brand.save();
    const sent = server.requests.at(-1)?.body?.brand as BrandModel | undefined;
    expect([sent?.motionSystem.titleEntrance, sent?.motionValues]).toEqual(['words', { wordOffset: 0.5 }]);
  });
});

describe('custom text styles and length tokens', () => {
  it('adds, renames and removes custom text styles while protecting library and reserved names', () => {
    const brand = store();
    const initial = brand.draft!.textStyles.length;
    const slug = brand.addTextStyle();
    expect(slug).toBe('style-1');
    expect(brand.draft!.textStyles).toHaveLength(initial + 1);
    expect(brand.draft!.textStyles.at(-1)).toMatchObject({ slug: 'style-1', name: 'Style 1', font: 'principal', weight: 400, sizes: { base: 16 } });

    const reserved = brand.renameTextStyle('style-1', 'text-base');
    expect(reserved).toBe('text-base-2');
    const renamed = brand.renameTextStyle(reserved, 'Eyebrow Lead');
    expect(renamed).toBe('eyebrow-lead');
    expect(brand.draft!.textStyles.at(-1)?.name).toBe('Eyebrow Lead');

    brand.removeTextStyle('h1');
    expect(brand.draft!.textStyles.some((s) => s.slug === 'h1')).toBe(true);
    brand.removeTextStyle('eyebrow-lead');
    expect(brand.draft!.textStyles).toHaveLength(initial);
  });

  it('adds, renames and removes custom spacing and radius tokens while protecting library and reserved names', () => {
    const brand = store();
    const spacingCount = brand.draft!.spacing.length;
    const spacingSlug = brand.addLengthToken('spacing');
    expect(spacingSlug).toBe('space-1');
    brand.renameLengthToken('spacing', 'space-1', '16');
    expect(brand.draft!.spacing.at(-1)?.slug).toBe('16-2');
    brand.renameLengthToken('spacing', '16-2', 'gutter');
    expect(brand.draft!.spacing.at(-1)?.slug).toBe('gutter');
    brand.removeLengthToken('spacing', 'md');
    expect(brand.draft!.spacing.some((t) => t.slug === 'md')).toBe(true);
    brand.removeLengthToken('spacing', 'gutter');
    expect(brand.draft!.spacing).toHaveLength(spacingCount);

    const radiusCount = brand.draft!.radius.length;
    const radiusSlug = brand.addLengthToken('radius');
    expect(radiusSlug).toBe('rad-1');
    brand.renameLengthToken('radius', 'rad-1', 'none');
    expect(brand.draft!.radius.at(-1)?.slug).toBe('none-2');
    brand.renameLengthToken('radius', 'none-2', 'card');
    expect(brand.draft!.radius.at(-1)?.slug).toBe('card');
    brand.removeLengthToken('radius', 'full');
    expect(brand.draft!.radius.some((t) => t.slug === 'full')).toBe(true);
    brand.removeLengthToken('radius', 'card');
    expect(brand.draft!.radius).toHaveLength(radiusCount);
  });

  it('ignores custom style and token edits when read-only', () => {
    const brand = store(false);
    expect(brand.addTextStyle()).toBeNull();
    expect(brand.addLengthToken('spacing')).toBeNull();
    expect(brand.addLengthToken('radius')).toBeNull();
  });
});

describe('read-only', () => {
  it('ignores every edit and never posts', async () => {
    const brand = store(false);
    brand.setGroupColor('primary', '#ff0000');
    brand.addGroup();
    brand.setSecondaryFont(true);
    brand.applyLetterSpacing(0.1);
    brand.recalculate();
    brand.pickFontFile('principal', { id: 1, label: 'x', url: null });
    brand.setMotionChoice('rhythm', 'soft');
    brand.setMotionValue('navMs', 450);
    brand.resetMotionValues(['navMs']);
    await brand.save();
    expect(brand.dirty).toBe(false);
    expect(brand.pendingFiles).toEqual({});
    expect(server.requests).toEqual([]);
  });
});

describe('font files', () => {
  it('sends a picked file as assetId and adopts its uid from the response', async () => {
    const brand = store();
    brand.edit((m) => (m.fonts[0]!.source = 'upload'));
    brand.pickFontFile('principal', { id: 42, label: 'Brand Sans', url: 'https://cdn.example/b.woff2' });
    expect(brand.draft?.fonts[0]).toMatchObject({ slug: 'principal', assetId: 42, assetUid: null });
    expect(brand.pendingFiles.principal?.label).toBe('Brand Sans');
    const saved = siteModel();
    saved.fonts[0] = { ...saved.fonts[0]!, source: 'upload', assetUid: 'u-42' };
    server.queue([200, { ok: true, data: brandData(saved, { version: 'v2', assets: { 'u-42': { uid: 'u-42', title: 'Brand Sans', filename: 'b.woff2', url: 'https://cdn.example/b.woff2' } } }) }]);
    await brand.save();
    expect((server.requests[0]?.body?.brand as BrandModel).fonts[0]?.assetId).toBe(42);
    expect(brand.draft?.fonts[0]?.assetUid).toBe('u-42');
    expect(brand.draft?.fonts[0]?.assetId).toBeUndefined();
    expect(brand.assets['u-42']?.title).toBe('Brand Sans');
    expect(brand.pendingFiles).toEqual({});
    brand.clearFontFile('principal');
    expect(brand.draft?.fonts[0]?.assetUid).toBeNull();
  });
});
