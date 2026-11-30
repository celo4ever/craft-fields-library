/**
 * The preview camera (P7): where the stage sits in the canvas, as in Figma. The canvas is a free surface:
 * the stage moves with a pan offset instead of a scroll position, so it can be dragged anywhere, and a
 * zoom keeps the point under the cursor (or the canvas centre) where it is. Pure functions: the pane holds
 * the offset and the sizes and asks these for the numbers.
 */

/** A point or offset in canvas px. */
export interface Point {
  readonly x: number;
  readonly y: number;
}

/** A size in px. */
export interface Size {
  readonly width: number;
  readonly height: number;
}

/** How much of the stage, in px, always stays inside the canvas on each axis, so it is never lost. */
export const MIN_VISIBLE = 80;

/** Canvas px one line of a line-mode wheel event moves. */
const LINE_PX = 16;

/**
 * @pre stage and canvas are on-screen sizes in px; padding >= 0.
 * @post Returns the offset of the home view: the stage centred horizontally (at padding from the left when
 *       it is wider than the canvas) and padding from the top.
 */
export function homePan(stage: Size, canvas: Size, padding: number): Point {
  const free = canvas.width - stage.width;
  return { x: free > 2 * padding ? Math.round(free / 2) : padding, y: padding };
}

/**
 * @pre stage and canvas are on-screen sizes in px.
 * @post Returns pan moved the least so that at least MIN_VISIBLE px of the stage (or all of it, when it is
 *       smaller) stays inside the canvas on each axis.
 */
export function clampPan(pan: Point, stage: Size, canvas: Size): Point {
  const axis = (value: number, length: number, room: number): number => {
    const keep = Math.min(MIN_VISIBLE, length);
    return Math.min(room - keep, Math.max(keep - length, value));
  };
  return { x: Math.round(axis(pan.x, stage.width, canvas.width)), y: Math.round(axis(pan.y, stage.height, canvas.height)) };
}

/**
 * @pre from > 0 and to > 0 are the old and new scales; anchor is a canvas point.
 * @post Returns the offset that keeps the stage point under anchor under it after the scale changes from
 *       from to to.
 */
export function zoomPan(pan: Point, anchor: Point, from: number, to: number): Point {
  const ratio = to / from;
  return { x: Math.round(anchor.x - (anchor.x - pan.x) * ratio), y: Math.round(anchor.y - (anchor.y - pan.y) * ratio) };
}

/**
 * @pre deltaMode is a WheelEvent delta mode (0 pixels, 1 lines, 2 pages); page is the canvas size.
 * @post Returns how far a plain wheel or two-finger trackpad scroll moves the stage: against the deltas (the
 *       content follows the fingers), lines counted as LINE_PX and pages as the canvas size; with shift, a
 *       vertical-only wheel moves horizontally, as Figma does.
 */
export function wheelPan(deltaX: number, deltaY: number, deltaMode: number, shift: boolean, page: Size): Point {
  const unitX = deltaMode === 1 ? LINE_PX : deltaMode === 2 ? page.width : 1;
  const unitY = deltaMode === 1 ? LINE_PX : deltaMode === 2 ? page.height : 1;
  if (shift && deltaX === 0) {
    return { x: -deltaY * unitX, y: 0 };
  }
  return { x: -deltaX * unitX, y: -deltaY * unitY };
}
