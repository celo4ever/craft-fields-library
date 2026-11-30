import type {
  FlatNode,
  Manifest,
  ManifestNode,
  PreviewState,
  PreviewStatesInput,
  VariantEditor,
  VariantEditorView,
} from '../types/manifest';

const flatCache = new WeakMap<object, Map<string, ReadonlyArray<FlatNode>>>();

/**
 * @pre nodes is a normalized manifest node tree.
 * @post Returns every node in pre-order without `children`, each with its parent id (null at the root),
 *       its depth (0 at the root) and its child ids and child tags in order.
 */
export function flattenNodes(nodes: ReadonlyArray<ManifestNode>): FlatNode[] {
  const flat: FlatNode[] = [];
  const walk = (list: ReadonlyArray<ManifestNode>, parent: string | null, depth: number): void => {
    for (const node of list) {
      const { children, ...rest } = node;
      flat.push({ ...rest, parent, depth, childIds: children.map((child) => child.id), childTags: children.map((child) => child.tag) });
      walk(children, node.id, depth + 1);
    }
  };
  walk(nodes, null, 0);
  return flat;
}

/**
 * @pre none.
 * @post Returns the flattened nodes of manifest's variant (memoized per manifest object); [] for an
 *       unknown variant.
 */
export function variantNodes(manifest: Manifest, variant: string): ReadonlyArray<FlatNode> {
  let byVariant = flatCache.get(manifest);
  if (byVariant === undefined) {
    byVariant = new Map();
    flatCache.set(manifest, byVariant);
  }
  let flat = byVariant.get(variant);
  if (flat === undefined) {
    const def = Object.hasOwn(manifest.variants, variant) ? manifest.variants[variant] : undefined;
    flat = Object.freeze(def === undefined ? [] : flattenNodes(def.nodes));
    byVariant.set(variant, flat);
  }
  return flat;
}

/**
 * @pre none.
 * @post Returns the node ids of manifest's variant in pre-order.
 */
export function nodeIds(manifest: Manifest, variant: string): string[] {
  return variantNodes(manifest, variant).map((node) => node.id);
}

/**
 * @pre none.
 * @post Returns the flattened node `id` of the variant, or null when the variant has none.
 */
export function findNode(manifest: Manifest, variant: string, id: string): FlatNode | null {
  return variantNodes(manifest, variant).find((node) => node.id === id) ?? null;
}

/**
 * The tags a text may take instead of its manifest's (P12, as ComponentDefinition::TEXT_TAGS): every heading
 * level and the paragraph, all blocks with the same reset, so a choice changes the outline, never the look.
 */
export const TEXT_TAGS: ReadonlyArray<string> = Object.freeze(['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p']);

/**
 * The phrasing elements a text may hold as child nodes and still take another of TEXT_TAGS (P12, as
 * ComponentDefinition::PHRASING_TAGS): every heading level and the paragraph take phrasing content only, so the
 * FAQ question's heading, which holds its toggle button, is as free to change level as a plain text.
 */
export const PHRASING_TAGS: ReadonlyArray<string> = Object.freeze([
  'a', 'abbr', 'b', 'br', 'button', 'code', 'em', 'i', 'img', 'input', 'label', 'mark', 'picture', 'small', 'span', 'strong', 'sub', 'sup', 'svg', 'time',
]);

/**
 * @pre none.
 * @post Returns the tags node may take (TEXT_TAGS): a text whose manifest tag is one of them and whose child
 *       nodes, if any, are all phrasing elements (PHRASING_TAGS); [] for any other node (a rich text's div, a
 *       link, a wrapper) or null, as ComponentDefinition::tagChoices().
 */
export function tagChoices(node: FlatNode | null): ReadonlyArray<string> {
  return node !== null && TEXT_TAGS.includes(node.tag) && node.childTags.every((tag) => PHRASING_TAGS.includes(tag)) ? TEXT_TAGS : [];
}

/**
 * @pre none.
 * @post Returns the variant names in manifest order.
 */
export function variantNames(manifest: Manifest): string[] {
  return Object.keys(manifest.variants);
}

/**
 * @pre none.
 * @post Returns the preview states as `{key, label, reveals, states}` in their given order, from any accepted form:
 *       a list of names, a list of `{key|name, label, reveals?, states?}`, or a map name → `{label}`. A missing
 *       label is the key; missing reveals and edit states are none (non-string entries are dropped).
 */
export function previewStatesOf(input: PreviewStatesInput | null | undefined): PreviewState[] {
  if (input === null || input === undefined) {
    return [];
  }
  if (Array.isArray(input)) {
    const states: PreviewState[] = [];
    for (const entry of input as ReadonlyArray<unknown>) {
      if (typeof entry === 'string') {
        states.push({ key: entry, label: entry, reveals: [], states: [] });
      } else if (typeof entry === 'object' && entry !== null) {
        const { key, name, label, reveals, states: edited } = entry as { key?: unknown; name?: unknown; label?: unknown; reveals?: unknown; states?: unknown };
        const id = typeof key === 'string' ? key : typeof name === 'string' ? name : null;
        if (id !== null) {
          states.push({
            key: id,
            label: typeof label === 'string' && label !== '' ? label : id,
            reveals: Array.isArray(reveals) ? reveals.filter((node): node is string => typeof node === 'string') : [],
            states: Array.isArray(edited) ? edited.filter((state): state is string => typeof state === 'string') : [],
          });
        }
      }
    }
    return states;
  }
  return Object.entries(input).map(([key, value]) => {
    const label =
      typeof value === 'string' ? value : typeof value === 'object' && value !== null ? value.label : null;
    return { key, label: typeof label === 'string' && label !== '' ? label : key, reveals: [], states: [] };
  });
}

/**
 * @pre none.
 * @post Returns the editor values of variant (MAN1): each key of `editor.variants.<variant>` that is
 *       present replaces the component-level one; placeholders merge per prop, the variant's winning.
 *       An `editor.variants` encoded as an empty list (PHP `[]`) counts as no overrides.
 */
export function editorFor(manifest: Manifest, variant: string): VariantEditorView {
  const editor = manifest.editor;
  const variants = editor.variants !== undefined && !Array.isArray(editor.variants) ? (editor.variants as Readonly<Record<string, VariantEditor>>) : {};
  const own = Object.hasOwn(variants, variant) ? variants[variant] : undefined;
  const repeat = own !== undefined && own.repeat !== undefined ? own.repeat : editor.repeat;
  const statesInput = own !== undefined && own.previewStates !== undefined ? own.previewStates : editor.previewStates;
  return {
    repeat: repeat ?? null,
    placeholders: { ...(editor.placeholders ?? {}), ...(own?.placeholders ?? {}) },
    previewStates: previewStatesOf(statesInput),
    serverNodes: own?.serverNodes ?? editor.serverNodes ?? [],
  };
}

/**
 * @pre none.
 * @post Returns toggle name → default, in manifest order.
 */
export function toggleDefaults(manifest: Manifest): Record<string, boolean> {
  const defaults: Record<string, boolean> = {};
  for (const [name, def] of Object.entries(manifest.toggles)) {
    defaults[name] = def.default;
  }
  return defaults;
}

/**
 * @pre none.
 * @post Returns option name → default value, in manifest order.
 */
export function optionDefaults(manifest: Manifest): Record<string, string> {
  const defaults: Record<string, string> = {};
  for (const [name, def] of Object.entries(manifest.options)) {
    defaults[name] = def.default;
  }
  return defaults;
}

/**
 * @pre none.
 * @post Returns the distinct components the variant's nodes (`styleRef`) and the manifest refs point at,
 *       in first-seen order.
 */
export function referencedComponents(manifest: Manifest, variant: string): string[] {
  const seen = new Set<string>();
  for (const node of variantNodes(manifest, variant)) {
    for (const component of node.styleRef ?? []) {
      seen.add(component);
    }
  }
  for (const ref of Object.values(manifest.refs)) {
    seen.add(ref.component);
  }
  return [...seen];
}
