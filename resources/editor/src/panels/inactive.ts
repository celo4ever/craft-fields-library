/**
 * The panel's Inactive section (§0.2.2, E23, E53): how a stored value with no control is told to people,
 * where it is set, what it is and why it has no control here. Pure.
 */
import type { InactiveModel, InactiveReason } from './model';
import { scopeLabel } from '../widgets/cascade';
import { valueLabel } from '../widgets/labels';
import type { Display, EditorRegistry } from '../types/registry';

/**
 * @pre none.
 * @post Returns the sentence explaining reason.
 */
export function inactiveReason(reason: InactiveReason): string {
  switch (reason) {
    case 'style':
      return 'Replaced by the style preset.';
    default:
      return 'Not available on this element.';
  }
}

/**
 * @pre item comes from buildPanel over registry and display.
 * @post Returns item's entries as `<where>: <value>` (scopeLabel, valueLabel), in stored order, joined by ` · `.
 */
export function inactiveSummary(item: InactiveModel, registry: EditorRegistry, display: Display): string {
  return item.entries.map((entry) => `${scopeLabel(entry.key, registry)}: ${valueLabel(item.group, entry.value, registry, display)}`).join(' · ');
}
