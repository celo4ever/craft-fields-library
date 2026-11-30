/**
 * Suggestions for the Advanced box (E46, E47): registry class tokens, typed with or without variant
 * prefixes (`md:`, `hover:`), and brand custom properties inside an open `var(`.
 */
import { splitTokens } from '../core/compile';
import { splitVariants } from '../core/extraConflicts';
import type { Display, EditorRegistry } from '../types/registry';
import { groupLabel } from '../widgets/labels';

/** The most suggestions shown at once (E46). */
export const SUGGEST_LIMIT = 30;

/** One class token of the registry vocabulary and the group it first appears in. */
export interface VocabularyEntry {
  readonly cls: string;
  readonly group: string;
  readonly label: string;
}

/** One suggestion: the text inserted, the text shown and its context (group label or token value). */
export interface Suggestion {
  readonly insert: string;
  readonly label: string;
  readonly detail: string;
}

/**
 * What is being completed: a class (`[start, end)` holds the whole token, `prefix` its variants) or a
 * brand token inside `var(` (`[start, end)` holds what follows `var(`).
 */
export interface SuggestTrigger {
  readonly kind: 'class' | 'token';
  readonly start: number;
  readonly end: number;
  readonly query: string;
  readonly prefix: string;
}

const vocabularies = new WeakMap<object, VocabularyEntry[]>();

/**
 * @pre none.
 * @post Returns every distinct class token of every registry group value (bundles split into tokens), in
 *       registry.order, each with its first group and that group's display label; memoized per registry.
 */
export function classVocabulary(registry: EditorRegistry, display: Display): ReadonlyArray<VocabularyEntry> {
  const cached = vocabularies.get(registry);
  if (cached !== undefined) {
    return cached;
  }
  const seen = new Map<string, VocabularyEntry>();
  const groups = [...registry.order, ...Object.keys(registry.groups).filter((group) => !registry.order.includes(group))];
  for (const group of groups) {
    const def = registry.groups[group];
    if (def === undefined) {
      continue;
    }
    const label = groupLabel(group, registry, display);
    for (const value of def.values) {
      for (const cls of splitTokens(value.class)) {
        if (!seen.has(cls)) {
          seen.set(cls, { cls, group, label });
        }
      }
    }
  }
  const list = [...seen.values()];
  vocabularies.set(registry, list);
  return list;
}

/**
 * @pre none.
 * @post Returns true for the characters that separate tokens.
 */
function isSpace(ch: string | undefined): boolean {
  return ch === undefined || /\s/.test(ch);
}

/**
 * @pre 0 <= cursor <= text.length.
 * @post Returns the start of the token the cursor ends (the index after the last whitespace before it).
 */
function tokenStart(text: string, cursor: number): number {
  let start = cursor;
  while (start > 0 && !isSpace(text[start - 1])) {
    start--;
  }
  return start;
}

/**
 * @pre none.
 * @post Returns the token's variant prefix (`md:hover:`, '' for none) and its utility.
 */
function prefixOf(token: string): { readonly prefix: string; readonly utility: string } {
  const { variants, utility } = splitVariants(token);
  return { prefix: variants.length === 0 ? '' : `${variants.join(':')}:`, utility };
}

/**
 * While typing (E46).
 *
 * @pre 0 <= cursor <= text.length.
 * @post Returns the trigger at the cursor: a `token` trigger when the text since the token start holds an
 *       unclosed `var(` (start right after it), else a `class` trigger over the typed part of the token
 *       (its variants as prefix, the rest as query); null when nothing has been typed since the last space.
 */
export function detectTrigger(text: string, cursor: number): SuggestTrigger | null {
  const start = tokenStart(text, cursor);
  const typed = text.slice(start, cursor);
  const open = typed.lastIndexOf('var(');
  if (open !== -1) {
    const after = typed.slice(open + 4);
    if (!after.includes(')')) {
      return { kind: 'token', start: start + open + 4, end: cursor, query: after, prefix: '' };
    }
  }
  if (typed === '') {
    return null;
  }
  const { prefix, utility } = prefixOf(typed);
  return { kind: 'class', start, end: cursor, query: utility, prefix };
}

/**
 * For a cursor moved without typing (click, arrow keys: E47).
 *
 * @pre 0 <= cursor <= text.length.
 * @post Returns a `class` trigger over the whole token under the cursor (both directions), or null when
 *       the cursor sits between tokens.
 */
export function triggerAtCursor(text: string, cursor: number): SuggestTrigger | null {
  if (isSpace(text[cursor - 1]) && isSpace(text[cursor])) {
    return null;
  }
  const start = tokenStart(text, cursor);
  let end = cursor;
  while (end < text.length && !isSpace(text[end])) {
    end++;
  }
  const { prefix, utility } = prefixOf(text.slice(start, end));
  return { kind: 'class', start, end, query: utility, prefix };
}

/**
 * @pre none.
 * @post Returns the order of two candidates for query q: prefix matches first, then alphabetical.
 */
function rank(a: string, b: string, q: string): number {
  const aStarts = a.toLowerCase().startsWith(q);
  const bStarts = b.toLowerCase().startsWith(q);
  if (aStarts !== bStarts) {
    return aStarts ? -1 : 1;
  }
  return a.localeCompare(b);
}

/**
 * @pre none.
 * @post Returns up to limit classes containing query (case-insensitive), prefix matches first then
 *       alphabetical, each inserted and shown with prefix in front; [] for an empty query.
 */
export function filterClasses(vocabulary: ReadonlyArray<VocabularyEntry>, query: string, prefix = '', limit = SUGGEST_LIMIT): Suggestion[] {
  const q = query.toLowerCase();
  if (q === '') {
    return [];
  }
  return vocabulary
    .filter((entry) => entry.cls.toLowerCase().includes(q))
    .sort((a, b) => rank(a.cls, b.cls, q))
    .slice(0, limit)
    .map((entry) => ({ insert: prefix + entry.cls, label: prefix + entry.cls, detail: entry.label }));
}

/**
 * @pre vars maps custom property names (`--fl-primary-500`) to values.
 * @post Returns up to limit `--fl-*` names whose bare name (without `--fl-`) contains query with any leading
 *       `--fl-` or `--` removed (case-insensitive), prefix matches first then alphabetical; every one for an
 *       empty query. Each is shown by its bare name with its value as detail.
 */
export function filterTokens(vars: Readonly<Record<string, string>>, query: string, limit = SUGGEST_LIMIT): Suggestion[] {
  const q = query.toLowerCase().replace(/^--(?:fl-)?/, '');
  return Object.keys(vars)
    .filter((name) => name.startsWith('--fl-'))
    .map((name) => ({ name, bare: name.slice(5) }))
    .filter(({ bare }) => q === '' || bare.toLowerCase().includes(q))
    .sort((a, b) => rank(a.bare, b.bare, q))
    .slice(0, limit)
    .map(({ name, bare }) => ({ insert: name, label: bare, detail: vars[name] ?? '' }));
}

/**
 * @pre trigger was computed on text.
 * @post Returns text with suggestion spliced over [trigger.start, trigger.end) and the caret after it. A
 *       token gets a closing `)` unless one already follows, the caret then landing after the `)`.
 */
export function acceptSuggestion(text: string, trigger: SuggestTrigger, suggestion: Suggestion): { readonly text: string; readonly caret: number } {
  let insertion = suggestion.insert;
  let offset = 0;
  if (trigger.kind === 'token') {
    const closed = text.charAt(trigger.end) === ')';
    insertion = closed ? suggestion.insert : `${suggestion.insert})`;
    offset = closed ? 1 : 0;
  }
  return { text: text.slice(0, trigger.start) + insertion + text.slice(trigger.end), caret: trigger.start + insertion.length + offset };
}
