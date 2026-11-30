/**
 * The control registry as the editor receives it: `schemas/controls.json` / `GET api/controls`
 * (P1-CONTRACTS §2) plus the editor-only `display` metadata (P4-CONTRACTS §3.1), which is excluded from
 * the registry hash.
 */
import type { NumberKind, Registry } from '../core/types';
import type { BgSlot } from './settings';

export type {
  BoxModelSlot,
  Breakpoint,
  CustomDef,
  CustomKind,
  GroupDef,
  NumberKind,
  RefResolver,
  Registry,
  Section,
  State,
  StyleNode,
  StyleValue,
  StyleValueInput,
  SystemClasses,
  ValueDef,
  VisibleWhen,
  VisibleWhenCondition,
  VisibleWhenMatch,
  Widget,
} from '../core/types';

/** Widget kinds of `display.groups.<g>.widget`: the registry widgets plus `select`. */
export type DisplayWidget =
  | 'colorDots'
  | 'alignButtons'
  | 'textSizeList'
  | 'focalGrid'
  | 'toggle'
  | 'sized'
  | 'segmented'
  | 'pills'
  | 'boxModel'
  | 'select'
  | 'visibility'
  | 'stroke';

/** `display.breakpoints.<key>` (REG4): the CSS min-width and the preview frame width, in px. */
export interface DisplayBreakpoint {
  readonly minWidth: number;
  readonly previewWidth: number;
}

/**
 * Where an expanded registry value came from (REG3); `design` is a token the Brand names, a colour of its Figma
 * foundations, which the colour widgets offer first.
 */
export type Provenance = 'token' | 'section' | 'scale' | 'literal' | 'design';

/**
 * `display.values.<group>.<valueKey>`. `swatch` is a CSS colour or a `var(--fl-…)` resolved through
 * the bootstrap `brand.vars`; `icon` names an icon of the editor icon set; `px` is for spacing, size and
 * border values.
 */
export interface DisplayValue {
  readonly label?: string;
  readonly icon?: string;
  readonly swatch?: string;
  readonly px?: number;
  readonly provenance?: Provenance;
  /** The brand property the value reads (spacing, size, radius, text). */
  readonly var?: string;
  /** A camelCase CSS map previewing the value (buttonVariant, fontWeight, textSize, borderRadius). */
  readonly preview?: Readonly<Record<string, string>>;
  /** The name of the text style a Brand size, line height or letter spacing is a value of, which lists it. */
  readonly group?: string;
  /** The breakpoint key of that value (`base`, `lg`). */
  readonly breakpoint?: string;
}

/**
 * `display.groups.<group>.custom` (I3b): how the exact-value input offers the group's custom kind. The input shows
 * `unit` and appends it to the number (`''` for a ratio); `step` moves its arrows; `min` and `max`, when present, are
 * the lowest and highest numbers (an `em` value may be negative, an opacity stops at 100). A gradient, a shadow and a
 * stroke have no number to type: `{kind: 'gradient'}`, `{kind: 'shadow'}` or `{kind: 'stroke'}` alone; the colour or
 * pills widget shows a gradient or a shadow as a swatch, and the stroke widget edits a stroke.
 */
export type DisplayCustom =
  | {
      readonly kind: NumberKind;
      readonly unit: string;
      readonly step: number;
      readonly min?: number;
      readonly max?: number;
    }
  | { readonly kind: 'gradient' }
  | { readonly kind: 'shadow' }
  | { readonly kind: 'stroke' };

/** `display.groups.<group>`. */
export interface DisplayGroup {
  readonly widget: DisplayWidget;
  readonly label: string;
  readonly help?: string;
  /** objectPosition only: the focal grid layout, value keys by row (null = empty cell). */
  readonly grid?: ReadonlyArray<ReadonlyArray<string | null>>;
  /**
   * Clearing the group at a breakpoint also clears there every group whose visibleWhen tests it on the
   * node itself (containerDisplay, E41/Q12).
   */
  readonly clearsDependents?: boolean;
  /** The group shows only on a node that has a background image (the image's own settings). */
  readonly requiresBg?: boolean;
  /** The group takes exact values: the input its widget adds. */
  readonly custom?: DisplayCustom;
  /** The value the plugin draws while a preset sets none (a form theme's Brand colour), shown as showing through. */
  readonly fallback?: string;
  /** The values a long list keeps as buttons, the rest in its select. */
  readonly buttons?: ReadonlyArray<string>;
  /** The HTML tags a universal group styles: the panel offers its row only on them, or where it holds a value. */
  readonly tags?: ReadonlyArray<string>;
  /** A developer's property: the panel folds its row under its section's «More». */
  readonly advanced?: boolean;
  /** Whose cross axis the alignment follows, the element's or its parent's: its icons turn where it runs top to bottom. */
  readonly crossAxis?: 'self' | 'parent';
}

/** `display.sectionOverrides[]` (§0.2.13): on nodes of `profile`, `group` renders in `section`. */
export interface SectionOverride {
  readonly profile: string;
  readonly group: string;
  readonly section: string;
}

/**
 * `display.bgSlots.<slot>` (E57): the panel section a node's background-image slot renders in, and the
 * tab it belongs to (null: Base; a state key: that state's tab).
 */
export interface DisplayBgSlot {
  readonly section: string;
  readonly state: string | null;
}

/** The registry `display` object (§3.1). */
export interface Display {
  readonly breakpoints: Readonly<Record<string, DisplayBreakpoint>>;
  readonly values: Readonly<Record<string, Readonly<Record<string, DisplayValue>>>>;
  readonly groups: Readonly<Record<string, DisplayGroup>>;
  readonly sectionOverrides: ReadonlyArray<SectionOverride>;
  readonly bgSlots: Readonly<Partial<Record<BgSlot, DisplayBgSlot>>>;
  /** State key → the section ids that show only in that state's tab (P7). */
  readonly stateSections: Readonly<Record<string, ReadonlyArray<string>>>;
  /** State key → the tab that edits it and its choice there (P9: Hover's "This element | The component");
   *  a state without an entry is a tab of its own. */
  readonly stateTriggers: Readonly<Record<string, StateTrigger>>;
  /** Section id → its rows' order by intent and the headings of its runs (display/sectionLayout.php). */
  readonly sectionLayout: Readonly<Record<string, SectionLayout>>;
}

/**
 * A section's order and runs: every group it holds but its advanced ones, in the order people look for them, and the
 * group that opens each run → the run's heading, which holds until the next one.
 */
export interface SectionLayout {
  readonly order: ReadonlyArray<string>;
  readonly subheadings: Readonly<Record<string, string>>;
}

/** Where a state is edited: its tab (a state key) and the label of its choice in that tab. */
export interface StateTrigger {
  readonly tab: string;
  readonly label: string;
}

/** The registry as delivered to the editor: `display` sits at its top level once S ships it. */
export interface EditorRegistry extends Registry {
  readonly display?: Display;
}
