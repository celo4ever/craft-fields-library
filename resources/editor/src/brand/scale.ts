/**
 * The brand colour scale, the TS twin of PHP `brand\ColorScale` (docs/specs/P4-BRAND.md §4): ten stops, each a
 * tint, the base or a shade by its factor. Both are tested against `tests/Brand/fixtures/scale.json`.
 */

/** The stops in order: [stop, mode, factor]. */
export const STOPS: ReadonlyArray<readonly [string, 'tint' | 'base' | 'shade', number]> = [
  ['50', 'tint', 0.95],
  ['100', 'tint', 0.88],
  ['200', 'tint', 0.75],
  ['300', 'tint', 0.55],
  ['400', 'tint', 0.35],
  ['500', 'base', 0],
  ['600', 'shade', 0.15],
  ['700', 'shade', 0.275],
  ['800', 'shade', 0.4],
  ['900', 'shade', 0.55],
];

/** The stop names in order. */
export const STOP_NAMES: ReadonlyArray<string> = STOPS.map(([stop]) => stop);

/**
 * @pre none.
 * @post Returns '#rrggbb' (lowercase) for a 6-digit hex colour with or without '#', else null.
 */
export function normalizeHex(value: unknown): string | null {
  if (typeof value !== 'string') {
    return null;
  }
  const hex = value.trim().replace(/^#+/, '').toLowerCase();
  return /^[0-9a-f]{6}$/.test(hex) ? `#${hex}` : null;
}

/**
 * @pre none.
 * @post Returns stop → '#rrggbb' for every STOPS entry (in stop order) when hex is a 6-digit hex colour, else {}.
 */
export function colorScale(hex: string): Record<string, string> {
  const base = normalizeHex(hex);
  if (base === null) {
    return {};
  }
  const r = parseInt(base.slice(1, 3), 16);
  const g = parseInt(base.slice(3, 5), 16);
  const b = parseInt(base.slice(5, 7), 16);
  const toHex = (rr: number, gg: number, bb: number): string =>
    `#${[rr, gg, bb].map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')}`;
  const scale: Record<string, string> = {};
  for (const [stop, mode, f] of STOPS) {
    scale[stop] =
      mode === 'tint'
        ? toHex(r + (255 - r) * f, g + (255 - g) * f, b + (255 - b) * f)
        : mode === 'shade'
          ? toHex(r * (1 - f), g * (1 - f), b * (1 - f))
          : base;
  }
  return scale;
}

/**
 * @pre none.
 * @post Returns the lightness (0–100) of hex, the HSL L the audits and the ink colour use; 0 when hex is not
 *       a 6-digit hex colour.
 */
export function lightness(hex: string): number {
  return hsl(hex).l;
}

/**
 * @pre none.
 * @post Returns {h: 0–360, s: 0–100, l: 0–100} of hex, or zeros when hex is not a 6-digit hex colour.
 */
export function hsl(hex: string): { h: number; s: number; l: number } {
  const base = normalizeHex(hex);
  if (base === null) {
    return { h: 0, s: 0, l: 0 };
  }
  const r = parseInt(base.slice(1, 3), 16) / 255;
  const g = parseInt(base.slice(3, 5), 16) / 255;
  const b = parseInt(base.slice(5, 7), 16) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const l = (max + min) / 2;
  if (max === min) {
    return { h: 0, s: 0, l: l * 100 };
  }
  const d = max - min;
  const s = l > 0.5 ? d / (2 - max - min) : d / (max + min);
  let h: number;
  if (max === r) {
    h = (g - b) / d + (g < b ? 6 : 0);
  } else if (max === g) {
    h = (b - r) / d + 2;
  } else {
    h = (r - g) / d + 4;
  }
  return { h: (h / 6) * 360, s: s * 100, l: l * 100 };
}

/**
 * @pre none.
 * @post Returns a readable ink for text on the background bg: '#111111' when it is light, '#ffffff' when dark.
 */
export function inkOn(bg: string): string {
  return lightness(bg) > 55 ? '#111111' : '#ffffff';
}
