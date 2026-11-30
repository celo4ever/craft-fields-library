// @vitest-environment happy-dom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import { mount, type VueWrapper } from '@vue/test-utils';
import { getActivePinia } from 'pinia';
import AdvancedBox from '../../src/panels/AdvancedBox.vue';
import { setExtra } from '../../src/commands';
import { fakeServer, setupStores, undoSteps } from '../store/helpers';
import { shipped } from '../core/support';

let wrapper: VueWrapper | null = null;

/**
 * @pre none.
 * @post Returns the stores and the mounted Advanced box of hero/split's node nodeId, its content and buttons row each
 *       holding a class of the site's own in its Advanced box (no shipped preset holds one since P15).
 */
function mountBox(nodeId = 'content', disabled = false) {
  const preset = shipped('hero', 'split');
  const nodes = preset.settings.nodes;
  const settings = { ...preset.settings, nodes: { ...nodes, content: { ...nodes.content, extra: 'max-lg:text-center' }, buttonsRow: { ...nodes.buttonsRow, extra: 'max-lg:justify-center' } } };
  const stores = setupStores({ ...preset, settings }, fakeServer(), {
    brand: { vars: { '--fl-primary-500': '#4000ff', '--fl-primary-50': '#f5f0ff' }, fonts: [] },
  });
  wrapper = mount(AdvancedBox, { props: { nodeId, disabled }, global: { plugins: [getActivePinia()!] }, attachTo: document.body });
  return { ...stores, wrapper };
}

/**
 * @pre the box is mounted.
 * @post The textarea holds value with the caret at its end, and an input event fired.
 */
async function type(value: string): Promise<void> {
  const area = wrapper!.find('textarea');
  const el = area.element as HTMLTextAreaElement;
  el.focus();
  await area.trigger('focus');
  el.value = value;
  el.setSelectionRange(value.length, value.length);
  await area.trigger('input');
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
});

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  vi.useRealTimers();
});

describe('AdvancedBox (E44, N15)', () => {
  it('shows the node extra and writes typing through setExtra, coalesced into one undo entry', async () => {
    const { editor } = mountBox();
    const area = wrapper!.find('textarea');
    expect((area.element as HTMLTextAreaElement).value).toBe('max-lg:text-center');
    await type('max-lg:text-center u');
    await type('max-lg:text-center un');
    await type('max-lg:text-center underline');
    expect(editor.settings?.nodes.content?.extra).toBe('max-lg:text-center underline');
    expect(undoSteps(editor)).toBe(1);
    expect(editor.undoLabel).toBe('Edit extra classes');
  });

  it('keeps the typed text while focused and shows the stored text on blur', async () => {
    mountBox();
    await type('max-lg:text-center  ');
    const area = wrapper!.find('textarea');
    expect((area.element as HTMLTextAreaElement).value).toBe('max-lg:text-center  ');
    await area.trigger('blur');
    expect((area.element as HTMLTextAreaElement).value).toBe('max-lg:text-center');
  });

  it('follows the store when not focused (undo, another node)', async () => {
    const { editor } = mountBox();
    editor.execute(setExtra('content', 'gap-x-2'));
    await nextTick();
    expect((wrapper!.find('textarea').element as HTMLTextAreaElement).value).toBe('gap-x-2');
    editor.undo();
    await nextTick();
    expect((wrapper!.find('textarea').element as HTMLTextAreaElement).value).toBe('max-lg:text-center');
    await wrapper!.setProps({ nodeId: 'buttonsRow' });
    expect((wrapper!.find('textarea').element as HTMLTextAreaElement).value).toBe('max-lg:justify-center');
  });

  it('flags the tokens a set group covers and removes one on request', async () => {
    const { editor } = mountBox();
    editor.execute(setExtra('content', 'max-lg:text-center flex lg:flex-row items-center'));
    await nextTick();
    const conflicts = wrapper!.find('[data-fl-conflicts]');
    expect(conflicts.exists()).toBe(true);
    const items = conflicts.findAll('li');
    expect(items.map((item) => item.find('code').text())).toEqual(['flex', 'lg:flex-row', 'items-center']);
    expect(items[0]!.text()).toContain('Base');
    expect(items[1]!.text()).toContain('Desktop');
    await items[0]!.find('button').trigger('click');
    expect(editor.settings?.nodes.content?.extra).toBe('max-lg:text-center lg:flex-row items-center');
  });
});

describe('AdvancedBox autocomplete (E46, E47)', () => {
  it('suggests registry classes with the typed prefix and accepts with Enter', async () => {
    const { editor } = mountBox('heading.title');
    await type('md:text-cen');
    const list = wrapper!.find('[role="listbox"]');
    expect(list.isVisible()).toBe(true);
    const options = list.findAll('[role="option"]');
    expect(options.map((option) => option.find('.fl-adv__name').text())).toContain('md:text-center');
    expect(options[0]!.attributes('aria-selected')).toBe('true');
    const area = wrapper!.find('textarea');
    expect(area.attributes('aria-activedescendant')).toBe(options[0]!.attributes('id'));
    const index = options.findIndex((option) => option.find('.fl-adv__name').text() === 'md:text-center');
    for (let i = 0; i < index; i++) {
      await area.trigger('keydown', { key: 'ArrowDown' });
    }
    await area.trigger('keydown', { key: 'Enter' });
    expect(editor.settings?.nodes['heading.title']?.extra).toBe('md:text-center');
    expect(wrapper!.find('[role="listbox"]').isVisible()).toBe(false);
  });

  it('suggests brand tokens inside var( and closes the parenthesis', async () => {
    const { editor } = mountBox('heading.title');
    await type('bg-[var(pri');
    const options = wrapper!.findAll('[role="option"]');
    expect(options.map((option) => option.find('.fl-adv__name').text())).toEqual(['primary-50', 'primary-500']);
    await options[1]!.trigger('mousedown');
    expect(editor.settings?.nodes['heading.title']?.extra).toBe('bg-[var(--fl-primary-500)');
  });

  it('closes with Escape and on blur, and moves with the arrows', async () => {
    mountBox('heading.title');
    await type('text-');
    const area = wrapper!.find('textarea');
    expect(wrapper!.findAll('[role="option"]').length).toBeGreaterThan(1);
    await area.trigger('keydown', { key: 'ArrowDown' });
    expect(wrapper!.findAll('[role="option"]')[1]!.attributes('aria-selected')).toBe('true');
    await area.trigger('keydown', { key: 'ArrowUp' });
    expect(wrapper!.findAll('[role="option"]')[0]!.attributes('aria-selected')).toBe('true');
    await area.trigger('keydown', { key: 'Escape' });
    expect(wrapper!.find('[role="listbox"]').isVisible()).toBe(false);
    await area.trigger('click');
    expect(wrapper!.find('[role="listbox"]').isVisible()).toBe(true);
    await area.trigger('blur');
    expect(wrapper!.find('[role="listbox"]').isVisible()).toBe(false);
  });

  it('is read-only when disabled', async () => {
    const { editor } = mountBox('content', true);
    const area = wrapper!.find('textarea');
    expect(area.attributes('readonly')).toBeDefined();
    await type('flex');
    expect(editor.settings?.nodes.content?.extra).toBe('max-lg:text-center');
    expect(wrapper!.find('[role="listbox"]').isVisible()).toBe(false);
  });
});
