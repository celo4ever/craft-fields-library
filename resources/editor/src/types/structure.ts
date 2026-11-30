/**
 * The structure document (`structure.json`, docs/specs/STRUCTURE-MODE.md §4.1) and what the editor page's boot gives
 * Structure mode (`StructureBoot::of()`). The server validates every draft again on preview and apply.
 */

/** The palette's kinds (`StructureDocument::KINDS`). */
export type StructureKind = 'box' | 'title' | 'text' | 'longText' | 'richText' | 'inlineText' | 'image' | 'button' | 'list';

/** An element: a box holds children, a list holds its item (a box), the others are content. */
export interface StructureElement {
  readonly id: string;
  readonly kind: StructureKind;
  readonly tag?: string;
  readonly label: string;
  readonly children?: ReadonlyArray<StructureElement>;
  readonly preview?: number;
  readonly item?: StructureElement;
}

/** A list Structure mode removed, whose field its migration deletes while empty. */
export interface RetiredList {
  readonly prop: string;
}

/** The document, in the server's canonical form. */
export interface StructureDocument {
  readonly schema: string;
  readonly handle: string;
  readonly name: string;
  readonly engine: 'modules' | 'sections';
  readonly root: StructureElement;
  readonly retired: ReadonlyArray<RetiredList>;
}

/** The limits the server holds a document to. */
export interface StructureLimits {
  readonly elements: number;
  readonly depth: number;
  readonly label: number;
  readonly previewMin: number;
  readonly previewMax: number;
  /** The label rule's source, built here with the u flag. */
  readonly labelPattern: string;
  /** A component handle's and an element id's most characters, so every Craft handle they become fits. */
  readonly handle: number;
  readonly id: number;
}

/** A palette entry: its name and the tags it takes, its default first (none for an image, a button or a list). */
export interface PaletteKind {
  readonly label: string;
  readonly tags: ReadonlyArray<string>;
}

/** The rules the editor uses to build a valid draft. */
export interface StructureRules {
  readonly palette: Readonly<Record<StructureKind, PaletteKind>>;
  /** Craft's reserved field handles, lowercase. */
  readonly reserved: ReadonlyArray<string>;
  /** The importer's renames of a reserved id (`Modeler::RENAMES`). */
  readonly renames: Readonly<Record<string, string>>;
  readonly limits: StructureLimits;
}

/** The editor page boot's `structure`: the applied document, its hash and the rules. */
export interface StructureBoot extends StructureRules {
  readonly document: StructureDocument;
  readonly hash: string;
  /** The CP's Utilities → Migrations, where the person applies the migration Apply writes. */
  readonly migrationsUrl: string;
}

/** A place whose content a structure change would lose (`Usage::contentHolders()`): a page, a draft or a global set. */
export interface ContentPlace {
  readonly elementId: number;
  readonly kind: 'entry' | 'draft' | 'global';
  readonly title: string;
  readonly cpUrl: string | null;
}

/** `POST api/structure/<component>/apply` data. */
export interface StructureApplied {
  readonly files: ReadonlyArray<string>;
  readonly migration: string | null;
  readonly presets: ReadonlyArray<string>;
  readonly retired: ReadonlyArray<RetiredList>;
  readonly apply: boolean;
  /** The package's earlier migration files the new one replaced. */
  readonly removed: ReadonlyArray<string>;
}

/** `POST api/structure/create` data. */
export interface StructureCreated {
  readonly handle: string;
  readonly files: ReadonlyArray<string>;
  readonly migration: string | null;
  readonly preset: string;
  readonly apply: boolean;
}
