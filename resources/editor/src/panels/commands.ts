/**
 * How panel edits become commands (P4 §5.3): a widget's value change at a scope, a list of box-model
 * edits and the Clear of an inactive value. The panel never changes the settings any other way.
 */
import { type InactiveModel } from './model';
import { defaultTransition } from '../core/states';
import { type Command, clearStyle, clearStyleKeys, clearWithDependentsAt, combine, setStyle, setStyles } from '../commands';
import type { Display } from '../types/registry';
import type { StyleScope } from '../types/settings';

/** A value change of one group at the edited scope (null clears it). */
export interface StyleEdit {
  readonly group: string;
  readonly value: string | null;
}

/**
 * @pre none.
 * @post Returns the command for edit on node at scope: setStyle for a value; for null, clearWithDependentsAt
 *       at the scope's breakpoint, named by the group's display label in lower case, when display marks the
 *       group clearsDependents (its dependents go with it, at that breakpoint only: Q12), else clearStyle.
 */
export function styleCommand(nodeId: string, scope: StyleScope, edit: StyleEdit, display: Display): Command {
  if (edit.value !== null) {
    return setStyle(nodeId, edit.group, scope, edit.value);
  }
  const shown = display.groups[edit.group];
  if (shown?.clearsDependents === true) {
    return clearWithDependentsAt(nodeId, edit.group, scope.bp, shown.label.toLowerCase());
  }
  return clearStyle(nodeId, edit.group, scope);
}

/**
 * @pre the node allows the transition groups when startsTransition is a state.
 * @post Returns styleCommand for edit; when edit sets a value and startsTransition is a state that starts one, one
 *       command (one undo entry, same key) that also sets defaultTransition(startsTransition) at base (P7: a first
 *       hover value animates, timed by its state's role).
 */
export function rowCommand(nodeId: string, scope: StyleScope, edit: StyleEdit, display: Display, startsTransition: string | null): Command {
  const command = styleCommand(nodeId, scope, edit, display);
  const transition = defaultTransition(startsTransition);
  if (edit.value === null || transition.length === 0) {
    return command;
  }
  return combine(command.key, command.label, [command, setStyles(nodeId, { bp: 'base', state: null }, transition)]);
}

/**
 * @pre edits is not empty.
 * @post Returns one command for all of edits on node at scope (one undo entry): styleCommand for a single
 *       edit, setStyles for several (box model link, unlink and side edits, E35).
 */
export function editsCommand(nodeId: string, scope: StyleScope, edits: ReadonlyArray<StyleEdit>, display: Display): Command {
  const [first] = edits;
  return edits.length === 1 && first !== undefined ? styleCommand(nodeId, scope, first, display) : setStyles(nodeId, scope, edits);
}

/**
 * @pre item comes from the panel model of node nodeId.
 * @post Returns one command (one undo entry) removing every stored entry item lists, by its style-map key.
 */
export function clearInactiveCommand(nodeId: string, item: InactiveModel): Command {
  return clearStyleKeys(nodeId, item.group, item.entries.map((entry) => entry.key));
}
