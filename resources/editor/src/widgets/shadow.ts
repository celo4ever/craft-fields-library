/**
 * A custom shadow (the registry's custom kind `shadow`): a Figma drop or inner shadow the importer translated exactly
 * (docs/figma/CONTRACTS.md §4). The editor shows it and can clear it, but offers no shadow editor: its value is the
 * design's, written by an import.
 */
import { isCustomValue } from '../core/normalize';
import type { GroupDef } from '../types/registry';

/** How a custom shadow value is named in the panel. */
export const CUSTOM_SHADOW_LABEL = 'Custom shadow';

/**
 * @pre none.
 * @post Returns the CSS box-shadow of value when it is a custom shadow value of group (its custom kind `shadow`, in
 *       canonical form): the Tailwind arbitrary value with every `_` read as a space, as Tailwind reads it (the syntax
 *       has no escaped underscore); null otherwise.
 */
export function customShadowCss(group: GroupDef | null, value: string | null | undefined): string | null {
  if (group === null || group.custom?.kind !== 'shadow' || value === null || value === undefined || !isCustomValue(group, value)) {
    return null;
  }
  return value.replaceAll('_', ' ');
}
