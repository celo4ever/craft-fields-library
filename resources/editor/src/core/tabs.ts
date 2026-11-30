/**
 * The active look (docs/figma/J6-TABS.md): the states `active` (`data-active:`, on the element the runtime marks active
 * itself) and `activeTab` (`in-data-active:`, inside the active tab). A tabs component (`editor.tabs`) may use both;
 * another only `active`, on the nodes its runtime marks active (`editor.active`, a pricing block's switch buttons).
 * These rules mirror PHP (`Registry::TABS_STATES`, `ComponentDefinition::takesActiveState()`, `SettingsValidator`).
 */

/** The states of the active look (`Registry::TABS_STATES`). */
export const TABS_STATES: ReadonlyArray<string> = Object.freeze(['active', 'activeTab']);

/**
 * @pre none.
 * @post Returns whether state is one of the active look's states.
 */
export function isTabsState(state: string): boolean {
  return TABS_STATES.includes(state);
}

/**
 * @pre state is one of TABS_STATES.
 * @post Returns whether node nodeId of a component whose editor block is editor may take state: `activeTab` in a tabs
 *       component only; `active` in a tabs component or on a node `editor.active` names
 *       (`ComponentDefinition::takesActiveState()`).
 */
export function takesActiveState(editor: { readonly tabs?: boolean; readonly active?: ReadonlyArray<string> }, state: string, nodeId: string): boolean {
  return editor.tabs === true || (state === 'active' && (editor.active ?? []).includes(nodeId));
}
