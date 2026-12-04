/**
 * The settings panel's search (roadmap #245): what a query keeps of the panel model buildPanel() computed. Each row
 * is read as its section's label, its run's heading, its label and its group's key in words (`bgColor` reads «bg
 * color»), so a query finds a property by the name the panel shows, the section it sits in or the name a developer
 * knows; a box-model row reads as its domain and each of its groups. Pure: it reads the model and the registry's
 * labels, and never the stores.
 */
import { groupLabel } from '../widgets/labels';
import type { Display, EditorRegistry } from '../types/registry';
import type { RowModel, SectionModel } from './model';

/** What a query keeps of the panel's sections. */
export interface PanelSearch {
  /** The sections holding a match, each with only its matches, in panel order. */
  readonly sections: ReadonlyArray<SectionModel>;
  /** The rows, toggles, options and background slots kept. */
  readonly count: number;
}

type Labels = { readonly registry: Pick<EditorRegistry, 'groups'>; readonly display: Pick<Display, 'groups'> };

/**
 * @pre none.
 * @post Returns text in search form: a camelCase key split into words, accents dropped, lower case, «colour» read as
 *       «color», and every run of other characters a single space, trimmed.
 */
export function searchForm(text: string): string {
  return text
    .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/colour/g, 'color')
    .replace(/[^a-z0-9]+/g, ' ')
    .trim();
}

/**
 * @pre none.
 * @post Returns the query's words in search form, [] for a query with none.
 */
export function searchTerms(query: string): string[] {
  const form = searchForm(query);
  return form === '' ? [] : form.split(' ');
}

/**
 * @pre terms are searchTerms() of a query.
 * @post Returns whether every term occurs in the search form of parts joined.
 */
export function matchesTerms(terms: ReadonlyArray<string>, ...parts: ReadonlyArray<string>): boolean {
  const text = searchForm(parts.join(' '));
  return terms.every((term) => text.includes(term));
}

/**
 * @pre row is a row of a section of the model; labels are the editor's registry and display.
 * @post Returns the words a row is found by: a group row's label and key; a box-model row's domain and each group's
 *       label and key.
 */
function rowWords(row: RowModel, labels: Labels): string[] {
  if (row.kind === 'group') {
    return [row.label, row.group];
  }
  return [row.domain, ...row.groups.flatMap((group) => [groupLabel(group, labels.registry, labels.display), group])];
}

/**
 * @pre sections are buildPanel()'s; labels are the editor's registry and display.
 * @post Returns, for a query with words, the sections holding a row, toggle, option or background slot whose
 *       section label, run heading and words (rowWords; a toggle's or option's label and name; «background image» and
 *       the slot) hold every word, each section with only those, and their count; for a query with none, every
 *       section whole and its count.
 */
export function searchPanel(sections: ReadonlyArray<SectionModel>, query: string, labels: Labels): PanelSearch {
  const terms = searchTerms(query);
  const kept: SectionModel[] = [];
  let count = 0;
  for (const section of sections) {
    const match = (...parts: ReadonlyArray<string>): boolean => terms.length === 0 || matchesTerms(terms, section.label, ...parts);
    const rows = section.rows.filter((row) => match(row.heading ?? '', ...rowWords(row, labels)));
    const toggles = section.toggles.filter((toggle) => match(toggle.label, toggle.name));
    const options = section.options.filter((option) => match(option.label, option.name));
    const bg = section.bg.filter((slot) => match('background image', slot));
    const found = rows.length + toggles.length + options.length + bg.length;
    if (found > 0) {
      kept.push({ ...section, rows, toggles, options, bg });
      count += found;
    }
  }
  return { sections: kept, count };
}

/**
 * @pre groups are the appearance groups the node's style preset replaces (PanelModel.replacedByStyle).
 * @post Returns the labels of those whose label and key hold every word of query, in their order; [] for a query
 *       with none.
 */
export function replacedMatches(groups: ReadonlyArray<string>, query: string, labels: Labels): string[] {
  const terms = searchTerms(query);
  if (terms.length === 0) {
    return [];
  }
  return groups.map((group) => ({ group, label: groupLabel(group, labels.registry, labels.display) })).filter(({ group, label }) => matchesTerms(terms, label, group)).map(({ label }) => label);
}
