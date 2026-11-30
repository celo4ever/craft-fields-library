/**
 * The pure part of SelectMenu: its rows in the order the popup lists them, the search filter, the keyboard's moves
 * and the popup's place. The order is the empty choice, the options without a heading, then each heading's options,
 * in the order they first come, so the keys move through the rows as they are drawn. A heading whose options are all
 * strips draws them as one run of swatch cells, still one row each in that order.
 */

/** One choice of a SelectMenu. */
export interface SelectMenuOption {
  readonly value: string;
  readonly label: string;
  /** A muted second column: a size, a weight and line height, a breakpoint's value. */
  readonly detail?: string | null;
  /** The heading the option is listed under, or none. */
  readonly group?: string | null;
  readonly disabled?: boolean;
  /** A CSS colour the row and the trigger show as a chip before the label: a colour list's swatch. */
  readonly swatch?: string | null;
  /** A cell of its heading's strip (a colour scale's stop), drawn as a swatch alone while nothing is searched. */
  readonly strip?: boolean;
}

/** One row of the popup: an option, or the empty choice (value null), with its place in the list. */
export interface MenuRow {
  readonly index: number;
  readonly value: string | null;
  readonly label: string;
  readonly detail: string | null;
  readonly group: string | null;
  readonly disabled: boolean;
  readonly swatch: string | null;
}

/** A run of rows under one heading (null: the rows without one); a strip draws its rows as swatch cells. */
export interface MenuSection {
  readonly label: string | null;
  readonly rows: ReadonlyArray<MenuRow>;
  readonly strip: boolean;
}

/** What the popup lists. */
export interface Menu {
  readonly rows: ReadonlyArray<MenuRow>;
  readonly sections: ReadonlyArray<MenuSection>;
}

/** The popup's place, in viewport px. */
export interface MenuPlacement {
  readonly top: number;
  readonly left: number;
  readonly width: number;
  readonly maxHeight: number;
  readonly above: boolean;
}

const MIN_WIDTH = 220;
const MAX_HEIGHT = 320;
const GAP = 4;
const MARGIN = 8;

/**
 * @pre query is what the search box holds ('' for none).
 * @post Returns the rows and their sections: the empty choice first (when emptyLabel is not null and nothing is
 *       searched), then the options without a heading, then each heading's; a search keeps the options whose label,
 *       detail or heading holds it, case-insensitively. Each row's index is its place in rows. A heading's section is a
 *       strip when every option in it is one and nothing is searched.
 */
export function menuRows(options: ReadonlyArray<SelectMenuOption>, emptyLabel: string | null, query: string): Menu {
  const needle = query.trim().toLowerCase();
  const kept = needle === '' ? options : options.filter((option) => [option.label, option.detail ?? '', option.group ?? ''].some((text) => text.toLowerCase().includes(needle)));
  const order: Array<{ label: string | null; options: SelectMenuOption[] }> = [{ label: null, options: [] }];
  for (const option of kept) {
    const heading = option.group ?? null;
    let section = order.find((entry) => entry.label === heading);
    if (section === undefined) {
      section = { label: heading, options: [] };
      order.push(section);
    }
    section.options.push(option);
  }
  const rows: MenuRow[] = [];
  const sections: MenuSection[] = [];
  for (const entry of order) {
    const sectionRows: MenuRow[] = [];
    if (entry.label === null && emptyLabel !== null && needle === '') {
      sectionRows.push({ index: rows.length, value: null, label: emptyLabel, detail: null, group: null, disabled: false, swatch: null });
      rows.push(sectionRows[0]!);
    }
    for (const option of entry.options) {
      const row = { index: rows.length, value: option.value, label: option.label, detail: option.detail ?? null, group: option.group ?? null, disabled: option.disabled === true, swatch: option.swatch ?? null };
      sectionRows.push(row);
      rows.push(row);
    }
    if (sectionRows.length > 0) {
      sections.push({ label: entry.label, rows: sectionRows, strip: entry.label !== null && needle === '' && entry.options.every((option) => option.strip === true) });
    }
  }
  return { rows, sections };
}

/**
 * @pre from is an index of rows; delta is ±1, ±a page or ±Infinity.
 * @post Returns the enabled row delta rows away, passing over disabled ones in delta's direction and stopping at
 *       the last enabled row before an end; from when there is none.
 */
export function step(rows: ReadonlyArray<MenuRow>, from: number, delta: number): number {
  if (rows.length === 0 || delta === 0) {
    return from;
  }
  const dir = Math.sign(delta);
  const target = Math.min(rows.length - 1, Math.max(0, from + delta));
  for (let i = target; i >= 0 && i < rows.length; i += dir) {
    if (!rows[i]!.disabled) {
      return i;
    }
  }
  for (let i = target; i !== from; i -= dir) {
    if (!rows[i]!.disabled) {
      return i;
    }
  }
  return from;
}

/**
 * @pre from is an index of rows, or -1 to search from the first.
 * @post Returns the first enabled row after from, wrapping, whose label starts with text (case-insensitive); null
 *       when none does.
 */
export function typeahead(rows: ReadonlyArray<MenuRow>, from: number, text: string): number | null {
  const needle = text.toLowerCase();
  for (let n = 1; n <= rows.length; n++) {
    const row = rows[(from + n + rows.length) % rows.length]!;
    if (!row.disabled && row.label.toLowerCase().startsWith(needle)) {
      return row.index;
    }
  }
  return null;
}

/**
 * @pre trigger is the trigger's box and wanted the height the list needs, in viewport px; keepAbove, when given, is
 *       the side the open popup already takes; limit is the tallest the popup may be (MAX_HEIGHT by default).
 * @post Returns the popup's place: as wide as the trigger and at least MIN_WIDTH, inside the viewport by MARGIN; on
 *       keepAbove's side when given (a search that shrinks the list leaves it where it opened), else below the trigger
 *       when the list fits there or there is more room below, else above; its height at most limit and the room on its
 *       side.
 */
export function placement(
  trigger: { readonly top: number; readonly bottom: number; readonly left: number; readonly width: number },
  viewport: { readonly width: number; readonly height: number },
  wanted: number,
  keepAbove?: boolean,
  limit: number = MAX_HEIGHT,
): MenuPlacement {
  const width = Math.min(Math.max(trigger.width, MIN_WIDTH), viewport.width - 2 * MARGIN);
  const left = Math.min(Math.max(trigger.left, MARGIN), viewport.width - MARGIN - width);
  const below = viewport.height - trigger.bottom - GAP - MARGIN;
  const above = trigger.top - GAP - MARGIN;
  if (keepAbove === false || (keepAbove === undefined && (wanted <= below || below >= above))) {
    return { top: trigger.bottom + GAP, left, width, maxHeight: Math.min(limit, Math.max(0, below)), above: false };
  }
  const maxHeight = Math.min(limit, above);
  return { top: trigger.top - GAP - Math.min(wanted, maxHeight), left, width, maxHeight, above: true };
}
