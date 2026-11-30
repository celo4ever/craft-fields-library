// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import type { VueWrapper } from '@vue/test-utils';
import BoxModel from '../../src/widgets/BoxModel.vue';
import CornerRadius from '../../src/widgets/CornerRadius.vue';
import CustomValueInput from '../../src/widgets/CustomValueInput.vue';
import PillsWidget from '../../src/widgets/PillsWidget.vue';
import SegmentedWidget from '../../src/widgets/SegmentedWidget.vue';
import SelectWidget from '../../src/widgets/SelectWidget.vue';
import SizedWidget from '../../src/widgets/SizedWidget.vue';
import TextSizeList from '../../src/widgets/TextSizeList.vue';
import { cornerGroups } from '../../src/widgets/corners';
import { registry } from '../core/support';
import { baseProps, mountWidget, setupWidgets } from './helpers';
import { menuName, menuRows, menuTrigger, menuValue, pickMenu } from '../helpers/selectMenu';

/**
 * The exact-value input of I3b (docs/figma/I3B-EXACT-VALUES.md): its own behaviour, then its place in every widget
 * that shows a group taking custom values.
 */

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

/**
 * @pre none.
 * @post Returns the props of a CustomValueInput for group with nothing set, overridden by extra.
 */
function inputProps(group: string, extra: Record<string, unknown> = {}) {
  return { group, value: null, inherited: null, label: registry.groups[group]?.label ?? group, disabled: false, ...extra };
}

/**
 * @pre a wrapper holding a CustomValueInput is mounted.
 * @post Returns its number input.
 */
function numberInput(w: VueWrapper) {
  return w.get('input[data-control="custom-value"]');
}

/**
 * @pre a wrapper holding a CustomValueInput is mounted.
 * @post The input holds text, as typed, and has been committed with key (blur when key is null).
 */
async function type(w: VueWrapper, text: string, key: 'Enter' | 'Escape' | null = 'Enter'): Promise<void> {
  const input = numberInput(w);
  await input.trigger('focus');
  await input.setValue(text);
  if (key === null) {
    await input.trigger('blur');
  } else {
    await input.trigger('keydown', { key });
  }
}

describe('CustomValueInput', () => {
  it('renders nothing for a group that takes no custom value', () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('fontWeight') });
    expect(wrapper.find('input').exists()).toBe(false);
  });

  it('shows the scope\'s own custom value as its number and the unit of its kind, named by the group', () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { value: '547px' }) });
    const input = numberInput(wrapper);
    expect((input.element as HTMLInputElement).value).toBe('547');
    expect(input.attributes('type')).toBe('number');
    expect(input.attributes('step')).toBe('1');
    expect(input.attributes('min')).toBe('0');
    expect(wrapper.get('.fl-cv__unit').text()).toBe('px');
    expect(wrapper.get('label').text()).toBe('Width: exact size in px');
    expect(wrapper.get('[data-widget="customValue"]').classes()).toContain('is-set');
  });

  it('offers a ratio without unit and an em spacing that may be negative', () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('lineHeight', { value: '1.1' }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('1.1');
    expect(numberInput(wrapper).attributes('step')).toBe('0.05');
    expect(wrapper.find('.fl-cv__unit').exists()).toBe(false);
    wrapper.unmount();

    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('letterSpacing', { value: '-0.02em' }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('-0.02');
    expect(numberInput(wrapper).attributes('min')).toBeUndefined();
    expect(wrapper.get('.fl-cv__unit').text()).toBe('em');
  });

  it('offers an opacity in percent up to 100 and a duration in ms (review A7), refusing a number above the highest', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('opacity', { value: '72.2%' }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('72.2');
    expect(numberInput(wrapper).attributes('min')).toBe('0');
    expect(numberInput(wrapper).attributes('max')).toBe('100');
    expect(wrapper.get('.fl-cv__unit').text()).toBe('%');
    expect(wrapper.get('label').text()).toBe('Opacity: exact opacity in %');
    await type(wrapper, '150');
    expect(numberInput(wrapper).attributes('aria-invalid')).toBe('true');
    await type(wrapper, '15');
    expect(wrapper.emitted('change')).toEqual([['15%']]);
    wrapper.unmount();

    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('transitionDuration', { value: '400ms' }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('400');
    expect(numberInput(wrapper).attributes('max')).toBeUndefined();
    expect(wrapper.get('.fl-cv__unit').text()).toBe('ms');
    expect(wrapper.get('label').text()).toBe('Duration: exact duration in ms');
  });

  it('stays empty for a value key, and shows an inherited custom value as a dimmed placeholder', () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { value: '100px' }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('');
    expect(numberInput(wrapper).attributes('placeholder')).toBe('Exact');
    wrapper.unmount();

    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { inherited: '320px' }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('');
    expect(numberInput(wrapper).attributes('placeholder')).toBe('320');
    expect(wrapper.get('[data-widget="customValue"]').classes()).toContain('is-inherited');
  });

  it('commits the canonical value on Enter and on blur, never while typing', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth') });
    const input = numberInput(wrapper);
    await input.trigger('focus');
    await input.setValue('547.50');
    expect(wrapper.emitted('change')).toBeUndefined();
    await input.trigger('keydown', { key: 'Enter' });
    expect((input.element as HTMLInputElement).value).toBe('547.5');
    await type(wrapper, '0320', null);
    expect(wrapper.emitted('change')).toEqual([['547.5px'], ['320px']]);
  });

  it('emits nothing for the value already set, and the value key a number names', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { value: '547px' }) });
    await type(wrapper, '547.0');
    await type(wrapper, '100');
    expect(wrapper.emitted('change')).toEqual([['100px']]);
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('');
  });

  it('clears a custom value set at the scope when emptied, and emits nothing when there is none', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('lineHeight', { value: '1.1' }) });
    await type(wrapper, '');
    expect(wrapper.emitted('change')).toEqual([[null]]);
    wrapper.unmount();

    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('lineHeight', { value: 'tight' }) });
    await type(wrapper, '', null);
    expect(wrapper.emitted('change')).toBeUndefined();
  });

  it('marks a number outside the kind invalid, emits nothing, and restores the shown value on blur or Escape', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { value: '547px' }) });
    await type(wrapper, '-4');
    expect(numberInput(wrapper).attributes('aria-invalid')).toBe('true');
    expect(wrapper.get('[data-widget="customValue"]').classes()).toContain('is-invalid');
    await numberInput(wrapper).trigger('blur');
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('547');
    expect(numberInput(wrapper).attributes('aria-invalid')).toBeUndefined();
    await type(wrapper, '12', 'Escape');
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('547');
    expect(wrapper.emitted('change')).toBeUndefined();
  });

  it('follows a new value from the store while not focused, and keeps the draft while focused (Q14)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { value: '547px' }) });
    await wrapper.setProps({ value: '600px' });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('600');
    await numberInput(wrapper).trigger('focus');
    await numberInput(wrapper).setValue('7');
    await wrapper.setProps({ value: '610px' });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('7');
  });

  it('is disabled by its widget and while read-only, and emits nothing then', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CustomValueInput, env, { props: inputProps('imageWidth', { disabled: true }) });
    expect(numberInput(wrapper).attributes('disabled')).toBeDefined();
    await type(wrapper, '12', null);
    expect(wrapper.emitted('change')).toBeUndefined();
    wrapper.unmount();

    wrapper = mountWidget(CustomValueInput, setupWidgets({ canEdit: false }), { props: inputProps('imageWidth') });
    expect(numberInput(wrapper).attributes('disabled')).toBeDefined();
  });
});

describe('the widgets of the groups taking custom values', () => {
  it.each([
    ['sized', SizedWidget, 'imageWidth', '547', '547px'],
    ['sized (min height)', SizedWidget, 'minHeight', '301', '301px'],
    ['pills', PillsWidget, 'maxWidth', '640', '640px'],
    ['segmented', SegmentedWidget, 'lineHeight', '1.15', '1.15'],
    ['segmented (em)', SegmentedWidget, 'letterSpacing', '-0.025', '-0.025em'],
    ['segmented (one radius)', SegmentedWidget, 'borderRadius', '10', '10px'],
    ['segmented (gap, J4b)', SegmentedWidget, 'gap', '412', '412px'],
    ['textSizeList', TextSizeList, 'textSize', '21', '21px'],
    ['select', SelectWidget, 'imageHeight', '480', '480px'],
    ['segmented (opacity, A7)', SegmentedWidget, 'opacity', '72.2', '72.2%'],
    ['pills (duration, A7)', PillsWidget, 'transitionDuration', '400', '400ms'],
    ['pills (blur, A7)', PillsWidget, 'blur', '6', '6px'],
  ] as const)('%s: emits the exact value through change and shows a stored one without the unknown-value note', async (_name, component, group, typed, value) => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group) });
    await type(wrapper, typed);
    expect(wrapper.emitted('change')).toEqual([[value]]);
    wrapper.unmount();

    wrapper = mountWidget(component, env, { props: baseProps(group, { value }) });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe(typed);
    expect(wrapper.text()).not.toContain('is not offered here');
    expect(wrapper.findAll('button[aria-pressed="true"]')).toHaveLength(0);
  });

  it('adds no input to a group that takes none', () => {
    const env = setupWidgets();
    wrapper = mountWidget(SegmentedWidget, env, { props: baseProps('flexDirection') });
    expect(wrapper.find('[data-widget="customValue"]').exists()).toBe(false);
  });

  it('shows a select\'s empty option while a custom value is set', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('imageHeight', { value: '480px' }) });
    expect(menuValue(wrapper.get('[data-select-menu]'))).toBeNull();
    expect((await menuRows(wrapper.get('[data-select-menu]'))).some((row) => row.value === '480px')).toBe(false);
  });

  it('keeps the unknown-value note for a value that is neither a value nor of the kind', () => {
    const env = setupWidgets();
    wrapper = mountWidget(SizedWidget, env, { props: baseProps('imageWidth', { value: '50rem' }) });
    expect(wrapper.text()).toContain('Stored value “50rem” is not offered here.');
  });
});

describe('the corner radius widget', () => {
  const groups = cornerGroups(['borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'], registry);
  const scope = { bp: 'base', state: null };

  it('sets one exact radius for every corner, clearing the corners (one change)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CornerRadius, env, { props: { groups, nodeStyle: null, scope, disabled: false } });
    expect(wrapper.findAll('[data-widget="customValue"]')).toHaveLength(1);
    await type(wrapper, '10');
    expect(wrapper.emitted('change')).toEqual([
      [
        [
          { group: 'borderRadius', value: '10px' },
          { group: 'borderRadiusTopLeft', value: null },
          { group: 'borderRadiusTopRight', value: null },
          { group: 'borderRadiusBottomRight', value: null },
          { group: 'borderRadiusBottomLeft', value: null },
        ],
      ],
    ]);
  });

  it('shows the exact radius set for all corners, and splits it into the corners', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CornerRadius, env, { props: { groups, nodeStyle: { borderRadius: '10px' }, scope, disabled: false } });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('10');
    await wrapper.get('[data-action="corners"]').trigger('click');
    expect(wrapper.emitted('change')?.[0]?.[0]).toEqual([
      { group: 'borderRadiusTopLeft', value: '10px' },
      { group: 'borderRadiusTopRight', value: '10px' },
      { group: 'borderRadiusBottomRight', value: '10px' },
      { group: 'borderRadiusBottomLeft', value: '10px' },
      { group: 'borderRadius', value: null },
    ]);
  });

  it('gives every independent corner its exact input, which sets that corner only', async () => {
    const env = setupWidgets();
    const style = { borderRadiusTopLeft: '4px', borderRadiusBottomRight: 'lg' };
    wrapper = mountWidget(CornerRadius, env, { props: { groups, nodeStyle: style, scope, disabled: false } });
    const inputs = wrapper.findAll('[data-corner] input[data-control="custom-value"]');
    expect(inputs).toHaveLength(4);
    expect(inputs.map((input) => (input.element as HTMLInputElement).value)).toEqual(['4', '', '', '']);
    const bottomLeft = wrapper.get('[data-corner="bl"] input[data-control="custom-value"]');
    await bottomLeft.trigger('focus');
    await bottomLeft.setValue('6');
    await bottomLeft.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('change')).toEqual([[[{ group: 'borderRadiusBottomLeft', value: '6px' }]]]);
  });
});

describe('the box model widget (J4b)', () => {
  const padding = {
    domain: 'padding',
    groups: { all: 'paddingAll', y: 'paddingY', x: 'paddingX', top: 'paddingTop', right: 'paddingRight', bottom: 'paddingBottom', left: 'paddingLeft' },
  } as const;
  const scope = { bp: 'base', state: null };

  it('sets one exact padding for every side in the linked view, and shows a stored one', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(BoxModel, env, { props: { domain: padding, nodeStyle: null, scope, disabled: false } });
    expect(wrapper.findAll('[data-widget="customValue"]')).toHaveLength(1);
    await type(wrapper, '412');
    expect(wrapper.emitted('change')).toEqual([[[{ group: 'paddingAll', value: '412px' }]]]);
    wrapper.unmount();

    wrapper = mountWidget(BoxModel, env, { props: { domain: padding, nodeStyle: { paddingAll: '412px' }, scope, disabled: false } });
    expect((numberInput(wrapper).element as HTMLInputElement).value).toBe('412');
  });

  it('gives every side its exact input, which sets that side only', async () => {
    const env = setupWidgets();
    const style = { paddingTop: '412px', paddingRight: '6', paddingBottom: '4', paddingLeft: '6' };
    wrapper = mountWidget(BoxModel, env, { props: { domain: padding, nodeStyle: style, scope, disabled: false } });
    const inputs = wrapper.findAll('[data-slot] input[data-control="custom-value"]');
    expect(inputs.map((input) => (input.element as HTMLInputElement).value)).toEqual(['412', '', '', '']);
    const bottom = wrapper.get('[data-slot="bottom"] input[data-control="custom-value"]');
    await bottom.trigger('focus');
    await bottom.setValue('100');
    await bottom.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('change')).toEqual([[[{ group: 'paddingBottom', value: '100px' }]]]);
  });

  it('adds no exact input to the margins, which take none', () => {
    const env = setupWidgets();
    const margin = { domain: 'margin', groups: { all: 'marginAll', top: 'marginTop', right: 'marginRight', bottom: 'marginBottom', left: 'marginLeft' } } as const;
    wrapper = mountWidget(BoxModel, env, { props: { domain: margin, nodeStyle: null, scope, disabled: false } });
    expect(wrapper.find('[data-widget="customValue"]').exists()).toBe(false);
  });
});
