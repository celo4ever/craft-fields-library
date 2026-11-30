/**
 * The registry's `match` patterns (P1 §1.3: valid JS RegExp sources), compiled once per source for every
 * reader: the compiler, the Advanced box's conflict check and the panel's Custom chips.
 */

const compiled = new Map<string, RegExp | null>();

/**
 * @pre none.
 * @post Returns the RegExp of source (cached), or null when it does not compile.
 */
export function registryPattern(source: string): RegExp | null {
  if (!compiled.has(source)) {
    let pattern: RegExp | null = null;
    try {
      pattern = new RegExp(source);
    } catch {
      pattern = null;
    }
    compiled.set(source, pattern);
  }
  return compiled.get(source) ?? null;
}
