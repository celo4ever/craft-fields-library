// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import PanelPane from '../../src/panels/PanelPane.vue';
import { setStyle } from '../../src/commands';
import { fakeServer, setupStores } from '../store/helpers';
import type { FormPlacement } from '../../src/types/api';
import { shipped } from '../core/support';

// The panel's «Form» section (docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2): an imported component's form placed,
// moved or taken out on the containers that may hold it, through POST api/imports/<component>/form. The Form module's
// Stacked preset stands in for an import: its layout and content are containers, its form node the form.

let wrapper: VueWrapper | null = null;

const PLACES = ['section', 'layout', 'content'];

/**
 * @pre placement is the boot's formPlacement (null: not offered); nodeId is a node of the Stacked preset.
 * @post Returns the stores, the server and the mounted panel with nodeId selected and the «Form» section open.
 */
async function mountWith(placement: FormPlacement | null, nodeId: string, reply?: [number, unknown]) {
  const server = fakeServer();
  if (reply !== undefined) {
    server.queue(reply);
  }
  const stores = setupStores(shipped('form', 'stacked'), server, { formPlacement: placement });
  stores.editor.select(nodeId);
  wrapper = mount(PanelPane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  await nextTick();
  const head = wrapper.find('[data-section="form-placement"] button[aria-expanded="false"]');
  if (head.exists()) {
    await head.trigger('click');
  }
  return { ...stores, server };
}

/**
 * @pre the panel is mounted.
 * @post Returns the actions the section offers.
 */
function actions(): string[] {
  return wrapper!.findAll('[data-fl-form-placement] button[data-action]').map((button) => button.attributes('data-action')!);
}

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('FormPlacementSection', () => {
  it('shows only with formPlacement, on the containers that may hold the form and on the form', async () => {
    await mountWith(null, 'content');
    expect(wrapper!.find('[data-section="form-placement"]').exists()).toBe(false);
    wrapper!.unmount();

    await mountWith({ form: null, places: PLACES, migrationsUrl: '/admin/utilities/migrations' }, 'heading.title');
    expect(wrapper!.find('[data-section="form-placement"]').exists()).toBe(false);
    wrapper!.unmount();

    await mountWith({ form: null, places: PLACES, migrationsUrl: '/admin/utilities/migrations' }, 'content');
    expect(wrapper!.find('[data-fl-form-placement]').text()).toContain('Place a form of your forms plugin in “Content”');
    expect(actions()).toEqual(['form-start', 'form-end']);
  });

  it('places the form, then says to apply the migration in Utilities → Migrations and to reload', async () => {
    const result = { form: { node: 'content', place: 'start' }, migration: 'm261102_120000_fl_import_x.php', files: ['component.php'], removed: [], apply: true };
    const { server } = await mountWith({ form: null, places: PLACES, migrationsUrl: '/admin/utilities/migrations' }, 'content', [200, { ok: true, data: result }]);
    await wrapper!.find('[data-action="form-start"]').trigger('click');
    await flushPromises();

    const request = server.requests.at(-1)!;
    expect(request.method).toBe('POST');
    expect(request.url).toContain('/imports/form/form');
    expect(request.body).toEqual({ node: 'content', place: 'start' });
    const status = wrapper!.find('[data-fl-form-status]');
    expect(status.attributes('role')).toBe('status');
    expect(status.text()).toContain('apply the import\'s migration in Utilities → Migrations');
    expect(status.find('a').attributes('href')).toBe('/admin/utilities/migrations');
    expect(status.find('[data-action="form-reload"]').exists()).toBe(true);
    expect(wrapper!.find('[data-action="form-end"]').attributes('disabled')).toBeDefined();
  });

  it('moves the form from another container or takes it out where it is, and offers only the place it is not at', async () => {
    const at = { form: { node: 'layout', place: 'end' } as const, places: PLACES, migrationsUrl: '/admin/utilities/migrations' };
    await mountWith(at, 'content');
    expect(wrapper!.find('[data-fl-form-placement]').text()).toContain('The form is at the end of “Layout”. Move it here');
    expect(actions()).toEqual(['form-start', 'form-end']);
    wrapper!.unmount();

    await mountWith(at, 'layout');
    expect(wrapper!.find('[data-fl-form-placement]').text()).toContain('The form is at the end of this element.');
    expect(actions()).toEqual(['form-start', 'form-remove']);
    wrapper!.unmount();

    await mountWith(at, 'form');
    expect(wrapper!.find('[data-fl-form-placement]').text()).toContain('The form placed after the import, at the end of “Layout”.');
    expect(actions()).toEqual(['form-remove']);
  });

  it('waits while the preset has unsaved changes, and shows a refusal\'s messages', async () => {
    const { editor } = await mountWith({ form: null, places: PLACES, migrationsUrl: '/admin/utilities/migrations' }, 'content', [409, { ok: false, errors: [{ path: '', code: 'form_plan', message: 'field form: the site has its own' }] }]);
    await wrapper!.find('[data-action="form-end"]').trigger('click');
    await flushPromises();
    expect(wrapper!.find('[data-fl-form-status]').text()).toContain('field form: the site has its own');

    editor.execute(setStyle('content', 'gap', { bp: 'md', state: null }, 'lg'));
    await nextTick();
    expect(wrapper!.find('[data-fl-form-placement]').text()).toContain('Save your changes first');
    expect(wrapper!.find('[data-action="form-start"]').attributes('disabled')).toBeDefined();
  });
});
