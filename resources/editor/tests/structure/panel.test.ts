// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import StructurePanel from '../../src/structure/StructurePanel.vue';
import { find } from '../../src/structure/document';
import { useStructureStore } from '../../src/structure/store';
import { shipped } from '../core/support';
import { fakeServer, setupStores } from '../store/helpers';
import { structureBoot } from './support';

// Structure mode's panel (docs/specs/STRUCTURE-MODE.md §4.2, §4.6): the palette adds at the selection, disabled where the
// document refuses a kind; the selected element's name, tag and list preview count change the draft; a name the
// server would refuse is kept for correcting and said so.

let wrapper: VueWrapper | null = null;

/**
 * @pre none.
 * @post Returns the structure store with selected chosen, and the panel mounted on the document.
 */
function mountPanel(selected: string | null = null) {
  setupStores(shipped('hero', 'split'), fakeServer(), { structure: structureBoot() });
  const structure = useStructureStore();
  structure.setMode('structure');
  structure.select(selected);
  wrapper = mount(StructurePanel, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  return { structure, wrapper };
}

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('the structure panel', () => {
  it('adds an element of the kind pressed at the selection, and selects it', async () => {
    const { structure, wrapper: w } = mountPanel('plan');

    await w.find('[data-add="text"]').trigger('click');

    expect(structure.selected).toBe('text');
    expect(find(structure.draft!.root, 'plan')!.element.children?.map((child) => child.id)).toEqual(['planName', 'planButton', 'text']);
    expect(w.find('[data-fl-structure-element] code').text()).toBe('text');
  });

  it('disables a kind the document refuses there: no list inside a list\'s item', () => {
    const { wrapper: w } = mountPanel('planName');

    expect(w.find('[data-add="list"]').attributes('disabled')).toBeDefined();
    expect(w.find('[data-add="title"]').attributes('disabled')).toBeUndefined();
  });

  it('names the selected element; a new one takes its name\'s id', async () => {
    const { structure, wrapper: w } = mountPanel(null);
    structure.add('text');
    await w.vm.$nextTick();
    const input = w.find('[data-fl-structure-name]');

    await input.setValue('Price note');
    await input.trigger('blur');

    expect(structure.selected).toBe('priceNote');
    expect(find(structure.draft!.root, 'priceNote')!.element.label).toBe('Price note');
  });

  it('keeps a name the server would refuse, marks it, and says the rule', async () => {
    const { structure, wrapper: w } = mountPanel('planName');
    const input = w.find('[data-fl-structure-name]');

    await input.setValue('<b>Name</b>');
    await input.trigger('keydown', { key: 'Enter' });

    expect(input.attributes('aria-invalid')).toBe('true');
    expect(w.find('[role="alert"]').text()).toContain('letters, digits, spaces or basic punctuation');
    expect(find(structure.draft!.root, 'planName')!.element.label).toBe('Plan name');

    await input.trigger('keydown', { key: 'Escape' });
    expect((input.element as HTMLInputElement).value).toBe('Plan name');
    expect(input.attributes('aria-invalid')).toBeUndefined();
  });

  it('offers a tag only where the kind takes several, and a list\'s preview count', async () => {
    const { structure, wrapper: w } = mountPanel('planButton');
    expect(w.find('[data-fl-structure-tag]').exists()).toBe(false);

    structure.select('plans');
    await w.vm.$nextTick();
    const items = w.find('[data-fl-structure-items]');
    await items.setValue('5');
    await items.trigger('change');
    expect(find(structure.draft!.root, 'plans')!.element.preview).toBe(5);

    structure.select('headline');
    await w.vm.$nextTick();
    expect(w.find('[data-fl-structure-tag]').exists()).toBe(true);
    expect(structure.retag('h3')).toBe(true);
    expect(find(structure.draft!.root, 'headline')!.element.tag).toBe('h3');
  });

  it('says how to keep a content element\'s content, and asks for a selection without one', () => {
    expect(mountPanel('planName').wrapper.text()).toContain('hide it in a preset instead');
    wrapper?.unmount();
    expect(mountPanel(null).wrapper.text()).toContain('Select an element in the structure tree');
  });
});
