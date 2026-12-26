/**
 * @pre el is rendered, its border radii in px, its own transform a scale and a translation at most, its ancestors
 *      unscaled, its scale not 0. Self-contained, so a Locator's evaluate() runs it in the element's page or frame.
 * @post Returns el's corners as the screen draws them, [horizontal, vertical] px each, top-left, top-right,
 *       bottom-right and bottom-left: the computed radii, all shrunk by the one factor CSS applies where two curves
 *       on a side would overlap (CSS Backgrounds 3, Overlapping Curves) against its border box, then scaled by its
 *       transform.
 */
export function corners(el: Element): [number, number][] {
  const style = getComputedStyle(el);
  const radii = ['top-left', 'top-right', 'bottom-right', 'bottom-left'].map((corner): [number, number] => {
    const [h, v = h] = style.getPropertyValue(`border-${corner}-radius`).trim().split(/\s+/).map(Number.parseFloat);
    return [h, v];
  });
  const matrix = new DOMMatrixReadOnly(style.transform);
  const [sx, sy] = [Math.hypot(matrix.a, matrix.b), Math.hypot(matrix.c, matrix.d)];
  const box = el.getBoundingClientRect();
  const [width, height] = [box.width / sx, box.height / sy];
  const fit = (length: number, sum: number): number => (sum > 0 ? length / sum : Infinity);
  const [tl, tr, br, bl] = radii;
  const f = Math.min(1, fit(width, tl[0] + tr[0]), fit(width, bl[0] + br[0]), fit(height, tl[1] + bl[1]), fit(height, tr[1] + br[1]));
  return radii.map(([h, v]): [number, number] => [h * f * sx, v * f * sy]);
}
