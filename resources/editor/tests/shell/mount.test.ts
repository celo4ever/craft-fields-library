// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import type { App } from 'vue';
import { flushPromises } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import { BootDataError, mountEditor, openOnNode, openOnPanel, readBoot } from '../../src/pages/editor/mount';
import { variantNodes } from '../../src/core/manifest';
import { useViewStore } from '../../src/store/view';
import { STRUCTURE_PANES, resolvePanes } from '../../src/pages/editor/panes';
import PanelPane from '../../src/panels/PanelPane.vue';
import PreviewPane from '../../src/preview/PreviewPane.vue';
import ReadOnlyNotice from '../../src/presets/ReadOnlyNotice.vue';
import ReviewButton from '../../src/presets/ReviewButton.vue';
import TreePane from '../../src/tree/TreePane.vue';
import { useBootStore } from '../../src/store/boot';
import { useEditorStore } from '../../src/store/editor';
import { fakeServer, setupStores } from '../store/helpers';
import { bootFor, shipped, shippedPresets } from '../core/support';

const split = shipped('hero', 'split');
let app: App | null = null;

/**
 * @pre none.
 * @post Returns a mount point carrying boot as data-boot JSON, attached to the document.
 */
function mountPoint(boot: unknown): HTMLElement {
  const el = document.createElement('div');
  el.id = 'fl-editor';
  el.setAttribute('data-boot', typeof boot === 'string' ? boot : JSON.stringify(boot));
  document.body.append(el);
  return el;
}

afterEach(() => {
  app?.unmount();
  app = null;
  document.body.innerHTML = '';
});

describe('readBoot', () => {
  it('parses the data-boot JSON', () => {
    const boot = bootFor(split);
    expect(readBoot(mountPoint(boot)).manifest.handle).toBe('hero');
  });

  it('rejects missing, malformed or incomplete boot data', () => {
    const el = document.createElement('div');
    expect(() => readBoot(el)).toThrow(BootDataError);
    expect(() => readBoot(mountPoint('{nope'))).toThrow(/not valid JSON/);
    expect(() => readBoot(mountPoint({ ...bootFor(split), preset: undefined }))).toThrow(/'preset'/);
  });
});

describe('mountEditor', () => {
  it('mounts the shell from data-boot, loads the preset and fetches the referenced presets', async () => {
    const server = fakeServer((req) => {
      const component = new URL(req.url).searchParams.get('component');
      return [200, { ok: true, data: shippedPresets.filter((p) => p.component === component) }];
    });
    const el = mountPoint(bootFor(split));
    app = mountEditor(el, { fetch: server.fetch });
    await flushPromises();
    expect(el.querySelector('[data-fl-editor]')).not.toBeNull();
    expect(el.querySelector('h1')?.textContent).toBe('Split');
    const pinia = app.config.globalProperties.$pinia;
    expect(useEditorStore(pinia).preset?.uid).toBe(split.uid);
    expect(useBootStore(pinia).presetsOf('button-style').length).toBeGreaterThan(0);
  });

  it('shows the boot error in the mount point', () => {
    const el = mountPoint('{nope');
    expect(() => mountEditor(el)).toThrow(BootDataError);
    expect(el.getAttribute('role')).toBe('alert');
    expect(el.textContent).toContain('not valid JSON');
  });
});

describe('resolvePanes', () => {
  it('fills the shell with the tree, the panel and the preview, the header with the notice and the actions, and Structure mode\'s', () => {
    expect(resolvePanes()).toEqual({ tree: TreePane, panel: PanelPane, preview: PreviewPane, notice: ReadOnlyNotice, actions: ReviewButton, structure: STRUCTURE_PANES });
  });
});

describe('the editor opened on an element (?node=, ASSEMBLY-LINE §7)', () => {
  it('selects the element through the editor\'s selection and shows both side panes', () => {
    const { boot, editor, view } = setupStores(split);
    const id = boot.nodes[2]!.id;
    view.togglePane('tree');
    view.togglePane('panel');

    expect(openOnNode(getActivePinia()!, `?node=${encodeURIComponent(id)}`)).toBe(id);
    expect(editor.selection).toBe(id);
    expect([view.panes.tree.collapsed, view.panes.panel.collapsed]).toEqual([false, false]);
    expect(view.notice).toBeNull();
  });

  it('ignores an element the preset lacks, saying so, and a page without the query', () => {
    const { editor, view } = setupStores(split);

    expect(openOnNode(getActivePinia()!, '?p=admin/fields-library&node=ghost')).toBeNull();
    expect(editor.selection).toBeNull();
    expect(view.notice).toBe('This preset has no element “ghost”, so the editor opened on none: the component changed since the link was made.');
    view.say(null);
    expect(openOnNode(getActivePinia()!, '?p=admin/fields-library')).toBeNull();
    expect(openOnNode(getActivePinia()!, '?node=')).toBeNull();
    expect(view.notice).toBeNull();
  });

  it('previews at the link\'s breakpoint, with or without an element, and says so of one the editor lacks', () => {
    const { boot, editor, view } = setupStores(split);
    const id = boot.nodes[2]!.id;

    expect(openOnNode(getActivePinia()!, `?node=${encodeURIComponent(id)}&breakpoint=lg`)).toBe(id);
    expect([view.breakpoint, editor.selection, view.notice]).toEqual(['lg', id, null]);
    expect(openOnNode(getActivePinia()!, '?breakpoint=md')).toBeNull();
    expect(view.breakpoint).toBe('md');
    expect(openOnNode(getActivePinia()!, '?breakpoint=2xl&node=ghost')).toBeNull();
    expect(view.breakpoint).toBe('md');
    expect(view.notice).toBe('The editor has no breakpoint “2xl”, so it opened at md. This preset has no element “ghost”, so the editor opened on none: the component changed since the link was made.');
  });

  it('opens the panel on its Review tab for an import on the line, and says why not for a preset that is none', () => {
    const { view } = setupStores(split, fakeServer(), { line: { fileKey: 'F1', nodeId: '1:2', handle: 'hero', review: '/admin/fields-library/imports/F1/hero/review' } });
    view.togglePane('panel');
    openOnPanel(getActivePinia()!, '?panel=review');
    expect([view.panelMode, view.panes.panel.collapsed, view.notice]).toEqual(['review', false, null]);

    const plain = setupStores(split);
    openOnPanel(getActivePinia()!, '?panel=review');
    expect([plain.view.panelMode, plain.view.notice]).toEqual(['design', 'This preset is not an import on the line, so the editor opened on its design.']);
    plain.view.say(null);
    openOnPanel(getActivePinia()!, '?node=x');
    expect([plain.view.panelMode, plain.view.notice]).toEqual(['design', null]);
  });

  it('opens with the notice of an import whose Brand is not active, beside a notice of the query', () => {
    const notice = 'This import\'s Brand is not active: x is imported from “Area” (A).';
    const el = document.createElement('div');
    el.setAttribute('data-boot', JSON.stringify({ ...bootFor(split), brandNotice: notice }));
    document.body.append(el);
    app = mountEditor(el, { fetch: fakeServer().fetch, search: '?node=ghost' });

    expect(useViewStore(getActivePinia()!).notice).toBe(`${notice} This preset has no element “ghost”, so the editor opened on none: the component changed since the link was made.`);
  });

  it('opens with the notice of a site template or a fork rendering the preset, after a Brand notice', () => {
    const custom = "The site's copy of this template renders it (templates/_fl, ejected): edit the markup there.";
    const el = document.createElement('div');
    el.setAttribute('data-boot', JSON.stringify({ ...bootFor(split), brandNotice: 'Brand.', customNotice: custom }));
    document.body.append(el);
    app = mountEditor(el, { fetch: fakeServer().fetch, search: '' });

    expect(useViewStore(getActivePinia()!).notice).toBe(`Brand. ${custom}`);
  });

  it('opens the mounted editor on the element of the page\'s query: its tree row selected, its panel shown', async () => {
    const boot = bootFor(split);
    const id = variantNodes(boot.manifest, split.variant)[2]!.id;
    const el = mountPoint(boot);
    app = mountEditor(el, { fetch: fakeServer().fetch, search: `?node=${encodeURIComponent(id)}` });
    await flushPromises();

    expect(useEditorStore(app.config.globalProperties.$pinia).selection).toBe(id);
    expect(el.querySelector(`[role="treeitem"][data-node-id="${id}"]`)?.getAttribute('aria-selected')).toBe('true');
    expect(el.querySelector('[data-fl-view-notice]')).toBeNull();
  });

  it('says in the editor that an unknown element was ignored, until the notice is dismissed', async () => {
    const el = mountPoint(bootFor(split));
    app = mountEditor(el, { fetch: fakeServer().fetch, search: '?node=ghost' });
    await flushPromises();
    const notice = el.querySelector<HTMLElement>('[data-fl-view-notice]');

    expect(useEditorStore(app.config.globalProperties.$pinia).selection).toBeNull();
    expect(notice?.closest('[role="status"]')?.getAttribute('aria-live')).toBe('polite');
    expect(notice?.textContent).toContain('This preset has no element “ghost”');
    notice?.querySelector<HTMLElement>('[data-action="dismiss-view-notice"]')?.click();
    await flushPromises();
    expect(el.querySelector('[data-fl-view-notice]')).toBeNull();
    expect(useViewStore(app.config.globalProperties.$pinia).notice).toBeNull();
  });
});
