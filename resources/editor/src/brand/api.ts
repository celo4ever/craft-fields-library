/**
 * The Brand API client (`GET/POST api/brand`, docs/specs/P4-BRAND.md §7), over the editor's HTTP layer: every call
 * resolves to a Result and never rejects.
 */
import { type FetchLike, buildUrl, send } from '../api/http';
import type { Result } from '../types/api';
import type { BrandData, BrandFile, BrandLoad, BrandModel, FigmaApplied, FigmaChoice, FigmaRefusal, FigmaView, MotionSample } from './types';

/** How the client is built. */
export interface BrandApiOptions {
  readonly api: string;
  readonly csrfToken: string | null;
  readonly fetch?: FetchLike;
}

/** The Brand API. */
export interface BrandApi {
  /** `GET api/brand`. */
  get(): Promise<Result<BrandData>>;
  /** `POST api/brand`; a 409 `version_conflict` carries the current data. */
  save(brand: BrandModel, expectedVersion: string | null): Promise<Result<BrandData, BrandData>>;
  /** `GET api/brand/file`: the stored Brand as a Brand file. */
  file(): Promise<Result<BrandFile>>;
  /** `POST api/brand/load`: a Brand file previewed (dryRun) or loaded; a 409 `version_conflict` carries the current data. */
  load(file: unknown, dryRun: boolean, expectedVersion: string | null): Promise<Result<BrandLoad, BrandData>>;
  /** `GET api/brand/figma`: the «Figma» tab's view. */
  figma(): Promise<Result<FigmaView>>;
  /**
   * `POST api/brand/figma`: the export loaded with these choices, for the view's version and export stamp; a 409
   * (`version_conflict`, `export_changed`) carries the Brand now and its fresh view.
   */
  applyFigma(choices: Readonly<Record<string, FigmaChoice>>, expectedVersion: string, exportStamp: string): Promise<Result<FigmaApplied, FigmaRefusal>>;
  /** `GET api/brand/motion-sample`: the texts of the Motion tab's mock of the site. */
  motionSample(): Promise<Result<MotionSample>>;
}

/**
 * @pre options.api is the `fields-library/api` base URL.
 * @post Returns the client; POST bodies are JSON with the CSRF token in `X-CSRF-Token`, and carry
 *       expectedVersion only when one is given.
 */
export function createBrandApi(options: BrandApiOptions): BrandApi {
  const doFetch: FetchLike = options.fetch ?? ((input, init) => globalThis.fetch(input, init));
  const url = buildUrl(options.api, 'brand');
  return {
    get: () => send<BrandData>({ method: 'GET', url, csrfToken: options.csrfToken, fetch: doFetch }),
    save: (brand, expectedVersion) =>
      send<BrandData, BrandData>({
        method: 'POST',
        url,
        body: expectedVersion !== null && expectedVersion !== '' ? { brand, expectedVersion } : { brand },
        csrfToken: options.csrfToken,
        fetch: doFetch,
      }),
    file: () => send<BrandFile>({ method: 'GET', url: buildUrl(options.api, 'brand/file'), csrfToken: options.csrfToken, fetch: doFetch }),
    load: (file, dryRun, expectedVersion) =>
      send<BrandLoad, BrandData>({
        method: 'POST',
        url: buildUrl(options.api, 'brand/load'),
        body: { file, dryRun, ...(expectedVersion !== null && expectedVersion !== '' ? { expectedVersion } : {}) },
        csrfToken: options.csrfToken,
        fetch: doFetch,
      }),
    figma: () => send<FigmaView>({ method: 'GET', url: buildUrl(options.api, 'brand/figma'), csrfToken: options.csrfToken, fetch: doFetch }),
    applyFigma: (choices, expectedVersion, exportStamp) =>
      send<FigmaApplied, FigmaRefusal>({
        method: 'POST',
        url: buildUrl(options.api, 'brand/figma'),
        body: { choices, expectedVersion, exportStamp },
        csrfToken: options.csrfToken,
        fetch: doFetch,
      }),
    motionSample: () => send<MotionSample>({ method: 'GET', url: buildUrl(options.api, 'brand/motion-sample'), csrfToken: options.csrfToken, fetch: doFetch }),
  };
}
