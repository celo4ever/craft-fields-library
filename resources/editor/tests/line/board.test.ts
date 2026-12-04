import { describe, expect, it } from 'vitest';
import {
  STATIONS,
  TARGETS,
  countsText,
  eventText,
  fileLabel,
  findLineFile,
  heldStations,
  okRefusal,
  passesStation,
  pendingCheck,
  problemGroups,
  rowOf,
  sortRows,
  stationFromQuery,
  syncNotice,
  tokenValue,
  totalOf,
  verdictText,
  whoOf,
  withFile,
  withStation,
} from '../../src/line/board';
import type { LineEvent, LineFile, LineView } from '../../src/line/types';
import { FILES, ITEM, NOT_IMPORTED, SYNC, SYNC_COMMENTS } from './support';

// The import line's pure page logic (docs/figma/ASSEMBLY-LINE.md §7), over the payloads the API pins.

const ZERO = { design: 0, ready: 0, check: 0, review: 0, ok: 0 } as const;

/**
 * @pre none.
 * @post Returns an event of the services item.
 */
function event(type: LineEvent['type'], data: Record<string, unknown>, userName: string | null = 'Ada Lovelace'): LineEvent {
  return { id: 1, itemId: 1, type, data, userId: userName === null ? null : 7, userName, dateCreated: '2026-10-23T10:00:00+00:00' };
}

describe('the stations and targets', () => {
  it('are the line\'s, in its order, with the server\'s labels', () => {
    expect(STATIONS.map((s) => `${s.key}:${s.label}`)).toEqual(['design:In design', 'ready:Ready to import', 'check:To check', 'review:Review', 'ok:Ok']);
    expect(TARGETS.map((t) => `${t.key}:${t.label}`)).toEqual(['figma:In Figma', 'preset:In the preset editor', 'importer:In the importer']);
  });
});

describe('the station filter', () => {
  it('reads the station query, anything else being All', () => {
    expect(stationFromQuery('?station=check')).toBe('check');
    expect(stationFromQuery('?p=admin/fields-library/imports/x&station=ok')).toBe('ok');
    expect(stationFromQuery('?station=nope')).toBe('all');
    expect(stationFromQuery('')).toBe('all');
  });

  it('writes the station query, keeping the rest of the URL, and drops it for All', () => {
    expect(withStation('https://cp.test/admin/fields-library/imports/K', 'review')).toBe('/admin/fields-library/imports/K?station=review');
    expect(withStation('https://cp.test/admin/fields-library/imports/K?station=review#top', 'all')).toBe('/admin/fields-library/imports/K#top');
    expect(withStation('https://cp.test/index.php?p=admin%2Ffields-library%2Fimports%2FK', 'ok')).toBe('/index.php?p=admin%2Ffields-library%2Fimports%2FK&station=ok');
  });

  it('lets a row pass All or its own station', () => {
    expect(passesStation('check', 'all')).toBe(true);
    expect(passesStation('check', 'check')).toBe(true);
    expect(passesStation('check', 'ok')).toBe(false);
  });
});

describe('the counts', () => {
  it('sum, list the stations that hold an item and read as one line', () => {
    const counts = SYNC.file.counts;
    expect(totalOf(counts)).toBe(10);
    expect(heldStations(counts)).toEqual([
      { key: 'design', label: 'In design', count: 6 },
      { key: 'ready', label: 'Ready to import', count: 3 },
      { key: 'check', label: 'To check', count: 1 },
    ]);
    expect(countsText(counts)).toBe('6 in design · 3 ready to import · 1 to check');
    expect(countsText({ ...ZERO, ok: 2 })).toBe('2 Ok');
    expect(countsText(ZERO)).toBe('');
  });
});

describe('the files', () => {
  it('name a file by its import, else by its key; find one and its rows; replace one', () => {
    const file = FILES[0]!;
    const other: LineFile = { fileKey: 'Other9', name: null, imported: false, counts: { ...ZERO, ready: 1 }, items: [] };
    expect(fileLabel(file)).toBe('Fields Library — Editor style guide');
    expect(fileLabel(other)).toBe('Figma file Other9');
    expect(findLineFile({ files: FILES }, file.fileKey)).toBe(file);
    expect(findLineFile(null, file.fileKey)).toBeNull();
    expect(rowOf(file, 'home-entries')?.openProblems).toBe(14);
    expect(rowOf(file, 'nope')).toBeNull();
    expect(withFile({ files: FILES }, SYNC.file).files).toEqual([SYNC.file]);
    expect(withFile({ files: FILES }, other).files.map((f) => f.fileKey)).toEqual([file.fileKey, 'Other9']);
  });

  it('sort a file\'s rows: the imports by handle, then the sets not imported by name', () => {
    const rows = SYNC.file.items;
    expect(sortRows([...rows].reverse()).map((row) => row.handle ?? row.name)).toEqual(rows.map((row) => row.handle ?? row.name));
    expect(sortRows(rows).at(-1)?.name).toBe('Timeline');
  });
});

describe('the sync notice', () => {
  it('says what was read and the stations now, with the warning of each set on the line', () => {
    expect(syncNotice(SYNC)).toEqual({
      text: 'Checked “Fields Library — Editor style guide” in Figma: 12 component sets read; on the line, 6 in design · 3 ready to import · 1 to check.',
      messages: [{ path: '92:30', code: 'sync.set.missing', message: 'Hero: The file has no node 92:30: it was deleted, or moved to another file.' }],
    });
    expect(syncNotice({ ...SYNC, sync: { ...SYNC.sync, sets: 1, warnings: [] }, file: { ...SYNC.file, counts: ZERO } }).text).toBe(
      'Checked “Fields Library — Editor style guide” in Figma: 1 component set read; none is on the line.',
    );
  });

  it('says how many comments the designer resolved, and which sent ones are gone or could not be read', () => {
    expect(SYNC_COMMENTS.sync.comments.resolved).toHaveLength(1);
    expect(syncNotice(SYNC_COMMENTS).text).toBe(
      'Checked “Fields Library — Editor style guide” in Figma: 12 component sets read; on the line, 6 in design · 3 ready to import · 1 to check. 1 Figma comment was resolved by the designer: 4 problems resolved; import it again to check the fixes.',
    );
    const gone = { ...SYNC_COMMENTS, sync: { ...SYNC_COMMENTS.sync, warnings: [], comments: { read: true, resolved: [], gone: ['c1'], error: null } } };
    expect(syncNotice(gone).messages).toEqual([
      { path: '', code: 'comments.gone', message: 'The Figma comment c1, where problems were sent, is no longer in Figma (its author deleted it): open the item\'s review and use «Send again».' },
    ]);
    const forbidden = { ...gone, sync: { ...gone.sync, comments: { read: false, resolved: [], gone: [], error: { forbidden: true, message: 'Figma refused (403).' } } } };
    expect(syncNotice(forbidden).messages).toEqual([
      { path: '', code: 'comments.forbidden', message: 'The Figma comments were not read back, so a comment resolved in Figma resolves none of its problems: Figma refused (403).' },
    ]);
  });
});

describe('the review page', () => {
  it('groups the problems by target in the report\'s order, those to fix by id, the closed newest first', () => {
    const problems = ITEM.problems.map((p) => (p.id === 13 ? { ...p, status: 'dismissed' as const } : p.id === 11 ? { ...p, status: 'resolved' as const } : p));
    const groups = problemGroups(problems);
    expect(groups.map((g) => [g.key, g.open.map((p) => p.id), g.closed.map((p) => p.id)])).toEqual([
      ['figma', [1, 2, 3, 5], []],
      ['importer', [4, 6, 7, 8, 9, 10, 12, 14], [13, 11]],
    ]);
  });

  it('refuses Ok while a problem is open or sent, and on a set not imported', () => {
    expect(okRefusal(ITEM)).toBe('Resolve or dismiss its 14 problems to fix first.');
    expect(okRefusal({ ...ITEM, counts: { open: 0, sent: 1, resolved: 3, dismissed: 0 } })).toBe('Resolve or dismiss its 1 problem to fix first.');
    expect(okRefusal({ ...ITEM, counts: { open: 0, sent: 0, resolved: 3, dismissed: 1 } })).toBeNull();
    expect(okRefusal(NOT_IMPORTED)).toBe('Import it first: there is nothing to approve yet.');
  });

  it('says the verdict: none yet, an earlier import\'s, or the current one with who, when and the note', () => {
    const item = ITEM.item!;
    const given: LineView = {
      ...ITEM,
      item: { ...item, verdict: 'review', verdictHash: ITEM.ref.buildHash, verdictAt: '2026-10-23T10:00:00+00:00', note: 'The cards overlap at lg.' },
      history: [...ITEM.history, event('verdict', { verdict: 'review' })],
    };
    expect(verdictText(ITEM)).toBe('No verdict on this import yet.');
    expect(verdictText(NOT_IMPORTED)).toBe('Not imported yet: a verdict is given on an import.');
    expect(verdictText(given, 'en-US', 'UTC')).toBe('Needs changes, by Ada Lovelace on Oct 23, 2026, 10:00 AM: The cards overlap at lg.');
    expect(verdictText({ ...given, item: { ...given.item!, verdict: 'ok', note: null } }, 'en-US', 'UTC')).toBe('Ok, by Ada Lovelace on Oct 23, 2026, 10:00 AM.');
    expect(verdictText({ ...given, item: { ...given.item!, verdictHash: 'abcd1234:0000' } })).toBe('No verdict on this import yet: the last one (Needs changes) was on an earlier import.');
  });

  it('tells each event of the history as a sentence', () => {
    expect(eventText(event('synced', { figmaStatus: 'ready', figmaHash: 'x' }))).toBe('Synced from Figma: ready for dev.');
    expect(eventText(ITEM.history[0]!)).toBe('Checked: 14 added, 0 found again, 0 reopened, 0 resolved.');
    expect(eventText(event('verdict', { verdict: 'ok' }))).toBe('Ok.');
    expect(eventText(event('verdict', { verdict: 'review', note: 'Too dark.' }))).toBe('Needs changes: Too dark.');
    expect(eventText(event('verdict', { verdict: 'review', note: null }))).toBe('Needs changes.');
    expect(eventText(event('problem', { action: 'added', problem: 15, target: 'preset' }))).toBe('Problem #15 added, to fix in the preset editor.');
    expect(eventText(event('problem', { action: 'moved', problem: 10, from: 'importer', to: 'figma' }))).toBe('Problem #10 moved from the importer to Figma.');
    expect(eventText(event('problem', { action: 'dismissed', problem: 13, from: 'open' }))).toBe('Problem #13 dismissed.');
    expect(eventText(event('problem', { action: 'resolved', problem: 2, from: 'open', note: 'Bound the gap to spacing/24.' }))).toBe('Problem #2 resolved: Bound the gap to spacing/24.');
    expect(eventText(event('check_requested', { note: 'Fixed the cards’ gap.' }))).toBe('Check requested: Fixed the cards’ gap.');
    expect(eventText(event('check_requested', { note: null }))).toBe('Check requested.');
    expect(eventText(event('sent', { channel: 'figma', problems: [1, 2, 3] }))).toBe('3 problems sent to Figma.');
    expect(eventText(event('comment_resolved', { channel: 'figma', commentId: 'c1', problems: [1, 2, 3, 5] }))).toBe(
      'Figma comment resolved by the designer: 4 problems resolved. Import it again to check the fixes.',
    );
  });
});

describe('the CMS connector on the line (ASSEMBLY-LINE §12)', () => {
  it('names the client a person acted through when the connector recorded it', () => {
    expect(whoOf(event('check_requested', { note: 'Fixed.', via: 'Claude Code' }))).toBe('Ada Lovelace via Claude Code');
    expect(whoOf(event('check_requested', { note: 'Fixed.' }))).toBe('Ada Lovelace');
    expect(whoOf(event('synced', { via: 'Claude Code' }, null))).toBe('Claude Code');
    expect(whoOf(event('synced', {}, null))).toBe('the console');
  });

  it('names a Figma webhook as who synced (ASSEMBLY-LINE §13)', () => {
    expect(whoOf(event('synced', { figmaStatus: 'ready', via: 'Figma webhook' }, null))).toBe('Figma webhook');
  });

  it('finds the check asked for that no check followed', () => {
    const requested = event('check_requested', { note: 'Fixed.' });

    expect(pendingCheck(ITEM.history)).toBeNull();
    expect(pendingCheck([...ITEM.history, requested])).toBe(requested);
    expect(pendingCheck([...ITEM.history, requested, ITEM.history[0]!])).toBeNull();
  });
});

describe('a Brand edit\'s value on the review page', () => {
  it('shows a string as it is, a map as figma/check prints it, and a dash for a token the Brand no longer has', () => {
    expect(tokenValue('#112233')).toBe('#112233');
    expect(tokenValue({ base: -0.01 })).toBe('{"base":-0.01}');
    expect(tokenValue(null)).toBe('—');
  });
});
