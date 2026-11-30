/** Immutable snapshots with structural sharing, for history entries and the store's settings. */

/**
 * @pre none.
 * @post Returns true for a non-null object that is not an array.
 */
function isPlainObject(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/**
 * @pre none.
 * @post Returns true when a and b are equal JSON values; object key order counts, since it is part of the
 *       canonical form.
 */
export function deepEqual(a: unknown, b: unknown): boolean {
  if (a === b) {
    return true;
  }
  if (Array.isArray(a) && Array.isArray(b)) {
    return a.length === b.length && a.every((item, i) => deepEqual(item, b[i]));
  }
  if (isPlainObject(a) && isPlainObject(b)) {
    const keysA = Object.keys(a);
    const keysB = Object.keys(b);
    return keysA.length === keysB.length && keysA.every((key, i) => key === keysB[i] && deepEqual(a[key], b[key]));
  }
  return false;
}

/**
 * @pre prev and next are JSON values (plain objects, arrays, primitives).
 * @post Returns a value deep-equal to next (key order included) that reuses every subtree of prev equal to
 *       the corresponding subtree of next; returns prev itself when the whole values are equal.
 */
export function share<T>(prev: unknown, next: T): T {
  if (prev === next) {
    return next;
  }
  if (Array.isArray(prev) && Array.isArray(next)) {
    const items = next.map((item, i) => share(prev[i], item));
    const same = items.length === prev.length && items.every((item, i) => item === prev[i]);
    return (same ? prev : items) as T;
  }
  if (isPlainObject(prev) && isPlainObject(next)) {
    const prevKeys = Object.keys(prev);
    const nextKeys = Object.keys(next);
    const out: Record<string, unknown> = {};
    let same = prevKeys.length === nextKeys.length;
    nextKeys.forEach((key, i) => {
      const child = share(Object.hasOwn(prev, key) ? prev[key] : undefined, next[key]);
      out[key] = child;
      if (!same || prevKeys[i] !== key || child !== prev[key]) {
        same = false;
      }
    });
    return (same ? prev : out) as T;
  }
  return next;
}

/**
 * @pre value is a JSON value without cycles.
 * @post value and every object and array inside it are frozen; returns value.
 */
export function deepFreeze<T>(value: T): T {
  if (typeof value === 'object' && value !== null && !Object.isFrozen(value)) {
    Object.freeze(value);
    for (const child of Object.values(value)) {
      deepFreeze(child);
    }
  }
  return value;
}

/**
 * @pre value is a JSON value.
 * @post Returns a deep mutable copy of value.
 */
export function cloneJson<T>(value: T): T {
  return value === undefined ? value : (JSON.parse(JSON.stringify(value)) as T);
}
