// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises } from '@vue/test-utils';
import { choiceGroups, flatChoices, labelFor, matchesQuery } from '../../src/picker/choices';
import { enhanceWrapper, readPickerData, startPickers, type PickerEnhancer } from '../../src/picker/enhance';
import type { PickerData } from '../../src/picker/types';

// The PresetField thumbnail combobox (P4-CONTRACTS §7.5; EI E94, Q28): it enhances the field's native
// select, which keeps the stored value and stays the no-JS fallback.

const LABELS = { none: 'Default', missing: 'Missing preset ({uid})', search: 'Search presets', empty: 'No presets match.', choose: 'Choose a preset', edit: 'Edit preset', default: 'Default' };
const UIDS = {
  imageLeft: '11111111-1111-4111-8111-111111111111',
  services: '22222222-2222-4222-8222-222222222222',
  card: '33333333-3333-4333-8333-333333333333',
  foreign: '44444444-4444-4444-8444-444444444444',
};

/**
 * @pre none.
 * @post Returns picker data for the content component (two variants), with value.
 */
function contentData(value: string | null = null, urls: PickerData['urls'] = { preview: 'https://cp.test/admin/fields-library/preview', editor: 'https://cp.test/admin/fields-library/presets' }): PickerData {
  return {
    component: 'content',
    value,
    grouped: true,
    missing: value !== null && !Object.values(UIDS).slice(0, 3).includes(value) ? value : null,
    fallback: UIDS.imageLeft,
    urls,
    labels: LABELS,
    options: [
      { uid: UIDS.imageLeft, name: 'Image Left', handle: 'image-left', variant: 'standard', variantLabel: 'Standard', isDefault: true },
      { uid: UIDS.services, name: 'Services', handle: 'services', variant: 'standard', variantLabel: 'Standard', isDefault: false },
      { uid: UIDS.card, name: 'Card', handle: 'card', variant: 'card', variantLabel: 'Card', isDefault: false },
    ],
  };
}

/**
 * @pre none.
 * @post Returns a PresetField wrapper as Craft renders it (the .select div around the select), appended to
 *       the body, with value selected.
 */
function fieldMarkup(data: PickerData, value = '', disabled = false): HTMLElement {
  const wrapper = document.createElement('div');
  wrapper.className = 'fl-preset-picker';
  wrapper.setAttribute('data-fl-preset-picker', JSON.stringify(data));
  const options = [`<option value="">None</option>`]
    .concat(value !== '' && !data.options.some((o) => o.uid === value) ? [`<option value="${value}">Missing preset (${value})</option>`] : [])
    .concat(data.options.map((o) => `<option value="${o.uid}">${o.name}</option>`));
  wrapper.innerHTML = `<div class="select"><select id="fields-fl_content_dropdown" name="fields[fl_content_dropdown]"${disabled ? ' disabled' : ''}>${options.join('')}</select></div>`;
  wrapper.querySelector('select')!.value = value;
  document.body.append(wrapper);
  return wrapper;
}

let enhancer: PickerEnhancer | null = null;

afterEach(() => {
  enhancer?.stop();
  enhancer = null;
  document.body.innerHTML = '';
});

describe('choices', () => {
  it('lists the default an empty value draws, then the presets by variant, and keeps a missing value selectable', () => {
    const data = contentData(UIDS.foreign);
    const groups = choiceGroups(data, UIDS.foreign, '');
    expect(groups.map((g) => [g.label, g.choices.map((c) => c.label)])).toEqual([
      ['', ['Default · Image Left', `Missing preset (${UIDS.foreign})`]],
      ['Standard', ['Image Left', 'Services']],
      ['Card', ['Card']],
    ]);
    expect(flatChoices(groups).map((c) => c.uid)).toEqual(['', UIDS.foreign, UIDS.imageLeft, UIDS.services, UIDS.card]);
  });

  it('names the empty row by the preset it draws, its thumbnail that preset\'s, or by the block preset for a style', () => {
    const style = { ...contentData(), fallback: null, labels: { ...LABELS, none: 'From the preset' } };
    expect(flatChoices(choiceGroups(contentData(), '', ''))[0]).toEqual({ uid: '', label: 'Default · Image Left', option: contentData().options[0] });
    expect(flatChoices(choiceGroups(style, '', ''))[0]).toEqual({ uid: '', label: 'From the preset', option: null });
    expect(labelFor(style, '')).toBe('From the preset');
  });

  it('searches names, handles and variant labels, without the empty row', () => {
    const data = contentData();
    expect(flatChoices(choiceGroups(data, '', 'serv')).map((c) => c.label)).toEqual(['Services']);
    expect(flatChoices(choiceGroups(data, '', 'card')).map((c) => c.label)).toEqual(['Card']);
    expect(flatChoices(choiceGroups(data, '', 'standard')).map((c) => c.label)).toEqual(['Image Left', 'Services']);
    expect(choiceGroups(data, '', 'zzz')).toEqual([]);
    expect(matchesQuery(data.options[0]!, '  IMAGE ')).toBe(true);
  });

  it('labels the current value', () => {
    const data = contentData();
    expect(labelFor(data, '')).toBe('Default · Image Left');
    expect(labelFor(data, UIDS.card)).toBe('Card');
    expect(labelFor(data, UIDS.foreign)).toBe(`Missing preset (${UIDS.foreign})`);
  });

  it('reads the wrapper JSON and ignores a malformed one', () => {
    const wrapper = document.createElement('div');
    wrapper.setAttribute('data-fl-preset-picker', JSON.stringify(contentData()));
    expect(readPickerData(wrapper)?.component).toBe('content');
    wrapper.setAttribute('data-fl-preset-picker', '{oops');
    expect(readPickerData(wrapper)).toBeNull();
    expect(enhanceWrapper(wrapper)).toBeNull();
  });
});

describe('the combobox', () => {
  it('shows an empty value as the default preset it draws: its name, its thumbnail and its edit link', async () => {
    const wrapper = fieldMarkup(contentData(), '');
    enhancer = startPickers(document.body);
    await flushPromises();
    const trigger = wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!;
    expect(trigger.textContent).toContain('Default · Image Left');
    expect(wrapper.querySelectorAll('.fl-pp__current-thumb [data-fl-thumb]')).toHaveLength(1);
    expect(wrapper.querySelector('[data-action="edit-preset"]')!.getAttribute('href')).toBe(`https://cp.test/admin/fields-library/presets/content/${UIDS.imageLeft}`);
  });

  it('opens the saved preset in the page its block sits on, and a newly chosen one alone', async () => {
    const wrapper = fieldMarkup({ ...contentData(UIDS.services), context: { value: 'entry:1', slot: '11' } }, UIDS.services);
    enhancer = startPickers(document.body);
    await flushPromises();
    const link = (): string => wrapper.querySelector('[data-action="edit-preset"]')!.getAttribute('href')!;
    expect(link()).toBe(`https://cp.test/admin/fields-library/presets/content/${UIDS.services}?context=entry%3A1&slot=11`);
    wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!.click();
    await flushPromises();
    wrapper.querySelector<HTMLElement>(`[role="option"][data-value="${UIDS.card}"]`)!.click();
    await flushPromises();
    expect(link()).toBe(`https://cp.test/admin/fields-library/presets/content/${UIDS.card}`);
  });

  it('puts a trigger in front of the hidden select, showing the current preset and an edit link', async () => {
    const wrapper = fieldMarkup(contentData(UIDS.services), UIDS.services);
    enhancer = startPickers(document.body);
    await flushPromises();
    const selectBox = wrapper.querySelector<HTMLElement>('.select')!;
    expect(selectBox.style.display).toBe('none');
    expect(wrapper.querySelector('select')!.getAttribute('name')).toBe('fields[fl_content_dropdown]');
    const trigger = wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!;
    expect(trigger.getAttribute('aria-haspopup')).toBe('listbox');
    expect(trigger.getAttribute('aria-expanded')).toBe('false');
    expect(trigger.textContent).toContain('Services');
    expect(trigger.textContent).toContain('Standard');
    expect(wrapper.querySelector('[data-action="edit-preset"]')!.getAttribute('href')).toBe(`https://cp.test/admin/fields-library/presets/content/${UIDS.services}`);
  });

  it('opens on ArrowDown with the search focused, filters, and picks with the keyboard, updating the select', async () => {
    const wrapper = fieldMarkup(contentData(), '');
    enhancer = startPickers(document.body);
    await flushPromises();
    const select = wrapper.querySelector('select')!;
    const changes = vi.fn();
    const inputs = vi.fn();
    select.addEventListener('change', changes);
    select.addEventListener('input', inputs);
    const trigger = wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!;
    trigger.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    await flushPromises();

    const search = wrapper.querySelector<HTMLInputElement>('input[data-field="picker-search"]')!;
    expect(trigger.getAttribute('aria-expanded')).toBe('true');
    expect(document.activeElement).toBe(search);
    expect(search.getAttribute('role')).toBe('combobox');
    const listbox = wrapper.querySelector('[role="listbox"]')!;
    expect(listbox.querySelectorAll('[role="option"]')).toHaveLength(4);
    expect([...listbox.querySelectorAll('[role="group"]')].map((g) => g.querySelector('[role="presentation"]')!.textContent)).toEqual(['Standard', 'Card']);
    expect(listbox.querySelector('[aria-selected="true"]')!.getAttribute('data-value')).toBe('');

    search.value = 'ima';
    search.dispatchEvent(new Event('input'));
    await flushPromises();
    expect([...listbox.querySelectorAll('[role="option"]')].map((o) => o.getAttribute('data-value'))).toEqual([UIDS.imageLeft]);
    expect(search.getAttribute('aria-activedescendant')).toBe(listbox.querySelector('[role="option"]')!.id);
    search.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true }));
    await flushPromises();

    expect(select.value).toBe(UIDS.imageLeft);
    expect(changes).toHaveBeenCalledTimes(1);
    expect(inputs).toHaveBeenCalledTimes(1);
    expect(trigger.getAttribute('aria-expanded')).toBe('false');
    expect(document.activeElement).toBe(trigger);
    expect(trigger.textContent).toContain('Image Left');
  });

  it('moves with the arrows, picks with a click, and Escape closes without a change', async () => {
    const wrapper = fieldMarkup(contentData(), '');
    enhancer = startPickers(document.body);
    await flushPromises();
    const select = wrapper.querySelector('select')!;
    const trigger = wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!;
    trigger.click();
    await flushPromises();
    const search = wrapper.querySelector<HTMLInputElement>('input[data-field="picker-search"]')!;
    search.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    search.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true }));
    await flushPromises();
    const active = wrapper.querySelector('#' + CSS.escape(search.getAttribute('aria-activedescendant')!))!;
    expect(active.getAttribute('data-value')).toBe(UIDS.services);
    search.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await flushPromises();
    expect(select.value).toBe('');
    expect(trigger.getAttribute('aria-expanded')).toBe('false');

    trigger.click();
    await flushPromises();
    wrapper.querySelector<HTMLElement>(`[role="option"][data-value="${UIDS.card}"]`)!.click();
    await flushPromises();
    expect(select.value).toBe(UIDS.card);
  });

  it('keeps a missing value, and loads thumbnails only once opened and only with a preview URL', async () => {
    const wrapper = fieldMarkup(contentData(UIDS.foreign), UIDS.foreign);
    enhancer = startPickers(document.body);
    await flushPromises();
    expect(wrapper.querySelector('[data-action="open-picker"]')!.textContent).toContain(`Missing preset (${UIDS.foreign})`);
    expect(wrapper.querySelectorAll('[data-fl-thumb]')).toHaveLength(0);
    wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!.click();
    await flushPromises();
    expect(wrapper.querySelectorAll('[role="option"] [data-fl-thumb]')).toHaveLength(4);

    const plain = fieldMarkup(contentData(null, { preview: null, editor: null }), UIDS.card);
    enhancer.scan();
    await flushPromises();
    plain.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!.click();
    await flushPromises();
    expect(plain.querySelectorAll('[data-fl-thumb]')).toHaveLength(0);
    expect(plain.querySelector('[data-action="edit-preset"]')).toBeNull();
  });

  it('is disabled when the select is (static views)', async () => {
    const wrapper = fieldMarkup(contentData(UIDS.card), UIDS.card, true);
    enhancer = startPickers(document.body);
    await flushPromises();
    const trigger = wrapper.querySelector<HTMLButtonElement>('[data-action="open-picker"]')!;
    expect(trigger.disabled).toBe(true);
    trigger.click();
    await flushPromises();
    expect(wrapper.querySelector<HTMLElement>('.fl-pp__popup')!.style.display).toBe('none');
  });

  it('follows changes made to the select from outside', async () => {
    const wrapper = fieldMarkup(contentData(UIDS.card), UIDS.card);
    enhancer = startPickers(document.body);
    await flushPromises();
    const select = wrapper.querySelector('select')!;
    select.value = UIDS.services;
    select.dispatchEvent(new Event('change'));
    await flushPromises();
    expect(wrapper.querySelector('[data-action="open-picker"]')!.textContent).toContain('Services');
  });

  it('enhances wrappers added later once, unmounts removed ones, and restores the selects on stop', async () => {
    enhancer = startPickers(document.body);
    const later = fieldMarkup(contentData(), '');
    await flushPromises();
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(later.querySelectorAll('[data-fl-picker]')).toHaveLength(1);
    expect(enhancer.scan()).toBe(0);
    expect(enhancer.apps.size).toBe(1);
    later.remove();
    enhancer.scan();
    expect(enhancer.apps.size).toBe(0);

    const kept = fieldMarkup(contentData(), '');
    enhancer.scan();
    enhancer.stop();
    expect(kept.querySelector<HTMLElement>('.select')!.style.display).toBe('');
    expect(kept.querySelector('[data-fl-picker]')).toBeNull();
  });
});
