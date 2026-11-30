/**
 * Driving a SelectMenu (presets/ui/SelectMenu.vue) in a test as a person does: its trigger shows the chosen value
 * (`data-selected`, '' for none), a click opens its listbox, a click on a row picks it.
 */
import { type BaseWrapper, type DOMWrapper, flushPromises } from '@vue/test-utils';

/** A wrapper holding one SelectMenu, or the menu's own root. */
type Holder = Pick<BaseWrapper<Node>, 'find' | 'findAll'>;

/**
 * @pre holder holds a SelectMenu.
 * @post Returns its trigger.
 */
export function menuTrigger(holder: Holder): DOMWrapper<Element> {
  return holder.find('[data-select-trigger]') as DOMWrapper<Element>;
}

/**
 * @pre holder holds a SelectMenu.
 * @post Returns the value it shows, null for the empty choice.
 */
export function menuValue(holder: Holder): string | null {
  const value = menuTrigger(holder).attributes('data-selected') ?? '';
  return value === '' ? null : value;
}

/**
 * @pre holder holds a SelectMenu.
 * @post Its listbox is open.
 */
export async function openMenu(holder: Holder): Promise<void> {
  if (menuTrigger(holder).attributes('aria-expanded') !== 'true') {
    await menuTrigger(holder).trigger('click');
  }
}

/**
 * @pre holder holds a SelectMenu with a row of value (null: the empty choice).
 * @post The row was clicked, so its value was emitted when it differs from the chosen one.
 */
export async function pickMenu(holder: Holder, value: string | null): Promise<void> {
  await openMenu(holder);
  await holder.find(`[role="option"][data-value="${CSS.escape(value ?? '')}"]`).trigger('click');
}

/** One row of an open SelectMenu as a person reads it. */
export interface MenuRowText {
  readonly value: string | null;
  readonly text: string;
  readonly group: string | null;
}

/**
 * @pre holder holds a SelectMenu.
 * @post Returns its rows in order, each with its text (label and detail) and its heading; the list is left open.
 */
export async function menuRows(holder: Holder): Promise<MenuRowText[]> {
  await openMenu(holder);
  return holder.findAll('[role="option"]').map((row) => {
    const group = row.element.closest('[role="group"]');
    const heading = group === null ? null : (row.element.ownerDocument.getElementById(group.getAttribute('aria-labelledby') ?? '')?.textContent ?? null);
    const value = row.attributes('data-value') ?? '';
    return { value: value === '' ? null : value, text: row.findAll('.fl-sm__label, .fl-sm__detail').map((part) => part.text()).join(' · '), group: heading };
  });
}

/**
 * @pre holder holds a SelectMenu attached to the document.
 * @post Returns the trigger's accessible name parts: the texts of the elements its aria-labelledby names, in order
 *       (its label, then the value it shows).
 */
export function menuName(holder: Holder): string[] {
  const trigger = menuTrigger(holder).element;
  return (trigger.getAttribute('aria-labelledby') ?? '').split(' ').map((id) => trigger.ownerDocument.getElementById(id)?.textContent?.trim() ?? '');
}

/**
 * @pre el is a SelectMenu's root, its trigger, or an element holding one (null: none).
 * @post Returns its trigger, or null.
 */
export function triggerIn(el: Element | null): HTMLButtonElement | null {
  if (el === null) {
    return null;
  }
  return el.matches('[data-select-trigger]') ? (el as HTMLButtonElement) : el.querySelector<HTMLButtonElement>('[data-select-trigger]');
}

/**
 * @pre el is as triggerIn() takes it.
 * @post Returns the value its SelectMenu shows, null for the empty choice or no menu.
 */
export function selectedIn(el: Element | null): string | null {
  const value = triggerIn(el)?.getAttribute('data-selected') ?? '';
  return value === '' ? null : value;
}

/**
 * @pre el is as triggerIn() takes it, its SelectMenu rendered in the document.
 * @post Its listbox is open (and the popup settled).
 */
async function openIn(el: Element | null): Promise<HTMLElement> {
  const trigger = triggerIn(el);
  if (trigger === null) {
    throw new Error('No SelectMenu there');
  }
  if (trigger.getAttribute('aria-expanded') !== 'true') {
    trigger.click();
    await flushPromises();
  }
  return trigger.closest<HTMLElement>('[data-select-menu]')!;
}

/**
 * @pre el is as triggerIn() takes it, with a row of value (null: the empty choice).
 * @post That row was clicked, as a person picks it, and the page settled.
 */
export async function chooseIn(el: Element | null, value: string | null): Promise<void> {
  const root = await openIn(el);
  const row = root.querySelector<HTMLElement>(`[role="option"][data-value="${CSS.escape(value ?? '')}"]`);
  if (row === null) {
    throw new Error(`No row ${value ?? '(empty)'}`);
  }
  row.click();
  await flushPromises();
}

/**
 * @pre el is as triggerIn() takes it.
 * @post Returns its rows' values, texts (label, and detail after « · ») and headings, the list closed again.
 */
export async function rowsIn(el: Element | null): Promise<MenuRowText[]> {
  const root = await openIn(el);
  const rows = [...root.querySelectorAll<HTMLElement>('[role="option"]')].map((row) => {
    const group = row.closest('[role="group"]');
    return {
      value: row.getAttribute('data-value') || null,
      text: [...row.querySelectorAll('.fl-sm__label, .fl-sm__detail')].map((part) => part.textContent?.trim() ?? '').join(' · '),
      group: group === null ? null : (row.ownerDocument.getElementById(group.getAttribute('aria-labelledby') ?? '')?.textContent ?? null),
    };
  });
  root.querySelector('.fl-sm__popup')?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
  await flushPromises();
  return rows;
}

/**
 * @pre el is as triggerIn() takes it, attached to the document.
 * @post Returns the texts of the elements its trigger's aria-labelledby names: its label, then its value.
 */
export function nameIn(el: Element | null): string[] {
  const trigger = triggerIn(el);
  return (trigger?.getAttribute('aria-labelledby') ?? '').split(' ').map((id) => trigger?.ownerDocument.getElementById(id)?.textContent?.trim() ?? '');
}
