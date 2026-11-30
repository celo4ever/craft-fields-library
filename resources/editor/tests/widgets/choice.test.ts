// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { type Component, ref } from 'vue';
import type { VueWrapper } from '@vue/test-utils';
import AlignButtons from '../../src/widgets/AlignButtons.vue';
import ColorDots from '../../src/widgets/ColorDots.vue';
import FocalGrid from '../../src/widgets/FocalGrid.vue';
import PillsWidget from '../../src/widgets/PillsWidget.vue';
import SegmentedWidget from '../../src/widgets/SegmentedWidget.vue';
import SelectWidget from '../../src/widgets/SelectWidget.vue';
import SizedWidget from '../../src/widgets/SizedWidget.vue';
import TextSizeList from '../../src/widgets/TextSizeList.vue';
import ToggleWidget from '../../src/widgets/ToggleWidget.vue';
import { CUSTOM_GRADIENT_LABEL, customGradientCss } from '../../src/widgets/gradient';
import { ROW_CONTEXT, type RowContext } from '../../src/widgets/rowContext';
import { CUSTOM_SHADOW_LABEL, customShadowCss } from '../../src/widgets/shadow';
import { registry } from '../core/support';
import { BRAND_VARS, baseProps, mountWidget, setupWidgets } from './helpers';
import { menuName, menuRows, menuTrigger, menuValue, pickMenu } from '../helpers/selectMenu';

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

/** A button widget and a group it renders, with two of the group's values. */
interface Case {
  readonly name: string;
  readonly component: Component;
  readonly group: string;
  readonly a: string;
  readonly b: string;
}

const cases: Case[] = [
  { name: 'segmented', component: SegmentedWidget, group: 'borderRadius', a: 'sm', b: 'full' },
  { name: 'alignButtons', component: AlignButtons, group: 'textAlign', a: 'left', b: 'center' },
  { name: 'pills', component: PillsWidget, group: 'fontWeight', a: 'normal', b: 'bold' },
  { name: 'textSizeList', component: TextSizeList, group: 'textStyle', a: 'h1', b: 'body-md' },
  { name: 'focalGrid', component: FocalGrid, group: 'objectPosition', a: 'top', b: 'center' },
  { name: 'sized', component: SizedWidget, group: 'imageHeight', a: 'auto', b: '1/2' },
];

/**
 * @pre el is inside w.
 * @post Returns el's accessible name from aria-label or the text of its aria-labelledby element.
 */
function groupName(w: VueWrapper, el: Element): string {
  const label = el.getAttribute('aria-label');
  if (label !== null) {
    return label;
  }
  const id = el.getAttribute('aria-labelledby');
  return id === null ? '' : (w.find(`[id="${id}"]`).text() ?? '');
}

/**
 * @pre a widget is mounted.
 * @post Returns its value button for value.
 */
function button(w: VueWrapper, value: string) {
  return w.get(`button[data-value="${CSS.escape(value)}"]`);
}

/**
 * @pre a text style list is mounted.
 * @post Its fold is open, every value listed.
 */
async function showAll(w: VueWrapper): Promise<void> {
  const fold = w.find('button[data-action="all-styles"][aria-expanded="false"]');
  if (fold.exists()) {
    await fold.trigger('click');
  }
}

/**
 * @pre a widget is mounted.
 * @post Returns its value button for value, opening the fold that hides it first (a list folded to its shown value).
 */
async function revealed(w: VueWrapper, value: string) {
  const fold = w.find('button[data-action][aria-expanded="false"]');
  if (!w.find(`button[data-value="${CSS.escape(value)}"]`).exists() && fold.exists()) {
    await fold.trigger('click');
  }
  return button(w, value);
}

describe.each(cases)('$name widget', ({ component, group, a, b }) => {
  const label = registry.groups[group]?.label ?? group;

  it('renders a button per value, from the registry and display data', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group) });
    for (const value of [a, b]) {
      expect((await revealed(wrapper, value)).attributes('data-value')).toBe(value);
    }
    expect(wrapper.find('[data-widget]').attributes('data-group')).toBe(group);
  });

  it('emits the picked value, and null when the own value is picked again', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group, { value: a }) });
    await (await revealed(wrapper, b)).trigger('click');
    await button(wrapper, a).trigger('click');
    expect(wrapper.emitted('change')).toEqual([[b], [null]]);
  });

  it('is disabled by the panel and while read-only, and emits nothing then', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group, { disabled: true }) });
    expect((await revealed(wrapper, a)).attributes('disabled')).toBeDefined();
    await button(wrapper, a).trigger('click');
    expect(wrapper.emitted('change')).toBeUndefined();
    wrapper.unmount();

    const readOnly = setupWidgets({ canEdit: false });
    wrapper = mountWidget(component, readOnly, { props: baseProps(group) });
    expect((await revealed(wrapper, a)).attributes('disabled')).toBeDefined();
  });

  it('shows the inherited value dimmed with "inherited from <bp>"', () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group, { scope: { bp: 'lg', state: null }, inherited: { value: b, from: 'md' } }) });
    const inherited = button(wrapper, b);
    expect(inherited.classes()).toContain('is-inherited');
    expect(inherited.attributes('aria-pressed')).toBe('false');
    expect(wrapper.get('[data-inherited-caption]').text()).toBe('inherited from Tablet');
  });

  it('shows its label and names a group of toggle buttons with it, with aria-pressed (Q33)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group, { value: a }) });
    const names = wrapper.findAll('[role="group"]').map((g) => groupName(wrapper as VueWrapper, g.element));
    expect(names.some((name) => name === label || name.startsWith(`${label}:`))).toBe(true);
    expect(wrapper.text()).toContain(label);
    expect(button(wrapper, a).attributes('aria-pressed')).toBe('true');
    expect((await revealed(wrapper, b)).attributes('aria-pressed')).toBe('false');
  });

  it('keeps the label as the accessible name when showLabel is false', () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group, { showLabel: false }) });
    const names = wrapper.findAll('[role="group"]').map((g) => g.attributes('aria-label') ?? '');
    expect(names.some((name) => name === label || name.startsWith(`${label}:`))).toBe(true);
  });

  it('keeps focus on its button when the value changes (Q14)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(component, env, { props: baseProps(group) });
    const el = (await revealed(wrapper, b)).element as HTMLButtonElement;
    el.focus();
    await wrapper.setProps({ value: b });
    expect(document.activeElement).toBe(button(wrapper, b).element);
    expect(button(wrapper, b).element).toBe(el);
  });
});

describe('segmented widget with a long scale', () => {
  it('keeps the named values as buttons and puts the scale in a select', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SegmentedWidget, env, { props: baseProps('gap', { value: '4' }) });
    expect(wrapper.find('button[data-value="md"]').exists()).toBe(true);
    expect(wrapper.find('button[data-value="4"]').exists()).toBe(false);
    expect(menuName(wrapper)[0]).toBe('Gap (scale)');
    expect(menuValue(wrapper)).toBe('4');
    expect((await menuRows(wrapper)).find((row) => row.value === '4')?.text).toBe('4 · 16px');
    await pickMenu(wrapper, '8');
    await pickMenu(wrapper, null);
    expect(wrapper.emitted('change')).toEqual([['8'], [null]]);
  });

  it('names an inherited scale value in the empty option, and marks its row', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SegmentedWidget, env, { props: baseProps('gap', { scope: { bp: 'md', state: null }, inherited: { value: '4', from: 'base' } }) });
    expect(menuTrigger(wrapper).text()).toContain('4 · 16px (inherited)');
    expect(menuTrigger(wrapper).classes()).toContain('is-inherited');
    expect((await menuRows(wrapper))[0]).toEqual({ value: null, text: '4 · 16px (inherited)', group: null });
    expect(wrapper.get('[role="option"][data-value="4"]').classes()).toContain('is-inherited');
    expect(wrapper.get('[data-inherited-caption]').text()).toBe('inherited from Base');
  });

  it('draws display icons on segmented values that name one', () => {
    const env = setupWidgets();
    wrapper = mountWidget(SegmentedWidget, env, { props: baseProps('justifyContent') });
    const start = wrapper.get('button[data-value="start"]');
    expect(start.find('svg[data-icon="justify-start"]').exists()).toBe(true);
    expect(start.attributes('aria-label')).toBe('Start');
  });
});

describe('pills widget', () => {
  it('previews values with the live brand variables of the widget root (E34)', () => {
    const env = setupWidgets();
    wrapper = mountWidget(PillsWidget, env, { props: baseProps('textSize') });
    const root = wrapper.get('[data-widget="pills"]').element as HTMLElement;
    expect(root.style.getPropertyValue('--fl-primary-500')).toBe(BRAND_VARS['--fl-primary-500']);
    const h2 = wrapper.get('button[data-value="h2--base"] [data-preview]').element as HTMLElement;
    expect(h2.style.fontSize).toBe('var(--fl-text-h2--base)');
    expect(h2.textContent).toBe('Aa');
  });

  it('draws font weights on sample text', () => {
    const env = setupWidgets();
    wrapper = mountWidget(PillsWidget, env, { props: baseProps('fontWeight') });
    const bold = wrapper.get('button[data-value="bold"] [data-preview]').element as HTMLElement;
    expect(bold.textContent).toBe('Aa');
    expect(bold.style.fontWeight).toBe('700');
    expect(wrapper.get('button[data-value="bold"]').attributes('aria-label')).toBe('Bold');
  });

  it('draws each shape as a swatch of it in the text colour, named by its button (docs/specs/DIVIDERS.md)', () => {
    const env = setupWidgets();
    wrapper = mountWidget(PillsWidget, env, { props: baseProps('shape') });
    const buttons = wrapper.findAll('button[data-value]');
    const wave = wrapper.get('button[data-value="wave"] [data-preview]').element as HTMLElement;

    expect(buttons).toHaveLength(12);
    expect(wave.style.maskImage).toContain('data:image/svg+xml,');
    expect(wave.style.backgroundColor.toLowerCase()).toBe('currentcolor');
    expect(wave.textContent).toBe('');
    expect(wave.getAttribute('aria-hidden')).toBe('true');
    expect(wave.classList.contains('fl-pills__preview--shape')).toBe(true);
    expect(wrapper.get('button[data-value="wave"]').attributes('aria-label')).toBe('Wave');
    expect(wrapper.get('button[data-value="triangle-offset"]').attributes('title')).toBe('Off-centre triangle');
  });
});

describe('colorDots widget', () => {
  it('lists the group\'s colours in the colour list\'s groups, leaving out those the Brand does not write (P7 §6g)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('textColor') });
    const rows = await menuRows(wrapper);
    const groups = [...new Set(rows.map((row) => row.group))];
    expect(groups).toEqual([null, 'Follows the background', 'Primary', 'Neutral', 'Fixed colours']);
    expect(rows[0]).toMatchObject({ value: null, text: 'No colour' });
    expect(rows.filter((row) => row.group === 'Follows the background').map((row) => row.value)).toEqual(['ink', 'ink-muted']);
    expect(rows.filter((row) => row.group === 'Primary').map((row) => row.value)).toEqual(['primary-500']);
    expect(rows.some((row) => row.value?.startsWith('secondary-'))).toBe(false);
    expect(rows.find((row) => row.value === 'ink')?.text).toBe('Text · neutral-800');
    expect(rows.filter((row) => row.group === 'Fixed colours').map((row) => row.value)).toContain('white');
  });

  it('paints its swatches from display, resolving brand variables on its root (E27)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('textColor', { value: 'primary-500' }) });
    expect((wrapper.get('[data-widget="colorDots"]').element as HTMLElement).style.getPropertyValue('--fl-primary-500')).toBe('#4000ff');
    expect(menuTrigger(wrapper).get('[data-select-swatch]').attributes('style')).toContain('var(--fl-primary-500)');
    await menuRows(wrapper);
    const cell = wrapper.get('.fl-sm__strip [role="option"][data-value="primary-500"]');
    expect(cell.attributes('style')).toContain('var(--fl-primary-500)');
    expect(cell.attributes('aria-label')).toBe('primary-500');
    expect(cell.attributes('aria-selected')).toBe('true');
  });

  it('picks a colour, keeps it when picked again, and clears with No colour', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('textColor') });
    await pickMenu(wrapper, 'primary-500');
    await wrapper.setProps({ value: 'primary-500' });
    expect(menuValue(wrapper)).toBe('primary-500');
    await pickMenu(wrapper, 'primary-500');
    await pickMenu(wrapper, null);
    expect(wrapper.emitted('change')).toEqual([['primary-500'], [null]]);
  });

  it('names itself by its label and the colour it shows', () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('bgColor', { value: 'ink-muted' }) });
    expect(menuName(wrapper)).toEqual([registry.groups.bgColor?.label ?? 'bgColor', 'Text muted neutral-800']);
  });

  it('is disabled by the panel and while read-only', () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('textColor', { disabled: true }) });
    expect(menuTrigger(wrapper).attributes('disabled')).toBeDefined();
    wrapper.unmount();
    wrapper = mountWidget(ColorDots, setupWidgets({ canEdit: false }), { props: baseProps('textColor') });
    expect(menuTrigger(wrapper).attributes('disabled')).toBeDefined();
  });

  it('shows the colour showing through dimmed, with its swatch and «inherited from <bp>»', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('textColor', { scope: { bp: 'lg', state: null }, inherited: { value: 'primary-500', from: 'md' } }) });
    expect(menuTrigger(wrapper).classes()).toContain('is-inherited');
    expect(menuTrigger(wrapper).text()).toContain('primary-500 (inherited from Tablet)');
    expect(menuTrigger(wrapper).get('[data-select-swatch]').attributes('style')).toContain('var(--fl-primary-500)');
    expect(wrapper.get('[data-inherited-caption]').text()).toBe('inherited from Tablet');
    await pickMenu(wrapper, 'primary-500');
    expect(wrapper.emitted('change')).toEqual([['primary-500']]);
  });

  it('offers the palette only: no custom colour input, transparent among the fixed colours', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('bgColor') });
    expect(wrapper.find('input').exists()).toBe(false);
    expect((await menuRows(wrapper)).find((row) => row.value === 'transparent')).toMatchObject({ text: 'Transparent', group: 'Fixed colours' });
  });

  const gradient = 'linear-gradient(135deg,var(--fl-c-navy)_16.67%,color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)_50%,transparent_83.33%)';
  const css = 'linear-gradient(135deg,var(--fl-c-navy) 16.67%,color-mix(in srgb,var(--fl-c-navy) 50%,transparent) 50%,transparent 83.33%)';

  it('shows a custom gradient set here as "Custom gradient" painted with its CSS, among the fixed colours, which No colour clears', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('bgColor', { value: gradient }) });
    expect(menuValue(wrapper)).toBe(gradient);
    expect(menuTrigger(wrapper).text()).toContain('Custom gradient');
    expect(menuTrigger(wrapper).classes()).not.toContain('is-inherited');
    expect(menuTrigger(wrapper).get('[data-select-swatch]').attributes('style')).toContain('--fl-sm-swatch: linear-gradient(135deg');
    expect(wrapper.text()).not.toContain('is not offered here');
    expect((await menuRows(wrapper)).find((row) => row.value === gradient)).toMatchObject({ text: 'Custom gradient', group: 'Fixed colours' });
    await pickMenu(wrapper, null);
    expect(wrapper.emitted('change')).toEqual([[null]]);
    expect(css).toContain('var(--fl-c-navy) 16.67%');
  });

  it('shows an inherited custom gradient dimmed, and picking it sets it at the scope', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('bgColor', { scope: { bp: 'lg', state: null }, inherited: { value: gradient, from: 'base' } }) });
    expect(menuTrigger(wrapper).classes()).toContain('is-inherited');
    expect(menuTrigger(wrapper).text()).toContain('Custom gradient (inherited from Base)');
    await pickMenu(wrapper, gradient);
    expect(wrapper.emitted('change')).toEqual([[gradient]]);
  });

  it('reads the CSS of a canonical gradient of a group taking gradients only (customGradientCss)', () => {
    const bg = registry.groups.bgColor ?? null;
    expect(customGradientCss(bg, gradient)).toBe(css);
    expect(customGradientCss(bg, 'linear-gradient(135.0deg,var(--fl-c-navy)_0%,transparent_100%)')).toBeNull();
    expect(customGradientCss(bg, 'white')).toBeNull();
    expect(customGradientCss(bg, null)).toBeNull();
    expect(customGradientCss(registry.groups.textColor ?? null, gradient)).toBeNull();
    expect(CUSTOM_GRADIENT_LABEL).toBe('Custom gradient');
  });

  it('lists a stored value the group does not offer as it is, said not to be offered, and no gradient for a colour', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('bgColor', { value: 'white' }) });
    expect((await menuRows(wrapper)).some((row) => row.text === 'Custom gradient')).toBe(false);
    wrapper.unmount();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('textColor', { value: gradient }) });
    expect(wrapper.text()).toContain('is not offered here');
    expect((await menuRows(wrapper)).find((row) => row.value === gradient)).toMatchObject({ group: 'Fixed colours' });
  });
});

describe('textSizeList widget', () => {
  it('sizes each text style from the brand variable its preview reads (REG5)', async () => {
    const env = setupWidgets();
    expect(registry.groups.textStyle?.widget).toBe('textSizeList');
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle') });
    await showAll(wrapper);
    expect(wrapper.get('button[data-value="h1"]').text()).toContain('56px');
    expect(wrapper.get('button[data-value="h2"]').text()).toContain('32px');
    const display = wrapper.get('button[data-value="display"] .fl-ts__bar').element as HTMLElement;
    const h1 = wrapper.get('button[data-value="h1"] .fl-ts__bar').element as HTMLElement;
    expect(display.style.width).toBe('100%');
    expect(h1.style.width).toBe(`${Math.round((56 / 105) * 100)}%`);
  });

  it('sizes a size override from display px or the brand variable it reads', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textSize') });
    await showAll(wrapper);
    expect(wrapper.get('button[data-value="text-sm"]').text()).toContain('14px');
    expect(wrapper.get('button[data-value="h1--base"]').text()).toContain('40px');
    expect(wrapper.find('button[data-value="h1--base"] .fl-ts__style').exists(), 'an override is a size only').toBe(false);
  });

  it('shows a Brand text style\'s weight and line height, which the style applies with its size', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle') });
    await showAll(wrapper);
    expect(wrapper.get('button[data-value="h1"] .fl-ts__style').text()).toBe('700 · 1.25');
    expect(wrapper.find('button[data-value="h2"] .fl-ts__style').exists()).toBe(false);
  });

  it('sizes each text style at the previewed breakpoint, else at the nearest narrower one it sets one at', async () => {
    const env = setupWidgets({ brand: { vars: { ...BRAND_VARS, '--fl-text-h1--lg': '72px' }, fonts: [] } });
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle', { scope: { bp: 'xl', state: null } }) });
    await showAll(wrapper);
    expect(wrapper.get('button[data-value="h1"]').text()).toContain('72px');
    expect(wrapper.get('button[data-value="h2"]').text()).toContain('32px');
  });

  it('folds to the style it shows, own or inherited, the others behind Show all', async () => {
    const env = setupWidgets();
    const all = registry.groups.textStyle!.values.length;
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle', { value: 'h2' }) });
    const values = () => wrapper!.findAll('button.fl-ts__row').map((button) => button.attributes('data-value'));
    expect(values()).toEqual(['h2']);
    const more = wrapper.get('button[data-action="all-styles"]');
    expect(more.attributes('aria-expanded')).toBe('false');
    expect(more.text()).toBe(`Show all (${all})`);
    await more.trigger('click');
    expect(values()).toHaveLength(all);
    expect(more.attributes('aria-expanded')).toBe('true');
    expect(more.text()).toBe('Show fewer');
    wrapper.unmount();
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle', { inherited: { value: 'h1', from: 'base' }, scope: { bp: 'md', state: null } }) });
    expect(values()).toEqual(['h1']);
    expect(wrapper.get('button[data-value="h1"]').classes()).toContain('is-inherited');
  });

  it('folds to nothing while the element has none: No text style and Show all, which lists every style', async () => {
    const env = setupWidgets();
    const all = registry.groups.textStyle!.values.length;
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle') });
    expect(wrapper.findAll('button.fl-ts__row')).toHaveLength(0);
    expect(wrapper.get('[data-ts-none]').text()).toBe('No text style');
    const more = wrapper.get('button[data-action="all-styles"]');
    expect(more.text()).toBe(`Show all (${all})`);
    await more.trigger('click');
    expect(wrapper.findAll('button.fl-ts__row')).toHaveLength(all);
    expect(wrapper.find('[data-ts-none]').exists()).toBe(false);
    await wrapper.get('button[data-value="h2"]').trigger('click');
    expect(wrapper.emitted('change')).toEqual([['h2']]);
  });

  it('reads a line height Figma rounds to the pixel as its ratio', async () => {
    const env = setupWidgets({ brand: { vars: { ...BRAND_VARS, '--fl-text-h1-leading': 'round(1.07em, 1px)' }, fonts: [] } });
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('textStyle') });
    await showAll(wrapper);
    expect(wrapper.get('button[data-value="h1"] .fl-ts__style').text()).toBe('700 · 1.07');
  });
});

describe('the text size override', () => {
  it('is a select whose Brand sizes are grouped by their text style, each named by its breakpoint', async () => {
    expect(registry.display?.groups.textSize?.widget).toBe('select');
    const env = setupWidgets();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('textSize') });
    const rows = await menuRows(wrapper);
    expect(rows.find((row) => row.value === 'h1--base')).toEqual({ value: 'h1--base', text: 'Base · 40px', group: 'Heading 1' });
    expect(rows.find((row) => row.value === 'h2--base')?.group).toBe('Heading 2');
    expect(rows.find((row) => row.value === 'text-sm'), 'Tailwind\'s sizes stand apart').toEqual({ value: 'text-sm', text: 'Small · 14px', group: null });
    expect(rows.findIndex((row) => row.value === 'text-sm')).toBeLessThan(rows.findIndex((row) => row.value === 'h1--base'));
  });

  it('offers the text style as its empty choice where the row says the style gives the size', async () => {
    const env = setupWidgets();
    const row = ref<RowContext>({ status: 'empty', inheritedFrom: null, fromStyle: 'Heading 1 · 40px', entries: [], allSizes: false, copyText: null, custom: [], disabled: false, reset: () => {}, select: () => {} });
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('textSize'), global: { provide: { [ROW_CONTEXT as symbol]: row } } });
    expect(menuTrigger(wrapper).text()).toBe('From the text style');
    wrapper.unmount();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('textSize') });
    expect(menuTrigger(wrapper).text()).toBe('—');
  });
});

describe('the weight override', () => {
  it('is a strip of named weights, with no sample text', () => {
    expect(registry.display?.groups.fontWeight?.widget).toBe('segmented');
    const env = setupWidgets();
    wrapper = mountWidget(SegmentedWidget, env, { props: baseProps('fontWeight') });
    expect(wrapper.findAll('button[data-value]').map((button) => button.text())).toEqual(['Regular', 'Medium', 'Semibold', 'Bold']);
    expect(wrapper.find('[data-preview]').exists()).toBe(false);
  });
});

describe('focalGrid widget', () => {
  it('places the cells of display.groups.objectPosition.grid', () => {
    const env = setupWidgets();
    wrapper = mountWidget(FocalGrid, env, { props: baseProps('objectPosition') });
    const cells = wrapper.findAll('.fl-focal > *');
    expect(cells).toHaveLength(9);
    expect(cells[1]?.attributes('data-value')).toBe('top');
    expect(cells[4]?.attributes('data-value')).toBe('center');
    expect(cells[0]?.attributes('data-value')).toBe('top-left');
    expect(cells[0]?.attributes('aria-label')).toBe('Top left');
    expect(cells[4]?.attributes('aria-label')).toBe('Center');
  });
});

describe('toggle widget', () => {
  it('is one switch named by the group label', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(ToggleWidget, env, { props: baseProps('centerX') });
    const btn = wrapper.get('button');
    expect(btn.text()).toBe('Center horizontally');
    expect(btn.attributes('aria-pressed')).toBe('false');
    await btn.trigger('click');
    await wrapper.setProps({ value: 'auto' });
    expect(wrapper.get('button').attributes('aria-pressed')).toBe('true');
    await wrapper.get('button').trigger('click');
    expect(wrapper.emitted('change')).toEqual([['auto'], [null]]);
  });

  it('is disabled while read-only', () => {
    const env = setupWidgets({ canEdit: false });
    wrapper = mountWidget(ToggleWidget, env, { props: baseProps('flexShrink') });
    expect(wrapper.get('button').attributes('disabled')).toBeDefined();
  });

  it('shows an inherited on state dimmed', () => {
    const env = setupWidgets();
    wrapper = mountWidget(ToggleWidget, env, { props: baseProps('centerX', { scope: { bp: 'md', state: null }, inherited: { value: 'auto', from: 'base' } }) });
    expect(wrapper.get('button').classes()).toContain('is-inherited');
    expect(wrapper.get('button').attributes('aria-pressed')).toBe('false');
    expect(wrapper.get('[data-inherited-caption]').text()).toBe('inherited from Base');
  });
});

describe('sized widget', () => {
  it('draws its keywords and shares as one row of chips and its fixed sizes in one select (E32, compact since 2026-11-28)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SizedWidget, env, { props: baseProps('imageHeight') });
    const chips = wrapper.get('[role="group"][aria-label="Height"]').findAll('button[data-value]').map((b) => b.attributes('data-value'));
    expect(chips.slice(0, chips.indexOf('screen') + 1)).toContain('auto');
    expect(chips.indexOf('70vh')).toBeGreaterThan(chips.indexOf('screen'));
    expect(wrapper.findAll('.fl-sized__title')).toHaveLength(0);
    expect(menuName(wrapper)[0]).toBe('Height: fixed size');
    // A length named by its px says it once.
    expect((await menuRows(wrapper)).find((row) => row.value === '70px')?.text).toBe('70px');
    await pickMenu(wrapper, '16');
    expect(wrapper.emitted('change')).toEqual([['16']]);
  });

  it('draws a size and a flex basis compactly, the scale in the select with its px (the panel review, 2026-11-28)', async () => {
    for (const group of ['size', 'flexBasis']) {
      const env = setupWidgets();
      wrapper = mountWidget(SizedWidget, env, { props: baseProps(group) });
      expect(wrapper.findAll('button[data-value]').length, group).toBeLessThan(30);
      expect((await menuRows(wrapper)).find((row) => row.value === '4')?.text, group).toBe('4 · 16px');
      wrapper.unmount();
      wrapper = null;
    }
  });
});

describe('select widget', () => {
  it('is a labelled select whose empty option clears and names the inherited value', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('cursor', { value: 'pointer', showLabel: false }) });
    expect(menuName(wrapper)).toEqual(['Cursor', 'Pointer']);
    expect(menuValue(wrapper)).toBe('pointer');
    await pickMenu(wrapper, null);
    expect(wrapper.emitted('change')).toEqual([[null]]);
    await wrapper.setProps({ value: null, inherited: { value: 'pointer', from: 'base' }, scope: { bp: 'md', state: null } });
    expect(menuTrigger(wrapper).text()).toBe('Pointer (inherited from Base)');
  });

  it('keeps a stored value the group does not offer, and warns about it', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('cursor', { value: 'crosshair' }) });
    expect(menuValue(wrapper)).toBe('crosshair');
    expect((await menuRows(wrapper)).some((row) => row.value === 'crosshair')).toBe(true);
    expect(wrapper.text()).toContain('Stored value “crosshair” is not offered here.');
  });

  it('shows the label and help by default', () => {
    const env = setupWidgets();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('zIndex') });
    expect(menuName(wrapper)[0]).toBe('Stack order');
    expect(wrapper.text()).toContain('Higher values sit on top of lower ones.');
  });

  it('is disabled while read-only', () => {
    const env = setupWidgets({ canEdit: false });
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('cursor') });
    expect(menuTrigger(wrapper).attributes('disabled')).toBeDefined();
  });
});

describe('a custom shadow (boxShadow\'s custom kind, a Figma shadow an import translated)', () => {
  const shadow = '0px_-4px_20px_0px_#0000001a';
  const css = '0px -4px 20px 0px #0000001a';

  it('shows a custom shadow set here as a pressed «Custom shadow» pill casting it, with no input, which a click clears', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(PillsWidget, env, { props: baseProps('boxShadow', { value: shadow }) });
    const pill = wrapper.get('button[data-custom="shadow"]');
    expect(pill.attributes('data-value')).toBe(shadow);
    expect(pill.attributes('aria-pressed')).toBe('true');
    expect(pill.attributes('title')).toBe(`Custom shadow: ${css}`);
    expect(pill.text()).toBe('Custom shadow');
    expect((pill.get('.fl-pills__shadow').element as HTMLElement).style.boxShadow).toBe('0px -4px 20px 0px #0000001a');
    expect(wrapper.text()).not.toContain('is not offered here');
    expect(wrapper.find('input').exists()).toBe(false);
    await pill.trigger('click');
    expect(wrapper.emitted('change')).toEqual([[null]]);
  });

  it('shows an inherited custom shadow dimmed, and a click sets it at the scope', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(PillsWidget, env, { props: baseProps('boxShadow', { scope: { bp: 'lg', state: null }, inherited: { value: shadow, from: 'md' } }) });
    const pill = wrapper.get('button[data-custom="shadow"]');
    expect(pill.attributes('aria-pressed')).toBe('false');
    expect(pill.classes()).toContain('is-inherited');
    await pill.trigger('click');
    expect(wrapper.emitted('change')).toEqual([[shadow]]);
  });

  it('offers no shadow pill for a registry shadow, and reads the CSS of canonical shadows of boxShadow only (customShadowCss)', () => {
    const env = setupWidgets();
    wrapper = mountWidget(PillsWidget, env, { props: baseProps('boxShadow', { value: 'md' }) });
    expect(wrapper.find('button[data-custom="shadow"]').exists()).toBe(false);
    const group = registry.groups.boxShadow ?? null;
    expect(customShadowCss(group, shadow)).toBe(css);
    expect(customShadowCss(group, '0px_-04px_20px_0px_#0000001a')).toBeNull();
    expect(customShadowCss(group, 'md')).toBeNull();
    expect(customShadowCss(registry.groups.bgColor ?? null, shadow)).toBeNull();
    expect(CUSTOM_SHADOW_LABEL).toBe('Custom shadow');
  });
});

describe('the panel review (2026-11-28)', () => {
  it('shows a form theme colour the preset leaves unset as the Brand\'s, «from the Brand»', () => {
    const env = setupWidgets();
    wrapper = mountWidget(ColorDots, env, { props: baseProps('formText') });
    expect(menuTrigger(wrapper).classes()).toContain('is-inherited');
    expect(menuTrigger(wrapper).text()).toContain('Text body (from the Brand)');
    expect(wrapper.get('[data-inherited-caption]').text()).toBe('from the Brand');
  });

  it('folds the form theme\'s text style to the Brand\'s, by name, and lists its corners by name (Form theme)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(TextSizeList, env, { props: baseProps('formTextStyle') });
    const rows = wrapper.findAll('button.fl-ts__row');
    expect(rows.map((row) => row.attributes('data-value'))).toEqual(['body-md']);
    expect(rows[0]!.classes()).toContain('is-inherited');
    expect(rows[0]!.text()).toContain('Body');
    wrapper.unmount();

    wrapper = mountWidget(SelectWidget, setupWidgets(), { props: baseProps('formRadius') });
    expect((await menuRows(wrapper)).map((row) => row.text)).toEqual(expect.arrayContaining(['None', 'Small', 'Medium', 'Large', 'Full']));
  });

  it('keeps the values display names as buttons and lists the rest (Opacity: the quarters)', () => {
    const env = setupWidgets();
    wrapper = mountWidget(SegmentedWidget, env, { props: baseProps('opacity') });
    expect(wrapper.findAll('button[data-value]').map((b) => b.attributes('data-value'))).toEqual(['0', '25', '50', '75', '100']);
    expect(menuTrigger(wrapper).exists()).toBe(true);
  });

  it('names a select\'s unset choice «Not set» when its group has a None of its own (Motion)', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(SelectWidget, env, { props: baseProps('motion') });
    const rows = await menuRows(wrapper);
    expect(rows[0]).toMatchObject({ value: null, text: 'Not set' });
    expect(rows.some((row) => row.value === 'none')).toBe(true);
  });
});

