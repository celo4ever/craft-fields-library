/**
 * What a Brand text style gives the groups that override it (docs/specs/BRAND-TOKENS.md §3), read from the Brand's CSS
 * variables the editor has (BrandCss::vars()): each style's base values on :root, and its values at the breakpoints it
 * sets one at as constants (brand\TextStyles::constants()).
 */

/** A value a text style applies. */
export type StylePart = 'size' | 'weight' | 'leading' | 'tracking';

/** The part of a text style each override group overrides. */
export const STYLE_PARTS: Readonly<Record<string, StylePart>> = {
  textSize: 'size',
  fontWeight: 'weight',
  lineHeight: 'leading',
  letterSpacing: 'tracking',
};

/**
 * @pre none.
 * @post Returns the base variable of part and the prefix of its per-breakpoint constants (null when it has none).
 */
function variablesOf(slug: string, part: StylePart): { base: string; constant: string | null } {
  switch (part) {
    case 'size':
      return { base: `--fl-text-${slug}`, constant: `--fl-text-${slug}--` };
    case 'weight':
      return { base: `--fl-text-${slug}-weight`, constant: null };
    case 'leading':
      return { base: `--fl-text-${slug}-leading`, constant: `--fl-leading-${slug}--` };
    case 'tracking':
      return { base: `--fl-text-${slug}-tracking`, constant: `--fl-tracking-${slug}--` };
  }
}

/**
 * @pre breakpoints are the registry's breakpoint keys, mobile first, base first.
 * @post Returns the CSS value text style slug gives part at breakpoint bp: the value it sets at bp or at the nearest
 *       narrower breakpoint above base, else its base value; a line height Figma rounds to the pixel
 *       (`round(1.2em, 1px)`) reads as its ratio; null when vars hold none.
 */
export function styleValue(slug: string, part: StylePart, bp: string, vars: Readonly<Record<string, string>>, breakpoints: ReadonlyArray<string>): string | null {
  const { base, constant } = variablesOf(slug, part);
  let value: string | undefined;
  if (constant !== null) {
    for (let i = breakpoints.indexOf(bp); i > 0 && value === undefined; i--) {
      value = vars[`${constant}${breakpoints[i]}`];
    }
  }
  value ??= vars[base];
  return value === undefined ? null : value.replace(/^round\(([\d.]+)em, 1px\)$/, '$1');
}

/**
 * @pre variable is a value's display `var`.
 * @post Returns the CSS value it holds in vars, a line height Figma rounds to the pixel read as its ratio; a text style's
 *       line height or letter spacing at one breakpoint (`--fl-leading-<slug>--<bp>`), which the Brand writes only where
 *       the style varies, falls back to the style's own (`--fl-text-<slug>-leading`); null when vars hold neither.
 */
export function variableValue(variable: string, vars: Readonly<Record<string, string>>): string | null {
  const constant = /^--fl-(leading|tracking)-([a-z0-9-]+?)--[a-z]+$/.exec(variable);
  const value = vars[variable] ?? (constant === null ? undefined : vars[`--fl-text-${constant[2]}-${constant[1]}`]);
  return value === undefined ? null : value.replace(/^round\(([\d.]+)em, 1px\)$/, '$1');
}

/**
 * @pre name is the style's display name; breakpoints as styleValue takes them.
 * @post Returns `<name> · <value>`, what text style slug gives group at bp; null for a group no text style sets
 *       (STYLE_PARTS) or a value vars lack.
 */
export function styleHint(group: string, slug: string, name: string, bp: string, vars: Readonly<Record<string, string>>, breakpoints: ReadonlyArray<string>): string | null {
  const part = STYLE_PARTS[group];
  const value = part === undefined ? null : styleValue(slug, part, bp, vars, breakpoints);
  return value === null ? null : `${name} · ${value}`;
}
