// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import StructureTree from '../../src/structure/StructureTree.vue';
import { useStructureStore } from '../../src/structure/store';
import { shipped } from '../core/support';
import { fakeServer, setupStores } from '../store/helpers';
import { structureBoot } from './support';

// Structure mode's tree (docs/specs/STRUCTURE-MODE.md §4.6): the draft as a WAI-ARIA tree, a toolbar disabled where the
// document refuses each change, the keys that move, indent, outdent, duplicate and remove, and focus following the
// element.

let wrapper: VueWrapper | null = null;

/**
 * @pre none.
 * @post Returns the structure store and the tree mounted on the document, on the list fixture's draft.
 */
function mountTree() {
  setupStores(shipped('hero', 'split'), fakeServer(), { structure: structureBoot() });
  const structure = useStructureStore();
  structure.setMode('structure');
  wrapper = mount(StructureTree, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  return { structure, wrapper };
}

const rowIds = (w: VueWrapper): string[] => w.findAll('[role="treeitem"]').map((row) => row.attributes('data-element-id') ?? '');
const tool = (w: VueWrapper, key: string) => w.find(`[data-action="${key}"]`);
const row = (w: VueWrapper, id: string) => w.find(`[data-element-id="${id}"]`);

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('the structure tree', () => {
  it('lists the draft in document order, a list\'s item under it, with levels and the tags they render', () => {
    const { wrapper: w } = mountTree();

    expect(rowIds(w)).toEqual(['root', 'headline', 'plans', 'plan', 'planName', 'planButton']);
    expect(row(w, 'plan').attributes('aria-level')).toBe('3');
    expect(row(w, 'plans').attributes('aria-expanded')).toBe('true');
    expect(row(w, 'planName').attributes('aria-expanded')).toBeUndefined();
    expect(row(w, 'headline').find('.fl-st-tree__tag').text()).toBe('h2');
    expect(row(w, 'planButton').find('.fl-st-tree__tag').text()).toBe('button');
  });

  it('selects a row on click, and disables each tool the document refuses there', async () => {
    const { structure, wrapper: w } = mountTree();
    expect(tool(w, 'remove').attributes('disabled')).toBeDefined();

    await row(w, 'headline').trigger('click');

    expect(structure.selected).toBe('headline');
    expect(row(w, 'headline').attributes('aria-selected')).toBe('true');
    expect(tool(w, 'move-up').attributes('disabled')).toBeDefined();
    expect(tool(w, 'move-down').attributes('disabled')).toBeUndefined();
    expect(tool(w, 'indent').attributes('disabled')).toBeDefined();
    expect(tool(w, 'outdent').attributes('disabled')).toBeDefined();
    expect(tool(w, 'duplicate').attributes('disabled')).toBeUndefined();
    expect(tool(w, 'remove').attributes('disabled')).toBeUndefined();

    await row(w, 'plan').trigger('click');
    expect(tool(w, 'remove').attributes('disabled')).toBeDefined();
    expect(tool(w, 'duplicate').attributes('disabled')).toBeDefined();
  });

  it('runs a tool on the selected element', async () => {
    const { structure, wrapper: w } = mountTree();
    await row(w, 'planButton').trigger('click');

    await tool(w, 'outdent').trigger('click');

    expect(rowIds(w)).toEqual(['root', 'headline', 'plans', 'plan', 'planName', 'planButton']);
    expect(structure.draft?.root.children?.map((child) => child.id)).toEqual(['headline', 'plans', 'planButton']);
  });

  it('moves with Alt and an arrow, keeping focus on the moved element', async () => {
    const { structure, wrapper: w } = mountTree();
    await row(w, 'headline').trigger('click');
    (row(w, 'headline').element as HTMLElement).focus();

    await row(w, 'headline').trigger('keydown', { key: 'ArrowDown', altKey: true });
    await nextTick();

    expect(structure.draft?.root.children?.map((child) => child.id)).toEqual(['plans', 'headline']);
    expect(document.activeElement?.getAttribute('data-element-id')).toBe('headline');
  });

  it('moves the row that has focus, reached by the arrows alone, without a click', async () => {
    const { structure, wrapper: w } = mountTree();
    (row(w, 'root').element as HTMLElement).focus();
    await row(w, 'root').trigger('focus');
    await row(w, 'root').trigger('keydown', { key: 'ArrowDown' });
    await nextTick();

    await row(w, 'headline').trigger('keydown', { key: 'ArrowDown', altKey: true });
    await nextTick();

    expect(structure.selected).toBe('headline');
    expect(structure.draft?.root.children?.map((child) => child.id)).toEqual(['plans', 'headline']);
    expect(document.activeElement?.getAttribute('data-element-id')).toBe('headline');
  });

  it('duplicates with Ctrl or ⌘ and D, and removes with Delete, selecting the next element', async () => {
    const { structure, wrapper: w } = mountTree();
    await row(w, 'headline').trigger('click');

    await row(w, 'headline').trigger('keydown', { key: 'd', ctrlKey: true });
    await nextTick();
    expect(structure.selected).toBe('headline2');
    expect(document.activeElement?.getAttribute('data-element-id')).toBe('headline2');

    await row(w, 'headline2').trigger('keydown', { key: 'Delete' });
    await nextTick();
    expect(structure.selected).toBe('plans');
    expect(rowIds(w)).not.toContain('headline2');
  });

  it('moves focus with the tree pattern\'s keys and collapses a box', async () => {
    const { wrapper: w } = mountTree();
    (row(w, 'root').element as HTMLElement).focus();
    await row(w, 'root').trigger('focus');

    await row(w, 'root').trigger('keydown', { key: 'ArrowDown' });
    await nextTick();
    expect(document.activeElement?.getAttribute('data-element-id')).toBe('headline');

    await row(w, 'headline').trigger('keydown', { key: 'ArrowDown' });
    await nextTick();
    await row(w, 'plans').trigger('keydown', { key: 'ArrowLeft' });
    expect(rowIds(w)).toEqual(['root', 'headline', 'plans']);
  });
});
