import type { TreeRow } from '../tree/model';
import type { StructureElement, StructureKind } from '../types/structure';

/** A row of the structure tree: the element tree pane's row, with the element's kind. */
export interface StructureRow extends TreeRow {
  readonly kind: StructureKind;
}

/**
 * @pre none.
 * @post Returns root's elements as the structure tree shows them, in document order: a list's item under the list, a
 *       box's children under it, each row's level its depth, its children its own (shown while it is not in
 *       collapsed), and what it renders with as its tag (its own tag, else its kind); no row is hidden or has values.
 */
export function structureRows(root: StructureElement, collapsed: ReadonlySet<string>): StructureRow[] {
  const rows: StructureRow[] = [];
  const visit = (element: StructureElement, parent: string | null, level: number, posInSet: number, setSize: number): void => {
    const children = [...(element.item !== undefined ? [element.item] : []), ...(element.children ?? [])];
    const expanded = !collapsed.has(element.id);
    rows.push({
      id: element.id,
      kind: element.kind,
      label: element.label,
      tag: element.tag ?? element.kind,
      level,
      parent,
      children: children.map((child) => child.id),
      expanded,
      hidden: false,
      hiddenAt: null,
      hasValue: false,
      setSize,
      posInSet,
    });
    if (expanded) {
      children.forEach((child, i) => visit(child, element.id, level + 1, i + 1, children.length));
    }
  };
  visit(root, null, 1, 1, 1);
  return rows;
}
