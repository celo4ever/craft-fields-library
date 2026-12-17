/**
 * The presets index's skeletons: a schematic drawing of each library component, so a card is recognised at a glance.
 * A manifest's `icon` names its skeleton; a component whose icon names none draws its category's. Each skeleton is
 * data, shapes in a 160 × 100 box that ComponentSkeleton.vue draws in the editor's colours.
 */

/** What a shape draws: a text's weight, an image, a button, a surface, a dot or a plus. */
export type ShapeKind =
  | 'title' | 'line' | 'faint' | 'media' | 'shade' | 'soft' | 'accent' | 'accentText' | 'outline' | 'card' | 'cardAccent'
  | 'divider' | 'dark' | 'onDark' | 'onDarkStrong' | 'onDarkRule' | 'onAccent' | 'dashed' | 'dashedFill' | 'logo'
  | 'dot' | 'dotAccent' | 'dotSoft' | 'dotQuiet' | 'plus';

/** [kind, x, y, width, height]; a dot is [kind, cx, cy, radius, radius] and a plus [kind, cx, cy, arm, arm]. */
export type Shape = readonly [ShapeKind, number, number, number, number];

/** A component's drawing; a style draws on the editor's dotted specimen canvas instead of a page. */
export interface Skeleton {
  readonly shapes: ReadonlyArray<Shape>;
  readonly canvas?: 'specimen';
}

const page = (...shapes: Shape[]): Skeleton => ({ shapes });
const specimen = (...shapes: Shape[]): Skeleton => ({ shapes, canvas: 'specimen' });
const at = <T>(points: ReadonlyArray<T>, draw: (point: T, index: number) => Shape[]): Shape[] => points.flatMap(draw);

const HERO: Skeleton = page(
  ['title', 14, 26, 62, 7], ['title', 14, 36, 46, 7],
  ['line', 14, 49, 64, 3], ['line', 14, 55, 56, 3],
  ['accent', 14, 65, 26, 8], ['outline', 44, 65, 22, 8],
  ['media', 90, 16, 56, 68],
);

const NAV: Skeleton = page(
  ['logo', 12, 9, 20, 6], ['line', 62, 10.5, 14, 3], ['line', 80, 10.5, 14, 3], ['line', 98, 10.5, 14, 3], ['accent', 124, 7.5, 24, 8],
  ['divider', 0, 23, 160, 0.8],
  ['faint', 12, 36, 92, 7], ['faint', 12, 48, 70, 3], ['faint', 12, 54, 62, 3], ['faint', 12, 66, 136, 22],
);

const SECTION: Skeleton = page(
  ['dashed', 10, 12, 140, 76],
  ['title', 22, 23, 56, 6], ['line', 22, 33, 40, 3],
  ['dashedFill', 22, 44, 56, 34], ['dashedFill', 82, 44, 56, 34],
);

/** A popup: a panel at the centre of its overlay, with its close mark, a title, two lines and a button. */
const POPUP: Skeleton = page(
  ['shade', 0, 0, 160, 100],
  ['card', 38, 20, 84, 60],
  ['line', 110, 25, 6, 3],
  ['title', 48, 36, 50, 6], ['line', 48, 47, 60, 3], ['line', 48, 53, 46, 3],
  ['accent', 48, 63, 28, 8],
);

/** A cursor label: a picture with the label a pointer over it shows. */
const CURSOR: Skeleton = page(
  ['media', 10, 12, 140, 76],
  ['accent', 82, 54, 40, 12], ['onAccent', 90, 58.5, 24, 3],
);

const BUTTON_STYLE: Skeleton = specimen(['accent', 50, 40, 60, 20], ['onAccent', 62, 48.5, 28, 3.5], ['onAccent', 94, 47.5, 5, 5]);

/** Each library component's skeleton, by the icon its manifest declares. */
export const SKELETONS: Readonly<Record<string, Skeleton>> = {
  hero: HERO,
  popup: POPUP,
  cursor: CURSOR,
  'hero-carousel': page(
    ['shade', 8, 8, 144, 84],
    ['onDarkStrong', 22, 38, 72, 7], ['onDarkStrong', 22, 48, 54, 7], ['onDark', 22, 60, 60, 3],
    ['dotAccent', 70, 84, 2.2, 2.2], ['dot', 78, 84, 2.2, 2.2], ['dot', 86, 84, 2.2, 2.2],
  ),
  cta: page(['soft', 10, 22, 140, 56], ['title', 38, 35, 84, 7], ['line', 48, 47, 64, 3], ['accent', 64, 57, 32, 9]),
  columns: page(...at([12, 60, 108], (x) => [['media', x, 18, 40, 26], ['title', x, 51, 28, 5], ['line', x, 60, 40, 3], ['line', x, 66, 32, 3]])),
  content: page(
    ['media', 12, 16, 64, 68],
    ['title', 88, 26, 54, 7], ['title', 88, 36, 40, 7],
    ['line', 88, 50, 58, 3], ['line', 88, 56, 52, 3], ['line', 88, 62, 56, 3],
    ['accent', 88, 71, 24, 7],
  ),
  entries: page(
    ['title', 12, 12, 50, 6], ['line', 118, 13.5, 30, 3],
    ...at([12, 60, 108], (x) => [['media', x, 26, 40, 28], ['soft', x, 59, 16, 3], ['title', x, 65, 36, 4], ['line', x, 72, 30, 3]]),
  ),
  feature: page(
    ['title', 50, 10, 60, 6], ['line', 58, 19, 44, 3],
    ...at([[14, 32], [62, 32], [110, 32], [14, 62], [62, 62], [110, 62]] as const, ([x, y]) => [
      ['soft', x, y, 9, 9], ['title', x + 13, y + 2.5, 22, 4], ['line', x, y + 14, 36, 3], ['line', x, y + 19, 28, 3],
    ]),
  ),
  carousel: page(
    ['title', 12, 12, 46, 6], ['outline', 124, 10, 10, 10], ['outline', 138, 10, 10, 10],
    ...at([12, 74, 136], (x) => [['card', x, 28, 56, 60], ['media', x + 4, 32, 48, 32], ['title', x + 4, 70, 36, 4], ['line', x + 4, 77, 42, 3]]),
  ),
  faqs: page(
    ['title', 12, 12, 54, 6],
    ...at([30, 45, 60, 75], (y, i) => [['title', 12, y, i === 0 ? 92 : 80 - i * 6, 4], ['plus', 144, y + 2, 3.5, 3.5], ['divider', 12, y + 9, 136, 0.8]]),
  ),
  brands: page(
    ['title', 46, 24, 68, 5], ['line', 56, 33, 48, 3],
    ...at([[12, 50], [44, 50], [76, 50], [108, 50], [28, 66], [60, 66], [92, 66], [124, 66]] as const, ([x, y]) => [
      ['dotQuiet', x + 3, y + 3, 3, 3], ['title', x + 8.5, y + 1.6, 16, 2.8],
    ]),
  ),
  testimonials: page(
    ['title', 52, 10, 56, 6],
    ...at([10, 58, 106], (x) => [
      ['card', x, 24, 44, 64], ['soft', x + 5, 30, 8, 5],
      ['line', x + 5, 40, 34, 3], ['line', x + 5, 46, 30, 3], ['line', x + 5, 52, 32, 3],
      ['dotSoft', x + 10, 76, 4.5, 4.5], ['title', x + 18, 73, 18, 3], ['line', x + 18, 78.5, 14, 2.5],
    ]),
  ),
  form: page(
    ['title', 14, 24, 52, 7], ['line', 14, 36, 48, 3], ['line', 14, 42, 40, 3],
    ['card', 82, 12, 66, 76],
    ['line', 88, 19, 18, 2.5], ['outline', 88, 24, 54, 8],
    ['line', 88, 37, 18, 2.5], ['outline', 88, 42, 54, 8],
    ['line', 88, 55, 22, 2.5], ['outline', 88, 60, 54, 14],
    ['accent', 88, 78, 22, 6],
  ),
  tabs: page(
    ['title', 12, 14, 24, 4], ['accent', 12, 21, 24, 1.6], ['line', 44, 14.5, 22, 3], ['line', 74, 14.5, 22, 3],
    ['divider', 12, 22.6, 136, 0.8],
    ['media', 12, 32, 62, 54],
    ['title', 84, 38, 52, 6], ['line', 84, 50, 58, 3], ['line', 84, 56, 52, 3], ['line', 84, 62, 56, 3],
    ['outline', 84, 72, 24, 7],
  ),
  pricing: page(
    ['title', 52, 8, 56, 5],
    ...at([10, 58, 106], (x, i): Shape[] => [
      [i === 1 ? 'cardAccent' : 'card', x, 20, 44, 72],
      ...(i === 1 ? [['soft', x + 22, 24, 17, 4] as Shape] : []),
      ['line', x + 5, 31, 20, 3], ['title', x + 5, 38, 24, 7],
      ['line', x + 5, 52, 30, 2.5], ['line', x + 5, 58, 26, 2.5], ['line', x + 5, 64, 32, 2.5],
      [i === 1 ? 'accent' : 'outline', x + 5, 78, 34, 7],
    ]),
  ),
  // A framed list of links, the current one marked by a rule at its left.
  toc: page(
    ['title', 52, 12, 56, 5],
    ['card', 44, 26, 72, 60],
    ...at([36, 48, 60, 72], (y, i): Shape[] => [[i === 1 ? 'accent' : 'divider', 52, y - 1, 1.4, 7], [i === 1 ? 'accentText' : 'line', 57, y + 1, i % 2 === 0 ? 40 : 32, 3]]),
  ),
  // Four boxes of a number over a label, and a round pause control.
  countdown: page(
    ['title', 52, 12, 56, 5],
    ...at([24, 52, 80, 108], (x): Shape[] => [['card', x, 32, 24, 30], ['title', x + 6, 39, 12, 9], ['faint', x + 5, 53, 14, 3]]),
    ['dotSoft', 140, 47, 4, 4],
    ['accent', 64, 74, 32, 8],
  ),
  // A line down the middle, a marker on it per event and the events on alternate sides.
  timeline: page(
    ['title', 52, 8, 56, 5],
    ['divider', 79.6, 20, 0.8, 74],
    ...at([0, 1, 2], (i): Shape[] => {
      const y = 24 + i * 24;
      const x = i % 2 === 0 ? 24 : 92;
      return [['dotAccent', 80, y + 2, 2.6, 2.6], ['line', x, y, 20, 2.5], ['title', x, y + 5, 44, 5], ['faint', x, y + 13, 40, 3]];
    }),
  ),
  section: SECTION,
  nav: NAV,
  footer: page(
    ['faint', 12, 10, 92, 6], ['faint', 12, 20, 66, 3], ['faint', 12, 26, 58, 3],
    ['dark', 0, 40, 160, 60],
    ['onDarkStrong', 12, 51, 22, 6], ['onDark', 12, 61, 34, 2.5], ['onDark', 12, 66, 28, 2.5],
    ...at([62, 94, 126], (x) => [['onDarkStrong', x, 51, 18, 3], ['onDark', x, 58, 22, 2.5], ['onDark', x, 63, 18, 2.5], ['onDark', x, 68, 20, 2.5]]),
    ['onDarkRule', 12, 82, 136, 0.6], ['onDark', 12, 88, 40, 2.5],
  ),
  'button-style': BUTTON_STYLE,
  'link-style': specimen(['accentText', 50, 45, 50, 5], ['accent', 50, 53, 50, 1.4], ['accentText', 104, 45, 6, 5]),
  // A text: a heading, a paragraph, a list's two items and a quote with its accent bar.
  'rich-text-style': specimen(
    ['title', 34, 16, 56, 6], ['line', 34, 28, 92, 3], ['line', 34, 34, 84, 3], ['line', 34, 40, 88, 3],
    ['dotSoft', 36, 50, 3, 3], ['line', 42, 50, 60, 3], ['dotSoft', 36, 57, 3, 3], ['line', 42, 57, 52, 3],
    ['accent', 34, 67, 1.6, 14], ['line', 40, 69, 70, 3], ['line', 40, 75, 58, 3],
  ),
  'testimonials-card': specimen(
    ['card', 34, 14, 92, 72], ['soft', 42, 22, 10, 7],
    ['line', 42, 36, 74, 3], ['line', 42, 42, 68, 3], ['line', 42, 48, 72, 3],
    ['dotSoft', 49, 72, 5, 5], ['title', 58, 69, 30, 3], ['line', 58, 74.5, 22, 2.5],
  ),
};

/** Each category's skeleton, for a component whose icon names none. */
export const FALLBACKS: Readonly<Record<string, Skeleton>> = {
  modules: page(['title', 14, 22, 58, 7], ['line', 14, 34, 48, 3], ['line', 14, 40, 40, 3], ['media', 14, 52, 132, 34]),
  sections: SECTION,
  globals: NAV,
  styles: BUTTON_STYLE,
};

/**
 * @pre none.
 * @post Returns the skeleton icon names with its key (the icon), else category's (the category), else the modules one.
 */
export function skeletonFor(icon: string, category: string): { key: string; skeleton: Skeleton } {
  const own = SKELETONS[icon];
  if (own !== undefined) {
    return { key: icon, skeleton: own };
  }
  const key = FALLBACKS[category] !== undefined ? category : 'modules';
  return { key, skeleton: FALLBACKS[key] as Skeleton };
}
