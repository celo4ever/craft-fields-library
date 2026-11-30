import { describe, expect, it } from 'vitest';
import { COALESCE_MS, HISTORY_LIMIT, History, type Snapshot, mergeEffects } from '../../src/commands/history';
import { deepEqual, deepFreeze, share } from '../../src/commands/snapshot';
import type { CommandEffect } from '../../src/commands/types';

const STYLE: CommandEffect = { kind: 'style', nodeIds: ['a'] };

/**
 * @pre none.
 * @post Returns a snapshot whose only distinguishing value is n.
 */
function snap(n: number): Snapshot {
  return { settings: { nodes: { a: { extra: `x${n}` } }, toggles: {}, options: {}, refs: {}, samples: {} }, meta: { name: 'n', handle: 'h', isDefault: false } };
}

describe('History', () => {
  it('uses the contract limits', () => {
    expect(HISTORY_LIMIT).toBe(200);
    expect(COALESCE_MS).toBe(500);
  });

  it('undoes and redoes, and a new change clears the redo stack', () => {
    const history = new History();
    history.record({ key: 'a', label: 'A', effect: STYLE, before: snap(0), after: snap(1) }, 0);
    history.record({ key: 'b', label: 'B', effect: STYLE, before: snap(1), after: snap(2) }, 10);
    expect(history.undo()?.before).toEqual(snap(1));
    expect(history.canRedo).toBe(true);
    expect(history.redo()?.after).toEqual(snap(2));
    history.undo();
    history.record({ key: 'c', label: 'C', effect: STYLE, before: snap(1), after: snap(3) }, 20);
    expect(history.canRedo).toBe(false);
    expect(history.entries.map((e) => e.key)).toEqual(['a', 'c']);
    expect(history.undo()?.key).toBe('c');
    expect(history.undo()?.key).toBe('a');
    expect(history.undo()).toBeNull();
  });

  it('coalesces the same key within the window, sliding with each change', () => {
    const history = new History();
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(0), after: snap(1) }, 0);
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(1), after: snap(2) }, 400);
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(2), after: snap(3) }, 800);
    expect(history.entries).toHaveLength(1);
    expect(history.entries[0]?.before).toEqual(snap(0));
    expect(history.entries[0]?.after).toEqual(snap(3));
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(3), after: snap(4) }, 1301);
    expect(history.entries).toHaveLength(2);
  });

  it('does not coalesce across another key, an undo, or a seal', () => {
    const history = new History();
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(0), after: snap(1) }, 0);
    history.record({ key: 'j', label: 'J', effect: STYLE, before: snap(1), after: snap(2) }, 1);
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(2), after: snap(3) }, 2);
    expect(history.entries).toHaveLength(3);
    history.seal();
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(3), after: snap(4) }, 3);
    expect(history.entries).toHaveLength(4);
    history.undo();
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(3), after: snap(5) }, 4);
    expect(history.entries).toHaveLength(4);
    expect(history.entries[3]?.after).toEqual(snap(5));
  });

  it('drops a coalesced entry that returns to its start', () => {
    const history = new History();
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(0), after: snap(1) }, 0);
    history.record({ key: 'k', label: 'K', effect: STYLE, before: snap(1), after: snap(0) }, 100);
    expect(history.entries).toHaveLength(0);
    expect(history.canUndo).toBe(false);
  });

  it('keeps at most the limit, dropping the oldest', () => {
    const history = new History(200, 0);
    for (let i = 0; i < 250; i++) {
      history.record({ key: `k${i}`, label: 'K', effect: STYLE, before: snap(i), after: snap(i + 1) }, i * 1000);
    }
    expect(history.entries).toHaveLength(200);
    expect(history.entries[0]?.before).toEqual(snap(50));
    history.clear();
    expect(history.canUndo || history.canRedo).toBe(false);
  });

  it('merges effects', () => {
    expect(mergeEffects(STYLE, { kind: 'style', nodeIds: ['b', 'a'] })).toEqual({ kind: 'style', nodeIds: ['a', 'b'] });
    expect(mergeEffects(STYLE, { kind: 'render' })).toEqual({ kind: 'render' });
    expect(mergeEffects({ kind: 'meta' }, { kind: 'meta' })).toEqual({ kind: 'meta' });
    expect(mergeEffects({ kind: 'meta' }, STYLE)).toEqual({ kind: 'render' });
  });
});

describe('snapshot helpers', () => {
  it('share reuses equal subtrees and keeps key order meaningful', () => {
    const prev = deepFreeze({ a: { x: 1 }, b: { y: [1, 2] }, c: 3 });
    const next = share(prev, { a: { x: 1 }, b: { y: [1, 3] }, c: 3 });
    expect(next.a).toBe(prev.a);
    expect(next.b).not.toBe(prev.b);
    expect(share(prev, { a: { x: 1 }, b: { y: [1, 2] }, c: 3 })).toBe(prev);
    expect(share(prev, { c: 3, a: { x: 1 }, b: { y: [1, 2] } })).not.toBe(prev);
    expect(deepEqual({ a: 1, b: 2 }, { b: 2, a: 1 })).toBe(false);
  });

  it('deepFreeze freezes nested values', () => {
    const value = deepFreeze({ a: { b: [1] } });
    expect(Object.isFrozen(value.a.b)).toBe(true);
  });
});
