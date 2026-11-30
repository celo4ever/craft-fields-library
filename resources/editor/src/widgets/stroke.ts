/**
 * The stroke widget's model (P14): a `stroke` value (Registry::STROKE_PATTERN, canonical) read as one width per side
 * and one brand colour at an opacity, and written back. A side without a width draws nothing; no width on any side is
 * no stroke (`none`).
 */
import { canonicalCustom } from '../core/normalize';
import { SIDES, type Side } from './boxModel';

/** A stroke as the widget edits it. */
export interface Stroke {
  /** Each side's width in px; 0 draws nothing there. */
  readonly widths: Readonly<Record<Side, number>>;
  /** The colour's brand variable, `var(--fl-…)`. */
  readonly colour: string;
  /** The colour's opacity, 0 to 100. */
  readonly opacity: number;
}

/** A side of a canonical stroke value: its offsets, then its colour, plain or at an alpha. */
const LAYER = /(-?\d+(?:\.\d+)?)px_(-?\d+(?:\.\d+)?)px_0px_0px_(?:(var\(--fl-[a-z0-9-]+\))|color-mix\(in_srgb,(var\(--fl-[a-z0-9-]+\))_(\d+(?:\.\d+)?)%,transparent\))/g;

/** Where a side's width goes in its layer's offsets (Registry::STROKE_LAYER). */
const OFFSETS: Readonly<Record<Side, (width: number) => string>> = {
  top: (width) => `0px_${width}px`,
  right: (width) => `-${width}px_0px`,
  bottom: (width) => `0px_-${width}px`,
  left: (width) => `${width}px_0px`,
};

/**
 * @pre none.
 * @post Returns the stroke value stands for; null for no value, `none` or a value that is not a stroke.
 */
export function parseStroke(value: string | null): Stroke | null {
  if (value === null || canonicalCustom('stroke', value) === null) {
    return null;
  }
  const widths: Record<Side, number> = { top: 0, right: 0, bottom: 0, left: 0 };
  let colour = '';
  let opacity = 100;
  for (const [, x, y, plain, mixed, alpha] of value.matchAll(LAYER)) {
    const dx = Number(x);
    const dy = Number(y);
    const side: Side = dx === 0 ? (dy > 0 ? 'top' : 'bottom') : dx < 0 ? 'right' : 'left';
    widths[side] = Math.abs(dx === 0 ? dy : dx);
    colour = plain ?? mixed ?? '';
    opacity = alpha === undefined ? 100 : Number(alpha);
  }
  return { widths, colour, opacity };
}

/**
 * @pre stroke.colour is a brand variable; its widths and opacity are not negative.
 * @post Returns its canonical stroke value, or `none` when no side has a width.
 */
export function serializeStroke(stroke: Stroke): string {
  const opacity = Math.min(100, stroke.opacity);
  const paint = opacity === 100 ? stroke.colour : `color-mix(in_srgb,${stroke.colour}_${opacity}%,transparent)`;
  const layers = SIDES.filter((side) => stroke.widths[side] > 0).map((side) => `${OFFSETS[side](stroke.widths[side])}_0px_0px_${paint}`);
  return layers.length === 0 ? 'none' : (canonicalCustom('stroke', layers.join(',')) ?? 'none');
}

/**
 * @pre none.
 * @post Returns the width every side has, or null when the sides differ.
 */
export function uniformWidth(stroke: Stroke): number | null {
  const [first, ...rest] = SIDES.map((side) => stroke.widths[side]);
  return rest.every((width) => width === first) ? (first ?? 0) : null;
}

/**
 * @pre width is not negative.
 * @post Returns stroke with side's width (every side's, for null) set to width.
 */
export function withWidth(stroke: Stroke, side: Side | null, width: number): Stroke {
  const widths = { ...stroke.widths };
  for (const each of side === null ? SIDES : [side]) {
    widths[each] = width;
  }
  return { ...stroke, widths };
}
