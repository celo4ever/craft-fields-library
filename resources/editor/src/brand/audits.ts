/**
 * The Brand design audits (E103, E106, E107): the colour palette, typography and spacing rules and their
 * messages, over the Brand model. Advisory only: they never block a save.
 */
import { BASE_STOP, SECONDARY_FONT, activeColors, colorHex, lengthOf } from './model';
import { hsl } from './scale';
import type { BrandModel, Finding } from './types';

/** The library's main body text styles, which the 16 px minimum applies to (body-sm is intentionally smaller). */
const BODY_STYLES: ReadonlyArray<string> = ['body-lg', 'body-md'];

/**
 * @pre none.
 * @post Returns the finding of rule: ok with okMessage, else warn with warnMessage.
 */
function finding(rule: string, ok: boolean, okMessage: string, warnMessage: string): Finding {
  return ok ? { rule, status: 'ok', message: okMessage } : { rule, status: 'warn', message: warnMessage };
}

/**
 * @pre model is a Brand model.
 * @post Returns the colour findings: a low-saturation neutral, at most 2 enabled accent groups (excluding neutral), a
 *       declared role (≥ 4 characters) per accent, distinct roles across accents, and, with the gradient on, ends
 *       that are colours the CSS draws and distinct.
 */
export function auditColors(model: BrandModel): Finding[] {
  const chrome = model.colorGroups
    .filter((group) => group.enabled && group.slug !== 'neutral')
    .map((group) => ({ key: group.slug, role: group.role }));
  const findings: Finding[] = [];

  const bg = hsl(colorHex(model, `neutral-${BASE_STOP}`));
  const midTone = bg.s > 25 && bg.l > 20 && bg.l < 80;
  findings.push(
    finding(
      'neutral-low-saturation',
      !midTone,
      'The neutral field has low saturation.',
      `The neutral background has high saturation (${Math.round(bg.s)}%). Layer 1 calls for a near-white, cream, or near-black field, not a mid-tone color.`,
    ),
  );
  findings.push(finding('chrome-accent-max-2', chrome.length <= 2, `You have ${chrome.length} chrome accent(s).`, `You have ${chrome.length} chrome accents. The recommended maximum is 2.`));
  const missing = chrome.filter((a) => a.role.trim().length < 4).length;
  findings.push(
    finding(
      'chrome-role-required',
      missing === 0,
      'All chrome accents have a declared role.',
      `${missing} chrome accent(s) without a declared role. Every color needs to justify why it exists.`,
    ),
  );
  if (chrome.length >= 2) {
    const roles = chrome.map((a) => a.role.trim().toLowerCase()).filter((r) => r !== '');
    findings.push(
      finding(
        'chrome-roles-distinct',
        roles.length === new Set(roles).size,
        'The chrome accents have different roles.',
        'Both chrome accents declare the same role — give them different roles or remove one.',
      ),
    );
  }
  if (model.gradient.enabled) {
    const drawn = activeColors(model);
    const { from, to } = model.gradient;
    findings.push(
      finding(
        'gradient-uses-existing-colors',
        from !== null && to !== null && drawn[from] !== undefined && drawn[to] !== undefined,
        'The gradient only uses colors that already exist in the system.',
        'The gradient must reference colors that currently exist in your system and are on.',
      ),
    );
    findings.push(finding('gradient-stops-distinct', from !== null && from !== to, 'The gradient has distinct stops.', 'The gradient has the same color at both ends.'));
  }
  return findings;
}

/**
 * @pre model is a Brand model.
 * @post Returns the typography findings: body styles at least 16 px at base, at most 3 distinct weights, and, with a
 *       secondary font, a style that uses it.
 */
export function auditTypography(model: BrandModel): Finding[] {
  const findings: Finding[] = [];
  for (const style of model.textStyles.filter((s) => BODY_STYLES.includes(s.slug))) {
    const size = Number(style.sizes.base) || 0;
    findings.push(
      finding(
        'body-min-size',
        size >= 16,
        `“${style.name}”: ${size}px meets the 16px minimum.`,
        `“${style.name}” is ${size}px — below the 16px minimum. Body text should never be compressed to make room for something else.`,
      ),
    );
  }
  const weights = new Set(model.textStyles.map((s) => s.weight)).size;
  findings.push(
    finding('closed-weight-system', weights <= 3, `Closed weight system: ${weights} distinct weight(s).`, `You’re using ${weights} distinct weights. A closed system recommends 2-3 at most.`),
  );
  if (model.fonts.some((f) => f.slug === SECONDARY_FONT)) {
    findings.push(
      finding(
        'secondary-font-used',
        model.textStyles.some((s) => s.font === SECONDARY_FONT),
        'The secondary font is in use.',
        'You turned on a secondary font but no text style uses it yet.',
      ),
    );
  }
  return findings;
}

/**
 * @pre none.
 * @post Returns the leading number of value, or null when it has none.
 */
export function magnitude(value: string): number | null {
  const m = value.trim().match(/^-?(?:\d+(?:\.\d+)?|\.\d+)/);
  return m === null ? null : parseFloat(m[0]);
}

/**
 * @pre none.
 * @post Returns true for a CSS length the spacing audit accepts: 0, or a number with px, rem, em or %.
 */
export function isCssLength(value: string): boolean {
  const v = value.trim();
  return v === '0' || /^(?:\d+(?:\.\d+)?|\.\d+)(?:px|rem|em|%)$/.test(v);
}

/**
 * @pre none.
 * @post Normalizes a valid CSS length into a comparable scale (px for px/rem/em at 16px root, percent for %), or
 *       null when invalid.
 */
function comparableLength(value: string): { readonly kind: 'px' | 'percent'; readonly value: number } | null {
  const v = value.trim();
  if (!isCssLength(v)) {
    return null;
  }
  if (v === '0') {
    return { kind: 'px', value: 0 };
  }
  const m = v.match(/^(\d+(?:\.\d+)?|\.\d+)(px|rem|em|%)$/);
  if (m === null) {
    return null;
  }
  const num = parseFloat(m[1] ?? '0');
  const unit = m[2];
  if (unit === '%') {
    return { kind: 'percent', value: num };
  }
  return { kind: 'px', value: unit === 'rem' || unit === 'em' ? num * 16 : num };
}

/**
 * @pre model is a Brand model.
 * @post Returns the spacing findings: a strictly increasing xs…2xl scale (normalizing rem/em against px), a valid base
 *       unit, valid radii.
 */
export function auditSpacing(model: BrandModel): Finding[] {
  const scale = (Object.keys(SPACING_RATIOS) as Array<keyof typeof SPACING_RATIOS>).map((slug) => comparableLength(lengthOf(model, 'spacing', slug)));
  let increasing = true;
  for (let i = 1; i < scale.length; i++) {
    const prev = scale[i - 1];
    const cur = scale[i];
    if (prev === null || prev === undefined || cur === null || cur === undefined) {
      increasing = false;
      break;
    }
    if (prev.value === 0) {
      if (cur.value <= 0) {
        increasing = false;
        break;
      }
      continue;
    }
    if (prev.kind !== cur.kind || cur.value <= prev.value) {
      increasing = false;
      break;
    }
  }
  const invalidRadii = model.radius.filter((entry) => !isCssLength(entry.value)).length;
  return [
    finding(
      'scale-increasing',
      increasing,
      'The spacing scale increases strictly from xs to 2xl.',
      'The spacing scale must increase strictly from xs to 2xl — each step should be larger than the previous one.',
    ),
    finding('base-valid-length', isCssLength(lengthOf(model, 'spacing', 'base')), 'The base unit is a valid CSS length.', 'The base unit isn’t a valid CSS length (e.g. "4px").'),
    finding('radius-valid-length', invalidRadii === 0, 'All radius values are valid CSS lengths.', `${invalidRadii} radius value(s) aren’t a valid CSS length.`),
  ];
}

/** The multipliers Recalculate applies to the base unit (E107). */
export const SPACING_RATIOS = { xs: 1, sm: 2, md: 4, lg: 8, xl: 16, '2xl': 32 } as const;

/**
 * @pre none.
 * @post Returns xs…2xl recalculated from base: its number (4 when unreadable) times SPACING_RATIOS, rounded
 *       to 2 decimals, with base's unit (px when it has none); the Recalculate button applies it.
 */
export function recalculateSpacing(base: string): Record<keyof typeof SPACING_RATIOS, string> {
  const m = base.trim().match(/^(-?[\d.]+)(\D*)$/);
  const n = m !== null ? parseFloat(m[1] ?? '') || 4 : 4;
  const unit = m !== null && m[2] !== undefined && m[2] !== '' ? m[2] : 'px';
  const out = {} as Record<keyof typeof SPACING_RATIOS, string>;
  for (const [key, ratio] of Object.entries(SPACING_RATIOS) as Array<[keyof typeof SPACING_RATIOS, number]>) {
    out[key] = `${Math.round(n * ratio * 100) / 100}${unit}`;
  }
  return out;
}
