// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import EditorApp from '../../src/pages/editor/EditorApp.vue';
import { resolvePanes } from '../../src/pages/editor/panes';
import EditorPresetDetails from '../../src/presets/EditorPresetDetails.vue';
import ReadOnlyNotice from '../../src/presets/ReadOnlyNotice.vue';
import ReviewButton from '../../src/presets/ReviewButton.vue';
import { fakeServer, setupStores, type FakeServer } from '../store/helpers';
import { shipped } from '../core/support';
import type { Bootstrap } from '../../src/types/api';

// The editor header slots (P4-CONTRACTS §7.3, §7.4; EI E3, E60, E112, N6, N7, N12): the read-only notice,
// and the preset actions (details and review) in the `actions` slot.

const split = shipped('hero', 'split');
let wrapper: VueWrapper | null = null;

/**
 * @pre component is a slot component of D.
 * @post Returns the stores and the component mounted with them (attached to the document).
 */
function mountSlot(component: unknown, server: FakeServer = fakeServer(), overrides: Partial<Bootstrap> = {}) {
  const stores = setupStores(split, server, overrides);
  wrapper = mount(component as never, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  return { ...stores, wrapper };
}

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('ReadOnlyNotice', () => {
  it('renders nothing while the preset can be edited', () => {
    const { wrapper } = mountSlot(ReadOnlyNotice);
    expect(wrapper.find('[role="note"]').exists()).toBe(false);
    expect(wrapper.html()).not.toContain('Read-only');
  });

  it('shows Craft’s read-only wording when canEdit is false (N6)', () => {
    const { wrapper } = mountSlot(ReadOnlyNotice, fakeServer(), { canEdit: false });
    const note = wrapper.find('[role="note"]');
    expect(note.exists()).toBe(true);
    expect(note.text()).toContain('Read-only');
    expect(note.text()).toContain('aren’t permitted in this environment');
  });

  it('is wired into the editor header: absent with Save when editable, present without Save when read-only', () => {
    expect(resolvePanes().notice).toBe(ReadOnlyNotice);
    expect(resolvePanes().actions).toBe(ReviewButton);

    const editable = mountSlot(EditorApp);
    expect(editable.wrapper.find('[data-fl-readonly]').exists()).toBe(false);
    expect(editable.wrapper.find('[data-action="save"]').exists()).toBe(true);
    editable.wrapper.unmount();

    const readOnly = mountSlot(EditorApp, fakeServer(), { canEdit: false });
    expect(readOnly.wrapper.find('[data-fl-readonly]').exists()).toBe(true);
    expect(readOnly.wrapper.find('[data-action="save"]').exists()).toBe(false);
  });
});

describe('ReviewButton (actions slot)', () => {
  it('makes no request until the review popover opens, then loads the preset’s review', async () => {
    const server = fakeServer(() => [200, { ok: true, data: [{ presetUid: split.uid, status: 'open', note: 'Fix the gap', userId: 1, userName: 'Admin', dateCreated: null, dateUpdated: '2026-10-15T10:00:00+00:00' }] }]);
    const { wrapper } = mountSlot(ReviewButton, server);
    await flushPromises();
    expect(server.requests).toHaveLength(0);

    const trigger = wrapper.find('[data-fl-review-button] > button');
    expect(trigger.attributes('aria-expanded')).toBe('false');
    await trigger.trigger('click');
    await flushPromises();
    expect(server.requests.map((r) => [r.method, new URL(r.url).pathname])).toEqual([['GET', '/admin/fields-library/api/reviews']]);
    expect(trigger.attributes('aria-expanded')).toBe('true');
    expect(wrapper.find('[data-fl-review-form]').text()).toContain('Marked for review by Admin');
    expect((wrapper.find('textarea[data-field="note"]').element as HTMLTextAreaElement).value).toBe('Fix the gap');
    expect(wrapper.find('[data-action="resolve-review"]').exists()).toBe(true);
  });

  it('uses the bootstrap’s review when the server sends one, without a request', async () => {
    const server = fakeServer();
    const { wrapper } = mountSlot(ReviewButton, server, { review: { presetUid: split.uid, status: 'resolved', note: null, userId: null, dateCreated: null, dateUpdated: null } } as Partial<Bootstrap>);
    await wrapper.find('[data-fl-review-button] > button').trigger('click');
    await flushPromises();
    expect(server.requests).toHaveLength(0);
    expect(wrapper.find('[data-fl-review-form]').text()).toContain('Review resolved');
  });

  it('marks the preset for review with a note, and works while read-only (DB-only, §7.4)', async () => {
    const server = fakeServer((req) =>
      req.method === 'GET'
        ? [200, { ok: true, data: [] }]
        : [200, { ok: true, data: { presetUid: split.uid, status: 'open', note: req.body?.note ?? null, userId: 1, userName: 'Admin', dateCreated: null, dateUpdated: null } }],
    );
    const { wrapper } = mountSlot(ReviewButton, server, { canEdit: false });
    await wrapper.find('[data-fl-review-button] > button').trigger('click');
    await flushPromises();
    await wrapper.find('textarea[data-field="note"]').setValue('  CTA colour  ');
    await wrapper.find('[data-action="open-review"]').trigger('click');
    await flushPromises();

    const post = server.requests.at(-1);
    expect(post?.method).toBe('POST');
    expect(new URL(post!.url).pathname).toBe(`/admin/fields-library/api/presets/${split.uid}/review`);
    expect(post?.body).toEqual({ status: 'open', note: 'CTA colour' });
    expect(wrapper.find('[role="status"]').text()).toContain('Marked for review.');
    expect(wrapper.find('.fl-pl-actions__dot').exists()).toBe(true);
  });

  it('shows the API errors in the form', async () => {
    const server = fakeServer((req) => (req.method === 'GET' ? [200, { ok: true, data: [] }] : [400, { ok: false, errors: [{ path: 'status', code: 'invalid_value', message: 'Bad status.' }] }]));
    const { wrapper } = mountSlot(ReviewButton, server);
    await wrapper.find('[data-fl-review-button] > button').trigger('click');
    await flushPromises();
    await wrapper.find('[data-action="open-review"]').trigger('click');
    await flushPromises();
    expect(wrapper.find('[data-fl-review-form] [role="alert"]').text()).toContain('Bad status.');
  });

  it('focuses the panel itself when it holds nothing enabled, so Escape closes it wherever a click left focus', async () => {
    const { wrapper } = mountSlot(ReviewButton, fakeServer(), { canEdit: false });
    const details = wrapper.findAll('.fl-pl-popover')[0]!;
    const trigger = details.find('button');
    await trigger.trigger('click');
    await flushPromises();
    const panel = details.find('[role="group"]');

    expect(document.activeElement).toBe(panel.element);
    await panel.trigger('keydown', { key: 'Escape' });
    expect(trigger.attributes('aria-expanded')).toBe('false');
  });

  it('closes the popover on Escape and returns focus to its trigger', async () => {
    const { wrapper } = mountSlot(ReviewButton);
    const trigger = wrapper.find('[data-fl-review-button] > button');
    await trigger.trigger('click');
    await flushPromises();
    await wrapper.find('[data-fl-review-button]').trigger('keydown', { key: 'Escape' });
    expect(trigger.attributes('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe(trigger.element);
  });
});

describe('EditorPresetDetails (E3, E60, N12)', () => {
  it('commits a valid name and handle through setMeta, so they are undoable and make the preset dirty', async () => {
    const { wrapper, editor } = mountSlot(EditorPresetDetails);
    await wrapper.find('input[data-field="name"]').setValue('Split hero');
    expect(editor.meta?.name).toBe('Split hero');
    expect(editor.dirty).toBe(true);
    await wrapper.find('input[data-field="handle"]').setValue('split-hero');
    expect(editor.meta?.handle).toBe('split-hero');
    editor.undo();
    expect(editor.meta?.handle).toBe('split');
  });

  it('shows the handle problem and keeps the stored handle for a non-kebab or taken handle', async () => {
    const { wrapper, editor } = mountSlot(EditorPresetDetails);
    const handle = wrapper.find('input[data-field="handle"]');
    await handle.setValue('Split Hero');
    expect(handle.attributes('aria-invalid')).toBe('true');
    expect(wrapper.text()).toContain('Use lower-case letters, digits and hyphens');
    expect(editor.meta?.handle).toBe('split');
    await handle.setValue('centered');
    expect(wrapper.text()).toContain('already uses this handle');
    expect(editor.meta?.handle).toBe('split');
  });

  it('puts the stored handle back on blur while the typed one is refused', async () => {
    const { wrapper, editor } = mountSlot(EditorPresetDetails);
    const handle = wrapper.find('input[data-field="handle"]');
    await handle.setValue('split-h');
    expect(editor.meta?.handle).toBe('split-h');
    await handle.setValue('split-H');
    expect(editor.meta?.handle).toBe('split-h');
    await handle.trigger('blur');
    expect((handle.element as HTMLInputElement).value).toBe('split-h');
    expect(handle.attributes('aria-invalid')).toBe('false');
  });

  it('keeps a blank name out of the store and restores it on blur', async () => {
    const { wrapper, editor } = mountSlot(EditorPresetDetails);
    const name = wrapper.find('input[data-field="name"]');
    await name.setValue('   ');
    expect(wrapper.text()).toContain('Enter a name.');
    expect(editor.meta?.name).toBe('Split');
    await name.trigger('blur');
    expect((name.element as HTMLInputElement).value).toBe('Split');
  });

  it('sets the component default (E60) and shows the variant and source read-only', async () => {
    const { wrapper, editor } = mountSlot(EditorPresetDetails);
    await wrapper.find('input[data-field="isDefault"]').setValue(true);
    expect(editor.meta?.isDefault).toBe(true);
    expect(wrapper.find('.fl-pl-meta__facts').text()).toContain('default');
  });

  it('offers no Default on a layer variant\'s preset, which the server refuses as a default (popups)', () => {
    const stores = setupStores(shipped('section', 'popup-centered'));
    wrapper = mount(EditorPresetDetails, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
    expect(stores.editor.variant).toBe('popup');
    expect(wrapper.find('input[data-field="isDefault"]').exists()).toBe(false);
    expect(wrapper.find('input[data-field="handle"]').exists()).toBe(true);
  });

  it('disables every input while read-only', () => {
    const { wrapper } = mountSlot(EditorPresetDetails, fakeServer(), { canEdit: false });
    for (const field of ['name', 'handle', 'isDefault']) {
      expect(wrapper.find(`input[data-field="${field}"]`).attributes('disabled')).toBeDefined();
    }
  });
});
