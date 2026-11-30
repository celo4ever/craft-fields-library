// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';
import { mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import TreePane from '../../src/tree/TreePane.vue';
import { setGroupValue, setNodeTag } from '../../src/commands';
import { variantNodes } from '../../src/core/manifest';
import { setupStores } from '../store/helpers';
import { manifest, shipped, withHidden, type ShippedPreset } from '../core/support';

let wrapper: VueWrapper | null = null;

/**
 * @pre component/handle names a shipped preset.
 * @post Returns the stores and the mounted tree pane (attached to the document).
 */
function mountTree(component: string, handle: string, canEdit = true) {
  return mountPreset(shipped(component, handle), canEdit);
}

/**
 * @pre preset is a shipped preset, possibly changed.
 * @post The tree of preset is mounted with the stores set up; returns the stores and the wrapper.
 */
function mountPreset(preset: ShippedPreset, canEdit = true) {
  const stores = setupStores(preset, undefined, { canEdit });
  wrapper = mount(TreePane, { global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  return { ...stores, wrapper };
}

/**
 * @pre the tree is mounted.
 * @post Returns the treeitem of node id.
 */
function item(id: string) {
  return wrapper!.find(`[role="treeitem"][data-node-id="${id}"]`);
}

/**
 * @pre the tree is mounted.
 * @post Returns the ids of the drawn treeitems, in order.
 */
function ids(): string[] {
  return wrapper!.findAll('[role="treeitem"]').map((row) => row.attributes('data-node-id') ?? '');
}

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
});

describe('TreePane', () => {
  it('renders the variant nodes as an ARIA tree with levels, tags and value dots (E9, E10, Q33)', () => {
    mountTree('hero', 'split');
    const tree = wrapper!.find('[role="tree"]');
    expect(tree.exists()).toBe(true);
    expect(ids()).toEqual(variantNodes(manifest('hero'), 'default').map((node) => node.id));
    expect(item('section').attributes('aria-level')).toBe('1');
    expect(item('button').attributes('aria-level')).toBe('5');
    expect(item('content').attributes('aria-expanded')).toBe('true');
    expect(item('image').attributes('aria-expanded')).toBe('true');
    expect(item('image.video').attributes('aria-expanded')).toBeUndefined();
    expect(item('heading.title').find('.fl-tree__tag').text()).toBe('h1');
    expect(item('button').find('[data-fl-dot]').exists()).toBe(true);
    expect(item('heading.title').find('[data-fl-dot]').exists()).toBe(true);
    expect(wrapper!.findAll('[role="treeitem"][tabindex="0"]')).toHaveLength(1);
  });

  it('shows the tag a text renders with and dots a node set only by its tag (P12)', async () => {
    const preset = shipped('hero', 'split');
    const { [`heading.subtitle`]: _subtitle, ...nodes } = preset.settings.nodes;
    const { editor } = mountPreset({ ...preset, settings: { ...preset.settings, nodes } });
    expect(item('heading.subtitle').find('[data-fl-dot]').exists()).toBe(false);
    const tag = item('heading.subtitle').find('.fl-tree__tag').text();
    const other = tag === 'p' ? 'h3' : 'p';
    editor.execute(setNodeTag('heading.subtitle', other, tag));
    await nextTick();
    expect(item('heading.subtitle').find('.fl-tree__tag').text()).toBe(other);
    expect(item('heading.subtitle').find('[data-fl-dot]').exists()).toBe(true);
  });

  it('selects on click, marks aria-selected and shows the breadcrumb (E11, E16, E17)', async () => {
    const { editor } = mountTree('hero', 'split');
    expect(wrapper!.find('[data-fl-breadcrumb]').text()).toBe('—');
    await item('button').trigger('click');
    expect(editor.selection).toBe('button');
    expect(item('button').attributes('aria-selected')).toBe('true');
    expect(item('section').attributes('aria-selected')).toBe('false');
    const crumbs = wrapper!.findAll('.fl-tree__crumb-btn');
    expect(crumbs.map((crumb) => crumb.text())).toEqual(['Section', 'Container', 'Text column', 'Buttons row', 'Button']);
    expect(crumbs[4]!.attributes('aria-current')).toBe('location');
    expect(wrapper!.findAll('.fl-tree__crumb-sep')).toHaveLength(4);
    await crumbs[1]!.trigger('click');
    expect(editor.selection).toBe('content');
  });

  it('sends hover to the view store and reflects the frame hover (E12, E71)', async () => {
    const { view } = mountTree('hero', 'split');
    await item('image').trigger('mouseenter');
    expect(view.hoverNodeId).toBe('image');
    await wrapper!.find('[role="tree"]').trigger('mouseleave');
    expect(view.hoverNodeId).toBeNull();
    view.setHover('content');
    await nextTick();
    expect(item('content').classes()).toContain('is-hover');
  });

  it('moves focus with the arrows, collapses and expands, and selects with Enter (E14)', async () => {
    const { editor } = mountTree('hero', 'split');
    const tree = wrapper!.find('[role="tree"]');
    await item('section').trigger('focus');
    await tree.trigger('keydown', { key: 'ArrowDown' });
    await nextTick();
    expect(document.activeElement?.getAttribute('data-node-id')).toBe('bgVideo');
    await item('content').trigger('focus');
    expect(editor.selection).toBeNull();
    await tree.trigger('keydown', { key: 'ArrowLeft' });
    expect(item('content').attributes('aria-expanded')).toBe('false');
    expect(ids()).toEqual(['section', 'bgVideo', 'bgVideo.pause', 'bgVideo.pauseIcon', 'bgVideo.resumeIcon', 'content']);
    await tree.trigger('keydown', { key: 'ArrowRight' });
    expect(item('content').attributes('aria-expanded')).toBe('true');
    await tree.trigger('keydown', { key: 'End' });
    await nextTick();
    expect(document.activeElement?.getAttribute('data-node-id')).toBe('image.animation.playIcon');
    await tree.trigger('keydown', { key: 'Enter' });
    expect(editor.selection).toBe('image.animation.playIcon');
    await tree.trigger('keydown', { key: 'Home' });
    await nextTick();
    expect(document.activeElement?.getAttribute('data-node-id')).toBe('section');
  });

  it('expands collapsed ancestors when the selection comes from elsewhere (E71)', async () => {
    const { editor } = mountTree('hero', 'split');
    await item('titlesCol').find('[data-action="expand"]').trigger('click');
    expect(ids()).not.toContain('button');
    expect(editor.selection).toBeNull();
    editor.select('button');
    await nextTick();
    await nextTick();
    expect(ids()).toContain('button');
    expect(item('button').attributes('aria-selected')).toBe('true');
  });

  it('dims the nodes hidden at the breakpoint but keeps them selectable, with a closed eye on the hidden one (E13, P8)', async () => {
    const { editor } = mountPreset(withHidden(shipped('hero', 'split'), ['heading.description', 'buttonsRow', 'imageCol']));
    expect(ids()).toContain('image');
    expect(item('imageCol').classes()).toContain('is-hidden');
    expect(item('image').classes()).toContain('is-hidden');
    expect(item('image').attributes('title')).toContain('Image column');
    expect(item('imageCol').attributes('title')).toBe('Hidden on mobile.');
    expect(item('imageCol').find('[data-action="visibility"]').classes()).toContain('is-off');
    expect(item('image').find('[data-action="visibility"]').classes()).not.toContain('is-off');
    await item('image').trigger('click');
    expect(editor.selection).toBe('image');
    editor.execute(setGroupValue('imageCol', 'visibility', null));
    await nextTick();
    expect(item('image').classes()).not.toContain('is-hidden');
  });

  it('hides and shows a node at the previewed breakpoint with its eye, without selecting it (P8)', async () => {
    const { editor, view } = mountTree('hero', 'split');
    view.setBreakpoint('md');
    await nextTick();
    await item('imageCol').find('[data-action="visibility"]').trigger('click');
    expect(editor.settings?.nodes.imageCol?.style?.visibility).toEqual({ md: 'hidden', lg: 'visible' });
    expect(editor.selection).not.toBe('imageCol');
    expect(item('imageCol').classes()).toContain('is-hidden');
    view.setBreakpoint('lg');
    await nextTick();
    expect(item('imageCol').classes()).not.toContain('is-hidden');
    view.setBreakpoint('md');
    await nextTick();
    await item('imageCol').find('[data-action="visibility"]').trigger('click');
    expect(editor.settings?.nodes.imageCol?.style).not.toHaveProperty('visibility');
  });

  it('reaches the eye of the focused row with Tab and names its action once, without taking the tree keys (P8)', async () => {
    const { editor } = mountTree('hero', 'split');
    const eye = (id: string) => item(id).find('[data-action="visibility"]');
    expect(eye('section').attributes('tabindex'), 'the tab stop row').toBe('0');
    expect(eye('imageCol').attributes('tabindex')).toBe('-1');
    await item('imageCol').trigger('focus');
    expect(eye('imageCol').attributes('tabindex')).toBe('0');
    expect(eye('section').attributes('tabindex')).toBe('-1');
    expect(eye('imageCol').attributes('aria-pressed'), 'the label says the state').toBeUndefined();
    expect(eye('imageCol').attributes('aria-label')).toBe('Hide Image column on mobile');
    expect(eye('imageCol').attributes('title')).toBe('Hide Image column on mobile');

    const enter = new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true });
    eye('imageCol').element.dispatchEvent(enter);
    expect(enter.defaultPrevented, 'Enter presses the eye').toBe(false);
    expect(editor.selection).toBeNull();
    await eye('imageCol').trigger('click');
    expect(editor.settings?.nodes.imageCol?.style?.visibility).toEqual({ base: 'hidden', sm: 'visible' });
    expect(eye('imageCol').attributes('aria-label')).toBe('Show Image column on mobile');
    expect(editor.selection).toBeNull();
  });

  it('disables the eyes in read-only mode', () => {
    mountTree('hero', 'split', false);
    expect(wrapper!.findAll('[data-action="visibility"]').every((eye) => eye.attributes('disabled') !== undefined)).toBe(true);
  });

  it('filters nav nodes per viewport with the breakpoint, keeping the end CTA (Q8, P2 §10.6)', async () => {
    const { view, editor } = mountTree('nav', 'links-right-dark');
    expect(view.breakpoint).toBe('base');
    expect(ids()).toContain('cta');
    expect(ids()).not.toContain('links');
    expect(item('cta').attributes('aria-level')).toBe('3');
    view.setBreakpoint('lg');
    await nextTick();
    expect(ids()).toContain('links');
    expect(ids()).not.toContain('mobileMenu');
    expect(item('cta').attributes('aria-level')).toBe('5');
    await item('dropdownLink').trigger('click');
    view.setBreakpoint('base');
    await nextTick();
    expect(editor.selection).toBe('container');
  });

  it('collapses the whole tree section from its header (E6)', async () => {
    mountTree('hero', 'split');
    const head = wrapper!.find('[data-action="toggle-tree-section"]');
    expect(head.attributes('aria-expanded')).toBe('true');
    await head.trigger('click');
    expect(head.attributes('aria-expanded')).toBe('false');
    expect(wrapper!.find('#fl-tree-body').isVisible()).toBe(false);
  });

  it('stays navigable while read-only', async () => {
    const { editor } = mountTree('hero', 'split', false);
    await item('image').trigger('click');
    expect(editor.selection).toBe('image');
  });
});
