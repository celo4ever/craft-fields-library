import { type FetchLike, type Query, buildUrl, failure, send } from './http';
import {
  type AssetInfo,
  type BatchReport,
  type Bootstrap,
  type BootUrls,
  type BrandData,
  ErrorCode,
  type FormPlace,
  type FormPlacementResult,
  type PresetContext,
  type PreviewRequest,
  type PreviewResult,
  type Result,
  type ResultErr,
  type Review,
  type ReviewStatus,
  type ReviewUpdate,
  type StructureCreateRequest,
  type StructurePreviewRequest,
  type Usage,
  type ValidateRequest,
  type ValidateResult,
} from '../types/api';
import type { Preset, PresetCreate, PresetDuplicate, PresetFile, PresetUpdate } from '../types/preset';
import type {
  ImportDrop,
  ImportRemoval,
  ImportRemovalRefusal,
  LineAddress,
  LineCheck,
  LineDelivery,
  LineFile,
  LineForget,
  LineItem,
  LineMeasureSpec,
  LineProblem,
  LineProblemInput,
  LineSync,
  LineView,
  LineWrite,
  ProblemTarget,
  Station,
  Verdict,
} from '../line/types';
import type { ContentPlace, StructureApplied, StructureCreated, StructureDocument } from '../types/structure';

/** How the client is built: the bootstrap URLs and CSRF token (string or dynamic getter), and an optional fetch. */
export interface ApiClientOptions {
  readonly urls: Pick<BootUrls, 'api' | 'preview'>;
  readonly csrfToken: string | null | (() => string | null);
  readonly fetch?: FetchLike;
}

/** The typed v2 API client. Every call resolves to a Result and never rejects. */
export interface ApiClient {
  /** `GET api/editor/bootstrap?component=&preset=` (API1). */
  bootstrap(component: string, presetUid?: string | null): Promise<Result<Bootstrap>>;
  /** `GET api/presets?component=`. */
  listPresets(component: string): Promise<Result<Preset[]>>;
  /** `GET api/presets?uid=`; 404 `not_found` when the list is empty. */
  getPreset(uid: string): Promise<Result<Preset>>;
  /** `POST api/presets/<uid>` with `expectedVersion` (API6); 409 `version_conflict` carries the current preset. */
  updatePreset(uid: string, patch: PresetUpdate, expectedVersion: string | null | undefined): Promise<Result<Preset, Preset>>;
  /** `POST api/presets`. */
  createPreset(payload: PresetCreate): Promise<Result<Preset>>;
  /** `POST api/presets/<uid>/duplicate`. */
  duplicatePreset(uid: string, payload?: PresetDuplicate): Promise<Result<Preset>>;
  /** `POST api/presets/<uid>/delete` with `expectedVersion`; 409 `in_use` carries the usage (API5), 409 `version_conflict` the current preset. */
  deletePreset(uid: string, expectedVersion: string | null | undefined): Promise<Result<Preset, Usage | Preset>>;
  /** `POST api/presets/validate`. */
  validateSettings(request: ValidateRequest): Promise<Result<ValidateResult>>;
  /** `POST api/presets/import[?dryRun=1]`; a refused import carries the report as data. */
  importPresets(payload: unknown, options?: { readonly dryRun?: boolean }): Promise<Result<BatchReport, BatchReport>>;
  /** `GET api/presets/export?component=|uid=`: the preset file, with its warnings; allowed while read-only. */
  exportPresets(scope: { readonly component?: string; readonly uid?: string }): Promise<Result<PresetFile>>;
  /** `POST preview?format=json` (API7). */
  preview(request: PreviewRequest): Promise<Result<PreviewResult>>;
  /** `POST api/structure/preview`: a Structure mode draft rendered, its new elements on their starting look. */
  structurePreview(request: StructurePreviewRequest): Promise<Result<PreviewResult>>;
  /** `POST api/structure/create`: a component of the site's own from a blank canvas, its default preset installed. */
  structureCreate(request: StructureCreateRequest): Promise<Result<StructureCreated>>;
  /** `POST api/structure/<component>/apply`: the draft written over the package; 409 `in_use` carries the places. */
  structureApply(component: string, document: StructureDocument, expectedHash: string): Promise<Result<StructureApplied, { readonly places?: ReadonlyArray<ContentPlace> }>>;
  /** `GET api/presets/<uid>/usage` (API5). */
  usage(uid: string): Promise<Result<Usage>>;
  /** `GET api/presets/<uid>/contexts`: the templates and pages the preset can be edited in (docs/specs/PAGE-TEMPLATES.md §4.4). */
  contexts(uid: string): Promise<Result<PresetContext[]>>;
  /** `GET api/reviews[?status=]` (§7.4). */
  reviews(status?: ReviewStatus | null): Promise<Result<Review[]>>;
  /** `POST api/presets/<uid>/review` (§7.4); allowed while read-only. */
  setReview(uid: string, update: ReviewUpdate): Promise<Result<Review>>;
  /** `GET api/assets/<uid>` (API3). */
  asset(uid: string): Promise<Result<AssetInfo>>;
  /** `GET api/brand` (API4). */
  brand<T = BrandData>(): Promise<Result<T>>;
  /** `POST api/brand` (API4). */
  saveBrand<T = BrandData>(payload: T): Promise<Result<T>>;
  /**
   * `POST api/imports/<component>/form`: the form's place in an imported component marked or moved ({node, place}),
   * or the form taken out ({remove: true}); the package is rebuilt and its migration written.
   */
  placeForm(component: string, change: FormPlace | { readonly remove: true }): Promise<Result<FormPlacementResult, { readonly places?: ReadonlyArray<string> }>>;
  /** `GET api/line/files/<fileKey>`: one Figma file's board on the import line. */
  lineFile(fileKey: string): Promise<Result<LineFile>>;
  /** `POST api/line/files/<fileKey>/sync`: Figma's marks and fingerprints of the file, and its board after. */
  lineSync(fileKey: string): Promise<Result<LineSync>>;
  /** `POST api/line/files/<fileKey>/forget`: the file's items off the line, with their problems and history (an admin's). */
  lineForget(fileKey: string): Promise<Result<LineForget>>;
  /**
   * `POST api/imports/<component>/presets/<preset>/drop`: the imported preset out of the import for good (its
   * overrides.json drops it and the import is built again) and its stored copy deleted (an admin's).
   */
  dropImportPreset(component: string, preset: string): Promise<Result<ImportDrop>>;
  /** `POST api/imports/<component>/remove`: the imported component removed as figma/remove does (an admin's, elevated). */
  removeImport(component: string): Promise<Result<ImportRemoval, ImportRemovalRefusal>>;
  /** `POST api/line/files/<fileKey>/remove-imports`: every component imported from the file removed, none while one is in use. */
  removeFileImports(fileKey: string): Promise<Result<ImportRemoval, ImportRemovalRefusal>>;
  /** `GET api/line/items/<fileKey>/<node>[?component=]`: an item's view. */
  lineItem(address: LineAddress): Promise<Result<LineView>>;
  /** `GET …/measure`: what «Check automatically» measures, the import's plan and its preview frame. */
  lineMeasure(address: LineAddress): Promise<Result<LineMeasureSpec>>;
  /** `POST …/check` with the figma-fidelity@1 report the browser measured: the import's check. */
  lineCheck(address: LineAddress, fidelity: Readonly<Record<string, unknown>>): Promise<Result<LineWrite<LineCheck>>>;
  /**
   * `POST …/verdict`: a person's verdict on the import the page reviewed, named by its fingerprint (one rebuilt since is
   * refused, 409); Ok while problems are open or sent is refused 409 with them as data.
   */
  lineVerdict(address: LineAddress, verdict: Verdict, note: string | null, buildHash: string | null): Promise<Result<LineWrite<LineItem & { readonly station: Station }>, { readonly problems: LineProblem[] }>>;
  /** `POST …/problems`: a person's problem. */
  lineAddProblem(address: LineAddress, input: LineProblemInput): Promise<Result<LineWrite<LineProblem>>>;
  /** `POST …/problems/<id>/move`. */
  lineMoveProblem(address: LineAddress, id: number, target: ProblemTarget): Promise<Result<LineWrite<LineProblem>>>;
  /** `POST …/problems/<id>/close` with resolved or dismissed. */
  lineCloseProblem(address: LineAddress, id: number, status: 'resolved' | 'dismissed'): Promise<Result<LineWrite<LineProblem>>>;
  /** `POST …/deliver`: the item's problems through a channel (the report's Markdown, a Figma comment); resend posts
   *  the sent ones again (the Figma channel). */
  lineDeliver(address: LineAddress, channel: string, resend?: boolean): Promise<Result<LineWrite<LineDelivery>>>;
}

/**
 * @pre nodeId is a Figma node id (`2087:4348`).
 * @post Returns it in Figma's URL form, every ':' written '-', as the line's routes take it.
 */
export function nodeSegment(nodeId: string): string {
  return nodeId.replace(/:/g, '-');
}

/**
 * @pre none.
 * @post Returns the expectedVersion body fragment: empty when no version is known, so a server without
 *       API6 is not sent a key it would reject.
 */
function versionField(expectedVersion: string | null | undefined): { expectedVersion?: string } {
  return typeof expectedVersion === 'string' && expectedVersion !== '' ? { expectedVersion } : {};
}

/**
 * @pre options.urls.api is the `fields-library/api` base URL and options.urls.preview the preview base.
 * @post Returns the client. GETs and POSTs go to those bases; POST bodies are JSON with the CSRF token in
 *       the `X-CSRF-Token` header; options.fetch (default the global fetch) performs the requests.
 */
export function createApiClient(options: ApiClientOptions): ApiClient {
  const doFetch: FetchLike = options.fetch ?? ((input, init) => globalThis.fetch(input, init));
  const csrfToken = (): string | null => {
    const live = (globalThis as { Craft?: { csrfTokenValue?: unknown } }).Craft?.csrfTokenValue;
    if (typeof live === 'string' && live !== '') {
      return live;
    }
    return typeof options.csrfToken === 'function' ? options.csrfToken() : options.csrfToken;
  };
  const api = (path: string, query?: Query): string => buildUrl(options.urls.api, path, query);
  const get = <T, E = unknown>(url: string): Promise<Result<T, E>> => send<T, E>({ method: 'GET', url, csrfToken, fetch: doFetch });
  const post = <T, E = unknown>(url: string, body: unknown): Promise<Result<T, E>> =>
    send<T, E>({ method: 'POST', url, body, csrfToken, fetch: doFetch });
  const uidPath = (uid: string, suffix = ''): string => `presets/${encodeURIComponent(uid)}${suffix}`;
  // An item of the import line, by its file and node, its import named by `component` when it has one.
  const itemUrl = (address: LineAddress, suffix = ''): string =>
    api(`line/items/${encodeURIComponent(address.fileKey)}/${encodeURIComponent(nodeSegment(address.nodeId))}${suffix}`, { component: address.handle });

  return {
    bootstrap: (component, presetUid) => get(api('editor/bootstrap', { component, preset: presetUid ?? null })),

    listPresets: (component) => get(api('presets', { component })),

    async getPreset(uid) {
      const result = await get<Preset[]>(api('presets', { uid }));
      if (!result.ok) {
        return result;
      }
      const preset = Array.isArray(result.data) ? result.data[0] : undefined;
      return preset === undefined
        ? failure<Preset>(404, ErrorCode.notFound, `No preset ${uid}.`, 'uid')
        : { ok: true, data: preset, warnings: result.warnings };
    },

    updatePreset: (uid, patch, expectedVersion) => post(api(uidPath(uid)), { ...patch, ...versionField(expectedVersion) }),

    createPreset: (payload) => post(api('presets'), payload),

    duplicatePreset: (uid, payload = {}) => post(api(uidPath(uid, '/duplicate')), payload),

    deletePreset: (uid, expectedVersion) => post(api(uidPath(uid, '/delete')), versionField(expectedVersion)),

    validateSettings: (request) => post(api('presets/validate'), request),

    importPresets: (payload, importOptions = {}) => post(api('presets/import', { dryRun: importOptions.dryRun === true ? 1 : null }), payload),

    exportPresets: (scope) => get(api('presets/export', { component: scope.component ?? null, uid: scope.uid ?? null })),

    preview: (request) => post(buildUrl(options.urls.preview, '', { format: 'json' }), request),

    structurePreview: (request) => post(api('structure/preview'), request),

    structureCreate: (request) => post(api('structure/create'), request),

    structureApply: (component, document, expectedHash) => post(api(`structure/${encodeURIComponent(component)}/apply`), { document, expectedHash }),

    usage: (uid) => get(api(uidPath(uid, '/usage'))),

    contexts: (uid) => get(api(uidPath(uid, '/contexts'))),

    reviews: (status) => get(api('reviews', { status: status ?? null })),

    setReview: (uid, update) => post(api(uidPath(uid, '/review')), update),

    asset: (uid) => get(api(`assets/${encodeURIComponent(uid)}`)),

    brand: <T>() => get<T>(api('brand')),

    saveBrand: <T>(payload: T) => post<T>(api('brand'), payload),

    placeForm: (component, change) => post(api(`imports/${encodeURIComponent(component)}/form`), change),

    lineFile: (fileKey) => get(api(`line/files/${encodeURIComponent(fileKey)}`)),

    lineSync: (fileKey) => post(api(`line/files/${encodeURIComponent(fileKey)}/sync`), {}),
    lineForget: (fileKey) => post(api(`line/files/${encodeURIComponent(fileKey)}/forget`), {}),
    dropImportPreset: (component, preset) => post(api(`imports/${encodeURIComponent(component)}/presets/${encodeURIComponent(preset)}/drop`), {}),
    removeImport: (component) => post(api(`imports/${encodeURIComponent(component)}/remove`), {}),
    removeFileImports: (fileKey) => post(api(`line/files/${encodeURIComponent(fileKey)}/remove-imports`), {}),

    lineItem: (address) => get(itemUrl(address)),

    lineMeasure: (address) => get(itemUrl(address, '/measure')),

    lineCheck: (address, fidelity) => post(itemUrl(address, '/check'), { fidelity }),

    lineVerdict: (address, verdict, note, buildHash) => post(itemUrl(address, '/verdict'), note === null ? { verdict, buildHash } : { verdict, buildHash, note }),

    lineAddProblem: (address, input) => post(itemUrl(address, '/problems'), input),

    lineMoveProblem: (address, id, target) => post(itemUrl(address, `/problems/${id}/move`), { target }),

    lineCloseProblem: (address, id, status) => post(itemUrl(address, `/problems/${id}/close`), { status }),

    lineDeliver: (address, channel, resend = false) => post(itemUrl(address, '/deliver'), resend ? { channel, resend: true } : { channel }),
  };
}

/**
 * @pre none.
 * @post Returns the server's current preset when result is a 409 `version_conflict` that carries it, else null.
 */
export function conflictOf(result: Result<unknown, unknown>): Preset | null {
  if (result.ok || result.status !== 409 || !result.errors.some((error) => error.code === ErrorCode.versionConflict)) {
    return null;
  }
  const data = (result as ResultErr<unknown>).data;
  return typeof data === 'object' && data !== null && typeof (data as { uid?: unknown }).uid === 'string' ? (data as Preset) : null;
}

/**
 * @pre none.
 * @post Returns the usage when result is a 409 `in_use` refusal that carries it (a delete, or an update
 *       that takes the default away), else null.
 */
export function inUseOf(result: Result<unknown, unknown>): Usage | null {
  if (result.ok || result.status !== 409 || !result.errors.some((error) => error.code === ErrorCode.inUse)) {
    return null;
  }
  const data = (result as ResultErr<unknown>).data;
  return typeof data === 'object' && data !== null && Array.isArray((data as { content?: unknown }).content) ? (data as Usage) : null;
}
