/**
 * The widget contract (P4-CONTRACTS §6.2): every `display.groups.<g>.widget` kind is one Vue component that
 * takes WidgetProps and emits `change(valueKey | null)`. Widgets never touch the editor store; the panel
 * (B) turns a change into a `setStyle` / `clearStyle` command.
 */
import type { DisplayValue, DisplayWidget } from '../types/registry';

/** A widget kind: one of the `display.groups.*.widget` values the registry export emits (DisplayBuilder::WIDGETS). */
export type WidgetKind = DisplayWidget;

/** Every widget kind, in the contract's order. */
export const WIDGET_KINDS: ReadonlyArray<WidgetKind> = Object.freeze([
  'colorDots',
  'alignButtons',
  'textSizeList',
  'focalGrid',
  'toggle',
  'sized',
  'segmented',
  'pills',
  'boxModel',
  'select',
  'visibility',
  'stroke',
]);

/** The mobile-first cascaded value shown when the edited scope has none (E40): the value key and the breakpoint it comes from. */
export interface InheritedValue {
  readonly value: string;
  readonly from: string;
}

/** The scope a widget edits: a breakpoint key (`base`, `sm`…) and a state key (`hover`) or null. */
export interface WidgetScope {
  readonly bp: string;
  readonly state: string | null;
}

/**
 * Props of every widget. `value` is the value key set at `scope` (null when unset), `inherited` the value
 * the cascade gives the scope when it has none (`from` is a style-map key: `base`, `md`, `md:hover`…),
 * `disabled` the panel's own disabling (read-only is added by the widget itself from the boot store).
 * The widget shows the group label (and its help) above the control and names the control with it;
 * `showLabel: false` hides it visually (the label stays the accessible name), for a host that draws its
 * own label. Default true.
 */
export interface WidgetProps {
  group: string;
  value: string | null;
  inherited: { value: string; from: string } | null;
  scope: { bp: string; state: string | null };
  disabled: boolean;
  showLabel?: boolean;
}

/** The single event of every widget: the new value key, or null to clear the scope. */
export interface WidgetEmits {
  (event: 'change', value: string | null): void;
}

/** `display.values.<group>.<valueKey>` (the registry's DisplayValue, with `preview` and `var`). */
export type WidgetDisplayValue = DisplayValue;

/** One selectable value of a group, merged from the registry value and its display metadata. */
export interface WidgetOption {
  readonly value: string;
  readonly class: string;
  readonly label: string;
  readonly icon: string | null;
  readonly swatch: string | null;
  readonly px: number | null;
  readonly provenance: string | null;
  readonly preview: Readonly<Record<string, string>> | null;
  readonly var: string | null;
  /** The heading a list puts the value under (a text style's name), or null. */
  readonly group: string | null;
  /** The breakpoint key the value is its group's value at, or null. */
  readonly breakpoint: string | null;
  /** The CSS value of a Brand variable that is no length (a line height `1.25`, a letter spacing `-0.02em`), or none. */
  readonly cssValue?: string | null;
}
