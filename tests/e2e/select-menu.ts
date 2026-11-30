import type { Locator } from '@playwright/test';

// Choosing in the plugin's select (resources/editor/src/presets/ui/SelectMenu.vue) as a person does: its trigger
// shows the value it holds (`data-selected`), a click opens its listbox, a click on a row picks it.

/**
 * @pre target is a SelectMenu's trigger (its id) or an element holding one (its root, by `data-field`).
 * @post Returns the trigger.
 */
export function triggerOf(target: Locator): Locator {
  return target.locator('xpath=self::*[@data-select-trigger] | .//*[@data-select-trigger]').first();
}

/**
 * @pre target is as triggerOf() takes it, with a row of value (null: the empty choice).
 * @post The listbox was opened and that row clicked.
 */
export async function pick(target: Locator, value: string | null): Promise<void> {
  const trigger = triggerOf(target);
  if ((await trigger.getAttribute('aria-expanded')) !== 'true') {
    await trigger.click();
  }
  await trigger.locator('xpath=ancestor::*[@data-select-menu][1]').locator(`[role="option"][data-value="${value ?? ''}"]`).click();
}

/**
 * @pre target is as triggerOf() takes it.
 * @post Returns the values of its rows ('' for the empty choice), the listbox closed again.
 */
export async function rows(target: Locator): Promise<string[]> {
  const trigger = triggerOf(target);
  await trigger.click();
  const values = await trigger.locator('xpath=ancestor::*[@data-select-menu][1]').locator('[role="option"]').evaluateAll((els) => els.map((el) => el.getAttribute('data-value') ?? ''));
  await trigger.page().keyboard.press('Escape');
  return values;
}
