/**
 * Listing boot payloads for the presets page tests, built from the real manifests and shipped presets the
 * way PresetsCpController::boot() builds them.
 */
import { PHRASING_TAGS } from '../../src/core/manifest';
import { manifests, shippedPresets } from '../core/support';
import type { ListingBoot, ListingComponent, ListingImport, ListingManifest, ReviewRow } from '../../src/presets/types';
import type { Preset } from '../../src/types/preset';

export const URLS = {
  api: 'https://cp.test/admin/fields-library/api',
  preview: 'https://cp.test/admin/fields-library/preview',
  cp: 'https://cp.test/admin/fields-library',
  presets: 'https://cp.test/admin/fields-library/presets',
  imports: 'https://cp.test/admin/fields-library/imports',
} as const;

const CATEGORY_ORDER = ['modules', 'sections', 'globals', 'styles'];

/**
 * @pre handle is a known component.
 * @post Returns its listing manifest (variants with node counts, toggles, options).
 */
export function listingManifest(handle: string): ListingManifest {
  const m = manifests[handle]!;
  // As PresetsCpController lists them: every node, and whether they render one element (one root, every node
  // phrasing, P13).
  type Tree = ReadonlyArray<{ readonly tag: string; readonly children: Tree }>;
  const count = (nodes: Tree): number => nodes.reduce((sum, node) => sum + 1 + count(node.children), 0);
  const phrasing = (nodes: Tree): boolean => nodes.every((node) => PHRASING_TAGS.includes(node.tag) && phrasing(node.children));
  return {
    handle: m.handle,
    name: m.name,
    category: m.category,
    variants: Object.entries(m.variants).map(([name, def]) => ({ name, label: def.label, nodes: count(def.nodes), element: def.nodes.length === 1 && phrasing(def.nodes), layer: def.layer === true })),
    toggles: m.toggles,
    options: m.options,
  };
}

/**
 * @pre none.
 * @post Returns the shipped presets of component as API presets with a version, in sortOrder order.
 */
export function presetsOf(component: string): Preset[] {
  return shippedPresets
    .filter((p) => p.component === component)
    .map((p, i) => ({ ...p, id: i + 1, dateUpdated: '2026-10-14 10:00:00', version: '2026-10-14T10:00:00+00:00' }))
    .sort((a, b) => a.sortOrder - b.sortOrder || a.name.localeCompare(b.name));
}

/**
 * @pre none.
 * @post Returns the listing boot of the index (component null) or of component's grid, with reviews.
 */
export function listingBoot(component: string | null, overrides: Partial<ListingBoot> = {}, reviews: ReviewRow[] = []): ListingBoot {
  const components: ListingComponent[] = Object.values(manifests).map((m) => {
    const lm = listingManifest(m.handle);
    return {
      handle: m.handle,
      name: m.name,
      category: m.category,
      icon: m.icon,
      variants: lm.variants,
      // As PresetsCpController lists them: a layer variant apart, its presets counted apart.
      layers: Object.entries(m.variants).filter(([, def]) => def.layer === true).map(([name, def]) => ({
        name,
        label: def.label,
        icon: def.icon ?? m.icon,
        presetCount: shippedPresets.filter((p) => p.component === m.handle && p.variant === name).length,
        preview: null,
      })),
      presetCount: shippedPresets.filter((p) => p.component === m.handle && m.variants[p.variant]?.layer !== true).length,
      openReviews: reviews.filter((r) => r.status === 'open' && r.component === m.handle).length,
      import: null,
      group: 'library',
      origin: null,
    };
  });
  const categories = CATEGORY_ORDER.filter((key) => components.some((c) => c.category === key)).map((key) => ({ key, label: key[0]!.toUpperCase() + key.slice(1) }));
  return {
    version: 1,
    page: component === null ? 'index' : 'component',
    component,
    canEdit: true,
    urls: URLS,
    csrfTokenName: 'CRAFT_CSRF_TOKEN',
    csrfToken: 'token-123',
    categories,
    components,
    manifest: component === null ? null : listingManifest(component),
    presets: component === null ? [] : presetsOf(component),
    reviews: component === null ? reviews.filter((r) => r.status === 'open') : reviews.filter((r) => r.component === component),
    section: 'presets',
    import: null,
    imports: [],
    ...overrides,
  };
}

/** The installed Ilumnia imports' Figma file. */
export const ILUMNIA = 'aBO6tKTGKPyZFnKAWRG9Vn';

/** An imported component as a test declares it. */
export interface ImportedFixture {
  readonly handle: string;
  readonly name: string;
  readonly category: string;
  readonly nodeId: string;
  readonly presetCount?: number;
  readonly openReviews?: number;
}

/** A Figma file's import as a test declares it. */
export interface ImportFixture {
  readonly fileKey: string;
  readonly name: string;
  readonly lastModified: string | null;
  readonly components: ReadonlyArray<ImportedFixture>;
}

/** The site's Ilumnia import: six modules and two globals of one file. */
export const ILUMNIA_IMPORT: ImportFixture = {
  fileKey: ILUMNIA,
  name: 'Ilumnia Duplicate claude code',
  lastModified: '2026-10-22T14:16:43Z',
  components: [
    { handle: 'ilumnia-about', name: 'About the studio', category: 'modules', nodeId: '2095:4100' },
    { handle: 'ilumnia-footer', name: 'Footer', category: 'globals', nodeId: '244:510' },
    { handle: 'ilumnia-hero', name: 'Hero', category: 'modules', nodeId: '251:917', presetCount: 3, openReviews: 1 },
    { handle: 'ilumnia-intro', name: 'Studio introduction', category: 'modules', nodeId: '2085:4007' },
    { handle: 'ilumnia-nav', name: 'Header', category: 'globals', nodeId: '60:8481' },
    { handle: 'ilumnia-pricing', name: 'Pricing', category: 'modules', nodeId: '2097:4111' },
    { handle: 'ilumnia-services', name: 'Services', category: 'modules', nodeId: '2087:4348' },
    { handle: 'ilumnia-steps', name: 'Steps', category: 'modules', nodeId: '291:1214' },
  ],
};

/** The installed Home imports' Figma file, the plugin's own, whose imports the import line's pins hold. */
export const HOME = '8VW2gunA28l3ZGMtMl1Y9X';

/** The site's Home import: four modules and two globals of one file, as the pins name them. */
export const HOME_IMPORT: ImportFixture = {
  fileKey: HOME,
  name: 'Fields Library — Editor style guide',
  lastModified: '2026-11-15T14:08:37Z',
  components: [
    { handle: 'home-closing-cta', name: 'Closing CTA', category: 'modules', nodeId: '99:111' },
    { handle: 'home-entries', name: 'Entries showcase', category: 'modules', nodeId: '93:38' },
    { handle: 'home-footer', name: 'Footer #footer', category: 'globals', nodeId: '90:21' },
    { handle: 'home-hero', name: 'Hero', category: 'modules', nodeId: '92:30', presetCount: 3, openReviews: 1 },
    { handle: 'home-nav', name: 'Navigation / Header #nav', category: 'globals', nodeId: '90:13' },
    { handle: 'home-teaser', name: 'Dark teaser', category: 'modules', nodeId: '96:40' },
  ],
};

/**
 * @pre boot is a listingBoot(); files declare imports whose handles are not library components.
 * @post Returns boot with each file's components added as imported components (one variant, their preset
 *       and open review counts) and the files as its imports, in the given order, as
 *       PresetsCpController::boot() lists them.
 */
export function withImports(boot: ListingBoot, files: ReadonlyArray<ImportFixture>): ListingBoot {
  const components: ListingComponent[] = files.flatMap((file) =>
    file.components.map((c) => ({
      handle: c.handle,
      name: c.name,
      category: c.category,
      icon: 'puzzle',
      variants: [{ name: 'default', label: 'Default', nodes: 5 }],
      presetCount: c.presetCount ?? 1,
      openReviews: c.openReviews ?? 0,
      import: file.fileKey,
      group: 'imported',
      origin: { fileKey: file.fileKey, fileName: file.name, detached: false },
    })),
  );
  const imports: ListingImport[] = files.map((file) => ({
    fileKey: file.fileKey,
    name: file.name,
    lastModified: file.lastModified,
    components: file.components.map((c) => ({ handle: c.handle, nodeId: c.nodeId, category: c.category })),
    openReviews: file.components.reduce((sum, c) => sum + (c.openReviews ?? 0), 0),
  }));
  return { ...boot, components: [...boot.components, ...components], imports };
}

/**
 * @pre preset is a shipped preset.
 * @post Returns a review row of it.
 */
export function reviewFor(preset: Preset, status: 'open' | 'resolved', note: string | null = null): ReviewRow {
  return {
    presetUid: preset.uid,
    status,
    note,
    userId: 1,
    userName: 'Admin',
    dateCreated: '2026-10-15T10:00:00+00:00',
    dateUpdated: '2026-10-15T10:00:00+00:00',
    component: preset.component,
    handle: preset.handle,
    presetName: preset.name,
  };
}
