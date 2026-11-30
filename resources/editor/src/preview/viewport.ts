/**
 * Viewport and zoom maths of the preview canvas (P4-CONTRACTS §4.5, §0.2.14; EI E64–E67, Q15, Q17).
 * Pure functions: the pane reads the view store and the canvas size and asks these for the numbers.
 */
import { ZOOM_MAX, ZOOM_MIN, type ZoomLevel } from '../store/view';

/** Space kept around the frame inside the canvas, in px. */
export const CANVAS_PADDING = 24;

/** The zoom steps the toolbar offers and the zoom buttons walk through, in percent. */
export const ZOOM_STEPS: ReadonlyArray<number> = Object.freeze([25, 33, 50, 67, 75, 80, 90, 100, 110, 125, 150, 175, 200]);

/** Percent of zoom per 100 px of Ctrl+wheel or pinch delta (E65). */
export const WHEEL_PERCENT_PER_100PX = 10;

/** The largest zoom change one wheel event can make, in percent. */
export const WHEEL_MAX_STEP = 25;

/**
 * @pre none.
 * @post Returns the scale that fits a frame previewWidth px wide into availableWidth px: at most 1 (fit
 *       never enlarges) and at least ZOOM_MIN %; 1 when either width is not positive.
 */
export function fitScale(previewWidth: number, availableWidth: number): number {
  if (!(previewWidth > 0) || !(availableWidth > 0)) {
    return 1;
  }
  return Math.min(1, Math.max(ZOOM_MIN / 100, availableWidth / previewWidth));
}

/**
 * @pre fit is a scale from fitScale().
 * @post Returns the scale zoom stands for: fit for 'fit', else the percentage clamped to the zoom bounds,
 *       as a factor.
 */
export function scaleOf(zoom: ZoomLevel, fit: number): number {
  if (zoom === 'fit') {
    return fit;
  }
  return Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, zoom)) / 100;
}

/**
 * @pre none.
 * @post Returns scale as a whole percentage.
 */
export function percentOf(scale: number): number {
  return Math.round(scale * 100);
}

/**
 * @pre current is a zoom percentage.
 * @post Returns the next ZOOM_STEPS value above current (direction 1) or below it (direction -1), or the
 *       bound when there is none.
 */
export function steppedZoom(current: number, direction: 1 | -1): number {
  if (direction === 1) {
    return ZOOM_STEPS.find((step) => step > current) ?? ZOOM_MAX;
  }
  return [...ZOOM_STEPS].reverse().find((step) => step < current) ?? ZOOM_MIN;
}

/**
 * @pre deltaMode is a WheelEvent delta mode (0 pixels, 1 lines, 2 pages).
 * @post Returns the zoom change in percent for a Ctrl+wheel or pinch event: positive deltaY zooms out;
 *       WHEEL_PERCENT_PER_100PX per 100 px, lines counted as 16 px and pages as pageHeight, capped at
 *       ±WHEEL_MAX_STEP. Fractions are kept, so small pinch deltas add up.
 */
export function wheelZoomDelta(deltaY: number, deltaMode = 0, pageHeight = 800): number {
  const px = deltaMode === 1 ? deltaY * 16 : deltaMode === 2 ? deltaY * pageHeight : deltaY;
  const percent = (-px / 100) * WHEEL_PERCENT_PER_100PX;
  return Math.max(-WHEEL_MAX_STEP, Math.min(WHEEL_MAX_STEP, percent));
}

/**
 * @pre visibleHeight is the canvas height available to the frame (px); scale > 0.
 * @post Returns the frame's height in its own px (E67): the content height, but at least the visible
 *       canvas height at this scale, so a short component still fills the canvas like a device screen.
 */
export function frameHeight(contentHeight: number, visibleHeight: number, scale: number): number {
  const minimum = scale > 0 && visibleHeight > 0 ? Math.floor(visibleHeight / scale) : 0;
  return Math.max(Math.ceil(Math.max(0, contentHeight)), minimum, 1);
}

/**
 * @pre scale > 0.
 * @post Returns the on-screen size (px) of a frame width × height scaled by scale.
 */
export function stageSize(width: number, height: number, scale: number): { readonly width: number; readonly height: number } {
  return { width: Math.round(width * scale), height: Math.round(height * scale) };
}

/**
 * Accumulates fractional wheel and pinch zoom deltas so that a run of small events still zooms.
 *
 * @pre none.
 * @post Returns add(delta), which adds delta and returns the whole percentage ready to apply (0 when the
 *       sum is still below one percent), keeping the remainder.
 */
export function zoomAccumulator(): (delta: number) => number {
  let pending = 0;
  return (delta: number): number => {
    pending += delta;
    const whole = Math.trunc(pending);
    pending -= whole;
    return whole;
  };
}
