// @vitest-environment happy-dom
import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { mount } from '@vue/test-utils';
import { type ShortcutKeyEvent, isTextInput, modalOpen, shortcutFor, shortcutListener, useEditorShortcuts } from '../../src/commands/shortcuts';

/**
 * @pre none.
 * @post Returns a key event with the given fields over neutral defaults.
 */
function key(fields: Partial<ShortcutKeyEvent>): ShortcutKeyEvent {
  return { key: '', metaKey: false, ctrlKey: false, altKey: false, shiftKey: false, target: document.body, ...fields };
}

describe('shortcutFor', () => {
  it('maps save, undo and redo with Cmd or Ctrl', () => {
    expect(shortcutFor(key({ key: 's', metaKey: true }))).toBe('save');
    expect(shortcutFor(key({ key: 'S', ctrlKey: true }))).toBe('save');
    expect(shortcutFor(key({ key: 'z', metaKey: true }))).toBe('undo');
    expect(shortcutFor(key({ key: 'Z', metaKey: true, shiftKey: true }))).toBe('redo');
    expect(shortcutFor(key({ key: 'z', ctrlKey: true, shiftKey: true }))).toBe('redo');
    expect(shortcutFor(key({ key: 'y', ctrlKey: true }))).toBe('redo');
  });

  it('ignores plain keys, Alt combinations, Cmd+Y and Shift+S', () => {
    expect(shortcutFor(key({ key: 'z' }))).toBeNull();
    expect(shortcutFor(key({ key: 'z', ctrlKey: true, altKey: true }))).toBeNull();
    expect(shortcutFor(key({ key: 'y', metaKey: true }))).toBeNull();
    expect(shortcutFor(key({ key: 's', metaKey: true, shiftKey: true }))).toBeNull();
  });

  it('reads the physical key when the layout types no Latin letter', () => {
    expect(shortcutFor(key({ key: 'я', code: 'KeyZ', ctrlKey: true }))).toBe('undo');
  });

  it('leaves undo and redo to text inputs, but saves from them', () => {
    const textarea = document.createElement('textarea');
    const text = document.createElement('input');
    const checkbox = document.createElement('input');
    checkbox.type = 'checkbox';
    const editable = document.createElement('div');
    editable.setAttribute('contenteditable', 'true');
    const inner = document.createElement('span');
    editable.append(inner);
    for (const target of [textarea, text, inner]) {
      expect(isTextInput(target)).toBe(true);
      expect(shortcutFor(key({ key: 'z', metaKey: true, target }))).toBeNull();
      expect(shortcutFor(key({ key: 'z', metaKey: true, shiftKey: true, target }))).toBeNull();
      expect(shortcutFor(key({ key: 's', metaKey: true, target }))).toBe('save');
    }
    expect(isTextInput(checkbox)).toBe(false);
    expect(shortcutFor(key({ key: 'z', metaKey: true, target: checkbox }))).toBe('undo');
  });
});

describe('modal dialogs', () => {
  it('wait the shortcuts while a modal dialog is shown, a hidden one aside', () => {
    const save = vi.fn();
    const undo = vi.fn();
    const listener = shortcutListener({ save, undo, redo: vi.fn() });
    const dialog = document.createElement('div');
    dialog.setAttribute('role', 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    document.body.append(dialog);
    try {
      expect(modalOpen()).toBe(true);
      const blocked = new KeyboardEvent('keydown', { key: 's', metaKey: true, cancelable: true });
      listener(blocked);
      listener(new KeyboardEvent('keydown', { key: 'z', metaKey: true }));
      expect(blocked.defaultPrevented, 'the browser does not save the page either').toBe(true);
      expect([save, undo].map((handler) => handler.mock.calls.length)).toEqual([0, 0]);
      // Craft hides a closed modal and keeps its aria-modal.
      dialog.style.display = 'none';
      expect(modalOpen()).toBe(false);
      listener(new KeyboardEvent('keydown', { key: 'z', metaKey: true }));
      expect(undo).toHaveBeenCalledOnce();
    } finally {
      dialog.remove();
    }
  });
});

describe('useEditorShortcuts', () => {
  it('binds keydown on window while mounted and prevents the default', () => {
    const save = vi.fn();
    const undo = vi.fn();
    const redo = vi.fn();
    const wrapper = mount(
      defineComponent({
        setup() {
          useEditorShortcuts({ save, undo, redo });
          return () => h('div');
        },
      }),
    );
    const event = new KeyboardEvent('keydown', { key: 's', metaKey: true, cancelable: true });
    window.dispatchEvent(event);
    expect(save).toHaveBeenCalledOnce();
    expect(event.defaultPrevented).toBe(true);
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'z', ctrlKey: true }));
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'y', ctrlKey: true }));
    expect(undo).toHaveBeenCalledOnce();
    expect(redo).toHaveBeenCalledOnce();
    wrapper.unmount();
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 's', metaKey: true }));
    expect(save).toHaveBeenCalledOnce();
  });
});
