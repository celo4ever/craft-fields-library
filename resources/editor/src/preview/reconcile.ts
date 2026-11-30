/**
 * The reconcile check (P4-CONTRACTS §4.4, FI risk 1): after a server render, the classes the client would
 * patch (TS-compiled + `data-fl-static`) must equal the classes the server rendered, node by node.
 */
import { expectedTokens } from '../frame/classes';
import { NODE_ATTR, SERVER_ATTR, STATIC_ATTR, tokensOf, topLevelNodeElements } from '../frame/hooks';
import { compileNodeClasses, type NodeClassContext } from '../core/styleRefs';
import type { FlatNode } from '../types/manifest';
import type { Settings } from '../types/settings';

/** One element whose rendered class differs from the client's. */
export interface ClassMismatch {
  readonly nodeId: string;
  /** The element's position among the node's top-level elements (0-based). */
  readonly index: number;
  /** Tokens the client expects that the server did not render. */
  readonly missing: ReadonlyArray<string>;
  /** Tokens the server rendered that the client does not expect. */
  readonly extra: ReadonlyArray<string>;
}

/**
 * @pre ctx is the editor's compile context (registry, known presets, first-node lookup).
 * @post Returns nodeId → compiled classes for every node whose settings compile in TS; nodes that do not
 *       compile are left out (the server renders them without classes and reports a note).
 */
export function clientNodeClasses(nodes: ReadonlyArray<FlatNode>, settings: Settings, ctx: NodeClassContext): Record<string, string> {
  const classes: Record<string, string> = {};
  for (const node of nodes) {
    const result = compileNodeClasses(node, settings, ctx);
    if (result.ok) {
      classes[node.id] = result.classes;
    }
  }
  return classes;
}

/**
 * @pre html is a server render of the component (preview mode, with hooks); doc parses it (the editor's
 *      document: a template's content is inert, so nothing loads or runs).
 * @post Returns one mismatch per top-level hooked element whose node is in expected, that is not
 *       data-fl-server, and whose class token set differs from expected[node] + its data-fl-static tokens;
 *       [] when every element matches.
 */
export function compareRenderedClasses(html: string, expected: Readonly<Record<string, string>>, doc: Document = document): ClassMismatch[] {
  const template = doc.createElement('template');
  template.innerHTML = html;
  const mismatches: ClassMismatch[] = [];
  const seen = new Map<string, number>();
  for (const el of topLevelNodeElements(template.content)) {
    const nodeId = el.getAttribute(NODE_ATTR) ?? '';
    const index = seen.get(nodeId) ?? 0;
    seen.set(nodeId, index + 1);
    const compiled = Object.hasOwn(expected, nodeId) ? expected[nodeId] : undefined;
    if (compiled === undefined || el.hasAttribute(SERVER_ATTR)) {
      continue;
    }
    const want = expectedTokens(compiled, el.getAttribute(STATIC_ATTR) ?? '');
    const have = new Set(tokensOf(el.getAttribute('class')));
    const missing = [...want].filter((token) => !have.has(token));
    const extra = [...have].filter((token) => !want.has(token));
    if (missing.length > 0 || extra.length > 0) {
      mismatches.push({ nodeId, index, missing, extra });
    }
  }
  return mismatches;
}

/**
 * @pre html is a server render with hooks.
 * @post Returns the node ids of the top-level elements the server marked data-fl-server (PV5).
 */
export function serverNodesIn(html: string, doc: Document = document): Set<string> {
  const template = doc.createElement('template');
  template.innerHTML = html;
  return new Set(
    topLevelNodeElements(template.content)
      .filter((el) => el.hasAttribute(SERVER_ATTR))
      .map((el) => el.getAttribute(NODE_ATTR) ?? ''),
  );
}
