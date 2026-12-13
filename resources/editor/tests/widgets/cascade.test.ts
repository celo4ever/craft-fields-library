import { describe, expect, it } from 'vitest';
import { effectiveValue, inheritedText, inheritedValue, ownValue, prefixedClass, scopeLabel, styleMap } from '../../src/widgets/cascade';
import { cssLengthPx } from '../../src/widgets/units';
import { isNamed, menuOption, optionText, scaleOptions, sizedSections, splitOptions } from '../../src/widgets/layout';
import { groupOptions } from '../../src/widgets/useWidgetGroup';
import { previewStyle, previewText } from '../../src/widgets/preview';
import { registry } from '../core/support';

const base = { bp: 'base', state: null };

describe('styleMap and ownValue', () => {
  it('reads a scalar as base and a map by scope key', () => {
    expect(styleMap('md')).toEqual({ base: 'md' });
    expect(styleMap(undefined)).toEqual({});
    expect(ownValue('md', base)).toBe('md');
    expect(ownValue({ base: 'a', md: 'b', 'md:hover': 'c', hover: 'd' }, { bp: 'md', state: 'hover' })).toBe('c');
    expect(ownValue({ base: 'a' }, { bp: 'md', state: null })).toBeNull();
  });
});

describe('inheritedValue (E40, §0.2.8)', () => {
  it('gives the nearest smaller breakpoint value, mobile-first', () => {
    const value = { base: 'a', md: 'b' };
    expect(inheritedValue(value, { bp: 'sm', state: null }, registry)).toEqual({ value: 'a', from: 'base' });
    expect(inheritedValue(value, { bp: 'xl', state: null }, registry)).toEqual({ value: 'b', from: 'md' });
    expect(inheritedValue(value, { bp: 'md', state: null }, registry)).toBeNull();
    expect(inheritedValue(value, base, registry)).toBeNull();
    expect(inheritedValue(undefined, { bp: 'lg', state: null }, registry)).toBeNull();
  });

  it('lets a state value at any smaller breakpoint outrank plain values, then falls back to them', () => {
    const value = { base: 'a', lg: 'b', hover: 'h' };
    expect(inheritedValue(value, { bp: 'xl', state: 'hover' }, registry)).toEqual({ value: 'h', from: 'hover' });
    expect(inheritedValue({ base: 'a', lg: 'b' }, { bp: 'xl', state: 'hover' }, registry)).toEqual({ value: 'b', from: 'lg' });
    expect(inheritedValue({ base: 'a' }, { bp: 'base', state: 'hover' }, registry)).toEqual({ value: 'a', from: 'base' });
  });

  it('effectiveValue is the own value, else the inherited one', () => {
    expect(effectiveValue({ base: 'a', md: 'b' }, { bp: 'md', state: null }, registry)).toBe('b');
    expect(effectiveValue({ base: 'a' }, { bp: 'md', state: null }, registry)).toBe('a');
    expect(effectiveValue({}, { bp: 'md', state: null }, registry)).toBeNull();
  });
});

describe('scopeLabel and inheritedText', () => {
  it('names breakpoints by the registry label, base as Base, states after the breakpoint', () => {
    expect(scopeLabel('base', registry)).toBe('Base');
    expect(scopeLabel('md', registry)).toBe('Tablet');
    expect(scopeLabel('hover', registry)).toBe('Base Hover');
    expect(scopeLabel('lg:hover', registry)).toBe('Desktop Hover');
    expect(scopeLabel('groupHover', registry)).toBe('Base Component hover');
    expect(scopeLabel('lg:groupHover', registry)).toBe('Desktop Component hover');
    expect(inheritedText('Tablet')).toBe('inherited from Tablet');
  });
});

describe('prefixedClass (E26 copy)', () => {
  it('prefixes every token of the value class with the key prefixes', () => {
    expect(prefixedClass('textAlign', 'base', 'center', registry)).toBe('text-center');
    expect(prefixedClass('textAlign', 'md', 'center', registry)).toBe('md:text-center');
    expect(prefixedClass('textColor', 'hover', 'white', registry)).toBe('hover:text-white');
    expect(prefixedClass('textColor', 'groupHover', 'white', registry)).toBe('group-hover/fl:text-white');
    expect(prefixedClass('fxDuration', 'base', '500', registry)).toBe('[--fl-fx-duration:500ms]');
    expect(prefixedClass('hoverEffect', 'base', 'icon-slide', registry)?.split(' ')[0]).toBe('motion-safe:[&_svg]:transition-transform');
    expect(prefixedClass('textAlign', 'md', 'nope', registry)).toBeNull();
    expect(prefixedClass('nope', 'md', 'center', registry)).toBeNull();
  });
});

describe('layout helpers', () => {
  const values = (group: string) => groupOptions(registry.groups[group] ?? null, registry.display?.values[group]);

  it('keeps short lists whole and splits long scales into named buttons and a list', () => {
    expect(splitOptions(values('borderRadius')).listed).toEqual([]);
    const gap = splitOptions(values('gap'));
    expect(gap.buttons.map((o) => o.value)).toEqual(['xs', 'sm', 'md', 'lg', 'xl', '2xl']);
    expect(gap.listed.some((o) => o.value === '4')).toBe(true);
    expect(gap.buttons.every(isNamed)).toBe(true);
  });

  it('keeps the library\'s steps as buttons and lists a design\'s own lengths with the numbers, by size (BRAND-TOKENS.md phase 6)', () => {
    const gap = values('gap');
    const own = (value: string, px: number) => ({ ...gap[0]!, value, label: value, provenance: 'design' as const, px });
    // A Figma file's spacing in its own order, as the Brand lists it.
    const split = splitOptions([...gap, own('space-200', 200), own('space-7', 7), own('space-24', 24)]);
    expect(split.buttons.map((o) => o.value)).toEqual(['xs', 'sm', 'md', 'lg', 'xl', '2xl']);
    const listed = split.listed.map((o) => o.value);
    expect(listed.slice(listed.indexOf('1.5'), listed.indexOf('2') + 1)).toEqual(['1.5', 'space-7', '2']);
    expect(listed.indexOf('space-24')).toBe(listed.indexOf('6') + 1);
    expect(split.listed.filter((o) => o.px !== null).map((o) => o.px)).toEqual([...split.listed.filter((o) => o.px !== null).map((o) => o.px as number)].sort((a, b) => a - b));
  });

  it('lists the text styles\' values under their style in the select, whatever the length, the named values as buttons', () => {
    const leading = values('lineHeight');
    const styled = (value: string, group: string, breakpoint: string) => ({ ...leading[0]!, value, label: `${group} · ${breakpoint}`, provenance: 'design' as const, group, breakpoint });
    const split = splitOptions([styled('h1--base', 'Heading 1', 'base'), styled('h1--lg', 'Heading 1', 'lg'), styled('h2--lg', 'Heading 2', 'lg'), ...leading]);
    expect(split.buttons.map((o) => o.value)).toEqual(leading.map((o) => o.value));
    expect(split.listed.map((o) => o.value)).toEqual(['h1--base', 'h1--lg', 'h2--lg']);
    const name = (key: string) => scopeLabel(key, registry);
    expect(menuOption(split.listed[1]!, name)).toEqual({ value: 'h1--lg', label: 'Desktop', detail: null, group: 'Heading 1' });
    expect(menuOption({ ...split.listed[1]!, px: 56 }, name).detail).toBe('56px');
    expect(menuOption(leading[0]!, name)).toEqual({ value: leading[0]!.value, label: leading[0]!.label, detail: null, group: null });
  });

  it('lists the Brand\'s tokens first, by size, under «Brand spacing» or «Brand radius», then the scale (the panel review, 2026-11-28)', () => {
    const vars = { '--fl-spacing-xs': '4px', '--fl-spacing-sm': '8px', '--fl-spacing-md': '16px', '--fl-spacing-lg': '24px', '--fl-spacing-xl': '32px', '--fl-spacing-2xl': '48px' };
    const size = groupOptions(registry.groups.size ?? null, registry.display?.values.size, vars);
    const listed = scaleOptions(sizedSections(size).fixed);
    const brand = listed.filter((o) => o.group === 'Brand spacing');
    expect(brand.map((o) => o.value)).toEqual(['xs', 'sm', 'md', 'lg', 'xl', '2xl']);
    expect(listed.slice(0, brand.length)).toEqual(brand);
    expect(listed.slice(brand.length).every((o) => o.group === 'Scale')).toBe(true);
    expect(listed.find((o) => o.value === '4')).toMatchObject({ group: 'Scale', px: 16 });

    const corners = scaleOptions(groupOptions(registry.groups.borderRadius ?? null, registry.display?.values.borderRadius, { '--fl-radius-sm': '4px', '--fl-radius-md': '8px', '--fl-radius-lg': '16px' }));
    expect(corners.filter((o) => o.group === 'Brand radius').map((o) => o.value)).toEqual(['sm', 'md', 'lg']);

    // A list with no Brand token, or only Brand tokens, takes no heading; a text style's values keep theirs.
    const scaleOnly = values('marginTop').filter((o) => o.var === null);
    expect(scaleOptions(scaleOnly)).toEqual(scaleOnly);
    const leading = values('lineHeight');
    const styled = { ...leading[0]!, value: 'h1--base', group: 'Heading 1', breakpoint: 'base', var: '--fl-leading-h1--base' };
    expect(scaleOptions([styled, ...leading]).find((o) => o.value === 'h1--base')?.group).toBe('Heading 1');
  });

  it('labels with px and splits size groups by their display data', () => {
    const gap = values('gap').find((o) => o.value === '4');
    expect(gap && optionText(gap)).toBe('4 · 16px');
    // A Brand token takes its size from its variable, as the Brand gives it (BRAND-TOKENS.md phase 6).
    const token = groupOptions(registry.groups.gap ?? null, registry.display?.values.gap, { '--fl-spacing-lg': '40px' }).find((o) => o.value === 'lg');
    expect(token && optionText(token)).toBe('lg · 40px');
    expect(values('gap').find((o) => o.value === 'lg')?.px).toBeNull();
    const sized = sizedSections(values('imageWidth'));
    expect(sized.keywords.map((o) => o.value)).toEqual(['auto', 'full', 'screen', 'fit', 'min', 'max']);
    expect(sized.relative.map((o) => o.value)).toContain('45%');
    expect(sized.fixed.map((o) => o.value)).toContain('100px');
  });

  it('reads CSS lengths and previews', () => {
    expect(cssLengthPx('56px')).toBe(56);
    expect(cssLengthPx('2rem')).toBe(32);
    expect(cssLengthPx('clamp(1rem, 2vw, 3rem)')).toBeNull();
    expect(cssLengthPx(undefined)).toBeNull();
    expect(previewStyle({ fontWeight: '700', 'bad key': 'x', '--fl-x': '1' })).toEqual({ fontWeight: '700', '--fl-x': '1' });
    const weight = values('fontWeight').find((o) => o.value === 'bold');
    const radius = values('borderRadius').find((o) => o.value === 'full');
    expect(weight && previewText(weight)).toBe('Aa');
    expect(radius && previewText(radius)).toBe('Full');
  });
});
