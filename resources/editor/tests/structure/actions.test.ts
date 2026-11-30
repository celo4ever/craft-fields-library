// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import { setMeta } from '../../src/commands/factories';
import { navigation } from '../../src/presets/navigation';
import StructureActions from '../../src/structure/StructureActions.vue';
import { useStructureStore } from '../../src/structure/store';
import { shipped } from '../core/support';
import { fakeServer, setupStores, type FakeServer } from '../store/helpers';
import { structureBoot } from './support';

// Structure mode's header actions (docs/specs/STRUCTURE-MODE.md §4.5, §4.6): «Unapplied changes», Discard confirmed, Apply
// waiting for a saved preset, and the dialog each answer opens.

let wrapper: VueWrapper | null = null;

/**
 * @pre none.
 * @post Returns the stores and the actions mounted on the document, with one element added to the draft.
 */
function mountActions(server: FakeServer = fakeServer()) {
  const stores = setupStores(shipped('hero', 'split'), server, { structure: structureBoot() });
  const structure = useStructureStore();
  structure.setMode('structure');
  wrapper = mount(StructureActions, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  return { ...stores, structure, wrapper };
}

const apply = (w: VueWrapper) => w.find('[data-action="apply-structure"]');
const dialog = () => document.querySelector('[role="dialog"], [role="alertdialog"]');

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  vi.restoreAllMocks();
});

describe('the structure actions', () => {
  it('apply and discard only with unapplied changes, and say them', async () => {
    const { structure, wrapper: w } = mountActions();
    expect(apply(w).attributes('disabled')).toBeDefined();
    expect(w.find('[data-action="discard-structure"]').attributes('disabled')).toBeDefined();

    structure.add('text');
    await w.vm.$nextTick();

    expect(apply(w).attributes('disabled')).toBeUndefined();
    expect(w.find('[role="status"]').text()).toContain('Unapplied changes');
  });

  it('wait for the preset to be saved, and say so', async () => {
    const { structure, editor, wrapper: w } = mountActions();
    structure.add('text');
    editor.execute(setMeta('name', 'Split 2'));
    await w.vm.$nextTick();

    expect(apply(w).attributes('disabled')).toBeDefined();
    expect(w.find('[role="status"]').text()).toContain('save the preset to apply them');
  });

  it('show what Apply wrote and how to apply its migration, then reload the editor', async () => {
    const server = fakeServer();
    server.queue([200, { ok: true, data: { files: ['structure.json', 'component.php'], migration: 'm261126_000000_fl_component_pricing_cards.php', presets: [], retired: [], apply: true, removed: ['m261125_000000_fl_component_pricing_cards.php'] } }]);
    const reload = vi.spyOn(navigation, 'reload').mockImplementation(() => undefined);
    const { structure, wrapper: w } = mountActions(server);
    structure.add('text');
    await w.vm.$nextTick();

    await apply(w).trigger('click');
    await flushPromises();

    const shown = dialog()!;
    expect(shown.textContent).toContain('Structure applied');
    expect(shown.textContent).toContain('migrations/m261126_000000_fl_component_pricing_cards.php');
    expect(shown.textContent).toContain('Replaced: migrations/m261125_000000_fl_component_pricing_cards.php');
    expect(shown.querySelector('a[href="https://cp.test/admin/utilities/migrations"]')).not.toBeNull();
    // The commands are Craft's, with DDEV's only as the alternative, as the guide and every other message give them.
    expect(shown.querySelector('.fl-st-actions__steps')?.textContent).toContain('php craft db/backup');
    expect(shown.querySelector('.fl-st-actions__steps')?.textContent).toContain('php craft up');
    (shown.querySelector('[data-action="reload"]') as HTMLButtonElement).click();
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('list the places whose content a change would lose', async () => {
    const server = fakeServer();
    const places = [{ elementId: 12, kind: 'entry', title: 'Pricing', cpUrl: 'https://cp.test/admin/entries/pages/12' }, { elementId: 13, kind: 'draft', title: 'Pricing (draft)', cpUrl: null }];
    server.queue([409, { ok: false, errors: [{ path: 'document', code: 'in_use', message: 'Content is stored in what this change removes: hide it in a preset instead.' }], data: { places } }]);
    const { structure, wrapper: w } = mountActions(server);
    structure.select('planName');
    structure.remove();
    await w.vm.$nextTick();

    await apply(w).trigger('click');
    await flushPromises();

    const shown = dialog()!;
    expect(shown.getAttribute('role')).toBe('alertdialog');
    expect(shown.textContent).toContain('hide it in a preset instead');
    expect(shown.querySelector('a[href="https://cp.test/admin/entries/pages/12"]')?.textContent).toBe('Pricing');
    expect(shown.textContent).toContain('Draft');
    expect(structure.dirty).toBe(true);
  });

  it('offer a reload when the structure changed elsewhere, and list any other refusal', async () => {
    const server = fakeServer();
    server.queue(
      [409, { ok: false, errors: [{ path: 'expectedHash', code: 'version_conflict', message: 'The component\'s structure changed since the editor read it: reload the editor.' }] }],
      [400, { ok: false, errors: [{ path: 'templates/default.twig', code: 'invalid_package', message: 'The template does not compile.' }] }],
    );
    const reload = vi.spyOn(navigation, 'reload').mockImplementation(() => undefined);
    const { structure, wrapper: w } = mountActions(server);
    structure.add('text');
    await w.vm.$nextTick();

    await apply(w).trigger('click');
    await flushPromises();
    expect(dialog()!.textContent).toContain('Reloading discards this draft');
    (dialog()!.querySelector('[data-action="reload"]') as HTMLButtonElement).click();
    expect(reload).toHaveBeenCalledTimes(1);

    (document.querySelector('[data-action="close-dialog"]') as HTMLButtonElement).click();
    await flushPromises();
    await apply(w).trigger('click');
    await flushPromises();
    expect(dialog()!.textContent).toContain('The template does not compile.');
    expect(dialog()!.textContent).toContain('templates/default.twig');
  });

  it('discard the draft once confirmed', async () => {
    const { structure, wrapper: w } = mountActions();
    structure.add('text');
    await w.vm.$nextTick();

    await w.find('[data-action="discard-structure"]').trigger('click');
    (dialog()!.querySelector('[data-action="confirm-discard"]') as HTMLButtonElement).click();
    await flushPromises();

    expect(structure.dirty).toBe(false);
    expect(dialog()).toBeNull();
  });
});
