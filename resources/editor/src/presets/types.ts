/**
 * The listing pages (P4-CONTRACTS §7.1–7.4), the presets and the Figma imports: the boot payload
 * PresetsCpController inlines as `data-boot` (`PresetsCpController::boot()`), and the review rows of
 * `GET api/reviews`.
 */
import type { Review } from '../types/api';
import type { OptionDef, ToggleDef } from '../types/manifest';
import type { Preset } from '../types/preset';
import type { LineBoot, LineView, Station } from '../line/types';

/** A variant as the listing knows it: name, label, root node count and whether it renders one element. */
export interface ListingVariant {
  readonly name: string;
  readonly label: string;
  readonly nodes: number;
  /**
   * The variant renders one element (`ComponentDefinition::rendersElement()`: one root, it and every node under it
   * phrasing, a button or a link style with its icon, P13). Absent in a listing served before it.
   */
  readonly element?: boolean;
  /** The variant is drawn on a layer above the page (a popup), listed apart from its component. Absent in older boots. */
  readonly layer?: boolean;
}

/** One component on the index. */
export interface ListingComponent {
  readonly handle: string;
  readonly name: string;
  readonly category: string;
  readonly icon: string;
  readonly variants: ReadonlyArray<ListingVariant>;
  readonly presetCount: number;
  readonly openReviews: number;
  /** The key of the Figma file the component was imported from, or null for a library component. */
  readonly import: string | null;
  /** How the site customises the component in code (`Customisations::summary()`), or null where it does not. */
  readonly customisation?: Customisation | null;
  /** The block the listing shows it in (`PresetsCpController::boot()`); absent from older boots: groupOf(). */
  readonly group?: ComponentGroup;
  /** The Figma file it came from, an import's or a detached import's; null or absent for any other. */
  readonly origin?: ComponentOrigin | null;
  /** The preset its index card previews: its default, else its first; null without presets, absent from older boots. */
  readonly preview?: { readonly uid: string; readonly variant: string } | null;
  /** Its layer variants, listed apart from it (`PresetsCpController::boot()`); absent from older boots. */
  readonly layers?: ReadonlyArray<ListingLayer>;
  /** On the entry the listing makes for one of a component's layers (listedEntries()), that layer variant. */
  readonly variant?: string;
}

/** Where a preset is used: the titles of the pages and global sets whose content renders it, and the names of the presets that reference it. */
export interface PresetUsage {
  readonly places: ReadonlyArray<string>;
  readonly presets: ReadonlyArray<string>;
}

/** A layer variant of a component (a popup), listed apart with its own skeleton, count and preview. */
export interface ListingLayer {
  readonly name: string;
  readonly label: string;
  /** Its grid, the component's with ?variant= (the sidebar's link). */
  readonly url?: string;
  readonly icon: string;
  readonly presetCount: number;
  readonly preview: { readonly uid: string; readonly variant: string } | null;
}

/** The blocks of the listing: the library's categories, the components the site made in code, what came from Figma. */
export type ComponentGroup = 'library' | 'custom' | 'imported';

/** The Figma file a component came from (`ImportCatalog::originOf()`): detached once figma/detach made it the site's. */
export interface ComponentOrigin {
  readonly fileKey: string;
  readonly fileName: string;
  readonly detached: boolean;
}

/** The Figma file figma/styles made a style preset from (the site's map.json, `Mapping::presetFiles()`). */
export interface StyleOrigin {
  readonly fileKey: string;
  readonly fileName: string;
}

/** A preset uid's style origin; PHP sends an empty map as `[]`. */
export type StyleOrigins = Readonly<Record<string, StyleOrigin>> | ReadonlyArray<never>;

/** A customisation's mark: a component of the site's own, a detached import, a fork, or a variant's template the site replaces. */
export type CustomisationMark = 'own' | 'detached' | 'fork' | 'ejected' | 'wrapped' | 'override';

/** How the site customises a component (docs/specs/P2-CONTRACTS.md §1.6). */
export interface Customisation {
  readonly marks: ReadonlyArray<CustomisationMark>;
  /** The variants each template mark covers. */
  readonly variants: Readonly<Partial<Record<CustomisationMark, ReadonlyArray<string>>>>;
  /** Whether an original the site copied changed since (`components/check` says what). */
  readonly originalChanged: boolean;
}

/** A component of a Figma import: its handle, its Figma node (`251:917`) and its manifest category. */
export interface ListingImportComponent {
  readonly handle: string;
  readonly nodeId: string;
  readonly category: string;
}

/**
 * The components imported from one Figma file (`figma\build\ImportCatalog`): the file's name and the newest
 * Figma change of its components (ISO 8601, null when no lock dates it), with their open reviews at boot.
 */
export interface ListingImport {
  readonly fileKey: string;
  readonly name: string;
  readonly lastModified: string | null;
  readonly components: ReadonlyArray<ListingImportComponent>;
  readonly openReviews: number;
}

/**
 * Where an imported component's grid says it came from: its Figma file's name and page, and its Figma node; and,
 * when the import line holds it, its station, its problems to fix and its review page.
 */
export interface ImportSource {
  readonly name: string;
  readonly url: string;
  readonly nodeUrl: string;
  readonly line?: { readonly station: Station; readonly openProblems: number; readonly review: string } | null;
}

/** The subnav section a listing page belongs to. */
export type ListingSection = 'presets' | 'imports';

/**
 * Which listing page: the presets index, a component's grid, the imports index, one Figma file's items, or an
 * item's review page on the import line.
 */
export type ListingPage = 'index' | 'component' | 'imports' | 'import' | 'review';

/** A manifest category, in listing order. */
export interface ListingCategory {
  readonly key: string;
  readonly label: string;
}

/** The part of the manifest the grid needs. */
export interface ListingManifest {
  readonly handle: string;
  readonly name: string;
  readonly category: string;
  readonly variants: ReadonlyArray<ListingVariant>;
  readonly toggles: Readonly<Record<string, ToggleDef>>;
  readonly options: Readonly<Record<string, OptionDef>>;
}

/** The URLs the listing pages use: API, preview, plugin, presets index and imports index bases. */
export interface ListingUrls {
  readonly api: string;
  readonly preview: string;
  readonly cp: string;
  readonly presets: string;
  readonly imports: string;
}

/** A review as `GET api/reviews` returns it: the row plus the preset it belongs to. */
export interface ReviewRow extends Review {
  readonly userName?: string | null;
  readonly component?: string;
  readonly handle?: string;
  readonly presetName?: string;
}

/** The listing page's boot payload. */
export interface ListingBoot {
  readonly version: number;
  readonly page: ListingPage;
  readonly component: string | null;
  readonly canEdit: boolean;
  /** Whether the CP user is an admin, for the admin's actions a page offers (removing a Figma file from Imports). */
  readonly admin?: boolean;
  /** Whether the index offers New component (Structure mode: an admin, devMode, admin changes allowed). */
  readonly structure?: boolean;
  readonly urls: ListingUrls;
  readonly csrfTokenName: string;
  readonly csrfToken: string;
  readonly categories: ReadonlyArray<ListingCategory>;
  readonly components: ReadonlyArray<ListingComponent>;
  readonly manifest: ListingManifest | null;
  /** On a component's grid, the layer variant it lists (?variant=), or null for the component's own presets. */
  readonly variant?: string | null;
  /** On a component's grid, where each of its presets is used (`Usage::places()`): uid => its places and presets. */
  readonly usage?: Readonly<Record<string, PresetUsage>>;
  readonly presets: ReadonlyArray<Preset>;
  readonly reviews: ReadonlyArray<ReviewRow>;
  readonly section: ListingSection;
  /** The Figma file of the import page, or of the component page's import; null elsewhere. */
  readonly import: string | null;
  /** Every import, by name. */
  readonly imports: ReadonlyArray<ListingImport>;
  /** The import line's board by Figma file on the Imports pages; null or absent elsewhere. */
  readonly line?: LineBoot | null;
  /** The review page's item; null or absent elsewhere. */
  readonly review?: LineView | null;
  /** The Figma file the Brand's foundations are of (null: the Brand has none); absent from older boots. */
  readonly brandFigma?: { readonly fileKey: string; readonly fileName: string } | null;
  /** On a component's grid, the Figma file of each of its presets figma/styles made; absent from older boots. */
  readonly styleOrigins?: StyleOrigins;
  /** On a Figma file's Imports page, the style presets figma/styles made from it; absent from older boots. */
  readonly styles?: ReadonlyArray<Preset>;
}

/** One component card of a listing page: the component, its grid URL and, for an import, its Figma node URL. */
export interface GroupCard {
  /** Unique in its group: the component's handle, '<handle>/<variant>' for a layer's entry. */
  readonly key: string;
  readonly item: ListingComponent;
  readonly href: string;
  readonly figmaNode?: string | null;
  /** The preview frame of the preset the card shows (the site's own components), else null for its skeleton. */
  readonly thumb?: { readonly src: string; readonly mode: 'page' | 'element' } | null;
}

/** A manifest category's cards, in listing order. */
export interface CardGroup {
  readonly key: string;
  readonly label: string;
  readonly cards: ReadonlyArray<GroupCard>;
}

/** Review filter of the grid. */
export type ReviewFilter = 'all' | 'open' | 'resolved' | 'none';

/** The actions a preset card offers; the grid handles them. */
export type CardAction = 'details' | 'duplicate' | 'new-from' | 'default' | 'review' | 'export' | 'delete';
