/**
 * Pure logic of the import line's CP pages (docs/figma/ASSEMBLY-LINE.md §7): the stations and targets with their
 * labels, the station filter and its URL query, the counts, the sync's notice, the problems by target, why Ok is
 * refused, the verdict's and the history's sentences.
 */
import type { FigmaStatus, LineBoot, LineEvent, LineFile, LineProblem, LineRow, LineSync, LineView, ProblemStatus, ProblemTarget, Station } from './types';

/** The stations in line order, with their labels (`line\Station::LABELS`). */
export const STATIONS: ReadonlyArray<{ readonly key: Station; readonly label: string }> = [
  { key: 'design', label: 'In design' },
  { key: 'ready', label: 'Ready to import' },
  { key: 'check', label: 'To check' },
  { key: 'review', label: 'Review' },
  { key: 'ok', label: 'Ok' },
];

/**
 * Where a problem is fixed, in the report's order, with the labels of `line\Problem::TARGETS` and the place a
 * sentence names.
 */
export const TARGETS: ReadonlyArray<{ readonly key: ProblemTarget; readonly label: string; readonly place: string }> = [
  { key: 'figma', label: 'In Figma', place: 'Figma' },
  { key: 'preset', label: 'In the preset editor', place: 'the preset editor' },
  { key: 'importer', label: 'In the importer', place: 'the importer' },
];

/** The statuses of a problem still to fix. */
export const UNRESOLVED: ReadonlyArray<ProblemStatus> = ['open', 'sent'];

/** The station filter of a file's page: one station, or every item. */
export type StationFilter = Station | 'all';

/** The URL query the station filter is kept in. */
export const STATION_QUERY = 'station';

/**
 * @pre none.
 * @post Returns the label of station.
 */
export function stationLabel(station: Station): string {
  return STATIONS.find((entry) => entry.key === station)?.label ?? station;
}

/**
 * @pre none.
 * @post Returns the label of target.
 */
export function targetLabel(target: ProblemTarget): string {
  return TARGETS.find((entry) => entry.key === target)?.label ?? target;
}

/**
 * @pre none.
 * @post Returns the place target names in a sentence ('Figma', 'the preset editor', 'the importer').
 */
export function targetPlace(target: ProblemTarget): string {
  return TARGETS.find((entry) => entry.key === target)?.place ?? target;
}

/**
 * @pre none.
 * @post Returns the station search's `station` query names, else 'all'.
 */
export function stationFromQuery(search: string): StationFilter {
  const value = new URLSearchParams(search).get(STATION_QUERY);
  return STATIONS.some((entry) => entry.key === value) ? (value as Station) : 'all';
}

/**
 * @pre url is an absolute URL (the page's location).
 * @post Returns url's path, query and hash with its `station` query set to filter, or left out for 'all'; every
 *       other query parameter (Craft's `p` among them) is kept.
 */
export function withStation(url: string, filter: StationFilter): string {
  const parsed = new URL(url);
  if (filter === 'all') {
    parsed.searchParams.delete(STATION_QUERY);
  } else {
    parsed.searchParams.set(STATION_QUERY, filter);
  }
  return `${parsed.pathname}${parsed.search}${parsed.hash}`;
}

/**
 * @pre none.
 * @post Returns whether a row at station passes filter.
 */
export function passesStation(station: Station, filter: StationFilter): boolean {
  return filter === 'all' || station === filter;
}

/**
 * @pre none.
 * @post Returns the sum of counts.
 */
export function totalOf(counts: Readonly<Record<Station, number>>): number {
  return STATIONS.reduce((sum, entry) => sum + (counts[entry.key] ?? 0), 0);
}

/**
 * @pre none.
 * @post Returns the stations of counts that hold an item, in line order, with their counts.
 */
export function heldStations(counts: Readonly<Record<Station, number>>): Array<{ key: Station; label: string; count: number }> {
  return STATIONS.filter((entry) => (counts[entry.key] ?? 0) > 0).map((entry) => ({ ...entry, count: counts[entry.key] ?? 0 }));
}

/**
 * @pre none.
 * @post Returns counts as one line, `7 in design · 1 ready to import`: each station that holds an item, in line
 *       order, its label in lower case but Ok; '' when none does.
 */
export function countsText(counts: Readonly<Record<Station, number>>): string {
  return heldStations(counts)
    .map(({ key, label, count }) => `${count} ${key === 'ok' ? label : label.toLowerCase()}`)
    .join(' · ');
}

/**
 * @pre none.
 * @post Returns how a file is named: its import's name, else `Figma file <key>`.
 */
export function fileLabel(file: Pick<LineFile, 'fileKey' | 'name'>): string {
  return file.name ?? `Figma file ${file.fileKey}`;
}

/**
 * @pre none.
 * @post Returns the board of fileKey in line, or null.
 */
export function findLineFile(line: LineBoot | null | undefined, fileKey: string | null): LineFile | null {
  return fileKey === null ? null : (line?.files.find((file) => file.fileKey === fileKey) ?? null);
}

/**
 * @pre none.
 * @post Returns the board row of imported component handle in file, or null.
 */
export function rowOf(file: LineFile | null, handle: string): LineRow | null {
  return file?.items.find((row) => row.handle === handle) ?? null;
}

/**
 * @pre none.
 * @post Returns line with file in place of the board of its key, appended when line lacks it.
 */
export function withFile(line: LineBoot, file: LineFile): LineBoot {
  const known = line.files.some((entry) => entry.fileKey === file.fileKey);
  return { files: known ? line.files.map((entry) => (entry.fileKey === file.fileKey ? file : entry)) : [...line.files, file] };
}

/**
 * @pre none.
 * @post Returns how Figma marks a set at its last sync: Ready for dev, Completed, Not marked, Not read (unknown),
 *       or Not synced yet (null).
 */
export function figmaStatusText(status: FigmaStatus | null): string {
  switch (status) {
    case 'ready':
      return 'Ready for dev';
    case 'completed':
      return 'Completed';
    case 'none':
      return 'Not marked';
    case 'unknown':
      return 'Not read';
    default:
      return 'Not synced yet';
  }
}

/**
 * @pre result is a sync's answer.
 * @post Returns its notice: what was read and the file's stations now, and one message per warning of a set on the
 *       line (`<name>: <message>`).
 */
export function syncNotice(result: LineSync): { text: string; messages: Array<{ path: string; code: string; message: string }> } {
  const sets = `${result.sync.sets} component set${result.sync.sets === 1 ? '' : 's'}`;
  const counts = countsText(result.file.counts);
  const comments = result.sync.comments;
  const resolved = comments.resolved.map((comment) => comment.problems.length).reduce((sum, n) => sum + n, 0);
  const resolvedText = comments.resolved.length === 0
    ? ''
    : ` ${comments.resolved.length} Figma comment${comments.resolved.length === 1 ? ' was' : 's were'} resolved by the designer: ${resolved} problem${resolved === 1 ? '' : 's'} resolved; import ${comments.resolved.length === 1 ? 'it' : 'them'} again to check the fixes.`;
  const messages = result.sync.warnings.map((warning) => ({ path: warning.nodeId, code: warning.code, message: `${warning.name}: ${warning.message}` }));
  if (comments.error !== null) {
    messages.push({
      path: '',
      code: comments.error.forbidden ? 'comments.forbidden' : 'comments.unread',
      message: comments.error.forbidden
        ? `The Figma comments were not read back, so a comment resolved in Figma resolves none of its problems: ${comments.error.message}`
        : `The Figma comments were not read: ${comments.error.message}`,
    });
  }
  for (const id of comments.gone) {
    messages.push({ path: '', code: 'comments.gone', message: `The Figma comment ${id}, where problems were sent, is no longer in Figma (its author deleted it): open the item's review and use «Send again».` });
  }
  return {
    text: `Checked “${result.sync.fileName}” in Figma: ${sets} read${counts === '' ? '; none is on the line.' : `; on the line, ${counts}.`}${resolvedText}`,
    messages,
  };
}

/**
 * @pre none.
 * @post Returns whether problem is still to fix (open or sent).
 */
export function isUnresolved(problem: Pick<LineProblem, 'status'>): boolean {
  return UNRESOLVED.includes(problem.status);
}

/** The problems of one target: those still to fix, and the closed ones. */
export interface ProblemGroup {
  readonly key: ProblemTarget;
  readonly label: string;
  readonly open: ReadonlyArray<LineProblem>;
  readonly closed: ReadonlyArray<LineProblem>;
}

/**
 * @pre none.
 * @post Returns problems by target in TARGETS order, each target with a problem: those still to fix first by id,
 *       then the closed ones, newest first.
 */
export function problemGroups(problems: ReadonlyArray<LineProblem>): ProblemGroup[] {
  return TARGETS.map(({ key, label }) => {
    const mine = problems.filter((problem) => problem.target === key);
    return {
      key,
      label,
      open: mine.filter(isUnresolved).sort((a, b) => a.id - b.id),
      closed: mine.filter((problem) => !isUnresolved(problem)).sort((a, b) => b.id - a.id),
    };
  }).filter((group) => group.open.length + group.closed.length > 0);
}

/**
 * @pre none.
 * @post Returns why Ok cannot be given on view's item, or null when it can: a set not imported has nothing to
 *       judge, and Ok needs no problem open or sent.
 */
export function okRefusal(view: Pick<LineView, 'ref' | 'counts'>): string | null {
  if (!view.ref.imported) {
    return 'Import it first: there is nothing to approve yet.';
  }
  const open = (view.counts.open ?? 0) + (view.counts.sent ?? 0);
  return open === 0 ? null : `Resolve or dismiss its ${open} problem${open === 1 ? '' : 's'} to fix first.`;
}

/**
 * @pre history is the item's, oldest first.
 * @post Returns the last request for a check (through the CMS connector) when no check ran after it, else null.
 */
export function pendingCheck(history: ReadonlyArray<LineEvent>): LineEvent | null {
  for (let at = history.length - 1; at >= 0; at -= 1) {
    const event = history[at];
    if (event?.type === 'checked') {
      return null;
    }
    if (event?.type === 'check_requested') {
      return event;
    }
  }
  return null;
}

/**
 * @pre locale and timeZone, when given, are valid for Intl (the pages leave them out).
 * @post Returns iso as a readable date and time, or '' when it is null or no date.
 */
export function formatWhen(iso: string | null, locale?: string, timeZone?: string): string {
  const time = iso === null ? Number.NaN : Date.parse(iso);
  if (Number.isNaN(time)) {
    return '';
  }
  return new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short', ...(timeZone !== undefined ? { timeZone } : {}) }).format(time);
}

/**
 * @pre value is a Brand edit's value (BrandEdit.figma or .brand).
 * @post Returns it as the review page shows it: a string as it is, a dash for none, else its JSON ('{"base":-0.01}'),
 *       as figma/check prints it.
 */
export function tokenValue(value: unknown): string {
  if (value === null || value === undefined) {
    return '—';
  }
  return typeof value === 'string' ? value : JSON.stringify(value);
}

/**
 * @pre none.
 * @post Returns who did event: its user's name, followed by the client they acted through when it names one ('Ada
 *       via Claude Code'); with no user, that client alone (Claude Code through the CMS connector, a Figma webhook),
 *       else 'the console' (a command records no user).
 */
export function whoOf(event: Pick<LineEvent, 'userId' | 'userName' | 'data'>): string {
  const via = typeof event.data.via === 'string' && event.data.via !== '' ? event.data.via : null;
  if (event.userId === null) {
    return via ?? 'the console';
  }
  const who = event.userName ?? `user #${event.userId}`;
  return via === null ? who : `${who} via ${via}`;
}

/**
 * @pre view is an item's view.
 * @post Returns the sentence of its verdict: none on this import yet (an earlier import's said so), or the verdict
 *       with who gave it, when, and its note.
 */
export function verdictText(view: Pick<LineView, 'item' | 'ref' | 'history'>, locale?: string, timeZone?: string): string {
  const item = view.item;
  if (!view.ref.imported) {
    return 'Not imported yet: a verdict is given on an import.';
  }
  if (item === null || item.verdict === null) {
    return 'No verdict on this import yet.';
  }
  const label = item.verdict === 'ok' ? 'Ok' : 'Needs changes';
  if (item.verdictHash !== view.ref.buildHash) {
    return `No verdict on this import yet: the last one (${label}) was on an earlier import.`;
  }
  const event = [...view.history].reverse().find((entry) => entry.type === 'verdict');
  const who = event === undefined ? '' : `, by ${whoOf(event)}`;
  const when = formatWhen(item.verdictAt, locale, timeZone);
  return `${label}${who}${when === '' ? '' : ` on ${when}`}${item.note === null ? '.' : `: ${item.note}`}`;
}

/**
 * @pre none.
 * @post Returns the number in a value an event's data holds, or 0.
 */
function count(value: unknown): number {
  return typeof value === 'number' ? value : 0;
}

/**
 * @pre none.
 * @post Returns what event did, as one sentence (who and when are the caller's).
 */
export function eventText(event: LineEvent): string {
  const data = event.data;
  switch (event.type) {
    case 'synced':
      return `Synced from Figma: ${figmaStatusText((data.figmaStatus as FigmaStatus | undefined) ?? 'unknown').toLowerCase()}.`;
    case 'checked':
      return `Checked: ${count(data.added)} added, ${count(data.kept)} found again, ${count(data.reopened)} reopened, ${count(data.resolved)} resolved.`;
    case 'verdict':
      return data.verdict === 'ok' ? 'Ok.' : `Needs changes${typeof data.note === 'string' && data.note !== '' ? `: ${data.note}` : '.'}`;
    case 'problem': {
      const id = `#${count(data.problem)}`;
      if (data.action === 'added') {
        return `Problem ${id} added, to fix in ${targetPlace(data.target as ProblemTarget)}.`;
      }
      if (data.action === 'moved') {
        return `Problem ${id} moved from ${targetPlace(data.from as ProblemTarget)} to ${targetPlace(data.to as ProblemTarget)}.`;
      }
      return `Problem ${id} ${String(data.action)}${typeof data.note === 'string' && data.note !== '' ? `: ${data.note}` : '.'}`;
    }
    case 'sent': {
      const sent = Array.isArray(data.problems) ? data.problems.length : 0;
      return `${sent} problem${sent === 1 ? '' : 's'} sent to ${data.channel === 'figma' ? 'Figma' : String(data.channel)}.`;
    }
    case 'check_requested':
      return `Check requested${typeof data.note === 'string' && data.note !== '' ? `: ${data.note}` : '.'}`;
    case 'comment_resolved': {
      const resolved = Array.isArray(data.problems) ? data.problems.length : 0;
      return `Figma comment resolved by the designer: ${resolved} problem${resolved === 1 ? '' : 's'} resolved. Import it again to check the fixes.`;
    }
    default:
      return String(event.type);
  }
}

/**
 * @pre none.
 * @post Returns rows sorted for a file's page: imported first by handle, then the others by name and node.
 */
export function sortRows(rows: ReadonlyArray<LineRow>): LineRow[] {
  const key = (row: LineRow): string => `${row.imported ? 0 : 1}\u0000${row.handle ?? ''}\u0000${(row.name ?? '').toLowerCase()}\u0000${row.nodeId}`;
  return [...rows].sort((a, b) => (key(a) < key(b) ? -1 : key(a) > key(b) ? 1 : 0));
}
