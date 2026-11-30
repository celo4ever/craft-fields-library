// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { h, ref } from 'vue';
import PropertyLabel from '../../src/widgets/PropertyLabel.vue';
import SegmentedWidget from '../../src/widgets/SegmentedWidget.vue';
import { ROW_CONTEXT, type RowContext } from '../../src/widgets/rowContext';
import { baseProps, mountWidget, setupWidgets } from './helpers';

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
  vi.useRealTimers();
});

/**
 * @pre none.
 * @post Returns a row context with overrides, its reset and select as spies.
 */
function rowOf(overrides: Partial<RowContext> = {}): RowContext {
  return {
    status: 'empty',
    inheritedFrom: null,
    fromStyle: null,
    entries: [],
    allSizes: false,
    copyText: null,
    custom: [],
    disabled: false,
    reset: vi.fn(),
    select: vi.fn(),
    ...overrides,
  };
}

/**
 * @pre none.
 * @post Returns the mounted PropertyLabel of row.
 */
function mountLabel(row: RowContext): VueWrapper {
  return mount(PropertyLabel, { attachTo: document.body, props: { row, label: 'Alignment', labelId: 'label-1' } });
}

describe('the value a text style gives', () => {
  it('shows beside the label the text style and its value, which the row then draws with', () => {
    wrapper = mountLabel(rowOf({ fromStyle: 'Heading 1 · 56px' }));
    expect(wrapper.get('[data-from-style]').text()).toBe('Heading 1 · 56px');
    expect(wrapper.get('[data-from-style]').attributes('title')).toBe('From the text style: Heading 1 · 56px');
    wrapper.unmount();
    wrapper = mountLabel(rowOf());
    expect(wrapper.find('[data-from-style]').exists()).toBe(false);
  });
});

describe('PropertyLabel (P7)', () => {
  it('colours the label by where the value comes from and names it in the title', () => {
    wrapper = mountLabel(rowOf({ status: 'inherited', inheritedFrom: 'Base' }));
    expect(wrapper.attributes('data-status')).toBe('inherited');
    expect(wrapper.get('#label-1').attributes('title')).toBe('Alignment: inherited from Base');
    wrapper.unmount();
    wrapper = mountLabel(rowOf({ status: 'set' }));
    expect(wrapper.attributes('data-status')).toBe('set');
    expect(wrapper.get('#label-1').text()).toBe('Alignment');
  });

  it('resets a value set here, and offers no reset for an inherited one or when disabled', async () => {
    const row = rowOf({ status: 'set' });
    wrapper = mountLabel(row);
    await wrapper.get('[data-action="reset"]').trigger('click');
    expect(row.reset).toHaveBeenCalledTimes(1);
    wrapper.unmount();
    wrapper = mountLabel(rowOf({ status: 'inherited', inheritedFrom: 'Base' }));
    expect(wrapper.find('[data-action="reset"]').exists()).toBe(false);
    wrapper.unmount();
    wrapper = mountLabel(rowOf({ status: 'set', disabled: true }));
    expect(wrapper.find('[data-action="reset"]').exists()).toBe(false);
  });

  it('lists the stored values in a popover, marks the edited one and jumps to a scope', async () => {
    const row = rowOf({
      status: 'set',
      entries: [
        { key: 'base', scope: { bp: 'base', state: null }, scopeLabel: 'Base', valueLabel: 'Start', current: false },
        { key: 'md', scope: { bp: 'md', state: null }, scopeLabel: 'Tablet', valueLabel: 'Center', current: true },
      ],
    });
    wrapper = mountLabel(row);
    const trigger = wrapper.get('[data-action="values"]');
    expect(trigger.attributes('aria-expanded')).toBe('false');
    await trigger.trigger('click');
    await flushPromises();
    expect(trigger.attributes('aria-expanded')).toBe('true');
    const items = wrapper.findAll('[data-key]');
    expect(items.map((item) => item.text())).toEqual(['BaseStart', 'TabletCenter']);
    expect(items[1]?.attributes('aria-current')).toBe('true');
    await items[0]?.trigger('click');
    expect(row.select).toHaveBeenCalledWith({ bp: 'base', state: null });
    expect(trigger.attributes('aria-expanded')).toBe('false');
  });

  it('copies the class from the popover and shows a check for 1.2 s', async () => {
    vi.useFakeTimers();
    const writeText = vi.fn(async () => undefined);
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true });
    wrapper = mountLabel(rowOf({ status: 'set', copyText: 'md:text-center' }));
    await wrapper.get('[data-action="values"]').trigger('click');
    await wrapper.get('[data-action="copy"]').trigger('click');
    await flushPromises();
    expect(writeText).toHaveBeenCalledWith('md:text-center');
    expect(wrapper.get('[data-action="copy"]').text()).toContain('Copied');
    vi.advanceTimersByTime(1300);
    await flushPromises();
    expect(wrapper.get('[data-action="copy"]').text()).toContain('Copy class');
  });

  it('shows the All sizes and Custom notes, and no values button without values or a class', () => {
    wrapper = mountLabel(rowOf({ allSizes: true, custom: ['md:text-justify'] }));
    expect(wrapper.text()).toContain('All sizes');
    expect(wrapper.get('[data-custom]').attributes('title')).toContain('md:text-justify');
    expect(wrapper.find('[data-action="values"]').exists()).toBe(false);
  });

  it('replaces the plain label of a widget inside a row, keeping the label id its controls use', () => {
    const env = setupWidgets();
    const row = ref(rowOf({ status: 'set' }));
    wrapper = mountWidget(
      { render: () => h(SegmentedWidget, baseProps('textAlign', { value: 'center' })) },
      env,
      { global: { provide: { [ROW_CONTEXT as symbol]: row } } },
    );
    const label = wrapper.get('.fl-prop__label');
    expect(wrapper.find('.fl-w__head').exists()).toBe(false);
    expect(wrapper.get('.fl-seg__strip').attributes('aria-labelledby')).toBe(label.attributes('id'));
  });
});
