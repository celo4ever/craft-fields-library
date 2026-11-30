/**
 * Pure logic of the Figma imports pages (P4-CONTRACTS §7.1): their CP URLs, the links into Figma, a
 * component's grid URL in its section, the table's order, the counts by category and the dates.
 */
import { buildUrl } from '../api/http';
import { componentUrl, editorUrl, presetsUrl } from './listing';
import type { ImportSource, ListingCategory, ListingComponent, ListingImport, ListingUrls } from './types';
import type { Preset } from '../types/preset';

/** Which Figma file each imported component came from: handle → file key; a library component is absent. */
export type ImportMap = Readonly<Record<string, string>>;

/** The two section bases a component's pages hang from: the presets and imports index URLs. */
export type SectionUrls = Pick<ListingUrls, 'presets' | 'imports'>;

/** Figma's design URLs: a file is `<base><fileKey>`, a node adds `?node-id=<id with - for :>`. */
export const FIGMA_DESIGN_URL = 'https://www.figma.com/design/';

/** The words a count of each manifest category reads with, singular and plural. */
const CATEGORY_NOUNS: Readonly<Record<string, readonly [string, string]>> = {
  modules: ['module', 'modules'],
  sections: ['section', 'sections'],
  globals: ['global', 'globals'],
  styles: ['style', 'styles'],
};

/** How many components of one category an import holds. */
export interface CategoryCount {
  readonly key: string;
  readonly label: string;
  readonly count: number;
}

/**
 * @pre urls.imports is the imports index URL, possibly in Craft's `?p=` form.
 * @post Returns the page URL of Figma file fileKey's import, in the same form.
 */
export function importUrl(urls: Pick<ListingUrls, 'imports'>, fileKey: string): string {
  return buildUrl(urls.imports, encodeURIComponent(fileKey));
}

/**
 * @pre urls.imports is the imports index URL.
 * @post Returns the grid URL of component handle, imported from Figma file fileKey.
 */
export function importComponentUrl(urls: Pick<ListingUrls, 'imports'>, fileKey: string, handle: string): string {
  return buildUrl(urls.imports, `${encodeURIComponent(fileKey)}/${encodeURIComponent(handle)}`);
}

/**
 * @pre urls holds the presets and imports index URLs.
 * @post Returns the grid URL of item in its own section: under its Figma file for an import, else under the
 *       presets index.
 */
export function gridUrl(urls: Pick<ListingUrls, 'presets' | 'imports'>, item: Pick<ListingComponent, 'handle' | 'import'>): string {
  return item.import === null ? componentUrl(urls, item.handle) : importComponentUrl(urls, item.import, item.handle);
}

/**
 * @pre urls holds the presets and imports index URLs.
 * @post Returns the editor URL of preset uid of item in its component's section: under its Figma file for
 *       an import (`imports/<fileKey>/<handle>/<uid>`), else under the presets index.
 */
export function presetEditorUrl(urls: SectionUrls, item: Pick<ListingComponent, 'handle' | 'import'>, uid: string): string {
  return item.import === null ? editorUrl(urls, item.handle, uid) : buildUrl(urls.imports, `${encodeURIComponent(item.import)}/${encodeURIComponent(item.handle)}/${encodeURIComponent(uid)}`);
}

/**
 * @pre presets are the presets of the imported component handle, of the Figma file fileKey; review is its review page.
 * @post Returns where the component's «Review» leads: the editor of its default preset, else of its first, under its
 *       Figma file, on the panel's Review tab (`?panel=review`); its review page when it has no preset.
 */
export function reviewHref(urls: SectionUrls, fileKey: string, handle: string, presets: ReadonlyArray<Pick<Preset, 'uid' | 'isDefault'>>, review: string): string {
  const preset = presets.find((candidate) => candidate.isDefault) ?? presets[0];
  return preset === undefined ? review : buildUrl(presetEditorUrl(urls, { handle, import: fileKey }, preset.uid), '', { panel: 'review' });
}

/**
 * @pre none.
 * @post Returns the import map of components: the file key of each imported one, by handle.
 */
export function importMapOf(components: ReadonlyArray<Pick<ListingComponent, 'handle' | 'import'>>): ImportMap {
  const map: Record<string, string> = {};
  for (const item of components) {
    if (item.import !== null) {
      map[item.handle] = item.import;
    }
  }
  return map;
}

/**
 * @pre none.
 * @post Returns handle as a listing item of its section: its file key in imports, or null for a library
 *       component.
 */
export function inSection(imports: ImportMap, handle: string): Pick<ListingComponent, 'handle' | 'import'> {
  return { handle, import: Object.hasOwn(imports, handle) ? (imports[handle] ?? null) : null };
}

/**
 * @pre cp is the plugin's CP URL (`fields-library`), possibly in Craft's `?p=` form; imports is the imports
 *      index URL when the page knows it.
 * @post Returns the section bases under cp: the presets index, and imports or the imports index under cp.
 */
export function sectionUrls(cp: string, imports?: string): SectionUrls {
  return { presets: presetsUrl(cp), imports: imports ?? buildUrl(cp, 'imports') };
}

/**
 * @pre brandFigma is the listing boot's (undefined when the boot does not say).
 * @post Returns whether the imports of Figma file fileKey draw with another file's Brand because the Brand was
 *       loaded from another Figma file, or from none (docs/specs/P4-BRAND.md §9); false when the boot
 *       does not say.
 */
export function brandInactive(brandFigma: { readonly fileKey: string } | null | undefined, fileKey: string): boolean {
  return brandFigma !== undefined && brandFigma?.fileKey !== fileKey;
}

/**
 * @pre none.
 * @post Returns the Figma URL of file fileKey.
 */
export function figmaFileUrl(fileKey: string): string {
  return `${FIGMA_DESIGN_URL}${encodeURIComponent(fileKey)}`;
}

/**
 * @pre nodeId is a Figma node id (`251:917`).
 * @post Returns the Figma URL that opens file fileKey on that node (`?node-id=251-917`).
 */
export function figmaNodeUrl(fileKey: string, nodeId: string): string {
  return `${figmaFileUrl(fileKey)}?node-id=${encodeURIComponent(nodeId.replace(/:/g, '-'))}`;
}

/**
 * @pre none.
 * @post Returns the import of fileKey among imports, or null.
 */
export function findImport(imports: ReadonlyArray<ListingImport>, fileKey: string | null): ListingImport | null {
  return fileKey === null ? null : (imports.find((entry) => entry.fileKey === fileKey) ?? null);
}

/**
 * @pre urls.imports is the imports index URL.
 * @post Returns where component handle of file came from (the file's name and page, the component's Figma
 *       node), or null when file is null or does not hold handle.
 */
export function importSource(urls: Pick<ListingUrls, 'imports'>, file: ListingImport | null, handle: string): ImportSource | null {
  const component = file?.components.find((entry) => entry.handle === handle);
  if (file === null || component === undefined) {
    return null;
  }
  return { name: file.name, url: importUrl(urls, file.fileKey), nodeUrl: figmaNodeUrl(file.fileKey, component.nodeId) };
}

/**
 * @pre none.
 * @post Returns imports most recently changed in Figma first (an undated one last), then by name
 *       (case-insensitive), then by file key; a new array.
 */
export function newestFirst<I extends Pick<ListingImport, 'fileKey' | 'name' | 'lastModified'>>(imports: ReadonlyArray<I>): I[] {
  const time = (entry: I): number => {
    const value = entry.lastModified === null ? Number.NaN : Date.parse(entry.lastModified);
    return Number.isNaN(value) ? Number.NEGATIVE_INFINITY : value;
  };
  return [...imports].sort(
    (a, b) => time(b) - time(a) || a.name.localeCompare(b.name, undefined, { sensitivity: 'base' }) || (a.fileKey < b.fileKey ? -1 : a.fileKey > b.fileKey ? 1 : 0),
  );
}

/**
 * @pre categories are the boot's categories, in listing order.
 * @post Returns the count of entry's components per category, in the categories' order, then any category
 *       they do not list; categories with no component are left out.
 */
export function categoryCounts(entry: Pick<ListingImport, 'components'>, categories: ReadonlyArray<ListingCategory>): CategoryCount[] {
  const counts = new Map<string, number>();
  for (const component of entry.components) {
    counts.set(component.category, (counts.get(component.category) ?? 0) + 1);
  }
  const labels = new Map(categories.map((category) => [category.key, category.label]));
  const order = [...categories.map((category) => category.key), ...[...counts.keys()].filter((key) => !labels.has(key))];
  return order.filter((key) => counts.has(key)).map((key) => ({ key, label: labels.get(key) ?? key, count: counts.get(key) ?? 0 }));
}

/**
 * @pre none.
 * @post Returns counts as one line, `6 modules · 2 globals`: each category's noun, singular for one; a
 *       category with no noun of its own reads with its label in lower case.
 */
export function countsLine(counts: ReadonlyArray<CategoryCount>): string {
  return counts
    .map(({ key, label, count }) => {
      const [one, many] = CATEGORY_NOUNS[key] ?? [label.toLowerCase(), label.toLowerCase()];
      return `${count} ${count === 1 ? one : many}`;
    })
    .join(' · ');
}

/**
 * @pre none.
 * @post Returns `N component(s)`.
 */
export function componentsLabel(count: number): string {
  return `${count} component${count === 1 ? '' : 's'}`;
}

/**
 * @pre locale and timeZone, when given, are valid for Intl; the pages leave them out, so the date reads in
 *      the browser's language and time zone.
 * @post Returns iso as a readable date and time (`Oct 22, 2026, 2:16 PM`), or '' when it is null or no date.
 */
export function formatChanged(iso: string | null, locale?: string, timeZone?: string): string {
  const time = iso === null ? Number.NaN : Date.parse(iso);
  if (Number.isNaN(time)) {
    return '';
  }
  return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', ...(timeZone !== undefined ? { timeZone } : {}) }).format(time);
}
