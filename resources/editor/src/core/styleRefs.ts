import { compileNode, splitTokens } from './compile';
import { allowsStyleHover, usesComponentHover, usesState } from './componentHover';
import { usesContainerSize } from './containerSize';
import { usesFieldState } from './formStates';
import { usesItemState, type ItemLookup } from './itemHover';
import { STYLE_STATES } from './states';
import { InvalidValueError } from './normalize';
import type { RefResolver, Registry, StyleNode } from './types';
import type { PresetRefInfo } from '../types/preset';
import type { NodeSettings, Settings } from '../types/settings';

/** The manifest fields of a node that decide its style reference. */
export interface StyleRefNode {
  readonly id: string;
  readonly styleRef: ReadonlyArray<string> | null;
  readonly defaultStyle: boolean;
  /** The node hovers as one, a list's item or a card (P10); absent means false. */
  readonly item?: boolean;
  /** The node is a form field, whose parts may follow its focus and its errors; absent means false. */
  readonly field?: boolean;
}

/** Returns the root node id of a component variant (its first node), or null when unknown. */
export type FirstNodeLookup = (component: string, variant: string) => string | null;

/**
 * @pre none.
 * @post Returns the preset with that uid whose component is in allowed, or null.
 */
function allowedPreset(uid: string, allowed: ReadonlyArray<string>, presets: ReadonlyArray<PresetRefInfo>): PresetRefInfo | null {
  const preset = presets.find((candidate) => candidate.uid === uid);
  return preset !== undefined && allowed.includes(preset.component) ? preset : null;
}

/**
 * @pre none.
 * @post Returns the uid of the first preset of component flagged isDefault, or null.
 */
export function defaultPresetUid(component: string, presets: ReadonlyArray<PresetRefInfo>): string | null {
  return presets.find((preset) => preset.component === component && preset.isDefault)?.uid ?? null;
}

/**
 * TS3: port of PHP `StyleRefs::effectiveRef()` (P3-CONTRACTS §2.2).
 *
 * @pre presets holds the known presets of the node's styleRef components (button-style, link-style).
 * @post Returns the ref uid the node compiles with: its stored `ref` when that resolves to a preset of one
 *       of node.styleRef's components; else, when node.defaultStyle, the default preset of styleRef[0];
 *       else null. A node without styleRef always gives null.
 */
export function effectiveRef(node: StyleRefNode, settings: Settings, presets: ReadonlyArray<PresetRefInfo>): string | null {
  const allowed = node.styleRef ?? [];
  if (allowed.length === 0) {
    return null;
  }
  const ref = Object.hasOwn(settings.nodes, node.id) ? settings.nodes[node.id]?.ref : undefined;
  if (typeof ref === 'string' && ref !== '' && allowedPreset(ref, allowed, presets) !== null) {
    return ref;
  }
  const first = allowed[0];
  if (node.defaultStyle && first !== undefined) {
    return defaultPresetUid(first, presets);
  }
  return null;
}

/**
 * @pre firstNodeId, when given, returns the first node id of a component variant in pre-order, or null
 *      when it does not know the component.
 * @post Returns the settings of the preset's style node, its root as `StyleRefs::load()` reads it: the node
 *       firstNodeId names; `{}` when it sets nothing or the lookup does not know the component, never another
 *       element of the preset (an Icon's classes are no root's).
 */
export function styleNodeOf(preset: PresetRefInfo, firstNodeId?: FirstNodeLookup): NodeSettings {
  const nodes = preset.settings.nodes;
  const id = firstNodeId?.(preset.component, preset.variant) ?? null;
  if (id === null || !Object.hasOwn(nodes, id)) {
    return {};
  }
  return nodes[id] ?? {};
}

/**
 * @pre as styleNodeOf.
 * @post Returns the compiler ref resolver for a node allowed to reference allowed's components: uid →
 *       that preset's style node, or null when the uid names no allowed preset.
 */
export function createRefResolver(
  presets: ReadonlyArray<PresetRefInfo>,
  allowed: ReadonlyArray<string>,
  firstNodeId?: FirstNodeLookup,
): RefResolver {
  return (uid: string): StyleNode | null => {
    const preset = allowedPreset(uid, allowed, presets);
    return preset === null ? null : (styleNodeOf(preset, firstNodeId) as StyleNode);
  };
}

/** The edited component, for the root's component group (P9) and the items' item group (P10): its category,
 *  its variant's root node and the item each node is in. */
export interface ComponentInfo {
  readonly category: string;
  /** The first node of the edited variant, or null for a variant without nodes. */
  readonly rootId: string | null;
  /** The item a node of the variant is in (itemLookup()); without it no node takes the item group. */
  readonly itemOf?: ItemLookup;
  /** The form field a node of the variant is in (fieldLookup()); without it no node takes the field group. */
  readonly fieldOf?: ItemLookup;
}

/** What compileNodeClasses needs besides the node and the settings. */
export interface NodeClassContext {
  readonly registry: Registry;
  readonly presets: ReadonlyArray<PresetRefInfo>;
  readonly firstNodeId?: FirstNodeLookup;
  /** The edited component; without it no node takes the component group. */
  readonly component?: ComponentInfo;
}

/** The compiled classes of a node, or the compiler's complaint. */
export type NodeClassResult = { readonly ok: true; readonly classes: string } | { readonly ok: false; readonly classes: ''; readonly error: InvalidValueError };

/**
 * @pre ctx is as compileNodeClasses'; ref is node's effective ref, or null.
 * @post Returns whether node, a button or link, takes `registry.system.styleGroup` (`NodeClasses::usesStyleState()`,
 *       P13): for a node with styleRef, whether a node of its ref's preset uses the style hover or focus (STYLE_STATES);
 *       for the root of a component that may use them, whether a node of settings does.
 */
function usesStyleState(node: StyleRefNode, settings: Settings, ref: string | null, ctx: NodeClassContext): boolean {
  const allowed = node.styleRef ?? [];
  if (allowed.length > 0) {
    const preset = ref === null ? null : allowedPreset(ref, allowed, ctx.presets);
    return preset !== null && Object.values(preset.settings.nodes).some((style) => STYLE_STATES.some((state) => usesState(style, state, ctx.registry)));
  }
  const component = ctx.component;
  if (component === undefined || node.id !== component.rootId || !allowsStyleHover(component.category)) {
    return false;
  }
  return Object.values(settings.nodes).some((style) => STYLE_STATES.some((state) => usesState(style, state, ctx.registry)));
}

/**
 * @pre ctx.registry is the registry the settings were made with; ctx.component, when given, describes the
 *      component whose variant the settings belong to.
 * @post Returns the node's class string as PHP `NodeClasses::compile()` builds it: its settings compiled
 *       with the effective ref (stored or default style) and the resolver of its styleRef components, and,
 *       on a button or link whose style's elements use the style hover, `registry.system.styleGroup` (once, P13);
 *       on an item while a node inside it uses the item hover, `registry.system.itemGroup` (once); on a form field
 *       while a part inside it uses a field state, `registry.system.fieldGroup` (once); on the
 *       variant root while a node of the settings uses the component hover in a category that may use
 *       it, `registry.system.componentGroup` at the end (once), and then, while a node sizes by the component's
 *       width, `registry.system.sizeContainer` (once); `{ok: false, classes: ''}` with the compiler error when
 *       the settings do not compile.
 */
export function compileNodeClasses(node: StyleRefNode, settings: Settings, ctx: NodeClassContext): NodeClassResult {
  const own: NodeSettings = Object.hasOwn(settings.nodes, node.id) ? (settings.nodes[node.id] ?? {}) : {};
  const allowed = node.styleRef ?? [];
  const ref = effectiveRef(node, settings, ctx.presets);
  const input: StyleNode = { ...(own as StyleNode), ref };
  try {
    const resolver = allowed.length === 0 ? null : createRefResolver(ctx.presets, allowed, ctx.firstNodeId);
    const compiled = compileNode(input, ctx.registry, resolver);
    const classes = usesStyleState(node, settings, ref, ctx) ? appendToken(compiled, ctx.registry.system.styleGroup) : compiled;
    const component = ctx.component;
    const itemOf = component?.itemOf;
    const itemed = node.item === true && itemOf !== undefined && usesItemState(settings, node.id, itemOf, ctx.registry) ? appendToken(classes, ctx.registry.system.itemGroup) : classes;
    const fieldOf = component?.fieldOf;
    const item = node.field === true && fieldOf !== undefined && usesFieldState(settings, node.id, fieldOf, ctx.registry) ? appendToken(itemed, ctx.registry.system.fieldGroup) : itemed;
    const isRoot = component !== undefined && node.id === component.rootId;
    const grouped = isRoot && usesComponentHover(settings, component.category, ctx.registry) ? appendToken(item, ctx.registry.system.componentGroup) : item;
    return { ok: true, classes: isRoot && usesContainerSize(settings) ? appendToken(grouped, ctx.registry.system.sizeContainer) : grouped };
  } catch (error) {
    if (error instanceof InvalidValueError) {
      return { ok: false, classes: '', error };
    }
    throw error;
  }
}

/**
 * @pre none.
 * @post Returns classes with token at its end, unless it holds it already (`NodeClasses::append()`).
 */
function appendToken(classes: string, token: string): string {
  return splitTokens(classes).includes(token) ? classes : `${classes} ${token}`.trim();
}
