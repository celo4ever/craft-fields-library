/**
 * The source view (E73, Q18): the production markup of the last server render, without the preview-only
 * editor hooks, and a small HTML tokenizer for highlighting (no Prism dependency).
 */

/** The attributes the renderer adds in preview mode only (P4-CONTRACTS §4.2, HOOKS.md §1.5). */
export const EDITOR_HOOK_ATTRIBUTES: ReadonlyArray<string> = Object.freeze([
  'data-fl-node',
  'data-fl-static',
  'data-fl-component',
  'data-fl-preset',
  'data-fl-server',
  'data-fl-pinned',
]);

const HOOKS = new Set(EDITOR_HOOK_ATTRIBUTES);
const ATTRIBUTE_VALUE = String.raw`(?:"[^"]*"|'[^']*'|[^\s"'=<>\x60]+)`;
const START_TAG = String.raw`<[A-Za-z][^\s/>]*(?:\s+[^\s"'>/=]+(?:\s*=\s*${ATTRIBUTE_VALUE})?)*\s*/?>`;
const END_TAG = String.raw`</[A-Za-z][^\s>]*\s*>`;

/** One attribute of a start tag, with the whitespace before it. */
interface TagAttribute {
  readonly space: string;
  readonly name: string;
  /** The `=` with its surrounding whitespace, or '' for a bare attribute. */
  readonly assign: string;
  readonly value: string;
}

/** A start or end tag split into its parts; joining them in order gives the tag back. */
interface ScannedTag {
  /** `<` or `</`. */
  readonly open: string;
  readonly name: string;
  readonly attributes: ReadonlyArray<TagAttribute>;
  /** Text between the last attribute and the end that is not an attribute (normally ''). */
  readonly leftover: string;
  /** The whitespace before the end. */
  readonly space: string;
  /** `>` or `/>`. */
  readonly close: string;
}

/**
 * @pre tag matches START_TAG or END_TAG.
 * @post Returns its parts, or null when it has no tag name.
 */
function scanTag(tag: string): ScannedTag | null {
  const head = /^(<\/?)([^\s/>]+)/.exec(tag);
  if (head === null) {
    return null;
  }
  let rest = tag.slice(head[0].length);
  const end = /(\s*)(\/?>)$/.exec(rest);
  rest = end === null ? rest : rest.slice(0, rest.length - end[0].length);
  const pattern = new RegExp(String.raw`(\s+)([^\s"'>/=]+)(?:(\s*=\s*)(${ATTRIBUTE_VALUE}))?`, 'y');
  const attributes: TagAttribute[] = [];
  let position = 0;
  let match: RegExpExecArray | null;
  while ((match = pattern.exec(rest)) !== null) {
    position = pattern.lastIndex;
    attributes.push({ space: match[1] ?? '', name: match[2] ?? '', assign: match[3] ?? '', value: match[4] ?? '' });
  }
  return {
    open: head[1] ?? '<',
    name: head[2] ?? '',
    attributes,
    leftover: rest.slice(position),
    space: end?.[1] ?? '',
    close: end?.[2] ?? '',
  };
}

/**
 * @pre html is markup as the preview renders it.
 * @post Returns html with every editor hook attribute removed from its start tags; text, comments, other
 *       attributes (including values that merely mention a hook) and all whitespace elsewhere are
 *       byte-identical.
 */
export function stripEditorHooks(html: string): string {
  return html.replace(new RegExp(START_TAG, 'g'), (tag) => {
    const scanned = scanTag(tag);
    if (scanned === null || !scanned.attributes.some((attribute) => HOOKS.has(attribute.name.toLowerCase()))) {
      return tag;
    }
    const kept = scanned.attributes
      .filter((attribute) => !HOOKS.has(attribute.name.toLowerCase()))
      .map((attribute) => `${attribute.space}${attribute.name}${attribute.assign}${attribute.value}`)
      .join('');
    return `${scanned.open}${scanned.name}${kept}${scanned.leftover}${scanned.space}${scanned.close}`;
  });
}

/** Token kinds of the highlighter. */
export type HtmlTokenKind = 'text' | 'comment' | 'doctype' | 'punct' | 'tag' | 'attr' | 'value' | 'entity' | 'space';

/** One highlighted run of the source. */
export interface HtmlToken {
  readonly kind: HtmlTokenKind;
  readonly text: string;
}

/**
 * @pre none.
 * @post Returns text split into `text` and `entity` tokens.
 */
function textTokens(text: string): HtmlToken[] {
  const tokens: HtmlToken[] = [];
  let last = 0;
  for (const match of text.matchAll(/&(?:#\d+|#x[\da-fA-F]+|[A-Za-z]\w*);/g)) {
    const index = match.index ?? 0;
    if (index > last) {
      tokens.push({ kind: 'text', text: text.slice(last, index) });
    }
    tokens.push({ kind: 'entity', text: match[0] });
    last = index + match[0].length;
  }
  if (last < text.length) {
    tokens.push({ kind: 'text', text: text.slice(last) });
  }
  return tokens;
}

/**
 * @pre tag matches START_TAG or END_TAG.
 * @post Returns its tokens: `<`/`</` and `>`/`/>` as punct, the name as tag, attribute names, `=` and
 *       values, and the whitespace between them.
 */
function tagTokens(tag: string): HtmlToken[] {
  const scanned = scanTag(tag);
  if (scanned === null) {
    return [{ kind: 'text', text: tag }];
  }
  const tokens: HtmlToken[] = [
    { kind: 'punct', text: scanned.open },
    { kind: 'tag', text: scanned.name },
  ];
  for (const attribute of scanned.attributes) {
    tokens.push({ kind: 'space', text: attribute.space }, { kind: 'attr', text: attribute.name });
    if (attribute.assign !== '') {
      tokens.push({ kind: 'punct', text: attribute.assign }, { kind: 'value', text: attribute.value });
    }
  }
  if (scanned.leftover !== '') {
    tokens.push({ kind: 'text', text: scanned.leftover });
  }
  if (scanned.space !== '') {
    tokens.push({ kind: 'space', text: scanned.space });
  }
  if (scanned.close !== '') {
    tokens.push({ kind: 'punct', text: scanned.close });
  }
  return tokens;
}

/**
 * A small HTML highlighter: enough structure for colouring the source view, never a parser.
 *
 * @pre none.
 * @post Returns tokens whose texts, concatenated, equal html exactly: comments, doctypes, start and end
 *       tags (split into punctuation, names, attributes and values), entities and text.
 */
export function tokenizeHtml(html: string): HtmlToken[] {
  const tokens: HtmlToken[] = [];
  const markup = new RegExp(String.raw`<!--[\s\S]*?(?:-->|$)|<![^>]*>?|${START_TAG}|${END_TAG}`, 'g');
  let last = 0;
  for (const match of html.matchAll(markup)) {
    const index = match.index ?? 0;
    if (index > last) {
      tokens.push(...textTokens(html.slice(last, index)));
    }
    const text = match[0];
    if (text.startsWith('<!--')) {
      tokens.push({ kind: 'comment', text });
    } else if (text.startsWith('<!')) {
      tokens.push({ kind: 'doctype', text });
    } else {
      tokens.push(...tagTokens(text));
    }
    last = index + text.length;
  }
  if (last < html.length) {
    tokens.push(...textTokens(html.slice(last)));
  }
  return tokens;
}
