/**
 * A style value read as one shape (P1 §1.4): a scalar is the value at `base`, so a reader walks a map of
 * style-map keys (`base`, `md`, `hover`, `md:hover`) to value keys whatever was stored.
 */
import type { StyleValue } from './types';

/**
 * @pre none.
 * @post Returns value as a key → value-key map: a scalar is `{base: value}`, nothing is `{}`; a map is itself.
 */
export function styleMap(value: StyleValue | null | undefined): Readonly<Record<string, string>> {
  if (value === null || value === undefined) {
    return {};
  }
  return typeof value === 'string' ? { base: value } : value;
}

/**
 * @pre none.
 * @post Returns the [key, value key] pairs of styleMap(value), in its order.
 */
export function styleEntries(value: StyleValue | null | undefined): Array<[string, string]> {
  return Object.entries(styleMap(value));
}
