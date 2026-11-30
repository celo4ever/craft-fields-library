/** CSS length parsing for the widget previews. */

/** Root font size used to read `rem` brand values, the browser default the site keeps. */
export const ROOT_FONT_PX = 16;

/**
 * @pre none.
 * @post Returns the length in px of a plain `<n>px` or `<n>rem` value (rem at ROOT_FONT_PX), rounded to
 *       one decimal; null for anything else (clamp(), var(), missing).
 */
export function cssLengthPx(value: string | null | undefined): number | null {
  if (typeof value !== 'string') {
    return null;
  }
  const match = /^\s*(\d+(?:\.\d+)?|\.\d+)(px|rem)\s*$/.exec(value);
  if (match === null) {
    return null;
  }
  const n = Number(match[1]) * (match[2] === 'rem' ? ROOT_FONT_PX : 1);
  return Math.round(n * 10) / 10;
}
