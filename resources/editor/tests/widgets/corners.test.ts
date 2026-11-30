// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import type { VueWrapper } from '@vue/test-utils';
import type { StyleValue } from '../../src/core/types';
import CornerRadius from '../../src/widgets/CornerRadius.vue';
import { cornerGroups, cornerState, cornersUniform, joinCornerEdits, splitCornerEdits } from '../../src/widgets/corners';
import { registry } from '../core/support';
import { mountWidget, setupWidgets } from './helpers';
import { menuName, menuRows, menuTrigger, menuValue, pickMenu } from '../helpers/selectMenu';

// The radius domain (P7): one radius for every corner, or one per corner, as Figma edits it.

const all = ['borderRadius', 'borderRadiusTopLeft', 'borderRadiusTopRight', 'borderRadiusBottomRight', 'borderRadiusBottomLeft'];
const groups = cornerGroups(all, registry);
const base = { bp: 'base', state: null } as const;

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

describe('corners', () => {
  it('maps the radius groups to their slots and skips the others', () => {
    expect(groups).toEqual({ all: 'borderRadius', tl: 'borderRadiusTopLeft', tr: 'borderRadiusTopRight', br: 'borderRadiusBottomRight', bl: 'borderRadiusBottomLeft' });
    expect(cornerGroups(['paddingAll', 'borderRadius'], registry)).toEqual({ all: 'borderRadius' });
  });

  it('reads a corner from its own group, else from the all-corners group', () => {
    const style: Record<string, StyleValue> = { borderRadius: 'lg', borderRadiusTopLeft: 'none' };
    expect(cornerState(groups, 'tl', style, base, registry)).toEqual({ value: 'none', group: 'borderRadiusTopLeft', key: 'base', own: true });
    expect(cornerState(groups, 'br', style, base, registry)).toEqual({ value: 'lg', group: 'borderRadius', key: 'base', own: false });
    expect(cornersUniform(groups, style, base, registry)).toBe(false);
    expect(cornersUniform(groups, { borderRadius: 'lg' }, base, registry)).toBe(true);
  });

  it('splits one value into the corners and joins the corners into one value', () => {
    expect(splitCornerEdits(groups, 'md')).toEqual([
      { group: 'borderRadiusTopLeft', value: 'md' },
      { group: 'borderRadiusTopRight', value: 'md' },
      { group: 'borderRadiusBottomRight', value: 'md' },
      { group: 'borderRadiusBottomLeft', value: 'md' },
      { group: 'borderRadius', value: null },
    ]);
    expect(joinCornerEdits(groups, 'xl')).toEqual([
      { group: 'borderRadius', value: 'xl' },
      { group: 'borderRadiusTopLeft', value: null },
      { group: 'borderRadiusTopRight', value: null },
      { group: 'borderRadiusBottomRight', value: null },
      { group: 'borderRadiusBottomLeft', value: null },
    ]);
  });
});

describe('CornerRadius', () => {
  it('edits one radius, then splits it into the corners and joins them back', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(CornerRadius, env, { props: { groups, nodeStyle: { borderRadius: 'lg' }, scope: base, disabled: false } });
    expect(wrapper.find('.fl-corners__grid').exists()).toBe(false);
    await wrapper.get('[data-action="corners"]').trigger('click');
    expect(wrapper.emitted('change')?.[0]?.[0]).toEqual(splitCornerEdits(groups, 'lg'));
    await wrapper.setProps({ nodeStyle: { borderRadiusTopLeft: 'lg', borderRadiusTopRight: 'lg', borderRadiusBottomRight: 'lg', borderRadiusBottomLeft: 'none' } });
    expect(wrapper.findAll('[data-corner]').map((corner) => corner.attributes('data-corner'))).toEqual(['tl', 'tr', 'br', 'bl']);
    await pickMenu(wrapper.get('[data-corner="bl"]'), 'full');
    expect(wrapper.emitted('change')?.[1]?.[0]).toEqual([{ group: 'borderRadiusBottomLeft', value: 'full' }]);
    await wrapper.get('[data-action="corners"]').trigger('click');
    expect(wrapper.emitted('change')?.[2]?.[0]).toEqual(joinCornerEdits(groups, 'lg'));
  });

  it('shows only one radius for a node without corner groups', () => {
    const env = setupWidgets();
    wrapper = mountWidget(CornerRadius, env, { props: { groups: { all: 'borderRadius' }, nodeStyle: null, scope: base, disabled: false } });
    expect(wrapper.find('[data-action="corners"]').exists()).toBe(false);
    expect(wrapper.find('.fl-corners__joined').exists()).toBe(true);
  });
});
