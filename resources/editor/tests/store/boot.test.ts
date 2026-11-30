import { describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { fakeServer, setupStores } from './helpers';
import { completeDisplay, useBootStore } from '../../src/store/boot';
import type { ManifestNode } from '../../src/types/manifest';
import type { Display } from '../../src/types/registry';
import { manifest, registry, shipped, shippedPresets } from '../core/support';

const split = shipped('hero', 'split');

describe('useBootStore', () => {
  it('exposes the bootstrap', () => {
    const { boot, data } = setupStores(split);
    expect(boot.ready).toBe(true);
    expect(boot.registry).toBe(data.registry);
    expect(boot.manifest.handle).toBe('hero');
    expect(boot.component).toBe('hero');
    expect(boot.variant).toBe('default');
    expect(boot.canEdit).toBe(true);
    expect(boot.brand.vars['--fl-primary-500']).toBe('#4000ff');
    expect(boot.nodes.map((n) => n.id)[0]).toBe('section');
    expect(boot.indexUrl).toBe('https://cp.test/admin/fields-library/presets/hero');
    expect(boot.presetsOf('hero').length).toBe(shippedPresets.filter((p) => p.component === 'hero').length);
  });

  it('knows the bootstrap\'s style presets from the start, so a node\'s style applies before any fetch (E53)', () => {
    const styles = { 'button-style': shippedPresets.filter((p) => p.component === 'button-style'), 'link-style': shippedPresets.filter((p) => p.component === 'link-style') };
    const server = fakeServer();
    const { boot, editor } = setupStores(split, server, { refPresets: styles });
    expect(boot.presetsOf('link-style')).toEqual(styles['link-style']);
    expect(split.settings.nodes.button?.ref).toBeDefined();
    expect(editor.styleRefOf('button')).toBe(split.settings.nodes.button?.ref);
    expect(editor.styleRefOf('heading.title')).toBeNull();
    expect(editor.styleRefOf('ghost')).toBeNull();
    expect(server.requests).toEqual([]);
  });

  it('finds the item a node is in (P10)', () => {
    const hero = manifest('hero');
    const variant = hero.variants.default!;
    const mark = (node: ManifestNode): ManifestNode => ({ ...node, item: node.id === 'content' ? true : node.item, children: node.children.map(mark) });
    const { boot } = setupStores(split, fakeServer(), { manifest: { ...hero, variants: { ...hero.variants, default: { ...variant, nodes: variant.nodes.map(mark) } } } });
    expect(boot.itemOf('heading.title')).toBe('content');
    expect(boot.itemOf('content'), 'an item is not inside itself').toBeNull();
    expect(boot.itemOf('section')).toBeNull();
    expect(boot.itemOf('ghost')).toBeNull();
  });

  it('builds the index and preset editor URLs on the CP URL, also in Craft\'s ?p= form', () => {
    const { boot } = setupStores(split);
    expect(boot.presetUrl('button-style', 'abc')).toBe('https://cp.test/admin/fields-library/presets/button-style/abc');
    const urls = { api: '/index.php?p=admin/fields-library/api', preview: '/index.php?p=admin/fields-library/preview', cp: '/index.php?p=admin/fields-library', assetsModal: '' };
    const query = setupStores(split, fakeServer(), { urls }).boot;
    expect(query.indexUrl).toBe('/index.php?p=admin%2Ffields-library%2Fpresets%2Fhero');
    expect(query.presetUrl('button-style', 'abc')).toBe('/index.php?p=admin%2Ffields-library%2Fpresets%2Fbutton-style%2Fabc');
  });

  it('looks nodes up and builds the visibleWhen context of the edited variant', () => {
    const { boot } = setupStores(split);
    expect(boot.node('heading.title')?.parent).toBe('titlesCol');
    expect(boot.node('ghost')).toBeNull();
    expect(boot.visibility.parentOf('titlesCol')).toBe('content');
    expect(boot.visibility.parentOf('section')).toBeNull();
    expect(boot.firstNodeId('hero', 'default')).toBe('section');
  });

  it('knows the root of each referenced style component from the bootstrap, as StyleRefs reads a style preset', () => {
    const { boot } = setupStores(split, fakeServer(), { refRoots: { 'button-style': { default: 'button' }, 'testimonials-card': { dark: 'card', light: 'tile' } } });
    expect(boot.firstNodeId('button-style', 'default')).toBe('button');
    expect(boot.firstNodeId('testimonials-card', 'light')).toBe('tile');
    expect(boot.firstNodeId('testimonials-card', 'gone'), 'a variant the component lacks reads its first').toBe('card');
    expect(boot.firstNodeId('link-style', 'default'), 'a component the bootstrap does not name').toBeNull();
  });

  it('throws when used before init', () => {
    setActivePinia(createPinia());
    const boot = useBootStore();
    expect(boot.ready).toBe(false);
    expect(() => boot.api()).toThrow(/before init/);
  });

  it('completes display with empty parts and reads it from the bootstrap or the registry, breakpoint widths included', () => {
    expect(completeDisplay(undefined).breakpoints).toEqual({});
    expect(completeDisplay(undefined).bgSlots).toEqual({});
    expect(completeDisplay(undefined).sectionLayout).toEqual({});
    const display: Display = {
      breakpoints: { ...registry.display!.breakpoints, lg: { minWidth: 1024, previewWidth: 1200 } },
      values: { textColor: { white: { swatch: '#fff' } } },
      groups: { textColor: { widget: 'colorDots', label: 'Text colour' } },
      sectionOverrides: [{ profile: 'button', group: 'borderRadius', section: 'button' }],
      bgSlots: { image: { section: 'layout', state: null } },
      stateSections: { hover: ['transition'] },
      stateTriggers: {},
      sectionLayout: {},
    };
    const fromBoot = setupStores(split, fakeServer(), { display });
    expect(fromBoot.boot.display.breakpoints.lg?.previewWidth).toBe(1200);
    fromBoot.view.setBreakpoint('lg');
    expect(fromBoot.view.previewWidth).toBe(1200);
    const inRegistry = setupStores(split, fakeServer(), { registry: { ...registry, display } }).boot.display;
    expect(inRegistry.groups.textColor?.label).toBe('Text colour');
    expect(inRegistry.breakpoints).toEqual(display.breakpoints);
    expect(inRegistry.bgSlots).toEqual({ image: { section: 'layout', state: null } });
    expect(inRegistry.stateSections).toEqual({ hover: ['transition'] });
    expect(completeDisplay(undefined).stateSections).toEqual({});
  });

  it('loads the presets of referenced components once', async () => {
    const server = fakeServer((req) => {
      const component = new URL(req.url).searchParams.get('component');
      return [200, { ok: true, data: shippedPresets.filter((p) => p.component === component) }];
    });
    const { boot } = setupStores(split, server);
    expect(await boot.loadReferencedPresets()).toEqual([]);
    expect(server.requests.map((r) => new URL(r.url).searchParams.get('component'))).toEqual(['button-style', 'link-style']);
    expect(boot.presetsOf('button-style').length).toBeGreaterThan(0);
    await boot.loadPresets('button-style');
    expect(server.requests).toHaveLength(2);
    await boot.loadPresets('button-style', true);
    expect(server.requests).toHaveLength(3);
    expect(boot.allPresets.some((p) => p.component === 'link-style')).toBe(true);
  });

  it('keeps the known list when a load fails', async () => {
    const server = fakeServer(() => [500, { ok: false, errors: [{ path: '', code: 'server_error', message: 'x' }] }]);
    const { boot } = setupStores(split, server);
    const failed = await boot.loadReferencedPresets();
    expect(failed).toHaveLength(2);
    expect(boot.presetsOf('button-style')).toEqual([]);
  });

  it('upserts a saved preset and keeps one default per component', () => {
    const { boot } = setupStores(split);
    const other = boot.presetsOf('hero').find((p) => p.uid !== split.uid)!;
    boot.setPresets('hero', boot.presetsOf('hero').map((p) => (p.uid === other.uid ? { ...p, isDefault: true } : p)));
    boot.upsertPreset({ ...split, isDefault: true });
    const defaults = boot.presetsOf('hero').filter((p) => p.isDefault);
    expect(defaults.map((p) => p.uid)).toEqual([split.uid]);
    boot.upsertPreset({ ...split, uid: 'new-uid', isDefault: false });
    expect(boot.presetsOf('hero').some((p) => p.uid === 'new-uid')).toBe(true);
  });
});
