// @vitest-environment happy-dom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { nextTick } from 'vue';
import SelectMenu from '../../src/presets/ui/SelectMenu.vue';
import type { SelectMenuOption } from '../../src/presets/ui/selectMenu';

let wrapper: VueWrapper | null = null;

afterEach(() => {
  wrapper?.unmount();
  wrapper = null;
  document.body.innerHTML = '';
});

const SIZES: ReadonlyArray<SelectMenuOption> = [
  { value: 'text-sm', label: 'Small', detail: '14px' },
  { value: 'h1--base', label: 'Base', detail: '40px', group: 'Heading 1' },
  { value: 'h1--lg', label: 'Desktop', detail: '56px', group: 'Heading 1' },
  { value: 'h2--base', label: 'Base', detail: '32px', group: 'Heading 2', disabled: true },
  { value: 'h2--lg', label: 'Desktop', detail: '40px', group: 'Heading 2' },
];

/**
 * @pre none.
 * @post Returns a SelectMenu mounted in the document with props, named by a label element of id «size-label».
 */
function mountMenu(props: Record<string, unknown> = {}): VueWrapper {
  const label = document.createElement('span');
  label.id = 'size-label';
  label.textContent = 'Text size';
  document.body.appendChild(label);
  return mount(SelectMenu, { attachTo: document.body, props: { modelValue: null, options: SIZES, labelledby: 'size-label', ...props } });
}

/**
 * @pre the menu is mounted.
 * @post Returns the trigger.
 */
function trigger(w: VueWrapper) {
  return w.get('button[data-select-trigger]');
}

/**
 * @pre the menu is open.
 * @post Returns the values of the listed rows, '' for the empty choice.
 */
function rows(w: VueWrapper): string[] {
  return w.findAll('[role="option"]').map((row) => row.attributes('data-value') ?? '');
}

/**
 * @pre the menu is open.
 * @post Returns the value of the row the active descendant names.
 */
function active(w: VueWrapper): string | undefined {
  const holder = w.find('[data-select-search]').exists() ? w.get('[data-select-search]') : w.get('[role="listbox"]');
  return w.find(`[id="${holder.attributes('aria-activedescendant')}"]`).attributes('data-value');
}

describe('SelectMenu: the trigger', () => {
  it('shows the chosen option with its detail and names itself by its label and its value', () => {
    wrapper = mountMenu({ modelValue: 'h1--lg' });
    const button = trigger(wrapper);
    expect(button.attributes('aria-haspopup')).toBe('listbox');
    expect(button.attributes('aria-expanded')).toBe('false');
    expect(button.attributes('data-selected')).toBe('h1--lg');
    expect(button.text()).toContain('Desktop');
    expect(button.text()).toContain('56px');
    const ids = (button.attributes('aria-labelledby') ?? '').split(' ');
    expect(ids[0]).toBe('size-label');
    expect(document.getElementById(ids[1]!)?.textContent).toContain('Desktop');
    expect(button.classes()).toContain('is-set');
    expect(wrapper.find('[role="listbox"]').exists(), 'rows exist only while open').toBe(false);
  });

  it('shows the empty choice while nothing is chosen, marked inherited when a value shows through', () => {
    wrapper = mountMenu({ emptyLabel: 'Base · 40px (inherited from Base)', inheritedValue: 'h1--base' });
    expect(trigger(wrapper).text()).toContain('inherited from Base');
    expect(trigger(wrapper).classes()).toContain('is-inherited');
    expect(trigger(wrapper).attributes('data-selected')).toBe('');
  });

  it('shows a placeholder while nothing is chosen and no row picks nothing', async () => {
    wrapper = mountMenu({ placeholder: 'Choose…' });
    expect(trigger(wrapper).text()).toBe('Choose…');
    expect(trigger(wrapper).classes()).not.toContain('is-set');
    await trigger(wrapper).trigger('click');
    expect(rows(wrapper)[0]).toBe('text-sm');
  });

  it('takes an aria-label when no label element names it', () => {
    wrapper = mount(SelectMenu, { attachTo: document.body, props: { modelValue: 'text-sm', options: SIZES, label: 'Zoom' } });
    const ids = (trigger(wrapper).attributes('aria-labelledby') ?? '').split(' ');
    expect(ids.map((id) => document.getElementById(id)?.textContent?.trim())).toEqual(['Zoom', 'Small 14px']);
  });

  it('does not open while disabled', async () => {
    wrapper = mountMenu({ disabled: true });
    expect(trigger(wrapper).attributes('disabled')).toBeDefined();
    await trigger(wrapper).trigger('click');
    expect(wrapper.find('[role="listbox"]').exists()).toBe(false);
  });
});

describe('SelectMenu: the list', () => {
  it('lists the empty choice, then each heading\'s rows as a group, the chosen one selected and active', async () => {
    wrapper = mountMenu({ modelValue: 'h1--lg', emptyLabel: '—', inheritedValue: null });
    await trigger(wrapper).trigger('click');
    await flushPromises();
    expect(trigger(wrapper).attributes('aria-expanded')).toBe('true');
    expect(rows(wrapper)).toEqual(['', 'text-sm', 'h1--base', 'h1--lg', 'h2--base', 'h2--lg']);
    const group = wrapper.get('[role="group"]');
    expect(document.getElementById(group.attributes('aria-labelledby')!)?.textContent).toBe('Heading 1');
    expect(wrapper.get('[role="option"][data-value="h1--lg"]').attributes('aria-selected')).toBe('true');
    expect(wrapper.get('[role="option"][data-value="h2--base"]').attributes('aria-disabled')).toBe('true');
    expect(active(wrapper)).toBe('h1--lg');
    expect(document.activeElement).toBe(wrapper.get('[role="listbox"]').element);
  });

  it('marks the inherited row while nothing is chosen', async () => {
    wrapper = mountMenu({ emptyLabel: '—', inheritedValue: 'h1--base' });
    await trigger(wrapper).trigger('click');
    expect(wrapper.get('[role="option"][data-value="h1--base"]').classes()).toContain('is-inherited');
    expect(wrapper.get('[role="option"][data-value="h1--base"]').text()).toContain('inherited');
  });

  it('picks a row by click, emitting its value once and closing back to the trigger', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm', emptyLabel: '—' });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="option"][data-value="h1--lg"]').trigger('click');
    expect(wrapper.emitted('update:modelValue')).toEqual([['h1--lg']]);
    expect(wrapper.find('[role="listbox"]').exists()).toBe(false);
    expect(document.activeElement).toBe(trigger(wrapper).element);
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="option"][data-value=""]').trigger('click');
    expect(wrapper.emitted('update:modelValue')).toEqual([['h1--lg'], [null]]);
  });

  it('emits nothing for the chosen row or a disabled one', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="option"][data-value="text-sm"]').trigger('click');
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="option"][data-value="h2--base"]').trigger('click');
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
  });

  it('closes on a press outside, choosing nothing', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    await trigger(wrapper).trigger('click');
    document.body.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    await nextTick();
    expect(wrapper.find('[role="listbox"]').exists()).toBe(false);
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
  });
});

describe('SelectMenu: the top layer', () => {
  it('opens its popup as a manual popover, shown before it is placed, so no transformed ancestor (Craft\'s slideout) moves it', async () => {
    const shownAt: string[] = [];
    const showPopover = vi.fn(function (this: HTMLElement) {
      shownAt.push(this.getAttribute('style') ?? '');
    });
    Object.defineProperty(HTMLElement.prototype, 'showPopover', { value: showPopover, configurable: true });
    try {
      wrapper = mountMenu({ modelValue: 'text-sm' });
      await trigger(wrapper).trigger('click');
      await flushPromises();
      const popup = wrapper.get('.fl-sm__popup');

      expect(popup.attributes('popover')).toBe('manual');
      expect(showPopover).toHaveBeenCalledTimes(1);
      expect(shownAt[0]).toContain('visibility: hidden');
      expect(popup.attributes('style')).toContain('top:');
    } finally {
      delete (HTMLElement.prototype as { showPopover?: unknown }).showPopover;
    }
  });

  it('opens in place where the browser has no popovers', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    await trigger(wrapper).trigger('click');
    await flushPromises();

    expect(wrapper.get('.fl-sm__popup').attributes('style')).toContain('top:');
    expect(wrapper.find('[role="listbox"]').exists()).toBe(true);
  });
});

describe('SelectMenu: the keyboard', () => {
  it('opens from the trigger with the arrows, and leaves Enter and Space to the button, whose press opens it', async () => {
    for (const key of ['ArrowDown', 'ArrowUp']) {
      wrapper = mountMenu({ modelValue: 'h1--base' });
      await trigger(wrapper).trigger('keydown', { key });
      expect(wrapper.find('[role="listbox"]').exists(), key).toBe(true);
      wrapper.unmount();
    }
    wrapper = mountMenu({ modelValue: 'h1--base' });
    for (const key of ['Enter', ' ']) {
      const event = new KeyboardEvent('keydown', { key, cancelable: true, bubbles: true });
      trigger(wrapper).element.dispatchEvent(event);
      expect(event.defaultPrevented, key).toBe(false);
    }
  });

  it('moves with the arrows past disabled rows, by a page and to the ends, and picks with Enter', async () => {
    wrapper = mountMenu({ modelValue: 'h1--lg' });
    await trigger(wrapper).trigger('click');
    const list = wrapper.get('[role="listbox"]');
    await list.trigger('keydown', { key: 'ArrowDown' });
    expect(active(wrapper)).toBe('h2--lg');
    await list.trigger('keydown', { key: 'Home' });
    expect(active(wrapper)).toBe('text-sm');
    await list.trigger('keydown', { key: 'PageDown' });
    expect(active(wrapper)).toBe('h2--lg');
    await list.trigger('keydown', { key: 'End' });
    await list.trigger('keydown', { key: 'ArrowUp' });
    expect(active(wrapper)).toBe('h1--lg');
    await list.trigger('keydown', { key: 'ArrowUp' });
    await list.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('update:modelValue')).toEqual([['h1--base']]);
    expect(document.activeElement).toBe(trigger(wrapper).element);
  });

  it('closes with Escape back to the trigger, choosing nothing, and keeps the key from the editor', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    let reached = false;
    document.addEventListener('keydown', () => (reached = true), { once: true });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="listbox"]').trigger('keydown', { key: 'ArrowDown' });
    await wrapper.get('[role="listbox"]').trigger('keydown', { key: 'Escape' });
    expect(wrapper.find('[role="listbox"]').exists()).toBe(false);
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    expect(document.activeElement).toBe(trigger(wrapper).element);
    expect(reached).toBe(false);
  });

  it('picks the active row with Tab', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="listbox"]').trigger('keydown', { key: 'ArrowDown' });
    await wrapper.get('[role="listbox"]').trigger('keydown', { key: 'Tab' });
    expect(wrapper.emitted('update:modelValue')).toEqual([['h1--base']]);
    expect(wrapper.find('[role="listbox"]').exists()).toBe(false);
  });

  it('jumps to the row whose label starts with what is typed', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[role="listbox"]').trigger('keydown', { key: 'd' });
    expect(active(wrapper)).toBe('h1--lg');
    await wrapper.get('[role="listbox"]').trigger('keydown', { key: 'e' });
    expect(active(wrapper)).toBe('h1--lg');
  });
});

describe('SelectMenu: search', () => {
  const many: SelectMenuOption[] = Array.from({ length: 11 }, (_, i) => ({ value: `v${i}`, label: `Value ${i}`, detail: `${i * 4}px` }));

  it('offers no search up to ten options', async () => {
    wrapper = mountMenu({ modelValue: null, options: many.slice(0, 10) });
    await trigger(wrapper).trigger('click');
    expect(wrapper.find('[data-select-search]').exists()).toBe(false);
  });

  it('puts a search box first from eleven options, which filters the rows and picks with Enter', async () => {
    wrapper = mountMenu({ modelValue: 'v0', options: many });
    await trigger(wrapper).trigger('click');
    await flushPromises();
    const search = wrapper.get('[data-select-search]');
    expect(search.attributes('role')).toBe('combobox');
    expect(search.attributes('aria-controls')).toBe(wrapper.get('[role="listbox"]').attributes('id'));
    expect(document.activeElement).toBe(search.element);
    await search.setValue('40px');
    expect(rows(wrapper)).toEqual(['v10']);
    expect(active(wrapper)).toBe('v10');
    await search.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('update:modelValue')).toEqual([['v10']]);
  });

  it('says so when nothing matches', async () => {
    wrapper = mountMenu({ modelValue: 'v0', options: many });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[data-select-search]').setValue('nothing');
    expect(rows(wrapper)).toEqual([]);
    expect(wrapper.get('[data-select-empty]').text()).toBe('No match');
  });
});

describe('SelectMenu: v-model', () => {
  it('shows a new value given from outside', async () => {
    wrapper = mountMenu({ modelValue: 'text-sm' });
    await wrapper.setProps({ modelValue: 'h2--lg' });
    expect(trigger(wrapper).attributes('data-selected')).toBe('h2--lg');
    expect(trigger(wrapper).text()).toContain('40px');
  });
});

describe('SelectMenu: swatches and strips', () => {
  const COLOURS: ReadonlyArray<SelectMenuOption> = [
    { value: 'ink', label: 'Text', detail: 'neutral / 800', group: 'Follows the background', swatch: 'var(--fl-ground-page-ink)' },
    ...['50', '100', '200', '300', '400', '500', '600', '700', '800', '900'].map((stop) => ({
      value: `primary-${stop}`,
      label: `primary / ${stop}`,
      detail: `#${stop.padStart(6, '0')}`,
      group: 'Primary',
      swatch: `var(--fl-primary-${stop})`,
      strip: true,
    })),
    { value: 'white/70', label: 'white/70', group: 'Fixed colours', swatch: 'color-mix(in oklab, #ffffff 70%, transparent)' },
  ];

  it('draws a chip before a row\'s label and on the trigger, the chosen option\'s or else the one showing through', async () => {
    wrapper = mountMenu({ modelValue: 'ink', options: COLOURS });
    expect(trigger(wrapper).get('[data-select-swatch]').attributes('style')).toContain('--fl-sm-swatch: var(--fl-ground-page-ink)');
    await wrapper.setProps({ modelValue: null, inheritedValue: 'white/70', emptyLabel: 'white/70 (inherited)' });
    expect(trigger(wrapper).classes()).toContain('is-inherited');
    expect(trigger(wrapper).get('[data-select-swatch]').attributes('style')).toContain('color-mix(in oklab, #ffffff 70%, transparent)');
    await trigger(wrapper).trigger('click');
    expect(wrapper.get('[role="option"][data-value="ink"] .fl-sm__swatch').attributes('style')).toContain('var(--fl-ground-page-ink)');
    await wrapper.setProps({ modelValue: null, inheritedValue: null, options: SIZES });
    expect(trigger(wrapper).find('[data-select-swatch]').exists()).toBe(false);
  });

  it('draws a heading of strips as a run of cells, each an option in the rows\' order, the heading naming the active cell, else the chosen one', async () => {
    wrapper = mountMenu({ modelValue: 'primary-600', options: COLOURS, emptyLabel: 'No colour' });
    await trigger(wrapper).trigger('click');
    await flushPromises();
    const cells = wrapper.findAll('.fl-sm__strip [role="option"]');
    expect(cells.map((cell) => cell.attributes('data-value'))).toEqual(COLOURS.filter((option) => option.strip).map((option) => option.value));
    expect(cells[0]!.attributes('aria-label')).toBe('primary / 50');
    expect(cells[6]!.attributes('aria-selected')).toBe('true');
    expect(rows(wrapper)).toEqual(['', 'ink', ...COLOURS.filter((option) => option.strip).map((option) => option.value), 'white/70']);
    const readout = wrapper.get('[data-select-readout]');
    expect(readout.text()).toBe('primary / 600 · #000600');
    await wrapper.get('[data-select-search]').trigger('keydown', { key: 'ArrowDown' });
    expect(active(wrapper)).toBe('primary-700');
    expect(readout.text()).toBe('primary / 700 · #000700');
    await wrapper.get('[data-select-search]').trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('update:modelValue')).toEqual([['primary-700']]);
  });

  it('lists a strip\'s matches as rows while searching', async () => {
    wrapper = mountMenu({ modelValue: null, options: COLOURS });
    await trigger(wrapper).trigger('click');
    await wrapper.get('[data-select-search]').setValue('600');
    expect(wrapper.find('.fl-sm__strip').exists()).toBe(false);
    expect(rows(wrapper)).toEqual(['primary-600']);
    expect(wrapper.get('[role="option"][data-value="primary-600"]').text()).toContain('primary / 600');
  });

  it('opens no taller than its maxHeight', async () => {
    wrapper = mountMenu({ modelValue: null, options: COLOURS, maxHeight: 420 });
    await trigger(wrapper).trigger('click');
    await flushPromises();
    expect(wrapper.get('.fl-sm__popup').attributes('style')).toContain('max-height: 420px');
  });
});
