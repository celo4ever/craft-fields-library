/**
 * The Brand model's readers, the TS twin of PHP `brand\BrandModel` and `brand\BrandNames` (docs/specs/BRAND-TOKENS.md
 * §2, §4), and the page's rule for the slug of a colour group it creates.
 */
import { STOP_NAMES, normalizeHex } from './scale';
import type { BrandColor, BrandFont, BrandModel, ColorGroup, GroundInk, GroundTone, TextStyle, TimingToken } from './types';

/** The library's colour groups (PHP BrandNames::COLOR_GROUPS): always there, never renamed or removed. */
export const LIBRARY_GROUPS: ReadonlyArray<string> = ['primary', 'secondary', 'neutral'];

/** The library's text styles (PHP BrandNames::TEXT_STYLES): always there, never removed. */
export const LIBRARY_TEXT_STYLES: ReadonlyArray<string> = ['display', 'h1', 'h2', 'h3', 'body-lg', 'body-md', 'body-sm', 'caption'];

/** The sizes the controls offer beside the Brand's text styles (PHP BrandNames::RESERVED_TEXT_STYLES). */
export const RESERVED_TEXT_STYLES: ReadonlyArray<string> = ['text-sm', 'text-base'];

/** The library's spacing tokens (PHP BrandNames::SPACING): always there, never removed. */
export const LIBRARY_SPACING: ReadonlyArray<string> = ['base', 'xs', 'sm', 'md', 'lg', 'xl', '2xl'];

/** The spacing values the controls offer of their own (PHP BrandNames::RESERVED_SPACING). */
export const RESERVED_SPACING: ReadonlyArray<string> = ['px', 'section', 'auto', 'full', 'fit', 'min', 'max', '26px', 'header'];

/** The library's radius tokens (PHP BrandNames::RADIUS): always there, never removed. */
export const LIBRARY_RADIUS: ReadonlyArray<string> = ['sm', 'md', 'lg', 'full'];

/** The radii the controls offer of their own (PHP BrandNames::RESERVED_RADIUS). */
export const RESERVED_RADIUS: ReadonlyArray<string> = ['none', 'inherit'];

/**
 * @pre none.
 * @post Returns true when slug is a spacing value the controls offer of their own (PHP BrandNames::reservedSpacing()).
 */
export function isReservedSpacing(slug: string): boolean {
  return /^\d+$/.test(slug) || RESERVED_SPACING.includes(slug);
}

/**
 * @pre none.
 * @post Returns a unique kebab-case slug derived from name that is not in taken and does not fail isReserved().
 */
export function customTokenSlug(name: string, taken: ReadonlyArray<string>, isReserved: (slug: string) => boolean, fallback: string): string {
  const raw = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  const base = raw === '' ? fallback : raw;
  const blocked = (slug: string): boolean => taken.includes(slug) || isReserved(slug);
  let slug = base;
  for (let i = 2; blocked(slug); i++) {
    slug = `${base}-${i}`;
  }
  return slug;
}

/** The colours the controls offer beside the Brand's, which no Brand colour may be named (PHP BrandNames::RESERVED_COLORS). */
export const RESERVED_COLORS: ReadonlyArray<string> = [
  'white', 'black', 'transparent', 'current', 'none', 'amber-400', 'gradient-neutral', 'gradient-overlay',
  'ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong', 'ink-surface', 'ink-surface-accent',
];

/** The font every text style falls back to (PHP BrandNames::PRINCIPAL_FONT). */
export const PRINCIPAL_FONT = 'principal';

/** The second font the page offers to add and remove. */
export const SECONDARY_FONT = 'secondary';

/** The stop a colour group is edited by: its scale is generated from it. */
export const BASE_STOP = '500';

/** The Background tones, as the page lists them (PHP BrandGrounds::TONES), each with its column's name. */
export const GROUND_TONES: ReadonlyArray<{ readonly tone: GroundTone; readonly label: string }> = [
  { tone: 'page', label: 'Page' },
  { tone: 'tinted', label: 'Tinted' },
  { tone: 'dark', label: 'Dark' },
  { tone: 'brand', label: 'Brand' },
];

/** The ink tokens a tone colours (PHP BrandGrounds::INKS), each with its row's name (the editor's colour labels). */
export const GROUND_INKS: ReadonlyArray<{ readonly ink: GroundInk; readonly label: string }> = [
  { ink: 'ink-strong', label: 'Text strong' },
  { ink: 'ink', label: 'Text' },
  { ink: 'ink-body', label: 'Text body' },
  { ink: 'ink-soft', label: 'Text soft' },
  { ink: 'ink-muted', label: 'Text muted' },
  { ink: 'ink-accent', label: 'Accent' },
  { ink: 'ink-accent-strong', label: 'Accent strong' },
  { ink: 'ink-surface', label: 'Surface' },
  { ink: 'ink-surface-accent', label: 'Surface accent' },
];

/** The colour each ink takes on each tone in a Brand that never set it (PHP BrandGrounds::DEFAULTS). */
export const GROUND_DEFAULTS: Readonly<Record<GroundTone, Readonly<Record<GroundInk, string>>>> = {
  page: {
    'ink-strong': 'neutral-900', ink: 'neutral-800', 'ink-body': 'neutral-700', 'ink-soft': 'neutral-600', 'ink-muted': 'neutral-500',
    'ink-accent': 'primary-500', 'ink-accent-strong': 'primary-600', 'ink-surface': 'neutral-50', 'ink-surface-accent': 'primary-50',
  },
  tinted: {
    'ink-strong': 'neutral-900', ink: 'neutral-800', 'ink-body': 'neutral-800', 'ink-soft': 'neutral-700', 'ink-muted': 'neutral-600',
    'ink-accent': 'primary-600', 'ink-accent-strong': 'primary-700', 'ink-surface': 'neutral-200', 'ink-surface-accent': 'primary-100',
  },
  dark: {
    'ink-strong': 'white', ink: 'neutral-50', 'ink-body': 'neutral-100', 'ink-soft': 'neutral-200', 'ink-muted': 'neutral-300',
    'ink-accent': 'primary-300', 'ink-accent-strong': 'primary-200', 'ink-surface': 'white/10', 'ink-surface-accent': 'primary-300/20',
  },
  brand: {
    'ink-strong': 'white', ink: 'white', 'ink-body': 'primary-50', 'ink-soft': 'primary-50', 'ink-muted': 'primary-100',
    'ink-accent': 'white', 'ink-accent-strong': 'primary-50', 'ink-surface': 'white/12', 'ink-surface-accent': 'white/20',
  },
};

/**
 * The timing tokens, as the Motion tab lists them (PHP BrandTiming::DEFAULTS' order): each with its label, its CSS
 * variable, whether it is a duration in ms or a curve, and the library's value (PHP BrandTiming::DEFAULTS).
 */
export const TIMING_TOKENS: ReadonlyArray<{ readonly token: TimingToken; readonly label: string; readonly variable: string; readonly kind: 'ms' | 'curve'; readonly library: number | string }> = [
  { token: 'fast', label: 'Fast', variable: '--fl-duration-fast', kind: 'ms', library: 120 },
  { token: 'base', label: 'Base', variable: '--fl-duration-base', kind: 'ms', library: 220 },
  { token: 'slow', label: 'Slow', variable: '--fl-duration-slow', kind: 'ms', library: 450 },
  { token: 'page', label: 'Page', variable: '--fl-duration-page', kind: 'ms', library: 300 },
  { token: 'easeOut', label: 'Ease out', variable: '--fl-ease-out', kind: 'curve', library: 'cubic-bezier(0.22, 1, 0.36, 1)' },
  { token: 'easeInOut', label: 'Ease in-out', variable: '--fl-ease-in-out', kind: 'curve', library: 'cubic-bezier(0.65, 0, 0.35, 1)' },
  { token: 'stagger', label: 'Stagger step', variable: '--fl-stagger', kind: 'ms', library: 60 },
  { token: 'staggerSpan', label: 'Stagger span', variable: '--fl-stagger-span', kind: 'ms', library: 400 },
];

const TIMING_KEYWORDS: ReadonlyArray<string> = ['linear', 'ease', 'ease-in', 'ease-out', 'ease-in-out'];
const TIMING_BEZIER = /^cubic-bezier\(\s*([0-9]*\.?[0-9]+)\s*,\s*(-?[0-9]*\.?[0-9]+)\s*,\s*([0-9]*\.?[0-9]+)\s*,\s*(-?[0-9]*\.?[0-9]+)\s*\)$/;

/**
 * @pre kind is a timing token's kind.
 * @post Returns whether value is a value of it, as PHP BrandTiming::valid(): a duration a whole number of 0–5000 ms, a
 *       curve a CSS easing keyword or a cubic-bezier() whose x values lie in 0–1.
 */
export function timingValid(kind: 'ms' | 'curve', value: unknown): boolean {
  if (kind === 'ms') {
    return typeof value === 'number' && Number.isInteger(value) && value >= 0 && value <= 5000;
  }
  if (typeof value !== 'string') {
    return false;
  }
  const m = TIMING_BEZIER.exec(value);
  return TIMING_KEYWORDS.includes(value) || (m !== null && parseFloat(m[1] ?? '') <= 1 && parseFloat(m[3] ?? '') <= 1);
}

/** The colours a tone may name besides the Brand's (PHP BrandGrounds: the keywords every Brand draws). */
const GROUND_KEYWORDS: Readonly<Record<string, string>> = { white: '#ffffff', black: '#000000' };

/**
 * @pre value is a tone's colour as the model holds it.
 * @post Returns its colour and its alpha (100 when it has none): 'white/10' is { color: 'white', alpha: 10 }.
 */
export function groundParts(value: string): { color: string; alpha: number } {
  const [color = '', alpha] = value.split('/');
  return { color, alpha: alpha === undefined ? 100 : Number(alpha) };
}

/**
 * @pre alpha is a whole number.
 * @post Returns the tone's colour as the model stores it: the colour alone at 100 or more, else '<colour>/<alpha>' with
 *       the alpha held to 1–99.
 */
export function groundValue(color: string, alpha: number): string {
  return alpha >= 100 ? color : `${color}/${Math.min(99, Math.max(1, Math.round(alpha)))}`;
}

/**
 * @pre model is a Brand model; value a tone's colour.
 * @post Returns the CSS colour the page paints it with: the colour's hex, in a color-mix() with transparent at its
 *       alpha, or null when the Brand does not draw that colour.
 */
export function groundCss(model: BrandModel, value: string): string | null {
  const { color, alpha } = groundParts(value);
  const hex = GROUND_KEYWORDS[color] ?? activeColors(model)[color];
  if (hex === undefined) {
    return null;
  }
  return alpha >= 100 ? hex : `color-mix(in srgb, ${hex} ${alpha}%, transparent)`;
}

/**
 * @pre none.
 * @post Returns the slug of name as PHP `BrandModel::slugify()` makes it: lowercase, every run of other characters
 *       than a-z and 0-9 one hyphen, trimmed; 'color' when nothing is left.
 */
export function slugify(name: string): string {
  const slug = name
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '');
  return slug === '' ? 'color' : slug;
}

/**
 * @pre none.
 * @post Returns candidate, or candidate-2, -3… the first that is neither a library colour group nor in taken
 *       (PHP BrandModel::uniqueSlug()).
 */
export function uniqueSlug(candidate: string, taken: ReadonlyArray<string>): string {
  let slug = candidate;
  for (let i = 2; LIBRARY_GROUPS.includes(slug) || taken.includes(slug); i++) {
    slug = `${candidate}-${i}`;
  }
  return slug;
}

/**
 * @pre model is the draft; saved the stored Brand; self the slug of the group being named, or null for a new one.
 * @post Returns the slug a group the server has not stored takes from name: slugify(name) made unique among the
 *       draft's and the stored Brand's other groups (a removed group's slug is not taken again before a save), and
 *       one none of whose stops ('<slug>-<stop>') is another colour's slug.
 */
export function groupSlug(name: string, model: BrandModel, saved: BrandModel | null, self: string | null): string {
  const taken = [...model.colorGroups, ...(saved?.colorGroups ?? [])].map((g) => g.slug).filter((slug) => slug !== self);
  const colors = new Set(model.colors.filter((c) => self === null || c.group !== self).map((c) => c.slug));
  const base = slugify(name);
  let slug = uniqueSlug(base, taken);
  for (let i = 2; STOP_NAMES.some((stop) => colors.has(`${slug}-${stop}`)); i++) {
    slug = uniqueSlug(`${base}-${i}`, taken);
  }
  return slug;
}

/**
 * @pre model is a Brand model.
 * @post Returns slug → '#rrggbb' of the colours the CSS draws, in order: those of an enabled group and those of no
 *       group, an invalid hex left out (PHP BrandModel::activeColors()).
 */
export function activeColors(model: BrandModel): Record<string, string> {
  const enabled = new Set(activeGroups(model));
  const colors: Record<string, string> = {};
  for (const color of model.colors) {
    if ((color.group === null || enabled.has(color.group)) && normalizeHex(color.hex) !== null) {
      colors[color.slug] = color.hex;
    }
  }
  return colors;
}

/**
 * @pre model is a Brand model.
 * @post Returns the slugs of the colour groups that are on, in order (PHP BrandModel::activeGroups()).
 */
export function activeGroups(model: BrandModel): string[] {
  return model.colorGroups.filter((g) => g.enabled).map((g) => g.slug);
}

/**
 * @pre model is a Brand model.
 * @post Returns the group with that slug, or undefined.
 */
export function groupOf(model: BrandModel, slug: string): ColorGroup | undefined {
  return model.colorGroups.find((g) => g.slug === slug);
}

/**
 * @pre model is a Brand model.
 * @post Returns the colours of the group, in the model's order.
 */
export function groupColors(model: BrandModel, slug: string): BrandColor[] {
  return model.colors.filter((c) => c.group === slug);
}

/**
 * @pre model is a Brand model.
 * @post Returns stop → hex of the group's colours named '<slug>-<stop>'.
 */
export function groupStops(model: BrandModel, slug: string): Record<string, string> {
  return Object.fromEntries(groupColors(model, slug).map((c) => [c.slug.slice(slug.length + 1), c.hex]));
}

/**
 * @pre model is a Brand model; slug a colour's slug.
 * @post Returns the CSS variable the colour writes (PHP BrandModel::colorVar()): '--fl-c-<slug>' for a named colour
 *       (of no group), so it never meets another kind's variable, and '--fl-<slug>' for a group's stop.
 */
export function colorVar(model: BrandModel, slug: string): string {
  return model.colors.find((c) => c.slug === slug)?.group === null ? `--fl-c-${slug}` : `--fl-${slug}`;
}

/**
 * @pre model is a Brand model.
 * @post Returns the hex of the colour with that slug, or ''.
 */
export function colorHex(model: BrandModel, slug: string | null): string {
  return model.colors.find((c) => c.slug === slug)?.hex ?? '';
}

/**
 * @pre model is a Brand model.
 * @post Returns the font with that slug, or undefined.
 */
export function fontOf(model: BrandModel, slug: string | null): BrandFont | undefined {
  return model.fonts.find((f) => f.slug === slug);
}

/**
 * @pre model is a Brand model; style one of its text styles.
 * @post Returns the font the style draws with: its own, else the principal one, else the first (PHP
 *       BrandModel::styleFont()).
 */
export function styleFont(model: BrandModel, style: TextStyle): BrandFont | undefined {
  return fontOf(model, style.font) ?? fontOf(model, PRINCIPAL_FONT) ?? model.fonts[0];
}

/**
 * @pre model is a Brand model.
 * @post Returns the value of the spacing or radius entry with that slug, or ''.
 */
export function lengthOf(model: BrandModel, list: 'spacing' | 'radius', slug: string): string {
  return model[list].find((entry) => entry.slug === slug)?.value ?? '';
}
