// @vitest-environment happy-dom
import { afterEach, describe, expect, it } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import ModalDialog from '../../src/presets/ui/ModalDialog.vue';

// The modal dialog's focus trap. Safari's Tab, by default, skips links and buttons, so a trap that leaves Tab to the
// browser between its ends lets the focus leave the dialog there; the trap moves the focus itself on every Tab.

let wrapper: VueWrapper | undefined;

afterEach(() => {
  wrapper?.unmount();
  wrapper = undefined;
});

/**
 * @pre none.
 * @post Returns an open dialog in the document holding a field, a link and a button, after its Close button.
 */
async function openDialog(): Promise<VueWrapper> {
  wrapper = mount(ModalDialog, {
    props: { open: true, title: 'Rename' },
    slots: { default: '<input class="name" /><a class="help" href="/help">Help</a><button type="button" class="save">Save</button>' },
    attachTo: document.body,
  });
  await flushPromises();
  return wrapper;
}

/**
 * @pre dialog is open.
 * @post Presses Tab (Shift+Tab with back) on the focused element and returns whether the press was prevented.
 */
function tab(back = false): boolean {
  const event = new KeyboardEvent('keydown', { key: 'Tab', shiftKey: back, bubbles: true, cancelable: true });
  (document.activeElement ?? document.body).dispatchEvent(event);
  return event.defaultPrevented;
}

describe('the modal dialog keeps Tab inside on every press (WebKit, H-a11y-cp)', () => {
  it('moves the focus to the next control itself, links and buttons included, wrapping at the ends', async () => {
    const dialog = await openDialog();
    const at = () => (document.activeElement as HTMLElement | null)?.className ?? '';
    expect(at()).toContain('fl-pl-modal__close');

    expect(tab()).toBe(true);
    expect(at()).toBe('name');
    tab();
    expect(at()).toBe('help');
    tab();
    expect(at()).toBe('save');
    tab();
    expect(at()).toContain('fl-pl-modal__close');
    tab(true);
    expect(at()).toBe('save');
    expect(dialog.element.contains(document.activeElement)).toBe(true);
  });
});
