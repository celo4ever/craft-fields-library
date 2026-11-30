/**
 * How a widget lays out a group's values, derived from the display data only: a short list is one button
 * strip; a long one (the spacing scale) keeps the named values (brand tokens, labelled values) as buttons
 * and moves the numeric scale into a select. Values display puts under a heading (a text style's values at
 * each breakpoint) always go to the select, listed under their heading (SelectMenu).
 */
import type { SelectMenuOption } from '../presets/ui/selectMenu';
import type { WidgetOption } from './types';

/** A button strip with at most this many values shows them all as buttons. */
export const SEGMENT_MAX = 8;

/** A long list split into buttons and a select. */
export interface SplitOptions {
  readonly buttons: ReadonlyArray<WidgetOption>;
  readonly listed: ReadonlyArray<WidgetOption>;
}

/**
 * @pre none.
 * @post Returns true for a value display names: a brand token or section value, or one with its own label.
 */
export function isNamed(option: WidgetOption): boolean {
  return option.provenance === 'token' || option.provenance === 'section' || option.label !== option.value;
}

/**
 * @pre none.
 * @post Returns the options that have a px size in size order (equal sizes in their order), then the others in theirs:
 *       a design's own lengths (a Figma file's space-7) take their place among the scale's numbers.
 */
function bySize(options: ReadonlyArray<WidgetOption>): ReadonlyArray<WidgetOption> {
  const sized = options.filter((option) => option.px !== null).sort((a, b) => (a.px as number) - (b.px as number));
  return [...sized, ...options.filter((option) => option.px === null)];
}

/**
 * @pre none.
 * @post Returns the options under a heading in the list, in their order, after the others: the values display names as
 *       buttons (`display.groups.<g>.buttons`) as buttons and the rest in the list; else every option as a button when
 *       there are at most max others; otherwise the named ones as buttons in their order and the rest in the list by size
 *       (all in the list when none is named).
 */
export function splitOptions(options: ReadonlyArray<WidgetOption>, max = SEGMENT_MAX, named: ReadonlyArray<string> | null = null): SplitOptions {
  const headed = options.filter((option) => option.group !== null);
  const others = options.filter((option) => option.group === null);
  if (named !== null) {
    return { buttons: others.filter((option) => named.includes(option.value)), listed: [...bySize(others.filter((option) => !named.includes(option.value))), ...headed] };
  }
  if (others.length <= max) {
    return { buttons: others, listed: headed };
  }
  const buttons = others.filter(isNamed);
  if (buttons.length === 0 || buttons.length > max * 2) {
    return { buttons: [], listed: [...bySize(others), ...headed] };
  }
  return { buttons, listed: [...bySize(others.filter((option) => !isNamed(option))), ...headed] };
}

/** The heading a Brand token is listed under, by the variable it reads. */
const BRAND_HEADINGS: ReadonlyArray<readonly [RegExp, string]> = [
  [/^--fl-(?:spacing|section)-/, 'Brand spacing'],
  [/^--fl-radius-/, 'Brand radius'],
];

/**
 * @pre none.
 * @post Returns the heading of a Brand spacing or radius token not already under one, else null.
 */
function brandHeading(option: WidgetOption): string | null {
  if (option.group !== null || option.var === null) {
    return null;
  }
  return BRAND_HEADINGS.find(([pattern]) => pattern.test(option.var as string))?.[1] ?? null;
}

/**
 * @pre none.
 * @post Returns a list's options with the Brand's spacing or radius tokens first, by size, under «Brand spacing» or
 *       «Brand radius», then the others in their order under «Scale», then those already under a heading (a text
 *       style's); options unchanged when the list holds no Brand token or nothing else, since a heading then says nothing.
 */
export function scaleOptions(options: ReadonlyArray<WidgetOption>): ReadonlyArray<WidgetOption> {
  const brand = options.filter((option) => brandHeading(option) !== null);
  const scale = options.filter((option) => option.group === null && brandHeading(option) === null);
  if (brand.length === 0 || scale.length === 0) {
    return options;
  }
  return [
    ...bySize(brand).map((option) => ({ ...option, group: brandHeading(option) })),
    ...scale.map((option) => ({ ...option, group: 'Scale' })),
    ...options.filter((option) => option.group !== null),
  ];
}

/**
 * @pre breakpointName names a breakpoint key as the editor's tabs do.
 * @post Returns the option as a SelectMenu row: under a heading named by its breakpoint (`Desktop`), else by its label,
 *       its px size as the detail (`56px`) unless its label already says it, else the CSS value of its Brand variable
 *       (a line height `1.25`).
 */
export function menuOption(option: WidgetOption, breakpointName: (key: string) => string): SelectMenuOption {
  const label = option.group !== null && option.breakpoint !== null ? breakpointName(option.breakpoint) : option.label;
  const px = option.px === null ? null : `${option.px}px`;
  return {
    value: option.value,
    label,
    detail: px === null ? (option.cssValue ?? null) : px === label ? null : px,
    group: option.group,
  };
}

/**
 * @pre none.
 * @post Returns the option's text for a select or a tooltip: its label, with its px size when display
 *       gives one (`4 · 16px`).
 */
export function optionText(option: WidgetOption): string {
  return option.px === null ? option.label : `${option.label} · ${option.px}px`;
}

/** The three parts of a size group (E32): keywords, relative sizes and fixed sizes. */
export interface SizedSections {
  readonly keywords: ReadonlyArray<WidgetOption>;
  readonly relative: ReadonlyArray<WidgetOption>;
  readonly fixed: ReadonlyArray<WidgetOption>;
}

/**
 * @pre none.
 * @post Returns the options of a size group split by their display data: fixed = those with a px size;
 *       relative = fractions and percentages (`1/2`, `45%`, `70vh`); keywords = the rest. Order is kept.
 */
export function sizedSections(options: ReadonlyArray<WidgetOption>): SizedSections {
  const fixed = options.filter((option) => option.px !== null);
  const relative = options.filter((option) => option.px === null && /^\d+(?:\.\d+)?(?:\/\d+|%|vh|vw|dvh|svh)$/.test(option.value));
  const keywords = options.filter((option) => option.px === null && !relative.includes(option));
  return { keywords, relative, fixed };
}
