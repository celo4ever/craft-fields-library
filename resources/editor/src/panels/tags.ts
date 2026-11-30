/**
 * A text's HTML tag as the panel offers it (P12, docs/specs/P12-HEADING-TAGS.md): the heading levels and the
 * paragraph a text may take, labelled for people, the manifest's marked as the default. Pure.
 */
import { tagChoices } from '../core/manifest';
import type { FlatNode } from '../types/manifest';

/** One tag choice of the panel's «HTML tag». */
export interface TagOption {
  readonly value: string;
  readonly label: string;
}

/**
 * @pre tag is one of the text tags (core/manifest TEXT_TAGS).
 * @post Returns the tag as people read it: `Paragraph (P)`, or `Heading <n> (H<n>)`.
 */
export function tagLabel(tag: string): string {
  return tag === 'p' ? 'Paragraph (P)' : `Heading ${tag.slice(1)} (${tag.toUpperCase()})`;
}

/**
 * @pre none.
 * @post Returns the tag choices of node (tagChoices) in their order, each labelled (tagLabel), the node's
 *       manifest tag marked ` · default`; [] for a node whose tag is fixed, or null.
 */
export function tagOptions(node: FlatNode | null): TagOption[] {
  return tagChoices(node).map((tag) => ({ value: tag, label: tagLabel(tag) + (tag === node?.tag ? ' · default' : '') }));
}

/**
 * @pre none.
 * @post Returns the tag node renders with: its preset's choice (own), else its manifest tag; null without a node.
 */
export function effectiveTag(node: Pick<FlatNode, 'tag'> | null, own: string | undefined): string | null {
  return node === null ? null : (own ?? node.tag);
}
