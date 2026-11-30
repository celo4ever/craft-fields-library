import { tokensOf } from './hooks';

/**
 * The class a patch gives an element (P4-CONTRACTS §4.3 `patch`): the compiled tokens then the static
 * tokens, deduplicated, as `fl.attrs` builds it on the server (HtmlAttributes::classes). Tokens the runtime
 * (or a pinned preview state) changed since the last render or patch are carried over: a token it added
 * stays, a token it removed stays removed (FI §1.6 blocker 6). The next server render replaces the element
 * and drops this carry-over.
 *
 * @pre known is the token set the element had right after the last render or patch (static + compiled);
 *      current is its class now.
 * @post Returns `{tokens, known}`: the element's new class tokens, and the static + compiled set to keep as
 *       its next `known`.
 */
export function patchedClass(
  compiled: string,
  staticTokens: string,
  current: ReadonlyArray<string>,
  known: ReadonlySet<string>,
): { readonly tokens: string[]; readonly known: Set<string> } {
  const currentSet = new Set(current);
  const added = current.filter((token) => !known.has(token));
  const removed = new Set([...known].filter((token) => !currentSet.has(token)));
  const base = tokensOf(`${compiled} ${staticTokens}`);
  const next = base.filter((token) => !removed.has(token));
  for (const token of added) {
    if (!next.includes(token)) {
      next.push(token);
    }
  }
  return { tokens: next, known: new Set(base) };
}

/**
 * @pre none.
 * @post Returns the server class of a hooked element as the token set compiled + static (the comparison
 *       the reconcile check makes, P4-CONTRACTS §4.4).
 */
export function expectedTokens(compiled: string, staticTokens: string): Set<string> {
  return new Set(tokensOf(`${compiled} ${staticTokens}`));
}
