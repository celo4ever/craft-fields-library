import { onBeforeUnmount, onMounted } from 'vue';

/** The editor-wide shortcuts (E80, N1). */
export type ShortcutAction = 'save' | 'undo' | 'redo';

/** The KeyboardEvent fields shortcutFor reads. */
export interface ShortcutKeyEvent {
  readonly key: string;
  readonly code?: string;
  readonly metaKey: boolean;
  readonly ctrlKey: boolean;
  readonly altKey: boolean;
  readonly shiftKey: boolean;
  readonly target: EventTarget | null;
}

const TEXT_INPUT_TYPES = new Set(['text', 'search', 'url', 'tel', 'email', 'password', 'number', 'date', 'datetime-local', 'month', 'time', 'week']);

/**
 * @pre none.
 * @post Returns true when target edits text with its own native undo: a textarea, a text-like input, or a
 *       contenteditable element.
 */
export function isTextInput(target: EventTarget | null): boolean {
  if (typeof Element === 'undefined' || !(target instanceof Element)) {
    return false;
  }
  const tag = target.tagName.toLowerCase();
  if (tag === 'textarea') {
    return true;
  }
  if (tag === 'input') {
    return TEXT_INPUT_TYPES.has(((target as HTMLInputElement).type || 'text').toLowerCase());
  }
  return target.closest('[contenteditable=""], [contenteditable="true"], [contenteditable="plaintext-only"]') !== null;
}

/**
 * @pre none.
 * @post Returns the Latin letter the event types, lower-cased: from `key`, or from `code` (`KeyZ`) when
 *       the layout types no Latin letter; null otherwise.
 */
function letterOf(event: ShortcutKeyEvent): string | null {
  if (/^[a-z]$/i.test(event.key)) {
    return event.key.toLowerCase();
  }
  const match = /^Key([A-Z])$/.exec(event.code ?? '');
  return match?.[1]?.toLowerCase() ?? null;
}

/**
 * @pre none.
 * @post Returns the shortcut the event triggers, or null:
 *       - Cmd/Ctrl+S → save, from anywhere (Shift and Alt excluded);
 *       - Cmd/Ctrl+Z → undo; Cmd/Ctrl+Shift+Z or Ctrl+Y → redo;
 *       - undo and redo never fire while the focus is in a text input, which keeps its native undo;
 *       - Alt combinations (AltGr) never trigger.
 */
export function shortcutFor(event: ShortcutKeyEvent): ShortcutAction | null {
  const mod = event.metaKey || event.ctrlKey;
  if (!mod || event.altKey) {
    return null;
  }
  const letter = letterOf(event);
  if (letter === 's') {
    return event.shiftKey ? null : 'save';
  }
  const undoRedo = letter === 'z' ? (event.shiftKey ? 'redo' : 'undo') : letter === 'y' && event.ctrlKey && !event.shiftKey ? 'redo' : null;
  if (undoRedo === null || isTextInput(event.target)) {
    return null;
  }
  return undoRedo;
}

/**
 * @pre none.
 * @post The focused text input, when there is one, has lost the focus: a field that commits on blur (an exact
 *       value, a draft) has committed what it holds before a save reads the state.
 */
export function commitFocusedField(): void {
  const active = typeof document === 'undefined' ? null : document.activeElement;
  if (active instanceof HTMLElement && isTextInput(active)) {
    active.blur();
  }
}

/**
 * @pre none.
 * @post Returns true while a modal dialog is shown: a rendered element marked `aria-modal="true"`, as the editor's
 *       ModalDialog and Craft's modals are (a closed Craft modal keeps the mark, hidden).
 */
export function modalOpen(): boolean {
  if (typeof document === 'undefined') {
    return false;
  }
  return [...document.querySelectorAll('[aria-modal="true"]')].some((dialog) => dialog.checkVisibility());
}

/** What each shortcut does. */
export type ShortcutHandlers = Readonly<Record<ShortcutAction, () => void>>;

/**
 * @pre none.
 * @post Returns the keydown listener that runs the matching handler and prevents the browser default
 *       (Save page, the browser's own undo) for a matched shortcut; a save first commits the focused field
 *       (commitFocusedField()). While a modal dialog is open (modalOpen()) no handler runs: the page under it
 *       waits for its answer.
 */
export function shortcutListener(handlers: ShortcutHandlers): (event: KeyboardEvent) => void {
  return (event: KeyboardEvent) => {
    const action = shortcutFor(event);
    if (action === null) {
      return;
    }
    event.preventDefault();
    if (modalOpen()) {
      return;
    }
    if (action === 'save') {
      commitFocusedField();
    }
    handlers[action]();
  };
}

/**
 * Composable: binds the editor shortcuts to target for the component's lifetime.
 *
 * @pre called in a component's setup.
 * @post While the component is mounted, keydown on target (default window) runs handlers through
 *       shortcutListener; the listener is removed on unmount.
 */
export function useEditorShortcuts(handlers: ShortcutHandlers, target: () => EventTarget = () => window): void {
  const listener = shortcutListener(handlers) as EventListener;
  onMounted(() => target().addEventListener('keydown', listener));
  onBeforeUnmount(() => target().removeEventListener('keydown', listener));
}
