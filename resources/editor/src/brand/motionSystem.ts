/**
 * The Brand's motion system's CSS (docs/specs/MOTION-SYSTEM.md §5): the twin of PHP brand\BrandMotionSystem::css(), which
 * the Motion tab's stage plays before a save. It is the site's, byte for byte (tests/fixtures/brand/motion-system-css.json
 * holds both to every option); the choices and values it reads are motionValues.ts's.
 */
import { activeColors, colorVar } from './model';
import { AUTO, COLOURS, PICK, VALUES, motionChoices, motionValues } from './motionValues';
import type { BrandModel, MotionChoice, MotionColour, MotionValue, MotionValueKind } from './types';

/** Each option's rules, [still, moving] (PHP BrandMotionSystem::RULES). */
const RULES: Readonly<Partial<Record<MotionChoice, Readonly<Record<string, readonly [string, string]>>>>> = {
  navHover: {
    underline: [
      ":is(.fl-role-nav-link, .fl-role-link) { position: relative; }\n.fl-role-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { text-decoration-line: none; }\n:is(.fl-role-nav-link, .fl-role-link)::after { content: \"\"; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1); height: var(--fl-sys-line); background: currentColor; transform: scaleX(0); transform-origin: 0 50%; }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scaleX(1); }",
      ":is(.fl-role-nav-link, .fl-role-link)::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    centerline: [
      ":is(.fl-role-nav-link, .fl-role-link) { position: relative; }\n.fl-role-link:is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { text-decoration-line: none; }\n:is(.fl-role-nav-link, .fl-role-link)::after { content: \"\"; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1); height: var(--fl-sys-line-center); background: currentColor; transform: scaleX(0); transform-origin: 50% 50%; }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scaleX(1); }",
      ":is(.fl-role-nav-link, .fl-role-link)::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    opacity: [
      "@media (hover: hover) {\n  [data-fl-nav]:has(.fl-role-nav-link:hover) .fl-role-nav-link:not(:hover) { opacity: var(--fl-sys-dim); }\n  .fl-role-link:hover { opacity: var(--fl-sys-dim); }\n}",
      ":is(.fl-role-nav-link, .fl-role-link) { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease), color var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    dot: [
      ":is(.fl-role-nav-link, .fl-role-link) { position: relative; }\n:is(.fl-role-nav-link, .fl-role-link)::after { content: \"\"; position: absolute; left: 50%; bottom: calc(var(--fl-sys-dot-offset) * -1); width: var(--fl-sys-dot); height: var(--fl-sys-dot); margin-left: calc(var(--fl-sys-dot) / -2); border-radius: 50%; background: var(--fl-sys-tint); transform: scale(0); }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"])::after { transform: scale(1); }",
      ":is(.fl-role-nav-link, .fl-role-link)::after { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    invert: [
      ".fl-role-nav-link { padding: var(--fl-sys-block-padding); }\n:is(.fl-role-nav-link, .fl-role-link):is(:hover, :focus-visible, [aria-current=\"page\"], [aria-current=\"true\"]) { background-color: var(--fl-sys-ink); color: var(--fl-sys-paper); }",
      ":is(.fl-role-nav-link, .fl-role-link) { transition: background-color var(--fl-sys-invert) linear, color var(--fl-sys-invert) linear; }",
    ],
    roll: [
      ":is(.fl-role-nav-link, .fl-role-link).fx-text-swap { position: relative; display: inline-flex; overflow: hidden; }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap > [data-fl-fx-layer] { display: inline-flex; align-items: center; gap: inherit; }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap > [data-fl-fx-layer=\"in\"] { position: absolute; inset: 0; transform: translateY(100%); }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"out\"] { transform: translateY(calc(var(--fl-fx-travel, 100%) * -1)); }\n:is(.fl-role-nav-link, .fl-role-link).fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"in\"] { transform: translateY(0); }",
      ":is(.fl-role-nav-link, .fl-role-link).fx-text-swap > [data-fl-fx-layer] { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
  },
  buttonHover: {
    lift: [
      ".fl-role-button { position: relative; }\n.fl-role-button:is(:hover, :focus-visible) { transform: translateY(calc(var(--fl-sys-lift) * -1)); }\n.fl-role-button:hover::after { content: \"\"; position: absolute; inset: 100% 0 auto; height: var(--fl-sys-lift); }",
      ".fl-role-button { transition-property: transform, translate, scale, color, background-color, border-color; transition-duration: var(--fl-sys-nav); transition-timing-function: var(--fl-sys-ease); }",
    ],
    fill: [
      ".fl-role-button { position: relative; isolation: isolate; overflow: hidden; }\n.fl-role-button::before { content: \"\"; position: absolute; inset: 0; z-index: -1; background: var(--fl-sys-ink); transform: scaleX(0); transform-origin: 0 50%; }\n.fl-role-button:is(:hover, :focus-visible) { color: var(--fl-sys-paper); }\n.fl-role-button:is(:hover, :focus-visible)::before { transform: scaleX(1); }",
      ".fl-role-button { transition-property: transform, translate, scale, color, background-color, border-color; transition-duration: var(--fl-sys-nav); transition-timing-function: var(--fl-sys-ease); }\n.fl-role-button::before { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    invert: [
      ".fl-role-button:is(:hover, :focus-visible) { background-color: var(--fl-sys-ink); border-color: var(--fl-sys-ink); color: var(--fl-sys-paper); }",
      ".fl-role-button { transition-property: color, background-color, border-color, transform, translate, scale; transition-duration: var(--fl-sys-invert), var(--fl-sys-invert), var(--fl-sys-invert), var(--fl-sys-nav), var(--fl-sys-nav), var(--fl-sys-nav); transition-timing-function: linear, linear, linear, var(--fl-sys-ease), var(--fl-sys-ease), var(--fl-sys-ease); }",
    ],
    roll: [
      ".fl-role-button.fx-text-swap { position: relative; overflow: hidden; }\n.fl-role-button.fx-text-swap > [data-fl-fx-layer] { display: inline-flex; align-items: center; justify-content: center; gap: inherit; }\n.fl-role-button.fx-text-swap > [data-fl-fx-layer=\"in\"] { position: absolute; inset: 0; transform: translateY(100%); }\n.fl-role-button.fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"out\"] { transform: translateY(calc(var(--fl-fx-travel, 100%) * -1)); }\n.fl-role-button.fx-text-swap:is(:hover, :focus-visible) > [data-fl-fx-layer=\"in\"] { transform: translateY(0); }",
      ".fl-role-button.fx-text-swap > [data-fl-fx-layer] { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    arrow: [
      ".fl-role-button:is(:hover, :focus-visible) svg { transform: translateX(var(--fl-sys-arrow)); }",
      ".fl-role-button svg { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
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
      ".fl-sys-progress { position: fixed; z-index: var(--fl-sys-layer); top: 50%; right: var(--fl-sys-rail-inset); width: var(--fl-sys-rail-width); height: var(--fl-sys-rail-height); border-radius: var(--fl-sys-rail-radius); background: var(--fl-sys-rule); transform: translateY(-50%); pointer-events: none; }\n.fl-sys-progress-fill { display: block; height: 100%; border-radius: var(--fl-sys-rail-radius) / calc(var(--fl-sys-rail-radius) / max(var(--fl-scroll-progress, 0), 0.01)); background: var(--fl-sys-ink); transform-origin: 50% 0; transform: scaleY(var(--fl-scroll-progress, 0)); }\n@media (width < 48rem) { .fl-sys-progress { display: none; } }",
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
      "@media (hover: hover) {\n  :has(> .fl-role-item:hover) > .fl-role-item:not(:hover) { opacity: var(--fl-sys-dim); }\n}",
      ".fl-role-item { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    tint: [
      "@media (hover: hover) {\n  .fl-role-item:hover { background-color: var(--fl-sys-surface); }\n}",
      ".fl-role-item { transition: background-color var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
    slide: [
      "@media (hover: hover) {\n  .fl-role-item:hover { transform: translateX(var(--fl-sys-slide)); }\n}",
      ".fl-role-item { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }",
    ],
  },
  scrollReveal: {
    zoom: [
      "",
      ":root[data-fl-motion-ready] .fl-role-media[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }\n:root[data-fl-motion-ready] .fl-role-media[data-fl-motion][data-fl-in-view] { animation: fl-sys-zoom var(--fl-sys-frame) var(--fl-sys-ease) backwards; animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span)); }\n@keyframes fl-sys-zoom { from { opacity: 0; transform: scale(var(--fl-sys-frame-scale)); } }",
    ],
    rise: [
      "",
      ":root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }\n:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion][data-fl-in-view] { animation: fl-sys-rise var(--fl-sys-frame) var(--fl-sys-ease) backwards; animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span)); }\n@keyframes fl-sys-rise { from { opacity: 0; transform: translateY(var(--fl-sys-shift)); } }",
    ],
    fade: [
      "",
      ":root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion]:not([data-fl-in-view]) { opacity: 0; }\n:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block)[data-fl-motion][data-fl-in-view] { animation: fl-sys-fade var(--fl-sys-frame) var(--fl-sys-ease) backwards; animation-delay: min(var(--fl-motion-index, 0) * var(--fl-motion-step, var(--fl-stagger)), var(--fl-stagger-span)); }\n@keyframes fl-sys-fade { from { opacity: 0; } }",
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
const COLOUR_HOSTS = ':where(.fl-role-headline, .fl-role-media, .fl-role-block, .fl-role-item, .fl-role-nav-link, .fl-role-link, .fl-role-button, .fl-sys-progress)';

/** A dressed button's own hover move giving way to the Brand's Button hover (PHP BrandMotionSystem::BUTTON_OWN_MOVE). */
export const BUTTON_OWN_MOVE = '.fl-role-button:is(:hover, :focus-visible), .fl-role-button:is(:hover, :focus-visible) svg { translate: none; }';

/** The side rail standing in for the browser's scrollbar, while railScrollbar is on (PHP BrandMotionSystem::RAIL_SCROLLBAR). */
export const RAIL_SCROLLBAR = `@media (width >= 48rem) {
  :root:has(.fl-sys-progress) { scrollbar-width: none; }
  :root:has(.fl-sys-progress)::-webkit-scrollbar { display: none; }
  .fl-sys-progress { pointer-events: auto; cursor: grab; touch-action: none; }
  .fl-sys-progress::before { content: ""; position: absolute; inset-block: 0; inset-inline: min(0px, (var(--fl-sys-rail-width) - 24px) / 2); }
  .fl-sys-progress[data-fl-dragging] { cursor: grabbing; }
}`;

/** The ink tokens a colour pick may name (PHP TokenSets::INK, INK_SURFACES). */
const INKS: ReadonlyArray<string> = ['ink-strong', 'ink', 'ink-body', 'ink-soft', 'ink-muted', 'ink-accent', 'ink-accent-strong', 'ink-surface', 'ink-surface-accent'];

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
 * @pre option is one of key's options.
 * @post Returns the values option's rules read (they name the value's variable; the side rail's RAIL_SCROLLBAR
 *       counts as its), in VALUES' order: what that option draws with, which its block of the Motion tab shows.
 */
export function optionValues(key: MotionChoice, option: string): MotionValue[] {
  const rules = [...(RULES[key]?.[option] ?? []), key === 'scrollIndicator' && option === 'rail' ? RAIL_SCROLLBAR : ''].join('\n');
  return (Object.keys(VALUES) as MotionValue[]).filter((value) => rules.includes(`var(${VALUES[value][4]})`));
}

/**
 * @pre none.
 * @post Returns, for each colour a chosen option draws with (optionValues()), the choices that do, in COLOURS' and
 *       CHOICES' order; a colour no chosen option draws is absent, so the stage's strip shows only those.
 */
export function motionColourUses(model: BrandModel): Partial<Record<MotionColour, MotionChoice[]>> {
  const chosen = Object.entries(motionChoices(model)).filter(([, option]) => option !== AUTO) as Array<[MotionChoice, string]>;
  const uses: Partial<Record<MotionColour, MotionChoice[]>> = {};
  for (const colour of Object.keys(COLOURS) as MotionColour[]) {
    const by = chosen.filter(([key, option]) => optionValues(key, option).includes(colour)).map(([key]) => key);
    if (by.length > 0) {
      uses[colour] = by;
    }
  }
  return uses;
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
 * @post Returns the system's CSS, as PHP BrandMotionSystem::css() writes it into the site's _fl-brand.css: while every
 *       choice is auto, '' or, with the link glide off, only the :root rule turning it off; else, in no layer (a role's choice wins over its preset's own utilities), the values'
 *       :root rule, the colours on the role classes, each chosen option's still rules (a Button hover's followed by
 *       BUTTON_OWN_MOVE, the side rail's by RAIL_SCROLLBAR while railScrollbar is on) and its moving ones under the no-preference query; then the view transition's moving rules in their own such query.
 */
export function motionSystemCss(model: BrandModel): string {
  const choices = Object.entries(motionChoices(model)).filter(([, option]) => option !== AUTO) as Array<[MotionChoice, string]>;
  const values = motionValues(model);
  if (choices.length === 0) {
    return values.linkGlide === 0 ? `:root {\n  ${VALUES.linkGlide[4]}: 0;\n}` : '';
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
    if (key === 'buttonHover') {
      still.push(BUTTON_OWN_MOVE);
    }
    if (key === 'scrollIndicator' && option === 'rail' && values.railScrollbar === 1) {
      still.push(RAIL_SCROLLBAR);
    }
    if (m !== '') {
      (key === 'viewTransition' ? page : moving).push(m);
    }
  }
  const colours = motionColours(model);
  const groundPaper = values.paper === COLOURS.paper && INKS.includes(String(values.ink));
  const colourDeclarations = groundPaper ? colours.filter(([name]) => name !== VALUES.paper[4]) : colours;
  const parts = [`:root {\n${line(motionDeclarations(model))}\n}`, `${COLOUR_HOSTS} {\n${line(colourDeclarations)}\n}`];
  if (groundPaper) {
    parts.push(':where(:root, .fl-ground-page, .fl-ground-tinted) { --fl-sys-paper: var(--fl-white); }\n:where(.fl-ground-dark, .fl-ground-brand) { --fl-sys-paper: var(--fl-ground-page-ink-strong); }');
  }
  parts.push(...still);
  if (moving.length > 0) {
    parts.push(motionQuery(moving));
  }
  if (page.length > 0) {
    parts.push(motionQuery(page));
  }
  return parts.join('\n');
}
