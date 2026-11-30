// @vitest-environment happy-dom
import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import OptionField from '../../src/panels/OptionField.vue';
import { menuRows, pickMenu } from '../helpers/selectMenu';

// A style preset's icon option (button-style, link-style): its listed icons, or a drawing of its own that the Figma
// importer keeps in the preset (custom: 'svg'), which the field names «Custom icon» and draws beside the select.

const VALUES = [
  { value: 'none', label: 'None' },
  { value: 'arrow-right', label: 'Arrow →' },
  { value: 'arrow-up-right', label: 'Arrow ↗' },
  { value: 'chevron-right', label: 'Chevron ›' },
];
const ARROW = '<svg xmlns="http://www.w3.org/2000/svg" width="7" height="20" viewBox="0 0 7 20" aria-hidden="true" focusable="false"><path d="M1 13L6 8" stroke="currentColor"/></svg>';

describe('OptionField', () => {
  it('draws three choices or fewer as the style groups\' buttons, the value pressed, and emits another one picked (2026-11-28)', async () => {
    const values = [{ value: 'link', label: 'From a link' }, { value: 'delay', label: 'After a delay' }];
    const field = mount(OptionField, { props: { name: 'opens', label: 'Opens', value: 'link', values, disabled: false } });
    const buttons = field.findAll('[role="group"] button');
    expect(buttons.map((button) => [button.text(), button.attributes('aria-pressed'), button.classes('fl-cb')])).toEqual([['From a link', 'true', true], ['After a delay', 'false', true]]);
    await buttons[0]!.trigger('click');
    await buttons[1]!.trigger('click');
    expect(field.emitted('change')).toEqual([['delay']]);
  });

  it('names a custom icon «Custom icon» and draws it, and emits a listed value chosen over it', async () => {
    const field = mount(OptionField, { props: { name: 'icon', label: 'Icon', value: ARROW, values: VALUES, disabled: false, custom: 'svg' } });
    expect((await menuRows(field))[0]?.text).toBe('Custom icon');
    expect(field.get('[data-custom-icon]').html()).toContain('viewBox="0 0 7 20"');
    await pickMenu(field, 'arrow-right');
    expect(field.emitted('change')).toEqual([['arrow-right']]);
  });

  it('shows an unknown value as it is, with no drawing, when the option takes none of its own', async () => {
    const field = mount(OptionField, { props: { name: 'icon', label: 'Icon', value: ARROW, values: VALUES, disabled: false } });

    expect((await menuRows(field))[0]?.text).toBe(ARROW);
    expect(field.find('[data-custom-icon]').exists()).toBe(false);
  });
});
