import { defineStore } from 'pinia';
import { computed, markRaw, shallowRef } from 'vue';
import { type ApiClient, createApiClient } from '../api/client';
import type { FetchLike } from '../api/http';
import { type ItemLookup, itemLookup } from '../core/itemHover';
import { fieldLookup, focusHolders } from '../core/formStates';
import { editorFor, referencedComponents, variantNames, variantNodes } from '../core/manifest';
import type { VisibilityContext } from '../core/visibleWhen';
import { gridUrl, type ImportMap, inSection, presetEditorUrl, type SectionUrls, sectionUrls } from '../presets/imports';
import { buildUrl } from '../api/http';
import type { Bootstrap, BrandBoot, BootUrls, EditorContext, EditorLine, FormChoice, FormPlacement, Result } from '../types/api';
import type { FlatNode, Manifest, VariantEditorView } from '../types/manifest';
import type { Preset } from '../types/preset';
import type { StyleOrigins } from '../presets/types';
import type { Display, EditorRegistry } from '../types/registry';

/** Options of `init()`: a fetch for the API client (tests), or a ready client. */
export interface BootInitOptions {
  readonly fetch?: FetchLike;
  readonly api?: ApiClient;
}

/**
 * @pre none.
 * @post Returns display with every missing part empty: the breakpoints, values, groups, bgSlots,
 *       stateSections, stateTriggers and sectionLayout maps, and the sectionOverrides list. The registry's display holds
 *       the widths of every breakpoint (`Registry::readDisplay()` refuses one without them).
 */
export function completeDisplay(display: Partial<Display> | undefined): Display {
  return {
    breakpoints: display?.breakpoints ?? {},
    values: display?.values ?? {},
    groups: display?.groups ?? {},
    sectionOverrides: display?.sectionOverrides ?? [],
    bgSlots: display?.bgSlots ?? {},
    stateSections: display?.stateSections ?? {},
    stateTriggers: display?.stateTriggers ?? {},
    sectionLayout: display?.sectionLayout ?? {},
  };
}

/**
 * The bootstrap data (API1) and the presets the editor knows (P4 §5.1): registry, display, manifest,
 * brand, canEdit, URLs and the API client. Read-only for every other module.
 *
 * @pre a Pinia instance is active; init() runs before any getter other than `ready` is read.
 * @post Returns the boot store of that Pinia instance.
 */
export const useBootStore = defineStore('fl-boot', () => {
  const data = shallowRef<Bootstrap | null>(null);
  const client = shallowRef<ApiClient | null>(null);
  const presetMap = shallowRef<ReadonlyMap<string, ReadonlyArray<Preset>>>(new Map());
  const pending = new Map<string, Promise<Result<Preset[]>>>();

  /**
   * @pre none.
   * @post Returns the bootstrap; throws when init() has not run.
   */
  function required(): Bootstrap {
    if (data.value === null) {
      throw new Error('The boot store is used before init().');
    }
    return data.value;
  }

  const ready = computed(() => data.value !== null);
  const registry = computed<EditorRegistry>(() => required().registry);
  const display = computed<Display>(() => completeDisplay(required().display ?? required().registry.display));
  const manifest = computed<Manifest>(() => required().manifest);
  const brand = computed<BrandBoot>(() => required().brand);
  const canEdit = computed<boolean>(() => required().canEdit === true);
  const urls = computed<BootUrls>(() => required().urls);
  const component = computed<string>(() => required().manifest.handle);
  const preset = computed<Preset | null>(() => required().preset ?? null);
  const variant = computed<string>(() => preset.value?.variant ?? variantNames(manifest.value)[0] ?? '');
  const nodes = computed<ReadonlyArray<FlatNode>>(() => variantNodes(manifest.value, variant.value));
  const editorView = computed<VariantEditorView>(() => editorFor(manifest.value, variant.value));
  const allPresets = computed<ReadonlyArray<Preset>>(() => [...presetMap.value.values()].flat());
  const importedFrom = computed<ImportMap>(() => required().importedFrom ?? {});
  const styleOrigins = computed<StyleOrigins>(() => required().styleOrigins ?? {});
  const line = computed<EditorLine | null>(() => required().line ?? null);
  const forms = computed<ReadonlyArray<FormChoice>>(() => required().forms ?? []);
  const formPlacement = computed<FormPlacement | null>(() => required().formPlacement ?? null);
  const context = computed<EditorContext | null>(() => required().context ?? null);
  const sections = computed<SectionUrls>(() => sectionUrls(urls.value.cp, urls.value.imports));
  const indexUrl = computed<string>(() => gridUrl(sections.value, inSection(importedFrom.value, component.value)));
  const nodeMap = computed<ReadonlyMap<string, FlatNode>>(() => new Map(nodes.value.map((flat) => [flat.id, flat])));
  const visibility = computed<VisibilityContext>(() => ({
    registry: registry.value,
    parentOf: (id: string) => nodeMap.value.get(id)?.parent ?? null,
    declaredDisplay: (id: string) => nodeMap.value.get(id)?.display ?? null,
  }));
  const itemOfNode = computed<ItemLookup>(() => itemLookup(nodes.value));
  const fieldOfNode = computed<ItemLookup>(() => fieldLookup(nodes.value));
  const focusHolderIds = computed<ReadonlySet<string>>(() => focusHolders(nodes.value));

  /**
   * @pre none.
   * @post Returns the node `id` of the edited variant, or null.
   */
  function node(id: string): FlatNode | null {
    return nodeMap.value.get(id) ?? null;
  }

  /**
   * @pre none.
   * @post Returns the item node `id` is in (the closest node above it the manifest marks `item`, P10), or null.
   */
  function itemOf(id: string): string | null {
    return itemOfNode.value(id);
  }

  /**
   * @pre none.
   * @post Returns the form field node `id` is in (the closest node above it the manifest marks `field`), or null.
   */
  function fieldOf(id: string): string | null {
    return fieldOfNode.value(id);
  }

  /**
   * @pre none.
   * @post Returns whether node `id` takes no focus itself and holds an element that does: a box Focus inside fits.
   */
  function holdsFocus(id: string): boolean {
    return focusHolderIds.value.has(id);
  }

  /**
   * @pre none.
   * @post Returns the editor URL of preset uid of component name in that component's section (under its
   *       Figma file when the page's importedFrom names it, else under the presets index), built on `urls.cp`
   *       as Craft writes it (its path, or its `?p=` parameter).
   */
  function presetUrl(name: string, uid: string): string {
    return presetEditorUrl(sections.value, inSection(importedFrom.value, name), uid);
  }

  /**
   * @pre value is a context ('template:<uid>' or 'entry:<id>') and slot a slot of it.
   * @post Returns presetUrl(name, uid) opening that preset in that page, at that slot (docs/specs/PAGE-TEMPLATES.md §4.4).
   */
  function contextUrl(name: string, uid: string, value: string, slot: string): string {
    return buildUrl(presetUrl(name, uid), '', { context: value, slot });
  }

  /**
   * @pre none.
   * @post Returns the root node id of component's variant (its first node, the style node `StyleRefs::load()` reads):
   *       from the manifest for the edited component, else from the bootstrap's refRoots, for that variant or, when
   *       the component has no such variant, its first; null when neither knows the component.
   */
  function firstNodeId(name: string, variantName: string): string | null {
    if (name === component.value) {
      return variantNodes(manifest.value, variantName)[0]?.id ?? null;
    }
    const roots = required().refRoots?.[name];
    return roots === undefined ? null : (roots[variantName] ?? Object.values(roots)[0] ?? null);
  }

  /**
   * @pre boot is the bootstrap object (API1 data or the page's data-boot JSON).
   * @post The store holds boot; the API client is options.api or one built from boot's URLs and CSRF
   *       token (with options.fetch); the presets of boot's component and of its referenced components
   *       (boot.refPresets) are known.
   */
  function init(boot: Bootstrap, options: BootInitOptions = {}): void {
    data.value = markRaw(boot);
    client.value = markRaw(
      options.api ?? createApiClient({ urls: boot.urls, csrfToken: boot.csrfToken, ...(options.fetch !== undefined ? { fetch: options.fetch } : {}) }),
    );
    pending.clear();
    const map = new Map<string, ReadonlyArray<Preset>>();
    for (const [name, list] of Object.entries(boot.refPresets ?? {})) {
      map.set(name, Object.freeze([...list]));
    }
    map.set(boot.manifest.handle, Object.freeze([...boot.presets]));
    presetMap.value = map;
  }

  /**
   * @pre init() ran.
   * @post Returns the API client.
   */
  function api(): ApiClient {
    if (client.value === null) {
      throw new Error('The boot store is used before init().');
    }
    return client.value;
  }

  /**
   * @pre none.
   * @post Returns the known presets of component ([] when none were loaded).
   */
  function presetsOf(name: string): ReadonlyArray<Preset> {
    return presetMap.value.get(name) ?? [];
  }

  /**
   * @pre none.
   * @post component's known presets are list (replacing any previous list).
   */
  function setPresets(name: string, list: ReadonlyArray<Preset>): void {
    const next = new Map(presetMap.value);
    next.set(name, Object.freeze([...list]));
    presetMap.value = next;
  }

  /**
   * @pre none.
   * @post preset replaces the known preset with its uid in its component's list, or is appended; when it
   *       is the default, the other presets of its component lose the flag (one default per component).
   */
  function upsertPreset(updated: Preset): void {
    const list = presetsOf(updated.component).map((item) =>
      item.uid === updated.uid ? updated : updated.isDefault && item.isDefault ? { ...item, isDefault: false } : item,
    );
    setPresets(updated.component, list.some((item) => item.uid === updated.uid) ? list : [...list, updated]);
  }

  /**
   * @pre init() ran.
   * @post Resolves to the component's presets, fetched once (`GET api/presets?component=`) unless force;
   *       on success they are known (presetsOf). A failed fetch leaves the known list unchanged.
   */
  async function loadPresets(name: string, force = false): Promise<Result<Preset[]>> {
    if (!force && presetMap.value.has(name)) {
      return { ok: true, data: [...presetsOf(name)], warnings: [] };
    }
    let request = pending.get(name);
    if (request === undefined) {
      request = api().listPresets(name);
      pending.set(name, request);
    }
    const result = await request;
    pending.delete(name);
    if (result.ok) {
      setPresets(name, result.data);
    }
    return result;
  }

  /**
   * @pre init() ran.
   * @post Every component the edited variant references (node styleRef, manifest refs) has its presets
   *       loaded; resolves to the failed results (empty when all loaded).
   */
  async function loadReferencedPresets(): Promise<Array<Result<Preset[]>>> {
    const results = await Promise.all(referencedComponents(manifest.value, variant.value).map((name) => loadPresets(name)));
    return results.filter((result) => !result.ok);
  }

  return {
    data,
    ready,
    registry,
    display,
    manifest,
    brand,
    canEdit,
    urls,
    component,
    preset,
    variant,
    nodes,
    editorView,
    allPresets,
    styleOrigins,
    indexUrl,
    line,
    forms,
    formPlacement,
    context,
    visibility,
    node,
    itemOf,
    fieldOf,
    holdsFocus,
    presetUrl,
    contextUrl,
    firstNodeId,
    init,
    api,
    presetsOf,
    setPresets,
    upsertPreset,
    loadPresets,
    loadReferencedPresets,
  };
});

export type BootStore = ReturnType<typeof useBootStore>;
