/**
 * How the editor names a group and a stored value (P4 §3.1): its `display` label, else the registry's, else
 * its key. Every pane names them through here: the panel rows and their inactive values, the widgets, the
 * Advanced box's suggestions and the save messages.
 */
import { CUSTOM_GRADIENT_LABEL, customGradientCss } from './gradient';
import { CUSTOM_SHADOW_LABEL, customShadowCss } from './shadow';
import type { WidgetDisplayValue } from './types';
import type { Display, EditorRegistry } from '../types/registry';

/**
 * @pre none.
 * @post Returns the label of group: `display.groups.<g>.label`, else the registry label, else fallback (the
 *       group's name by default).
 */
export function groupLabel(group: string, registry: Pick<EditorRegistry, 'groups'>, display: Pick<Display, 'groups'>, fallback: string = group): string {
  return display.groups[group]?.label ?? registry.groups[group]?.label ?? fallback;
}

/**
 * @pre none.
 * @post Returns the option's label: the display label, else the registry value label, else the value key.
 */
export function optionLabel(value: string, registryLabel: string | undefined, display: WidgetDisplayValue | undefined): string {
  if (display?.label !== undefined && display.label !== '') {
    return display.label;
  }
  if (registryLabel !== undefined && registryLabel !== '') {
    return registryLabel;
  }
  return value;
}

/**
 * @pre none.
 * @post Returns the label of a stored value key of group: its option's label (optionLabel) when the group
 *       offers it, CUSTOM_GRADIENT_LABEL for a custom gradient, CUSTOM_SHADOW_LABEL for a custom shadow, else the
 *       value itself (an exact value reads as
 *       written).
 */
export function valueLabel(group: string, value: string, registry: Pick<EditorRegistry, 'groups'>, display: Pick<Display, 'values'>): string {
  const def = registry.groups[group] ?? null;
  const entry = def?.values.find((item) => item.value === value);
  if (entry !== undefined) {
    return optionLabel(value, entry.label, display.values[group]?.[value]);
  }
  if (customGradientCss(def, value) !== null) {
    return CUSTOM_GRADIENT_LABEL;
  }
  return customShadowCss(def, value) === null ? value : CUSTOM_SHADOW_LABEL;
}
