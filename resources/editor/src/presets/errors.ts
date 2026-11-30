/** Mapping API error lists onto form fields (E3, N12: errors from the API shown at their field). */
import type { ApiMessage } from '../types/api';

/** Field name → messages, plus `other` for errors no field shows. */
export type FieldErrors<F extends string> = { readonly [K in F]: string[] } & { readonly other: string[] };

/**
 * @pre none.
 * @post Returns the messages of errors by field: an error whose path is a field name (or starts with
 *       '<field>.') goes to that field, every other one to `other`.
 */
export function splitErrors<F extends string>(errors: ReadonlyArray<ApiMessage>, fields: ReadonlyArray<F>): FieldErrors<F> {
  const out = { other: [] as string[] } as Record<string, string[]>;
  for (const field of fields) {
    out[field] = [];
  }
  for (const error of errors) {
    const field = fields.find((name) => error.path === name || error.path.startsWith(`${name}.`));
    out[field ?? 'other']!.push(error.message);
  }
  return out as FieldErrors<F>;
}
