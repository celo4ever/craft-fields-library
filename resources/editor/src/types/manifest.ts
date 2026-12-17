import type { StyleValue } from '../core/types';
/**
 * The normalized component manifest as `GET api/components/<c>` returns it (FI §1.4, P2-CONTRACTS §1),
 * plus the P4 additions: per-variant `editor.variants` (MAN1), prop labels (MAN2) and preview-state labels
 * (MAN3).
 */

/** Manifest categories (P2 §1); the index groups components by it (§0.2.17). */
export type ComponentCategory = 'modules' | 'sections' | 'globals' | 'styles';

/** Prop types (P2 §1.2). */
export type PropType =
  | 'text'
  | 'richText'
  | 'link'
  | 'links'
  | 'asset'
  | 'assets'
  | 'entries'
  | 'blocks'
  | 'contentBackground'
  | 'color'
  | 'custom'
  | 'form'
  | 'address'
  | 'date'
  | 'animation'
  | 'embed';

/** One prop: the content contract used by the renderer and the preview. */
export interface PropDef {
  readonly type: PropType;
  readonly label: string | null;
  readonly source: string | null;
  readonly placeholder: unknown;
  readonly sample: string | null;
  readonly resolver: string | null;
  readonly fragment: string | null;
  /** The nodes that draw a top-level prop: on the site it is not read while none of them shows (null: read always). */
  readonly node: readonly string[] | null;
}

/**
 * A toggle: a behaviour of the nodes it belongs to (`node`, by default the variant roots), offered only while
 * one of them is selected (P8). `section` defaults to `default`.
 */
export interface ToggleDef {
  readonly label: string;
  readonly default: boolean;
  readonly section: string;
  readonly node: ReadonlyArray<string>;
}

/** One choice of an option. */
export interface OptionValue {
  readonly value: string;
  readonly label: string;
}

/**
 * An option: a closed list of values, rendered in `section` while one of its `node`s is selected (P8); with
 * `custom: 'svg'` it also takes an icon drawing of its own (a style's icon from Figma, kept in the preset).
 */
export interface OptionDef {
  readonly label: string;
  readonly values: ReadonlyArray<OptionValue>;
  readonly default: string;
  readonly section: string;
  readonly node: ReadonlyArray<string>;
  readonly custom?: 'svg';
  /** Offered only while another option holds one of the listed values, or a toggle is as listed (2026-11-28). */
  readonly visibleWhen?: OptionCondition;
}

/** An option's condition: another option's values, or a toggle's state. */
export type OptionCondition = { readonly option: Readonly<Record<string, ReadonlyArray<string>>> } | { readonly toggle: Readonly<Record<string, ReadonlyArray<boolean>>> };

/** A top-level preset reference (testimonials `card` → testimonials-card), offered while one of its `node`s is selected (P8). */
export interface RefDef {
  readonly label: string;
  readonly component: string;
  readonly overridableBy: string | null;
  readonly node: ReadonlyArray<string>;
}

/**
 * A preview-only slot: an asset (`asset`, picked in Craft's asset modal) or the form a form prop previews (`form`, a
 * form handle). `kind` is absent in a manifest exported before it, where every sample is an asset.
 */
export interface SampleDef {
  readonly label: string;
  readonly kind?: 'asset' | 'form';
}

/** `editor.repeat`: which list prop the preview repeats, and its bounds. */
export interface RepeatDef {
  readonly prop: string;
  readonly default: number;
  readonly min: number;
  readonly max: number;
}

/** One preview-state entry in any of the accepted list forms (MAN3 adds `label`). */
export type PreviewStateEntry =
  | string
  | { readonly key?: string; readonly name?: string; readonly label?: string | null; readonly reveals?: ReadonlyArray<string>; readonly states?: ReadonlyArray<string> };

/**
 * `editor.previewStates`: a list of names (P2), a list of `{key|name, label}`, or a map
 * `name → {label}` (MAN3 "keeps its keys; add a label to each"). Read it through `previewStatesOf()`.
 */
export type PreviewStatesInput =
  | ReadonlyArray<PreviewStateEntry>
  | Readonly<Record<string, { readonly label?: string | null } | string | null>>;

/** `editor.variants.<variant>` (MAN1), merged over the component-level values. */
export interface VariantEditor {
  readonly repeat?: RepeatDef | null;
  readonly placeholders?: Readonly<Record<string, unknown>>;
  readonly previewStates?: PreviewStatesInput;
  readonly serverNodes?: ReadonlyArray<string>;
}

/**
 * The manifest `editor` block. `serverNodes` lists the nodes whose markup depends on their own classes
 * (PV5), so a style change on them takes the server render path. `tabs` says the component is a tabs
 * component, whose nodes may use the active look (J6).
 */
export interface EditorMeta {
  readonly previewStates: PreviewStatesInput;
  readonly repeat: RepeatDef | null;
  readonly placeholders?: Readonly<Record<string, unknown>>;
  readonly variants?: Readonly<Record<string, VariantEditor>> | ReadonlyArray<never>;
  readonly serverNodes?: ReadonlyArray<string>;
  readonly tabs?: boolean;
  /** The nodes its runtime marks active without being tabs (a pricing block's switch buttons), which may take the state `active`. */
  readonly active?: ReadonlyArray<string>;
  /** Runtime state => the nodes that may take it (core/runtimeStates.ts); an empty map may arrive as []. */
  readonly states?: Readonly<Record<string, ReadonlyArray<string>>> | ReadonlyArray<never>;
}

/** Editor tree filtering of a node (nav). */
export type NodeViewport = 'mobile' | 'desktop';

/** A normalized manifest node; every key is always present (FI §1.4). */
export interface ManifestNode {
  readonly id: string;
  readonly label: string;
  readonly tag: string;
  readonly profile: string;
  readonly controls: ReadonlyArray<string> | null;
  /** A new preset starts with the node hidden (P8). */
  readonly hidden: boolean;
  /**
   * The style values and extra tokens a new preset starts with on the node: the look its template would
   * otherwise draw itself (plugin schema 2.6.0). Absent in a manifest exported before it. `focusRing` names the focus
   * ring the manifest declares for a node a visitor can focus, whose values `style` holds: the Brand's ring outside or
   * inside its box, or the two-tone media ring of a control over a photo, a video or a scene (1.12.0).
   */
  readonly initial?: {
    readonly style: Readonly<Record<string, StyleValue>>;
    readonly extra: string | null;
    readonly focusRing?: 'outside' | 'inside' | 'media' | 'media-inside';
  } | null;
  readonly background: boolean;
  /** The node hovers as one, a list's item or a card (P10): the nodes inside it may use the item hover. */
  readonly item: boolean;
  /** The node is a form field: the parts inside it may use the field states. Absent in a manifest exported before it. */
  readonly field?: boolean;
  /**
   * The node's template or runtime puts it in the tab order by a tabindex (a tab panel, a scroll area): it takes the
   * focus look and the ring's groups. Absent in a manifest exported before it.
   */
  readonly focusable?: boolean;
  /**
   * The node draws a picture under what it holds whatever its settings (a hero carousel's slides), so it carries
   * `data-fl-media`, which Focus over an image answers. Absent in a manifest exported before it.
   */
  readonly media?: boolean;
  readonly styleRef: ReadonlyArray<string> | null;
  readonly defaultStyle: boolean;
  readonly sample: string | null;
  readonly viewport: NodeViewport | null;
  /**
   * The layout its template always draws it with, a containerDisplay value (P13: the button fragment's inline flex
   * row), read as its own containerDisplay while its settings leave it unset. Absent in a manifest exported before it.
   */
  readonly display?: string | null;
  readonly fragment: string | null;
  readonly allowedGroups: ReadonlyArray<string>;
  readonly children: ReadonlyArray<ManifestNode>;
}

/** A variant: its label and node tree. */
export interface VariantDef {
  readonly label: string;
  readonly nodes: ReadonlyArray<ManifestNode>;
  /** Drawn on a layer above the page, out of its flow (a popup), and listed apart from its component. */
  readonly layer?: boolean;
  /** A layer variant's skeleton and Craft icon in the listing, null when it declares none. */
  readonly icon?: string | null;
  readonly cpIcon?: string | null;
}

/** The manifest `craft` binding. */
export interface CraftBinding {
  readonly entryType: string | null;
  readonly engine: 'modules' | 'sections' | null;
  readonly presetField: string | null;
  readonly global: string | null;
}

/** The full normalized manifest of one component. */
export interface Manifest {
  readonly handle: string;
  readonly name: string;
  readonly category: ComponentCategory | string;
  readonly icon: string;
  /** The Craft icon the CP's sidebar lists it with, null when it declares none (its category's). */
  readonly cpIcon?: string | null;
  readonly settingsVersion: number;
  readonly craft: CraftBinding;
  readonly props: Readonly<Record<string, PropDef>>;
  readonly toggles: Readonly<Record<string, ToggleDef>>;
  readonly options: Readonly<Record<string, OptionDef>>;
  readonly refs: Readonly<Record<string, RefDef>>;
  readonly samples: Readonly<Record<string, SampleDef>>;
  readonly variants: Readonly<Record<string, VariantDef>>;
  readonly editor: EditorMeta;
  /** The main heading, whose tag a page block may choose through its Title tag field (P12); null for none. */
  readonly heading?: string | null;
}

/** A manifest node flattened in pre-order, with its tree position. */
export interface FlatNode extends Omit<ManifestNode, 'children'> {
  readonly parent: string | null;
  readonly depth: number;
  readonly childIds: ReadonlyArray<string>;
  readonly childTags: ReadonlyArray<string>;
}

/**
 * A preview state of the variant: it is on while the selected node is one of `reveals` or inside one (P7),
 * so a dropdown or a mobile menu opens when something in it is selected, or while one of `states` is the edit
 * state (a form's errors while its error look is edited).
 */
export interface PreviewState {
  readonly key: string;
  readonly label: string;
  readonly reveals: ReadonlyArray<string>;
  /** Absent in a manifest exported before it. */
  readonly states?: ReadonlyArray<string>;
}

/** The editor values of one variant after the MAN1 merge. */
export interface VariantEditorView {
  readonly repeat: RepeatDef | null;
  readonly placeholders: Readonly<Record<string, unknown>>;
  readonly previewStates: ReadonlyArray<PreviewState>;
  readonly serverNodes: ReadonlyArray<string>;
}
