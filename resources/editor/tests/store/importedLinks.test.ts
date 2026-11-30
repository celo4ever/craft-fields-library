// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import EditorApp from '../../src/pages/editor/EditorApp.vue';
import type { EditorPanes } from '../../src/pages/editor/panes';
import { readBoot } from '../../src/pages/editor/mount';
import ReadOnlyNotice from '../../src/presets/ReadOnlyNotice.vue';
import ReviewButton from '../../src/presets/ReviewButton.vue';
import type { Bootstrap } from '../../src/types/api';
import { bootFor, shipped } from '../core/support';
import { fakeServer, setupStores } from './helpers';

// The links the editor builds for a preset of a component imported from Figma (P4-CONTRACTS §7.1): its
// grid (the header's back link) and any preset's editor (a style picker's Edit link, a nested preset's
// link), each in its component's section, from the editor page's importedFrom and urls.imports; the API
// bootstrap has neither, and then every component reads as a library one.

const KEY = 'aBO6tKTGKPyZFnKAWRG9Vn';
const UID = 'de2cb205-d3a0-4dca-8ebd-d0872887cdf7';
const split = shipped('hero', 'split');
const CP = 'https://cp.test/admin/fields-library';
const PAGE: Partial<Bootstrap> = {
  urls: { api: `${CP}/api`, preview: `${CP}/preview`, cp: CP, assetsModal: '', imports: `${CP}/imports` },
  importedFrom: { hero: KEY, 'ilumnia-nav': KEY },
};

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

/**
 * @pre none.
 * @post Returns a pane that renders only its name.
 */
const stub = (name: string) => defineComponent({ name: `Stub${name}`, setup: () => () => h('div', { 'data-pane': name }, name) });

const PANES: EditorPanes = { tree: stub('tree'), panel: stub('panel'), preview: stub('preview'), notice: ReadOnlyNotice, actions: ReviewButton };

describe('an imported preset\'s editor links', () => {
  it('goes back to the grid under the component\'s Figma file, and links each preset into its own section', () => {
    const { boot } = setupStores(split, fakeServer(), PAGE);
    expect(boot.indexUrl).toBe(`${CP}/imports/${KEY}/hero`);
    expect(boot.presetUrl('hero', UID)).toBe(`${CP}/imports/${KEY}/hero/${UID}`);
    expect(boot.presetUrl('ilumnia-nav', 'abc')).toBe(`${CP}/imports/${KEY}/ilumnia-nav/abc`);
    expect(boot.presetUrl('button-style', 'abc')).toBe(`${CP}/presets/button-style/abc`);
  });

  it('keeps Craft’s ?p= form, and finds the imports index under the plugin when the page names none', () => {
    const urls = { api: '/index.php?p=admin/fields-library/api', preview: '/index.php?p=admin/fields-library/preview', cp: '/index.php?p=admin/fields-library', assetsModal: '' };
    const { boot } = setupStores(split, fakeServer(), { urls, importedFrom: { hero: KEY } });
    expect(boot.indexUrl).toBe(`/index.php?p=admin%2Ffields-library%2Fimports%2F${KEY}%2Fhero`);
    expect(boot.presetUrl('hero', UID)).toBe(`/index.php?p=admin%2Ffields-library%2Fimports%2F${KEY}%2Fhero%2F${UID}`);
    expect(boot.presetUrl('button-style', 'abc')).toBe('/index.php?p=admin%2Ffields-library%2Fpresets%2Fbutton-style%2Fabc');
  });

  it('reads the API bootstrap, with no importedFrom, as every component a library one', () => {
    const { boot } = setupStores(split);
    expect(boot.indexUrl).toBe(`${CP}/presets/hero`);
    expect(boot.presetUrl('hero', UID)).toBe(`${CP}/presets/hero/${UID}`);
  });

  it('keeps the page boot\'s section context when it mounts', () => {
    const el = document.createElement('div');
    el.setAttribute('data-boot', JSON.stringify(bootFor(split, PAGE)));
    const boot = readBoot(el);
    expect(boot.importedFrom).toEqual({ hero: KEY, 'ilumnia-nav': KEY });
    expect(boot.urls.imports).toBe(`${CP}/imports`);
  });

  it('shows the back link to the grid under its file in the header', () => {
    setupStores(split, fakeServer(), PAGE);
    wrapper = mount(EditorApp, { props: { panes: PANES }, global: { plugins: [getActivePinia()!] }, attachTo: document.body });
    const back = wrapper.find('.fl-ed-header__back');
    expect(back.attributes('href')).toBe(`${CP}/imports/${KEY}/hero`);
    expect(back.text()).toContain('presets');
  });
});
