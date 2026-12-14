/**
 * Shapes of the exported control registry (`schemas/controls.json`, P1-CONTRACTS §2)
 * and of the style data stored on a node (P1-CONTRACTS §3).
 */

/** Editor widget that renders a group (§1). */
export type Widget =
  | 'colorDots'
  | 'alignButtons'
  | 'textSizeList'
  | 'focalGrid'
  | 'toggle'
  | 'sized'
  | 'segmented'
  | 'pills'
  | 'boxModel'
  | 'visibility';

/** One entry of `registry.breakpoints`; `base` has the empty prefix. */
export interface Breakpoint {
  readonly key: string;
  readonly prefix: string;
  readonly label: string;
}

/** One entry of `registry.states`, e.g. `{key: 'hover', prefix: 'hover:'}`. */
export interface State {
  readonly key: string;
  readonly prefix: string;
  readonly label: string;
}

/** One entry of `registry.sections`. */
export interface Section {
  readonly id: string;
  readonly label: string;
  readonly icon: string;
}

/** One expanded value of a group: the value key and the class string it compiles to. */
export interface ValueDef {
  readonly value: string;
  readonly class: string;
  readonly label?: string;
}

/**
 * Box-model placement of a group: a padding or margin side, axis or all sides, or a radius corner
 * (`tl`, `tr`, `br`, `bl`) or all corners.
 */
export type BoxModelSlot =
  | { readonly domain: 'padding' | 'margin' | 'border' | 'inset'; readonly slot: 'top' | 'right' | 'bottom' | 'left' | 'x' | 'y' | 'all' }
  | { readonly domain: 'radius'; readonly slot: 'all' | 'tl' | 'tr' | 'br' | 'bl' };

/**
 * The kinds of exact value that are a number with a unit (docs/figma/I3B-EXACT-VALUES.md): `percent` is an opacity
 * and `ms` a duration (review A7).
 */
export type NumberKind = 'length' | 'ratio' | 'em' | 'cqw' | 'percent' | 'ms' | 's' | 'offset' | 'place';

/**
 * The kinds of exact value a group may take besides its values: a number kind, `gradient`, a CSS gradient image (a
 * Figma gradient fill translated exactly, docs/figma/CONTRACTS.md §4), `shadow`, a CSS box shadow (a Figma drop or
 * inner shadow translated exactly), or `stroke`, a Figma stroke drawn inside the box, one width per side and one
 * colour (P14).
 */
export type CustomKind = NumberKind | 'gradient' | 'shadow' | 'stroke';

/**
 * A group's exact values: their kind (`length` `547px`, `ratio` `1.1`, `em` `-0.02em`, `percent` `72.2%`, `ms`
 * `400ms`, `gradient` `linear-gradient(90deg,var(--fl-c-navy)_0%,transparent_100%)`) and the class template, in which
 * `{v}` stands for the canonical value (`w-[{v}]`).
 */
export interface CustomDef {
  readonly kind: CustomKind;
  readonly class: string;
}

/** `{group: [value keys]}`; a `null` entry means "group unset". Every listed group must match. */
export type VisibleWhenMatch = Readonly<Record<string, ReadonlyArray<string | null>>>;

/** Editor-only visibility condition (§1.4). The compiler ignores it. */
export type VisibleWhenCondition =
  | { readonly self: VisibleWhenMatch }
  | { readonly parent: VisibleWhenMatch }
  | { readonly any: ReadonlyArray<VisibleWhenCondition> }
  | { readonly all: ReadonlyArray<VisibleWhenCondition> };

export type VisibleWhen = VisibleWhenCondition | null;

/** One control group as exported in `registry.groups`. */
export interface GroupDef {
  readonly label: string;
  readonly section: string;
  readonly widget: Widget;
  readonly responsive: boolean;
  /** A range group (P8): its value per breakpoint compiles to one token per run of breakpoints, under its range. */
  readonly ranges: boolean;
  readonly states: ReadonlyArray<string>;
  readonly appearance: boolean;
  /** Offered on every node, whatever its profile or controls list (P8). */
  readonly universal: boolean;
  readonly boxModel: BoxModelSlot | null;
  readonly match: string | null;
  readonly visibleWhen: VisibleWhen;
  readonly aliases: Readonly<Record<string, string>>;
  /** The CSS properties a value of the group animates under a state ([] for at once); null when it takes no changing state. */
  readonly animates?: ReadonlyArray<string> | null;
  /** The states it animates in, every state when null. */
  readonly animatesIn?: ReadonlyArray<string> | null;
  /** The exact values the group takes besides its values; null or absent when it takes none. */
  readonly custom?: CustomDef | null;
  readonly values: ReadonlyArray<ValueDef>;
}

/** Fixed classes: the ones emitted for a node's background image slots, the named group a component's
 *  root takes when a node uses the component hover (P9), the one an item takes when a node inside uses the
 *  item hover (P10), the one a button or link takes when a node of its style uses the style hover (P13), the one
 *  a form field takes when a part inside uses a field state, and the size container the root takes when a node
 *  sizes by the component's width (J4b). */
export interface SystemClasses {
  readonly bgImage: string;
  readonly bgHoverImage: string;
  readonly componentGroup: string;
  readonly itemGroup: string;
  readonly styleGroup: string;
  readonly fieldGroup: string;
  readonly sizeContainer: string;
}

/** The whole exported registry (`Registry::toArray()`). */
export interface Registry {
  readonly version: number;
  readonly hash: string;
  readonly breakpoints: ReadonlyArray<Breakpoint>;
  readonly states: ReadonlyArray<State>;
  readonly sections: ReadonlyArray<Section>;
  readonly profiles: Readonly<Record<string, ReadonlyArray<string>>>;
  readonly order: ReadonlyArray<string>;
  readonly groups: Readonly<Record<string, GroupDef>>;
  readonly system: SystemClasses;
}

/**
 * A group's value inside `node.style`: a value key (base only) or a map keyed by
 * `base`, a breakpoint key, a state key or `<bp>:<state>`.
 */
export type StyleValue = string | Record<string, string>;

/** A group's value as accepted before normalization: `null` and `''` mean "unset" and are dropped. */
export type StyleValueInput = StyleValue | null | Readonly<Record<string, string | null>>;

/** The style-bearing part of a node (§3). */
export interface StyleNode {
  style?: Record<string, StyleValue>;
  extra?: string;
  ref?: string | null;
  /** The style presets the node takes while its item or component is hovered, by state key (P10). */
  stateRefs?: Readonly<Record<string, string>>;
  bg?: { image?: string | null; hover?: string | null };
}

/** Resolves a preset uid to its node, or `null` when the uid is unknown. */
export type RefResolver = (uid: string) => StyleNode | null;
