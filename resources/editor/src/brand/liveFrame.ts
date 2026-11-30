/**
 * Live brand preview inside a same-origin preview frame (PV9): the unsaved `--fl-*` values and fonts are
 * injected over the frame's saved brand CSS, without reloading it.
 */
import { brandMarksCss, cssVars, fontFaces, fontLoads, mediaText, textStyleMedia, type FontLoad } from './css';
import type { BrandAsset, BrandModel } from './types';

/** The id of the injected style element. */
export const LIVE_STYLE_ID = 'fl-brand-live';

/** The attribute marking injected font links. */
export const LIVE_FONT_ATTR = 'data-fl-brand-live';

/** The properties a mark's rule sets that a text inherits: undone with `inherit`, the others with `initial`. */
const INHERITED = new Set(['color', '-webkit-text-fill-color', 'font-family', 'font-weight', 'font-style', 'font-size', 'letter-spacing', 'text-transform', 'font-variant-caps']);

/**
 * @pre saved is the stored Brand, whose marks' rules the frame's CSS holds (brandMarksCss()).
 * @post Returns one rule per saved mark that undoes every property its saved rule sets, so a property the draft
 *       clears (or a mark it removes) draws as the text does; '' without marks.
 */
export function markResets(saved: BrandModel): string {
  return saved.marks
    .map((mark) => {
      const properties = [...new Set([...brandMarksCss({ ...saved, marks: [mark] }).matchAll(/^ {2}([a-z-]+):/gm)].map((m) => m[1] as string))];
      return properties.length === 0 ? '' : `.fl-mark-${mark.slug} {\n${properties.map((p) => `  ${p}: ${INHERITED.has(p) ? 'inherit' : 'initial'};`).join('\n')}\n}`;
    })
    .filter((rule) => rule !== '')
    .join('\n\n');
}

/**
 * @pre draft and saved are Brand models; loads are fontLoads() of draft.
 * @post Returns the CSS to inject: `html:root` (which outranks the frame's `:root` rules, its media queries' too)
 *       declaring every var of draft, and `initial` for the vars only saved declares (a scale switched off, Q27);
 *       then the draft's text style values at the other breakpoints in their media queries, on `html:root` too;
 *       then the @font-face rules of the draft's uploaded fonts; then the saved marks undone (markResets()) and the
 *       draft's marks' classes, which come after the frame's saved ones and so draw a mark as it is edited, a property
 *       it clears and a mark it removes included.
 */
export function liveCss(draft: BrandModel, saved: BrandModel, loads: ReadonlyArray<FontLoad>): string {
  const vars = cssVars(draft);
  const lines = Object.entries(vars).map(([name, value]) => `  ${name}: ${value};`);
  for (const name of Object.keys(cssVars(saved))) {
    if (!(name in vars)) {
      lines.push(`  ${name}: initial;`);
    }
  }
  const media = mediaText(textStyleMedia(draft), 'html:root');
  const faces = fontFaces(loads);
  const marks = [markResets(saved), brandMarksCss(draft)].filter((part) => part !== '').join('\n\n');
  return `html:root {\n${lines.join('\n')}\n}${media === '' ? '' : `\n${media}`}${faces === '' ? '' : `\n${faces}`}${marks === '' ? '' : `\n${marks}`}\n`;
}

/**
 * @pre doc is the frame's document (same origin), or the page's own for its font specimen.
 * @post doc's head ends with one style#styleId holding css, and holds exactly one injected stylesheet link
 *       per href (others removed); nothing else in doc changes.
 */
export function applyLiveBrand(doc: Document, css: string, hrefs: ReadonlyArray<string>, styleId: string = LIVE_STYLE_ID): void {
  const head = doc.head ?? doc.documentElement;
  let style = doc.getElementById(styleId);
  if (style === null) {
    style = doc.createElement('style');
    style.id = styleId;
  }
  if (style.textContent !== css) {
    style.textContent = css;
  }
  head.appendChild(style);

  const wanted = new Set(hrefs);
  for (const link of Array.from(doc.querySelectorAll<HTMLLinkElement>(`link[${LIVE_FONT_ATTR}="${styleId}"]`))) {
    const href = link.getAttribute('href') ?? '';
    if (wanted.has(href)) {
      wanted.delete(href);
    } else {
      link.remove();
    }
  }
  for (const href of wanted) {
    const link = doc.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.setAttribute(LIVE_FONT_ATTR, styleId);
    head.insertBefore(link, style);
  }
}

/**
 * @pre files maps a font slug to a file picked for it.
 * @post Returns font slug → the picked file's URL (null when it has none), as fontLoads() takes them.
 */
export function pendingUrls(files: Readonly<Record<string, { readonly url: string | null } | undefined>>): Record<string, string | null> {
  return Object.fromEntries(Object.entries(files).map(([slug, file]) => [slug, file?.url ?? null]));
}

/** What applyDraft() reads of the Brand page's store. */
export interface DraftSource {
  readonly draft: BrandModel | null;
  readonly saved: BrandModel | null;
  readonly assets: Readonly<Record<string, BrandAsset>>;
  /** The font files picked but not saved, by font slug. */
  readonly pendingFiles: Readonly<Record<string, { readonly url: string | null } | undefined>>;
}

/**
 * @pre doc is a preview frame's document (same origin).
 * @post When brand has a draft and a saved Brand, doc carries the draft's live vars and fonts (liveCss(),
 *       applyLiveBrand()), its picked but unsaved font files included; otherwise nothing changes.
 */
export function applyDraft(doc: Document, brand: DraftSource): void {
  if (brand.draft === null || brand.saved === null) {
    return;
  }
  const loads = fontLoads(brand.draft, brand.assets, pendingUrls(brand.pendingFiles));
  applyLiveBrand(doc, liveCss(brand.draft, brand.saved, loads), loads.flatMap((load) => (load.href !== null ? [load.href] : [])));
}
