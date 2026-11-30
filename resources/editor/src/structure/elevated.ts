import type { Result } from '../types/api';

/**
 * Craft's password prompt for an elevated session, as the CP page provides it on `window.Craft`: Structure mode's
 * create and apply write the site's files, so the server asks for one (docs/specs/STRUCTURE-MODE.md §5).
 */

/** The part of `Craft.elevatedSessionManager` the editor uses. */
interface ElevatedSessionManager {
  requireElevatedSession(onSuccess: () => void, onCancel: () => void): unknown;
}

/**
 * @pre none.
 * @post Resolves to true once the person has an elevated session (Craft asks for the password unless the session
 *       already is one), false when they cancel the prompt, and null on a page without Craft's manager.
 */
export function requireElevatedSession(): Promise<boolean | null> {
  const manager = (globalThis as { Craft?: { elevatedSessionManager?: Partial<ElevatedSessionManager> } }).Craft?.elevatedSessionManager;
  if (manager === undefined || typeof manager.requireElevatedSession !== 'function') {
    return Promise.resolve(null);
  }
  return new Promise((resolve) => {
    manager.requireElevatedSession!(
      () => resolve(true),
      () => resolve(false),
    );
  });
}

/**
 * @pre send posts a write the server may refuse with 403 `elevated_session`.
 * @post Resolves to send()'s result; when the server wants an elevated session, to the result of sending again once
 *       Craft's prompt is confirmed, or null when it is cancelled (nothing more sent). On a page without the prompt,
 *       the refusal as it came.
 */
export async function withElevatedSession<T, E>(send: () => Promise<Result<T, E>>): Promise<Result<T, E> | null> {
  const result = await send();
  if (result.ok || !result.errors.some((error) => error.code === 'elevated_session')) {
    return result;
  }
  const elevated = await requireElevatedSession();
  if (elevated === false) {
    return null;
  }
  return elevated === true ? send() : result;
}
