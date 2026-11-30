/** Pure logic of the PresetField picker (§7.5): the choices, search and grouping. */
import type { PickerChoice, PickerData, PickerOption } from './types';

/** A listbox group: a variant label (or '' for the ungrouped rows) and its rows. */
export interface ChoiceGroup {
  readonly key: string;
  readonly label: string;
  readonly choices: PickerChoice[];
}

/**
 * @pre none.
 * @post Returns true when the option matches query (case-insensitive, trimmed) by name, handle or
 *       variant label; every option matches ''.
 */
export function matchesQuery(option: PickerOption, query: string): boolean {
  const needle = query.trim().toLowerCase();
  return needle === '' || [option.name, option.handle, option.variantLabel].some((text) => text.toLowerCase().includes(needle));
}

/**
 * @pre none.
 * @post Returns the preset an empty value draws (data.fallback's option), or null when the block's preset chooses.
 */
export function fallbackOption(data: PickerData): PickerOption | null {
  return data.fallback === null ? null : (data.options.find((option) => option.uid === data.fallback) ?? null);
}

/**
 * @pre value is the select's current value ('' for none).
 * @post Returns the listbox groups for query: first an ungrouped group with the empty choice, named and pictured
 *       by the preset it draws (only without a query), and the missing value (when value is no preset), then the
 *       matching presets, by variant when data.grouped, in data order. Empty groups are left out.
 */
export function choiceGroups(data: PickerData, value: string, query: string): ChoiceGroup[] {
  const head: PickerChoice[] = [];
  if (query.trim() === '') {
    head.push({ uid: '', label: labelFor(data, ''), option: fallbackOption(data) });
  }
  const known = new Set(data.options.map((option) => option.uid));
  if (value !== '' && !known.has(value)) {
    head.push({ uid: value, label: data.labels.missing.replace('{uid}', value), option: null });
  }
  const groups: ChoiceGroup[] = head.length > 0 ? [{ key: '', label: '', choices: head }] : [];
  for (const option of data.options) {
    if (!matchesQuery(option, query)) {
      continue;
    }
    const key = data.grouped ? option.variant : '*';
    let group = groups.find((item) => item.key === key);
    if (group === undefined) {
      group = { key, label: data.grouped ? option.variantLabel : '', choices: [] };
      groups.push(group);
    }
    group.choices.push({ uid: option.uid, label: option.name, option });
  }
  return groups.filter((group) => group.choices.length > 0);
}

/**
 * @pre none.
 * @post Returns the rows of groups in display order.
 */
export function flatChoices(groups: ReadonlyArray<ChoiceGroup>): PickerChoice[] {
  return groups.flatMap((group) => group.choices);
}

/**
 * @pre none.
 * @post Returns the label shown for value: the preset's name, the missing label, or for an empty value the none label
 *       followed by the name of the preset it draws («Default · Image Left»).
 */
export function labelFor(data: PickerData, value: string): string {
  if (value === '') {
    const fallback = fallbackOption(data);
    return fallback === null ? data.labels.none : `${data.labels.none} · ${fallback.name}`;
  }
  return data.options.find((option) => option.uid === value)?.name ?? data.labels.missing.replace('{uid}', value);
}
