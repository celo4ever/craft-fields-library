/// <reference types="vite/client" />
/**
 * Real data for the editor tests: the exported registry (schemas/controls.json), the exported component
 * manifests (schemas/manifests.json, MAN4), the shipped presets (src/components/<c>/presets/*.json) and the
 * PHP-generated conformance fixtures.
 */
import type { CanonicalContext } from '../../src/core/canonicalize';
import type { Bootstrap } from '../../src/types/api';
import type { Manifest, ManifestNode } from '../../src/types/manifest';
import type { Preset } from '../../src/types/preset';
import type { EditorRegistry } from '../../src/types/registry';
import type { Settings } from '../../src/types/settings';

const controlsGlob = import.meta.glob('../../../../schemas/controls.json', { eager: true, import: 'default' });
const controlsDisplayGlob = import.meta.glob('../../../../schemas/controls-display.json', { eager: true, import: 'default' });
const manifestsGlob = import.meta.glob('../../../../schemas/manifests.json', { eager: true, import: 'default' });
const presetFilesGlob = import.meta.glob('../../../../src/components/*/presets/*.json', { eager: true, import: 'default' });
const canonicalGlob = import.meta.glob('./fixtures/canonical-presets.json', { eager: true, import: 'default' });
const nodeClassesGlob = import.meta.glob('./fixtures/node-classes.json', { eager: true, import: 'default' });

/**
 * @pre the glob matched exactly one file.
 * @post Returns that file's parsed JSON; throws when it matched none.
 */
function only(glob: Record<string, unknown>, label: string): unknown {
  const value = Object.values(glob)[0];
  if (value === undefined) {
    throw new Error(`Test data missing: ${label}`);
  }
  return value;
}

/**
 * @pre raw is the parsed schemas/manifests.json payload (with optional groupSets table).
 * @post Returns handle -> manifest with every node's allowedGroupsSet hydrated back to allowedGroups.
 */
function hydrateManifests(raw: { groupSets?: ReadonlyArray<ReadonlyArray<string>>; components: Record<string, Manifest> }): Readonly<Record<string, Manifest>> {
  const sets = raw.groupSets;
  if (!sets) {
    return raw.components;
  }
  const expand = (nodes: ReadonlyArray<ManifestNode & { allowedGroupsSet?: number }>): ManifestNode[] =>
    nodes.map((node) => {
      const { allowedGroupsSet, children, ...rest } = node;
      const allowedGroups = allowedGroupsSet !== undefined ? (sets[allowedGroupsSet] ?? []) : node.allowedGroups;
      return { ...rest, allowedGroups, children: expand(children) } as ManifestNode;
    });
  return Object.fromEntries(
    Object.entries(raw.components).map(([handle, def]) => [
      handle,
      {
        ...def,
        variants: Object.fromEntries(
          Object.entries(def.variants).map(([vKey, variant]) => [vKey, { ...variant, nodes: expand(variant.nodes) }]),
        ),
      },
    ]),
  );
}

export const registry = {
  ...(only(controlsGlob, 'schemas/controls.json') as Record<string, unknown>),
  display: only(controlsDisplayGlob, 'schemas/controls-display.json'),
} as EditorRegistry;

/** Handle → manifest, as `fields-library/manifests/export` writes them (MAN4: `{version, registryHash, groupSets, components}`). */
export const manifests: Readonly<Record<string, Manifest>> = hydrateManifests(
  only(manifestsGlob, 'schemas/manifests.json') as { groupSets?: ReadonlyArray<ReadonlyArray<string>>; components: Record<string, Manifest> },
);

/**
 * @pre handle is a component of the manifests.
 * @post Returns its manifest; throws otherwise.
 */
export function manifest(handle: string): Manifest {
  const found = manifests[handle];
  if (found === undefined) {
    throw new Error(`No manifest '${handle}'.`);
  }
  return found;
}

/**
 * @pre component is known.
 * @post Returns the canonicalization context of component/variant against the real registry.
 */
export function ctxFor(component: string, variant: string): CanonicalContext {
  return { registry, manifest: manifest(component), variant };
}

/** A shipped preset file, as a Preset (API shape, without server-side fields). */
export interface ShippedPreset extends Preset {
  readonly file: string;
}

export const shippedPresets: ReadonlyArray<ShippedPreset> = Object.entries(presetFilesGlob)
  .map(([path, data]) => {
    const file = path.replace(/^.*src\/components\//, '');
    const raw = data as { component: string; handle: string; name: string; variant: string; uid: string; sortOrder?: number; isDefault?: boolean; settings: Settings };
    return {
      file,
      uid: raw.uid,
      component: raw.component,
      variant: raw.variant,
      handle: raw.handle,
      name: raw.name,
      isDefault: raw.isDefault === true,
      settingsVersion: 1,
      settings: raw.settings,
      sortOrder: raw.sortOrder ?? 0,
      source: 'default',
      shippedHash: null,
      modified: false,
      id: null,
      dateCreated: null,
      dateUpdated: null,
    } satisfies ShippedPreset;
  })
  .sort((a, b) => a.file.localeCompare(b.file));

/**
 * @pre component/handle names a shipped preset.
 * @post Returns it; throws otherwise.
 */
export function shipped(component: string, handle: string): ShippedPreset {
  const found = shippedPresets.find((p) => p.component === component && p.handle === handle);
  if (found === undefined) {
    throw new Error(`No shipped preset ${component}/${handle}.`);
  }
  return found;
}

/**
 * @pre preset is a shipped preset; ids name nodes of its variant.
 * @post Returns a copy of it whose nodes ids are hidden on every breakpoint, their other settings and the
 *       rest of the preset kept.
 */
export function withHidden(preset: ShippedPreset, ids: ReadonlyArray<string>): ShippedPreset {
  const nodes = { ...preset.settings.nodes };
  for (const id of ids) {
    nodes[id] = { ...nodes[id], style: { ...nodes[id]?.style, visibility: 'hidden' } };
  }
  return { ...preset, settings: { ...preset.settings, nodes } };
}

/**
 * @pre component is a shipped component; nodeId names a node of its variant.
 * @post Returns the component's manifest with that node allowing only textAlign and taking no background, so it
 *       has nothing to set under any state; the rest of the manifest kept.
 */
export function withPlainNode(component: string, variant: string, nodeId: string): Manifest {
  const def = manifest(component);
  const plain = (node: ManifestNode): ManifestNode => ({
    ...node,
    ...(node.id === nodeId ? { allowedGroups: ['textAlign'], background: false } : {}),
    children: node.children.map(plain),
  });
  const target = def.variants[variant];
  if (target === undefined) {
    throw new Error(`No variant ${component}/${variant}.`);
  }
  return { ...def, variants: { ...def.variants, [variant]: { ...target, nodes: target.nodes.map(plain) } } };
}

/** One PHP SettingsValidator case. */
export interface CanonicalCase {
  readonly name: string;
  readonly component: string;
  readonly variant: string;
  readonly input: unknown;
  readonly expected: Settings;
}

/** One PHP SettingsValidator case on settings no shipped preset holds, of a shipped component or of the demo one whose manifest it carries. */
export interface SyntheticCanonicalCase extends CanonicalCase {
  readonly manifest: Manifest | null;
}

/** Settings PHP SettingsValidator refuses, with the one error it gives. */
export interface RefusalCase {
  readonly name: string;
  readonly component: string;
  readonly variant: string;
  readonly manifest: Manifest | null;
  readonly input: unknown;
  readonly error: { readonly path: string; readonly code: string; readonly message: string };
}

/** PHP SettingsForm: the lists of the settings shape, in canonical order. */
export interface SettingsFormFixture {
  readonly sections: ReadonlyArray<string>;
  readonly nodeKeys: ReadonlyArray<string>;
  readonly bgSlots: ReadonlyArray<string>;
}

const canonicalFixture = only(canonicalGlob, 'fixtures/canonical-presets.json') as {
  form: SettingsFormFixture;
  cases: CanonicalCase[];
  synthetic: SyntheticCanonicalCase[];
  refusals: RefusalCase[];
};

export const settingsForm = canonicalFixture.form;

export const canonicalCases = canonicalFixture.cases;

export const syntheticCanonicalCases = canonicalFixture.synthetic;

export const refusalCases = canonicalFixture.refusals;

/** One PHP NodeClasses case. */
export interface NodeClassCase {
  readonly preset: string;
  readonly component: string;
  readonly variant: string;
  readonly kind: 'shipped' | 'unref';
  readonly node: string;
  readonly ref: string | null;
  readonly classes: string;
}

/**
 * One PHP NodeClasses case on settings no shipped preset holds: the classes of every node of the variant, of a
 * shipped component or of the demo one whose manifest it carries.
 */
export interface SyntheticNodeClassCase {
  readonly name: string;
  readonly component: string;
  readonly variant: string;
  readonly manifest: Manifest | null;
  readonly settings: Settings;
  /** Each node's classes and the tag it renders with (PHP `NodeClasses::tag()`, P12). */
  readonly nodes: ReadonlyArray<{ readonly node: string; readonly ref: string | null; readonly classes: string; readonly tag: string | null }>;
}

/** The nodes of one variant whose tag a preset may choose (PHP `ComponentDefinition::tagChoices()`, P12). */
export interface TagChoiceCase {
  readonly component: string;
  readonly variant: string;
  readonly choosable: ReadonlyArray<string>;
}

const nodeClassesFixture = only(nodeClassesGlob, 'fixtures/node-classes.json') as { cases: NodeClassCase[]; synthetic: SyntheticNodeClassCase[]; tags: TagChoiceCase[] };

export const nodeClassCases = nodeClassesFixture.cases;

export const syntheticNodeClassCases = nodeClassesFixture.synthetic;

export const tagChoiceCases = nodeClassesFixture.tags;

/** The demo components (PHP `tests/Editor/Support/ParityManifests`) whose manifests the fixtures' cases carry, by handle. */
export const demoManifests: Readonly<Record<string, Manifest>> = Object.fromEntries(
  [...syntheticNodeClassCases, ...syntheticCanonicalCases, ...refusalCases].flatMap((c) => (c.manifest === null ? [] : [[c.component, c.manifest] as const])),
);

/**
 * @pre of is a component of the manifests.
 * @post Returns the bootstrap's refRoots for of, as `EditorBootstrap::refRoots()` builds them: for every component its
 *       nodes' styleRef (any variant) or its refs name, the root node id of each of that component's variants.
 */
export function refRootsOf(of: Manifest): Record<string, Record<string, string>> {
  const referenced = new Set<string>();
  const walk = (nodes: ReadonlyArray<ManifestNode>): void => {
    for (const node of nodes) {
      for (const handle of node.styleRef ?? []) {
        referenced.add(handle);
      }
      walk(node.children);
    }
  };
  for (const variant of Object.values(of.variants)) {
    walk(variant.nodes);
  }
  for (const ref of Object.values(of.refs)) {
    referenced.add(ref.component);
  }
  return Object.fromEntries(
    [...referenced].filter((handle) => manifests[handle] !== undefined).map((handle) => [handle, Object.fromEntries(Object.entries(manifest(handle).variants).map(([name, variant]) => [name, variant.nodes[0]!.id]))]),
  );
}

/**
 * @pre preset is a shipped preset of a known component.
 * @post Returns a bootstrap for editing preset, with the given overrides.
 */
export function bootFor(preset: Preset, overrides: Partial<Bootstrap> = {}): Bootstrap {
  return {
    registry,
    manifest: manifest(preset.component),
    presets: shippedPresets.filter((p) => p.component === preset.component),
    refRoots: refRootsOf(manifest(preset.component)),
    preset: { ...preset, version: '2026-10-15T10:00:00+00:00' },
    brand: { vars: { '--fl-primary-500': '#4000ff' }, fonts: [] },
    canEdit: true,
    urls: {
      api: 'https://cp.test/admin/fields-library/api',
      preview: 'https://cp.test/admin/fields-library/preview',
      cp: 'https://cp.test/admin/fields-library',
      assetsModal: '',
    },
    csrfTokenName: 'CRAFT_CSRF_TOKEN',
    csrfToken: 'token-123',
    version: 1,
    ...overrides,
  };
}
