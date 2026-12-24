/**
 * The Brand's motion system (docs/specs/MOTION-SYSTEM.md): the twin of PHP brand\BrandMotionSystem, which the Motion
 * tab's stage plays and its readouts show before a save. Its CSS is the site's, byte for byte
 * (tests/fixtures/brand/motion-system-css.json holds both to every option).
 */
import { activeColors, colorVar, timingValid } from './model';
import type { BrandModel, MotionChoice, MotionColour, MotionRhythm, MotionValue, MotionValueKind, RhythmValue } from './types';

/** A choice that leaves the site as it was: no stored value. */
export const AUTO = 'auto';

/** Each choice's options, in the Motion tab's order (PHP BrandMotionSystem::CHOICES); 'auto' is none of them. */
export const CHOICES = {
  rhythm: ['soft', 'quiet', 'lively', 'crisp'],
  navHover: ['underline', 'centerline', 'opacity', 'dot', 'invert', 'roll'],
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
  invertMs: 160, wordOffset: 0.32, riseOffset: 16, fadeOffset: 4, clipOffset: 10, hairlineOpacity: 0.5,
  railWidth: 3, railHeight: 82, railInset: 10, percentInset: 12, percentSize: 12, percentPadding: '2px 5px',
  percentOpacity: 0.85, percentFont: 'mono', indicatorLayer: 60, scrubScale: 0.64, scrubOpacity: 0.68, scrubFrom: 4,
  scrubTo: 76, viewOffset: 14, paceSmooth: 0.16, paceInertia: 0.075,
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
  wordOffset: ['em', 0, 2, 2, '--fl-sys-word-offset'],
  riseOffset: ['px', 0, 80, 0, '--fl-sys-rise'],
  fadeOffset: ['px', 0, 80, 0, '--fl-sys-fade'],
  clipOffset: ['px', 0, 80, 0, '--fl-sys-clip'],
  hairlineOpacity: ['factor', 0, 1, 2, '--fl-sys-hairline-opacity'],
  railWidth: ['px', 1, 12, 0, '--fl-sys-rail-width'],
  railHeight: ['px', 24, 400, 0, '--fl-sys-rail-height'],
  railInset: ['px', 0, 64, 0, '--fl-sys-rail-inset'],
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
  ink: ['colour', 0, 0, 0, '--fl-sys-ink'],
  paper: ['colour', 0, 0, 0, '--fl-sys-paper'],
  surface: ['colour', 0, 0, 0, '--fl-sys-surface'],
  tint: ['colour', 0, 0, 0, '--fl-sys-tint'],
  rule: ['colour', 0, 0, 0, '--fl-sys-rule'],
};

/** Each option's rules, [still, moving] (PHP BrandMotionSystem::RULES). */
const RULES: Readonly<Partial<Record<MotionChoice, Readonly<Record<string, readonly [string, string]>>>>> = {
  navHover: {
    underline: [
      ".fl-role-nav-link { position: relative; }\n.fl-role-nav-link::after { content: \"\"; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1); height: var(--fl-sys-line); background: currentColor; transform: scaleX(0); transform-origin: 0 50%; }\n.fl-role-nav-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scaleX(1); }",
      ".fl-role-nav-link::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    centerline: [
      ".fl-role-nav-link { position: relative; }\n.fl-role-nav-link::after { content: \"\"; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1); height: var(--fl-sys-line-center); background: currentColor; transform: scaleX(0); transform-origin: 50% 50%; }\n.fl-role-nav-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scaleX(1); }",
      ".fl-role-nav-link::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    opacity: [
      "[data-fl-nav]:has(.fl-role-nav-link:hover) .fl-role-nav-link:not(:hover) { opacity: var(--fl-sys-dim); }",
      ".fl-role-nav-link { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    dot: [
      ".fl-role-nav-link { position: relative; }\n.fl-role-nav-link::after { content: \"\"; position: absolute; left: 50%; bottom: calc(var(--fl-sys-dot-offset) * -1); width: var(--fl-sys-dot); height: var(--fl-sys-dot); margin-left: calc(var(--fl-sys-dot) / -2); border-radius: 50%; background: var(--fl-sys-tint); transform: scale(0); }\n.fl-role-nav-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scale(1); }",
      ".fl-role-nav-link::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    invert: [
      ".fl-role-nav-link { padding: var(--fl-sys-block-padding); }\n.fl-role-nav-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { background-color: var(--fl-sys-ink); color: var(--fl-sys-paper); }",
      ".fl-role-nav-link { transition: background-color var(--fl-sys-invert) linear, color var(--fl-sys-invert) linear; }",
    ],
    roll: [
      ".fl-role-nav-link.fx-text-swap { position: relative; display: inline-flex; overflow: hidden; }\n.fl-role-nav-link.fx-text-swap > [data-fl-fx-layer] { display: inline-flex; align-items: center; }\n.fl-role-nav-link.fx-text-swap > [data-fl-fx-layer=\"in\"] { position: absolute; inset: 0; transform: translateY(100%); }\n.fl-role-nav-link.fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"out\"] { transform: translateY(-100%); }\n.fl-role-nav-link.fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"in\"] { transform: translateY(0); }",
      ".fl-role-nav-link.fx-text-swap > [data-fl-fx-layer] { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
  },
  titleEntrance: {
    chars: [
      ".fl-sys-sr { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; border: 0; }\n.fl-role-headline .fl-sys-w { display: inline-block; white-space: nowrap; }\n.fl-role-headline .fl-sys-c { display: inline-block; }",
      ".fl-role-headline .fl-sys-c { --fl-sys-from: var(--fl-sys-char-offset); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; animation-delay: calc(var(--fl-sys-i) * var(--fl-sys-char-delay)); }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) .fl-sys-c { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
    ],
    words: [
      ".fl-sys-sr { position: absolute; width: 1px; height: 1px; margin: -1px; padding: 0; overflow: hidden; clip-path: inset(50%); white-space: nowrap; border: 0; }\n.fl-role-headline .fl-sys-w { display: inline-block; white-space: nowrap; }",
      ".fl-role-headline .fl-sys-w { --fl-sys-from: var(--fl-sys-word-offset); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; animation-delay: calc(var(--fl-sys-i) * var(--fl-sys-word-delay)); }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) .fl-sys-w { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
    ],
    rise: [
      "",
      ".fl-role-headline { --fl-sys-from: var(--fl-sys-rise); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
    ],
    clip: [
      "",
      ".fl-role-headline { animation: fl-sys-clip var(--fl-sys-enter) var(--fl-sys-curtain-ease) both; }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) { animation-play-state: paused; }\n@keyframes fl-sys-clip { from { clip-path: inset(100% 0 0 0); transform: translateY(var(--fl-sys-clip)); } }",
    ],
    fade: [
      "",
      ".fl-role-headline { --fl-sys-from: var(--fl-sys-fade); animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; }\n:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) { animation-play-state: paused; }\n@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }",
    ],
  },
  scrollIndicator: {
    hairline: [
      ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 0; left: 0; right: 0; height: 1px; pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-ink); opacity: var(--fl-sys-hairline-opacity); transform-origin: 0 50%; transform: scaleX(var(--fl-scroll-progress, 0)); }",
      "",
    ],
    bar: [
      ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 0; left: 0; right: 0; height: var(--fl-sys-progress); pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-tint); transform-origin: 0 50%; transform: scaleX(var(--fl-scroll-progress, 0)); }",
      "",
    ],
    rail: [
      ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 50%; right: var(--fl-sys-rail-inset); width: var(--fl-sys-rail-width); height: var(--fl-sys-rail-height); background: var(--fl-sys-rule); transform: translateY(-50%); pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-ink); transform-origin: 50% 0; transform: scaleY(var(--fl-scroll-progress, 0)); }\n@media (width < 48rem) { .fl-sys-progress { display: none; } }",
      "",
    ],
    percent: [
      ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); right: var(--fl-sys-percent-inset); bottom: var(--fl-sys-percent-inset); padding: var(--fl-sys-percent-padding); font-family: var(--fl-sys-percent-font); font-size: var(--fl-sys-percent-size); line-height: 1; font-variant-numeric: tabular-nums; background: var(--fl-sys-paper); color: var(--fl-sys-ink); border: 1px solid var(--fl-sys-rule); opacity: var(--fl-sys-percent-opacity); pointer-events: none; }",
      "",
    ],
  },
  scrollPace: {
    smooth: [
      "",
      ":root { --fl-sys-pace: var(--fl-sys-pace-smooth); }",
    ],
    inertia: [
      "",
      ":root { --fl-sys-pace: var(--fl-sys-pace-inertia); }",
    ],
  },
  listHover: {
    dim: [
      ":has(> .fl-role-item:hover) > .fl-role-item:not(:hover) { opacity: var(--fl-sys-dim); }",
      ".fl-role-item { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    tint: [
      ".fl-role-item:hover { background-color: var(--fl-sys-surface); }",
      ".fl-role-item { transition: background-color var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    slide: [
      ".fl-role-item:hover { transform: translateX(var(--fl-sys-slide)); }",
      ".fl-role-item { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
  },
  scrollReveal: {
    zoom: [
      "",
      ".fl-role-media { transition: opacity var(--fl-sys-frame) var(--fl-sys-ease), transform var(--fl-sys-frame) var(--fl-sys-ease); }\n:root[data-fl-motion-ready] .fl-role-media[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; transform: scale(var(--fl-sys-frame-scale)); }",
    ],
    rise: [
      "",
      ":is(.fl-role-media, .fl-role-block) { transition: opacity var(--fl-sys-frame) var(--fl-sys-ease), transform var(--fl-sys-frame) var(--fl-sys-ease); }\n:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; transform: translateY(var(--fl-sys-shift)); }",
    ],
    fade: [
      "",
      ":is(.fl-role-media, .fl-role-block) { transition: opacity var(--fl-sys-frame) var(--fl-sys-ease); }\n:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }",
    ],
    scrub: [
      "",
      "@supports (animation-timeline: view()) {\n  .fl-role-media { animation: fl-sys-scrub linear both; animation-timeline: view(); animation-range: cover var(--fl-sys-scrub-from) cover var(--fl-sys-scrub-to); }\n}\n@keyframes fl-sys-scrub { from { transform: scale(var(--fl-sys-scrub-scale)); opacity: var(--fl-sys-scrub-opacity); } }",
    ],
  },
  viewTransition: {
    fade: [
      "",
      "@view-transition { navigation: auto; }\n::view-transition-old(root) { animation: fl-sys-out var(--fl-sys-leave) var(--fl-sys-ease) both; }\n::view-transition-new(root) { animation: fl-sys-in var(--fl-sys-enter) var(--fl-sys-ease) both; }\n@keyframes fl-sys-out { to { opacity: 0; } }\n@keyframes fl-sys-in { from { opacity: 0; } }",
    ],
    slide: [
      "",
      "@view-transition { navigation: auto; }\n::view-transition-old(root) { animation: fl-sys-out-up var(--fl-sys-leave) var(--fl-sys-ease) both; }\n::view-transition-new(root) { animation: fl-sys-in-up var(--fl-sys-enter) var(--fl-sys-ease) both; }\n@keyframes fl-sys-out-up { to { opacity: 0; transform: translateY(calc(var(--fl-sys-view-offset) * -1)); } }\n@keyframes fl-sys-in-up { from { opacity: 0; transform: translateY(var(--fl-sys-view-offset)); } }",
    ],
    curtain: [
      "",
      "@view-transition { navigation: auto; }\n::view-transition-old(root) { animation: none; }\n::view-transition-new(root) { animation: fl-sys-curtain var(--fl-sys-enter) var(--fl-sys-curtain-ease) both; }\n@keyframes fl-sys-curtain { from { clip-path: inset(100% 0 0 0); } }",
    ],
  },
};

/** The role classes the colours are set on, so an ink token follows the Background tone each node sits on. */
const COLOUR_HOSTS = ':where(.fl-role-headline, .fl-role-media, .fl-role-block, .fl-role-item, .fl-role-nav-link, .fl-sys-progress)';

/** The ink tokens a colour pick may name (PHP TokenSets::INK, INK_SURFACES). */
const INKS: ReadonlyArray<string> = ['ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong', 'ink-surface', 'ink-surface-accent'];

const PAIR = /^([0-9]{1,2})px ([0-9]{1,2})px$/;
const PICK = /^([a-z0-9]+(?:-[a-z0-9]+)*)(?:\/([1-9][0-9]?))?$/;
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
 *       two whole lengths of 0–max px, a colour pick a kebab slug at an optional /alpha of 1–99, a font pick a kebab slug.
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

/**
 * @pre none.
 * @post Returns the CSS value of a colour pick (an ink token's, a drawn colour's, white's or black's variable, in a
 *       color-mix() with transparent at its alpha), or null when it names none of them.
 */
function pick(model: BrandModel, drawn: ReadonlyArray<string>, value: string): string | null {
  const m = PICK.exec(value);
  if (m === null) {
    return null;
  }
  const slug = m[1] ?? '';
  const variable = INKS.includes(slug) || slug === 'white' || slug === 'black' ? `--fl-${slug}` : drawn.includes(slug) ? colorVar(model, slug) : null;
  if (variable === null) {
    return null;
  }
  return m[2] !== undefined ? `color-mix(in srgb, var(${variable}) ${m[2]}%, transparent)` : `var(${variable})`;
}

/**
 * @pre none.
 * @post Returns [variable, CSS value] for every value but the colours, in VALUES' order (PHP
 *       BrandMotionSystem::declarations()): a number with its kind's unit, a curve or pair as it is, a font pick a Brand
 *       font's variable or, for mono or a font the Brand lacks, the system's monospace.
 */
export function motionDeclarations(model: BrandModel): Array<readonly [string, string]> {
  const values = motionValues(model);
  const fonts = model.fonts.map((f) => f.slug);
  const units: ReadonlyArray<MotionValueKind> = ['ms', 'px', 'em', 'vh'];
  const out: Array<readonly [string, string]> = [];
  for (const key of Object.keys(VALUES) as MotionValue[]) {
    const [kind, , , , variable] = VALUES[key];
    const value = values[key];
    if (kind === 'colour') {
      continue;
    }
    if (kind === 'font') {
      out.push([variable, fonts.includes(String(value)) ? `var(--fl-font-${value})` : 'ui-monospace, monospace']);
    } else {
      out.push([variable, units.includes(kind) ? `${value}${kind}` : String(value)]);
    }
  }
  return out;
}

/**
 * @pre none.
 * @post Returns [variable, CSS value] for each colour (PHP BrandMotionSystem::colours()); a pick the Brand does not draw
 *       takes its default's.
 */
export function motionColours(model: BrandModel): Array<readonly [string, string]> {
  const values = motionValues(model);
  const drawn = Object.keys(activeColors(model));
  return (Object.keys(COLOURS) as MotionColour[]).map((key) => [VALUES[key][4], pick(model, drawn, String(values[key])) ?? pick(model, drawn, COLOURS[key]) ?? ''] as const);
}

/**
 * @pre none.
 * @post Returns css inside @media (prefers-reduced-motion: no-preference), every line but an empty one indented.
 */
function motionQuery(rules: ReadonlyArray<string>): string {
  return `@media (prefers-reduced-motion: no-preference) {\n${indent(rules.join('\n'))}\n}`;
}

/**
 * @pre none.
 * @post Returns css with every line but an empty one indented by two spaces.
 */
function indent(css: string): string {
  return css.split('\n').map((l) => (l === '' ? '' : `  ${l}`)).join('\n');
}

/**
 * @pre none.
 * @post Returns the system's CSS, as PHP BrandMotionSystem::css() writes it into the site's _fl-brand.css: '' while
 *       every choice is auto; else, inside @layer components, the values' :root rule, the colours on the role classes,
 *       each chosen option's still rules and its moving ones under the no-preference query; after the layer the view
 *       transition's moving rules in their own such query.
 */
export function motionSystemCss(model: BrandModel): string {
  const choices = Object.entries(motionChoices(model)).filter(([, option]) => option !== AUTO) as Array<[MotionChoice, string]>;
  if (choices.length === 0) {
    return '';
  }
  const line = (declarations: ReadonlyArray<readonly [string, string]>): string => declarations.map(([name, value]) => `  ${name}: ${value};`).join('\n');
  const still: string[] = [];
  const moving: string[] = [];
  const page: string[] = [];
  for (const [key, option] of choices) {
    const [s, m] = RULES[key]?.[option] ?? ['', ''];
    if (s !== '') {
      still.push(s);
    }
    if (m !== '') {
      (key === 'viewTransition' ? page : moving).push(m);
    }
  }
  const layer = [`:root {\n${line(motionDeclarations(model))}\n}`, `${COLOUR_HOSTS} {\n${line(motionColours(model))}\n}`, ...still];
  if (moving.length > 0) {
    layer.push(motionQuery(moving));
  }
  const parts = [`@layer components {\n${indent(layer.join('\n'))}\n}`];
  if (page.length > 0) {
    parts.push(motionQuery(page));
  }
  return parts.join('\n');
}
