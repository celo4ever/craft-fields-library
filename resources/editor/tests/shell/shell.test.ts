// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import EditorApp from '../../src/pages/editor/EditorApp.vue';
import type { EditorPanes } from '../../src/pages/editor/panes';
import ReadOnlyNotice from '../../src/presets/ReadOnlyNotice.vue';
import ReviewButton from '../../src/presets/ReviewButton.vue';
import { setGroupValue, setMeta, setStyle } from '../../src/commands/factories';
import type { Preset } from '../../src/types/preset';
import { parseMessagePath } from '../../src/core/errorPaths';
import { describeKey, describeTarget } from '../../src/shell/describe';
import { beforeUnloadListener } from '../../src/shell/useBeforeUnload';
import { fakeServer, setupStores, type FakeServer } from '../store/helpers';
import type { Bootstrap } from '../../src/types/api';
import { findNode } from '../../src/core/manifest';
import { manifest, registry, shipped } from '../core/support';
import { useStructureStore } from '../../src/structure/store';
import { structureBoot } from '../structure/support';
import { useEditorStore } from '../../src/store/editor';
import CommitInput from '../../src/widgets/CommitInput.vue';

const split = shipped('hero', 'split');
const BASE = { bp: 'base', state: null } as const;
let wrapper: VueWrapper | null = null;

/**
 * @pre none.
 * @post Returns a pane that renders only its name: the shell's own behaviour needs no real tree, panel or
 *       preview (editorSlots.test.ts and mount.test.ts mount those).
 */
const stub = (name: string) => defineComponent({ name: `Stub${name}`, setup: () => () => h('div', { 'data-pane': name, tabindex: -1 }, name) });

const STUB_PANES: EditorPanes = { tree: stub('tree'), panel: stub('panel'), preview: stub('preview'), notice: ReadOnlyNotice, actions: ReviewButton };

/**
 * @pre none.
 * @post Returns the stores and the mounted EditorApp (attached to the document), with the given panes, else
 *       light stand-ins for the tree, the panel and the preview.
 */
function mountApp(server: FakeServer = fakeServer(), overrides: Partial<Bootstrap> = {}, panes: EditorPanes = STUB_PANES) {
  const stores = setupStores(split, server, overrides);
  wrapper = mount(EditorApp, {
    props: { panes },
    global: { plugins: [getActivePinia()!] },
    attachTo: document.body,
  });
  return { ...stores, wrapper };
}

/**
 * @pre body is the posted update.
 * @post Returns the saved preset the fake server answers with.
 */
function stored(body: Record<string, unknown> | undefined): Preset {
  return { ...split, name: String(body?.name ?? split.name), settings: (body?.settings ?? split.settings) as Preset['settings'], version: '2026-10-15T11:00:00+00:00' };
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  vi.useRealTimers();
});

describe('editor shell layout', () => {
  it('renders the header, the panes and the resizers', () => {
    const { wrapper } = mountApp();
    expect(wrapper.find('h1').text()).toBe('Split');
    expect(wrapper.find('.fl-ed-header__handle').text()).toBe('split');
    expect(wrapper.find('.fl-ed-header__variant').text()).toBe(manifest('hero').variants.default?.label);
    expect(wrapper.find('.fl-ed-header__back').attributes('href')).toBe('https://cp.test/admin/fields-library/presets/hero');
    expect(wrapper.findAll('[role="separator"]')).toHaveLength(2);
    expect(wrapper.find('#fl-ed-tree').exists()).toBe(true);
    expect(wrapper.find('#fl-ed-panel').exists()).toBe(true);
    expect(wrapper.find('[data-action="save"]').attributes('disabled')).toBeDefined();
  });

  it('renders the panes it is given in their slots', () => {
    const panes: EditorPanes = { tree: stub('tree'), panel: stub('panel'), preview: stub('preview'), notice: stub('notice'), actions: stub('actions') };
    const { wrapper } = mountApp(fakeServer(), {}, panes);
    expect(wrapper.find('#fl-ed-tree [data-pane="tree"]').exists()).toBe(true);
    expect(wrapper.find('#fl-ed-panel [data-pane="panel"]').exists()).toBe(true);
    expect(wrapper.find('#fl-ed-preview [data-pane="preview"]').exists()).toBe(true);
    expect(wrapper.find('.fl-ed-header [data-pane="notice"]').exists()).toBe(true);
    expect(wrapper.find('.fl-ed-header [data-pane="actions"]').exists()).toBe(true);
  });

  it('collapses and expands the side panes with aria-pressed toggles (E5)', async () => {
    const { wrapper, view } = mountApp();
    const tree = wrapper.find('[data-action="toggle-tree"]');
    expect(tree.attributes('aria-pressed')).toBe('true');
    await tree.trigger('click');
    expect(view.panes.tree.collapsed).toBe(true);
    expect(tree.attributes('aria-pressed')).toBe('false');
    expect((wrapper.find('#fl-ed-tree').element as HTMLElement).style.display).toBe('none');
    await wrapper.find('[data-action="expand"]').trigger('click');
    expect(view.expanded).toBe(true);
    await wrapper.find('[data-action="expand"]').trigger('click');
    expect(view.expanded).toBe(false);
    expect(view.panes.tree.collapsed).toBe(false);
  });

  it('resizes a pane from the keyboard and by dragging', async () => {
    const { wrapper, view } = mountApp();
    const [treeHandle, panelHandle] = wrapper.findAll('[role="separator"]');
    await treeHandle!.trigger('keydown', { key: 'ArrowRight' });
    expect(view.panes.tree.width).toBe(276);
    await panelHandle!.trigger('keydown', { key: 'ArrowLeft' });
    expect(view.panes.panel.width).toBe(356);
    await treeHandle!.trigger('pointerdown', { button: 0, clientX: 100, pointerId: 1 });
    await treeHandle!.trigger('pointermove', { clientX: 140, pointerId: 1 });
    await treeHandle!.trigger('pointerup', { clientX: 140, pointerId: 1 });
    expect(view.panes.tree.width).toBe(316);
    expect(treeHandle!.attributes('aria-valuenow')).toBe('316');
  });
});

describe('editor shell state', () => {
  it('shows the dirty marker and enables Save, undo and redo', async () => {
    const { wrapper, editor } = mountApp();
    expect(wrapper.find('.fl-ed-header__dirty').text()).toBe('');
    expect(wrapper.find('[data-action="undo"]').attributes('disabled')).toBeDefined();
    editor.execute(setStyle('section', 'textColor', BASE, 'white'));
    await nextTick();
    expect(wrapper.find('.fl-ed-header__dirty').text()).toContain('Unsaved changes');
    expect(wrapper.find('[data-action="save"]').attributes('disabled')).toBeUndefined();
    await wrapper.find('[data-action="undo"]').trigger('click');
    expect(editor.dirty).toBe(false);
    await wrapper.find('[data-action="redo"]').trigger('click');
    expect(editor.dirty).toBe(true);
  });

  it('saves from the button, shows the toast for 2 s and clears dirty (E84)', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body) }]);
    const { wrapper, editor } = mountApp(server);
    editor.execute(setMeta('name', 'Renamed'));
    await nextTick();
    await wrapper.find('[data-action="save"]').trigger('click');
    await flushPromises();
    expect(server.requests.at(-1)?.body?.name).toBe('Renamed');
    expect(editor.dirty).toBe(false);
    expect(wrapper.find('[data-fl-toast]').exists()).toBe(true);
    vi.advanceTimersByTime(2100);
    await nextTick();
    await flushPromises();
    expect(wrapper.find('[data-fl-toast]').exists()).toBe(false);
  });

  it('saves on Cmd/Ctrl+S', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body) }]);
    const { editor } = mountApp(server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    const event = new KeyboardEvent('keydown', { key: 's', ctrlKey: true, cancelable: true });
    window.dispatchEvent(event);
    await flushPromises();
    expect(event.defaultPrevented).toBe(true);
    expect(server.requests.filter((req) => req.method === 'POST')).toHaveLength(1);
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'z', metaKey: true }));
    expect(editor.settings?.nodes.imageCol?.style?.visibility).toBeUndefined();
  });

  it('commits the value still typed in a focused field before Cmd/Ctrl+S saves', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body) }]);
    const field = defineComponent({
      name: 'StubField',
      setup() {
        const editor = useEditorStore();
        return () => h(CommitInput, { modelValue: editor.meta?.name ?? '', label: 'Name', onCommit: (value: string) => editor.execute(setMeta('name', value)) });
      },
    });
    const { wrapper } = mountApp(server, {}, { ...STUB_PANES, panel: field });
    const input = wrapper.find('#fl-ed-panel input').element as HTMLInputElement;
    input.focus();
    input.value = 'Typed';
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new KeyboardEvent('keydown', { key: 's', metaKey: true, bubbles: true, cancelable: true }));
    await flushPromises();
    expect(server.requests.at(-1)?.body?.name).toBe('Typed');
  });

  it('lists errors with their paths and reveals the node on click (N11)', async () => {
    const server = fakeServer(() => [
      400,
      { ok: false, errors: [{ path: 'settings.nodes.heading.title.style.textSize.md', code: 'invalid_value', message: 'Unknown value.' }], warnings: [{ path: 'settings.nodes.button.ref', code: 'dangling_ref', message: 'Gone.' }] },
    ]);
    const { wrapper, editor, view } = mountApp(server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    view.togglePane('panel', true);
    await editor.save();
    await nextTick();
    const alert = wrapper.find('[role="alert"]');
    expect(alert.text()).toContain('1 error');
    expect(alert.text()).toContain('Unknown value.');
    const where = alert.find('button.fl-ed-messages__where');
    expect(where.text()).toBe(`${findNode(manifest('hero'), 'default', 'heading.title')?.label} › Text size › Tablet`);
    await where.trigger('click');
    expect(editor.selection).toBe('heading.title');
    expect(view.breakpoint).toBe('md');
    expect(view.panes.panel.collapsed).toBe(false);
    expect(wrapper.find('.fl-ed-messages__block--warning').text()).toContain('Gone.');
    await wrapper.find('[data-action="dismiss-messages"]').trigger('click');
    expect(wrapper.find('.fl-ed-messages').exists()).toBe(false);
  });

  it('reveals a message at a component hover key in the Hover tab, on The component (P9)', async () => {
    const server = fakeServer(() => [
      400,
      { ok: false, errors: [{ path: 'settings.nodes.heading.title.style.textColor.groupHover', code: 'invalid_value', message: 'Unknown value.' }], warnings: [] },
    ]);
    const { wrapper, editor, view } = mountApp(server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    await editor.save();
    await nextTick();
    const where = wrapper.find('[role="alert"] button.fl-ed-messages__where');
    expect(where.text().startsWith(`${findNode(manifest('hero'), 'default', 'heading.title')?.label} › `)).toBe(true);
    expect(where.text().endsWith(' › Component hover')).toBe(true);
    await where.trigger('click');
    expect(editor.selection).toBe('heading.title');
    expect(view.state).toBe('groupHover');
    expect(view.stateTab.key).toBe('hover');
  });

  it('asks how to resolve a 409 and reloads on request', async () => {
    const theirs: Preset = { ...split, name: 'Theirs', version: '9f1c0de3a2b4c5d6e7f8091a2b3c4d5e6f708192', dateUpdated: '2026-10-15 12:00:00' };
    const server = fakeServer(() => [409, { ok: false, data: theirs, errors: [{ path: '', code: 'version_conflict', message: 'Changed.' }] }]);
    const { wrapper, editor } = mountApp(server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    await editor.save();
    await nextTick();
    await nextTick();
    const dialog = wrapper.find('[role="alertdialog"]');
    expect(dialog.exists()).toBe(true);
    expect(dialog.attributes('aria-modal')).toBe('true');
    expect(wrapper.find(`#${dialog.attributes('aria-describedby')}`).text(), 'the message describes the alert').toContain('was saved from another tab');
    expect(dialog.text()).toContain('“Theirs”');
    expect(dialog.text()).toContain(`(${new Date('2026-10-15T12:00:00Z').toLocaleString()})`);
    expect(dialog.text()).not.toContain(theirs.version);
    expect(document.activeElement?.getAttribute('data-choice')).toBe('reload');
    await dialog.find('[data-choice="reload"]').trigger('click');
    await flushPromises();
    expect(editor.preset?.name).toBe('Theirs');
    expect(editor.dirty).toBe(false);
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false);
  });

  it('leaves undo, redo and save alone while the conflict dialog is open', async () => {
    const server = fakeServer(() => [409, { ok: false, data: { ...split, version: 'v2' }, errors: [{ path: '', code: 'version_conflict', message: 'Changed.' }] }]);
    const { wrapper, editor } = mountApp(server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    await editor.save();
    await nextTick();
    await nextTick();
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(true);
    const sent = server.requests.length;
    for (const init of [{ key: 'z', metaKey: true }, { key: 'z', metaKey: true, shiftKey: true }, { key: 's', ctrlKey: true }]) {
      const event = new KeyboardEvent('keydown', { ...init, cancelable: true });
      window.dispatchEvent(event);
      expect(event.defaultPrevented, init.key).toBe(true);
    }
    await flushPromises();
    expect(editor.settings?.nodes.imageCol?.style?.visibility, 'what «Overwrite with mine» saves is unchanged').toBe('hidden');
    expect(server.requests).toHaveLength(sent);
  });

  it('keeps editing on Escape, the close button or the backdrop, and returns the focus', async () => {
    const server = fakeServer(() => [409, { ok: false, data: { ...split, version: 'v2' }, errors: [{ path: '', code: 'version_conflict', message: 'Changed.' }] }]);
    const { wrapper, editor } = mountApp(server);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    const row = wrapper.find('[data-pane="tree"]').element as HTMLElement;
    for (const close of ['escape', 'button', 'backdrop'] as const) {
      row.focus();
      await editor.save();
      await nextTick();
      await nextTick();
      const dialog = wrapper.find('[role="alertdialog"]');
      if (close === 'escape') {
        await dialog.trigger('keydown', { key: 'Escape' });
      } else if (close === 'button') {
        await dialog.find('[data-action="close-dialog"]').trigger('click');
      } else {
        await wrapper.find('[data-fl-conflict]').trigger('mousedown');
      }
      await flushPromises();
      expect(editor.status.conflict, close).toBeNull();
      expect(editor.dirty, close).toBe(true);
      expect(wrapper.find('[role="alertdialog"]').exists(), close).toBe(false);
      expect(document.activeElement, close).toBe(row);
    }
  });

  it('is read-only without canEdit: no save or history buttons, a notice instead (N6)', () => {
    const { wrapper } = mountApp(fakeServer(), { canEdit: false });
    expect(wrapper.find('[data-action="save"]').exists()).toBe(false);
    expect(wrapper.find('[data-action="undo"]').exists()).toBe(false);
    expect(wrapper.find('[role="note"]').text()).toContain('Read-only');
  });

  it('warns before unload only while dirty (Q7)', async () => {
    const server = fakeServer((req) => [200, { ok: true, data: stored(req.body) }]);
    const { editor } = mountApp(server);
    const clean = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(clean);
    expect(clean.defaultPrevented).toBe(false);
    editor.execute(setGroupValue('imageCol', 'visibility', 'hidden'));
    const dirty = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(dirty);
    expect(dirty.defaultPrevented).toBe(true);
    await editor.save();
    const saved = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(saved);
    expect(saved.defaultPrevented).toBe(false);
    const event = { preventDefault: vi.fn(), returnValue: undefined as unknown } as unknown as BeforeUnloadEvent;
    beforeUnloadListener(() => true)(event);
    expect(event.preventDefault).toHaveBeenCalled();
  });
});

describe('«View in context» (docs/specs/PAGE-TEMPLATES.md §4.4)', () => {
  const TEMPLATE = '77777777-7777-4777-8777-777777777777';
  const contexts = [
    { kind: 'template', id: TEMPLATE, slot: 'slot-1', label: 'Home template' },
    { kind: 'entry', id: '1', slot: '11', label: 'Home' },
  ];
  const answer = (list: unknown[]) => fakeServer((req) => [200, { ok: true, data: req.url.includes('/contexts') ? list : [] }]);

  it('lists the templates and pages that use the preset, each opened around it', async () => {
    const { wrapper } = mountApp(answer(contexts));
    await flushPromises();
    await wrapper.find('[data-fl-contexts] [data-action="menu"]').trigger('click');
    await flushPromises();
    const items = wrapper.findAll('[data-fl-contexts] [role="menuitem"]');
    expect(items.map((item) => item.text())).toEqual(['Template: Home template', 'Page: Home']);
    expect(items[0]?.attributes('href')).toBe(`https://cp.test/admin/fields-library/presets/hero/${split.uid}?context=template%3A${TEMPLATE}&slot=slot-1`);
  });

  it('leads back to the preset alone from a page, leaving that page out', async () => {
    const { wrapper } = mountApp(answer(contexts), { context: { value: 'entry:1', kind: 'entry', id: '1', slot: '11', label: 'Home' } });
    await flushPromises();
    await wrapper.find('[data-fl-contexts] [data-action="menu"]').trigger('click');
    await flushPromises();
    const items = wrapper.findAll('[data-fl-contexts] [role="menuitem"]');
    expect(items.map((item) => item.text())).toEqual(['The preset alone', 'Template: Home template']);
    expect(items[0]?.attributes('href')).toBe(`https://cp.test/admin/fields-library/presets/hero/${split.uid}`);
  });

  it('is not offered while no template or page uses the preset', async () => {
    const { wrapper } = mountApp(answer([]));
    await flushPromises();
    expect(wrapper.find('[data-fl-contexts]').exists()).toBe(false);
  });
});

describe('describeTarget', () => {
  it('builds human paths from labels', () => {
    const { boot } = setupStores(split);
    const ctx = { registry, display: boot.display, manifest: boot.manifest, nodes: boot.nodes };
    expect(describeKey('md:hover', registry)).toBe('Tablet · Hover');
    expect(describeKey('groupHover', registry)).toBe('Component hover');
    expect(describeKey('lg:groupHover', registry)).toBe('Desktop · Component hover');
    expect(describeKey('base', registry)).toBe('Mobile');
    expect(describeTarget({ section: 'nodes', nodeId: 'button', field: 'ref' }, ctx)).toBe('Button › Style');
    expect(describeTarget({ section: 'toggles', name: 'image' }, ctx)).toBe('image');
    expect(describeTarget({ section: 'nodes', nodeId: 'imageCol', field: 'style', group: 'visibility' }, ctx)).toBe(`${findNode(manifest('hero'), 'default', 'imageCol')?.label} › Visible on`);
    expect(describeTarget({ section: 'meta', name: 'handle' }, ctx)).toBe('Handle');
    expect(describeTarget({ section: 'request' }, ctx)).toBe('');
  });

  it('names a node\'s style preset while hovered and its HTML tag (P10, P12)', () => {
    const { boot } = setupStores(split);
    const ctx = { registry, display: boot.display, manifest: boot.manifest, nodes: boot.nodes };
    const ids = boot.nodes.map((node) => node.id);
    const title = findNode(manifest('hero'), 'default', 'heading.title')?.label;
    expect(describeTarget(parseMessagePath('settings.nodes.button.stateRefs.lg:itemHover', ids), ctx)).toBe('Button › Style preset while hovered › Desktop · Item hover');
    expect(describeTarget(parseMessagePath('settings.nodes.button.stateRefs', ids), ctx)).toBe('Button › Style preset while hovered');
    expect(describeTarget(parseMessagePath('settings.nodes.heading.title.tag', ids), ctx)).toBe(`${title} › HTML tag`);
  });
});

describe('Structure mode in the shell (docs/specs/STRUCTURE-MODE.md §4.6)', () => {
  const STRUCTURE: EditorPanes = { ...STUB_PANES, structure: { tree: stub('structure-tree'), panel: stub('structure-panel'), actions: stub('structure-actions') } };

  it('offers Look and Structure only for a component Structure mode made', () => {
    expect(mountApp(fakeServer(), {}, STRUCTURE).wrapper.find('[data-action="mode-structure"]').exists()).toBe(false);
    wrapper?.unmount();
    expect(mountApp(fakeServer(), { structure: structureBoot() }, STRUCTURE).wrapper.find('[data-action="mode-structure"]').exists()).toBe(true);
  });

  it('shows Structure mode\'s tree, panel and actions in Structure mode, carrying the selected element over', async () => {
    // An element whose id is also a node of the mounted preset's manifest, as every element of a structure package is.
    const boot = structureBoot();
    const withContent = { ...boot, document: { ...boot.document, root: { ...boot.document.root, children: [...(boot.document.root.children ?? []), { id: 'content', kind: 'box' as const, tag: 'div', label: 'Content', children: [] }] } } };
    const { wrapper: w, editor } = mountApp(fakeServer(), { structure: withContent }, STRUCTURE);
    const structure = useStructureStore();
    editor.select('content');

    await w.find('[data-action="mode-structure"]').trigger('click');

    expect(w.find('[data-action="mode-structure"]').attributes('aria-pressed')).toBe('true');
    expect(w.find('#fl-ed-tree [data-pane="structure-tree"]').exists()).toBe(true);
    expect(w.find('#fl-ed-panel [data-pane="structure-panel"]').exists()).toBe(true);
    expect(w.find('.fl-ed-header [data-pane="structure-actions"]').exists()).toBe(true);
    expect(w.find('.fl-ed-header [data-pane="actions"]').exists()).toBe(false);
    expect(structure.selected).toBe('content');
  });

  it('undoes the structure\'s changes in Structure mode, and keeps Look waiting while they are unapplied', async () => {
    const { wrapper: w, view } = mountApp(fakeServer(), { structure: structureBoot() }, STRUCTURE);
    const structure = useStructureStore();
    await w.find('[data-action="mode-structure"]').trigger('click');
    structure.add('text');
    await nextTick();

    await w.find('[data-action="mode-look"]').trigger('click');
    expect(structure.mode).toBe('structure');
    expect(view.notice).toContain('Apply or discard the structure changes first');

    await w.find('[data-action="undo"]').trigger('click');
    expect(structure.dirty).toBe(false);
    await w.find('[data-action="mode-look"]').trigger('click');
    expect(structure.mode).toBe('look');
    expect(w.find('#fl-ed-tree [data-pane="tree"]').exists()).toBe(true);
  });

  it('warns before leaving with unapplied structure changes', async () => {
    mountApp(fakeServer(), { structure: structureBoot() }, STRUCTURE);
    const structure = useStructureStore();
    structure.setMode('structure');
    structure.add('text');
    const event = new Event('beforeunload', { cancelable: true });

    window.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(true);
  });
});
