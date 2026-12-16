/**
 * The v2 API: the P2 envelope `{ok, data, errors[], warnings[]}`, the client `Result<T>` (P4 §5.1), the
 * batch report, the P4 additions (bootstrap API1, usage API5, reviews §7.4, assets API3, brand API4,
 * preview JSON API7) and the error codes the editor reacts to.
 */
import type { Manifest } from './manifest';
import type { MirrorMarkup } from './protocol';
import type { Preset } from './preset';
import type { Display, EditorRegistry } from './registry';
import type { Settings } from './settings';
import type { StructureBoot, StructureDocument } from './structure';
import type { StyleOrigins } from '../presets/types';

/** An error or warning entry; `path` is dotted (`settings.nodes.<id>.style.<group>.<key>`), '' for the request. */
export interface ApiMessage {
  readonly path: string;
  readonly code: string;
  readonly message: string;
}

/** The raw response envelope. `data`, `errors` and `warnings` are omitted when empty. */
export interface Envelope<T = unknown> {
  readonly ok: boolean;
  readonly data?: T;
  readonly errors?: ReadonlyArray<ApiMessage>;
  readonly warnings?: ReadonlyArray<ApiMessage>;
}

/** A successful call. */
export interface ResultOk<T> {
  readonly ok: true;
  readonly data: T;
  readonly warnings: ReadonlyArray<ApiMessage>;
}

/** A failed call: HTTP status (0 for a network failure), errors, warnings and any data the server sent. */
export interface ResultErr<E = unknown> {
  readonly ok: false;
  readonly status: number;
  readonly errors: ReadonlyArray<ApiMessage>;
  readonly warnings: ReadonlyArray<ApiMessage>;
  readonly data?: E;
}

/** What every API client function resolves to; it never rejects on HTTP or network errors. */
export type Result<T, E = unknown> = ResultOk<T> | ResultErr<E>;

/** Error codes the client and the editor branch on. */
export const ErrorCode = {
  readOnly: 'read_only',
  forbidden: 'forbidden',
  notFound: 'not_found',
  versionConflict: 'version_conflict',
  inUse: 'in_use',
  handleTaken: 'handle_taken',
  network: 'network_error',
  invalidResponse: 'invalid_response',
} as const;

/** Actions of a batch report item. */
export type BatchAction =
  | 'add'
  | 'update'
  | 'unchanged'
  | 'skip'
  | 'conflict'
  | 'create'
  | 'valid'
  | 'invalid'
  | 'error';

/** One item of a batch report (`BatchReport::add()`). */
export interface BatchItem {
  readonly action: BatchAction | string;
  readonly path?: string;
  readonly component?: string;
  readonly handle?: string;
  readonly uid?: string | null;
  readonly reason?: string;
  readonly file?: string;
  readonly index?: number;
  readonly errors?: ReadonlyArray<ApiMessage>;
  readonly warnings?: ReadonlyArray<ApiMessage>;
}

/** `POST api/presets/import[?dryRun=1]` data (`BatchReport::toArray()`). */
export interface BatchReport {
  readonly operation: string;
  readonly dryRun: boolean;
  readonly ok: boolean;
  readonly counts: Readonly<Record<string, number>>;
  readonly items: ReadonlyArray<BatchItem>;
}

/** `POST api/presets/validate` body. */
export interface ValidateRequest {
  readonly component: string;
  readonly variant: string;
  readonly settings: Settings;
}

/** `POST api/presets/validate` data. */
export interface ValidateResult {
  readonly settings: Settings;
}

/**
 * A content user of a preset (API5): a PresetField value of an element, named by the element at the top of
 * its owner chain (title, cpEditUrl) and the field (handle, and its label in that layout). `via: 'default'`
 * marks a value that names no preset of the field's component, so the block renders the component's
 * default: it relies on the default preset rather than choosing it.
 */
export interface ContentUsage {
  /** Left out, with rootId, of a place the current user may not view. */
  readonly elementId?: number;
  readonly siteId: number;
  readonly title: string | null;
  readonly cpEditUrl: string | null;
  /** The current user may not view it: its title, edit link and element ids are left out. */
  readonly hidden?: boolean;
  readonly type: 'entry' | 'draft' | 'revision' | 'global';
  readonly field: string;
  readonly fieldName?: string;
  readonly rootId?: number;
  readonly via?: 'default';
}

/**
 * A preset that uses another (API5): through a node `ref` or a top-level `refs` entry, or, when the other
 * is its component's default, through a `defaultStyle` node with no style of its own (`default`).
 */
export interface PresetUsage {
  readonly uid: string;
  readonly component: string;
  readonly handle: string;
  readonly via: 'ref' | 'refs' | 'default';
}

/** A page template whose Sections or blocks name the preset (docs/specs/PAGE-TEMPLATES.md §4.1), at those paths. */
export interface TemplateUsage {
  readonly uid: string;
  readonly handle: string;
  readonly name: string;
  readonly paths: ReadonlyArray<string>;
}

/**
 * `GET api/presets/<uid>/usage` data, also the data of a 409 `in_use` refusal: of a delete, and of an
 * update that takes the default away from its component (then only the users that rely on the default).
 * The API sends `templates` with every usage; a template names its presets, never a default.
 */
export interface Usage {
  readonly content: ReadonlyArray<ContentUsage>;
  readonly presets: ReadonlyArray<PresetUsage>;
  readonly templates?: ReadonlyArray<TemplateUsage>;
}

/** Review statuses (§7.4). */
export type ReviewStatus = 'open' | 'resolved';

/** One review row (`fieldslibrary_preset_reviews`, §7.4). */
export interface Review {
  readonly id?: number;
  readonly uid?: string;
  readonly presetUid: string;
  readonly status: ReviewStatus;
  readonly note: string | null;
  readonly userId: number | null;
  readonly dateCreated: string | null;
  readonly dateUpdated: string | null;
}

/** `POST api/presets/<uid>/review` body. */
export interface ReviewUpdate {
  readonly status: ReviewStatus;
  readonly note?: string | null;
}

/** `GET api/assets/<uid>` data (API3). */
export interface AssetInfo {
  readonly uid: string;
  readonly url: string | null;
  readonly thumbUrl: string | null;
  readonly title: string;
  readonly kind: string;
  readonly width: number | null;
  readonly height: number | null;
}

/** `POST preview?format=json` body (API7, P3 §5.1). */
export interface PreviewRequest {
  readonly component: string;
  readonly variant?: string;
  readonly settings?: Settings;
  readonly repeat?: number | null;
  readonly states?: ReadonlyArray<string>;
  readonly presetUid?: string | null;
  /** The page drawn around the preset (EditorContext.value) and the slot edited in it; the render then answers the
   *  stage's markup and its mirrors'. */
  readonly context?: string;
  readonly slot?: string;
}

/** A page the preview draws around the edited preset (docs/specs/PAGE-TEMPLATES.md §4.4): `template:<uid>` or `entry:<id>`,
 *  the slot edited in it, and the template's name or the page's title (`EditorController::context()`). */
export interface EditorContext {
  readonly value: string;
  readonly kind: 'template' | 'entry';
  readonly id: string;
  readonly slot: string;
  readonly label: string;
}

/** A page a preset can be edited in (`GET api/presets/<uid>/contexts`, `PageContext::contexts()`): a template or a page,
 *  at its first slot on the preset. */
export interface PresetContext {
  readonly kind: 'template' | 'entry';
  readonly id: string;
  readonly slot: string;
  readonly label: string;
}

/** `POST api/structure/preview`: a Structure mode draft, with the edited preset's settings and the view's states. */
export interface StructurePreviewRequest {
  readonly component: string;
  readonly document: StructureDocument;
  readonly settings?: Settings;
  readonly repeat?: number | null;
  readonly states?: ReadonlyArray<string>;
}

/** `POST api/structure/create`: a new component of the site's own. */
export interface StructureCreateRequest {
  readonly handle: string;
  readonly name: string;
  readonly engine: 'modules' | 'sections';
}

/** A render note: a message string or an envelope-style entry. */
export type PreviewNote = string | ApiMessage;

/** `POST preview?format=json` data: the component markup only (no shell) and the render notes. */
export interface PreviewResult {
  readonly html: string;
  readonly notes: ReadonlyArray<PreviewNote>;
  /** In a page around the preset, the markup of its other blocks on the preset, drawn with the draft. */
  readonly mirrors?: ReadonlyArray<MirrorMarkup>;
}

/** The brand part of the bootstrap: `--fl-*` → CSS value, and the font data the frame loads. */
export interface BrandBoot {
  readonly vars: Readonly<Record<string, string>>;
  readonly fonts: unknown;
}

/** `GET/POST api/brand` data (§8). Its fields are the Brand page's (brand/types.ts); the client passes them through. */
export type BrandData = Readonly<Record<string, unknown>>;

/** The URLs the editor calls. `api` is the `fields-library/api` base, `preview` the preview route base. */
export interface BootUrls {
  readonly api: string;
  readonly preview: string;
  readonly cp: string;
  readonly assetsModal: string;
  /** The imports index (`fields-library/imports`); the editor page's boot only, not the API's. */
  readonly imports?: string;
}

/** `GET api/editor/bootstrap` data, also inlined as the editor page's `data-boot` JSON (API1). */
export interface Bootstrap {
  readonly registry: EditorRegistry;
  readonly display?: Display;
  readonly manifest: Manifest;
  readonly presets: ReadonlyArray<Preset>;
  readonly preset?: Preset;
  /** The presets of every component a styleRef or ref of this component points at, by component handle. */
  readonly refPresets?: Readonly<Record<string, ReadonlyArray<Preset>>>;
  /** The root node id of each variant of every component refPresets lists, by component handle then variant. */
  readonly refRoots?: Readonly<Record<string, Readonly<Record<string, string>>>>;
  /** The open or last review of `preset` (§7.4), when the bootstrap names a preset. */
  readonly review?: Review | null;
  readonly brand: BrandBoot;
  readonly canEdit: boolean;
  readonly urls: BootUrls;
  readonly csrfTokenName: string;
  readonly csrfToken: string;
  readonly version: string | number;
  /**
   * The Figma file key of every component imported from Figma, by handle, so the editor links each preset
   * into its component's section (`EditorController::pageBoot()`); the editor page's boot only, not the
   * API's, and a component it does not name is a library one.
   */
  readonly importedFrom?: Readonly<Record<string, string>>;
  /**
   * The Figma file of each style preset an import made, by uid (`EditorController::pageBoot()`), which the style picker
   * groups the styles by; the editor page's boot only.
   */
  readonly styleOrigins?: StyleOrigins;
  /**
   * The edited import's item on the import line (`EditorController::lineOf()`), which the panel's Review tab reads
   * and writes; null or missing for a library component, without the line, and in the API's bootstrap.
   */
  readonly line?: EditorLine | null;
  /** Why the edited preset waits for its Brand, the notice the editor opens with (`EditorController::brandNotice()`); null or missing when it does not. */
  readonly brandNotice?: string | null;
  /** What renders the edited preset in the site's code instead of or around its component's template (`Customisations::notice()`); null or missing when nothing does. */
  readonly customNotice?: string | null;
  /** What Structure mode starts from (`StructureBoot::of()`): only for a component Structure mode made, behind its gate; null or missing otherwise. */
  readonly structure?: StructureBoot | null;
  /** The page the preview draws around the preset, from the address's `?context=&slot=` once the server checked it; null or missing for none. */
  readonly context?: EditorContext | null;
  /** Why the address's context was not opened (the editor opens with it); null or missing when none was asked or it opened. */
  readonly contextNotice?: string | null;
  /**
   * The forms a form sample may name, in the forms plugin's order (`EditorBootstrap::formList()`); only for a component
   * with a form sample, empty without a forms plugin.
   */
  readonly forms?: ReadonlyArray<FormChoice>;
  /**
   * Where an imported component's form goes, for the panel's «Form» section (`EditorController::formPlacement()`); the
   * editor page's boot only, for an admin where admin changes are allowed, and null or missing otherwise.
   */
  readonly formPlacement?: FormPlacement | null;
}

/** A form's place in an imported component: a container of it and the start or end of its children. */
export interface FormPlace {
  readonly node: string;
  readonly place: 'start' | 'end';
}

/** The «Form» section's data: the form's place, the containers that may hold it, the Migrations utility's URL. */
export interface FormPlacement {
  readonly form: FormPlace | null;
  readonly places: ReadonlyArray<string>;
  readonly migrationsUrl: string;
}

/** `POST api/imports/<component>/form`'s answer (`FormPlacementApi`). */
export interface FormPlacementResult {
  readonly form: FormPlace | null;
  /** The migration the change wrote, null when the content model is unchanged. */
  readonly migration: string | null;
  readonly files: ReadonlyArray<string>;
  readonly removed: ReadonlyArray<string>;
  /** Whether a migration waits to be applied. */
  readonly apply: boolean;
}

/** A form of the site's forms plugin: its handle, which a form sample stores, and its name. */
export interface FormChoice {
  readonly handle: string;
  readonly name: string;
}

/** An imported preset's item on the import line: its Figma file and set, its component, its review page's URL. */
export interface EditorLine {
  readonly fileKey: string;
  readonly nodeId: string;
  readonly handle: string;
  readonly review: string;
}
