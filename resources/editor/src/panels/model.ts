/**
 * What the settings panel shows for the selected node (P4 §6.1, P7–P11): the registry sections in order,
 * each with the node's allowed groups (after `display.sectionOverrides`) as rows that carry every value their
 * widget reads, the manifest toggles and options of that section that belong to the node and the node's
 * background slots; plus the inactive values (§0.2.2) and the edit states the node offers (editableStates).
 * The node's HTML tag (P12) and its style presets are the panel's own sections (TagSection, StyleSections).
 *
 * The panel shows one edit state: Base or a registry state. Its tabs are Base and one per tab key
 * (store/editState.ts: the hover, the item hover and the component hover share the Hover tab, where the
 * state is the choice "This element | The item | The component"; a tabs component adds Active, "This
 * element | Its tab"). Base holds every section except the ones `display.stateSections` gives to a state; a
 * state holds the groups that take it, edited at it, the sections it owns, edited at base (the hover: the
 * hover animation and the transition; the item and component hovers and the active look: the transition),
 * and the background slots `display.bgSlots` puts in it. A state is offered as offersState() allows, and
 * only where the node has something to set in it. Pure: it reads the registry, the manifest and the
 * settings, and never the stores.
 */
import { effectiveValue, inheritedValue, ownValue } from '../widgets/cascade';
import { STYLE_PARTS } from '../widgets/typeStyle';
import { type BoxDomain, boxModelDomains } from '../widgets/boxModel';
import { type CornerGroups, cornerGroups } from '../widgets/corners';
import { groupLabel } from '../widgets/labels';
import type { InheritedValue } from '../widgets/types';
import { offersState, tabOf } from '../store/editState';
import { TABS_STATES, takesActiveState } from '../core/tabs';
import { runtimeStatesOf, scrolledStatesOf, stickyStatesOf } from '../core/runtimeStates';
import { visibleWhen, type VisibilityContext } from '../core/visibleWhen';
import { splitTokens } from '../core/compile';
import { breakpointOfVariant, splitVariants, stateOfVariant } from '../core/extraConflicts';
import { isCustomValue, parseStyleKey } from '../core/normalize';
import { registryPattern } from '../core/pattern';
import { REF_STATES } from '../core/states';
import { styleMap } from '../core/styleValue';
import type { GroupDef, StyleValue } from '../core/types';
import type { FlatNode, Manifest, OptionDef, OptionValue } from '../types/manifest';
import type { Display, EditorRegistry, SectionLayout } from '../types/registry';
import { BG_SLOTS, type BgSlot, type Settings, type StyleScope } from '../types/settings';
import { effectiveTag } from './tags';

/** A group row: one widget editing one group at one scope. */
export interface GroupRowModel {
  readonly kind: 'group';
  readonly group: string;
  readonly label: string;
  readonly widget: string;
  readonly responsive: boolean;
  readonly scope: StyleScope;
  /** The group's whole stored value (every breakpoint and state), or null. */
  readonly stored: StyleValue | null;
  /** The value key set exactly at scope, or null. */
  readonly value: string | null;
  /** The mobile-first value the scope shows when it has none (E40), or null. */
  readonly inherited: InheritedValue | null;
  /** True when the group holds a value at the row's state (none for Base and owned sections), at any breakpoint. */
  readonly isSet: boolean;
  /**
   * The state whose role times the default transition a value set here turns on (defaultTransition()), as one change:
   * the row edits a state or a state tab's animation, the node takes a transition and sets none (P7); null otherwise.
   */
  readonly startsTransition: string | null;
  /** The node's extra tokens that belong to the group (customTokens, E26 Custom chip), in order. */
  readonly custom: ReadonlyArray<string>;
  /**
   * On a row of a group a text style sets (STYLE_PARTS): the node's own text style at the row's breakpoint, set there
   * or below; else null.
   */
  readonly textStyle: string | null;
  /** The heading of the run the row belongs to (display.sectionLayout), or null; set as the sections are laid out. */
  readonly heading?: string | null;
  /** A developer's property (display `advanced`), drawn under its section's «More». */
  readonly advanced?: boolean;
  /**
   * An alignment (display `crossAxis`) whose element, or parent, does not lay out as a flex column at the row's
   * breakpoint: its cross axis runs top to bottom, so its icons, drawn for a column, turn a quarter.
   */
  readonly turned?: boolean;
}

/** A box-model row: one padding, margin or border width domain, edited by one widget over its groups (E35). */
export interface BoxModelRowModel {
  readonly kind: 'boxModel';
  readonly domain: string;
  /** The domain's groups the node allows, in the node's allowedGroups order. */
  readonly groups: ReadonlyArray<string>;
  readonly scope: StyleScope;
  readonly isSet: boolean;
  /** The slots' groups of a padding, margin or border width domain (boxModelDomains), null for the radius. */
  readonly box: BoxDomain | null;
  /** The radius group of each corner slot (cornerGroups) for the radius domain, null for the others. */
  readonly corners: CornerGroups | null;
  /** As GroupRowModel's. */
  readonly heading?: string | null;
  /** As GroupRowModel's. */
  readonly advanced?: boolean;
}

export type RowModel = GroupRowModel | BoxModelRowModel;

/** A manifest toggle of the selected node (P8: it belongs to the nodes its `node` names). */
export interface ToggleModel {
  readonly name: string;
  readonly label: string;
  readonly on: boolean;
}

/** A manifest option of the selected node (P8). */
export interface OptionModel {
  readonly name: string;
  readonly label: string;
  readonly value: string;
  readonly values: ReadonlyArray<OptionValue>;
  readonly custom?: 'svg';
}

/** One accordion section. */
export interface SectionModel {
  readonly id: string;
  readonly label: string;
  readonly icon: string;
  readonly rows: ReadonlyArray<RowModel>;
  readonly toggles: ReadonlyArray<ToggleModel>;
  readonly options: ReadonlyArray<OptionModel>;
  readonly bg: ReadonlyArray<BgSlot>;
  /** Groups and background images set on the node in this section (E18). */
  readonly badge: number;
}

/**
 * Why a set value has no control: the node's style preset replaces it (E53), or the node does not offer it
 * (legacy data the server would reject).
 */
export type InactiveReason = 'style' | 'unavailable';

/** A group that holds a value the editor does not offer as a control (§0.2.2). */
export interface InactiveModel {
  readonly group: string;
  readonly label: string;
  readonly reason: InactiveReason;
  /** The stored entries: style-map key → value key, in stored order. */
  readonly entries: ReadonlyArray<{ readonly key: string; readonly value: string }>;
}

/** The whole panel of one node (no section without a node). */
export interface PanelModel {
  readonly sections: ReadonlyArray<SectionModel>;
  readonly inactive: ReadonlyArray<InactiveModel>;
  /** The registry states the node can edit (editableStates), in registry order (N9, P7, P9). */
  readonly availableStates: ReadonlyArray<string>;
  /** The edit state: the requested one when the node can edit it, else null (Base). */
  readonly state: string | null;
  /** The tab of state (`hover` for the hover and the component hover), or null for Base. */
  readonly tab: string | null;
  /** Appearance groups the node allows that the style reference replaces (E53). */
  readonly replacedByStyle: ReadonlyArray<string>;
  /** The node allows no group at all (E24). */
  readonly noGroups: boolean;
}

/** What buildPanel reads. */
export interface PanelInput {
  readonly registry: EditorRegistry;
  readonly display: Display;
  readonly manifest: Manifest;
  readonly node: FlatNode | null;
  /** The first node of the edited variant (the component's root), or null. */
  readonly rootId: string | null;
  readonly settings: Settings;
  readonly breakpoint: string;
  /** The requested edit state (`hover`, `groupHover`), or null for base. */
  readonly state: string | null;
  /** A style preset applies to the node (effectiveRef is not null). */
  readonly refApplies: boolean;
  readonly visibility: VisibilityContext;
  /** The node is inside an item (a node the manifest marks `item`, P10); false when absent. */
  readonly inItem?: boolean;
  /** The node is itself an item; false when absent. */
  readonly isItem?: boolean;
  /** The node is inside a form field (a node the manifest marks `field`); false when absent. */
  readonly inField?: boolean;
  /** The node takes no focus itself and holds an element that does (core/formStates.ts focusHolders); false when absent. */
  readonly holdsFocus?: boolean;
}

/** The section of the transition groups, which never start the default transition themselves. */
export const TRANSITION_SECTION = 'transition';

/** The box-model domain the corner widget edits; the others are the box widget's. */
const RADIUS_DOMAIN = 'radius';

/** The custom tokens of a group that has none, shared so a row keeps the same value across builds. */
const NO_TOKENS: ReadonlyArray<string> = Object.freeze([]);

/**
 * @pre none.
 * @post Returns the section ids `display.stateSections` gives to state (empty for none or null), and with
 *       state omitted the ids it gives to any state.
 */
export function stateSectionIds(display: Display, state?: string | null): ReadonlySet<string> {
  const map = display.stateSections;
  if (state === undefined) {
    return new Set(Object.values(map).flat());
  }
  return new Set(state === null ? [] : (map[state] ?? []));
}

/**
 * @pre none.
 * @post Returns the section a group renders in on a node of profile: the `display.sectionOverrides` entry
 *       for (profile, group) when there is one (§0.2.13), else the group's registry section.
 */
export function sectionOf(group: string, def: GroupDef, profile: string, display: Display): string {
  return display.sectionOverrides.find((override) => override.profile === profile && override.group === group)?.section ?? def.section;
}

/**
 * @pre none.
 * @post Returns the scope a group edits for the active tab and state: the tab when the group is
 *       responsive, else base; the state when the group lists it, else none.
 */
export function scopeFor(def: GroupDef, breakpoint: string, state: string | null): StyleScope {
  return {
    bp: def.responsive ? breakpoint : 'base',
    state: state !== null && def.states.includes(state) ? state : null,
  };
}

/**
 * @pre none.
 * @post Returns the widget kind of a group: `display.groups.<g>.widget`, else the registry widget.
 */
export function widgetOf(group: string, def: GroupDef, display: Display): string {
  return display.groups[group]?.widget ?? def.widget;
}

/**
 * @pre none.
 * @post Returns whether a manifest toggle, option or ref belongs to node id (P8): id is one of its `node`s.
 */
/**
 * @pre def is an option of manifest; settings are the preset's.
 * @post Returns whether the option is offered: always without a condition, else while the option or toggle it names
 *       holds (its own value, else its default) one of the listed values.
 */
export function optionOffered(def: OptionDef, manifest: Manifest, settings: Settings): boolean {
  const rule = def.visibleWhen;
  if (rule === undefined) {
    return true;
  }
  if ('option' in rule) {
    return Object.entries(rule.option).every(([name, values]) => values.includes(settings.options[name] ?? manifest.options[name]?.default ?? ''));
  }
  return Object.entries(rule.toggle).every(([name, values]) => values.includes(settings.toggles[name] ?? manifest.toggles[name]?.default ?? false));
}

export function ownedBy(def: { readonly node: ReadonlyArray<string> }, id: string): boolean {
  return def.node.includes(id);
}

/**
 * @pre none.
 * @post Returns the section ids in display order: the registry sections first, in registry order, then
 *       any other id in extra, in first-seen order.
 */
export function sectionOrder(registry: EditorRegistry, extra: Iterable<string>): string[] {
  const order = registry.sections.map((section) => section.id);
  for (const id of extra) {
    if (!order.includes(id)) {
      order.push(id);
    }
  }
  return order;
}

/**
 * @pre none.
 * @post Returns the label of a section id: the registry label, else the id with its first letter upper-cased.
 */
export function sectionLabel(id: string, registry: EditorRegistry): string {
  const found = registry.sections.find((section) => section.id === id)?.label;
  return found ?? id.charAt(0).toUpperCase() + id.slice(1).replace(/-/g, ' ');
}

interface Bucket {
  rows: RowModel[];
  toggles: ToggleModel[];
  options: OptionModel[];
  bg: BgSlot[];
  badge: number;
}

/** What editableStates() reads: the panel input before an edit state is chosen. */
export type EditableInput = Omit<PanelInput, 'state'>;

/**
 * @pre none.
 * @post Returns whether group renders on input.node at all, memoized per group: the node allows nothing
 *       else, so this is a group of the registry that is not replaced by the style preset, whose
 *       visibleWhen holds at the breakpoint and whose background image, or gradient, is present when it requires one.
 */
function groupOffer(input: EditableInput): (group: string) => boolean {
  const { registry, display, node, settings, breakpoint, refApplies } = input;
  const nodeSettings = node !== null && Object.hasOwn(settings.nodes, node.id) ? settings.nodes[node.id] : undefined;
  const tag = effectiveTag(node, nodeSettings?.tag);
  // A group limited to some tags (display `tags`) shows on them, or where the node already stores a value in it.
  const tagFits = (group: string): boolean => {
    const tags = display.groups[group]?.tags;
    return tags === undefined || (tag !== null && tags.includes(tag)) || Object.hasOwn(nodeSettings?.style ?? {}, group);
  };
  const bgSettings = nodeSettings?.bg;
  // A gradient in the background colour is a background image too, which the image's size, position and repeat lay
  // out: a texture's tile.
  const bgColor = registry.groups.bgColor;
  const hasGradient = bgColor !== undefined && Object.values(styleMap(nodeSettings?.style?.bgColor)).some((value) => isCustomValue(bgColor, value));
  const hasBgImage = hasGradient || (node !== null && node.background && bgSettings !== undefined && ((bgSettings.image ?? null) !== null || (bgSettings.hover ?? null) !== null));
  const known = new Map<string, boolean>();
  return (group: string): boolean => {
    let found = known.get(group);
    if (found === undefined) {
      const def = registry.groups[group];
      found =
        node !== null &&
        def !== undefined &&
        !(def.appearance && refApplies) &&
        visibleWhen(def.visibleWhen, settings, node.id, breakpoint, input.visibility) &&
        (display.groups[group]?.requiresBg !== true || hasBgImage) &&
        tagFits(group);
      known.set(group, found);
    }
    return found;
  };
}

/**
 * @pre as editableStates; offered is groupOffer(input).
 * @post As editableStates.
 */
function statesOffered(input: EditableInput, offered: (group: string) => boolean): string[] {
  const { registry, display, manifest, node } = input;
  if (node === null) {
    return [];
  }
  const nodeSettings = Object.hasOwn(input.settings.nodes, node.id) ? input.settings.nodes[node.id] : undefined;
  const choiceContext = {
    registry,
    display,
    category: manifest.category,
    rootId: input.rootId,
    node,
    settings: nodeSettings,
    activeStates: TABS_STATES.filter((state) => takesActiveState(manifest.editor, state, node.id)),
    runtimeStates: [...runtimeStatesOf(manifest.editor, node.id), ...scrolledStatesOf(manifest.editor, node.id, input.visibility.parentOf), ...stickyStatesOf(input.settings.nodes, node.id, input.visibility.parentOf)],
    inItem: input.inItem === true,
    isItem: input.isItem === true,
    inField: input.inField === true,
    holdsFocus: input.holdsFocus === true,
  };
  /** Whether group gives something to set under state: it takes the state, or sits in a section the state owns other than the transition, which only times the others. */
  const setsAt = (group: string, state: string): boolean => {
    const def = registry.groups[group];
    if (def === undefined) {
      return false;
    }
    const section = sectionOf(group, def, node.profile, display);
    return def.states.includes(state) || (section !== TRANSITION_SECTION && stateSectionIds(display, state).has(section));
  };
  return registry.states
    .map((st) => st.key)
    .filter(
      (st) =>
        offersState(st, choiceContext) &&
        (node.allowedGroups.some((group) => offered(group) && setsAt(group, st)) ||
          // A styled node may take another style preset there (stateRefs, P10).
          (input.refApplies && node.styleRef !== null && REF_STATES.includes(st)) ||
          (node.background && BG_SLOTS.some((slot) => display.bgSlots[slot] !== undefined && (display.bgSlots[slot]?.state ?? null) === st))),
    );
}

/**
 * The edit states a node offers (P7, P9, P10): the one rule the view store's edit state and the panel's
 * state tabs both read.
 *
 * @pre input.settings is canonical for input.manifest's variant; input.node is a node of that variant or null.
 * @post Returns the registry states input.node can edit, in registry order ([] without a node): each state
 *       offersState() allows for which the node has something to set: a group it offers (not replaced by
 *       its style preset, visible at the breakpoint, its image present) that takes the state or
 *       sits in a section `display.stateSections` gives the state, other than the transition section; for a
 *       container state, a style preset that applies to it (its preset while hovered, P10); or a background
 *       slot `display.bgSlots` puts in the state, on a node that takes a background.
 */
export function editableStates(input: EditableInput): string[] {
  return statesOffered(input, groupOffer(input));
}

/**
 * Builds the panel of a node (P4 §6.1, P7).
 *
 * @pre input.settings is canonical for input.manifest's variant; input.node is a node of that variant.
 * @post Returns the panel model of the tab of input.state (Base for null, or when input.state is not one of
 *       editableStates(input)):
 *       - groups: the node's allowedGroups, each in sectionOf(); inside a section, the groups native to it
 *         in registry order, then the groups a section override moved there, in registry order (the
 *         merged Border-in-Button order, E21); an appearance group replaced by the style reference is
 *         never a row, and goes to `inactive` when it holds a value; a group whose
 *         visibleWhen fails at the breakpoint is left out, and so is a `requiresBg` group of a node with
 *         no background image. The Base tab leaves out the sections of every state tab; a state tab keeps
 *         its own sections (rows at base) and the groups that take the state (rows at the state). The
 *         box-model groups of one domain make one row, placed where the first of them is;
 *       - toggles and options: the manifest ones that belong to the node (its id in their `node`), in
 *         manifest order, in their section, in Base only;
 *       - background slots: each in its `display.bgSlots` section, in the tab of its `state`, for nodes
 *         that take a background; a slot without a `display.bgSlots` entry is left out;
 *       - sections: registry order, then unknown ids in first-seen order; empty sections left out;
 *       - availableStates: editableStates(input); tab: the tab of the edit state (tabOf), null for Base.
 */
export function buildPanel(input: PanelInput): PanelModel {
  const { registry, display, manifest, node, settings, breakpoint, refApplies } = input;
  const buckets = new Map<string, Bucket>();
  const bucket = (id: string): Bucket => {
    let found = buckets.get(id);
    if (found === undefined) {
      found = { rows: [], toggles: [], options: [], bg: [], badge: 0 };
      buckets.set(id, found);
    }
    return found;
  };

  const style = node !== null && Object.hasOwn(settings.nodes, node.id) ? (settings.nodes[node.id]?.style ?? {}) : {};
  const bgSettings = node !== null && Object.hasOwn(settings.nodes, node.id) ? settings.nodes[node.id]?.bg : undefined;
  const inactive: InactiveModel[] = [];
  const replacedByStyle: string[] = [];
  const allowed = node?.allowedGroups ?? [];
  const rank = new Map(registry.order.map((group, index) => [group, index]));
  const moved = (group: string): number => {
    const def = registry.groups[group];
    return node !== null && def !== undefined && sectionOf(group, def, node.profile, display) !== def.section ? 1 : 0;
  };
  // Inside a section: its own groups in the order display.sectionLayout gives (registry order without one), a
  // developer's property after them, then the groups an override moved there.
  const placed = (group: string): number => {
    const def = registry.groups[group];
    const index = node !== null && def !== undefined ? (display.sectionLayout[sectionOf(group, def, node.profile, display)]?.order.indexOf(group) ?? -1) : -1;
    return (display.groups[group]?.advanced === true ? 2e6 : 0) + (index >= 0 ? index : 1e6 + (rank.get(group) ?? 0));
  };
  const ordered = [...allowed].sort((a, b) => moved(a) - moved(b) || placed(a) - placed(b));
  const tabbed = stateSectionIds(display);
  const offered = groupOffer(input);
  const availableStates = statesOffered(input, offered);
  const requested = input.state;
  const state = requested !== null && availableStates.includes(requested) ? requested : null;
  const ownSections = stateSectionIds(display, state);
  const transitionMissing = allowed.includes('transition') && !Object.hasOwn(style, 'transition');
  const textStyle = effectiveValue(Object.hasOwn(style, 'textStyle') ? style.textStyle : undefined, { bp: breakpoint, state: null }, registry);

  const boxRows = new Map<string, { kind: 'boxModel'; domain: string; groups: string[]; scope: StyleScope; isSet: boolean; box: BoxDomain | null; corners: CornerGroups | null }>();
  const custom = customTokens(node !== null && Object.hasOwn(settings.nodes, node.id) ? settings.nodes[node.id]?.extra : undefined, registry);

  if (node !== null) {
    for (const group of ordered) {
      const def = registry.groups[group];
      if (def === undefined) {
        continue;
      }
      const stored = Object.hasOwn(style, group) ? style[group] : undefined;
      const entries = Object.entries(styleMap(stored)).map(([key, value]) => ({ key, value }));
      const replaced = def.appearance && refApplies;
      if (replaced) {
        replacedByStyle.push(group);
      }
      if (replaced) {
        if (entries.length > 0) {
          inactive.push({ group, label: groupLabel(group, registry, display), reason: 'style', entries });
        }
        continue;
      }
      if (!offered(group)) {
        continue;
      }
      const section = sectionOf(group, def, node.profile, display);
      const owned = ownSections.has(section);
      if (state === null ? tabbed.has(section) : !owned && !def.states.includes(state)) {
        continue;
      }
      const target = bucket(section);
      const scope = scopeFor(def, breakpoint, owned ? null : state);
      const isSet = entries.some((entry) => (scopeOfKey(entry.key, registry)?.state ?? null) === scope.state);
      if (isSet) {
        target.badge++;
      }
      const widget = widgetOf(group, def, display);
      if (widget === 'boxModel' && def.boxModel !== null) {
        const key = `${section}:${def.boxModel.domain}`;
        const existing = boxRows.get(key);
        if (existing === undefined) {
          const row = { kind: 'boxModel' as const, domain: def.boxModel.domain, groups: [group], scope, isSet, box: null, corners: null };
          boxRows.set(key, row);
          target.rows.push(row);
        } else {
          existing.groups.push(group);
          existing.isSet = existing.isSet || isSet;
        }
        continue;
      }
      target.rows.push({
        kind: 'group',
        group,
        label: groupLabel(group, registry, display),
        widget,
        responsive: def.responsive,
        scope,
        stored: stored ?? null,
        value: ownValue(stored, scope),
        inherited: inheritedValue(stored, scope, registry),
        isSet,
        startsTransition: transitionMissing && state !== null && section !== TRANSITION_SECTION ? state : null,
        custom: custom.get(group) ?? NO_TOKENS,
        textStyle: Object.hasOwn(STYLE_PARTS, group) ? textStyle : null,
        turned: crossTurned(display.groups[group]?.crossAxis, node.id, input),
      });
    }
    for (const row of boxRows.values()) {
      if (row.domain === RADIUS_DOMAIN) {
        row.corners = cornerGroups(row.groups, registry);
      } else {
        row.box = boxModelDomains(row.groups, registry)[0] ?? null;
      }
    }

    for (const [group, stored] of Object.entries(style)) {
      if (!allowed.includes(group) || registry.groups[group] === undefined) {
        const entries = Object.entries(styleMap(stored)).map(([key, value]) => ({ key, value }));
        if (entries.length > 0) {
          inactive.push({ group, label: registry.groups[group] === undefined ? group : groupLabel(group, registry, display), reason: 'unavailable', entries });
        }
      }
    }

    if (node.background) {
      for (const slot of BG_SLOTS) {
        const placed = display.bgSlots[slot];
        if (placed === undefined || (placed.state ?? null) !== state) {
          continue;
        }
        const target = bucket(placed.section);
        target.bg.push(slot);
        if (bgSettings !== undefined && (bgSettings[slot] ?? null) !== null) {
          target.badge++;
        }
      }
    }
  }

  if (state === null && node !== null) {
    for (const [name, def] of Object.entries(manifest.toggles)) {
      if (ownedBy(def, node.id)) {
        bucket(def.section).toggles.push({ name, label: def.label, on: settings.toggles[name] ?? def.default });
      }
    }
    for (const [name, def] of Object.entries(manifest.options)) {
      if (ownedBy(def, node.id) && optionOffered(def, manifest, settings)) {
        bucket(def.section).options.push({ name, label: def.label, value: settings.options[name] ?? def.default, values: def.values, ...(def.custom === undefined ? {} : { custom: def.custom }) });
      }
    }
  }

  const sections: SectionModel[] = [];
  for (const id of sectionOrder(registry, buckets.keys())) {
    const content = buckets.get(id);
    if (content === undefined || content.rows.length + content.toggles.length + content.options.length + content.bg.length === 0) {
      continue;
    }
    sections.push({
      id,
      label: sectionLabel(id, registry),
      icon: registry.sections.find((section) => section.id === id)?.icon ?? '',
      rows: laidOut(content.rows, display.sectionLayout[id], display),
      toggles: content.toggles,
      options: content.options,
      bg: content.bg,
      badge: content.badge,
    });
  }

  return {
    sections,
    inactive,
    availableStates,
    state,
    tab: state === null ? null : tabOf(state, registry, display),
    replacedByStyle,
    noGroups: node !== null && allowed.length === 0,
  };
}

/**
 * @pre nodeId is a node of input's variant.
 * @post Returns whether an alignment following axis ('self': the node's own cross axis, 'parent': its parent's) runs top
 *       to bottom at input.breakpoint: that element lays out as anything but a flex column there; false without axis or
 *       without a parent.
 */
function crossTurned(axis: 'self' | 'parent' | undefined, nodeId: string, input: PanelInput): boolean {
  const id = axis === 'self' ? nodeId : axis === 'parent' ? input.visibility.parentOf(nodeId) : null;
  if (id === null) {
    return false;
  }
  const style = Object.hasOwn(input.settings.nodes, id) ? input.settings.nodes[id]?.style : undefined;
  return effectiveValue(style?.flexDirection, { bp: input.breakpoint, state: null }, input.registry) !== 'column';
}

/**
 * @pre rows are a section's rows in their order; layout is that section's display.sectionLayout entry, if any.
 * @post Returns the rows, each with its run's heading (the subheading of the last run opened at or before its first
 *       group's place in layout.order, so a run keeps its heading when the group that opens it does not show; null
 *       before the first run, without a layout and for an advanced row) and whether it is advanced (display `advanced`).
 */
function laidOut(rows: ReadonlyArray<RowModel>, layout: SectionLayout | undefined, display: Display): RowModel[] {
  const runs = layout === undefined ? [] : Object.entries(layout.subheadings).map(([group, heading]) => ({ at: layout.order.indexOf(group), heading })).sort((a, b) => b.at - a.at);
  return rows.map((row) => {
    const groups = row.kind === 'group' ? [row.group] : row.groups;
    const advanced = groups.every((group) => display.groups[group]?.advanced === true);
    const at = layout === undefined ? -1 : Math.min(...groups.map((group) => layout.order.indexOf(group)).filter((index) => index >= 0));
    const heading = advanced || !Number.isFinite(at) ? null : (runs.find((run) => run.at <= at)?.heading ?? null);
    return { ...row, heading, advanced };
  });
}

/**
 * @pre none.
 * @post Returns the breakpoint keys at which the node holds any value, for the breakpoint-tab markers: the
 *       keys of its style values and of its style presets under a container state (stateRefs, P10); a state
 *       key counts for its breakpoint, a bare state key or `base` for base.
 */
export function breakpointsWithValues(settings: Settings, nodeId: string | null, registry: EditorRegistry): Set<string> {
  const found = new Set<string>();
  if (nodeId === null || !Object.hasOwn(settings.nodes, nodeId)) {
    return found;
  }
  const node = settings.nodes[nodeId];
  const bpKeys = new Set(registry.breakpoints.map((bp) => bp.key));
  const keys = [...Object.values(node?.style ?? {}).flatMap((value) => Object.keys(styleMap(value))), ...Object.keys(node?.stateRefs ?? {})];
  for (const key of keys) {
    found.add(key.split(':').find((part) => bpKeys.has(part)) ?? 'base');
  }
  return found;
}

/**
 * @pre none.
 * @post Returns the scope a style-map key stands for (`md:hover` → `{bp: 'md', state: 'hover'}`), or null
 *       for a key the registry does not know.
 */
export function scopeOfKey(key: string, registry: EditorRegistry): StyleScope | null {
  const parsed = parseStyleKey(key, registry);
  return parsed === null ? null : { bp: parsed.breakpoint?.key ?? 'base', state: parsed.state?.key ?? null };
}

const tokenOwners = new WeakMap<object, Map<string, string>>();

/**
 * @pre none.
 * @post Returns class token → the first group in registry.order whose values compile to it (memoized).
 */
function ownersOf(registry: EditorRegistry): Map<string, string> {
  let owners = tokenOwners.get(registry);
  if (owners === undefined) {
    owners = new Map();
    for (const group of registry.order) {
      for (const entry of registry.groups[group]?.values ?? []) {
        for (const token of splitTokens(entry.class)) {
          if (!owners.has(token)) {
            owners.set(token, group);
          }
        }
      }
    }
    tokenOwners.set(registry, owners);
  }
  return owners;
}

/**
 * @pre none.
 * @post Returns group → the extra tokens that belong to it (E26 "Custom" chip): a token whose variants are
 *       the prefixes of registry breakpoints and states (`md`, `hover`, `group-hover/fl`), and whose utility
 *       is a class token of one of the group's values (the first such group in registry.order) or, failing
 *       that, matches the group's `match` pattern (the first such group). Tokens of no group are left out.
 */
export function customTokens(extra: string | undefined, registry: EditorRegistry): Map<string, string[]> {
  const byGroup = new Map<string, string[]>();
  if (extra === undefined || extra.trim() === '') {
    return byGroup;
  }
  const owners = ownersOf(registry);
  for (const token of splitTokens(extra)) {
    const { variants, utility } = splitVariants(token);
    if (!variants.every((variant) => breakpointOfVariant(variant, registry) !== null || stateOfVariant(variant, registry) !== null)) {
      continue;
    }
    const bare = utility.replace(/^!|!$/g, '');
    const owner =
      owners.get(bare) ??
      registry.order.find((group) => {
        const pattern = registry.groups[group]?.match ?? null;
        return pattern !== null && registryPattern(pattern)?.test(bare) === true;
      });
    if (owner !== undefined) {
      byGroup.set(owner, [...(byGroup.get(owner) ?? []), token]);
    }
  }
  return byGroup;
}
