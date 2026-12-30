/**
 * What the Brand page's Motion tab shows of the motion system (docs/specs/MOTION-SYSTEM.md §8, §11): the nine groups
 * with the prototype's labels in English, the part of the mock each one aims the camera at, their readouts, the values
 * each group's block shows under its chips, and the curves a curve field offers. Pure: the components and the stage
 * read it.
 */
import { GROUND_INKS, activeGroups, groundCss, groundParts, groupColors, groupOf } from './model';
import { optionValues } from './motionSystem';
import { AUTO, CHOICES, MOTION_PERSONALITIES, RHYTHMS, VALUES, motionChoices, motionValues, viewTransitionInForce, type MotionPersonality, type MotionPersonalityId } from './motionValues';
export { MOTION_PERSONALITIES, type MotionPersonality, type MotionPersonalityId };
import type { BrandModel, MotionChoice, MotionColour, MotionValue } from './types';

/** A part of the mock the camera aims at (the prototype's focus zones). */
export type Zone = 'overview' | 'nav' | 'button' | 'title' | 'progress' | 'scroll' | 'rows' | 'frame' | 'viewport';

/** The name the stage's «Focus» readout gives each zone: its group's label, «Overview» for the whole page. */
export const ZONE_NAMES: Readonly<Record<Zone, string>> = {
  overview: 'Overview',
  nav: 'Navigation and link hover',
  button: 'Button hover',
  title: 'Headline entrance',
  progress: 'Scroll indicator',
  scroll: 'Scroll speed',
  rows: 'List interaction',
  frame: 'Reveal on scroll',
  viewport: 'Transition between views',
};

/** A group of the tab: its choice, its label, the zone it aims at and each option's label, in CHOICES' order. */
export interface ChoiceGroup {
  readonly key: MotionChoice;
  readonly label: string;
  readonly zone: Zone;
  readonly options: Readonly<Record<string, string>>;
}

/**
 * @pre none.
 * @post Returns the curated personality matching model's choices when no rhythm value is overridden, else 'custom'.
 */
export function activePersonality(model: BrandModel): MotionPersonalityId | 'custom' {
  if (rhythmEdited(model)) {
    return 'custom';
  }
  const current = motionChoices(model);
  const match = MOTION_PERSONALITIES.find((p) => (Object.keys(p.choices) as MotionChoice[]).every((k) => current[k] === p.choices[k]));
  return match?.id ?? 'custom';
}

/** The nine groups (§11): the prototype's eight in its order, the Button hover after the links'. */
export const CHOICE_GROUPS: ReadonlyArray<ChoiceGroup> = [
  { key: 'rhythm', label: 'Rhythm and base curve', zone: 'overview', options: { soft: 'Unhurried and soft', quiet: 'Quiet and minimal', lively: 'Lively and rhythmic', crisp: 'Mechanical and dry' } },
  { key: 'navHover', label: 'Navigation and link hover', zone: 'nav', options: { underline: 'Underline', centerline: 'Centred line', opacity: 'Dimming', dot: 'Active dot', invert: 'Solid block', roll: 'Counter (roll)' } },
  { key: 'buttonHover', label: 'Button hover', zone: 'button', options: { lift: 'Lift', fill: 'Fill', invert: 'Invert', roll: 'Counter (roll)', arrow: 'Arrow nudge' } },
  { key: 'titleEntrance', label: 'Headline entrance', zone: 'title', options: { chars: 'Letter by letter', words: 'Word by word', rise: 'Clean block', clip: 'Mask / curtain', fade: 'Plain fade' } },
  { key: 'scrollIndicator', label: 'Scroll indicator', zone: 'progress', options: { none: 'None', hairline: '1px line', bar: 'Bar', rail: 'Side rail', percent: 'Percentage' } },
  { key: 'scrollPace', label: 'Scroll speed', zone: 'scroll', options: { instant: 'Native', smooth: 'Gentle smoothing', inertia: 'With inertia' } },
  { key: 'listHover', label: 'List interaction', zone: 'rows', options: { dim: 'Dim the rest', tint: 'Soft tint', slide: 'Shift', none: 'Static' } },
  { key: 'scrollReveal', label: 'Reveal on scroll', zone: 'frame', options: { zoom: 'Subtle zoom', rise: 'Soft rise', fade: 'Opacity only', scrub: 'Scale on scroll', none: 'No animation' } },
  { key: 'viewTransition', label: 'Transition between views', zone: 'viewport', options: { fade: 'Crossfade', slide: 'Slide', curtain: 'Curtain', instant: 'Instant' } },
];

/** The values each rhythm sets, which a rhythm picked again clears (§2.2). */
export const RHYTHM_VALUES: ReadonlyArray<MotionValue> = Object.keys(RHYTHMS.soft) as MotionValue[];

/**
 * @pre none.
 * @post Returns whether the model sets a value over its rhythm's: then the rhythm's readout says «Custom».
 */
export function rhythmEdited(model: BrandModel): boolean {
  return RHYTHM_VALUES.some((key) => key in (model.motionValues ?? {}));
}

/**
 * @pre group is one of CHOICE_GROUPS.
 * @post Returns the group's readout: «Custom» for a rhythm with a value set over it; for Auto «Auto: Your timing» (the
 *       rhythm) or «Auto: As today» (a behaviour); else the chosen option's label.
 */
export function readout(model: BrandModel, group: ChoiceGroup): string {
  if (group.key === 'rhythm' && rhythmEdited(model)) {
    return 'Custom';
  }
  const option = motionChoices(model)[group.key];
  if (option === AUTO) {
    return group.key === 'rhythm' ? 'Auto: Your timing' : 'Auto: As today';
  }
  return group.options[option] ?? option;
}

/** Each group's name in the stage's bottom strip, the prototype's short ones. */
const SHORT: Readonly<Record<MotionChoice, string>> = {
  rhythm: 'Rhythm', navHover: 'Links', buttonHover: 'Buttons', titleEntrance: 'Headline', scrollIndicator: 'Indicator', scrollPace: 'Scroll', listHover: 'Lists', scrollReveal: 'Reveal', viewTransition: 'Views',
};

/**
 * @pre none.
 * @post Returns the stage's bottom strip: each group's choice in force ('Rhythm: Your timing', 'Nav: Underline',
 *       'Views: Crossfade' for an Auto that follows the page transition, «As today» for another Auto), then the
 *       entrance's time, joined by ' · '.
 */
export function formula(model: BrandModel): string {
  const choices = motionChoices(model);
  const parts = CHOICE_GROUPS.map((group) => {
    const option = group.key === 'viewTransition' ? viewTransitionInForce(model) : choices[group.key];
    const label = option === AUTO ? (group.key === 'rhythm' ? 'Your timing' : 'As today') : (group.options[option] ?? option);
    return `${SHORT[group.key]}: ${group.key === 'rhythm' && rhythmEdited(model) ? 'Custom' : label}`;
  });
  return [...parts, `Entrance ${motionValues(model).enterMs}ms`].join(' · ');
}

/** The rhythm's timing every hover and entrance shares, which the Rhythm block shows whatever is chosen (§8). */
export const SHARED_VALUES: ReadonlyArray<MotionValue> = ['ease', 'navMs', 'enterMs'];

/** The values a block shows beside the ones its option's rules read: a switch that picks rules, not a variable they read. */
const SWITCHES: Readonly<Partial<Record<MotionChoice, Readonly<Record<string, ReadonlyArray<MotionValue>>>>>> = {
  scrollIndicator: { rail: ['railScrollbar'] },
  scrollPace: { [AUTO]: ['linkGlide'], instant: ['linkGlide'], smooth: ['linkGlide'], inertia: ['linkGlide'] },
};

/**
 * @pre option is AUTO or one of key's options.
 * @post Returns the values the block of key shows with option chosen, in VALUES' order (§8): the Rhythm's the shared
 *       timing; another's the values option draws with (optionValues(), none for Auto) but the shared timing, and its
 *       switches.
 */
export function optionBlock(key: MotionChoice, option: string): MotionValue[] {
  if (key === 'rhythm') {
    return [...SHARED_VALUES];
  }
  const read = option === AUTO ? [] : optionValues(key, option).filter((value) => !SHARED_VALUES.includes(value));
  const switches = SWITCHES[key]?.[option] ?? [];
  return (Object.keys(VALUES) as MotionValue[]).filter((value) => read.includes(value) || switches.includes(value));
}

/**
 * @pre none.
 * @post Returns the values key's block shows for the model's choice (optionBlock()).
 */
export function blockValues(model: BrandModel, key: MotionChoice): MotionValue[] {
  return optionBlock(key, motionChoices(model)[key]);
}

/**
 * @pre none.
 * @post Returns every value key's block shows for some choice of it, Auto included, in VALUES' order: where an error on
 *       one of them shows, whichever option is chosen.
 */
export function homeValues(key: MotionChoice): MotionValue[] {
  const all = [AUTO, ...CHOICES[key]].flatMap((option) => optionBlock(key, option));
  return (Object.keys(VALUES) as MotionValue[]).filter((value) => all.includes(value));
}

/**
 * @pre key's block shows value.
 * @post Returns the labels of the other groups whose block shows value for their choice, in CHOICE_GROUPS' order: a
 *       value they share, which changes for them too.
 */
export function alsoUsedBy(model: BrandModel, key: MotionChoice, value: MotionValue): string[] {
  return CHOICE_GROUPS.filter((group) => group.key !== key && blockValues(model, group.key).includes(value)).map((group) => group.label);
}

/** The curves a curve field offers by name (§8): the library's ease out and in-out, an expressive ease out, an overshoot. */
export const CURVE_PRESETS: ReadonlyArray<{ readonly label: string; readonly curve: string }> = [
  { label: 'Ease out', curve: 'cubic-bezier(0.22, 1, 0.36, 1)' },
  { label: 'Ease in-out', curve: 'cubic-bezier(0.65, 0, 0.35, 1)' },
  { label: 'Expressive', curve: 'cubic-bezier(0.16, 1, 0.3, 1)' },
  { label: 'Overshoot', curve: 'cubic-bezier(0.34, 1.56, 0.64, 1)' },
];

/**
 * @pre none.
 * @post Returns whether value is curve, spaces aside: 'cubic-bezier(0.22,1,0.36,1)' is the first preset.
 */
export function sameCurve(value: unknown, curve: string): boolean {
  return typeof value === 'string' && value.replace(/\s+/g, '') === curve.replace(/\s+/g, '');
}

/** Each value's field label; its unit, from its kind, follows it. */
export const VALUE_LABELS: Readonly<Record<MotionValue, string>> = {
  ease: 'Curve',
  curtainEase: 'Curtain curve',
  navMs: 'Hover',
  enterMs: 'Entrance',
  leaveMs: 'Leave',
  frameMs: 'Reveal',
  charDelayMs: 'Letter step',
  wordDelayMs: 'Word step',
  charOffset: 'Letter rise',
  frameScale: 'Reveal zoom',
  dimOpacity: 'Dimming',
  progressPx: 'Bar height',
  slidePx: 'List shift',
  scrollShiftPx: 'Reveal rise',
  lineThickness: 'Underline',
  centerLineThickness: 'Centred line',
  lineOffset: 'Line offset',
  dotSize: 'Dot size',
  dotOffset: 'Dot offset',
  blockPadding: 'Block padding',
  invertMs: 'Block change',
  liftPx: 'Lift',
  arrowPx: 'Arrow nudge',
  wordOffset: 'Word rise',
  riseOffset: 'Block rise',
  fadeOffset: 'Fade rise',
  clipOffset: 'Curtain rise',
  hairlineOpacity: 'Line opacity',
  railWidth: 'Rail width',
  railHeight: 'Rail height',
  railInset: 'Rail inset',
  railRadius: 'Rail radius',
  railScrollbar: "Hide the browser's scrollbar",
  percentInset: 'Percentage inset',
  percentSize: 'Percentage size',
  percentPadding: 'Percentage padding',
  percentOpacity: 'Percentage opacity',
  percentFont: 'Percentage font',
  indicatorLayer: 'Layer',
  scrubScale: 'Starting scale',
  scrubOpacity: 'Starting opacity',
  scrubFrom: 'Starts at',
  scrubTo: 'Ends at',
  viewOffset: 'Slide offset',
  paceSmooth: 'Gentle smoothing step',
  paceInertia: 'Inertia step',
  linkGlide: 'Links to a Section glide',
  ink: 'Ink',
  paper: 'Paper',
  surface: 'Surface',
  tint: 'Tint',
  rule: 'Rule',
};

/** The colours the bottom strip shows, in COLOURS' order. */
export const COLOUR_KEYS: ReadonlyArray<MotionColour> = ['ink', 'paper', 'surface', 'tint', 'rule'];

/**
 * @pre key is a motion value.
 * @post Returns its field label with its unit: 'Entrance (ms)', 'Curve', 'Dimming'.
 */
export function valueLabel(key: MotionValue): string {
  const kind = VALUES[key][0];
  return ['ms', 'px', 'em', 'vh'].includes(kind) ? `${VALUE_LABELS[key]} (${kind})` : VALUE_LABELS[key];
}

/**
 * @pre key is a motion value; value one of its values.
 * @post Returns the value as a field shows it beside its unit: '600 ms', '0.16', '3px 6px', 'ink-strong'; a switch 'on'
 *       or 'off'.
 */
export function valueText(key: MotionValue, value: number | string): string {
  const kind = VALUES[key][0];
  if (kind === 'switch') {
    return value === 1 ? 'on' : 'off';
  }
  return ['ms', 'px', 'em', 'vh'].includes(kind) ? `${value} ${kind}` : String(value);
}

/** A colour a pick may name, as the colour menus list it. */
export interface PickOption {
  readonly value: string;
  readonly label: string;
  readonly group: string;
  readonly swatch: string | null;
}

/**
 * @pre none.
 * @post Returns the colours a colour pick may name (§2.1): the ink tokens, as the page's Background tone draws them;
 *       white and black; each stop of a colour group that is on; then the named colours.
 */
export function pickOptions(model: BrandModel): PickOption[] {
  const options: PickOption[] = GROUND_INKS.map(({ ink, label }) => ({ value: ink, label, group: 'Ink tokens', swatch: groundCss(model, model.grounds.page[ink]) }));
  options.push({ value: 'white', label: 'White', group: 'Colours', swatch: '#ffffff' }, { value: 'black', label: 'Black', group: 'Colours', swatch: '#000000' });
  for (const slug of activeGroups(model)) {
    const name = groupOf(model, slug)?.name ?? slug;
    for (const color of groupColors(model, slug)) {
      options.push({ value: color.slug, label: `${name} ${color.slug.slice(slug.length + 1)}`, group: 'Colours', swatch: color.hex });
    }
  }
  for (const color of model.colors) {
    if (color.group === null) {
      options.push({ value: color.slug, label: color.name || color.slug, group: 'Colours', swatch: color.hex });
    }
  }
  return options;
}

/**
 * @pre pick is a colour pick ('ink-strong', 'neutral-900/25').
 * @post Returns the CSS colour the editor draws its swatch with, its alpha applied: an ink token as the page's
 *       Background tone draws it, a colour as the Brand draws it; null for a colour the Brand does not draw.
 */
export function pickSwatch(model: BrandModel, pick: string): string | null {
  const { color, alpha } = groundParts(pick);
  const ink = GROUND_INKS.find((i) => i.ink === color)?.ink;
  const base = ink !== undefined ? groundCss(model, model.grounds.page[ink]) : groundCss(model, color);
  return base === null || alpha >= 100 ? base : `color-mix(in srgb, ${base} ${alpha}%, transparent)`;
}
