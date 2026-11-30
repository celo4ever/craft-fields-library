// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { flushPromises, type VueWrapper } from '@vue/test-utils';
import CommitInput from '../../src/widgets/CommitInput.vue';
import Icon from '../../src/widgets/Icon.vue';
import { DISPLAY_ICON_NAMES, ICONS, isIconName } from '../../src/widgets/icons';
import { AlignButtons, BoxModel, ColorDots, SegmentedWidget, SelectWidget, WIDGET_KINDS, widgetFor } from '../../src/widgets';
import { registry } from '../core/support';
import { baseProps, mountWidget, setupWidgets } from './helpers';

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

describe('widget registry', () => {
  it('has a component for every widget kind the registry display emits', () => {
    const emitted = new Set(Object.values(registry.display?.groups ?? {}).map((g) => g.widget));
    expect(emitted.size).toBeGreaterThan(0);
    for (const kind of emitted) {
      expect(WIDGET_KINDS).toContain(kind);
      expect(widgetFor(kind)).toBeTruthy();
    }
    expect(widgetFor('colorDots')).toBe(ColorDots);
    expect(widgetFor('alignButtons')).toBe(AlignButtons);
    expect(widgetFor('boxModel')).toBe(SegmentedWidget);
    expect(widgetFor('nope')).toBe(SelectWidget);
    expect(BoxModel).toBeTruthy();
  });

  it('renders every display group with its widget without error, in read-only too', () => {
    for (const canEdit of [true, false]) {
      const env = setupWidgets({ canEdit });
      for (const [group, meta] of Object.entries(registry.display?.groups ?? {})) {
        const w = mountWidget(widgetFor(meta.widget), env, { props: baseProps(group) });
        expect(w.find('[data-widget]').exists()).toBe(true);
        const controls = w.findAll('button, select, input');
        expect(controls.length).toBeGreaterThan(0);
        // «Show all» only unfolds the text style list: a view tool that read-only keeps, as V-readonly-ui allows it.
        const edits = controls.filter((c) => c.attributes('data-action') !== 'all-styles');
        expect(edits.every((c) => (c.attributes('disabled') !== undefined) === !canEdit)).toBe(true);
        w.unmount();
      }
    }
    // One mount per display group and mode: it grows with the registry (156 groups since P15).
  }, 20_000);
});

describe('icon set', () => {
  it('draws every icon name the registry display uses', () => {
    const used = new Set<string>();
    for (const values of Object.values(registry.display?.values ?? {})) {
      for (const meta of Object.values(values)) {
        if (meta.icon !== undefined) {
          used.add(meta.icon);
        }
      }
    }
    expect(used.size).toBeGreaterThan(0);
    for (const name of used) {
      expect(isIconName(name), name).toBe(true);
      expect(DISPLAY_ICON_NAMES).toContain(name);
    }
  });

  it('renders inline SVG, decorative unless labelled', () => {
    const env = setupWidgets();
    wrapper = mountWidget(Icon, env, { props: { name: 'align-left' } });
    const svg = wrapper.get('svg');
    expect(svg.attributes('aria-hidden')).toBe('true');
    expect(svg.findAll('path').length).toBe(ICONS['align-left'].shapes.length);
    wrapper.unmount();
    wrapper = mountWidget(Icon, env, { props: { name: 'undo', label: 'Undo' } });
    expect(wrapper.get('svg').attributes('role')).toBe('img');
    expect(wrapper.get('svg').attributes('aria-label')).toBe('Undo');
    wrapper.unmount();
    wrapper = mountWidget(Icon, env, { props: { name: 'nope' } });
    expect(wrapper.find('svg').exists()).toBe(false);
  });
});

describe('CommitInput (Q14)', () => {
  it('keeps a local draft and commits on Enter and on blur, not on each keystroke', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CommitInput, env, { props: { modelValue: 'a', label: 'Name' } });
    const input = wrapper.get('input');
    expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'));
    await input.trigger('focus');
    await input.setValue('ab');
    expect(wrapper.emitted('commit')).toBeUndefined();
    await input.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('commit')).toEqual([['ab']]);
    await input.setValue('abc');
    await input.trigger('blur');
    expect(wrapper.emitted('commit')).toEqual([['ab'], ['abc']]);
  });

  it('does not overwrite the draft or lose focus when the value changes from outside while focused', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CommitInput, env, { props: { modelValue: 'a', label: 'Name' } });
    const input = wrapper.get('input');
    (input.element as HTMLInputElement).focus();
    await input.trigger('focus');
    await input.setValue('typing');
    await wrapper.setProps({ modelValue: 'server' });
    expect((input.element as HTMLInputElement).value).toBe('typing');
    expect(document.activeElement).toBe(input.element);
    await input.trigger('blur');
    await wrapper.setProps({ modelValue: 'later' });
    expect((input.element as HTMLInputElement).value).toBe('later');
  });

  it('commits a valid draft at once when live, holds an invalid one, and Escape restores', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CommitInput, env, { props: { modelValue: '#000000', label: 'Hex', live: true, validate: (v: string) => /^#[0-9a-f]{6}$/i.test(v) } });
    const input = wrapper.get('input');
    await input.trigger('focus');
    await input.setValue('#1');
    expect(wrapper.emitted('commit')).toBeUndefined();
    await input.setValue('#112233');
    expect(wrapper.emitted('commit')).toEqual([['#112233']]);
    await input.setValue('#zz');
    await input.trigger('keydown', { key: 'Enter' });
    expect(input.attributes('aria-invalid')).toBe('true');
    await input.trigger('keydown', { key: 'Escape' });
    expect((input.element as HTMLInputElement).value).toBe('#000000');
    await flushPromises();
  });

  it('is disabled while read-only', () => {
    const env = setupWidgets({ canEdit: false });
    wrapper = mountWidget(CommitInput, env, { props: { modelValue: '', label: 'Name' } });
    expect(wrapper.get('input').attributes('disabled')).toBeDefined();
  });
});
