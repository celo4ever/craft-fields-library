import type { CommandContext } from './types';
import { COMPONENT_HOVER, allowsComponentHover, allowsStyleHover, stateValues } from '../core/componentHover';
import { ITEM_FOCUS, ITEM_STATES, NOT_FIRST, POSITION_STATES, REF_STATES, SIBLING_HOVER, STYLE_HOVER, STYLE_STATES } from '../core/states';
import { ITEM_HOVER, itemLookup } from '../core/itemHover';
import { CONTROL_STATES, CONTROL_TAGS, FIELD_STATES, fieldLookup, takesControlState } from '../core/formStates';
import { TEXT_TAGS, findNode, tagChoices, variantNodes } from '../core/manifest';
import { splitTokens } from '../core/compile';
import { InvalidValueError, normalizeStyle, parseStyleKey } from '../core/normalize';
import { TABS_STATES, takesActiveState } from '../core/tabs';
import { IN_SCROLLED, RUNTIME_STATES, scrolledStatesOf, sticks, takesRuntimeState } from '../core/runtimeStates';
import type { NodeSettings, Settings } from '../types/settings';

const SVG_ELEMENTS = new Set(['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'clipPath']);
const SVG_ATTRS = new Set([
  'xmlns', 'viewBox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
  'stroke-dasharray', 'stroke-dashoffset', 'fill-rule', 'clip-rule', 'clip-path', 'opacity', 'fill-opacity', 'stroke-opacity',
  'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points', 'transform', 'id', 'aria-hidden', 'focusable',
]);
const SVG_VALUE = /^(?:url\(#[A-Za-z][\w-]*\)|[#\w\s.,%:()-]*)$/;
const SVG_VIEWBOX = /^\s*[\d.]+[\s,]+[\d.]+[\s,]+[\d.]+[\s,]+[\d.]+\s*$/;

/**
 * @pre none.
 * @post Returns true when value is a safe custom SVG icon matching PHP StyleIcons::custom().
 */
function isSafeCustomSvg(value: string): boolean {
  if (!value.trimStart().startsWith('<svg') || value.length > 20000 || typeof DOMParser === 'undefined') {
    return false;
  }
  const doc = new DOMParser().parseFromString(value, 'image/svg+xml');
  if (doc.querySelector('parsererror') !== null) {
    return false;
  }
  const root = doc.documentElement;
  if (root.localName !== 'svg' || !SVG_VIEWBOX.test(root.getAttribute('viewBox') ?? '')) {
    return false;
  }
  const checkNode = (node: Node): boolean => {
    if (node.nodeType === Node.TEXT_NODE) {
      return (node.textContent ?? '').trim() === '';
    }
    if (node.nodeType === Node.COMMENT_NODE) {
      return true;
    }
    if (node.nodeType !== Node.ELEMENT_NODE) {
      return false;
    }
    const el = node as Element;
    if (!SVG_ELEMENTS.has(el.localName) || (el !== root && el.localName === 'svg')) {
      return false;
    }
    for (const attr of Array.from(el.attributes)) {
      if (!SVG_ATTRS.has(attr.name) || !SVG_VALUE.test(attr.value)) {
        return false;
      }
    }
    return Array.from(el.childNodes).every(checkNode);
  };
  return checkNode(root);
}

/**
 * @pre value is a raw node.extra string.
 * @post Returns the first security problem matching SettingsValidator::extra(), or null.
 */
function extraProblem(id: string, extra: string | undefined): string | null {
  if (extra === undefined || extra === '') {
    return null;
  }
  for (const token of splitTokens(extra)) {
    if (/url\(|image-set\(|src\(/i.test(token)) {
      return `nodes.${id}.extra: '${token}' names a file: a class token takes no url() or image-set(); a node's background image is its preset's image.`;
    }
    if (token.includes('\\')) {
      return `nodes.${id}.extra: '${token}' holds a CSS escape: a class token takes none, as the build would decode it into a url().`;
    }
    if (token.includes('[@')) {
      return `nodes.${id}.extra: '${token}' writes an at-rule into the site CSS: a class token takes none; a breakpoint or a state is its group's.`;
    }
  }
  return null;
}

/**
 * @pre ctx describes the variant node belongs to.
 * @post Returns why the node settings are invalid for node id (unknown node, a disallowed or unknown group,
 *       a value the registry rejects, a component hover value outside the categories that may use it, an item
 *       hover value on a node inside no item or an active look value outside a tabs component, as
 *       SettingsValidator's state_not_allowed, a ref or bg the node does not take, a stateRefs key of no
 *       container state or of a container state the node may not use, a tag it may not take, P12), or null when
 *       they are valid.
 */
function nodeProblem(id: string, node: NodeSettings, ctx: CommandContext): string | null {
  const def = findNode(ctx.manifest, ctx.variant, id);
  if (def === null) {
    return `Variant '${ctx.variant}' has no node '${id}'.`;
  }
  if (node.style !== undefined) {
    for (const group of Object.keys(node.style)) {
      if (!def.allowedGroups.includes(group)) {
        return `Node '${id}' does not allow group '${group}'.`;
      }
    }
    try {
      normalizeStyle(node.style, ctx.registry);
    } catch (error) {
      if (error instanceof InvalidValueError) {
        return `nodes.${id}.${error.path}: ${error.message}`;
      }
      throw error;
    }
    const [where] = stateValues(node.style, COMPONENT_HOVER);
    if (where !== undefined && !allowsComponentHover(ctx.manifest.category)) {
      return `nodes.${id}.style.${where}: The component hover is for modules and globals: a ${ctx.manifest.category} component cannot use it.`;
    }
    for (const state of STYLE_STATES) {
      const [inStyle] = stateValues(node.style, state);
      if (inStyle !== undefined && !allowsStyleHover(ctx.manifest.category)) {
        const look = state === STYLE_HOVER ? 'The style hover' : 'The style focus';
        return `nodes.${id}.style.${inStyle}: ${look} is for the elements of a button or link style: a ${ctx.manifest.category} component cannot use it.`;
      }
    }
    for (const state of ITEM_STATES) {
      const [inItem] = stateValues(node.style, state);
      if (inItem !== undefined && itemLookup(variantNodes(ctx.manifest, ctx.variant))(id) === null) {
        const look = state === ITEM_HOVER ? 'The item hover' : state === ITEM_FOCUS ? 'The item focus' : "The even item's look";
        return `nodes.${id}.style.${inItem}: ${look} is for nodes inside an item (a node the manifest marks item): this node is in none.`;
      }
    }
    const [atEdge] = POSITION_STATES.flatMap((state) => stateValues(node.style, state));
    if (atEdge !== undefined && def.item !== true) {
      return `nodes.${id}.style.${atEdge}: The first, last and even item looks are for a list item (a node the manifest marks item): node '${id}' is none.`;
    }
    const [bySibling] = def.item === true ? [] : stateValues(node.style, SIBLING_HOVER);
    if (bySibling !== undefined) {
      return `nodes.${id}.style.${bySibling}: The look while another item is hovered is for a list item (a node the manifest marks item): node '${id}' is none.`;
    }
    for (const state of TABS_STATES) {
      const [where] = takesActiveState(ctx.manifest.editor, state, id) ? [] : stateValues(node.style, state);
      if (where !== undefined) {
        return state === 'active'
          ? `nodes.${id}.style.${where}: The active look is for an element the component marks active: node '${id}' is none.`
          : `nodes.${id}.style.${where}: The active tab's look is for tabs components: this component has no tabs.`;
      }
    }
    for (const state of RUNTIME_STATES) {
      const [where] = takesRuntimeState(ctx.manifest.editor, state, id) ? [] : stateValues(node.style, state);
      if (where !== undefined) {
        return `nodes.${id}.style.${where}: The ${state} look is for an element the component's runtime marks, or one inside it: node '${id}' is none.`;
      }
    }
    if (!sticks(node.style)) {
      const [inSelf] = stateValues(node.style, 'stuck');
      if (inSelf !== undefined) {
        return `nodes.${id}.style.${inSelf}: The stuck look is for an element whose position is sticky: node '${id}' is not sticky.`;
      }
    }
    const parents = new Map(variantNodes(ctx.manifest, ctx.variant).map((flat) => [flat.id, flat.parent]));
    let inSticky = false;
    for (let at = parents.get(id) ?? null; at !== null; at = parents.get(at) ?? null) {
      if (sticks(ctx.allNodes?.[at]?.style)) {
        inSticky = true;
        break;
      }
    }
    if (!inSticky) {
      const [inParent] = stateValues(node.style, 'inStuck');
      if (inParent !== undefined) {
        return `nodes.${id}.style.${inParent}: The look inside a stuck element is for an element inside a sticky one: node '${id}' is in none.`;
      }
    }
    const [inScrolled] = scrolledStatesOf(ctx.manifest.editor, id, (at) => parents.get(at) ?? null).length > 0 ? [] : stateValues(node.style, IN_SCROLLED);
    if (inScrolled !== undefined) {
      return `nodes.${id}.style.${inScrolled}: The look inside a scrolled header is for an element inside one the runtime marks scrolled: node '${id}' is in none.`;
    }
    for (const [state, profiles] of Object.entries(CONTROL_STATES)) {
      const [control] = takesControlState(state, def.profile, def.tag, def.focusable === true) ? [] : stateValues(node.style, state);
      if (control !== undefined) {
        const elements = CONTROL_TAGS[state] === undefined ? '' : ` or the elements ${CONTROL_TAGS[state].join(', ')}`;
        return `nodes.${id}.style.${control}: The ${state} look is for the elements of profile ${profiles.join(', ')}${elements}: node '${id}' is none.`;
      }
    }
    const [inField] = FIELD_STATES.flatMap((state) => stateValues(node.style, state));
    if (inField !== undefined && fieldLookup(variantNodes(ctx.manifest, ctx.variant))(id) === null) {
      return `nodes.${id}.style.${inField}: The field states are for the parts inside a form field: this node is in none.`;
    }
  }
  if (node.ref !== undefined && def.styleRef === null) {
    return `Node '${id}' cannot reference a style preset.`;
  }
  for (const key of Object.keys(node.stateRefs ?? {})) {
    const state = parseStyleKey(key, ctx.registry)?.state?.key ?? null;
    if (def.styleRef === null) {
      return `Node '${id}' cannot reference a style preset.`;
    }
    // Only the keys of a state a style preset applies under (Registry::stateRefKeys()) are stateRefs keys, so this
    // refuses the active look too.
    if (state === null || !REF_STATES.includes(state)) {
      return `nodes.${id}.stateRefs.${key}: '${key}' is no state a style preset applies under; allowed: the item hover, the component hover and after the first, alone or with a breakpoint.`;
    }
    if (state === NOT_FIRST && def.item !== true) {
      return `nodes.${id}.stateRefs.${key}: A style after the first is for a list item (a node the manifest marks item): node '${id}' is none.`;
    }
    if ((state === ITEM_HOVER || state === ITEM_FOCUS) && itemLookup(variantNodes(ctx.manifest, ctx.variant))(id) === null) {
      const look = state === ITEM_HOVER ? 'The item hover' : 'The item focus';
      return `nodes.${id}.stateRefs.${key}: ${look} is for nodes inside an item (a node the manifest marks item): this node is in none.`;
    }
    if (state === COMPONENT_HOVER && !allowsComponentHover(ctx.manifest.category)) {
      return `nodes.${id}.stateRefs.${key}: The component hover is for modules and globals: a ${ctx.manifest.category} component cannot use it.`;
    }
  }
  const extraError = extraProblem(id, node.extra);
  if (extraError !== null) {
    return extraError;
  }
  if (node.bg !== undefined && !def.background) {
    return `Node '${id}' takes no background image.`;
  }
  if (node.tag !== undefined) {
    const choices = tagChoices(def);
    if (choices.length === 0) {
      return `Node '${id}' keeps its tag (${def.tag}): only a text whose tag is ${TEXT_TAGS.join(', ')} may take another.`;
    }
    if (!choices.includes(node.tag)) {
      return `nodes.${id}.tag: Expected one of ${choices.join(', ')}.`;
    }
  }
  return null;
}

/**
 * @pre none.
 * @post Returns the names whose value differs between before and after (added, changed or removed).
 */
function changedNames<T>(before: Readonly<Record<string, T>>, after: Readonly<Record<string, T>>): string[] {
  const names = new Set([...Object.keys(before), ...Object.keys(after)]);
  return [...names].filter((name) => before[name] !== after[name]);
}

/**
 * Guards the store: a command may only introduce settings the server would accept.
 *
 * @pre before and after are canonical; after shares every unchanged subtree with before (identity).
 * @post Returns the first problem the change introduces, or null. Only what changed is checked, so legacy
 *       data elsewhere never blocks an edit: changed nodes (nodeProblem: node, groups, values and the states
 *       they use, ref, stateRefs, bg, tag); changed toggles (declared, boolean); changed options (declared, a
 *       listed value); changed refs and samples (declared). A problem SettingsValidator also refuses carries its
 *       message, alone or after its path (the fixture canonical-presets.json pins them).
 */
export function changeProblem(before: Settings, after: Settings, ctx: CommandContext): string | null {
  const nodeCtx: CommandContext & { allNodes: Settings['nodes'] } = { ...ctx, allNodes: after.nodes };
  for (const [id, node] of Object.entries(after.nodes)) {
    if (before.nodes[id] !== node) {
      const problem = nodeProblem(id, node, nodeCtx);
      if (problem !== null) {
        return problem;
      }
    }
  }
  for (const name of changedNames(before.toggles, after.toggles)) {
    const value = after.toggles[name];
    if (value !== undefined && (!Object.hasOwn(ctx.manifest.toggles, name) || typeof value !== 'boolean')) {
      return `No toggle '${name}'.`;
    }
  }
  for (const name of changedNames(before.options, after.options)) {
    const value = after.options[name];
    if (value === undefined) {
      continue;
    }
    const def = Object.hasOwn(ctx.manifest.options, name) ? ctx.manifest.options[name] : undefined;
    if (def === undefined) {
      return `No option '${name}'.`;
    }
    const customSvg = (def as { custom?: string }).custom === 'svg';
    if (!def.values.some((choice) => choice.value === value) && !(customSvg && isSafeCustomSvg(value))) {
      return `Option '${name}' has no value '${value}'.`;
    }
  }
  for (const name of changedNames(before.refs, after.refs)) {
    if (after.refs[name] !== undefined && !Object.hasOwn(ctx.manifest.refs, name)) {
      return `No ref '${name}'.`;
    }
  }
  for (const name of changedNames(before.samples, after.samples)) {
    if (after.samples[name] !== undefined && !Object.hasOwn(ctx.manifest.samples, name)) {
      return `No sample '${name}'.`;
    }
  }
  return null;
}
