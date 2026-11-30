/**
 * The editor icon set (P4-CONTRACTS §6.2): the names `display.values.*.*.icon` uses, plus the editor's own
 * UI icons. Each icon is SVG shape data drawn by Icon.vue in a 16×16 box with `currentColor`, so it follows
 * the text colour and the CP theme.
 */

/** One SVG shape of an icon. Strokes use currentColor unless `stroke` says otherwise. */
export interface IconShape {
  readonly tag: 'path' | 'rect' | 'circle' | 'line';
  readonly attrs: Readonly<Record<string, string | number>>;
}

/** An icon: its shapes, drawn in a 16×16 viewBox. */
export interface IconDef {
  readonly shapes: ReadonlyArray<IconShape>;
}

const p = (d: string, extra: Record<string, string | number> = {}): IconShape => ({ tag: 'path', attrs: { d, ...extra } });
const r = (x: number, y: number, width: number, height: number, extra: Record<string, string | number> = {}): IconShape => ({
  tag: 'rect',
  attrs: { x, y, width, height, ...extra },
});
const c = (cx: number, cy: number, radius: number, extra: Record<string, string | number> = {}): IconShape => ({ tag: 'circle', attrs: { cx, cy, r: radius, ...extra } });
const FILL = { fill: 'currentColor', stroke: 'none' };
const FAINT = { opacity: 0.35 };

/** Icons named by the registry display data (`display.values.<group>.<value>.icon`). */
export const DISPLAY_ICONS = {
  'align-left': { shapes: [p('M2 3.5h12M2 6.5h8M2 9.5h10M2 12.5h6')] },
  'align-center': { shapes: [p('M2 3.5h12M4 6.5h8M3 9.5h10M5 12.5h6')] },
  'align-right': { shapes: [p('M2 3.5h12M6 6.5h8M4 9.5h10M8 12.5h6')] },
  'align-stretch': { shapes: [p('M2 3.5h12M2 6.5h12M2 9.5h12M2 12.5h12')] },
  'border-top': { shapes: [r(2.5, 2.5, 11, 11, { ...FAINT, 'stroke-dasharray': '1.5 1.5' }), p('M2.5 2.5h11', { 'stroke-width': 2 })] },
  'border-right': { shapes: [r(2.5, 2.5, 11, 11, { ...FAINT, 'stroke-dasharray': '1.5 1.5' }), p('M13.5 2.5v11', { 'stroke-width': 2 })] },
  'border-bottom': { shapes: [r(2.5, 2.5, 11, 11, { ...FAINT, 'stroke-dasharray': '1.5 1.5' }), p('M2.5 13.5h11', { 'stroke-width': 2 })] },
  'border-left': { shapes: [r(2.5, 2.5, 11, 11, { ...FAINT, 'stroke-dasharray': '1.5 1.5' }), p('M2.5 2.5v11', { 'stroke-width': 2 })] },
  'border-x': { shapes: [r(2.5, 2.5, 11, 11, { ...FAINT, 'stroke-dasharray': '1.5 1.5' }), p('M2.5 2.5v11M13.5 2.5v11', { 'stroke-width': 2 })] },
  'border-y': { shapes: [r(2.5, 2.5, 11, 11, { ...FAINT, 'stroke-dasharray': '1.5 1.5' }), p('M2.5 2.5h11M2.5 13.5h11', { 'stroke-width': 2 })] },
  'direction-row': { shapes: [r(1.5, 4.5, 3.5, 7, { rx: 0.8 }), r(6.25, 4.5, 3.5, 7, { rx: 0.8 }), r(11, 4.5, 3.5, 7, { rx: 0.8 })] },
  'direction-column': { shapes: [r(4.5, 1.5, 7, 3.5, { rx: 0.8 }), r(4.5, 6.25, 7, 3.5, { rx: 0.8 }), r(4.5, 11, 7, 3.5, { rx: 0.8 })] },
  'justify-start': { shapes: [p('M1.5 2v12'), r(3.5, 5, 3, 6, FILL), r(7.5, 5, 3, 6, FILL)] },
  'justify-center': { shapes: [p('M8 2v12', FAINT), r(3.5, 5, 3, 6, FILL), r(9.5, 5, 3, 6, FILL)] },
  'justify-end': { shapes: [p('M14.5 2v12'), r(5.5, 5, 3, 6, FILL), r(9.5, 5, 3, 6, FILL)] },
  'justify-between': { shapes: [p('M1.5 2v12M14.5 2v12'), r(3, 5, 3, 6, FILL), r(10, 5, 3, 6, FILL)] },
  'justify-around': { shapes: [p('M1.5 2v12M14.5 2v12'), r(4, 5, 3, 6, FILL), r(9, 5, 3, 6, FILL)] },
  'justify-evenly': { shapes: [p('M1.5 2v12M14.5 2v12'), r(3.5, 5, 2.5, 6, FILL), r(6.75, 5, 2.5, 6, FILL), r(10, 5, 2.5, 6, FILL)] },
  transparent: { shapes: [r(2.5, 2.5, 11, 11, { rx: 2 }), p('M3 13 13 3', { stroke: '#ef4444' })] },
} as const satisfies Readonly<Record<string, IconDef>>;

/** The editor's own UI icons. */
export const UI_ICONS = {
  none: { shapes: [p('M4.5 4.5l7 7M11.5 4.5l-7 7')] },
  check: { shapes: [p('M3.5 8.5l3 3 6-7')] },
  copy: { shapes: [r(5.5, 5.5, 8, 8, { rx: 1.5 }), p('M10.5 5.5V3.5a1 1 0 0 0-1-1h-6a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2')] },
  link: { shapes: [p('M6.5 9.5l3-3M6 4.5l1-1a2.8 2.8 0 0 1 4 4l-1 1M10 11.5l-1 1a2.8 2.8 0 0 1-4-4l1-1')] },
  unlink: { shapes: [p('M6 4.5l1-1a2.8 2.8 0 0 1 4 4l-1 1M10 11.5l-1 1a2.8 2.8 0 0 1-4-4l1-1M2.5 2.5l11 11')] },
  edit: { shapes: [p('M9.5 2.5h4v4M13.5 2.5 7.5 8.5'), p('M12 9.5v3a1 1 0 0 1-1 1H3.5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h3')] },
  image: { shapes: [r(2, 2.5, 12, 11, { rx: 1.5 }), c(5.5, 6, 1.2, FILL), p('M2 11.5l3.5-3.5 3 2.5 2-2 3.5 3.5')] },
  replace: { shapes: [p('M3 6.5a5 5 0 0 1 9-2M13 9.5a5 5 0 0 1-9 2'), p('M12.5 2v3h-3M3.5 14v-3h3')] },
  clear: { shapes: [p('M3 4.5h10M6.5 4.5V3h3v1.5M4.5 4.5l.7 8.5a1 1 0 0 0 1 .9h3.6a1 1 0 0 0 1-.9l.7-8.5')] },
  undo: { shapes: [p('M5.5 4 2.5 7l3 3M3 7h7a3.5 3.5 0 0 1 0 7H8')] },
  'move-up': { shapes: [p('M8 13.5v-11M4 6.5l4-4 4 4')] },
  'move-down': { shapes: [p('M8 2.5v11M4 9.5l4 4 4-4')] },
  indent: { shapes: [p('M2.5 3.5h11M7.5 6.5h6M7.5 9.5h6M2.5 12.5h11'), p('M2.5 6l2.5 2-2.5 2')] },
  outdent: { shapes: [p('M2.5 3.5h11M7.5 6.5h6M7.5 9.5h6M2.5 12.5h11'), p('M5 6 2.5 8 5 10')] },
  redo: { shapes: [p('M10.5 4l3 3-3 3M13 7H6a3.5 3.5 0 0 0 0 7h2')] },
  'chevron-down': { shapes: [p('M4 6l4 4 4-4')] },
  'chevron-right': { shapes: [p('M6 4l4 4-4 4')] },
  external: { shapes: [p('M9.5 2.5h4v4M13.5 2.5 7.5 8.5'), p('M12 9.5v3a1 1 0 0 1-1 1H3.5a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1h3')] },
  style: { shapes: [r(1.5, 5, 13, 6, { rx: 2 }), p('M4.5 8h7')] },
  hover: { shapes: [p('M5 2.5v7.5l2-1.8 1.4 3.3 1.5-.6-1.4-3.3 2.6-.2z')] },
  more: { shapes: [c(3.5, 8, 1.1, FILL), c(8, 8, 1.1, FILL), c(12.5, 8, 1.1, FILL)] },
  'corners-linked': { shapes: [r(3, 3, 10, 10, { rx: 3 })] },
  'corners-split': { shapes: [p('M3 6.5V5.5a2.5 2.5 0 0 1 2.5-2.5h1M9.5 3h1A2.5 2.5 0 0 1 13 5.5v1M13 9.5v1a2.5 2.5 0 0 1-2.5 2.5h-1M6.5 13h-1A2.5 2.5 0 0 1 3 10.5v-1')] },
  eye: { shapes: [p('M1.5 8s2.4-4.5 6.5-4.5S14.5 8 14.5 8s-2.4 4.5-6.5 4.5S1.5 8 1.5 8z'), c(8, 8, 2)] },
  'eye-off': { shapes: [p('M6.6 3.7A6.6 6.6 0 0 1 8 3.5c4.1 0 6.5 4.5 6.5 4.5a11 11 0 0 1-1.6 2.2M9.4 12.3a6.6 6.6 0 0 1-1.4.2C3.9 12.5 1.5 8 1.5 8a11 11 0 0 1 2.4-2.9'), p('M6.6 6.6a2 2 0 0 0 2.8 2.8'), p('M2.5 2.5l11 11')] },
} as const satisfies Readonly<Record<string, IconDef>>;

/** Every icon name: the display icons and the UI icons. */
export type IconName = keyof typeof DISPLAY_ICONS | keyof typeof UI_ICONS;

/** The whole set, by name. */
export const ICONS: Readonly<Record<IconName, IconDef>> = Object.freeze({ ...DISPLAY_ICONS, ...UI_ICONS });

/** The icon names the registry display data may use. */
export const DISPLAY_ICON_NAMES: ReadonlyArray<string> = Object.freeze(Object.keys(DISPLAY_ICONS));

/**
 * @pre none.
 * @post Returns true when name is an icon of the set.
 */
export function isIconName(name: string | null | undefined): name is IconName {
  return typeof name === 'string' && Object.hasOwn(ICONS, name);
}
