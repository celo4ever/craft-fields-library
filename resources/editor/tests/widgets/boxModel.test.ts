// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import type { VueWrapper } from '@vue/test-utils';
import type { StyleValue } from '../../src/core/types';
import BoxModel from '../../src/widgets/BoxModel.vue';
import {
  type BoxDomain,
  boxModelDomains,
  boxState,
  boxSummary,
  canLink,
  collapseEdits,
  explodeEdits,
  isBoxModelGroup,
  sideEdits,
  slotState,
} from '../../src/widgets/boxModel';
import { registry } from '../core/support';
import { mountWidget, setupWidgets } from './helpers';
import { menuName, menuRows, menuTrigger, menuValue, pickMenu } from '../helpers/selectMenu';

const PADDING: BoxDomain = {
  domain: 'padding',
  groups: { all: 'paddingAll', y: 'paddingY', x: 'paddingX', top: 'paddingTop', right: 'paddingRight', bottom: 'paddingBottom', left: 'paddingLeft' },
};
const base = { bp: 'base', state: null };
const md = { bp: 'md', state: null };

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

describe('boxModelDomains', () => {
  it('groups allowed box-model groups by registry domain, keeping partial domains', () => {
    const domains = boxModelDomains(['textColor', 'paddingX', 'paddingY', 'marginBottom'], registry);
    expect(domains).toEqual([
      { domain: 'padding', groups: { x: 'paddingX', y: 'paddingY' } },
      { domain: 'margin', groups: { bottom: 'marginBottom' } },
    ]);
    expect(isBoxModelGroup('paddingTop', registry)).toBe(true);
    expect(isBoxModelGroup('gap', registry)).toBe(false);
    expect(canLink(PADDING)).toBe(true);
    expect(canLink(domains[0] as BoxDomain)).toBe(false);
  });
});

describe('box state (CSS precedence)', () => {
  it('reads a side from the side, then the axis, then all sides, nearest breakpoint first', () => {
    const style: Record<string, StyleValue> = { paddingAll: 'md', paddingY: { md: 'lg' }, paddingTop: 'xs' };
    expect(slotState(PADDING, 'top', style, base, registry)).toEqual({ value: 'xs', group: 'paddingTop', key: 'base', own: true });
    expect(slotState(PADDING, 'top', style, md, registry)).toEqual({ value: 'lg', group: 'paddingY', key: 'md', own: false });
    expect(slotState(PADDING, 'left', style, md, registry)).toEqual({ value: 'md', group: 'paddingAll', key: 'base', own: false });
  });

  it('is uniform when every side comes from all sides, and summarises per breakpoint', () => {
    const uniform = boxState(PADDING, { paddingAll: { base: 'md', lg: 'xl' } }, md, registry);
    expect(uniform.uniform).toBe(true);
    expect(boxSummary(PADDING, uniform)).toBe('md');
    const mixed = boxState(PADDING, { paddingAll: 'md', paddingTop: { md: 'xs' } }, md, registry);
    expect(mixed.uniform).toBe(false);
    expect(boxSummary(PADDING, mixed)).toBe('xs/md/md/md');
    expect(boxState(PADDING, {}, base, registry).hasValue).toBe(false);
  });
});

describe('box edits', () => {
  it('explodes the all-sides value to the four sides (unlink)', () => {
    const state = boxState(PADDING, { paddingAll: 'md' }, base, registry);
    expect(explodeEdits(PADDING, state)).toEqual([
      { group: 'paddingAll', value: null },
      { group: 'paddingTop', value: 'md' },
      { group: 'paddingRight', value: 'md' },
      { group: 'paddingBottom', value: 'md' },
      { group: 'paddingLeft', value: 'md' },
    ]);
    const inherited = boxState(PADDING, { paddingAll: 'md' }, md, registry);
    expect(explodeEdits(PADDING, inherited)[0]).toEqual({ group: 'paddingTop', value: 'md' });
  });

  it('collapses to the first side value, clearing own sides and axes (link)', () => {
    const style: Record<string, StyleValue> = { paddingRight: 'lg', paddingBottom: 'sm', paddingY: 'xs' };
    const state = boxState(PADDING, style, base, registry);
    expect(collapseEdits(PADDING, state, style, base)).toEqual([
      { group: 'paddingRight', value: null },
      { group: 'paddingBottom', value: null },
      { group: 'paddingY', value: null },
      { group: 'paddingAll', value: 'xs' },
    ]);
  });

  it('gives the opposite side its own value before dropping a shared axis value (v1)', () => {
    const style: Record<string, StyleValue> = { paddingY: 'md' };
    expect(sideEdits(PADDING, 'top', 'lg', style, base)).toEqual([
      { group: 'paddingBottom', value: 'md' },
      { group: 'paddingY', value: null },
      { group: 'paddingTop', value: 'lg' },
    ]);
    expect(sideEdits(PADDING, 'top', null, { paddingTop: 'lg' }, base)).toEqual([{ group: 'paddingTop', value: null }]);
    expect(sideEdits(PADDING, 'top', null, {}, base)).toEqual([]);
  });
});

describe('BoxModel component (E35)', () => {
  it('shows the linked view and emits the all-sides value; the own value toggles off', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(BoxModel, env, { props: { domain: PADDING, nodeStyle: { paddingAll: 'md' }, scope: base, disabled: false } });
    expect(wrapper.get('[data-widget="boxModel"]').classes()).toContain('is-linked');
    expect(wrapper.get('[role="group"]').attributes('aria-labelledby')).toBeTruthy();
    expect(wrapper.get('button[data-value="md"]').attributes('aria-pressed')).toBe('true');
    await wrapper.get('button[data-value="lg"]').trigger('click');
    await wrapper.get('button[data-value="md"]').trigger('click');
    await pickMenu(wrapper.get('[data-select-menu]'), '4');
    expect(wrapper.emitted('change')).toEqual([[[{ group: 'paddingAll', value: 'lg' }]], [[{ group: 'paddingAll', value: null }]], [[{ group: 'paddingAll', value: '4' }]]]);
  });

  it('unlinks with the link button and shows four side selects when sides differ', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(BoxModel, env, { props: { domain: PADDING, nodeStyle: { paddingAll: 'md' }, scope: base, disabled: false } });
    expect(wrapper.get('button[data-action="link"]').attributes('aria-pressed')).toBe('true');
    await wrapper.get('button[data-action="link"]').trigger('click');
    expect(wrapper.emitted('change')?.[0]?.[0]).toHaveLength(5);
    await wrapper.setProps({ nodeStyle: { paddingTop: 'md', paddingRight: 'lg', paddingBottom: 'md', paddingLeft: 'lg' } });
    expect(wrapper.get('[data-widget="boxModel"]').classes()).not.toContain('is-linked');
    expect(wrapper.get('button[data-action="link"]').attributes('aria-pressed')).toBe('false');
    expect(wrapper.get('button[data-action="link"]').attributes('aria-label')).toBe('Same value on all sides');
    const top = wrapper.get('[data-slot="top"]');
    expect(menuName(top)[0]).toBe('Top padding');
    expect(menuValue(top)).toBe('md');
    await pickMenu(top, 'xl');
    expect(wrapper.emitted('change')?.[1]).toEqual([[{ group: 'paddingTop', value: 'xl' }]]);
  });

  it('switches an empty domain to the unlinked view without emitting', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(BoxModel, env, { props: { domain: PADDING, nodeStyle: null, scope: base, disabled: false } });
    await wrapper.get('button[data-action="link"]').trigger('click');
    expect(wrapper.findAll('[data-slot]')).toHaveLength(4);
    expect(wrapper.emitted('change')).toBeUndefined();
  });

  it('shows inherited values dimmed, with "inherited from <bp>" and chips for other breakpoints', () => {
    const env = setupWidgets();
    wrapper = mountWidget(BoxModel, env, { props: { domain: PADDING, nodeStyle: { paddingAll: { base: 'md', lg: 'xl' } }, scope: md, disabled: false } });
    expect(wrapper.get('button[data-value="md"]').classes()).toContain('is-inherited');
    expect(wrapper.get('button[data-value="md"]').attributes('aria-pressed')).toBe('false');
    expect(wrapper.get('[data-inherited-caption]').text()).toBe('inherited from Base');
    expect(wrapper.get('.fl-box__chip[data-bp="lg"]').text()).toBe('Desktop xl');
    expect(wrapper.find('.fl-box__chip[data-bp="base"]').exists()).toBe(false);
  });

  it('renders axis selects for a domain without sides, and disables everything while read-only', () => {
    const env = setupWidgets({ canEdit: false });
    wrapper = mountWidget(BoxModel, env, { props: { domain: { domain: 'padding', groups: { x: 'paddingX', y: 'paddingY' } }, nodeStyle: { paddingX: 'md' }, scope: base, disabled: false } });
    const selects = wrapper.findAll('[data-select-menu]');
    expect(selects.map((s) => menuName(s)[0])).toEqual(['Vertical padding', 'Horizontal padding']);
    expect(selects.every((s) => menuTrigger(s).attributes('disabled') !== undefined)).toBe(true);
    expect(wrapper.find('button[data-action="link"]').exists()).toBe(false);
  });

  it('lets every side select and chip shrink to the pane width (layout is measured by the Playwright spec)', () => {
    const env = setupWidgets();
    wrapper = mountWidget(BoxModel, env, {
      props: { domain: PADDING, nodeStyle: { paddingX: { base: 'md', md: 'lg', xl: 'lg' } }, scope: { bp: 'sm', state: null }, disabled: false, showLabel: true },
    });
    const sides = wrapper.findAll('[data-slot]');
    expect(sides.map((side) => side.attributes('data-slot'))).toEqual(['top', 'right', 'bottom', 'left']);
    expect(sides.every((side) => side.find('.fl-box__select [data-select-trigger]').exists())).toBe(true);
    const chips = wrapper.findAll('.fl-box__chip');
    expect(chips.length).toBeGreaterThan(0);
    expect(chips.every((chip) => (chip.attributes('title') ?? '').includes(chip.text().split(' ').pop() ?? ''))).toBe(true);
  });
});
