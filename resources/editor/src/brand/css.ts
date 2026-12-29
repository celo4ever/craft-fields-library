/**
 * The brand CSS declarations, marks and fonts, the TS twin of PHP `brand\BrandCss::sections()`, `brand\TextStyles`,
 * `brand\BrandMarks` and `brand\BrandFonts` (docs/specs/BRAND-TOKENS.md §3), so the page previews unsaved values exactly
 * as the saved CSS will declare them (PV9).
 */
import { ref } from 'vue';
import fontAxes from '../../../../src/brand/font-axes.json';
import { motionsCss } from './motions';
import { GROUND_DEFAULTS, GROUND_INKS, GROUND_TONES, TIMING_TOKENS, activeColors, activeGroups, colorVar, fontOf, groundParts, styleFont, timingValid } from './model';
import type { BrandAsset, BrandMark, BrandModel, BrandTab, Breakpoint, FontFallbackModel, MarkSpecimen, PerBreakpoint, TextStyle } from './types';

/** The breakpoints a text style may set a value at, base first (PHP BrandModel::BREAKPOINTS). */
export const BREAKPOINTS: ReadonlyArray<Breakpoint> = ['base', 'sm', 'md', 'lg', 'xl'];

/** The min width of each breakpoint above base (PHP TextStyles::MIN_WIDTHS, Tailwind's defaults). */
export const MIN_WIDTHS: Readonly<Record<Exclude<Breakpoint, 'base'>, string>> = { sm: '40rem', md: '48rem', lg: '64rem', xl: '80rem' };

/** The sections the CSS writes even with no declaration (PHP BrandCss::ALWAYS_SHOWN). */
const ALWAYS_SHOWN: ReadonlyArray<string> = ['typography', 'type scale', 'spacing', 'layout', 'radius'];

/**
 * @pre family is a validated family name.
 * @post Returns its font-family stack as PHP's FontFallback::stack(): itself, its fallback face (which the brand CSS
 *       sizes to its metrics, and a browser skips when there is none), then sans-serif.
 */
export function fontStack(family: string): string {
  return `'${family}', '${family} Fallback', sans-serif`;
}

/** The weights a Google font loads with. */
export const GOOGLE_WEIGHTS = '400;500;600;700';

/** The optical size axis of every Google family that has one, [min, max] (scripts/build-font-axes.mjs). */
const OPTICAL_SIZES: Readonly<Record<string, readonly number[]>> = fontAxes.fonts;

type FontVariantsMap = Readonly<Record<string, readonly [readonly number[], readonly number[]]>>;

/** Lazily populated normal and italic weights each Google family supports (src/brand/font-variants.json). */
let fontVariantsData: FontVariantsMap | null = null;
let fontVariantsPromise: Promise<void> | null = null;

/** Bumped once font-variants.json finishes loading so Vue previews re-evaluate fontLoads(). */
export const fontVariantsVersion = ref(0);

/**
 * @pre none.
 * @post Lazily imports src/brand/font-variants.json once, caches its family variant map in module state, and increments
 *       fontVariantsVersion so active previews re-evaluate googleFamily() and fontLoads().
 */
export async function ensureFontVariants(): Promise<void> {
  if (fontVariantsData !== null) {
    return;
  }
  if (fontVariantsPromise === null) {
    fontVariantsPromise = import('../../../../src/brand/font-variants.json')
      .then((mod) => {
        const payload = 'default' in mod && mod.default !== undefined ? mod.default : mod;
        fontVariantsData = payload.fonts as unknown as FontVariantsMap;
        fontVariantsVersion.value += 1;
      })
      .catch(() => {
        fontVariantsPromise = null;
      });
  }
  return fontVariantsPromise;
}

/**
 * @pre family is a validated family name.
 * @post Returns its css2 'family=' query part as PHP's BrandFonts::googleFamily(): the supported weights of
 *       GOOGLE_WEIGHTS (falling back to available normal weights, or GOOGLE_WEIGHTS before font-variants loads or when
 *       unknown), spaces as '+', and for a family with an optical size axis its whole range with each weight, so the
 *       browser sizes it optically as Figma draws it.
 */
export function googleFamily(family: string): string {
  void fontVariantsVersion.value;
  const name = `family=${family.replace(/ /g, '+')}`;
  const base = GOOGLE_WEIGHTS.split(';').map(Number);
  const entry = fontVariantsData?.[family];
  let weights = base;
  if (entry !== undefined) {
    const normal = entry[0];
    const supported = base.filter((w) => normal.includes(w));
    weights = supported.length > 0 ? supported : normal.length > 0 ? [...normal] : base;
  }
  const opsz = OPTICAL_SIZES[family];
  if (opsz?.length !== 2) {
    return `${name}:wght@${weights.join(';')}`;
  }
  const range = `${opsz[0]}..${opsz[1]}`;
  return `${name}:opsz,wght@${weights.map((weight) => `${range},${weight}`).join(';')}`;
}

/** One CSS section: its comment title, the page tab its values are edited on, and its declarations in order. */
export interface CssSection {
  readonly title: string;
  readonly tab: BrandTab;
  readonly declarations: ReadonlyArray<readonly [string, string]>;
}

/** The text styles' values at one breakpoint above base, which the CSS declares in that breakpoint's media query. */
export interface MediaBlock {
  readonly bp: Exclude<Breakpoint, 'base'>;
  readonly minWidth: string;
  readonly declarations: ReadonlyArray<readonly [string, string]>;
}

/**
 * @pre n is a finite number.
 * @post Returns it as PHP TextStyles::number() writes it: an integer without a fraction, any other number in decimals
 *       to the millionth with trailing zeros dropped, never in exponent form.
 */
export function cssNumber(n: number): string {
  if (Number.isInteger(n)) {
    return String(n);
  }
  const text = n.toFixed(6).replace(/0+$/, '').replace(/\.$/, '');
  return text === '-0' ? '0' : text;
}

/**
 * @pre style is a text style; ratio one of its line heights.
 * @post Returns its variable's value as PHP TextStyles::leading() writes it: unitless, rounded to the pixel at the
 *       element's size ('round(<ratio>em, 1px)') for Figma's percent unit, or 'normal' (the font's own) for the unit auto.
 */
export function leadingCss(style: TextStyle, ratio: number): string {
  if (style.lineHeightUnit === 'auto') {
    return 'normal';
  }

  return style.lineHeightUnit === 'percent' ? `round(${cssNumber(ratio)}em, 1px)` : cssNumber(ratio);
}

/**
 * @pre values is one of a text style's per-breakpoint maps.
 * @post Returns [bp, value] of each breakpoint it sets a value at, in breakpoint order.
 */
function perBreakpoint(values: PerBreakpoint): Array<readonly [Breakpoint, number]> {
  return BREAKPOINTS.flatMap((bp) => {
    const value = values[bp];
    return value === undefined ? [] : [[bp, value] as const];
  });
}

/**
 * @pre model is a Brand model.
 * @post Returns bp → the text styles' declarations at it, as PHP TextStyles::declarations(): at base each style's size
 *       (px), weight, line height (leadingCss()), family (its font's stack), letter spacing (em), and its italic
 *       (-style) and case (-case) when set; at another breakpoint only the size, line height and letter spacing it sets
 *       there. A breakpoint no style sets a value at is left out.
 */
export function textStyleDeclarations(model: BrandModel): Partial<Record<Breakpoint, Array<readonly [string, string]>>> {
  const byBp: Partial<Record<Breakpoint, Array<readonly [string, string]>>> = { base: [] };
  for (const style of model.textStyles) {
    const s = style.slug;
    for (const bp of BREAKPOINTS) {
      const vars: Array<readonly [string, string]> = [];
      const size = style.sizes[bp];
      const leading = style.lineHeights[bp];
      const tracking = style.letterSpacings[bp];
      if (size !== undefined) {
        vars.push([`--fl-text-${s}`, `${cssNumber(size)}px`]);
      }
      if (bp === 'base') {
        vars.push([`--fl-text-${s}-weight`, cssNumber(style.weight)]);
      }
      if (leading !== undefined) {
        vars.push([`--fl-text-${s}-leading`, leadingCss(style, leading)]);
      }
      if (bp === 'base') {
        vars.push([`--fl-text-${s}-family`, fontStack(styleFont(model, style)?.family ?? '')]);
      }
      if (tracking !== undefined) {
        vars.push([`--fl-text-${s}-tracking`, `${cssNumber(tracking)}em`]);
      }
      if (bp === 'base' && style.italic) {
        vars.push([`--fl-text-${s}-style`, 'italic']);
      }
      if (bp === 'base' && style.case !== null) {
        vars.push([`--fl-text-${s}-case`, style.case]);
      }
      if (vars.length > 0) {
        byBp[bp] = [...(byBp[bp] ?? []), ...vars];
      }
    }
  }
  return byBp;
}

/**
 * @pre model is a Brand model.
 * @post Returns the declarations of every style's value at each breakpoint it sets one at, in its order, as PHP
 *       TextStyles::constants(): the size of each (--fl-text-<slug>--<bp>), and the line height and letter spacing of
 *       a style whose value varies per breakpoint (--fl-leading-<slug>--<bp>, --fl-tracking-<slug>--<bp>): the
 *       overrides a preset's textSize, lineHeight and letterSpacing reference.
 */
export function textStyleConstants(model: BrandModel): Array<readonly [string, string]> {
  const vars: Array<readonly [string, string]> = [];
  for (const style of model.textStyles) {
    const s = style.slug;
    for (const [bp, px] of perBreakpoint(style.sizes)) {
      vars.push([`--fl-text-${s}--${bp}`, `${cssNumber(px)}px`]);
    }
    const leadings = perBreakpoint(style.lineHeights);
    for (const [bp, ratio] of leadings.length > 1 ? leadings : []) {
      vars.push([`--fl-leading-${s}--${bp}`, leadingCss(style, ratio)]);
    }
    const trackings = perBreakpoint(style.letterSpacings);
    for (const [bp, em] of trackings.length > 1 ? trackings : []) {
      vars.push([`--fl-tracking-${s}--${bp}`, `${cssNumber(em)}em`]);
    }
  }
  return vars;
}

/**
 * @pre model is a Brand model.
 * @post Returns one block per breakpoint above base that textStyleDeclarations() gives values at, in breakpoint order,
 *       so a wider breakpoint's value comes later and wins where both apply.
 */
export function textStyleMedia(model: BrandModel): MediaBlock[] {
  const byBp = textStyleDeclarations(model);
  return BREAKPOINTS.flatMap((bp) => {
    const declarations = byBp[bp];
    return bp === 'base' || declarations === undefined ? [] : [{ bp, minWidth: MIN_WIDTHS[bp], declarations }];
  });
}

/** White and black, the keywords a custom value names (a gradient's stop, a shadow's colour), not tokens. */
const KEYWORDS: ReadonlyArray<readonly [string, string]> = [
  ['--fl-white', '#ffffff'],
  ['--fl-black', '#000000'],
];

/**
 * @pre model is a Brand model.
 * @post Returns '--fl-ground-<tone>-<ink>' and its CSS value for every tone and ink in order, as PHP
 *       BrandGrounds::declarations(): the colour's variable, in a color-mix() with transparent at its alpha; a colour the
 *       CSS does not draw (its group off) takes its default's.
 */
export function groundDeclarations(model: BrandModel): Array<readonly [string, string]> {
  const drawn = activeColors(model);
  const declarations: Array<readonly [string, string]> = [];
  for (const { tone } of GROUND_TONES) {
    for (const { ink } of GROUND_INKS) {
      const own = groundParts(model.grounds[tone][ink]);
      const { color, alpha } = own.color === 'white' || own.color === 'black' || drawn[own.color] !== undefined ? own : groundParts(GROUND_DEFAULTS[tone][ink]);
      const variable = `var(${color === 'white' || color === 'black' ? `--fl-${color}` : colorVar(model, color)})`;
      declarations.push([`--fl-ground-${tone}-${ink}`, alpha >= 100 ? variable : `color-mix(in srgb, ${variable} ${alpha}%, transparent)`]);
    }
  }
  return declarations;
}

/**
 * @pre model is a Brand model.
 * @post Returns each timing token's CSS variable and value in order, as PHP BrandTiming::declarations(): a duration in
 *       ms; a value that is no value of its token (timingValid()) takes the library's.
 */
export function timingDeclarations(model: BrandModel): Array<readonly [string, string]> {
  return TIMING_TOKENS.map(({ token, variable, kind, library }) => {
    const own: unknown = model.timing?.[token];
    const value = timingValid(kind, own) ? (own as number | string) : library;
    return [variable, kind === 'ms' ? `${value}ms` : String(value)] as const;
  });
}

/**
 * @pre model is a Brand model.
 * @post Returns the sections of the :root rule in CSS order, as PHP BrandCss::sections(): one per enabled colour group
 *       (its colours, --fl-<slug>), 'colors' (the colours of no group, --fl-c-<slug>, when there are any), 'keywords'
 *       (--fl-white and --fl-black), 'background tones' (groundDeclarations()), 'timing' (timingDeclarations()),
 *       'gradient' (when drawn), 'typography'
 *       (each font with a family), 'type scale' (the
 *       text styles' base values), 'text style values' (each value a style sets at a breakpoint,
 *       textStyleConstants()), 'spacing' (all but base), 'layout' and 'radius' (non-empty values only); an empty
 *       section only when the CSS writes it anyway.
 */
export function cssSections(model: BrandModel): CssSection[] {
  const sections: CssSection[] = [];
  const colors = activeColors(model);
  for (const group of activeGroups(model)) {
    const stops = model.colors.filter((c) => c.group === group && colors[c.slug] !== undefined).map((c) => [`--fl-${c.slug}`, colors[c.slug] as string] as const);
    sections.push({ title: group, tab: 'colors', declarations: stops });
  }
  const named = model.colors.filter((c) => c.group === null && colors[c.slug] !== undefined).map((c) => [colorVar(model, c.slug), colors[c.slug] as string] as const);
  if (named.length > 0) {
    sections.push({ title: 'colors', tab: 'colors', declarations: named });
  }
  sections.push({ title: 'keywords', tab: 'colors', declarations: KEYWORDS });
  sections.push({ title: 'background tones', tab: 'colors', declarations: groundDeclarations(model) });
  sections.push({ title: 'timing', tab: 'motion', declarations: timingDeclarations(model) });

  const { from, to } = model.gradient;
  sections.push({ title: 'gradient', tab: 'colors', declarations: gradientActive(model) ? [['--fl-gradient', `linear-gradient(90deg, var(${colorVar(model, from ?? '')}), var(${colorVar(model, to ?? '')}))`]] : [] });
  sections.push({ title: 'typography', tab: 'typography', declarations: model.fonts.filter((f) => f.family !== '').map((f) => [`--fl-font-${f.slug}`, fontStack(f.family)] as const) });
  sections.push({ title: 'type scale', tab: 'typography', declarations: textStyleDeclarations(model).base ?? [] });
  sections.push({ title: 'text style values', tab: 'typography', declarations: textStyleConstants(model) });

  const nonEmpty = (pairs: Array<readonly [string, string]>): Array<readonly [string, string]> => pairs.filter(([, v]) => v !== '');
  // The spacing base is the page's unit for a new value, no token.
  sections.push({ title: 'spacing', tab: 'spacing', declarations: nonEmpty(model.spacing.filter((e) => e.slug !== 'base').map((e) => [`--fl-spacing-${e.slug}`, e.value] as const)) });
  sections.push({ title: 'layout', tab: 'spacing', declarations: nonEmpty([['--fl-section-py', model.layout.sectionPy], ['--fl-section-px', model.layout.sectionPx], ['--fl-section-max', model.layout.sectionMax]]) });
  sections.push({ title: 'radius', tab: 'spacing', declarations: nonEmpty(model.radius.map((e) => [`--fl-radius-${e.slug}`, e.value] as const)) });

  // A colour group's section shows only with a colour: its slug may be one of the fixed titles.
  return sections.filter((section) => section.declarations.length > 0 || (section.tab !== 'colors' && ALWAYS_SHOWN.includes(section.title)));
}

/**
 * @pre none.
 * @post Returns '--fl-*' → value of every declaration of cssSections(model), in order (the :root values).
 */
export function cssVars(model: BrandModel): Record<string, string> {
  const vars: Record<string, string> = {};
  for (const section of cssSections(model)) {
    for (const [name, value] of section.declarations) {
      if (!(name in vars)) {
        vars[name] = value;
      }
    }
  }
  return vars;
}

/** PHP BrandCss::HEADER: the generated Brand CSS's first line. */
export const ROOT_HEADER = '/* Generated by Fields Library from Project Config (Brand). Do not edit: run `php craft fields-library/brand/export`. */';

/**
 * @pre fallback is a fallback face's metrics (PHP FontFallback::normalize()'s shape), its percentages to 2 decimals.
 * @post Returns the lines of its @font-face rule as PHP FontFallback::face() writes them.
 */
function fallbackFace(family: string, fallback: FontFallbackModel): string[] {
  const percent = (value: number): string => `${parseFloat(value.toFixed(2))}%`;
  return [
    '@font-face {',
    `  font-family: '${family} Fallback';`,
    `  src: local('${fallback.local}');`,
    `  size-adjust: ${percent(fallback.sizeAdjust)};`,
    `  ascent-override: ${percent(fallback.ascent)};`,
    `  descent-override: ${percent(fallback.descent)};`,
    `  line-gap-override: ${percent(fallback.lineGap)};`,
    '}',
  ];
}

/**
 * @pre model is a valid Brand model; fallbacks are PHP BrandCss::fallbacks() of it (family → fallback, in order).
 * @post Returns the text PHP BrandCss::rootCss() writes for model with no font file resolver: the header, each
 *       fallback face after a blank line and its comment, the :root rule (each section after a blank line, its
 *       comment and declarations indented two spaces), the text styles' media blocks, then the marks' block; ending
 *       with a newline. Uploaded fonts' faces need their files' URLs, which PHP resolves, so they are not written.
 */
export function rootCss(model: BrandModel, fallbacks: Readonly<Record<string, FontFallbackModel>>): string {
  const lines: string[] = [ROOT_HEADER];
  for (const [family, fallback] of Object.entries(fallbacks)) {
    lines.push('', `/* ${family} fallback: ${fallback.local} sized to its metrics, so nothing moves when it swaps in */`, ...fallbackFace(family, fallback));
  }
  lines.push(':root {');
  for (const section of cssSections(model)) {
    lines.push('', `  /* ${section.title} */`, ...section.declarations.map(([name, value]) => `  ${name}: ${value};`));
  }
  lines.push('}');
  for (const block of textStyleMedia(model)) {
    lines.push('', `@media (width >= ${block.minWidth}) {`, '  :root {', ...block.declarations.map(([name, value]) => `    ${name}: ${value};`), '  }', '}');
  }
  const marks = brandMarksCss(model);
  if (marks !== '') {
    lines.push('', '/* brand text marks: one class each, on the words an editor marks (docs/figma/TEXT-MARKS.md) */', marks);
  }
  const motions = motionsCss(model);
  if (motions !== '') {
    lines.push('', "/* brand motions: their keyframes and one class each, which a preset's Motion gives an element (docs/specs/MOTION.md) */", motions);
  }
  return `${lines.join('\n')}\n`;
}

/**
 * @pre sections are some of cssSections()'s.
 * @post Returns their CSS text as the generated file writes it inside :root: a comment line, then one
 *       declaration per line, sections separated by a blank line.
 */
export function cssText(sections: ReadonlyArray<CssSection>): string {
  return sections.map((section) => [`/* ${section.title} */`, ...section.declarations.map(([n, v]) => `${n}: ${v};`)].join('\n')).join('\n\n');
}

/**
 * @pre blocks come from textStyleMedia(); selector is the rule's selector.
 * @post Returns their CSS as PHP TextStyles::media() writes it: '@media (width >= <min>) {', the selector's rule with
 *       each declaration, closed; blocks separated by a blank line.
 */
export function mediaText(blocks: ReadonlyArray<MediaBlock>, selector = ':root'): string {
  return blocks
    .map((block) => [`@media (width >= ${block.minWidth}) {`, `  ${selector} {`, ...block.declarations.map(([n, v]) => `    ${n}: ${v};`), '  }', '}'].join('\n'))
    .join('\n\n');
}

/** The value of a mark's colour that paints it with the Brand's gradient (PHP BrandMarks::GRADIENT). */
export const MARK_GRADIENT = 'gradient';

/**
 * @pre none.
 * @post Returns whether the Brand's gradient is drawn: on, with both ends colours the CSS draws (PHP
 *       BrandMarks::gradientActive()).
 */
export function gradientActive(model: BrandModel): boolean {
  const colors = activeColors(model);
  const { enabled, from, to } = model.gradient;
  return enabled && from !== null && to !== null && colors[from] !== undefined && colors[to] !== undefined;
}

/** A gradient paints the text through its background: the background clipped to the glyphs, which are clear. */
/** The keywords a mark may paint with beside the Brand's colours, and their hex (PHP BrandMarks::KEYWORDS). */
const MARK_KEYWORDS: Record<string, string> = { white: '#ffffff', black: '#000000' };

const CLIP: ReadonlyArray<string> = ['-webkit-background-clip: text;', 'background-clip: text;', '-webkit-text-fill-color: transparent;', 'color: transparent;'];

/**
 * @pre n is a finite number.
 * @post Returns it as PHP BrandMarks::number() writes it: an integer without a fraction, any other number in decimals
 *       to the ten-thousandth with trailing zeros dropped, never in exponent form.
 */
export function markNumber(n: number): string {
  if (Number.isInteger(n)) {
    return String(n);
  }
  return n.toFixed(4).replace(/0+$/, '').replace(/\.$/, '');
}

/**
 * @pre mark is a mark of model; color gives a colour slug's CSS, gradient the Brand gradient's, font a font slug's
 *      family; size says whether its size is written (through its text style's variable).
 * @post Returns its declarations as PHP BrandMarks::declarations() does, only for what it sets: its colour, fill or
 *       the Brand's gradient, font, weight, italic, letter spacing, case, decoration and size. A colour, gradient, font
 *       or size the Brand does not draw is left out (the server refuses to save it), a fill whole when one of its
 *       colours is.
 */
function markDeclarations(mark: BrandMark, model: BrandModel, color: (slug: string) => string, gradient: string, font: (slug: string) => string, size: boolean): string[] {
  const active = { ...activeColors(model), ...MARK_KEYWORDS };
  const paint = (slug: string | null, opacity: number): string | null => {
    if (slug === null || opacity <= 0) {
      return 'transparent';
    }
    if (active[slug] === undefined) {
      return null;
    }
    return opacity >= 1 ? color(slug) : `color-mix(in srgb, ${color(slug)} ${markNumber(opacity * 100)}%, transparent)`;
  };
  const lines: string[] = [];
  const fill = mark.fill;
  if (mark.color === MARK_GRADIENT) {
    if (gradientActive(model)) {
      lines.push(`background-image: ${gradient};`, ...CLIP);
    }
  } else if (mark.color !== null) {
    const painted = paint(mark.color, 1);
    if (painted !== null) {
      lines.push(`color: ${painted};`);
    }
  } else if (fill !== null && 'gradient' in fill) {
    const stops = fill.gradient.stops.map((stop) => {
      const painted = paint(stop.color, stop.opacity);
      return painted === null ? null : `${painted} ${markNumber(stop.position)}%`;
    });
    if (!stops.includes(null)) {
      lines.push(`background-image: linear-gradient(${markNumber(fill.gradient.angle)}deg, ${stops.join(', ')});`, ...CLIP);
    }
  } else if (fill !== null) {
    const painted = paint(fill.color, fill.opacity);
    if (painted !== null) {
      lines.push(`color: ${painted};`);
    }
  }
  if (mark.font !== null && fontOf(model, mark.font) !== undefined) {
    lines.push(`font-family: ${font(mark.font)};`);
  }
  if (mark.weight !== null) {
    lines.push(`font-weight: ${mark.weight};`);
  }
  if (mark.italic !== null) {
    lines.push(`font-style: ${mark.italic ? 'italic' : 'normal'};`);
  }
  if (mark.letterSpacing !== null) {
    lines.push(`letter-spacing: ${markNumber(mark.letterSpacing)}em;`);
  }
  if (mark.case !== null) {
    lines.push(`${mark.case.endsWith('small-caps') ? 'font-variant-caps' : 'text-transform'}: ${mark.case};`);
  }
  if (mark.decoration !== null) {
    lines.push(`text-decoration-line: ${mark.decoration};`);
  }
  if (size && mark.size !== null && model.textStyles.some((style) => style.slug === mark.size)) {
    lines.push(`font-size: var(--fl-text-${mark.size});`);
  }
  return lines;
}

/**
 * @pre model is a Brand model whose marks have their slugs.
 * @post Returns the rules of its marks as PHP BrandMarks::css(): '.fl-mark-<slug> {…}' through the Brand's variables,
 *       its size included, blank-line separated; '' without marks.
 */
export function brandMarksCss(model: BrandModel): string {
  return model.marks
    .map((mark) => {
      const lines = markDeclarations(mark, model, (slug) => `var(${colorVar(model, slug)})`, 'var(--fl-gradient)', (slug) => `var(--fl-font-${slug})`, true);
      return `.fl-mark-${mark.slug} {\n${lines.map((line) => `  ${line}`).join('\n')}\n}`;
    })
    .join('\n\n');
}

/**
 * @pre mark is a mark of model; size says whether its size at base is written.
 * @post Returns its declarations as PHP BrandMarks::inline(): its colours as the model's hex, its font's family, and
 *       with size its text style's base size in px, for a page that holds no Brand variable.
 */
function markInline(mark: BrandMark, model: BrandModel, size: boolean): string[] {
  const colors = { ...activeColors(model), ...MARK_KEYWORDS };
  const hex = (slug: string): string => colors[slug] ?? 'currentColor';
  const gradient = gradientActive(model) ? `linear-gradient(90deg, ${hex(model.gradient.from ?? '')}, ${hex(model.gradient.to ?? '')})` : '';
  const lines = markDeclarations(mark, model, hex, gradient, (slug) => fontStack(fontOf(model, slug)?.family ?? ''), false);
  const base = mark.size === null ? undefined : model.textStyles.find((style) => style.slug === mark.size)?.sizes.base;
  if (size && base !== undefined) {
    lines.push(`font-size: ${markNumber(base)}px;`);
  }
  return lines;
}

/**
 * @pre mark is a mark of model.
 * @post Returns the inline CSS of a specimen of it on the Brand page, as PHP BrandMarks::specimens() writes a mark's:
 *       its colours as the draft's hex, its font's family and its size at base in px.
 */
export function markSpecimen(mark: BrandMark, model: BrandModel): string {
  return markInline(mark, model, true).join(' ');
}

/**
 * @pre model is a Brand model whose marks have their slugs.
 * @post Returns each mark's slug → {name, css} as PHP BrandMarks::specimens().
 */
export function markSpecimens(model: BrandModel): Record<string, MarkSpecimen> {
  return Object.fromEntries(model.marks.map((mark) => [mark.slug, { name: mark.name, css: markSpecimen(mark, model) }]));
}

/**
 * @pre model is a Brand model whose marks have their slugs.
 * @post Returns the CSS that draws its marks in a CKEditor field of the control panel, as PHP BrandMarks::editorCss():
 *       one '.ck-content .fl-mark-<slug> { … }' line each, with hex colours, families and no size; '' without marks.
 */
export function markEditorCss(model: BrandModel): string {
  return model.marks.map((mark) => `.ck-content .fl-mark-${mark.slug} { ${markInline(mark, model, false).join(' ')} }`).join('\n');
}

/** A font the page loads: a stylesheet URL, or an uploaded file. */
export interface FontLoad {
  readonly slug: string;
  readonly family: string;
  readonly href: string | null;
  readonly fileUrl: string | null;
}

/**
 * @pre assets maps asset uids to their info; pendingUrls maps a font slug to the URL of a file picked but not saved.
 * @post Returns what each font with a family loads, as PHP BrandFonts::list(): its own Google css2 URL, its
 *       stylesheet URL ('link'; null when empty) or, for 'upload', the file URL (pending pick, else the stored asset's).
 */
export function fontLoads(model: BrandModel, assets: Readonly<Record<string, BrandAsset>>, pendingUrls: Readonly<Record<string, string | null>> = {}): FontLoad[] {
  const loads: FontLoad[] = [];
  for (const font of model.fonts) {
    const family = font.family.trim();
    if (family === '') {
      continue;
    }
    const slug = font.slug;
    if (font.source === 'link') {
      loads.push({ slug, family, href: font.url.trim() === '' ? null : font.url.trim(), fileUrl: null });
    } else if (font.source === 'upload') {
      const pending = pendingUrls[slug];
      const fileUrl = pending !== undefined ? pending : font.assetUid !== null ? (assets[font.assetUid]?.url ?? null) : null;
      loads.push({ slug, family, href: null, fileUrl });
    } else {
      loads.push({ slug, family, href: `https://fonts.googleapis.com/css2?${googleFamily(family)}&display=swap`, fileUrl: null });
    }
  }
  return loads;
}

const SAFE_FONT_URL = /^(?:https?:\/\/|blob:|\/(?!\/))[^\s\\;{}<>()"\x00-\x1f\x7f]+$/i;

/**
 * @pre loads come from fontLoads().
 * @post Returns the @font-face rules of the uploaded fonts with a valid safe file URL (weights 100–900, swap), as the
 *       CSS writes them.
 */
export function fontFaces(loads: ReadonlyArray<FontLoad>): string {
  return loads
    .filter((load) => load.fileUrl !== null && SAFE_FONT_URL.test(load.fileUrl))
    .map((load) => `@font-face { font-family: '${load.family}'; src: url('${(load.fileUrl ?? '').replace(/'/g, '%27')}'); font-weight: 100 900; font-style: normal; font-display: swap; }`)
    .join('\n');
}
