// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, type VueWrapper } from '@vue/test-utils';
import AssetPicker from '../../src/widgets/AssetPicker.vue';
import StylePicker from '../../src/widgets/StylePicker.vue';
import type { ElementSelectorSettings } from '../../src/widgets/craftModal';
import { fakeServer } from '../store/helpers';
import { shippedPresets } from '../core/support';
import { mountWidget, setupWidgets } from './helpers';

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
  delete (globalThis as { Craft?: unknown }).Craft;
  vi.unstubAllGlobals();
});

/** A controllable IntersectionObserver: reveal() reports every observed element as intersecting. */
function stubIntersection(): { reveal: () => void } {
  const observers: Array<{ cb: IntersectionObserverCallback; els: Element[]; self: IntersectionObserver }> = [];
  class FakeObserver {
    private readonly entry: { cb: IntersectionObserverCallback; els: Element[]; self: IntersectionObserver };
    constructor(cb: IntersectionObserverCallback) {
      this.entry = { cb, els: [], self: this as unknown as IntersectionObserver };
      observers.push(this.entry);
    }
    observe(el: Element): void {
      this.entry.els.push(el);
    }
    disconnect(): void {
      this.entry.els = [];
    }
    unobserve(): void {}
    takeRecords(): IntersectionObserverEntry[] {
      return [];
    }
  }
  vi.stubGlobal('IntersectionObserver', FakeObserver);
  return {
    reveal: () => {
      for (const o of observers) {
        if (o.els.length > 0) {
          o.cb(o.els.map((target) => ({ target, isIntersecting: true }) as IntersectionObserverEntry), o.self);
        }
      }
    },
  };
}

const buttonStyles = shippedPresets.filter((p) => p.component === 'button-style');
const byName = [...buttonStyles].sort((a, b) => a.name.localeCompare(b.name));

/**
 * @pre none.
 * @post Returns a fake server that lists the shipped presets of the requested component.
 */
function presetServer(presets = shippedPresets) {
  return fakeServer((req) => {
    const component = new URL(req.url).searchParams.get('component');
    return [200, { ok: true, data: presets.filter((p) => p.component === component) }];
  });
}

describe('StylePicker (E52)', () => {
  it('loads the styleRef presets and lists "No style" then each preset by name, with lazy thumbnails and edit links', async () => {
    const io = stubIntersection();
    const server = presetServer();
    const env = setupWidgets({}, server.fetch);
    // Detached from the document, so the thumbnail iframes are created but never navigate.
    wrapper = mountWidget(StylePicker, env, { props: { components: ['button-style'], value: null }, attachTo: document.createElement('div') });
    await flushPromises();
    expect(server.requests.some((r) => r.url.includes('component=button-style'))).toBe(true);
    // Folded: «No style» and the default style, the others behind «Show all» (2026-11-28).
    expect(wrapper.findAll('input[type="radio"]')).toHaveLength(2);
    await wrapper.get('[data-sp-more]').trigger('click');
    const radios = wrapper.findAll('input[type="radio"]');
    expect(radios).toHaveLength(byName.length + 1);
    expect((radios[0]?.element as HTMLInputElement).checked).toBe(true);
    expect(wrapper.get('fieldset > legend').text(), 'the legend names the native radio group').toBe('Style');
    expect(wrapper.find('[role="radiogroup"]').exists(), 'no second group role inside the fieldset').toBe(false);
    const first = byName[0];
    expect(first).toBeDefined();
    expect(wrapper.find('iframe').exists()).toBe(false);
    io.reveal();
    await flushPromises();
    const row = wrapper.get(`[data-uid="${first?.uid}"]`);
    expect(row.text()).toContain(first?.name ?? '');
    const frame = row.get('iframe');
    expect(frame.attributes('src')).toBe(`https://cp.test/admin/fields-library/preview/${first?.uid}?thumb=1`);
    expect(frame.attributes('tabindex')).toBe('-1');
    expect(frame.attributes('aria-hidden'), 'decorative: the row is named by its label').toBe('true');
    const style = (frame.element as HTMLElement).style;
    expect([style.width, style.height, style.transform], 'laid out at 320 × 120 and shown at half size').toEqual(['320px', '120px', 'scale(0.5)']);
    expect((row.get('[data-fl-thumb]').element as HTMLElement).style.width).toBe('160px');
    expect(row.get('a').attributes('href')).toBe(`https://cp.test/admin/fields-library/presets/button-style/${first?.uid}`);
    expect(row.get('a').attributes('target')).toBe('_blank');
  });

  it('builds the thumbnail and edit URLs in Craft\'s ?p= form too', async () => {
    const io = stubIntersection();
    const site = 'https://cp.test/index.php?p=admin/fields-library';
    const env = setupWidgets({ urls: { api: `${site}/api`, preview: `${site}/preview`, cp: site, assetsModal: '' } }, presetServer().fetch);
    wrapper = mountWidget(StylePicker, env, { props: { components: ['button-style'], value: null }, attachTo: document.createElement('div') });
    await flushPromises();
    await wrapper.get('[data-sp-more]').trigger('click');
    io.reveal();
    await flushPromises();
    const first = byName[0];
    const row = wrapper.get(`[data-uid="${first?.uid}"]`);
    expect(row.get('iframe').attributes('src')).toBe(`https://cp.test/index.php?p=admin%2Ffields-library%2Fpreview%2F${first?.uid}&thumb=1`);
    expect(row.get('a').attributes('href')).toBe(`https://cp.test/index.php?p=admin%2Ffields-library%2Fpresets%2Fbutton-style%2F${first?.uid}`);
  });

  it('emits the picked uid, and null for "No style"', async () => {
    const env = setupWidgets({}, presetServer().fetch);
    const target = byName[1];
    wrapper = mountWidget(StylePicker, env, { props: { components: ['button-style'], value: byName[0]?.uid ?? null } });
    await flushPromises();
    await wrapper.get('[data-sp-more]').trigger('click');
    await wrapper.get(`[data-uid="${target?.uid}"] input`).setValue(true);
    await wrapper.findAll('input[type="radio"]')[0]?.setValue(true);
    expect(wrapper.emitted('change')).toEqual([[target?.uid], [null]]);
  });

  it('names the default style in the "No style" row when it applies', async () => {
    const env = setupWidgets({}, presetServer().fetch);
    const def = buttonStyles.find((p) => p.isDefault) ?? byName[0];
    wrapper = mountWidget(StylePicker, env, { props: { components: ['button-style'], value: null, effective: def?.uid ?? null } });
    await flushPromises();
    expect(wrapper.get('[data-uid=""]').text()).toBe(`No style (default: ${def?.name})`);
  });

  it('is disabled while read-only but keeps the edit links', async () => {
    const env = setupWidgets({ canEdit: false }, presetServer().fetch);
    wrapper = mountWidget(StylePicker, env, { props: { components: ['button-style'], value: null } });
    await flushPromises();
    await wrapper.get('[data-sp-more]').trigger('click');
    expect(wrapper.findAll('input[type="radio"]').every((r) => r.attributes('disabled') !== undefined)).toBe(true);
    expect(wrapper.findAll('a').length).toBe(byName.length);
  });

  it('groups the styles as the CP grid does, each component under its name and each import under its file (2026-11-28)', async () => {
    const link = shippedPresets.find((p) => p.component === 'link-style')!;
    const imported = { ...buttonStyles[0]!, uid: '99999999-9999-4999-8999-999999999999', handle: 'home-solid', name: 'Home solid', isDefault: false };
    const env = setupWidgets({ styleOrigins: { [imported.uid]: { fileKey: 'K', fileName: 'Home' } } }, presetServer([...shippedPresets, imported]).fetch);
    wrapper = mountWidget(StylePicker, env, { props: { components: ['button-style', 'link-style'], value: imported.uid } });
    await flushPromises();
    const headings = () => wrapper!.findAll('.fl-sp__heading').map((h) => h.text());
    // Folded: the picked style under its file, each component's default under its name.
    expect(headings()).toEqual(['Button styles', 'Button styles · Imported · Home', 'Link styles']);
    expect((wrapper.get(`[data-uid="${imported.uid}"] input`).element as HTMLInputElement).checked).toBe(true);
    await wrapper.get('[data-sp-more]').trigger('click');
    expect(wrapper.get('[data-sp-more]').text()).toBe('Show fewer');
    expect(wrapper.find(`[data-uid="${link.uid}"]`).exists()).toBe(true);
    const group = wrapper.get('[data-group="button-style:imported:K"]');
    expect(group.attributes('role')).toBe('group');
    expect(group.attributes('aria-labelledby')).toBe(group.get('.fl-sp__heading').attributes('id'));
  });

  it('opens its folded list while read-only, so every edit link stays reachable', async () => {
    wrapper = mountWidget(StylePicker, setupWidgets({ canEdit: false }, presetServer().fetch), { props: { components: ['button-style'], value: null } });
    await flushPromises();
    expect(wrapper.get('[data-sp-more]').attributes('disabled')).toBeUndefined();
    expect(wrapper.get('fieldset').attributes('disabled')).toBeUndefined();
  });

  it('reports a component whose presets could not be loaded', async () => {
    const server = fakeServer(() => [500, { ok: false, errors: [{ path: '', code: 'server_error', message: 'x' }] }]);
    const env = setupWidgets({}, server.fetch);
    wrapper = mountWidget(StylePicker, env, { props: { components: ['link-style'], value: null } });
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toContain('link-style');
  });
});

describe('AssetPicker (E57)', () => {
  const asset = { uid: 'a-uid', url: '/a.jpg', thumbUrl: '/a-thumb.jpg', title: 'Hero image', kind: 'image', width: 1600, height: 900 };

  it('shows the stored asset from api/assets/<uid>', async () => {
    const server = fakeServer((req) => (req.url.endsWith('/assets/a-uid') ? [200, { ok: true, data: asset }] : [404, { ok: false, errors: [{ path: '', code: 'not_found', message: 'no' }] }]));
    const env = setupWidgets({}, server.fetch);
    wrapper = mountWidget(AssetPicker, env, { props: { value: 'a-uid', label: 'Background image' } });
    await flushPromises();
    expect(wrapper.get('img').attributes('src')).toBe('/a-thumb.jpg');
    expect(wrapper.get('[data-asset-title]').text()).toBe('Hero image');
    expect(wrapper.text()).toContain('1600 × 900');
    expect(wrapper.get('[role="group"]').attributes('aria-labelledby')).toBeTruthy();
    expect(wrapper.get('button[data-action="choose"]').text()).toContain('Replace');
  });

  it('opens Craft’s asset modal, resolves the chosen id to its uid and emits it', async () => {
    const server = fakeServer((req) => (req.url.endsWith('/assets/42') ? [200, { ok: true, data: asset }] : [404, { ok: false }]));
    const create = vi.fn((_type: string, settings: ElementSelectorSettings) => {
      settings.onSelect([{ id: 42 }]);
    });
    (globalThis as { Craft?: unknown }).Craft = { createElementSelectorModal: create };
    const env = setupWidgets({}, server.fetch);
    wrapper = mountWidget(AssetPicker, env, { props: { value: null, label: 'Background image' } });
    await wrapper.get('button[data-action="choose"]').trigger('click');
    await flushPromises();
    expect(create).toHaveBeenCalledWith('craft\\elements\\Asset', expect.objectContaining({ multiSelect: false, criteria: { kind: ['image'] } }));
    expect(wrapper.emitted('change')).toEqual([['a-uid', null]]);
  });

  it('emits the pick with the target it had when the modal opened, after the target moved on', async () => {
    const server = fakeServer((req) => (req.url.endsWith('/assets/42') ? [200, { ok: true, data: asset }] : [200, { ok: true, data: { ...asset, title: 'Other' } }]));
    let pick: () => void = () => undefined;
    (globalThis as { Craft?: unknown }).Craft = { createElementSelectorModal: (_t: string, settings: ElementSelectorSettings) => (pick = () => settings.onSelect([{ id: 42 }])) };
    const env = setupWidgets({}, server.fetch);
    wrapper = mountWidget(AssetPicker, env, { props: { value: null, label: 'Background image', target: 'card' } });
    await wrapper.get('button[data-action="choose"]').trigger('click');
    await wrapper.setProps({ target: 'title', value: 'a-uid' });
    pick();
    await flushPromises();
    expect(wrapper.emitted('change')).toEqual([['a-uid', 'card']]);
  });

  it('changes nothing when the modal is cancelled, and reports a missing modal', async () => {
    (globalThis as { Craft?: unknown }).Craft = { createElementSelectorModal: (_t: string, s: ElementSelectorSettings) => s.onCancel() };
    const env = setupWidgets();
    wrapper = mountWidget(AssetPicker, env, { props: { value: null, label: 'Sample' } });
    await wrapper.get('button[data-action="choose"]').trigger('click');
    await flushPromises();
    expect(wrapper.emitted('change')).toBeUndefined();
    delete (globalThis as { Craft?: unknown }).Craft;
    await wrapper.get('button[data-action="choose"]').trigger('click');
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toContain('not available');
  });

  it('clears, and is disabled while read-only', async () => {
    const server = fakeServer(() => [200, { ok: true, data: asset }]);
    const env = setupWidgets({}, server.fetch);
    wrapper = mountWidget(AssetPicker, env, { props: { value: 'a-uid', label: 'Background image' } });
    await flushPromises();
    await wrapper.get('button[data-action="clear"]').trigger('click');
    expect(wrapper.emitted('change')).toEqual([[null, null]]);
    wrapper.unmount();

    const readOnly = setupWidgets({ canEdit: false }, server.fetch);
    wrapper = mountWidget(AssetPicker, readOnly, { props: { value: 'a-uid', label: 'Background image' } });
    await flushPromises();
    expect(wrapper.get('button[data-action="choose"]').attributes('disabled')).toBeDefined();
    expect(wrapper.get('button[data-action="clear"]').attributes('disabled')).toBeDefined();
  });

  it('says when the stored asset no longer exists', async () => {
    const server = fakeServer(() => [404, { ok: false, errors: [{ path: '', code: 'not_found', message: 'no' }] }]);
    const env = setupWidgets({}, server.fetch);
    wrapper = mountWidget(AssetPicker, env, { props: { value: 'gone', label: 'Background image' } });
    await flushPromises();
    expect(wrapper.get('[role="alert"]').text()).toBe('The stored asset no longer exists.');
  });
});
