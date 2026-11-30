/**
 * Pure listing logic of the presets pages (P4-CONTRACTS §7.1, §0.2.17): URLs, the layout per component
 * (grid E88, styles list E89, section grouping E91), the blocks of what came from Figma, review lookup and filtering.
 */
import { buildUrl } from '../api/http';
import type { Preset } from '../types/preset';
import type { ComponentGroup, ListingComponent, ListingManifest, ListingUrls, PresetUsage, ReviewFilter, ReviewRow, StyleOrigin, StyleOrigins } from './types';

/** How a component's presets are listed. */
export type ListingLayout = 'grid' | 'list' | 'sections';

/**
 * The section grouping (E91): the option the groups follow. A heading shows only with text, so no preset hides it
 * by design (plugin schema 2.17.0) and the listing does not split by it.
 */
export const SECTION_GROUPING = { component: 'section', node: 'section' } as const;

/**
 * The Section grid's groups: «Band», a Section whose root paints a background of its own (a Background tone other than
 * Page, or a colour with no tone), and «Default», every other one (the page's own background, a Sticky bar's white
 * included, since it declares the Page tone).
 */
export const SECTION_GROUPS: ReadonlyArray<{ readonly key: 'default' | 'band'; readonly label: string }> = [
  { key: 'default', label: 'Default' },
  { key: 'band', label: 'Band' },
];

/**
 * @pre cp is the plugin's CP URL (`fields-library`, the editor's `urls.cp`), possibly in Craft's `?p=` form.
 * @post Returns the presets index URL under it (`fields-library/presets`), in the same form.
 */
export function presetsUrl(cp: string): string {
  return buildUrl(cp, 'presets');
}

/**
 * @pre urls.presets is the presets index URL.
 * @post Returns the URL of component's preset grid.
 */
export function componentUrl(urls: Pick<ListingUrls, 'presets'>, component: string): string {
  return buildUrl(urls.presets, encodeURIComponent(component));
}

/**
 * @pre urls.presets is the presets index URL.
 * @post Returns the editor URL of preset uid of component (§7.1).
 */
export function editorUrl(urls: Pick<ListingUrls, 'presets'>, component: string, uid: string): string {
  return buildUrl(urls.presets, `${encodeURIComponent(component)}/${encodeURIComponent(uid)}`);
}

/**
 * @pre urls.presets is the presets index URL.
 * @post Returns the create page URL of component, with the variant and from queries when given.
 */
export function newPresetUrl(urls: Pick<ListingUrls, 'presets'>, component: string, query: { variant?: string | null; from?: string | null } = {}): string {
  return buildUrl(urls.presets, `${encodeURIComponent(component)}/new`, { variant: query.variant ?? null, from: query.from ?? null });
}

/**
 * @pre previewBase is the `fields-library/preview` URL.
 * @post Returns the preview document URL of preset uid (`GET preview/<uid>`), with query merged in.
 */
export function previewUrl(previewBase: string, uid: string, query: Readonly<Record<string, string | number | null>> = {}): string {
  return buildUrl(previewBase, encodeURIComponent(uid), query);
}

/**
 * @pre none.
 * @post Returns 'list' for the styles category (E89), 'sections' for the section component (E91), else
 *       'grid' (E88).
 */
export function listingLayout(manifest: Pick<ListingManifest, 'handle' | 'category'>): ListingLayout {
  if (manifest.category === 'styles') {
    return 'list';
  }
  return manifest.handle === SECTION_GROUPING.component ? 'sections' : 'grid';
}

/**
 * @pre none.
 * @post Returns true when variant renders one element (its listing `element`: a button or link style with its icon,
 *       P13; a single root node in a listing served before it): its thumbnail is the unscaled element, not a scaled
 *       page.
 */
export function isSingleNode(manifest: Pick<ListingManifest, 'variants'>, variant: string): boolean {
  const found = manifest.variants.find((v) => v.name === variant);
  return found?.element ?? (found?.nodes ?? 2) <= 1;
}

/**
 * @pre none.
 * @post Returns the label of variant, or the variant name.
 */
export function variantLabel(manifest: Pick<ListingManifest, 'variants'>, variant: string): string {
  return manifest.variants.find((v) => v.name === variant)?.label ?? variant;
}

/**
 * @pre none.
 * @post Returns presets ordered by sortOrder, then name, then handle (a new array).
 */
export function sortPresets<P extends Pick<Preset, 'sortOrder' | 'name' | 'handle'>>(presets: ReadonlyArray<P>): P[] {
  return [...presets].sort((a, b) => a.sortOrder - b.sortOrder || a.name.localeCompare(b.name) || a.handle.localeCompare(b.handle));
}

/** One group of the section listing. */
export interface PresetGroup<P> {
  readonly key: string;
  readonly label: string;
  readonly presets: P[];
}

/**
 * @pre preset is a Section preset; group names a style group of its root.
 * @post Returns the base value of that group on its root, undefined when it sets none.
 */
function rootValue(preset: Pick<Preset, 'settings'>, group: string): string | undefined {
  const value: unknown = preset.settings.nodes[SECTION_GROUPING.node]?.style?.[group];
  if (typeof value === 'string') {
    return value;
  }
  const base = typeof value === 'object' && value !== null ? (value as Record<string, unknown>).base : undefined;
  return typeof base === 'string' ? base : undefined;
}

/**
 * @pre preset is a Section preset.
 * @post Returns whether it is a band (SECTION_GROUPS): its root sets a Background tone other than Page, or a background
 *       colour and no tone.
 */
function isBand(preset: Pick<Preset, 'settings'>): boolean {
  const ground = rootValue(preset, 'ground');
  return ground !== undefined ? ground !== 'page' : rootValue(preset, 'bgColor') !== undefined;
}

/**
 * @pre none.
 * @post Returns the presets of the manifest's first variant in SECTION_GROUPS (Default, then Band), then the presets of
 *       each other variant in a group of their own, labelled by the variant; empty groups are left out.
 */
export function sectionGroups<P extends Pick<Preset, 'settings' | 'sortOrder' | 'name' | 'handle' | 'variant'>>(
  presets: ReadonlyArray<P>,
  manifest: Pick<ListingManifest, 'variants'>,
): Array<PresetGroup<P>> {
  const first = manifest.variants[0]?.name;
  const groups = new Map<string, PresetGroup<P>>(SECTION_GROUPS.map((group) => [group.key, { key: group.key, label: group.label, presets: [] }]));
  const others = new Map<string, PresetGroup<P>>();
  for (const variant of manifest.variants.slice(1)) {
    others.set(variant.name, { key: `variant:${variant.name}`, label: variant.label, presets: [] });
  }
  for (const preset of sortPresets(presets)) {
    const other = preset.variant !== first ? others.get(preset.variant) : undefined;
    if (other !== undefined) {
      other.presets.push(preset);
      continue;
    }
    groups.get(isBand(preset) ? 'band' : 'default')?.presets.push(preset);
  }
  return [...groups.values(), ...others.values()].filter((group) => group.presets.length > 0);
}

/**
 * @pre none.
 * @post Returns the components in order, each followed by an entry for each of its layer variants (a popup), listed
 *       apart: named, drawn, counted and previewed as the layer, its `variant` set and no layers of its own.
 */
export function listedEntries(components: ReadonlyArray<ListingComponent>): ListingComponent[] {
  return components.flatMap((item) => [
    item,
    ...(item.layers ?? []).map((layer) => ({ ...item, name: layer.label, icon: layer.icon, presetCount: layer.presetCount, preview: layer.preview, openReviews: 0, layers: [], variant: layer.name })),
  ]);
}

/**
 * @pre none.
 * @post Returns the presets the grid of a component lists: those of the layer variant when it lists one, else those of
 *       every variant the manifest does not draw on a layer (a layer's are listed apart).
 */
export function listedPresets<P extends Pick<Preset, 'variant'>>(presets: ReadonlyArray<P>, manifest: Pick<ListingManifest, 'variants'>, variant: string | null | undefined): P[] {
  const layers = new Set(manifest.variants.filter((v) => v.layer === true).map((v) => v.name));
  return presets.filter((preset) => (variant ? preset.variant === variant : !layers.has(preset.variant)));
}

/**
 * @pre none.
 * @post Returns a preset card's usage badge: where content uses it (one or two titles, else how many places), else
 *       which presets reference it (one or two names, else how many), with the whole list as its title; null when
 *       nothing uses it.
 */
export function usageBadge(usage: PresetUsage | undefined): { text: string; title: string } | null {
  const list = (names: ReadonlyArray<string>, one: string, many: string): string => (names.length <= 2 ? names.join(', ') : `${names.length} ${names.length === 1 ? one : many}`);
  if (usage === undefined || (usage.places.length === 0 && usage.presets.length === 0)) {
    return null;
  }
  const parts = [
    ...(usage.places.length > 0 ? [`Used on ${usage.places.join(', ')}`] : []),
    ...(usage.presets.length > 0 ? [`Used by the preset${usage.presets.length === 1 ? '' : 's'} ${usage.presets.join(', ')}`] : []),
  ];
  return { text: usage.places.length > 0 ? list(usage.places, 'place', 'places') : list(usage.presets, 'preset', 'presets'), title: parts.join('. ') };
}

/**
 * @pre none.
 * @post Returns the review of preset uid, or null.
 */
export function reviewOf(reviews: ReadonlyArray<ReviewRow>, uid: string): ReviewRow | null {
  return reviews.find((review) => review.presetUid === uid) ?? null;
}

/**
 * @pre none.
 * @post Returns whether a preset whose review is review passes filter: all; open or resolved (that
 *       status); none (no review at all).
 */
export function passesReviewFilter(review: ReviewRow | null, filter: ReviewFilter): boolean {
  switch (filter) {
    case 'all':
      return true;
    case 'none':
      return review === null;
    default:
      return review?.status === filter;
  }
}

/**
 * @pre none.
 * @post Returns presets whose name or handle contains query (case-insensitive, trimmed); all for ''.
 */
export function searchPresets<P extends Pick<Preset, 'name' | 'handle'>>(presets: ReadonlyArray<P>, query: string): P[] {
  const needle = query.trim().toLowerCase();
  return needle === '' ? [...presets] : presets.filter((p) => p.name.toLowerCase().includes(needle) || p.handle.toLowerCase().includes(needle));
}

/**
 * @pre none.
 * @post Returns the block item is listed in: its boot's group; in a boot from before the groups, imported for an
 *       import and library for any other.
 */
export function groupOf(item: Pick<ListingComponent, 'group' | 'import'>): ComponentGroup {
  return item.group ?? (item.import !== null ? 'imported' : 'library');
}

/**
 * @pre origins maps a preset's uid to the Figma file figma/styles made it from (the boot's styleOrigins).
 * @post Returns the presets that came from no Figma file in one unlabelled group, then one group per Figma file,
 *       «Imported · <file name>», by file name; each sorted as sortPresets() sorts. The unlabelled group is left out
 *       only when every preset came from a file.
 */
export function originGroups<P extends Pick<Preset, 'uid' | 'sortOrder' | 'name' | 'handle'>>(presets: ReadonlyArray<P>, origins: StyleOrigins): Array<PresetGroup<P>> {
  const known: Readonly<Record<string, StyleOrigin>> = Array.isArray(origins) ? {} : (origins as Readonly<Record<string, StyleOrigin>>);
  const files = new Map<string, { name: string; presets: P[] }>();
  for (const preset of presets) {
    const origin = known[preset.uid];
    if (origin !== undefined) {
      const file = files.get(origin.fileKey) ?? { name: origin.fileName, presets: [] };
      file.presets.push(preset);
      files.set(origin.fileKey, file);
    }
  }
  const library = presets.filter((preset) => known[preset.uid] === undefined);
  const imported = [...files.entries()]
    .sort(([keyA, a], [keyB, b]) => a.name.localeCompare(b.name) || keyA.localeCompare(keyB))
    .map(([key, file]) => ({ key: `imported:${key}`, label: `Imported · ${file.name}`, presets: sortPresets(file.presets) }));

  return library.length > 0 || imported.length === 0 ? [{ key: '', label: '', presets: sortPresets(library) }, ...imported] : imported;
}
