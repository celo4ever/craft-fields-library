/**
 * The runtime states (docs/specs/P15-EVERY-VALUE.md): the marks the front-end runtime sets, which presets style: a
 * disclosure's `aria-expanded` (`expanded` on the toggle, `inExpanded` inside it), a panel it opens (`closed` without
 * `data-fl-open`), the look an element appears from (`starting`), a control whose motion was paused (`paused`,
 * `inPaused`) and a nav while the page scrolls (`scrolled`, `scrollHidden`). A node takes one only where the
 * manifest's `editor.states` names it. These rules mirror PHP (`Registry::RUNTIME_STATES`,
 * `ComponentDefinition::takesRuntimeState()`, `SettingsValidator`). The stuck states (`stuck`, `inStuck`,
 * docs/specs/STICKY.md) are runtime marks too, which a node takes by its settings instead (`Registry::STICKY_STATES`,
 * `Registry::sticks()`), and so is the look inside a scrolled header (`inScrolled`), which a node takes inside one its
 * manifest names for scrolled (`Registry::IN_SCROLLED`).
 */

/** The runtime states (`Registry::RUNTIME_STATES`), in registry order. */
export const RUNTIME_STATES: ReadonlyArray<string> = Object.freeze(['expanded', 'inExpanded', 'closed', 'starting', 'paused', 'inPaused', 'scrolled', 'scrollHidden', 'ended', 'inEnded', 'current', 'loop', 'backgroundVideo']);

/** The stuck states (`Registry::STICKY_STATES`), in registry order. */
export const STICKY_STATES: ReadonlyArray<string> = Object.freeze(['stuck', 'inStuck']);

/** The look inside a scrolled header (`Registry::IN_SCROLLED`). */
export const IN_SCROLLED = 'inScrolled';

/**
 * @pre none.
 * @post Returns whether state is a runtime state, the stuck states and the look inside a scrolled header included.
 */
export function isRuntimeState(state: string): boolean {
  return RUNTIME_STATES.includes(state) || STICKY_STATES.includes(state) || state === IN_SCROLLED;
}

/**
 * @pre style is a node's style map, or undefined.
 * @post Returns whether it sets position sticky at some breakpoint (`Registry::sticks()`).
 */
export function sticks(style: Readonly<Record<string, unknown>> | undefined): boolean {
  const position = style?.position;
  return position === 'sticky' || (typeof position === 'object' && position !== null && Object.values(position).includes('sticky'));
}

/**
 * @pre nodes are the edited preset's node settings; parentOf gives a node's tree parent, null at the root.
 * @post Returns the stuck states node nodeId takes, in registry order: stuck when its own position is sticky, inStuck
 *       when a node around it is (`SettingsValidator`).
 */
export function stickyStatesOf(nodes: Readonly<Record<string, { readonly style?: Readonly<Record<string, unknown>> } | undefined>>, nodeId: string, parentOf: (id: string) => string | null): string[] {
  const states: string[] = [];
  if (sticks(nodes[nodeId]?.style)) {
    states.push('stuck');
  }
  for (let at = parentOf(nodeId); at !== null; at = parentOf(at)) {
    if (sticks(nodes[at]?.style)) {
      states.push('inStuck');
      break;
    }
  }
  return states;
}

/**
 * @pre state is a runtime state.
 * @post Returns whether node nodeId of a component whose editor block is editor may take state: `editor.states` names it
 *       for that state (`ComponentDefinition::takesRuntimeState()`).
 */
export function takesRuntimeState(editor: { readonly states?: Readonly<Record<string, ReadonlyArray<string>>> | ReadonlyArray<never> }, state: string, nodeId: string): boolean {
  const states = editor.states;
  return states !== undefined && !Array.isArray(states) && ((states as Readonly<Record<string, ReadonlyArray<string>>>)[state] ?? []).includes(nodeId);
}

/**
 * @pre none.
 * @post Returns the runtime states node nodeId may take, in registry order.
 */
export function runtimeStatesOf(editor: Parameters<typeof takesRuntimeState>[0], nodeId: string): string[] {
  return RUNTIME_STATES.filter((state) => takesRuntimeState(editor, state, nodeId));
}

/**
 * @pre parentOf gives a node's tree parent, null at the root.
 * @post Returns ['inScrolled'] when a node around node nodeId takes scrolled (`SettingsValidator`), else none.
 */
export function scrolledStatesOf(editor: Parameters<typeof takesRuntimeState>[0], nodeId: string, parentOf: (id: string) => string | null): string[] {
  for (let at = parentOf(nodeId); at !== null; at = parentOf(at)) {
    if (takesRuntimeState(editor, 'scrolled', at)) {
      return [IN_SCROLLED];
    }
  }
  return [];
}
