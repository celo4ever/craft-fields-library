/**
 * The Brand page store (docs/specs/P4-BRAND.md §7, docs/specs/BRAND-TOKENS.md §2): the saved model and the draft the page
 * edits, dirty as their difference (so Recalculate marks dirty and only a successful save clears it, Q25), save with
 * the version check, and read-only (every edit is a no-op when canEdit is false); a Brand file saved, previewed and
 * loaded (docs/specs/P4-BRAND.md §9).
 */
import { defineStore } from 'pinia';
import { computed, ref } from 'vue';
import { recalculateSpacing } from './audits';
import type { BrandApi } from './api';
import { ensureFontVariants, fontFaces, fontLoads } from './css';
import { measureFallbacks } from './fontMetrics';
import { LIBRARY_MOTIONS } from './motions';
import { AUTO, MOTION_PERSONALITIES, RHYTHMS, motionBase, type MotionPersonalityId } from './motionValues';
import { pendingUrls } from './liveFrame';
import { BASE_STOP, LIBRARY_GROUPS, LIBRARY_RADIUS, LIBRARY_SPACING, LIBRARY_TEXT_STYLES, PRINCIPAL_FONT, RESERVED_COLORS, RESERVED_RADIUS, RESERVED_TEXT_STYLES, SECONDARY_FONT, customTokenSlug, fontOf, groundParts, groundValue, groupOf, groupSlug, isReservedSpacing, slugify, uniqueSlug } from './model';
import { STOP_NAMES, colorScale, normalizeHex } from './scale';
import type { BrandAsset, BrandData, BrandFile, BrandFont, BrandMark, BrandModel, BrandMotion, BrandTab, ColorGroup, GroundInk, GroundTone, MarkSpecimen, BrandTiming, MotionChoice, MotionValue, Provenance, TimingToken } from './types';
import type { ApiMessage } from '../types/api';
import { ErrorCode } from '../types/api';

/** A font file picked in Craft's asset selector but not saved yet. */
export interface PendingFile {
  readonly id: number;
  readonly label: string;
  readonly url: string | null;
}

/**
 * @pre value is JSON data.
 * @post Returns its JSON text with object keys sorted at every level and undefined members left out, so two
 *       equal models give the same text whatever their key order.
 */
export function sortedJson(value: unknown): string {
  const sort = (v: unknown): unknown => {
    if (Array.isArray(v)) {
      return v.map(sort);
    }
    if (typeof v === 'object' && v !== null) {
      return Object.fromEntries(
        Object.keys(v as Record<string, unknown>)
          .sort()
          .filter((k) => (v as Record<string, unknown>)[k] !== undefined)
          .map((k) => [k, sort((v as Record<string, unknown>)[k])]),
      );
    }
    return v;
  };
  return JSON.stringify(sort(value));
}

/**
 * @pre value is JSON data.
 * @post Returns a deep copy of it.
 */
function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T;
}

/**
 * @pre brand is a Brand model the server sent.
 * @post Returns a deep copy of it whose motionValues is an object: PHP sends an empty map as [], which would never
 *       compare equal to the {} an edit leaves once its last value is reset, keeping the page dirty.
 */
function received(brand: BrandModel): BrandModel {
  const copy = clone(brand);
  copy.motionValues = { ...copy.motionValues };
  return copy;
}

/**
 * @pre none.
 * @post Returns a new map of values without keys.
 */
function withoutValues(values: BrandModel['motionValues'], keys: ReadonlyArray<MotionValue>): BrandModel['motionValues'] {
  return Object.fromEntries(Object.entries(values).filter(([key]) => !keys.includes(key as MotionValue)));
}

/** A Brand file chosen to load and previewed by the server. */
export interface PendingBrandFile {
  readonly name: string;
  readonly file: unknown;
  readonly changes: ReadonlyArray<string>;
  readonly warnings: ReadonlyArray<ApiMessage>;
}

/**
 * @pre model is a Brand model; key a provenance key ('<kind>:<slug>').
 * @post Returns what the model holds of that token, compared draft against saved: a colour's hex, a colour group's
 *       stops, a text style, a spacing or radius value, the content width, a mark, the principal font; null when the
 *       model lacks it.
 */
function tokenOf(model: BrandModel, key: string): unknown {
  const [kind, slug] = key.split(':') as [string, string];
  switch (kind) {
    case 'color':
      return model.colors.find((c) => c.slug === slug)?.hex ?? null;
    case 'group':
      return model.colors.filter((c) => c.group === slug).map((c) => [c.slug, c.hex]);
    case 'textStyle':
      return model.textStyles.find((s) => s.slug === slug) ?? null;
    case 'spacing':
    case 'radius':
      return model[kind].find((e) => e.slug === slug)?.value ?? null;
    case 'layout':
      return model.layout.sectionMax;
    case 'mark':
      return model.marks.find((m) => m.slug === slug) ?? null;
    case 'font':
      return model.fonts.find((f) => f.slug === slug) ?? null;
    default:
      return null;
  }
}

/**
 * @pre model is the draft; saved the stored Brand; self the slug of the colour being named, or null for a new one.
 * @post Returns the slug a named colour the server has not stored takes from name: slugify(name) made unique among
 *       the draft's and the stored Brand's other colours, the library groups and the colours the controls offer
 *       beside the Brand's (RESERVED_COLORS, which the server refuses as a slug).
 */
function namedSlug(name: string, model: BrandModel, saved: BrandModel | null, self: string | null): string {
  const taken = [...model.colors, ...(saved?.colors ?? [])].map((c) => c.slug).filter((slug) => slug !== self);
  return uniqueSlug(slugify(name), [...taken, ...RESERVED_COLORS]);
}

/**
 * The Brand page store (Pinia setup store).
 *
 * @pre a Pinia is active; init() runs before any other action.
 * @post Returns the store: saved, draft, version, canEdit, assets, the specimens of the marks the Brand's source
 *       declares (marks), pending files, save status and messages, the active tab, dirty, and the actions below. Every
 *       edit goes through edit() (or an action built on it), which is a no-op while read-only; the draft is sent back
 *       whole, so what the page does not edit (the source, names, the declared marks) stays as it came.
 */
export const useBrandStore = defineStore('fl-brand', () => {
  const saved = ref<BrandModel | null>(null);
  const draft = ref<BrandModel | null>(null);
  const version = ref('');
  const canEdit = ref(false);
  /** True while a Figma load runs: the page takes no edit, since the load replaces the Brand it edits. */
  const busy = ref(false);
  /** Whether an edit is taken now: the page may edit and no Figma load runs. */
  const editable = computed(() => canEdit.value && !busy.value);
  const mayLink = ref(false);
  const assets = ref<Record<string, BrandAsset>>({});
  const marks = ref<Record<string, MarkSpecimen>>({});
  /** Where each token of the Brand's Figma file stands, as last saved ('<kind>:<slug>' → figma|edited). */
  const provenance = ref<Record<string, Provenance>>({});
  /** The font files picked but not saved, by font slug. */
  const pendingFiles = ref<Record<string, PendingFile>>({});
  const saving = ref(false);
  const errors = ref<ApiMessage[]>([]);
  const warnings = ref<ApiMessage[]>([]);
  const conflict = ref<BrandData | null>(null);
  const savedAt = ref<number | null>(null);
  const tab = ref<BrandTab>('colors');
  /** A Brand file chosen to load, previewed: its name, what it holds, what it changes and its warnings. */
  const pendingFile = ref<PendingBrandFile | null>(null);
  /** True while a Brand file is saved, previewed or loaded. */
  const transferring = ref(false);
  /** The name of the Brand file the stored Brand was last loaded from on this page, or null. */
  const loadedFrom = ref<string | null>(null);
  let api: BrandApi | null = null;

/**
 * @pre a and b are JSON-like values.
 * @post Returns true when a and b are structurally equal (plain object key order ignored, undefined members treated as
 *       absent, array order preserved), short-circuiting on the first difference without allocating JSON strings.
 */
function deepEqual(a: unknown, b: unknown): boolean {
  if (a === b) {
    return true;
  }
  if (Array.isArray(a) || Array.isArray(b)) {
    if (!Array.isArray(a) || !Array.isArray(b) || a.length !== b.length) {
      return false;
    }
    for (let i = 0; i < a.length; i++) {
      if (!deepEqual(a[i], b[i])) {
        return false;
      }
    }
    return true;
  }
  if (typeof a === 'object' && a !== null && typeof b === 'object' && b !== null) {
    const objA = a as Record<string, unknown>;
    const objB = b as Record<string, unknown>;
    const keysA = Object.keys(objA).filter((k) => objA[k] !== undefined);
    const keysB = Object.keys(objB).filter((k) => objB[k] !== undefined);
    if (keysA.length !== keysB.length) {
      return false;
    }
    for (const key of keysA) {
      if (!Object.hasOwn(objB, key) || !deepEqual(objA[key], objB[key])) {
        return false;
      }
    }
    return true;
  }
  return false;
}

/** True while the draft differs from the last saved model. */
  const dirty = computed(() => saved.value !== null && draft.value !== null && !deepEqual(draft.value, saved.value));

  /**
   * @pre data is the boot or GET api/brand data; client performs the requests.
   * @post saved and draft hold copies of data.brand; version, canEdit and assets are set; messages cleared.
   */
  function init(data: BrandData, client: BrandApi): void {
    api = client;
    load(data);
    errors.value = [];
    warnings.value = [];
    conflict.value = null;
    void ensureFontVariants();
  }

  /**
   * @pre data is GET/POST api/brand data.
   * @post saved and draft are copies of data.brand, version and canEdit follow it, assets gain its assets, the
   *       text marks are its marks, and no file is pending.
   */
  function load(data: BrandData): void {
    saved.value = received(data.brand);
    draft.value = received(data.brand);
    version.value = data.version;
    canEdit.value = data.canEdit;
    mayLink.value = data.mayLink ?? false;
    assets.value = { ...assets.value, ...(data.assets ?? {}) };
    marks.value = { ...(data.marks ?? {}) };
    provenance.value = { ...(data.provenance ?? {}) };
    pendingFiles.value = {};
  }

  /**
   * @pre key is a provenance key ('<kind>:<slug>').
   * @post Returns whether the draft draws that token otherwise than the saved Brand: an unsaved change of it.
   */
  function changed(key: string): boolean {
    return saved.value !== null && draft.value !== null && !deepEqual(tokenOf(draft.value, key), tokenOf(saved.value, key));
  }

  /**
   * @pre key is a provenance key, or 'group:<slug>' for a colour group.
   * @post Returns its badge: 'figma' (as its Figma file gave it), 'edited' (changed since, saved), 'brand' (the Brand's
   *       own, once the Brand has a Figma source), or null for a Brand never loaded from Figma; a group's is its
   *       stops': edited when one is, else figma when one came from the file.
   */
  function badge(key: string): Provenance | 'brand' | null {
    const own = saved.value?.source != null ? 'brand' : null;
    if (key.startsWith('group:')) {
      // A group is as its stops: edited when one of them is, from Figma when one of them came from it.
      const stops = (saved.value?.colors ?? []).filter((c) => c.group === key.slice(6)).map((c) => provenance.value[`color:${c.slug}`]);
      return stops.includes('edited') ? 'edited' : stops.includes('figma') ? 'figma' : own;
    }
    return provenance.value[key] ?? own;
  }

  /**
   * @pre keys are provenance keys (badge()'s).
   * @post Returns how many of them came from the Brand's Figma file as it gave them (figma) and changed since (edited),
   *       as saved; a colour group counts as its stops.
   */
  function provenanceCount(keys: ReadonlyArray<string>): { figma: number; edited: number } {
    const count = { figma: 0, edited: 0 };
    for (const key of keys) {
      const value = key.startsWith('group:') ? badge(key) : provenance.value[key];
      if (value === 'figma' || value === 'edited') {
        count[value]++;
      }
    }
    return count;
  }

  /**
   * @pre init() ran; slug names a stop of a group ('<group>-<stop>').
   * @post When hex is a 6-digit hex colour, that stop alone takes it (decision 3 of BRAND-TOKENS.md §12: a stop a
   *       Figma file gave is edited as a stop); the group's other stops are unchanged.
   */
  function setStop(slug: string, hex: string): void {
    const value = normalizeHex(hex);
    if (value === null) {
      return;
    }
    edit((d) => {
      const color = d.colors.find((c) => c.slug === slug && c.group !== null);
      if (color !== undefined) {
        color.hex = value;
      }
    });
  }

  /**
   * @pre init() ran.
   * @post A named colour (no group) «Colour <n>» is appended, black, its slug from its name (namedSlug()).
   */
  function addNamedColor(): void {
    edit((d) => {
      const name = `Colour ${d.colors.filter((c) => c.group === null).length + 1}`;
      d.colors.push({ slug: namedSlug(name, d, saved.value, null), group: null, hex: '#000000', name });
    });
  }

  /**
   * @pre init() ran; slug names a named colour of the draft.
   * @post Its name is name; a colour the server has not stored also takes its slug from it (namedSlug()), since presets
   *       reference a stored colour by its slug, and the draft's marks and gradient that named it name the new slug.
   */
  function renameNamedColor(slug: string, name: string): void {
    edit((d) => {
      const color = d.colors.find((c) => c.slug === slug && c.group === null);
      if (color === undefined) {
        return;
      }
      color.name = name;
      if ((saved.value?.colors ?? []).some((c) => c.slug === slug)) {
        return;
      }
      const next = namedSlug(name, d, saved.value, slug);
      color.slug = next;
      // What the draft already points at it (a mark's colour, the gradient's ends) follows its new slug.
      for (const mark of d.marks) {
        if (mark.color === slug) {
          mark.color = next;
        }
      }
      if (d.gradient.from === slug) {
        d.gradient.from = next;
      }
      if (d.gradient.to === slug) {
        d.gradient.to = next;
      }
      followGrounds(d, (color) => (color === slug ? next : color));
    });
  }

  /**
   * @pre init() ran; slug names a named colour of the draft.
   * @post When hex is a 6-digit hex colour, the colour takes it.
   */
  function setNamedColor(slug: string, hex: string): void {
    const value = normalizeHex(hex);
    if (value === null) {
      return;
    }
    edit((d) => {
      const color = d.colors.find((c) => c.slug === slug && c.group === null);
      if (color !== undefined) {
        color.hex = value;
      }
    });
  }

  /**
   * @pre init() ran.
   * @post The named colour with that slug is removed; a save warns when presets use it.
   */
  function removeNamedColor(slug: string): void {
    edit((d) => {
      d.colors = d.colors.filter((c) => !(c.slug === slug && c.group === null));
    });
  }

  /**
   * @pre init() ran; tone and ink are a Background tone and one of its inks.
   * @post The ink takes color on that tone, at alpha (100 or more: full).
   */
  function setGround(tone: GroundTone, ink: GroundInk, color: string, alpha: number): void {
    edit((d) => {
      d.grounds[tone][ink] = groundValue(color, alpha);
    });
  }

  /**
   * @pre d is the draft; rename maps a colour slug to the one it now has (itself when it did not move).
   * @post Every tone's colour names the slug its colour now has, at the alpha it had.
   */
  function followGrounds(d: BrandModel, rename: (color: string) => string): void {
    for (const inks of Object.values(d.grounds)) {
      for (const ink of Object.keys(inks) as GroundInk[]) {
        const { color, alpha } = groundParts(inks[ink]);
        inks[ink] = groundValue(rename(color), alpha);
      }
    }
  }

  /**
   * @pre init() ran.
   * @post When editing is allowed, fn changed the draft; otherwise nothing changes.
   */
  function edit(fn: (d: BrandModel) => void): void {
    if (!editable.value || draft.value === null) {
      return;
    }
    fn(draft.value);
  }

  /**
   * @pre init() ran; slug names a group of the draft.
   * @post When hex is a 6-digit hex colour, the group's ten stops are generated from it (colorScale()), a missing
   *       stop added; its other colours and every other group are unchanged.
   */
  function setGroupColor(slug: string, hex: string): void {
    const scale = colorScale(hex);
    if (Object.keys(scale).length === 0) {
      return;
    }
    edit((d) => {
      for (const stop of STOP_NAMES) {
        const color = d.colors.find((c) => c.group === slug && c.slug === `${slug}-${stop}`);
        if (color !== undefined) {
          color.hex = scale[stop] as string;
        } else {
          d.colors.push({ slug: `${slug}-${stop}`, group: slug, hex: scale[stop] as string, name: '' });
        }
      }
    });
  }

  /**
   * @pre init() ran; slug names a group of the draft.
   * @post The group's role or on/off is patch's.
   */
  function setGroup(slug: string, patch: Partial<Pick<ColorGroup, 'role' | 'enabled'>>): void {
    edit((d) => {
      const group = groupOf(d, slug);
      if (group !== undefined) {
        Object.assign(group, patch);
      }
    });
  }

  /**
   * @pre init() ran; slug names a group of the draft.
   * @post The group is named name. A group the server has not stored takes its slug from the name (groupSlug()), and
   *       its colours, the gradient's ends and the marks that name them follow it; a stored group keeps its slug.
   */
  function renameGroup(slug: string, name: string): void {
    edit((d) => {
      const group = groupOf(d, slug);
      if (group === undefined) {
        return;
      }
      group.name = name;
      if (saved.value !== null && groupOf(saved.value, slug) !== undefined) {
        return;
      }
      const next = groupSlug(name, d, saved.value, slug);
      if (next === slug) {
        return;
      }
      const moved = (colorSlug: string | null): string | null => (colorSlug !== null && colorSlug.startsWith(`${slug}-`) && d.colors.some((c) => c.group === slug && c.slug === colorSlug) ? `${next}${colorSlug.slice(slug.length)}` : colorSlug);
      d.gradient.from = moved(d.gradient.from);
      d.gradient.to = moved(d.gradient.to);
      for (const mark of d.marks) {
        mark.color = moved(mark.color);
      }
      followGrounds(d, (color) => moved(color) as string);
      for (const color of d.colors) {
        if (color.group === slug) {
          color.slug = moved(color.slug) as string;
          color.group = next;
        }
      }
      group.slug = next;
    });
  }

  /**
   * @pre init() ran.
   * @post A new colour group "Color <n>" (n = the new count of the Brand's own groups) is appended, on, its slug from
   *       its name (groupSlug()) and its ten stops generated from grey #888888 (E100).
   */
  function addGroup(): void {
    edit((d) => {
      const name = `Color ${d.colorGroups.filter((g) => !LIBRARY_GROUPS.includes(g.slug)).length + 1}`;
      const slug = groupSlug(name, d, saved.value, null);
      d.colorGroups.push({ slug, name, role: '', enabled: true });
      for (const [stop, hex] of Object.entries(colorScale('#888888'))) {
        d.colors.push({ slug: `${slug}-${stop}`, group: slug, hex, name: '' });
      }
    });
  }

  /**
   * @pre init() ran.
   * @post The Brand's own colour group with that slug and its colours are removed; a library group is never removed.
   */
  function removeGroup(slug: string): void {
    if (LIBRARY_GROUPS.includes(slug)) {
      return;
    }
    edit((d) => {
      d.colorGroups = d.colorGroups.filter((g) => g.slug !== slug);
      d.colors = d.colors.filter((c) => c.group !== slug);
    });
  }

  /**
   * @pre none.
   * @post Returns whether mark is one of the Brand's own, which the page edits: not one its source declares (marks).
   */
  function ownMark(mark: BrandMark): boolean {
    return !Object.hasOwn(marks.value, mark.slug);
  }

  /**
   * @pre init() ran.
   * @post A new text mark of the Brand's own is appended (no uid or slug until saved), named after the count of the
   *       Brand's own marks and coloured with the primary's 500 stop, every other property the text's.
   */
  function addMark(): void {
    edit((d) => {
      const name = `Mark ${d.marks.filter(ownMark).length + 1}`;
      d.marks.push({ uid: null, name, slug: '', color: `primary-${BASE_STOP}`, fill: null, font: null, weight: null, italic: null, letterSpacing: null, size: null, case: null, decoration: null });
    });
  }

  /**
   * @pre init() ran.
   * @post Appends a custom text style with unique non-reserved slug and default Base values; returns its slug, or null
   *       when the Brand is not editable.
   */
  function addTextStyle(): string | null {
    let created: string | null = null;
    edit((d) => {
      const taken = [...d.textStyles, ...(saved.value?.textStyles ?? [])].map((s) => s.slug);
      const count = d.textStyles.filter((s) => !LIBRARY_TEXT_STYLES.includes(s.slug)).length + 1;
      const name = `Style ${count}`;
      const slug = customTokenSlug(name, taken, (s) => LIBRARY_TEXT_STYLES.includes(s) || RESERVED_TEXT_STYLES.includes(s), 'style');
      d.textStyles.push({
        slug,
        name,
        font: PRINCIPAL_FONT,
        weight: 400,
        italic: false,
        case: null,
        lineHeightUnit: null,
        sizes: { base: 16 },
        lineHeights: { base: 1.5 },
        letterSpacings: { base: 0 },
      });
      created = slug;
    });
    return created;
  }

  /**
   * @pre init() ran; slug names a text style of the draft.
   * @post Updates the style's name; for an unsaved non-library style, also derives a unique non-reserved slug from name.
   *       Returns the style's resulting slug (or the original when unchanged/missing).
   */
  function renameTextStyle(slug: string, name: string): string {
    let result = slug;
    edit((d) => {
      const style = d.textStyles.find((s) => s.slug === slug);
      if (style === undefined) {
        return;
      }
      style.name = name;
      const isLibrary = LIBRARY_TEXT_STYLES.includes(slug);
      const isSaved = (saved.value?.textStyles ?? []).some((s) => s.slug === slug);
      if (isLibrary || isSaved) {
        return;
      }
      const taken = [...d.textStyles, ...(saved.value?.textStyles ?? [])].map((s) => s.slug).filter((s) => s !== slug);
      const next = customTokenSlug(name, taken, (s) => LIBRARY_TEXT_STYLES.includes(s) || RESERVED_TEXT_STYLES.includes(s), 'style');
      style.slug = next;
      result = next;
    });
    return result;
  }

  /**
   * @pre init() ran.
   * @post Removes a custom text style; library text styles are never removed.
   */
  function removeTextStyle(slug: string): void {
    if (LIBRARY_TEXT_STYLES.includes(slug)) {
      return;
    }
    edit((d) => {
      d.textStyles = d.textStyles.filter((s) => s.slug !== slug);
    });
  }

  /**
   * @pre init() ran; list is 'spacing' or 'radius'.
   * @post Appends a custom length token with a unique non-reserved slug and returns its slug (or null when read-only).
   */
  function addLengthToken(list: 'spacing' | 'radius'): string | null {
    let created: string | null = null;
    edit((d) => {
      const library = list === 'spacing' ? LIBRARY_SPACING : LIBRARY_RADIUS;
      const isReserved = list === 'spacing'
        ? (s: string): boolean => LIBRARY_SPACING.includes(s) || isReservedSpacing(s)
        : (s: string): boolean => LIBRARY_RADIUS.includes(s) || RESERVED_RADIUS.includes(s);
      const taken = [...d[list], ...(saved.value?.[list] ?? [])].map((t) => t.slug);
      const count = d[list].filter((t) => !library.includes(t.slug)).length + 1;
      const prefix = list === 'spacing' ? 'space' : 'rad';
      const slug = customTokenSlug(`${prefix}-${count}`, taken, isReserved, prefix);
      d[list].push({ slug, value: list === 'spacing' ? '16px' : '8px', name: '' });
      created = slug;
    });
    return created;
  }

  /**
   * @pre init() ran; slug names an unsaved non-library token in list.
   * @post Updates the token's slug to a unique non-reserved kebab-case slug derived from nextSlug.
   */
  function renameLengthToken(list: 'spacing' | 'radius', slug: string, nextSlug: string): void {
    const library = list === 'spacing' ? LIBRARY_SPACING : LIBRARY_RADIUS;
    if (library.includes(slug) || (saved.value?.[list] ?? []).some((t) => t.slug === slug)) {
      return;
    }
    edit((d) => {
      const token = d[list].find((t) => t.slug === slug);
      if (token === undefined) {
        return;
      }
      const isReserved = list === 'spacing'
        ? (s: string): boolean => LIBRARY_SPACING.includes(s) || isReservedSpacing(s)
        : (s: string): boolean => LIBRARY_RADIUS.includes(s) || RESERVED_RADIUS.includes(s);
      const taken = [...d[list], ...(saved.value?.[list] ?? [])].map((t) => t.slug).filter((s) => s !== slug);
      token.slug = customTokenSlug(nextSlug, taken, isReserved, list === 'spacing' ? 'space' : 'rad');
    });
  }

  /**
   * @pre init() ran.
   * @post Removes a custom length token; library tokens are never removed.
   */
  function removeLengthToken(list: 'spacing' | 'radius', slug: string): void {
    const library = list === 'spacing' ? LIBRARY_SPACING : LIBRARY_RADIUS;
    if (library.includes(slug)) {
      return;
    }
    edit((d) => {
      d[list] = d[list].filter((t) => t.slug !== slug);
    });
  }

  /**
   * @pre init() ran; value is a duration in ms for a duration token, a CSS easing for a curve (PHP BrandTiming).
   * @post The token holds value; the server refuses one out of range when the Brand is saved.
   */
  function setTiming<K extends TimingToken>(token: K, value: BrandTiming[K]): void {
    edit((d) => {
      d.timing[token] = value;
    });
  }

  /**
   * @pre init() ran; option is 'auto' or one of key's options (motionValues.ts CHOICES).
   * @post The choice holds option. A rhythm drops the rhythm values set over the one before (MOTION-SYSTEM.md §2.2);
   *       a view transition other than auto turns the page transition on (or off for instant), and returning to auto
   *       resets pageTransition to false so it never stays trapped on without a UI control.
   */
  function setMotionChoice(key: MotionChoice, option: string): void {
    edit((d) => {
      d.motionSystem = { ...d.motionSystem, [key]: option };
      if (key === 'rhythm') {
        d.motionValues = withoutValues(d.motionValues, Object.keys(RHYTHMS.soft) as MotionValue[]);
      }
      if (key === 'viewTransition') {
        d.pageTransition = option !== AUTO && option !== 'instant';
      }
    });
  }

  /**
   * @pre init() ran; id is one of MOTION_PERSONALITIES' ids.
   * @post Applies all nine curated choices of personality id, clears overridden rhythm values, and keeps
   *       pageTransition aligned with the chosen viewTransition.
   */
  function applyMotionPersonality(id: MotionPersonalityId): void {
    const personality = MOTION_PERSONALITIES.find((p) => p.id === id);
    if (personality === undefined) {
      return;
    }
    edit((d) => {
      d.motionSystem = { ...personality.choices };
      d.motionValues = withoutValues(d.motionValues, Object.keys(RHYTHMS.soft) as MotionValue[]);
      d.pageTransition = personality.choices.viewTransition !== AUTO && personality.choices.viewTransition !== 'instant';
    });
  }

  /**
   * @pre init() ran; value has key's kind (motionValues.ts VALUES); the server refuses one out of range when the Brand
   *       is saved.
   * @post motionValues holds value for key, or no longer holds key when value is what the rhythm gives (MOTION-SYSTEM.md
   *       §2: a value is stored only when it differs).
   */
  function setMotionValue(key: MotionValue, value: number | string): void {
    edit((d) => {
      const rest = withoutValues(d.motionValues, [key]);
      d.motionValues = value === motionBase(d)[key] ? rest : { ...rest, [key]: value };
    });
  }

  /**
   * @pre init() ran.
   * @post motionValues no longer holds any of keys: each takes the rhythm's value again.
   */
  function resetMotionValues(keys: ReadonlyArray<MotionValue>): void {
    edit((d) => {
      d.motionValues = withoutValues(d.motionValues, keys);
    });
  }

  /**
   * @pre init() ran; motions are motions without slugs (a new one, or those pasted CSS declares).
   * @post Each is appended to the Brand's own motions, named apart from the others by a number when its name is taken;
   *       its slug is made when the Brand is saved.
   */
  function addMotions(motions: ReadonlyArray<BrandMotion>): void {
    edit((d) => {
      d.motions ??= [];
      for (const motion of motions) {
        const names = new Set(d.motions.map((m) => m.name));
        let name = motion.name;
        for (let n = 2; names.has(name); n++) {
          name = `${motion.name} ${n}`;
        }
        d.motions.push({ ...motion, slug: '', name });
      }
    });
  }

  /**
   * @pre init() ran.
   * @post The motion at index is removed when it is one of the Brand's own; a library motion stays (LIBRARY_MOTIONS).
   */
  function removeMotion(index: number): void {
    edit((d) => {
      const motion = d.motions?.[index];
      if (motion !== undefined && !LIBRARY_MOTIONS.includes(motion.slug)) {
        d.motions.splice(index, 1);
      }
    });
  }

  /**
   * @pre init() ran.
   * @post The text mark at index is removed when it is one of the Brand's own (ownMark()); one its source declares
   *       stays, since a load of the source owns it.
   */
  function removeMark(index: number): void {
    edit((d) => {
      const mark = d.marks[index];
      if (mark !== undefined && ownMark(mark)) {
        d.marks.splice(index, 1);
      }
    });
  }

  /**
   * @pre init() ran.
   * @post xs…2xl are recalculated from the base unit (E107), a missing one added; the draft is dirty when that
   *       changed a value.
   */
  function recalculate(): void {
    edit((d) => {
      const base = d.spacing.find((entry) => entry.slug === 'base')?.value ?? '';
      for (const [slug, value] of Object.entries(recalculateSpacing(base))) {
        const entry = d.spacing.find((e) => e.slug === slug);
        if (entry !== undefined) {
          entry.value = value;
        } else {
          d.spacing.push({ slug, value, name: '' });
        }
      }
    });
  }

  /**
   * @pre init() ran.
   * @post With on, the Brand has a font 'secondary' after the principal one: the stored one when the Brand had it,
   *       else Inter from Google. Without, it has none, the text styles that drew with it draw with the principal
   *       font and the marks that set it set no font, so nothing names a font the Brand lacks; its pending file goes.
   */
  function setSecondaryFont(on: boolean): void {
    edit((d) => {
      const has = fontOf(d, SECONDARY_FONT) !== undefined;
      if (on && !has) {
        const stored = saved.value === null ? undefined : fontOf(saved.value, SECONDARY_FONT);
        const font: BrandFont = stored !== undefined ? clone(stored) : { slug: SECONDARY_FONT, family: 'Inter', source: 'google', url: '', assetUid: null, fallback: null };
        d.fonts.splice(d.fonts.findIndex((f) => f.slug === PRINCIPAL_FONT) + 1, 0, font);
      } else if (!on && has) {
        d.fonts = d.fonts.filter((f) => f.slug !== SECONDARY_FONT);
        for (const style of d.textStyles.filter((s) => s.font === SECONDARY_FONT)) {
          style.font = PRINCIPAL_FONT;
        }
        for (const mark of d.marks.filter((m) => m.font === SECONDARY_FONT)) {
          mark.font = null;
        }
        dropPendingFile(SECONDARY_FONT);
      }
    });
  }

  /**
   * @pre init() ran; em is a letter spacing in em.
   * @post Every text style's letter spacing is em at every breakpoint, in one change: its values at other breakpoints
   *       are dropped, so one value applies everywhere (a Figma file's per-mode values included).
   */
  function applyLetterSpacing(em: number): void {
    if (!Number.isFinite(em)) {
      return;
    }
    edit((d) => {
      for (const style of d.textStyles) {
        style.letterSpacings = { base: em };
      }
    });
  }

  /**
   * @pre file is the element Craft's asset selector returned; slug names a font of the draft.
   * @post The font uses that file: assetId set (the server turns it into the uid on save), assetUid cleared, and the
   *       file pending for the preview.
   */
  function pickFontFile(slug: string, file: PendingFile): void {
    if (!editable.value || draft.value === null || fontOf(draft.value, slug) === undefined) {
      return;
    }
    edit((d) => {
      const font = fontOf(d, slug) as BrandFont;
      font.assetId = file.id;
      font.assetUid = null;
    });
    pendingFiles.value = { ...pendingFiles.value, [slug]: file };
  }

  /**
   * @pre none.
   * @post The font with that slug has no file.
   */
  function clearFontFile(slug: string): void {
    if (!editable.value) {
      return;
    }
    edit((d) => {
      const font = fontOf(d, slug);
      if (font !== undefined) {
        delete font.assetId;
        font.assetUid = null;
      }
    });
    dropPendingFile(slug);
  }

  /**
   * @pre none.
   * @post No file is pending for the font with that slug.
   */
  function dropPendingFile(slug: string): void {
    if (slug in pendingFiles.value) {
      const next = { ...pendingFiles.value };
      delete next[slug];
      pendingFiles.value = next;
    }
  }

  /**
   * @pre model is the draft.
   * @post Returns slug → family of each link or upload font with a family: the fonts whose fallback this page
   *       measures. Every other font holds no fallback: a Google family's is the server's, from its metrics.
   */
  function fallbackFonts(model: BrandModel): Record<string, string> {
    const fonts: Record<string, string> = {};
    for (const font of model.fonts) {
      if (font.source !== 'google' && font.family.trim() !== '') {
        fonts[font.slug] = font.family.trim();
      } else if (font.fallback !== null && font.fallback !== undefined) {
        font.fallback = null;
      }
    }
    return fonts;
  }

  /**
   * @pre model is the draft or a copy of it; fonts is fallbackFonts() of it, not empty.
   * @post Each of those fonts holds the fallback measured for it in this page (measureFallbacks()), null when it did
   *       not load.
   */
  async function measureFallbackFonts(model: BrandModel, fonts: Record<string, string>): Promise<void> {
    if (typeof document === 'undefined') {
      return;
    }
    const loads = fontLoads(model, assets.value, pendingUrls(pendingFiles.value));
    const measured = await measureFallbacks(document, loads, fontFaces(loads), fonts);
    for (const slug of Object.keys(fonts)) {
      const font = fontOf(model, slug);
      if (font !== undefined) {
        font.fallback = measured[slug] ?? null;
      }
    }
  }

  /**
   * @pre init() ran.
   * @post Posts the draft with the version (none when overwrite), each link or upload font's fallback measured
   *       first. On success saved, version and assets follow the response and dirty clears: the draft becomes the
   *       response when it did not change meanwhile, else it keeps the newer edits and only takes the uids and slugs
   *       of the marks just created and the uids of the files just picked; savedAt is set. A 409 conflict keeps the
   *       draft and sets conflict; any other failure keeps the draft and lists the errors (a 403 read_only also
   *       turns the page read-only). Does nothing while saving or read-only.
   */
  async function save(overwrite = false): Promise<void> {
    if (api === null || draft.value === null || saving.value || !editable.value) {
      return;
    }
    saving.value = true;
    errors.value = [];
    warnings.value = [];
    const fonts = fallbackFonts(draft.value);
    const draftAtSave = draft.value;
    const sent = clone(draftAtSave);
    const sentMarks = [...draftAtSave.marks];
    const sentAssets = new Map(sent.fonts.map((font) => [font.slug, font.assetId]));
    if (Object.keys(fonts).length > 0) {
      // Measured after the draft is taken, so an edit made meanwhile stays an edit; the draft takes the fallbacks too.
      await measureFallbackFonts(sent, fonts);
      for (const slug of Object.keys(fonts)) {
        const font = fontOf(draftAtSave, slug);
        if (font !== undefined) {
          font.fallback = fontOf(sent, slug)?.fallback ?? null;
        }
      }
    }
    const sentText = sortedJson(sent);
    const expected = overwrite ? (conflict.value?.version ?? version.value) : version.value;
    const result = await api.save(clone(sent), expected);
    saving.value = false;

    if (result.ok) {
      conflict.value = null;
      warnings.value = [...result.warnings];
      const data = result.data;
      if (draft.value === null || sortedJson(draft.value) === sentText) {
        load(data);
      } else {
        saved.value = received(data.brand);
        version.value = data.version;
        assets.value = { ...assets.value, ...(data.assets ?? {}) };
        marks.value = { ...(data.marks ?? {}) };
        provenance.value = { ...(data.provenance ?? {}) };
        sentMarks.forEach((mark, i) => {
          const kept = data.brand.marks[i];
          if (mark.uid === null && kept !== undefined) {
            mark.uid = kept.uid;
            mark.slug = kept.slug;
          }
        });
        for (const font of draft.value.fonts) {
          const assetId = sentAssets.get(font.slug);
          if (assetId !== undefined && font.assetId === assetId) {
            delete font.assetId;
            font.assetUid = fontOf(data.brand, font.slug)?.assetUid ?? null;
          }
        }
      }
      savedAt.value = Date.now();
      return;
    }

    warnings.value = [...result.warnings];
    if (result.status === 409 && result.errors.some((e) => e.code === ErrorCode.versionConflict) && result.data !== undefined) {
      conflict.value = result.data;
      return;
    }
    errors.value = [...result.errors];
    if (result.status === 403 && result.errors.some((e) => e.code === ErrorCode.readOnly)) {
      canEdit.value = false;
    }
  }

  /**
   * @pre a conflict is pending.
   * @post The page shows the stored brand: the draft is discarded.
   */
  function reloadFromConflict(): void {
    if (conflict.value !== null) {
      load(conflict.value);
      conflict.value = null;
    }
  }

  /**
   * @pre none.
   * @post Returns the message of the first error whose path is 'brand.' + path, or null.
   */
  function errorFor(path: string): string | null {
    return errors.value.find((e) => e.path === `brand.${path}`)?.message ?? null;
  }

  /**
   * @pre none.
   * @post Errors and warnings are cleared.
   */
  function clearMessages(): void {
    errors.value = [];
    warnings.value = [];
  }

  /**
   * @pre init() ran.
   * @post Resolves to the stored Brand as a Brand file, or null with the refusal in errors.
   */
  async function exportFile(): Promise<BrandFile | null> {
    if (api === null || transferring.value) {
      return null;
    }
    transferring.value = true;
    errors.value = [];
    const result = await api.file();
    transferring.value = false;
    if (!result.ok) {
      errors.value = [...result.errors];
      return null;
    }
    return result.data;
  }

  /**
   * @pre init() ran; text is the content of the file named name.
   * @post When it is JSON the server previews loading it (nothing written): pendingFile holds what it changes and
   *       its warnings; otherwise, or on a refusal, errors say why and nothing is pending. Resolves to whether it
   *       is pending.
   */
  async function previewFile(name: string, text: string): Promise<boolean> {
    if (api === null || transferring.value || !editable.value) {
      return false;
    }
    errors.value = [];
    warnings.value = [];
    pendingFile.value = null;
    let file: unknown;
    try {
      file = JSON.parse(text);
    } catch {
      errors.value = [{ path: 'file', code: 'invalid_json', message: `“${name}” is not a JSON file, so it holds no Brand.` }];
      return false;
    }
    transferring.value = true;
    const result = await api.load(file, true, version.value);
    transferring.value = false;
    if (!result.ok) {
      errors.value = [...result.errors];
      return false;
    }
    pendingFile.value = { name, file, changes: [...result.data.changes], warnings: [...result.warnings] };
    return true;
  }

  /**
   * @pre a Brand file is pending.
   * @post It is loaded with the stored version: on success the page holds the Brand it made (saved, draft and
   *       version), its warnings show, loadedFrom names it and savedAt is set; a 409 conflict sets conflict; any
   *       other refusal lists its errors. Nothing is pending afterwards.
   */
  async function confirmFile(): Promise<boolean> {
    const pending = pendingFile.value;
    if (api === null || pending === null || transferring.value) {
      return false;
    }
    transferring.value = true;
    const result = await api.load(pending.file, false, version.value);
    transferring.value = false;
    pendingFile.value = null;
    warnings.value = [...result.warnings];
    if (result.ok) {
      load(result.data);
      loadedFrom.value = pending.name;
      savedAt.value = Date.now();
      return true;
    }
    if (result.status === 409 && result.errors.some((e) => e.code === ErrorCode.versionConflict) && result.data !== undefined) {
      conflict.value = result.data;
      return false;
    }
    errors.value = [...result.errors];
    return false;
  }

  /**
   * @pre none.
   * @post Nothing is pending.
   */
  function cancelFile(): void {
    pendingFile.value = null;
  }

  /**
   * @pre none.
   * @post Returns the API client init() was given, or null before init(): the «Figma» tab's store calls through it.
   */
  function client(): BrandApi | null {
    return api;
  }

  return {
    client,
    saved,
    draft,
    provenance,
    changed,
    badge,
    provenanceCount,
    setStop,
    addNamedColor,
    renameNamedColor,
    setNamedColor,
    removeNamedColor,
    setGround,
    pendingFile,
    transferring,
    loadedFrom,
    exportFile,
    previewFile,
    confirmFile,
    cancelFile,
    version,
    canEdit,
    busy,
    editable,
    mayLink,
    assets,
    marks,
    pendingFiles,
    saving,
    errors,
    warnings,
    conflict,
    savedAt,
    tab,
    dirty,
    init,
    load,
    edit,
    setGroupColor,
    setGroup,
    renameGroup,
    addGroup,
    removeGroup,
    ownMark,
    addMark,
    removeMark,
    addTextStyle,
    renameTextStyle,
    removeTextStyle,
    addLengthToken,
    renameLengthToken,
    removeLengthToken,
    addMotions,
    removeMotion,
    setTiming,
    setMotionChoice,
    applyMotionPersonality,
    setMotionValue,
    resetMotionValues,
    recalculate,
    setSecondaryFont,
    applyLetterSpacing,
    pickFontFile,
    clearFontFile,
    save,
    reloadFromConflict,
    errorFor,
    clearMessages,
  };
});
