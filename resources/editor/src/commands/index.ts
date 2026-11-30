/** Commands (P4 §5.3): the only way editor code changes the edited settings, through the store's execute(). */
export type { Command, CommandContext, CommandEffect } from './types';
export {
  clearGroup,
  clearStyle,
  clearStyleKeys,
  combine,
  clearWithDependentsAt,
  moveState,
  scopeKey,
  setBg,
  setExtra,
  setGroupValue,
  setMeta,
  setOption,
  setRef,
  setNodeTag,
  setStateRef,
  setRefs,
  setSample,
  setStyle,
  setStyles,
  setToggle,
} from './factories';
export { COALESCE_MS, HISTORY_LIMIT, History, type HistoryEntry, type Snapshot, mergeEffects } from './history';
export { type ShortcutAction, type ShortcutHandlers, isTextInput, shortcutFor, shortcutListener, useEditorShortcuts } from './shortcuts';
export { changeProblem } from './validate';
export { cloneJson, deepEqual, deepFreeze, share } from './snapshot';
