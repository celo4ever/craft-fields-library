/**
 * How the Brand page's «Figma» tab names the rows of a Figma load and shows their values (docs/specs/BRAND-TOKENS.md
 * §5): labels for a row's kind, status and choices, its token's name, a value read as a person reads it.
 */
import { BREAKPOINTS } from './css';
import type { FigmaChoice, FigmaRow, FigmaStatus } from './types';

/** The kinds of token a load compares, in the order the tab lists them (PHP FoundationsMerge::KINDS). */
export const KINDS: ReadonlyArray<{ readonly kind: FigmaRow['kind']; readonly label: string }> = [
  { kind: 'font', label: 'Fonts' },
  { kind: 'color', label: 'Colours' },
  { kind: 'textStyle', label: 'Text styles' },
  { kind: 'spacing', label: 'Spacing' },
  { kind: 'radius', label: 'Radius' },
  { kind: 'layout', label: 'Layout' },
  { kind: 'mark', label: 'Text marks' },
];

/** What each status says. */
export const STATUS_LABELS: Readonly<Record<FigmaStatus, string>> = {
  new: 'New in Figma',
  figma: 'Changed in Figma',
  brand: 'Changed in the Brand',
  both: 'Changed in both',
  removed: 'Removed in Figma',
};

/** What each choice says. */
export const CHOICE_LABELS: Readonly<Record<FigmaChoice, string>> = {
  take: 'Take Figma',
  keep: 'Keep Brand',
  remove: 'Remove',
};

/** The fields of a text style a row may name. */
const FIELD_LABELS: Readonly<Record<string, string>> = {
  font: 'font',
  weight: 'weight',
  italic: 'italic',
  case: 'case',
  lineHeightUnit: 'line height unit',
  sizes: 'size',
  lineHeights: 'line height',
  letterSpacings: 'letter spacing',
};

/**
 * @pre row is a row of a Figma view.
 * @post Returns the token it names: its slug, with a text style's field after a middle dot; the layout's content width
 *       by name.
 */
export function rowLabel(row: FigmaRow): string {
  if (row.kind === 'layout') {
    return 'Content width';
  }
  return row.field === null ? row.slug : `${row.slug} · ${FIELD_LABELS[row.field] ?? row.field}`;
}

/**
 * @pre none.
 * @post Returns whether value is a colour the tab shows with a swatch: a #rrggbb hex.
 */
export function isHex(value: unknown): value is string {
  return typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value);
}

/**
 * @pre field is the row's field, or null.
 * @post Returns value as a person reads it: «—» for none; a value per breakpoint as «base 16 · md 18»; italic as
 *       «Italic» or «Upright»; a token with a name (a mark, a whole text style) by its name; anything else as text.
 */
export function formatValue(value: unknown, field: string | null = null): string {
  if (value === null || value === undefined || value === '') {
    return '—';
  }
  if (typeof value === 'boolean') {
    return field === 'italic' ? (value ? 'Italic' : 'Upright') : value ? 'Yes' : 'No';
  }
  if (typeof value === 'string' || typeof value === 'number') {
    return String(value);
  }
  if (typeof value === 'object') {
    const record = value as Record<string, unknown>;
    const steps = BREAKPOINTS.filter((bp) => typeof record[bp] === 'number' || typeof record[bp] === 'string');
    if (steps.length > 0 && Object.keys(record).every((key) => (BREAKPOINTS as ReadonlyArray<string>).includes(key))) {
      return steps.map((bp) => `${bp} ${String(record[bp])}`).join(' · ');
    }
    if (typeof record['name'] === 'string' && record['name'] !== '') {
      return record['name'];
    }
  }
  return JSON.stringify(value);
}

/**
 * @pre fileKey is a Figma file key.
 * @post Returns the file's URL in Figma.
 */
export function figmaFileUrl(fileKey: string): string {
  return `https://www.figma.com/design/${encodeURIComponent(fileKey)}`;
}

/**
 * @pre iso is an ISO 8601 time, or null.
 * @post Returns it as a short local date and time, or null for none or a time that does not read.
 */
export function timeLabel(iso: string | null): string | null {
  if (iso === null || iso === '') {
    return null;
  }
  const time = new Date(iso);
  return Number.isNaN(time.getTime()) ? null : time.toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' });
}
