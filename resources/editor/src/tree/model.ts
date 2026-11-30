/**
 * The element tree as the tree pane shows it (P4 §6.1, P8, P12): the manifest variant's nodes, filtered per
 * node by the active viewport, each with the tag it renders with, its visibility at the previewed breakpoint,
 * the value dots and the expand state applied.
 */
import { VISIBILITY_GROUP, hiddenAt } from '../core/visibility';
import type { FlatNode, NodeViewport } from '../types/manifest';
import type { NodeSettings, Settings } from '../types/settings';

/** One visible row of the tree. */
export interface TreeRow {
  readonly id: string;
  readonly label: string;
  /** The tag the node renders with in the preset: its chosen one (P12), else the manifest's. */
  readonly tag: string;
  /** ARIA level: 1 for a visible root, counted over visible ancestors only. */
  readonly level: number;
  /** The nearest ancestor that the viewport filter keeps, or null. */
  readonly parent: string | null;
  /** Visible child ids, in pre-order. */
  readonly children: ReadonlyArray<string>;
  readonly expanded: boolean;
  /** The node own visibility hides it at the previewed breakpoint (its eye is closed there). */
  readonly hidden: boolean;
  /** The node whose visibility hides this one at the previewed breakpoint (itself or an ancestor), or null. */
  readonly hiddenAt: string | null;
  readonly hasValue: boolean;
  readonly setSize: number;
  readonly posInSet: number;
}

/**
 * @pre none.
 * @post Returns true when node is shown at viewport: it names no viewport, or names this one (P2 §10.6:
 *       a node is filtered on its own, never because an ancestor is).
 */
export function inViewport(node: Pick<FlatNode, 'viewport'>, viewport: NodeViewport): boolean {
  return node.viewport === null || node.viewport === viewport;
}

/**
 * @pre none.
 * @post Returns true when the node settings hold anything the node renders with (E10): a style group, extra
 *       classes, a style reference, a style reference under a container state (P10), a background image or
 *       a chosen tag (P12).
 */
export function nodeHasValue(node: NodeSettings | undefined): boolean {
  if (node === undefined) {
    return false;
  }
  const styled = node.style !== undefined && Object.keys(node.style).length > 0;
  const extra = typeof node.extra === 'string' && node.extra.trim() !== '';
  const ref = typeof node.ref === 'string' && node.ref !== '';
  const stateRefs = node.stateRefs !== undefined && Object.keys(node.stateRefs).length > 0;
  const bg = node.bg !== undefined && (node.bg.image !== null || node.bg.hover !== null);
  const tag = typeof node.tag === 'string' && node.tag !== '';
  return styled || extra || ref || stateRefs || bg || tag;
}

/**
 * @pre settings may be null.
 * @post Returns whether node id's own visibility hides it at breakpoint (P8).
 */
export function hiddenHere(settings: Settings | null, id: string, breakpoint: string, breakpoints: ReadonlyArray<string>): boolean {
  const node = settings !== null && Object.hasOwn(settings.nodes, id) ? settings.nodes[id] : undefined;
  return hiddenAt(node?.style?.[VISIBILITY_GROUP], breakpoint, breakpoints);
}

/**
 * @pre nodes is a variant in pre-order (variantNodes); breakpoints are the registry breakpoint keys in order.
 * @post Returns node id → the node that hides it at breakpoint, for every node hidden there: the nearest
 *       node on its ancestor chain (itself included) whose own visibility hides it at breakpoint.
 */
export function hiddenMap(nodes: ReadonlyArray<FlatNode>, settings: Settings | null, breakpoint: string, breakpoints: ReadonlyArray<string>): Map<string, string> {
  const hidden = new Map<string, string>();
  for (const node of nodes) {
    const own = hiddenHere(settings, node.id, breakpoint, breakpoints) ? node.id : undefined;
    const found = own ?? (node.parent === null ? undefined : hidden.get(node.parent));
    if (found !== undefined) {
      hidden.set(node.id, found);
    }
  }
  return hidden;
}

/** What visibleTree reads. */
export interface TreeInput {
  readonly nodes: ReadonlyArray<FlatNode>;
  readonly viewport: NodeViewport;
  readonly settings: Settings | null;
  readonly collapsed: ReadonlySet<string>;
  /** The previewed breakpoint and the registry breakpoint keys in order, for each row's visibility. */
  readonly breakpoint: string;
  readonly breakpoints: ReadonlyArray<string>;
}

/**
 * @pre input.nodes is a variant in pre-order.
 * @post Returns the rows to draw, in pre-order: every node inViewport, re-parented under its nearest kept
 *       ancestor (so a node keeps its place when an ancestor is filtered out), minus the descendants of
 *       collapsed rows. A collapsed id with no visible children is drawn as a leaf. Nodes hidden at the
 *       breakpoint are kept (the pane dims them, as hidden layers in Figma, never drops them).
 */
export function visibleTree(input: TreeInput): TreeRow[] {
  const { nodes, viewport, settings, collapsed } = input;
  const byId = new Map(nodes.map((node) => [node.id, node]));
  const kept = nodes.filter((node) => inViewport(node, viewport));
  const keptIds = new Set(kept.map((node) => node.id));

  const visibleParent = new Map<string, string | null>();
  for (const node of kept) {
    let parent = node.parent;
    while (parent !== null && !keptIds.has(parent)) {
      parent = byId.get(parent)?.parent ?? null;
    }
    visibleParent.set(node.id, parent);
  }

  const childrenOf = new Map<string | null, string[]>();
  for (const node of kept) {
    const parent = visibleParent.get(node.id) ?? null;
    const list = childrenOf.get(parent) ?? [];
    list.push(node.id);
    childrenOf.set(parent, list);
  }

  const hidden = hiddenMap(nodes, settings, input.breakpoint, input.breakpoints);
  const rows: TreeRow[] = [];
  const walk = (ids: ReadonlyArray<string>, level: number): void => {
    ids.forEach((id, index) => {
      const node = byId.get(id);
      if (node === undefined) {
        return;
      }
      const children = childrenOf.get(id) ?? [];
      const expanded = children.length > 0 && !collapsed.has(id);
      const at = hidden.get(id) ?? null;
      const own = settings !== null && Object.hasOwn(settings.nodes, id) ? settings.nodes[id] : undefined;
      rows.push({
        id,
        label: node.label,
        tag: own?.tag ?? node.tag,
        level,
        parent: visibleParent.get(id) ?? null,
        children,
        expanded,
        hidden: at === id,
        hiddenAt: at,
        hasValue: nodeHasValue(own),
        setSize: ids.length,
        posInSet: index + 1,
      });
      if (expanded) {
        walk(children, level + 1);
      }
    });
  };
  walk(childrenOf.get(null) ?? [], 1);
  return rows;
}

/**
 * @pre nodes is a variant in pre-order.
 * @post Returns the ids of id's ancestors, nearest first (empty for a root or an unknown id).
 */
export function ancestorsOf(nodes: ReadonlyArray<FlatNode>, id: string): string[] {
  const byId = new Map(nodes.map((node) => [node.id, node]));
  const chain: string[] = [];
  let parent = byId.get(id)?.parent ?? null;
  while (parent !== null) {
    chain.push(parent);
    parent = byId.get(parent)?.parent ?? null;
  }
  return chain;
}

/** One breadcrumb entry; `shown` is false for a node the viewport filter leaves out of the tree. */
export interface Crumb {
  readonly id: string;
  readonly label: string;
  readonly shown: boolean;
}

/**
 * @pre nodes is a variant in pre-order.
 * @post Returns the breadcrumb of id (E16): the node and its ancestors, root first, each shown unless a
 *       viewport is given and filters it out; empty for an unknown id.
 */
export function breadcrumbOf(nodes: ReadonlyArray<FlatNode>, id: string | null, viewport: NodeViewport | null = null): Crumb[] {
  if (id === null) {
    return [];
  }
  const byId = new Map(nodes.map((node) => [node.id, node]));
  if (!byId.has(id)) {
    return [];
  }
  return [...ancestorsOf(nodes, id)]
    .reverse()
    .concat(id)
    .map((nodeId) => {
      const node = byId.get(nodeId);
      return { id: nodeId, label: node?.label ?? nodeId, shown: viewport === null || node === undefined || inViewport(node, viewport) };
    });
}

/**
 * @pre nodes is a variant in pre-order.
 * @post Returns the node to select when id is filtered out at viewport (E15): its nearest ancestor that
 *       is shown, else the first shown node; null when nothing is shown. Returns id itself when shown.
 */
export function nearestShown(nodes: ReadonlyArray<FlatNode>, id: string, viewport: NodeViewport): string | null {
  const byId = new Map(nodes.map((node) => [node.id, node]));
  const node = byId.get(id);
  if (node !== undefined && inViewport(node, viewport)) {
    return id;
  }
  for (const ancestor of ancestorsOf(nodes, id)) {
    const found = byId.get(ancestor);
    if (found !== undefined && inViewport(found, viewport)) {
      return ancestor;
    }
  }
  return nodes.find((candidate) => inViewport(candidate, viewport))?.id ?? null;
}

/** A key the tree handles, and what it does. */
export type TreeKeyAction =
  | { readonly kind: 'focus'; readonly id: string }
  | { readonly kind: 'expand'; readonly id: string }
  | { readonly kind: 'collapse'; readonly id: string }
  | { readonly kind: 'select'; readonly id: string }
  | { readonly kind: 'none' };

/**
 * The WAI-ARIA tree keyboard pattern (E14, Q33) over the visible rows.
 *
 * @pre rows is visibleTree's output; focused is the id of the focused row (or null).
 * @post Returns what key does: Up/Down move focus to the previous/next row, Home/End to the first/last;
 *       Right expands a collapsed parent or moves to its first child; Left collapses an expanded parent or
 *       moves to the visible parent; Enter and Space select the focused row. Anything else, or a move past
 *       either end, is `none`.
 */
export function treeKey(key: string, rows: ReadonlyArray<TreeRow>, focused: string | null): TreeKeyAction {
  if (rows.length === 0) {
    return { kind: 'none' };
  }
  const first = rows[0];
  const last = rows[rows.length - 1];
  const index = rows.findIndex((row) => row.id === focused);
  const row = index >= 0 ? rows[index] : undefined;
  switch (key) {
    case 'Home':
      return first === undefined ? { kind: 'none' } : { kind: 'focus', id: first.id };
    case 'End':
      return last === undefined ? { kind: 'none' } : { kind: 'focus', id: last.id };
    case 'ArrowDown': {
      const next = index < 0 ? first : rows[index + 1];
      return next === undefined ? { kind: 'none' } : { kind: 'focus', id: next.id };
    }
    case 'ArrowUp': {
      const previous = index < 0 ? last : rows[index - 1];
      return previous === undefined ? { kind: 'none' } : { kind: 'focus', id: previous.id };
    }
    case 'ArrowRight':
      if (row === undefined || row.children.length === 0) {
        return { kind: 'none' };
      }
      if (!row.expanded) {
        return { kind: 'expand', id: row.id };
      }
      return row.children[0] === undefined ? { kind: 'none' } : { kind: 'focus', id: row.children[0] };
    case 'ArrowLeft':
      if (row === undefined) {
        return { kind: 'none' };
      }
      if (row.expanded) {
        return { kind: 'collapse', id: row.id };
      }
      return row.parent === null ? { kind: 'none' } : { kind: 'focus', id: row.parent };
    case 'Enter':
    case ' ':
      return row === undefined ? { kind: 'none' } : { kind: 'select', id: row.id };
    default:
      return { kind: 'none' };
  }
}
