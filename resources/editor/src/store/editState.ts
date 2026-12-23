/**
 * The edit state (P7, P9, P10): the state tabs of the panel and the choice inside a tab. Base is a tab of
 * its own; every registry state belongs to the tab `display.stateTriggers` names for it, else to a tab of its
 * own, so the hover, the item hover and the component hover form one Hover tab whose choice reads "Activates
 * on: This element | The item | The component". The choices are the tab's states the node can edit
 * (panels/model.ts editableStates, the one rule); the edit state is one of them: it follows the node's data
 * (a state other than the tab's own wins when the node holds values in it, then the tab's own state), and
 * with no value yet the choice the user made on the node, else the tab's own state. A tab with no choice
 * edits Base. Pure: it reads the registry, the display and a node's settings.
 */
import { splitTokens } from '../core/compile';
import { COMPONENT_HOVER, allowsComponentHover, allowsStyleHover, stateValues } from '../core/componentHover';
import { ITEM_STATES } from '../core/states';
import { CONTROL_STATES, FIELD_STATES, takesControlState } from '../core/formStates';
import { FOCUS_INSIDE, POSITION_STATES, SIBLING_HOVER, STYLE_STATES } from '../core/states';
import { isTabsState } from '../core/tabs';
import { isRuntimeState } from '../core/runtimeStates';
import { hasStateVariant } from '../core/extraConflicts';
import type { FlatNode } from '../types/manifest';
import type { Display, EditorRegistry } from '../types/registry';
import type { NodeSettings } from '../types/settings';

/** The key of the Base tab, which is also the base edit state. */
export const BASE_TAB = 'base';

/** One choice of a tab: an edit state and its label there ("This element"). */
export interface StateChoice {
  readonly state: string;
  readonly label: string;
}

/** A panel tab: its key (`base` or the state key that names it), its label and its states in registry order. */
export interface StateTab {
  readonly key: string;
  readonly label: string;
  readonly states: ReadonlyArray<StateChoice>;
}

/** What the choice of a node reads. */
export interface ChoiceContext {
  readonly registry: EditorRegistry;
  readonly display: Display;
  /** The edited component's manifest category. */
  readonly category: string;
  /** The first node of the edited variant, or null. */
  readonly rootId: string | null;
  readonly node: Pick<FlatNode, 'id'> & Partial<Pick<FlatNode, 'profile' | 'tag' | 'focusable'>> | null;
  /** The node's own settings, or undefined when it sets nothing. */
  readonly settings: NodeSettings | undefined;
  /** The active look's states the node may take (manifest `editor.tabs`, `editor.active`, J6); none when absent. */
  readonly activeStates?: ReadonlyArray<string>;
  /** Whether the node is inside an item (a node the manifest marks `item`, P10); false when absent. */
  readonly inItem?: boolean;
  /** Whether the node is itself an item, whose first and last item looks it may take; false when absent. */
  readonly isItem?: boolean;
  /** Whether the node is inside a form field (a node the manifest marks `field`); false when absent. */
  readonly inField?: boolean;
  /** Whether the node takes no focus itself and holds an element that does (core/formStates.ts focusHolders); false when absent. */
  readonly holdsFocus?: boolean;
  /** The runtime states the node may take (manifest `editor.states`, core/runtimeStates.ts); none when absent. */
  readonly runtimeStates?: ReadonlyArray<string>;
}

/**
 * @pre none.
 * @post Returns the tab key of an edit state: `base` for base; for a registry state, the tab its
 *       `display.stateTriggers` entry names when that is a registry state, else the state itself.
 */
export function tabOf(state: string, registry: EditorRegistry, display: Display): string {
  if (state === BASE_TAB) {
    return BASE_TAB;
  }
  const tab = display.stateTriggers[state]?.tab;
  return tab !== undefined && registry.states.some((st) => st.key === tab) ? tab : state;
}

/**
 * @pre rootLabel is the label of the edited variant's root node, or null.
 * @post Returns the `display.stateTriggers` label of state ("The component"), its `{root}` the root's label in lower
 *       case ("The button", P13; "element" without one); null when the display has none for state.
 */
export function triggerLabel(state: string, display: Display, rootLabel: string | null = null): string | null {
  const label = display.stateTriggers[state]?.label;
  return label === undefined ? null : label.replace('{root}', rootLabel === null ? 'element' : rootLabel.toLowerCase());
}

/**
 * @pre rootLabel is as triggerLabel's.
 * @post Returns Base, then one tab per tab key in the registry order of its first state, labelled with the
 *       registry label of its key's state; each tab lists its states in registry order, labelled with their
 *       triggerLabel(), else their registry label. A display without stateTriggers gives one tab per state.
 */
export function stateTabs(registry: EditorRegistry, display: Display, rootLabel: string | null = null): StateTab[] {
  const tabs: Array<{ key: string; label: string; states: StateChoice[] }> = [{ key: BASE_TAB, label: 'Base', states: [] }];
  for (const st of registry.states) {
    const key = tabOf(st.key, registry, display);
    let tab = tabs.find((item) => item.key === key);
    if (tab === undefined) {
      tab = { key, label: registry.states.find((item) => item.key === key)?.label ?? key, states: [] };
      tabs.push(tab);
    }
    tab.states.push({ state: st.key, label: triggerLabel(st.key, display, rootLabel) ?? st.label });
  }
  return tabs;
}

/**
 * @pre none.
 * @post Returns whether the node settings hold a value under state: a style value at the state, alone or
 *       with a breakpoint, a style preset for it (stateRefs, P10), or an extra token carrying its variant.
 */
export function holdsState(settings: NodeSettings | undefined, state: string, registry: EditorRegistry): boolean {
  if (stateValues(settings?.style, state).length > 0) {
    return true;
  }
  if (Object.keys(settings?.stateRefs ?? {}).some((key) => key === state || key.endsWith(`:${state}`))) {
    return true;
  }
  return splitTokens(settings?.extra ?? '').some((token) => hasStateVariant(token, state, registry));
}

/**
 * @pre none.
 * @post Returns whether the component lets the node edit state, whatever its groups: always, except the
 *       component hover, which needs a category that may use it and a node other than the variant root (the
 *       root's own hover already is the component's, and `group-hover` never styles the group's own element);
 *       a root that holds component hover values keeps the choice, so they can be moved to This element. A runtime
 *       state (open, closed, appearing, paused, scrolled) needs a node the manifest's editor.states names. The
 *       active look (J6) needs a node that takes it (any in a tabs component, a pricing switch's buttons), the item hover (P10), its focus and the even item's look a node inside an item, the first, last and even item looks an item itself, a
 *       control's focus and pressed looks a node whose profile or element takes them (takesControlState()), and the style hover
 *       and focus (P13) a node of a button or link style below its root (the button whose hover or focus it is), or a node
 *       that already holds such values, so they can be cleared or moved.
 */
export function offersState(state: string, ctx: ChoiceContext): boolean {
  if (isTabsState(state)) {
    return ctx.node !== null && ((ctx.activeStates ?? []).includes(state) || holdsState(ctx.settings, state, ctx.registry));
  }
  if (isRuntimeState(state)) {
    return ctx.node !== null && ((ctx.runtimeStates ?? []).includes(state) || holdsState(ctx.settings, state, ctx.registry));
  }
  if (ITEM_STATES.includes(state)) {
    return ctx.node !== null && (ctx.inItem === true || holdsState(ctx.settings, state, ctx.registry));
  }
  if (POSITION_STATES.includes(state) || state === SIBLING_HOVER) {
    return ctx.node !== null && (ctx.isItem === true || holdsState(ctx.settings, state, ctx.registry));
  }
  if (CONTROL_STATES[state] !== undefined) {
    return ctx.node !== null && (takesControlState(state, ctx.node.profile ?? '', ctx.node.tag ?? '', ctx.node.focusable === true) || holdsState(ctx.settings, state, ctx.registry));
  }
  if (FIELD_STATES.includes(state)) {
    return ctx.node !== null && (ctx.inField === true || holdsState(ctx.settings, state, ctx.registry));
  }
  if (STYLE_STATES.includes(state)) {
    return ctx.node !== null && ((allowsStyleHover(ctx.category) && ctx.node.id !== ctx.rootId) || holdsState(ctx.settings, state, ctx.registry));
  }
  if (state === FOCUS_INSIDE) {
    return ctx.node !== null && (ctx.holdsFocus === true || holdsState(ctx.settings, state, ctx.registry));
  }
  if (state !== COMPONENT_HOVER) {
    return true;
  }
  if (ctx.node === null || !allowsComponentHover(ctx.category)) {
    return false;
  }
  return ctx.node.id !== ctx.rootId || holdsState(ctx.settings, state, ctx.registry);
}

/**
 * @pre tab comes from stateTabs(); available are the states the node can edit (panels/model.ts editableStates).
 * @post Returns the choices of tab that are available, in tab order; [] for Base.
 */
export function nodeChoices(tab: StateTab, available: ReadonlyArray<string>): StateChoice[] {
  return tab.states.filter((choice) => available.includes(choice.state));
}

/**
 * @pre choices are nodeChoices(tab, …) of the node whose settings ctx holds.
 * @post Returns the edit state of the node in tab: `base` for Base or a tab without choices (the node has
 *       nothing to set there); the only choice; else the first choice other than the tab's own state that
 *       holds values on the node, else the tab's own state when it holds values, else remembered when it is
 *       a choice, else the tab's own state (else the first choice).
 */
export function chosenState(tab: StateTab, choices: ReadonlyArray<StateChoice>, ctx: Pick<ChoiceContext, 'settings' | 'registry'>, remembered?: string): string {
  const [first] = choices;
  if (tab.key === BASE_TAB || first === undefined) {
    return BASE_TAB;
  }
  if (choices.length === 1) {
    return first.state;
  }
  const holding = choices.filter((choice) => holdsState(ctx.settings, choice.state, ctx.registry));
  const other = holding.find((choice) => choice.state !== tab.key);
  if (other !== undefined) {
    return other.state;
  }
  const [held] = holding;
  if (held !== undefined) {
    return held.state;
  }
  if (remembered !== undefined && choices.some((choice) => choice.state === remembered)) {
    return remembered;
  }
  return choices.some((choice) => choice.state === tab.key) ? tab.key : first.state;
}
