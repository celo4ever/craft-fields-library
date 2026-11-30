/**
 * The focus after an action on a line page (docs/figma/ASSEMBLY-LINE.md §9.24): an action re-renders the item, so
 * the control that acted may be gone or disabled. Every control of the page carries a `data-focus` key, on itself or
 * on the element around it (a SelectMenu's); the focus goes back to the same key, else to the nearest usable one after
 * it, else before it, else to `fallback`.
 */

/** What takes the focus inside an element that carries a key. */
const FOCUSABLE = 'button, input, select, textarea, a[href], [tabindex]';
import { nextTick } from 'vue';

/**
 * @pre root is the page's element (null: nothing to keep); fallback is a `data-focus` key in it.
 * @post Runs work; afterwards, when the focus was on a control inside root, it is back on that control's key, or,
 *       when the re-render removed or disabled it, on the nearest control after it in root's order (before it when
 *       none follows), or on the element whose key is fallback.
 */
export async function keepingFocus(root: HTMLElement | null, work: () => Promise<unknown>, fallback = 'problems'): Promise<void> {
  const active = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  const order = root === null ? [] : [...root.querySelectorAll<HTMLElement>('[data-focus]')].map((el) => el.dataset.focus ?? '');
  const key = active !== null && root?.contains(active) ? (active.closest<HTMLElement>('[data-focus]')?.dataset.focus ?? null) : null;
  await work();
  await nextTick();
  if (root === null || key === null) {
    return;
  }
  const usable = (focusKey: string): HTMLElement | null => {
    const holder = [...root.querySelectorAll<HTMLElement>('[data-focus]')].find((candidate) => candidate.dataset.focus === focusKey) ?? null;
    const el = holder === null || holder.matches(FOCUSABLE) ? holder : holder.querySelector<HTMLElement>(FOCUSABLE);
    return el !== null && !(el as HTMLButtonElement).disabled ? el : null;
  };
  const at = order.indexOf(key);
  const candidates = [key, ...order.slice(at + 1), ...order.slice(0, Math.max(at, 0)).reverse()];
  const target = candidates.map(usable).find((el) => el !== null) ?? root.querySelector<HTMLElement>(`[data-focus="${fallback}"]`);
  target?.focus();
}
