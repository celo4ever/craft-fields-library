/**
 * A custom gradient (the registry's custom kind `gradient`): a Figma gradient fill the importer translated exactly
 * (docs/figma/CONTRACTS.md §4). The editor shows it and can clear it, but offers no gradient editor: its value is the
 * design's, written by an import.
 */
import { isCustomValue } from '../core/normalize';
import type { GroupDef } from '../types/registry';

/** How a custom gradient value is named in the panel. */
export const CUSTOM_GRADIENT_LABEL = 'Custom gradient';

/**
 * @pre none.
 * @post Returns the CSS image of value when it is a custom gradient value of group (its custom kind `gradient`, in
 *       canonical form): the Tailwind arbitrary value with every `_` read as a space, as Tailwind reads it (the
 *       syntax has no escaped underscore); null otherwise.
 */
export function customGradientCss(group: GroupDef | null, value: string | null | undefined): string | null {
  if (group === null || group.custom?.kind !== 'gradient' || value === null || value === undefined || !isCustomValue(group, value)) {
    return null;
  }
  return value.replaceAll('_', ' ');
}
