/**
 * Editor widgets (P4-CONTRACTS §6.2), the public surface the panels are built on.
 *
 * - `widgetFor(kind)` gives the Vue component of a `display.groups.<g>.widget` kind. Every component takes
 *   WidgetProps and emits `change(valueKey | null)`; it never touches the editor store, and it disables
 *   itself when the editor is read-only (boot `canEdit` false). `inheritedValue()` computes its
 *   `inherited` prop from the node's style map (E40).
 * - `CornerRadius` edits the radius domain (P7: one radius, or one per corner) and emits `change(edits)`
 *   like BoxModel; the panel renders it for a radius row (`cornerGroups(allowedGroups, registry)`).
 * - `VisibilityChips` edits the visibility group (P8: one chip per breakpoint) and emits `change(value)`,
 *   the group's whole value; the panel renders it for a `visibility` row, and `widgetFor('visibility')`
 *   renders the group at one scope.
 * - `BoxModel` edits a whole padding, margin or border width domain (E35) and emits `change(edits)`, a list of
 *   `{group, value}` at the scope, to apply as one change. The panel renders it once per domain
 *   (`boxModelDomains(allowedGroups, registry)`) instead of one widget per box-model group;
 *   `widgetFor('boxModel')` renders a single slot group on its own.
 * - `PropertyLabel` is the label of a panel property (P7): inside a row that provides ROW_CONTEXT, every
 *   widget's label shows where its value comes from, a reset and the values per breakpoint.
 * - `StylePicker` picks a node `ref` (E52) or a manifest `refs` entry (§0.2.9); `AssetPicker` picks an asset
 *   uid through Craft's element selector modal (E57). Both emit `change(uid | null)`.
 * - `CommitInput` is a text or number input with a local draft committed on blur, Enter or a valid value (Q14).
 * - `CustomValueInput` is the exact-value input of a group that takes custom values (I3b): the sized, pills,
 *   segmented, text size, select and corner radius widgets add it, and it emits `change(value | null)` like them.
 * - `customGradientCss(group, value)` gives the CSS of a custom gradient value (a Figma gradient an import
 *   translated), which `ColorDots` lists among its colours as a swatch named `CUSTOM_GRADIENT_LABEL`.
 * - `colourOptions(options, vars, shown)` turns a colour group's options into the colour list's groups (colourMenu.ts),
 *   the SelectMenu options `ColorDots` and `StrokeWidget` list.
 * - `StrokeWidget` edits a stroke (P14): its sides' widths, linked or apart, and its brand colour at an opacity,
 *   through `parseStroke()` and `serializeStroke()`; it emits `change(value | null)` like the others.
 * - `Icon` draws an icon of the editor set (`icons.ts`).
 */
import type { Component } from 'vue';
import AlignButtons from './AlignButtons.vue';
import ColorDots from './ColorDots.vue';
import FocalGrid from './FocalGrid.vue';
import PillsWidget from './PillsWidget.vue';
import SegmentedWidget from './SegmentedWidget.vue';
import SelectWidget from './SelectWidget.vue';
import SizedWidget from './SizedWidget.vue';
import StrokeWidget from './StrokeWidget.vue';
import TextSizeList from './TextSizeList.vue';
import ToggleWidget from './ToggleWidget.vue';
import type { WidgetKind } from './types';

export type { InheritedValue, WidgetDisplayValue, WidgetEmits, WidgetKind, WidgetOption, WidgetProps, WidgetScope } from './types';
export { WIDGET_KINDS } from './types';
export { brandStyleOf, groupOptions, useWidgetGroup, type WidgetDisplayGroup, type WidgetGroup } from './useWidgetGroup';
export { groupLabel, optionLabel, valueLabel } from './labels';
export { effectiveValue, inheritedText, inheritedValue, ownValue, prefixedClass, scopeLabel, styleMap } from './cascade';
export { CUSTOM_GRADIENT_LABEL, customGradientCss } from './gradient';
export { colourOptions } from './colourMenu';
export { CUSTOM_SHADOW_LABEL, customShadowCss } from './shadow';
export { parseStroke, serializeStroke, uniformWidth, withWidth, type Stroke } from './stroke';
export {
  AXIS_OF,
  PAIR_OF,
  SIDES,
  axisSlots,
  boxModelDomains,
  boxState,
  boxSummary,
  canLink,
  cascadeKeys,
  collapseEdits,
  explodeEdits,
  isBoxModelGroup,
  sideEdits,
  sideSlots,
  slotState,
  type BoxDomain,
  type BoxDomainName,
  type BoxModelEdit,
  type BoxSlot,
  type BoxState,
  type Side,
  type SlotState,
} from './boxModel';
export { SEGMENT_MAX, isNamed, optionText, sizedSections, splitOptions } from './layout';
export { previewStyle, previewText } from './preview';
export { cssLengthPx } from './units';
export { ASSET_ELEMENT_TYPE, craftGlobal, openAssetModal, type AssetModalOptions, type PickedElement } from './craftModal';
export { DISPLAY_ICON_NAMES, ICONS, type IconDef, type IconName, type IconShape, isIconName } from './icons';
export { default as Icon } from './Icon.vue';
export { default as StylePicker } from './StylePicker.vue';
export { default as AssetPicker } from './AssetPicker.vue';
export { default as BoxModel } from './BoxModel.vue';
export { default as CornerRadius } from './CornerRadius.vue';
export { default as VisibilityChips } from './VisibilityChips.vue';
export {
  CORNERS,
  cornerGroups,
  cornerState,
  cornersUniform,
  joinCornerEdits,
  splitCornerEdits,
  type Corner,
  type CornerGroups,
  type CornerSlot,
  type CornerState,
} from './corners';
export { default as PropertyLabel } from './PropertyLabel.vue';
export { ROW_CONTEXT, type RowContext, type RowEntry, type RowStatus } from './rowContext';
export { default as CommitInput } from './CommitInput.vue';
export { default as CustomValueInput } from './CustomValueInput.vue';
export { AlignButtons, ColorDots, FocalGrid, PillsWidget, SegmentedWidget, SelectWidget, SizedWidget, StrokeWidget, TextSizeList, ToggleWidget };

/** The component of every widget kind. */
const WIDGETS: Readonly<Record<WidgetKind, Component>> = {
  colorDots: ColorDots,
  alignButtons: AlignButtons,
  textSizeList: TextSizeList,
  focalGrid: FocalGrid,
  toggle: ToggleWidget,
  sized: SizedWidget,
  segmented: SegmentedWidget,
  pills: PillsWidget,
  boxModel: SegmentedWidget,
  select: SelectWidget,
  visibility: SegmentedWidget,
  stroke: StrokeWidget,
};

/**
 * @pre none.
 * @post Returns the widget component of kind; the labelled select for a kind the set does not know.
 */
export function widgetFor(kind: WidgetKind | string): Component {
  return Object.hasOwn(WIDGETS, kind) ? WIDGETS[kind as WidgetKind] : SelectWidget;
}
