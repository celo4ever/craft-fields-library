/**
 * The Brand's motion system's choices and values (docs/specs/MOTION-SYSTEM.md §1, §2): the twin of PHP
 * brand\BrandMotionSystem's model side, which the Brand store and the Motion tab's readouts and Values read. Its CSS is
 * motionSystem.ts's, kept apart so the Brand page's first load carries no rules.
 */
import { timingValid } from './model';
import type { BrandModel, MotionChoice, MotionColour, MotionRhythm, MotionValue, MotionValueKind, RhythmValue } from './types';

/** A choice that leaves the site as it was: no stored value. */
export const AUTO = 'auto';

/** Curated one-click motion personalities (Track 2C-2). */
export type MotionPersonalityId = 'auto' | 'editorial' | 'minimal' | 'lively' | 'crisp';

export interface MotionPersonality {
  readonly id: MotionPersonalityId;
  readonly label: string;
  readonly summary: string;
  readonly choices: Readonly<Record<MotionChoice, string>>;
}

/** Five curated motion personalities tested across light and dark grounds; none hides the native scrollbar. */
export const MOTION_PERSONALITIES: ReadonlyArray<MotionPersonality> = [
  {
    id: 'auto',
    label: 'Auto',
    summary: 'No motion system — site behaves as before',
    choices: { rhythm: 'auto', navHover: 'auto', buttonHover: 'auto', titleEntrance: 'auto', scrollIndicator: 'auto', scrollPace: 'auto', listHover: 'auto', scrollReveal: 'auto', viewTransition: 'auto' },
  },
  {
    id: 'editorial',
    label: 'Editorial',
    summary: 'Calm rhythm, underline links, subtle lift and soft rises',
    choices: { rhythm: 'quiet', navHover: 'underline', buttonHover: 'lift', titleEntrance: 'rise', scrollIndicator: 'hairline', scrollPace: 'smooth', listHover: 'dim', scrollReveal: 'rise', viewTransition: 'fade' },
  },
  {
    id: 'minimal',
    label: 'Minimal',
    summary: 'Restrained fades, native scroll and no indicator',
    choices: { rhythm: 'quiet', navHover: 'opacity', buttonHover: 'lift', titleEntrance: 'fade', scrollIndicator: 'none', scrollPace: 'instant', listHover: 'none', scrollReveal: 'fade', viewTransition: 'fade' },
  },
  {
    id: 'lively',
    label: 'Dynamic',
    summary: 'Expressive rhythm, word entrance, arrow nudge and zoom reveals',
    choices: { rhythm: 'lively', navHover: 'centerline', buttonHover: 'arrow', titleEntrance: 'words', scrollIndicator: 'bar', scrollPace: 'smooth', listHover: 'slide', scrollReveal: 'zoom', viewTransition: 'slide' },
  },
  {
    id: 'crisp',
    label: 'Precise',
    summary: 'Fast mechanical timing, high-contrast invert and clip entrances',
    choices: { rhythm: 'crisp', navHover: 'invert', buttonHover: 'invert', titleEntrance: 'clip', scrollIndicator: 'percent', scrollPace: 'instant', listHover: 'tint', scrollReveal: 'fade', viewTransition: 'instant' },
  },
];

/** Each choice's options, in the Motion tab's order (PHP BrandMotionSystem::CHOICES); 'auto' is none of them. */
export const CHOICES = {
  rhythm: ['soft', 'quiet', 'lively', 'crisp'],
  navHover: ['underline', 'centerline', 'opacity', 'dot', 'invert', 'roll'],
  buttonHover: ['lift', 'fill', 'invert', 'roll', 'arrow'],
  titleEntrance: ['chars', 'words', 'rise', 'clip', 'fade'],
  scrollIndicator: ['none', 'hairline', 'bar', 'rail', 'percent'],
  scrollPace: ['instant', 'smooth', 'inertia'],
  listHover: ['dim', 'tint', 'slide', 'none'],
  scrollReveal: ['zoom', 'rise', 'fade', 'scrub', 'none'],
  viewTransition: ['fade', 'slide', 'curtain', 'instant'],
} as const;

/** The rhythms, the configurator's table (PHP BrandMotionSystem::RHYTHMS). */
export const RHYTHMS: Readonly<Record<MotionRhythm, Readonly<Record<RhythmValue, number | string>>>> = {
  soft: { ease: 'cubic-bezier(0.215, 0.61, 0.355, 1)', curtainEase: 'cubic-bezier(0.5, 0, 0, 1)', navMs: 600, enterMs: 600, leaveMs: 300, frameMs: 1500, charDelayMs: 25, wordDelayMs: 60, charOffset: 0.4, frameScale: 1.04, dimOpacity: 0.5, progressPx: 3, slidePx: 9, scrollShiftPx: 22 },
  quiet: { ease: 'cubic-bezier(0.25, 0.46, 0.45, 0.94)', curtainEase: 'cubic-bezier(0.4, 0, 0.2, 1)', navMs: 380, enterMs: 420, leaveMs: 220, frameMs: 900, charDelayMs: 16, wordDelayMs: 38, charOffset: 0.2, frameScale: 1.02, dimOpacity: 0.42, progressPx: 3, slidePx: 9, scrollShiftPx: 20 },
  lively: { ease: 'cubic-bezier(0.16, 1, 0.3, 1)', curtainEase: 'cubic-bezier(0.22, 1, 0.36, 1)', navMs: 320, enterMs: 480, leaveMs: 200, frameMs: 850, charDelayMs: 20, wordDelayMs: 48, charOffset: 0.45, frameScale: 1.05, dimOpacity: 0.48, progressPx: 3, slidePx: 9, scrollShiftPx: 21 },
  crisp: { ease: 'cubic-bezier(0.4, 0, 0.2, 1)', curtainEase: 'cubic-bezier(0.4, 0, 0.2, 1)', navMs: 180, enterMs: 240, leaveMs: 140, frameMs: 500, charDelayMs: 10, wordDelayMs: 24, charOffset: 0.25, frameScale: 1.02, dimOpacity: 0.35, progressPx: 3, slidePx: 9, scrollShiftPx: 21 },
};

/** The colours the system draws with, and their defaults (PHP BrandMotionSystem::COLOURS). */
export const COLOURS: Readonly<Record<MotionColour, string>> = { ink: 'ink-strong', paper: 'white', surface: 'ink-surface', tint: 'ink-accent', rule: 'ink-muted/25' };

/** The values no rhythm sets (PHP BrandMotionSystem::FIXED). */
export const FIXED: Readonly<Record<Exclude<MotionValue, RhythmValue>, number | string>> = {
  lineThickness: 2, centerLineThickness: 1.5, lineOffset: 2, dotSize: 4, dotOffset: 5, blockPadding: '3px 6px',
  invertMs: 160, liftPx: 2, arrowPx: 4, wordOffset: 0.32, riseOffset: 16, fadeOffset: 4, clipOffset: 10, hairlineOpacity: 0.5,
  railWidth: 3, railHeight: 82, railInset: 10, railRadius: 0, railScrollbar: 0, percentInset: 12, percentSize: 12, percentPadding: '2px 5px',
  percentOpacity: 0.85, percentFont: 'mono', indicatorLayer: 60, scrubScale: 0.64, scrubOpacity: 0.68, scrubFrom: 4,
  scrubTo: 76, viewOffset: 14, paceSmooth: 0.16, paceInertia: 0.075, linkGlide: 1,
  ...COLOURS,
};

/** Every value: [kind, min, max, decimals, CSS variable] (PHP BrandMotionSystem::VALUES). */
export const VALUES: Readonly<Record<MotionValue, readonly [MotionValueKind, number, number, number, string]>> = {
  ease: ['curve', 0, 0, 0, '--fl-sys-ease'],
  curtainEase: ['curve', 0, 0, 0, '--fl-sys-curtain-ease'],
  navMs: ['ms', 0, 5000, 0, '--fl-sys-nav'],
  enterMs: ['ms', 0, 5000, 0, '--fl-sys-enter'],
  leaveMs: ['ms', 0, 5000, 0, '--fl-sys-leave'],
  frameMs: ['ms', 0, 5000, 0, '--fl-sys-frame'],
  charDelayMs: ['ms', 0, 200, 0, '--fl-sys-char-delay'],
  wordDelayMs: ['ms', 0, 400, 0, '--fl-sys-word-delay'],
  charOffset: ['em', 0, 2, 2, '--fl-sys-char-offset'],
  frameScale: ['factor', 1, 1.5, 2, '--fl-sys-frame-scale'],
  dimOpacity: ['factor', 0, 1, 2, '--fl-sys-dim'],
  progressPx: ['px', 1, 12, 0, '--fl-sys-progress'],
  slidePx: ['px', 0, 40, 0, '--fl-sys-slide'],
  scrollShiftPx: ['px', 0, 80, 0, '--fl-sys-shift'],
  lineThickness: ['px', 0.5, 8, 1, '--fl-sys-line'],
  centerLineThickness: ['px', 0.5, 8, 1, '--fl-sys-line-center'],
  lineOffset: ['px', 0, 24, 0, '--fl-sys-line-offset'],
  dotSize: ['px', 2, 16, 0, '--fl-sys-dot'],
  dotOffset: ['px', 0, 24, 0, '--fl-sys-dot-offset'],
  blockPadding: ['pair', 0, 32, 0, '--fl-sys-block-padding'],
  invertMs: ['ms', 0, 2000, 0, '--fl-sys-invert'],
  liftPx: ['px', 0, 12, 0, '--fl-sys-lift'],
  arrowPx: ['px', 0, 24, 0, '--fl-sys-arrow'],
  wordOffset: ['em', 0, 2, 2, '--fl-sys-word-offset'],
  riseOffset: ['px', 0, 80, 0, '--fl-sys-rise'],
  fadeOffset: ['px', 0, 80, 0, '--fl-sys-fade'],
  clipOffset: ['px', 0, 80, 0, '--fl-sys-clip'],
  hairlineOpacity: ['factor', 0, 1, 2, '--fl-sys-hairline-opacity'],
  railWidth: ['px', 1, 12, 0, '--fl-sys-rail-width'],
  railHeight: ['px', 24, 400, 0, '--fl-sys-rail-height'],
  railInset: ['px', 0, 64, 0, '--fl-sys-rail-inset'],
  railRadius: ['px', 0, 12, 0, '--fl-sys-rail-radius'],
  railScrollbar: ['switch', 0, 1, 0, '--fl-sys-rail-scrollbar'],
  percentInset: ['px', 0, 64, 0, '--fl-sys-percent-inset'],
  percentSize: ['px', 10, 24, 0, '--fl-sys-percent-size'],
  percentPadding: ['pair', 0, 32, 0, '--fl-sys-percent-padding'],
  percentOpacity: ['factor', 0, 1, 2, '--fl-sys-percent-opacity'],
  percentFont: ['font', 0, 0, 0, '--fl-sys-percent-font'],
  indicatorLayer: ['int', 0, 9999, 0, '--fl-sys-layer'],
  scrubScale: ['factor', 0.1, 1, 2, '--fl-sys-scrub-scale'],
  scrubOpacity: ['factor', 0, 1, 2, '--fl-sys-scrub-opacity'],
  scrubFrom: ['vh', 0, 100, 0, '--fl-sys-scrub-from'],
  scrubTo: ['vh', 0, 100, 0, '--fl-sys-scrub-to'],
  viewOffset: ['px', 0, 80, 0, '--fl-sys-view-offset'],
  paceSmooth: ['factor', 0.02, 1, 3, '--fl-sys-pace-smooth'],
  paceInertia: ['factor', 0.02, 1, 3, '--fl-sys-pace-inertia'],
  linkGlide: ['switch', 0, 1, 0, '--fl-sys-link-glide'],
  ink: ['colour', 0, 0, 0, '--fl-sys-ink'],
  paper: ['colour', 0, 0, 0, '--fl-sys-paper'],
  surface: ['colour', 0, 0, 0, '--fl-sys-surface'],
  tint: ['colour', 0, 0, 0, '--fl-sys-tint'],
  rule: ['colour', 0, 0, 0, '--fl-sys-rule'],
};

const PAIR = /^([0-9]{1,2})px ([0-9]{1,2})px$/;
/** A colour pick: a kebab slug at an optional /alpha of 1–99. */
export const PICK = /^([a-z0-9]+(?:-[a-z0-9]+)*)(?:\/([1-9][0-9]?))?$/;
const SLUG = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

/**
 * @pre none.
 * @post Returns every choice in CHOICES' order: model's option where it is one of the choice's, else 'auto' (PHP
 *       BrandMotionSystem::readChoices()).
 */
export function motionChoices(model: BrandModel): Record<MotionChoice, string> {
  const stored: Partial<Record<string, unknown>> = model.motionSystem ?? {};
  const choices = {} as Record<MotionChoice, string>;
  for (const key of Object.keys(CHOICES) as MotionChoice[]) {
    const value = stored[key];
    choices[key] = typeof value === 'string' && (CHOICES[key] as ReadonlyArray<string>).includes(value) ? value : AUTO;
  }
  return choices;
}

/**
 * @pre key is a motion value.
 * @post Returns whether value has its kind's shape and range (PHP BrandMotionSystem::validShape()): a number of the kind
 *       within [min, max] at no more decimals than the kind's (whole when they are 0), a curve timingValid() accepts, a pair
 *       two whole lengths of 0–max px, a colour pick a kebab slug at an optional /alpha of 1–99, a font pick a kebab slug,
 *       a switch 0 or 1.
 */
export function motionValueValid(key: MotionValue, value: unknown): boolean {
  const [kind, min, max, decimals] = VALUES[key];
  if (kind === 'curve') {
    return timingValid('curve', value);
  }
  if (kind === 'pair') {
    const m = typeof value === 'string' ? PAIR.exec(value) : null;
    return m !== null && Number(m[1]) <= max && Number(m[2]) <= max;
  }
  if (kind === 'colour') {
    return typeof value === 'string' && PICK.test(value);
  }
  if (kind === 'font') {
    return typeof value === 'string' && SLUG.test(value);
  }
  return typeof value === 'number' && Number.isFinite(value) && value >= min && value <= max && Number(value.toFixed(decimals)) === value;
}

/**
 * @pre none.
 * @post Returns every value as the model's rhythm gives it, before any set value (PHP BrandMotionSystem::base()): a
 *       rhythm's row, or for 'auto' the site's timing (its ease out and in-out, the menu at fast, an entrance at slow, a
 *       leave at half of it, a reveal at twice it up to 5000 ms, a letter's step two fifths of the stagger, a word's 2.4
 *       letters') and soft's distances; then FIXED.
 */
export function motionBase(model: BrandModel): Record<MotionValue, number | string> {
  const rhythm = motionChoices(model).rhythm;
  if (rhythm !== AUTO) {
    return { ...RHYTHMS[rhythm as MotionRhythm], ...FIXED } as Record<MotionValue, number | string>;
  }
  const t = model.timing;
  const letter = Math.min(200, Math.round(t.stagger * 0.4));
  const auto: Partial<Record<RhythmValue, number | string>> = {
    ease: t.easeOut, curtainEase: t.easeInOut, navMs: t.fast, enterMs: t.slow, leaveMs: Math.round(t.slow / 2),
    frameMs: Math.min(5000, t.slow * 2), charDelayMs: letter, wordDelayMs: Math.min(400, Math.round(letter * 2.4)),
  };
  return { ...RHYTHMS.soft, ...auto, ...FIXED } as Record<MotionValue, number | string>;
}

/**
 * @pre none.
 * @post Returns every value in force, in VALUES' order: the rhythm's, with the valid values the model sets over them
 *       (PHP BrandMotionSystem::values()).
 */
export function motionValues(model: BrandModel): Record<MotionValue, number | string> {
  const base = motionBase(model);
  const set: Partial<Record<string, unknown>> = model.motionValues ?? {};
  const values = {} as Record<MotionValue, number | string>;
  for (const key of Object.keys(VALUES) as MotionValue[]) {
    const value = set[key];
    values[key] = value !== undefined && value !== null && motionValueValid(key, value) ? (value as number | string) : base[key];
  }
  return values;
}

/**
 * @pre none.
 * @post Returns the view transition in force: the chosen one, or for 'auto' 'fade' when the page transition is on and
 *       'instant' when it is off (PHP BrandMotionSystem::viewTransition()).
 */
export function viewTransitionInForce(model: BrandModel): string {
  const chosen = motionChoices(model).viewTransition;
  return chosen !== AUTO ? chosen : model.pageTransition ? 'fade' : 'instant';
}
