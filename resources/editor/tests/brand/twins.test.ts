import { beforeAll, describe, expect, it } from 'vitest';
import { auditColors, auditSpacing, auditTypography, recalculateSpacing } from '../../src/brand/audits';
import { brandMarksCss, cssSections, cssText, cssVars, ensureFontVariants, fontFaces, fontLoads, googleFamily, markEditorCss, markNumber, markSpecimens, mediaText, rootCss, textStyleMedia } from '../../src/brand/css';
import { GROUND_DEFAULTS, activeColors, groupSlug, slugify, uniqueSlug } from '../../src/brand/model';
import { LIBRARY_MOTIONS, motionsFromCss, parseKeyframes, validEasing, writeKeyframes } from '../../src/brand/motions';
import { colorScale, hsl, inkOn, normalizeHex } from '../../src/brand/scale';
import { brands, scaleFixture, siteModel } from './support';

// The TS twins of the PHP Brand (docs/specs/BRAND-TOKENS.md §2–§3), checked against what PHP gives for the default
// Brand, this site's, one that uses every part the page reads and one loaded from a Figma file (fixtures/brand-v2.json),
// and the design audits (E103, E106, E107).

const NAMES = ['default', 'site', 'rich', 'figma'] as const;

/**
 * @pre css is BrandCss::rootCss() text.
 * @post Returns the lines of its :root rule, trimmed, blank lines left out.
 */
function rootLines(css: string): string[] {
  const start = css.indexOf(':root {\n') + 8;
  return css
    .slice(start, css.indexOf('\n}', start))
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => line !== '');
}

/**
 * @pre css is BrandCss::rootCss() text.
 * @post Returns min width → the declarations of each of its media queries, as written.
 */
function mediaBlocks(css: string): Record<string, string[]> {
  const blocks: Record<string, string[]> = {};
  for (const match of css.matchAll(/@media \(width >= ([^)]+)\) \{\n {2}:root \{\n([^}]*) {2}\}\n\}/g)) {
    blocks[match[1] as string] = (match[2] as string).split('\n').map((line) => line.trim()).filter((line) => line !== '');
  }
  return blocks;
}

describe('the generated Brand CSS (BRAND-TOKENS.md phase 5)', () => {
  it.each(NAMES)('writes the %s Brand\'s rootCss() byte for byte as PHP does', (name) => {
    const brand = brands[name];
    expect(rootCss(brand.model, brand.fallbacks)).toBe(brand.root);
  });
});

describe('colour scale', () => {
  it('matches the PHP ColorScale fixture stop for stop, including 300, 700 and 900', () => {
    for (const [hex, stops] of Object.entries(scaleFixture)) {
      expect(colorScale(hex)).toEqual(stops);
    }
    expect(Object.keys(colorScale('#4000ff'))).toEqual(['50', '100', '200', '300', '400', '500', '600', '700', '800', '900']);
  });

  it('normalizes a hex and rejects anything else', () => {
    expect(normalizeHex('4000FF')).toBe('#4000ff');
    expect(normalizeHex(' #abcdef ')).toBe('#abcdef');
    expect(normalizeHex('#abc')).toBeNull();
    expect(normalizeHex(42)).toBeNull();
    expect(colorScale('nope')).toEqual({});
  });

  it('computes HSL as the v1 audit did, and a readable ink', () => {
    expect(Math.round(hsl('#8a8478').s)).toBe(7);
    expect(hsl('#000000')).toEqual({ h: 0, s: 0, l: 0 });
    expect(inkOn('#f5f2ff')).toBe('#111111');
    expect(inkOn('#260099')).toBe('#ffffff');
  });
});

describe('CSS declarations', () => {
  it.each(NAMES)('declares exactly the :root variables of PHP BrandCss::vars() for the %s Brand, in the same order', (name) => {
    const vars = cssVars(siteModel(name));
    expect(vars).toEqual(brands[name].vars);
    expect(Object.keys(vars)).toEqual(Object.keys(brands[name].vars));
  });

  it.each(NAMES)('writes the :root sections of the %s Brand as BrandCss::rootCss() does', (name) => {
    expect(cssText(cssSections(siteModel(name))).split('\n').filter((line) => line !== '')).toEqual(rootLines(brands[name].root));
  });

  it.each(NAMES)('declares the %s Brand\'s text styles at the other breakpoints as TextStyles::media() does', (name) => {
    const ours = Object.fromEntries(textStyleMedia(siteModel(name)).map((block) => [block.minWidth, block.declarations.map(([n, v]) => `${n}: ${v};`)]));
    expect(ours).toEqual(mediaBlocks(brands[name].root));
  });

  it('declares an italic style\'s style and case at base, a percent line height rounded to the pixel, and each value at a breakpoint as a constant', () => {
    const model = siteModel('default');
    const h2 = model.textStyles.find((s) => s.slug === 'h2')!;
    Object.assign(h2, { italic: true, case: 'all-small-caps', lineHeightUnit: 'percent', sizes: { base: 30, lg: 44.856 }, lineHeights: { base: 1.07, lg: 1 } });
    const vars = cssVars(model);

    expect(vars['--fl-text-h2-leading']).toBe('round(1.07em, 1px)');
    expect(vars['--fl-text-h2-style']).toBe('italic');
    expect(vars['--fl-text-h2-case']).toBe('all-small-caps');
    expect(vars['--fl-text-h1-style'], 'an upright style declares none').toBeUndefined();
    expect(cssSections(model).find((s) => s.title === 'text style values')?.declarations.filter(([n]) => n.includes('h2'))).toEqual([
      ['--fl-text-h2--base', '30px'],
      ['--fl-text-h2--lg', '44.856px'],
      ['--fl-leading-h2--base', 'round(1.07em, 1px)'],
      ['--fl-leading-h2--lg', 'round(1em, 1px)'],
    ]);
    expect(vars['--fl-white']).toBe('#ffffff');
    expect(vars['--fl-black']).toBe('#000000');
  });

  it('declares a style with an md size at base and in the md media query, the wider breakpoints after the narrower', () => {
    const model = siteModel('default');
    const h1 = model.textStyles.find((s) => s.slug === 'h1')!;
    h1.sizes = { base: 40, md: 56 };
    h1.letterSpacings = { base: -0.02, xl: -0.03 };
    const caption = model.textStyles.find((s) => s.slug === 'caption')!;
    caption.lineHeights = { base: 1.6, sm: 1.4 };

    expect(cssVars(model)['--fl-text-h1']).toBe('40px');
    expect(cssVars(model)['--fl-text-h1-tracking']).toBe('-0.02em');
    expect(textStyleMedia(model)).toEqual([
      { bp: 'sm', minWidth: '40rem', declarations: [['--fl-text-caption-leading', '1.4']] },
      { bp: 'md', minWidth: '48rem', declarations: [['--fl-text-h1', '56px']] },
      { bp: 'xl', minWidth: '80rem', declarations: [['--fl-text-h1-tracking', '-0.03em']] },
    ]);
    expect(mediaText(textStyleMedia(model).slice(1, 2))).toBe('@media (width >= 48rem) {\n  :root {\n    --fl-text-h1: 56px;\n  }\n}');
  });

  it('draws only the groups that are on, and the gradient only when both ends are drawn', () => {
    const model = siteModel('site');
    model.colorGroups.find((g) => g.slug === 'secondary')!.enabled = false;
    model.gradient = { enabled: true, from: 'primary-500', to: 'secondary-500' };
    expect(cssSections(model).filter((s) => s.tab === 'colors').map((s) => s.title)).toEqual(['primary', 'neutral', 'keywords', 'background tones']);
    expect(cssVars(model)['--fl-secondary-500']).toBeUndefined();
    expect(cssVars(model)['--fl-gradient']).toBeUndefined();
    model.colorGroups.find((g) => g.slug === 'secondary')!.enabled = true;
    expect(cssVars(model)['--fl-gradient']).toBe('linear-gradient(90deg, var(--fl-primary-500), var(--fl-secondary-500))');
  });

  it('gives the Background tones the defaults PHP gives them, and draws a tone\'s colour as BrandGrounds does (P15)', () => {
    expect(GROUND_DEFAULTS).toEqual(siteModel('default').grounds);
    const model = siteModel('site');
    model.grounds.dark.ink = 'secondary-300';
    model.grounds.brand['ink-surface'] = 'black/35';
    expect(cssVars(model)['--fl-ground-dark-ink']).toBe('var(--fl-secondary-300)');
    expect(cssVars(model)['--fl-ground-brand-ink-surface']).toBe('color-mix(in srgb, var(--fl-black) 35%, transparent)');
    model.colorGroups.find((g) => g.slug === 'secondary')!.enabled = false;
    expect(cssVars(model)['--fl-ground-dark-ink']).toBe('var(--fl-neutral-50)');
  });

  beforeAll(async () => {
    await ensureFontVariants();
  });

  it('asks for the optical size axis of a family that has one, and omits non-existent weights like Instrument Serif', () => {
    expect(googleFamily('DM Sans')).toBe('family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700');
    expect(googleFamily('Inter')).toBe('family=Inter:wght@400;500;600;700');
    expect(googleFamily('Open Sans')).toBe('family=Open+Sans:wght@400;500;600;700');
    expect(googleFamily('Instrument Serif')).toBe('family=Instrument+Serif:wght@400');
    expect(googleFamily('Crimson Text')).toBe('family=Crimson+Text:wght@400;600;700');
  });

  it('loads every font with a family, Google, link or uploaded, the pending pick first', () => {
    const model = siteModel('rich');
    expect(fontLoads(model, {})).toEqual([
      { slug: 'principal', family: 'Manrope', href: 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap', fileUrl: null },
      { slug: 'secondary', family: 'Playfair Display', href: 'https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;500;600;700&display=swap', fileUrl: null },
    ]);
    model.fonts[0] = { slug: 'principal', family: 'Brand Sans', source: 'upload', url: '', assetUid: 'u1', fallback: null };
    const assets = { u1: { uid: 'u1', title: 'Brand', filename: 'b.woff2', url: 'https://cdn.example/b.woff2' } };
    expect(fontLoads(model, assets)[0]?.fileUrl).toBe('https://cdn.example/b.woff2');
    expect(fontLoads(model, assets, { principal: 'https://cdn.example/new.woff2' })[0]?.fileUrl).toBe('https://cdn.example/new.woff2');
    expect(fontFaces(fontLoads(model, assets))).toBe("@font-face { font-family: 'Brand Sans'; src: url('https://cdn.example/b.woff2'); font-weight: 100 900; font-style: normal; font-display: swap; }");
  });
});

describe('the model', () => {
  it('reads the colours the CSS draws as BrandModel::activeColors(): an enabled group\'s and those of no group', () => {
    const colors = activeColors(siteModel('rich'));
    expect(colors['sand-500']).toBe('#d8c3a5');
    expect(colors.accent).toBe('#ff6600');
    expect(colors['sky-500']).toBeUndefined();
  });

  it('gives a new group the slug of its name, unique, never a library group\'s or a removed one\'s, and no other colour\'s', () => {
    const model = siteModel('rich');
    const saved = siteModel('rich');
    expect(slugify('  Warm Sand! ')).toBe('warm-sand');
    expect(slugify('***')).toBe('color');
    expect(uniqueSlug('neutral', [])).toBe('neutral-2');
    expect(groupSlug('Warm Sand', model, saved, null)).toBe('warm-sand');
    expect(groupSlug('Primary', model, saved, null)).toBe('primary-2');
    expect(groupSlug('Sand', model, saved, null)).toBe('sand-2');
    model.colorGroups = model.colorGroups.filter((g) => g.slug !== 'sky');
    model.colors = model.colors.filter((c) => c.group !== 'sky');
    expect(groupSlug('Sky', model, saved, null), 'a group removed since the save').toBe('sky-2');
    model.colors.push({ slug: 'mint-500', group: null, hex: '#aaffcc', name: 'Mint' });
    expect(groupSlug('Mint', model, saved, null), 'a named colour holds mint-500').toBe('mint-2');
  });
});

describe('design audits', () => {
  it('passes this site\'s colours and flags the v1 colour rules, including >2 enabled accents', () => {
    expect(auditColors(siteModel()).map((f) => f.status)).toEqual(['ok', 'ok', 'ok', 'ok']);
    const model = siteModel();
    model.colors.find((c) => c.slug === 'neutral-500')!.hex = '#3366cc';
    model.colorGroups[1]!.role = model.colorGroups[0]!.role;
    model.colorGroups.push({ slug: 'sand', name: 'Sand', role: 'Warmth', enabled: true });
    model.gradient = { enabled: true, from: 'primary-500', to: 'primary-500' };
    const warned = auditColors(model).filter((f) => f.status === 'warn').map((f) => f.rule);
    expect(warned).toEqual(['neutral-low-saturation', 'chrome-accent-max-2', 'chrome-roles-distinct', 'gradient-stops-distinct']);
    model.gradient.to = 'sand-500';
    expect(auditColors(model).find((f) => f.rule === 'gradient-uses-existing-colors')?.status).toBe('warn');
  });

  it('flags small main body text, too many weights and an unused secondary font, while leaving body-sm at 14px ok', () => {
    const model = siteModel();
    expect(auditTypography(model).filter((f) => f.status === 'warn')).toEqual([]);
    model.textStyles.find((s) => s.slug === 'body-md')!.sizes.base = 14;
    expect(auditTypography(model).filter((f) => f.status === 'warn').map((f) => f.rule)).toEqual(['body-min-size']);
    model.textStyles.find((s) => s.slug === 'body-md')!.sizes.base = 16;
    model.textStyles[0]!.weight = 300;
    model.textStyles[1]!.weight = 700;
    model.fonts.push({ slug: 'secondary', family: 'Inter', source: 'google', url: '', assetUid: null, fallback: null });
    expect(auditTypography(model).filter((f) => f.status === 'warn').map((f) => f.rule)).toEqual(['closed-weight-system', 'secondary-font-used']);
  });

  it('flags a non-increasing scale and invalid lengths, while normalizing rem/em against px', () => {
    const model = siteModel();
    expect(auditSpacing(model).every((f) => f.status === 'ok')).toBe(true);
    // 16px (md) < 2rem (32px, lg) < 64px (xl); .5rem is valid for base.
    model.spacing.find((e) => e.slug === 'lg')!.value = '2rem';
    model.spacing.find((e) => e.slug === 'base')!.value = '.5rem';
    expect(auditSpacing(model).every((f) => f.status === 'ok')).toBe(true);

    model.spacing.find((e) => e.slug === 'lg')!.value = '8px';
    model.spacing.find((e) => e.slug === 'base')!.value = '4';
    model.radius.find((e) => e.slug === 'md')!.value = 'big';
    expect(auditSpacing(model).map((f) => f.status)).toEqual(['warn', 'warn', 'warn']);
  });

  it('recalculates the scale from the base unit, keeping its unit (E107)', () => {
    expect(recalculateSpacing('4px')).toEqual({ xs: '4px', sm: '8px', md: '16px', lg: '32px', xl: '64px', '2xl': '128px' });
    expect(recalculateSpacing('0.25rem')).toEqual({ xs: '0.25rem', sm: '0.5rem', md: '1rem', lg: '2rem', xl: '4rem', '2xl': '8rem' });
    expect(recalculateSpacing('junk').xs).toBe('4px');
  });
});

describe('the text marks', () => {
  it.each(NAMES)('draws each mark of the %s Brand through its variables as PHP BrandMarks::css(), rule for rule', (name) => {
    expect(brandMarksCss(siteModel(name))).toBe(brands[name].marksCss);
  });

  it.each(NAMES)('draws the %s Brand\'s marks in the CP editor with the hex and families of PHP BrandMarks::editorCss()', (name) => {
    expect(markEditorCss(siteModel(name))).toBe(brands[name].editorCss);
  });

  it.each(NAMES)('gives the %s Brand\'s marks the specimens of PHP BrandMarks::specimens(), their size at base included', (name) => {
    expect(markSpecimens(siteModel(name))).toEqual(brands[name].specimens);
  });

  it('draws a fill below full opacity as a colour mix, a gradient fill stop by stop, a letter spacing and a size', () => {
    const marks = brands.rich.marksCss;
    expect(marks).toContain('.fl-mark-faded {\n  color: color-mix(in srgb, var(--fl-primary-500) 35%, transparent);\n  letter-spacing: 0.05em;\n  font-size: var(--fl-text-h3);\n}');
    expect(marks).toContain('background-image: linear-gradient(135deg, var(--fl-sand-500) 0%, color-mix(in srgb, var(--fl-primary-500) 50%, transparent) 60%, transparent 100%);');
    expect(brands.figma.editorCss).toContain('font-style: normal;');
  });

  it('leaves out a fill whose colour the Brand does not draw, as the server refuses to save it', () => {
    const model = siteModel('rich');
    model.colorGroups.find((g) => g.slug === 'sand')!.enabled = false;
    const sunset = markSpecimens(model).sunset?.css ?? '';
    expect(sunset).not.toContain('background-image');
    expect(sunset).toContain('font-size: 56px;');
  });

  it('writes numbers as PHP BrandMarks::number(): to the ten-thousandth, never in exponent form', () => {
    expect(markNumber(15.13)).toBe('15.13');
    expect(markNumber(1 / 3)).toBe('0.3333');
    expect(markNumber(0.00001)).toBe('0');
    expect(markNumber(35.00000000000001)).toBe('35');
  });
});

describe('motions (docs/specs/MOTION.md, the twin of PHP BrandMotions)', () => {
  it('reads the library\'s keyframes as PHP parsed them and writes them back the same', () => {
    const motions = brands.default.model.motions;

    expect(motions.map((m) => m.slug)).toEqual(LIBRARY_MOTIONS);
    for (const motion of motions) {
      expect(parseKeyframes(writeKeyframes(motion.keyframes)), motion.slug).toEqual(motion.keyframes);
      expect(validEasing(motion.easing), motion.slug).toBe(true);
    }
  });

  it('refuses keyframes PHP refuses: a rule after the block, a url, quotes, a property it does not allow, a variable not the Brand\'s', () => {
    for (const css of ['from { opacity: 0 } } body { color: red } x {', 'from { background-position: url(https://e.test/x.png) }', 'from { transform: "x" }', 'from { width: 0 }', 'from { color: var(--evil) }', '.x { opacity: 0 }', '   ']) {
      expect(parseKeyframes(css), css).toBeNull();
    }
    expect(parseKeyframes('to { color: var(--fl-primary-500) }')).toEqual([{ at: ['to'], declarations: [['color', 'var(--fl-primary-500)']] }]);
  });

  it('reads the motions pasted CSS declares, each with the timing of the animation that names it, and names those it leaves out', () => {
    const { motions, skipped } = motionsFromCss(`
      /* from a design tool */
      @keyframes glow-pulse { 0%, 100% { opacity: .6 } 50% { opacity: 1; filter: blur(0) } }
      @keyframes grow { from { width: 0 } to { width: 100% } }
      @keyframes slide_up { from { transform: translateY(12px) } to { transform: none } }
      .badge { animation: glow-pulse 1.2s cubic-bezier(0.4, 0, 0.2, 1) infinite; }
      .card { animation: slide_up 400ms ease-in 2 both; }
    `);

    expect(skipped).toEqual(['grow']);
    expect(motions.map(({ name, duration, easing, iterations }) => ({ name, duration, easing, iterations }))).toEqual([
      { name: 'Glow pulse', duration: 1200, easing: 'cubic-bezier(0.4, 0, 0.2, 1)', iterations: 'infinite' },
      { name: 'Slide up', duration: 400, easing: 'ease-in', iterations: '2' },
    ]);
    expect(motions[0]?.keyframes).toEqual([{ at: ['0%', '100%'], declarations: [['opacity', '.6']] }, { at: ['50%'], declarations: [['opacity', '1'], ['filter', 'blur(0)']] }]);
  });
});

