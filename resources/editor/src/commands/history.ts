import { deepEqual } from './snapshot';
import type { CommandEffect } from './types';
import type { PresetMeta } from '../types/preset';
import type { Settings } from '../types/settings';

/** The edited state at one point: canonical settings plus the preset meta. */
export interface Snapshot {
  readonly settings: Settings;
  readonly meta: PresetMeta;
}

/** One undoable step: the state before and after, and what the change needs from the preview. */
export interface HistoryEntry {
  readonly key: string;
  readonly label: string;
  readonly effect: CommandEffect;
  readonly before: Snapshot;
  readonly after: Snapshot;
  /** Time of the latest change merged into the entry, in ms. */
  readonly at: number;
}

/** History limits (P4 §5.3). */
export const HISTORY_LIMIT = 200;
export const COALESCE_MS = 500;

/**
 * @pre none.
 * @post Returns the effect covering both: `render` when either renders or they differ in kind; the union
 *       of node ids for two style effects; `meta` for two meta effects.
 */
export function mergeEffects(a: CommandEffect, b: CommandEffect): CommandEffect {
  if (a.kind === 'style' && b.kind === 'style') {
    return { kind: 'style', nodeIds: [...new Set([...a.nodeIds, ...b.nodeIds])] };
  }
  if (a.kind === b.kind) {
    return a;
  }
  return { kind: 'render' };
}

/**
 * Snapshot-based undo history with coalescing: a change whose key equals the last entry's, made within
 * `coalesceMs` of it and with no undo or redo in between, extends that entry instead of adding one.
 */
export class History {
  private readonly past: HistoryEntry[] = [];
  private readonly future: HistoryEntry[] = [];
  private open = false;

  /**
   * @pre limit >= 1; coalesceMs >= 0.
   * @post An empty history.
   */
  constructor(
    private readonly limit: number = HISTORY_LIMIT,
    private readonly coalesceMs: number = COALESCE_MS,
  ) {}

  /**
   * @pre change.before is the state the change was applied to; now is a monotonic time in ms.
   * @post The redo stack is empty. Either the last entry absorbed the change (same key, open, within
   *       coalesceMs of its `at`): its `after`, `at` and effect are updated, and it is dropped when its
   *       `after` now equals its `before`; or a new entry was pushed, dropping the oldest beyond the limit.
   */
  record(change: { key: string; label: string; effect: CommandEffect; before: Snapshot; after: Snapshot }, now: number): void {
    this.future.length = 0;
    const last = this.past[this.past.length - 1];
    if (this.open && last !== undefined && last.key === change.key && now - last.at <= this.coalesceMs) {
      const merged: HistoryEntry = { ...last, label: change.label, after: change.after, at: now, effect: mergeEffects(last.effect, change.effect) };
      if (deepEqual(merged.before, merged.after)) {
        this.past.pop();
        this.open = false;
      } else {
        this.past[this.past.length - 1] = merged;
      }
      return;
    }
    this.past.push({ ...change, at: now });
    if (this.past.length > this.limit) {
      this.past.splice(0, this.past.length - this.limit);
    }
    this.open = true;
  }

  /**
   * @pre none.
   * @post Returns the last entry moved to the redo stack (the caller restores its `before`), or null
   *       when there is nothing to undo; coalescing is closed.
   */
  undo(): HistoryEntry | null {
    const entry = this.past.pop() ?? null;
    if (entry !== null) {
      this.future.push(entry);
    }
    this.open = false;
    return entry;
  }

  /**
   * @pre none.
   * @post Returns the last undone entry moved back to the undo stack (the caller restores its `after`),
   *       or null when there is nothing to redo; coalescing is closed.
   */
  redo(): HistoryEntry | null {
    const entry = this.future.pop() ?? null;
    if (entry !== null) {
      this.past.push(entry);
    }
    this.open = false;
    return entry;
  }

  /**
   * @pre none.
   * @post The next recorded change starts a new entry.
   */
  seal(): void {
    this.open = false;
  }

  /**
   * @pre none.
   * @post Both stacks are empty.
   */
  clear(): void {
    this.past.length = 0;
    this.future.length = 0;
    this.open = false;
  }

  /**
   * The undo stack, oldest first.
   *
   * @pre none.
   * @post Returns the past entries without copying them.
   */
  get entries(): ReadonlyArray<HistoryEntry> {
    return this.past;
  }

  /**
   * The redo stack, next redo last.
   *
   * @pre none.
   * @post Returns the future entries without copying them.
   */
  get undone(): ReadonlyArray<HistoryEntry> {
    return this.future;
  }

  /**
   * @pre none.
   * @post Returns whether an entry can be undone.
   */
  get canUndo(): boolean {
    return this.past.length > 0;
  }

  /**
   * @pre none.
   * @post Returns whether an undone entry can be redone.
   */
  get canRedo(): boolean {
    return this.future.length > 0;
  }
}
