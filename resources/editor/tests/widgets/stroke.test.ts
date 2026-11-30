// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import type { VueWrapper } from '@vue/test-utils';
import StrokeWidget from '../../src/widgets/StrokeWidget.vue';
import { parseStroke, serializeStroke, uniformWidth, withWidth } from '../../src/widgets/stroke';
import { baseProps, mountWidget, setupWidgets } from './helpers';
import { pickMenu } from '../helpers/selectMenu';

/**
 * The stroke (P14): its model, a canonical `stroke` value read as one width per side and one brand colour at an
 * opacity and written back, and the widget that edits it in the panel.
 */

const NAVY = 'var(--fl-neutral-800)';
const BOTTOM = `0px_-0.5px_0px_0px_${NAVY}`;

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

/**
 * @pre a StrokeWidget is mounted.
 * @post The input inside selector holds text and has been committed with Enter.
 */
async function type(w: VueWrapper, selector: string, text: string): Promise<void> {
  const input = w.get(`${selector} input`);
  await input.trigger('focus');
  await input.setValue(text);
  await input.trigger('keydown', { key: 'Enter' });
}

/**
 * @pre a StrokeWidget is mounted.
 * @post Returns the values it emitted, in order.
 */
function emitted(w: VueWrapper): Array<string | null> {
  return (w.emitted('change') ?? []).map(([value]) => value as string | null);
}

describe('the stroke model', () => {
  it('reads a stroke as one width per side and its colour, at an opacity when it has one', () => {
    expect(parseStroke(BOTTOM)).toEqual({ widths: { top: 0, right: 0, bottom: 0.5, left: 0 }, colour: NAVY, opacity: 100 });
    expect(parseStroke(`0px_2px_0px_0px_color-mix(in_srgb,${NAVY}_40%,transparent),-1px_0px_0px_0px_color-mix(in_srgb,${NAVY}_40%,transparent)`)).toEqual({
      widths: { top: 2, right: 1, bottom: 0, left: 0 },
      colour: NAVY,
      opacity: 40,
    });
  });

  it('reads no stroke from no value, none, or a value that is not one', () => {
    expect(parseStroke(null)).toBeNull();
    expect(parseStroke('none')).toBeNull();
    expect(parseStroke(`0px_1px_0px_0px_${NAVY},0px_2px_0px_0px_${NAVY}`)).toBeNull();
  });

  it('writes a stroke back in canonical form, its sides top to left, and none without a width', () => {
    const stroke = { widths: { top: 1, right: 0, bottom: 0.5, left: 2 }, colour: NAVY, opacity: 100 };
    expect(serializeStroke(stroke)).toBe(`0px_1px_0px_0px_${NAVY},0px_-0.5px_0px_0px_${NAVY},2px_0px_0px_0px_${NAVY}`);
    expect(parseStroke(serializeStroke(stroke))).toEqual(stroke);
    expect(serializeStroke({ ...stroke, opacity: 30 })).toContain(`color-mix(in_srgb,${NAVY}_30%,transparent)`);
    expect(serializeStroke({ ...stroke, widths: { top: 0, right: 0, bottom: 0, left: 0 } })).toBe('none');
  });

  it('gives the width every side shares, and sets one side or all', () => {
    const stroke = parseStroke(BOTTOM)!;
    expect(uniformWidth(stroke)).toBeNull();
    expect(uniformWidth(withWidth(stroke, null, 1))).toBe(1);
    expect(withWidth(stroke, 'left', 3).widths).toEqual({ top: 0, right: 0, bottom: 0.5, left: 3 });
  });
});

describe('the stroke widget', () => {
  it('sets one width for every side, linked, and each side apart once unlinked', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(StrokeWidget, env, { props: baseProps('stroke', { value: `0px_1px_0px_0px_${NAVY},-1px_0px_0px_0px_${NAVY},0px_-1px_0px_0px_${NAVY},1px_0px_0px_0px_${NAVY}` }) });

    expect(wrapper.find('[data-side="all"] input').exists()).toBe(true);
    await type(wrapper, '[data-side="all"]', '2');
    expect(parseStroke(emitted(wrapper).at(-1)!)?.widths).toEqual({ top: 2, right: 2, bottom: 2, left: 2 });

    await wrapper.get('[data-action="link"]').trigger('click');
    expect(wrapper.findAll('.fl-stroke__side')).toHaveLength(4);
    await type(wrapper, '[data-side="top"]', '0');
    expect(parseStroke(emitted(wrapper).at(-1)!)?.widths).toEqual({ top: 0, right: 1, bottom: 1, left: 1 });
  });

  it('opens unlinked on a stroke whose sides differ, and keeps the other sides when one changes', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(StrokeWidget, env, { props: baseProps('stroke', { value: BOTTOM }) });

    expect(wrapper.find('[data-side="all"]').exists()).toBe(false);
    await type(wrapper, '[data-side="left"]', '0.5');
    expect(emitted(wrapper).at(-1)).toBe(`0px_-0.5px_0px_0px_${NAVY},0.5px_0px_0px_0px_${NAVY}`);
  });

  it('starts a stroke of 1 px on every side from a colour, and takes an opacity', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(StrokeWidget, env, { props: baseProps('stroke') });
    await pickMenu(wrapper.get('[data-field="colour"]'), 'primary-500');
    expect(parseStroke(emitted(wrapper).at(-1)!)).toEqual({ widths: { top: 1, right: 1, bottom: 1, left: 1 }, colour: 'var(--fl-primary-500)', opacity: 100 });

    await wrapper.setProps({ value: emitted(wrapper).at(-1) });
    await type(wrapper, '[data-field="opacity"]', '25');
    expect(parseStroke(emitted(wrapper).at(-1)!)?.opacity).toBe(25);
  });

  it('edits from the inherited stroke, and sets none or clears it with None', async () => {
    const env = setupWidgets();
    wrapper = mountWidget(StrokeWidget, env, { props: baseProps('stroke', { scope: { bp: 'md', state: null }, inherited: { value: BOTTOM, from: 'base' } }) });

    await type(wrapper, '[data-side="bottom"]', '1');
    expect(emitted(wrapper).at(-1)).toBe(`0px_-1px_0px_0px_${NAVY}`);
    await wrapper.get('[data-value="none"]').trigger('click');
    expect(emitted(wrapper).at(-1)).toBe('none');

    await wrapper.setProps({ value: 'none' });
    await wrapper.get('[data-value="none"]').trigger('click');
    expect(emitted(wrapper).at(-1)).toBeNull();
  });

  it('disables every control while read-only', () => {
    const env = setupWidgets({ canEdit: false });
    wrapper = mountWidget(StrokeWidget, env, { props: baseProps('stroke', { value: BOTTOM }) });

    expect(wrapper.findAll('button, input').every((control) => control.attributes('disabled') !== undefined)).toBe(true);
  });
});
