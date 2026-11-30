/**
 * Brand test support: the Brands of fixtures/brand-v2.json as PHP models and writes them (the default Brand, this
 * site's, one that uses every part the page reads, and the default Brand with a Figma file's foundations loaded), so
 * the TS twins are checked against the PHP output; a scripted fake server and boot data.
 */
import type { FetchLike } from '../../src/api/http';
import type { BrandBoot, BrandData, BrandMark, BrandModel, FontFallbackModel, MarkSpecimen } from '../../src/brand/types';
import brandsJson from './fixtures/brand-v2.json';
import scaleJson from '../../../../tests/Brand/fixtures/scale.json';

/** The PHP colour scale fixture: hex → stop → colour. */
export const scaleFixture = scaleJson as Record<string, Record<string, string>>;

/**
 * A Brand as PHP gives it: its model, BrandCss::vars(), BrandCss::rootCss() and ::fallbacks(), BrandMarks::css(),
 * ::editorCss() and ::specimens().
 */
export interface BrandFixture {
  readonly model: BrandModel;
  readonly vars: Record<string, string>;
  readonly root: string;
  readonly fallbacks: Record<string, FontFallbackModel>;
  readonly marksCss: string;
  readonly editorCss: string;
  readonly specimens: Record<string, MarkSpecimen>;
}

/**
 * The fixture's Brands: 'default' (BrandModel::defaults()), 'site' (this site's), 'rich' and 'figma' (the Home's
 * Figma foundations loaded into the default Brand, FoundationsMerge::firstLoad()).
 */
export const brands = brandsJson as unknown as Readonly<Record<'default' | 'site' | 'rich' | 'figma', BrandFixture>>;

/**
 * @pre none.
 * @post Returns a fresh copy of a fixture Brand's model (default: this site's, BrandModel::fromConfig() of its entry).
 */
export function siteModel(name: keyof typeof brands = 'site'): BrandModel {
  return JSON.parse(JSON.stringify(brands[name].model)) as BrandModel;
}

/**
 * @pre none.
 * @post Returns a text mark with set's properties and every other one unset (PHP BrandMarks::blank()), not stored yet.
 */
export function newMark(set: Partial<BrandMark>): BrandMark {
  return { uid: null, name: '', slug: '', color: null, fill: null, font: null, weight: null, italic: null, letterSpacing: null, size: null, case: null, decoration: null, ...set };
}

/**
 * @pre model is a Brand model with that colour.
 * @post Returns the colour's hex.
 */
export function hexOf(model: BrandModel | null | undefined, slug: string): string | undefined {
  return model?.colors.find((c) => c.slug === slug)?.hex;
}

/**
 * @pre none.
 * @post Returns GET api/brand data for model (default: this site's).
 */
export function brandData(model: BrandModel = siteModel(), overrides: Partial<BrandData> = {}): BrandData {
  return { brand: model, version: 'v1', canEdit: true, mayLink: true, assets: {}, marks: {}, ...overrides };
}

/**
 * @pre none.
 * @post Returns page boot data around brandData().
 */
export function brandBoot(overrides: Partial<BrandBoot> = {}): BrandBoot {
  return {
    ...brandData(),
    urls: { api: '/admin/fields-library/api', preview: '/admin/fields-library/preview', cp: '/admin/fields-library' },
    csrfTokenName: 'CRAFT_CSRF_TOKEN',
    csrfToken: 'tok',
    googleFamilies: ['Inter', 'Geist', 'DM Sans', 'Playfair Display', 'Cal Sans', 'Source Serif 4'],
    ckeditor: true,
    previewPresets: [
      { uid: '11111111-1111-4111-8111-111111111111', component: 'cta', handle: 'row', name: 'Row', active: true },
      { uid: '22222222-2222-4222-8222-222222222222', component: 'hero', handle: 'split', name: 'Split', active: true },
    ],
    ...overrides,
  };
}

/** A request the fake server saw. */
export interface SeenRequest {
  readonly method: string;
  readonly url: string;
  readonly headers: Record<string, string>;
  readonly body: Record<string, unknown> | undefined;
}

/** A scripted fake server. */
export interface FakeServer {
  readonly fetch: FetchLike;
  readonly requests: SeenRequest[];
  /** Queues replies [status, envelope], used once each in order. */
  queue(...replies: Array<[number, unknown]>): void;
  /** Holds the next reply until the returned function is called. */
  hold(): () => void;
}

/**
 * @pre none.
 * @post Returns a fake server; with nothing queued it echoes a POSTed brand as saved data with version 'v2'.
 */
export function fakeServer(): FakeServer {
  const requests: SeenRequest[] = [];
  const replies: Array<[number, unknown]> = [];
  let gate: Promise<void> | null = null;
  return {
    requests,
    queue: (...items) => {
      replies.push(...items);
    },
    hold: () => {
      let release = (): void => undefined;
      gate = new Promise<void>((resolve) => {
        release = resolve;
      });
      return () => release();
    },
    fetch: async (input, init) => {
      const body = typeof init?.body === 'string' ? (JSON.parse(init.body) as Record<string, unknown>) : undefined;
      requests.push({ method: init?.method ?? 'GET', url: input, headers: (init?.headers ?? {}) as Record<string, string>, body });
      if (gate !== null) {
        const waiting = gate;
        gate = null;
        await waiting;
      }
      const [status, envelope] = replies.shift() ?? [200, { ok: true, data: brandData((body?.brand ?? siteModel()) as BrandModel, { version: 'v2' }) }];
      return new Response(JSON.stringify(envelope), { status, headers: { 'Content-Type': 'application/json' } });
    },
  };
}
