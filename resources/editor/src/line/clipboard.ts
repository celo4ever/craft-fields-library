/**
 * Copying text for a person (the report for Claude Code, the commands that import a set): the browser's
 * clipboard, which a page may be refused (an insecure origin, a denied permission). The caller then shows the
 * text to copy by hand (CopyFallback.vue).
 */

/** The part of the browser's Clipboard the pages use. */
export interface ClipboardLike {
  writeText(text: string): Promise<void>;
}

/** Where the clipboard comes from, behind an object so tests can replace it. */
export const clipboard = {
  /**
   * @pre none.
   * @post Returns the browser's clipboard, or null when the page has none.
   */
  get(): ClipboardLike | null {
    return typeof navigator !== 'undefined' && navigator.clipboard !== undefined ? navigator.clipboard : null;
  },
};

/**
 * @pre none.
 * @post Resolves to true when text is on the clipboard, false when the page has no clipboard or the browser
 *       refused the write; never rejects.
 */
export async function copyText(text: string): Promise<boolean> {
  const target = clipboard.get();
  if (target === null) {
    return false;
  }
  try {
    await target.writeText(text);
    return true;
  } catch {
    return false;
  }
}
