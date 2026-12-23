import { describe, expect, it } from 'vitest';
import { compileNode } from '../../src/core/compile';
import {
  CUSTOM_KINDS,
  canonicalCustom,
  classFor,
  customPattern,
  customValue,
  isCustomValue,
  lookupGroup,
  normalizeStyle,
  resolveValueKey,
} from '../../src/core/normalize';
import type { CustomKind, GroupDef, Registry } from '../../src/core/types';
import { prefixedClass } from '../../src/widgets/cascade';
import { expectInvalidValue, mini, withGroup } from '../helpers/fixture';
import { registry as real } from './support';

/**
 * The exact values of docs/figma/I3B-EXACT-VALUES.md in the TS engine. The generated fixture
 * (compile-vocabulary.json) pins the parity with PHP on the real registry; these cases add a group that is both
 * responsive and stateful (`md:hover`), which the real registry does not have with custom values.
 */

/** mini's textColor (responsive, hover) taking exact lengths as `w-[{v}]`, with an alias `wide` → `white`. */
const registry: Registry = withGroup(mini.registry, 'textColor', {
  custom: { kind: 'length', class: 'w-[{v}]' },
  aliases: { wide: 'white' },
  values: [...(mini.registry.groups.textColor?.values ?? []), { value: '100px', class: 'w-[100px]' }],
});

/**
 * @pre name is a key of from.groups.
 * @post Returns the group definition, failing the test when it is missing.
 */
function group(name: string, from: Registry = registry): GroupDef {
  const def = lookupGroup(from, name);
  if (def === null) {
    throw new Error(`Group ${name} missing from the test registry.`);
  }
  return def;
}

describe('canonicalCustom', () => {
  it.each<[CustomKind, string, string | null]>([
    ['length', '547px', '547px'],
    ['length', '547.0px', '547px'],
    ['length', '547.50px', '547.5px'],
    ['length', '0547px', '547px'],
    ['length', '0.00px', '0px'],
    ['length', '0.5px', '0.5px'],
    ['length', '547', null],
    ['length', '2rem', null],
    ['length', '-4px', null],
    ['length', '+4px', null],
    ['length', '.5px', null],
    ['length', '5.px', null],
    ['length', '5px\n', null],
    ['ratio', '1.1', '1.1'],
    ['ratio', '1.10', '1.1'],
    ['ratio', '2.0', '2'],
    ['ratio', '1.1px', null],
    ['ratio', '110%', null],
    ['em', '-0.02em', '-0.02em'],
    ['em', '-0.020em', '-0.02em'],
    ['em', '-0.0em', '0em'],
    ['em', '0.1em', '0.1em'],
    ['em', '+0.1em', null],
    ['em', '0.1', null],
    ['percent', '15%', '15%'],
    ['percent', '072.20%', '72.2%'],
    ['percent', '0.0%', '0%'],
    ['percent', '15', null],
    ['percent', '-5%', null],
    ['percent', '0.15', null],
    ['ms', '400ms', '400ms'],
    ['ms', '0450.0ms', '450ms'],
    ['ms', '400', null],
    ['ms', '0.4s', null],
    ['ms', '-100ms', null],
    ['gradient', 'linear-gradient(135deg,var(--fl-c-navy)_16.67%,transparent_83.33%)', 'linear-gradient(135deg,var(--fl-c-navy)_16.67%,transparent_83.33%)'],
    ['gradient', 'linear-gradient(0135.50deg,var(--fl-c-navy)_-0.0%,transparent_100.00%)', 'linear-gradient(135.5deg,var(--fl-c-navy)_0%,transparent_100%)'],
    ['gradient', 'linear-gradient(90deg,var(--fl-c-primary-050)_0%,var(--fl-c-0)_100%)', 'linear-gradient(90deg,var(--fl-c-primary-050)_0%,var(--fl-c-0)_100%)'],
    [
      'gradient',
      'linear-gradient(90deg,color-mix(in_srgb,var(--fl-c-navy)_050%,transparent)_-12.5%,transparent_112.50%)',
      'linear-gradient(90deg,color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)_-12.5%,transparent_112.5%)',
    ],
    ['gradient', 'radial-gradient(50%_120px_at_25%_75%,var(--fl-c-a)_0%,var(--fl-c-b)_50%,transparent_100%)', 'radial-gradient(50%_120px_at_25%_75%,var(--fl-c-a)_0%,var(--fl-c-b)_50%,transparent_100%)'],
    ['gradient', 'radial-gradient(circle_at_092%_8.0%,var(--fl-c-a)_0%,transparent_60%)', 'radial-gradient(circle_at_92%_8%,var(--fl-c-a)_0%,transparent_60%)'],
    ['gradient', 'radial-gradient(circle_10px_at_50%_50%,var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'radial-gradient(ellipse_at_50%_50%,var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'radial-gradient(circle,var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'radial-gradient(circle_at_50%_50%,var(--fl-c-a)_01.0px,transparent_1.00px)', 'radial-gradient(circle_at_50%_50%,var(--fl-c-a)_1px,transparent_1px)'],
    ['gradient', 'linear-gradient(to_right,var(--fl-c-a)_1em,transparent_1em)', null],
    ['gradient', 'conic-gradient(from_-90deg_at_50%_50%,var(--fl-c-a)_0%,var(--fl-c-a)_100%)', 'conic-gradient(from_-90deg_at_50%_50%,var(--fl-c-a)_0%,var(--fl-c-a)_100%)'],
    ['gradient', 'linear-gradient(90deg,var(--fl-c-a)_0%)', null],
    ['gradient', 'linear-gradient(90deg,#051b1d_0%,transparent_100%)', null],
    ['gradient', 'linear-gradient(90deg,red_0%,transparent_100%)', null],
    ['gradient', 'linear-gradient(90deg,var(--fl-c-a),transparent_100%)', null],
    ['gradient', 'linear-gradient(90deg, var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'linear-gradient(to_right,var(--fl-c-a)_0%,transparent_100%)', 'linear-gradient(to_right,var(--fl-c-a)_0%,transparent_100%)'],
    ['gradient', 'linear-gradient(to_bottom_right_in_oklab,color-mix(in_oklab,var(--fl-black)_80%,transparent)_0%,transparent_100%)', 'linear-gradient(to_bottom_right_in_oklab,color-mix(in_oklab,var(--fl-black)_80%,transparent)_0%,transparent_100%)'],
    ['gradient', 'linear-gradient(to_middle,var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'linear-gradient(to_left_right,var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'linear-gradient(90deg,var(--tw-a)_0%,transparent_100%)', null],
    ['gradient', 'radial-gradient(-50%_50%_at_50%_50%,var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'diamond-gradient(var(--fl-c-a)_0%,transparent_100%)', null],
    ['gradient', 'linear-gradient(90deg,var(--fl-c-a)_0%,transparent_100%)\n', null],
    ['shadow', '0px_-4px_20px_0px_#0000001a', '0px_-4px_20px_0px_#0000001a'],
    ['shadow', '00px_-04.0px_20.50px_0px_var(--fl-c-navy)', '0px_-4px_20.5px_0px_var(--fl-c-navy)'],
    ['shadow', '-0px_-0.0px_0px_-0px_#000000', '0px_0px_0px_0px_#000000'],
    [
      'shadow',
      'inset_0px_2px_4px_0px_#0000000d,0px_1px_2px_0px_color-mix(in_srgb,var(--fl-c-navy)_050%,transparent)',
      'inset_0px_2px_4px_0px_#0000000d,0px_1px_2px_0px_color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)',
    ],
    ['shadow', '0px_4px_-6px_0px_#0000001a', null],
    ['shadow', '0px_4px_6px_0px_#0000001A', null],
    ['shadow', '0px_4px_6px_#0000001a', null],
    ['shadow', '0px_4px_6px_0px_red', null],
    ['shadow', '0px_4px_6px_0px_rgb(0_0_0/0.1)', null],
    ['stroke', '0px_-0.5px_0px_0px_var(--fl-c-navy)', '0px_-0.5px_0px_0px_var(--fl-c-navy)'],
    ['stroke', '00.50px_0px_0px_0px_var(--fl-c-a),-0.0px_01px_0px_0px_var(--fl-c-a)', '0px_1px_0px_0px_var(--fl-c-a),0.5px_0px_0px_0px_var(--fl-c-a)'],
    ['stroke', '-2px_0px_0px_0px_color-mix(in_srgb,var(--fl-c-a)_050%,transparent)', '-2px_0px_0px_0px_color-mix(in_srgb,var(--fl-c-a)_50%,transparent)'],
    ['stroke', '0px_1px_0px_0px_var(--fl-c-a),0px_2px_0px_0px_var(--fl-c-a)', null],
    ['stroke', '0px_1px_0px_0px_var(--fl-c-a),1px_0px_0px_0px_var(--fl-c-b)', null],
    ['stroke', '1px_1px_0px_0px_var(--fl-c-a)', null],
    ['stroke', '0px_0px_0px_0px_var(--fl-c-a)', null],
    ['stroke', '0px_1px_2px_0px_var(--fl-c-a)', null],
    ['stroke', '0px_1px_0px_0px_#000000', null],
    ['stroke', 'inset_0px_1px_0px_0px_var(--fl-c-a)', null],
  ])('%s %j → %j, as Registry::canonicalCustom', (kind, value, expected) => {
    expect(canonicalCustom(kind, value)).toBe(expected);
  });

  it('reads each kind with the pattern Registry::customPattern exports', () => {
    expect(customPattern('length').source).toBe('^\\d+(?:\\.\\d+)?px$');
    expect(customPattern('ratio').source).toBe('^\\d+(?:\\.\\d+)?$');
    expect(customPattern('em').source).toBe('^-?\\d+(?:\\.\\d+)?em$');
    expect(customPattern('cqw').source).toBe('^\\d+(?:\\.\\d+)?cqw$');
    expect(customPattern('percent').source).toBe('^\\d+(?:\\.\\d+)?%$');
    expect(customPattern('ms').source).toBe('^\\d+(?:\\.\\d+)?ms$');
    expect(customPattern('s').source).toBe('^\\d+(?:\\.\\d+)?s$');
    expect(customPattern('offset').source).toBe('^-?\\d+(?:\\.\\d+)?px$');
    // Pinned to the same string as tests/Controls/RegistryBuilderTest.php's FL_RBT_GRADIENT_PATTERN.
    expect(customPattern('gradient').source).toBe(
      '^(?:linear-gradient\\((?:-?\\d+(?:\\.\\d+)?deg|to_(?:top|bottom)(?:_(?:left|right))?|to_(?:left|right))(?:_in_oklab)?|radial-gradient\\((?:\\d+(?:\\.\\d+)?(?:px|%)_\\d+(?:\\.\\d+)?(?:px|%)|circle)_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%|conic-gradient\\(from_-?\\d+(?:\\.\\d+)?deg_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%)(?:,(?:transparent|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_(?:srgb|oklab),var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))_-?\\d+(?:\\.\\d+)?(?:%|px)){2,}\\)(?:,(?:linear-gradient\\((?:-?\\d+(?:\\.\\d+)?deg|to_(?:top|bottom)(?:_(?:left|right))?|to_(?:left|right))(?:_in_oklab)?|radial-gradient\\((?:\\d+(?:\\.\\d+)?(?:px|%)_\\d+(?:\\.\\d+)?(?:px|%)|circle)_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%|conic-gradient\\(from_-?\\d+(?:\\.\\d+)?deg_at_-?\\d+(?:\\.\\d+)?%_-?\\d+(?:\\.\\d+)?%)(?:,(?:transparent|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_(?:srgb|oklab),var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))_-?\\d+(?:\\.\\d+)?(?:%|px)){2,}\\))*$',
    );
    // Pinned to the same string as tests/Controls/RegistryBuilderTest.php's FL_RBT_SHADOW_PATTERN.
    expect(customPattern('shadow').source).toBe(
      '^(?:inset_)?-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_(?:#[0-9a-f]{6}(?:[0-9a-f]{2})?|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))(?:,(?:inset_)?-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_(?:#[0-9a-f]{6}(?:[0-9a-f]{2})?|var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\)))*$',
    );
    // Pinned to the same string as tests/Controls/RegistryBuilderTest.php's FL_RBT_STROKE_PATTERN.
    expect(customPattern('stroke').source).toBe(
      '^-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_0px_0px_(?:var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\))(?:,-?\\d+(?:\\.\\d+)?px_-?\\d+(?:\\.\\d+)?px_0px_0px_(?:var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)|color-mix\\(in_srgb,var\\(--fl-[a-z0-9]+(?:-[a-z0-9]+)*\\)_\\d+(?:\\.\\d+)?%,transparent\\)))*$',
    );
    expect(Object.keys(CUSTOM_KINDS)).toEqual(['length', 'ratio', 'em', 'cqw', 'gradient', 'shadow', 'stroke', 'percent', 'ms', 's', 'offset', 'place']);
  });
});

describe('resolveValueKey / classFor / customValue / isCustomValue', () => {
  it('resolves a custom value to its canonical form and its class to the filled template', () => {
    expect(resolveValueKey(group('textColor'), '547.0px')).toBe('547px');
    expect(classFor(group('textColor'), '547px')).toBe('w-[547px]');
    expect(customValue(group('textColor'), '0547.50px')).toBe('547.5px');
    expect(isCustomValue(group('textColor'), '547px')).toBe(true);
    expect(isCustomValue(group('textColor'), '547.0px')).toBe(false);
  });

  it('gives no class to a spelling that is not canonical, a value outside the kind or a group taking none', () => {
    expect(classFor(group('textColor'), '547.0px')).toBeNull();
    expect(classFor(group('textColor'), '547')).toBeNull();
    expect(resolveValueKey(group('textColor'), '547')).toBeNull();
    expect(resolveValueKey(group('bgColor'), '547px')).toBeNull();
    expect(classFor(group('bgColor'), '547px')).toBeNull();
  });

  it('lets a value key or alias win over a custom value with the same text', () => {
    expect(resolveValueKey(group('textColor'), '100.0px')).toBe('100px');
    expect(customValue(group('textColor'), '100.0px')).toBeNull();
    expect(isCustomValue(group('textColor'), '100px')).toBe(false);
    expect(resolveValueKey(group('textColor'), 'wide')).toBe('white');
  });

  it('fills a template whatever characters the value holds, without replacement patterns', () => {
    const patched = withGroup(registry, 'textColor', { custom: { kind: 'em', class: 'tracking-[{v}]' } });
    expect(classFor(group('textColor', patched), '-0.02em')).toBe('tracking-[-0.02em]');
  });

  it('fills every placeholder of a template that names the value twice, as Registry::classFor', () => {
    const patched = withGroup(registry, 'textColor', { custom: { kind: 'length', class: 'w-[{v}_{v}]' } });
    expect(classFor(group('textColor', patched), '2.5px')).toBe('w-[2.5px_2.5px]');
  });
});

describe('normalizeStyle and compileNode', () => {
  it('stores the canonical form under every key the group allows', () => {
    expect(normalizeStyle({ textColor: { 'md:hover': '0.50px', hover: '12px', md: '0547px', base: 'white' } }, registry)).toEqual({
      textColor: { base: 'white', md: '547px', hover: '12px', 'md:hover': '0.5px' },
    });
    expect(normalizeStyle({ textColor: { base: '547.0px' } }, registry)).toEqual({ textColor: '547px' });
  });

  it('compiles a custom value under breakpoint, state and bp:state prefixes, like a value', () => {
    expect(compileNode({ style: { textColor: { 'md:hover': '3px', hover: '2px', md: '1px', base: '0547.50px' } } }, registry)).toBe(
      'w-[547.5px] md:w-[1px] hover:w-[2px] md:hover:w-[3px]',
    );
  });

  it('skips a custom appearance value when a ref resolves', () => {
    expect(compileNode({ ref: 'r', style: { textColor: '12px' } }, registry, () => ({ style: { textColor: '4px' } }))).toBe('w-[4px]');
  });

  it('throws at the unknown-value path for a value outside the kind', () => {
    expectInvalidValue(() => normalizeStyle({ textColor: '547' }, registry), 'style.textColor');
    expectInvalidValue(() => normalizeStyle({ textColor: { md: '1em' } }, registry), 'style.textColor.md');
    expectInvalidValue(() => compileNode({ style: { bgColor: '547px' } }, registry), 'style.bgColor');
  });

  it('gives the prefixed class of a custom value for the property label', () => {
    expect(prefixedClass('textColor', 'md:hover', '547px', registry)).toBe('md:hover:w-[547px]');
    expect(prefixedClass('imageWidth', 'lg', '547px', real)).toBe('lg:w-[547px]');
    expect(prefixedClass('lineHeight', 'base', '1.1', real)).toBe('leading-[1.1]');
  });
});

describe('the real registry (schemas/controls.json)', () => {
  it('gives the fourteen I3b groups, the twelve J4b groups, the seven J8 border widths, the outline width and inset, the stroke (P14), bgColor (gradients), boxShadow (shadows), the three hover animation parts, the underline offset, a list\'s indent and the space between children (P15), the four A7 groups, the two edge fades and the two moves a custom value, with a matching display input', () => {
    const groups = real.order.filter((name) => (real.groups[name]?.custom ?? null) !== null);
    expect(groups).toEqual([
      'textSize',
      'textScale',
      'lineHeight',
      'letterSpacing',
      'textUnderlineOffset',
      'indent',
      'bgColor',
      'paddingAll',
      'paddingY',
      'paddingX',
      'paddingTop',
      'paddingRight',
      'paddingBottom',
      'paddingLeft',
      'spaceY',
      'spaceX',
      'maxWidth',
      'imageWidth',
      'imageHeight',
      'minHeight',
      'minWidth',
      'maxHeight',
      'aspectRatio',
      'size',
      'insetAll',
      'insetY',
      'insetX',
      'top',
      'right',
      'bottom',
      'left',
      'gap',
      'gapX',
      'gapY',
      'flexBasis',
      'borderRadius',
      'borderRadiusTopLeft',
      'borderRadiusTopRight',
      'borderRadiusBottomRight',
      'borderRadiusBottomLeft',
      'borderWidth',
      'borderWidthY',
      'borderWidthX',
      'borderWidthTop',
      'borderWidthRight',
      'borderWidthBottom',
      'borderWidthLeft',
      'outlineWidth',
      'outlineInset',
      'stroke',
      'boxShadow',
      'bgSize',
      'fxDistance',
      'fxGap',
      'fxDuration',
      'transitionDuration',
      'transitionDelay',
      'opacity',
      'blur',
      'backdropBlur',
      'backdropSaturate',
      'fadeLeft',
      'fadeRight',
      'scale',
      'translateX',
      'translateY',
      'animationDuration',
      'svgStrokeWidth',
      'motionDuration',
      'motionDelay',
    ]);
    for (const name of groups) {
      expect(real.display?.groups[name]?.custom?.kind).toBe(real.groups[name]?.custom?.kind);
    }
    expect(real.display?.groups.lineHeight?.custom).toEqual({ kind: 'ratio', unit: '', step: 0.05, min: 0 });
    expect(real.display?.groups.letterSpacing?.custom).toEqual({ kind: 'em', unit: 'em', step: 0.01 });
    expect(real.display?.groups.gap?.custom).toEqual({ kind: 'length', unit: 'px', step: 1, min: 0 });
    expect(real.display?.groups.bgColor?.custom).toEqual({ kind: 'gradient' });
    expect(real.groups.bgColor?.custom).toEqual({ kind: 'gradient', class: 'bg-[{v}]' });
    expect(real.display?.groups.boxShadow?.custom).toEqual({ kind: 'shadow' });
    expect(real.groups.boxShadow?.custom).toEqual({ kind: 'shadow', class: 'shadow-[{v}]' });
    expect(real.display?.groups.stroke?.custom).toEqual({ kind: 'stroke' });
    expect(real.groups.stroke?.custom).toEqual({ kind: 'stroke', class: 'inset-shadow-[{v}]' });
    expect(real.display?.groups.opacity?.custom).toEqual({ kind: 'percent', unit: '%', step: 1, min: 0, max: 100 });
    expect(real.display?.groups.transitionDuration?.custom).toEqual({ kind: 'ms', unit: 'ms', step: 1, min: 0 });
    expect(real.display?.groups.marginAll?.custom).toBeUndefined();
  });

  it('compiles an exact opacity, blur and duration (review A7) beside their steps, a step winning over the same text', () => {
    expect(normalizeStyle({ opacity: { base: '072.20%', lg: '50', groupHover: '15%' }, blur: '6.0px', transitionDuration: '0400ms' }, real)).toEqual({
      opacity: { base: '72.2%', lg: '50', groupHover: '15%' },
      blur: '6px',
      transitionDuration: '400ms',
    });
    expect(compileNode({ style: { opacity: { base: '72.2%', lg: '50', groupHover: '15%' } } }, real)).toBe('opacity-[72.2%] lg:opacity-50 group-hover/fl:opacity-[15%]');
    expect(compileNode({ style: { transition: 'all', transitionDuration: '400ms', blur: '6px', backdropBlur: '2.5px' } }, real)).toBe(
      'motion-safe:transition-all motion-safe:duration-[400ms] blur-[6px] backdrop-blur-[2.5px]',
    );
    expect(compileNode({ style: { transition: 'all', transitionDuration: '300', blur: 'sm' } }, real)).toBe('motion-safe:transition-all motion-safe:duration-300 blur-sm');
    expect(compileNode({ style: { backdropBlur: '18px', backdropSaturate: { base: '140%', lg: '150' } } }, real)).toBe('backdrop-blur-[18px] backdrop-saturate-[140%] lg:backdrop-saturate-150');
    expect(compileNode({ style: { scale: { base: '100', groupHover: '101.8%' } } }, real)).toBe('scale-100 group-hover/fl:scale-[101.8%]');
    expect(real.display?.groups.backdropSaturate?.custom).toEqual({ kind: 'percent', unit: '%', step: 1, min: 0 });
    expect(isCustomValue(group('opacity', real), '50')).toBe(false);
    expect(resolveValueKey(group('opacity', real), '15')).toBeNull();
    expectInvalidValue(() => normalizeStyle({ opacity: '15' }, real), 'style.opacity');
    expectInvalidValue(() => normalizeStyle({ transitionDuration: '400' }, real), 'style.transitionDuration');
    // A transition's delay takes an exact duration as its duration does (2026-11-28).
    expect(isCustomValue(group('transitionDelay', real), '150ms')).toBe(true);
  });

  it('compiles a gradient on bgColor per breakpoint and state as a background image class, like a value', () => {
    const fade = 'linear-gradient(90deg,var(--fl-c-navy)_0%,transparent_100%)';
    const halo = 'radial-gradient(50%_50%_at_50%_50%,color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)_0%,transparent_100%)';
    expect(normalizeStyle({ bgColor: { lg: 'linear-gradient(090.0deg,var(--fl-c-navy)_0.0%,transparent_100%)', base: 'white', hover: halo } }, real)).toEqual({
      bgColor: { base: 'white', lg: fade, hover: halo },
    });
    expect(compileNode({ style: { bgColor: { base: 'white', lg: fade, hover: halo } } }, real)).toBe(`bg-white lg:bg-[${fade}] hover:bg-[${halo}]`);
    expect(prefixedClass('bgColor', 'md', fade, real)).toBe(`md:bg-[${fade}]`);
    expectInvalidValue(() => normalizeStyle({ bgColor: 'linear-gradient(90deg,#051b1d_0%,transparent_100%)' }, real), 'style.bgColor');
  });

  it('compiles an exact size on bgSize as a square tile, beside its steps', () => {
    expect(normalizeStyle({ bgSize: { base: '020.0px', lg: 'cover' } }, real)).toEqual({ bgSize: { base: '20px', lg: 'cover' } });
    expect(compileNode({ style: { bgSize: { base: '20px', lg: 'cover' } } }, real)).toBe('bg-size-[20px_20px] lg:bg-cover');
    expectInvalidValue(() => normalizeStyle({ bgSize: '20' }, real), 'style.bgSize');
  });

  it('compiles a shadow on boxShadow per breakpoint and state as a shadow class, like a value', () => {
    const device = '0px_-4px_20px_0px_#0000001a';
    const lifted = '0px_8px_24px_0px_color-mix(in_srgb,var(--fl-c-navy)_50%,transparent)';
    expect(normalizeStyle({ boxShadow: { lg: '0px_-04.0px_20px_0px_#0000001a', base: 'md', hover: lifted } }, real)).toEqual({
      boxShadow: { base: 'md', lg: device, hover: lifted },
    });
    expect(compileNode({ style: { boxShadow: { base: 'md', lg: device, hover: lifted } } }, real)).toBe(`shadow-md lg:shadow-[${device}] hover:shadow-[${lifted}]`);
    expectInvalidValue(() => normalizeStyle({ boxShadow: '0px_4px_6px_0px_red' }, real), 'style.boxShadow');
  });

  it('compiles a stroke per breakpoint and state as its own inset shadow, beside the node\'s shadow (P14)', () => {
    const rule = '0px_-0.5px_0px_0px_var(--fl-c-navy)';
    const frame = '0px_2px_0px_0px_var(--fl-c-navy),-2px_0px_0px_0px_var(--fl-c-navy),2px_0px_0px_0px_var(--fl-c-navy)';
    expect(normalizeStyle({ stroke: { md: '2px_0px_0px_0px_var(--fl-c-navy),-2px_0px_0px_0px_var(--fl-c-navy),0px_02px_0px_0px_var(--fl-c-navy)', base: rule, hover: 'none' } }, real)).toEqual({
      stroke: { base: rule, md: frame, hover: 'none' },
    });
    expect(compileNode({ style: { stroke: { base: rule, md: frame, hover: 'none' }, boxShadow: 'md' } }, real)).toBe(
      `inset-shadow-[${rule}] md:inset-shadow-[${frame}] hover:inset-shadow-none shadow-md`,
    );
    expectInvalidValue(() => normalizeStyle({ stroke: '0px_1px_0px_0px_var(--fl-c-a),1px_0px_0px_0px_var(--fl-c-b)' }, real), 'style.stroke');
  });

  it('ends alignItems and alignSelf with stretch (I3c)', () => {
    expect(real.groups.alignItems?.values.at(-1)).toEqual({ value: 'stretch', class: 'items-stretch' });
    expect(real.groups.alignSelf?.values.at(-1)).toEqual({ value: 'stretch', class: 'self-stretch' });
    expect(real.display?.values.alignItems?.stretch).toEqual({ label: 'Stretch', icon: 'align-stretch' });
  });
});
