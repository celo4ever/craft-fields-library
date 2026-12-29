/**
 * The fallback of a link or upload Brand font, measured in the browser (docs/specs/P4-BRAND.md §6): the font has no
 * entry in font-metrics.json, so the Brand page loads it, reads the metrics a browser lays its lines out with
 * (fontBoundingBoxAscent and fontBoundingBoxDescent) and its average letter width, and sizes Arial to it as PHP's
 * FontFallback::forMetrics() sizes a Google family's fallback. A browser exposes no line gap: it is 0.
 */
import { applyLiveBrand } from './liveFrame';
import type { FontLoad } from './css';
import type { FontFallbackModel } from './types';

/**
 * The characters of latin text and how often each occurs: the weights of the average width, Capsize's own
 * (@capsizecss/unpack 2.4.0, MIT), so a width measured here compares with font-metrics.json's xWidthAvg.
 */
const FREQUENCIES: Readonly<Record<string, number>> = {
  '0': 0.0053, '1': 0.0023, '2': 0.0026, '3': 0.001, '4': 0.0008, '5': 0.0015, '6': 0.0007, '7': 0.0005, '8': 0.0007,
  '9': 0.0006, ',': 0.0083, ' ': 0.154, t: 0.0672, h: 0.0351, e: 0.0922, o: 0.0571, f: 0.017, P: 0.0023, p: 0.0163,
  l: 0.0304, '\'': 0.0014, s: 0.0469, R: 0.0015, u: 0.0207, b: 0.0114, i: 0.0588, c: 0.0232, C: 0.0031, n: 0.0578,
  a: 0.0668, d: 0.0298, y: 0.0123, w: 0.011, B: 0.002, r: 0.0526, z: 0.0011, G: 0.0011, j: 0.0009, T: 0.0041,
  '.': 0.0079, L: 0.0012, k: 0.0046, m: 0.0181, ']': 0.0007, J: 0.0009, F: 0.0015, v: 0.0076, g: 0.0155, A: 0.004,
  N: 0.0014, '-': 0.0018, H: 0.0013, D: 0.0013, M: 0.0025, I: 0.0022, E: 0.0011, '"': 0.0012, S: 0.0041, '(': 0.001,
  ')': 0.001, x: 0.0025, W: 0.0012, Q: 0.0001, Y: 0.0003, q: 0.0008, V: 0.0005, 'á': 0.0001, K: 0.0007, U: 0.0016,
  '=': 0.0007, '[': 0.0021, O: 0.0009, 'é': 0.0001, '$': 0.0002, ':': 0.0008, '|': 0.0038, '/': 0.0001, '%': 0.0001,
  Z: 0.0002, ';': 0.0001, X: 0.0001,
};

/** The size fonts are measured at, in px. */
const SIZE = 100;

/** How long a font may take to load before it goes without a measured fallback, in ms. */
const LOAD_TIMEOUT = 3000;

/** The id of the style that loads the fonts being measured into the page. */
const MEASURE_STYLE_ID = 'fl-brand-measure-fonts';

/** A font's metrics per em, as a browser reads them. */
export interface FontMeasure {
  readonly ascent: number;
  readonly descent: number;
  /** The average character width per em, weighted by FREQUENCIES. */
  readonly width: number;
}

/**
 * @pre font and local are measures of the Brand font and of Arial, widths > 0.
 * @post Returns Arial's fallback for the font: size-adjust the ratio of their widths, each override the font's metric
 *       over its adjusted em, percentages to 2 decimals (as FontFallback::forMetrics()).
 */
export function fallbackFrom(font: FontMeasure, local: FontMeasure): FontFallbackModel {
  const sizeAdjust = font.width / local.width;
  const percent = (value: number): number => Math.round(value * 10000) / 100;
  return { local: 'Arial', sizeAdjust: percent(sizeAdjust), ascent: percent(font.ascent / sizeAdjust), descent: percent(font.descent / sizeAdjust), lineGap: 0 };
}

/**
 * @pre doc is a document with a 2D canvas; family is a CSS font-family value.
 * @post Returns its measure at SIZE px, or null when the document cannot draw text.
 */
function measure(doc: Document, family: string): FontMeasure | null {
  const ctx = doc.createElement('canvas').getContext('2d');
  if (ctx === null) {
    return null;
  }
  ctx.font = `${SIZE}px ${family}`;
  const metrics = ctx.measureText('x');
  let width = 0;
  let total = 0;
  for (const [letter, frequency] of Object.entries(FREQUENCIES)) {
    width += ctx.measureText(letter).width * frequency;
    total += frequency;
  }
  return { ascent: metrics.fontBoundingBoxAscent / SIZE, descent: metrics.fontBoundingBoxDescent / SIZE, width: width / total / SIZE };
}

/**
 * @pre doc's head holds the stylesheet links of the fonts to measure.
 * @post Resolves once every one has loaded or failed, or after LOAD_TIMEOUT.
 */
function sheetsLoaded(doc: Document): Promise<void> {
  const links = Array.from(doc.querySelectorAll<HTMLLinkElement>(`link[data-fl-brand-live="${MEASURE_STYLE_ID}"]`)).filter((link) => link.sheet === null);
  const loaded = Promise.all(links.map((link) => new Promise<void>((done) => {
    link.addEventListener('load', () => done(), { once: true });
    link.addEventListener('error', () => done(), { once: true });
  })));
  return Promise.race([loaded.then(() => undefined), new Promise<void>((done) => setTimeout(done, LOAD_TIMEOUT))]);
}

/**
 * @pre doc is the Brand page's document; loads are fontLoads() of the draft; fonts maps each link or upload font's
 *      slug to its family.
 * @post Loads those fonts into doc, resolves to slug => its measured fallback, or null for a font that did not load
 *       within LOAD_TIMEOUT (it then has no fallback, and nothing else changes), and removes the temporary
 *       MEASURE_STYLE_ID style and stylesheet links from doc afterwards.
 */
export async function measureFallbacks(doc: Document, loads: ReadonlyArray<FontLoad>, faces: string, fonts: Readonly<Record<string, string>>): Promise<Record<string, FontFallbackModel | null>> {
  if ((doc as Partial<Document>).fonts === undefined) {
    return Object.fromEntries(Object.keys(fonts).map((slug) => [slug, null]));
  }
  applyLiveBrand(doc, faces, loads.flatMap((load) => (load.href !== null ? [load.href] : [])), MEASURE_STYLE_ID);
  try {
    await sheetsLoaded(doc);
    const local = measure(doc, 'Arial');
    const out: Record<string, FontFallbackModel | null> = {};
    for (const [slug, family] of Object.entries(fonts)) {
      const query = `${SIZE}px '${family}'`;
      const loaded = await Promise.race([doc.fonts.load(query).catch(() => []), new Promise<FontFace[]>((done) => setTimeout(() => done([]), LOAD_TIMEOUT))]);
      const font = loaded.length > 0 ? measure(doc, `'${family}'`) : null;
      out[slug] = font !== null && local !== null && font.width > 0 && local.width > 0 ? fallbackFrom(font, local) : null;
    }
    return out;
  } finally {
    doc.getElementById(MEASURE_STYLE_ID)?.remove();
    for (const link of Array.from(doc.querySelectorAll(`link[data-fl-brand-live="${MEASURE_STYLE_ID}"]`))) {
      link.remove();
    }
  }
}
