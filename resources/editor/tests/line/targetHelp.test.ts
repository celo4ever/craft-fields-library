// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import TargetHelp from '../../src/line/TargetHelp.vue';
import ProblemItem from '../../src/line/ProblemItem.vue';
import AddProblemForm from '../../src/line/AddProblemForm.vue';
import { ITEM } from './support';
import { menuRows } from '../helpers/selectMenu';

// The help of «Fixed in» (docs/figma/ASSEMBLY-LINE.md §2): what each place means, beside every «Fixed in» choice.

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

describe('the help of «Fixed in»', () => {
  it('opens what each place means and who fixes there, and closes with Escape, giving the focus back', async () => {
    wrapper = mount(TargetHelp, { attachTo: document.body });
    const button = wrapper.get('[data-action="target-help"]');

    expect(button.attributes('aria-label')).toBe('What «Fixed in» means');
    expect(button.attributes('aria-expanded')).toBe('false');
    expect(wrapper.find('[data-fl-target-help-panel]').exists()).toBe(false);

    await button.trigger('click');
    const panel = wrapper.get('[data-fl-target-help-panel]');
    expect(button.attributes('aria-expanded')).toBe('true');
    expect(button.attributes('aria-controls')).toBe(panel.attributes('id'));
    expect(panel.findAll('[data-target]').map((row) => row.attributes('data-target'))).toEqual(['figma', 'preset', 'importer']);
    expect(panel.get('[data-target="figma"]').text()).toContain('«Send to Figma» posts it as a comment on the component.');
    expect(panel.get('[data-target="preset"]').text()).toContain('You fix it in the preset’s editor');
    expect(panel.get('[data-target="importer"]').text()).toContain('«Copy report» gives it the problems.');

    await panel.trigger('keydown', { key: 'Escape' });
    await flushPromises();
    expect(wrapper.find('[data-fl-target-help-panel]').exists()).toBe(false);
    expect(document.activeElement).toBe(button.element);
  });

  it('closes on a press outside it, and stays open on one inside', async () => {
    wrapper = mount(TargetHelp, { attachTo: document.body });
    await wrapper.get('[data-action="target-help"]').trigger('click');

    wrapper.get('[data-fl-target-help-panel]').element.dispatchEvent(new Event('pointerdown', { bubbles: true }));
    await flushPromises();
    expect(wrapper.find('[data-fl-target-help-panel]').exists()).toBe(true);
    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
    await flushPromises();
    expect(wrapper.find('[data-fl-target-help-panel]').exists()).toBe(false);
  });

  it('is beside the «Fixed in» of a problem to fix and of a new problem', () => {
    const open = ITEM.problems.find((problem) => problem.status === 'open')!;
    const item = mount(ProblemItem, { props: { problem: open } });
    const form = mount(AddProblemForm, { props: { nodes: [], breakpoints: ['base', 'md', 'lg'] } });

    expect(item.find('.fl-ln-problem__actions [data-fl-target-help]').exists()).toBe(true);
    expect(form.find('.fl-ln-add__label [data-fl-target-help]').exists()).toBe(true);
    item.unmount();
    form.unmount();
  });

  it('offers and explains only the targets the site offers; a problem keeps its own target among the choices', async () => {
    const offered = ['figma', 'preset'] as const;
    const preset = { ...ITEM.problems.find((problem) => problem.status === 'open')!, target: 'preset' as const };
    const importer = { ...preset, target: 'importer' as const };
    const options = async (w: VueWrapper): Promise<string[]> => (await menuRows(w.find('[data-field="target"]'))).map((row) => row.value ?? '');
    const onPreset = mount(ProblemItem, { props: { problem: preset, targets: offered } });
    const onImporter = mount(ProblemItem, { props: { problem: importer, targets: offered } });
    const form = mount(AddProblemForm, { props: { nodes: [], breakpoints: ['base'], targets: offered } });
    wrapper = mount(TargetHelp, { props: { targets: offered }, attachTo: document.body });
    await wrapper.get('[data-action="target-help"]').trigger('click');

    expect(await options(onPreset)).toEqual(['figma', 'preset']);
    expect(await options(onImporter)).toEqual(['figma', 'preset', 'importer']);
    expect(await options(form)).toEqual(['figma', 'preset']);
    expect(wrapper.findAll('[data-fl-target-help-panel] [data-target]').map((row) => row.attributes('data-target'))).toEqual(['figma', 'preset']);
    onPreset.unmount();
    onImporter.unmount();
    form.unmount();
  });
});
