/**
 * The edited import's review on the import line (docs/figma/ASSEMBLY-LINE.md §7, §9.27): the item's view, read
 * once the editor mounts, and a person's actions on it from the panel's Review tab (a problem reported on the
 * selected element at the previewed breakpoint, moved, resolved, dismissed), through the review page's own state
 * (line/review.ts), so both pages write the same way. The line is DB-only workflow state: nothing here is a command,
 * touches the edited preset or depends on canEdit.
 */
import { defineStore } from 'pinia';
import { computed, ref, shallowRef } from 'vue';
import { isUnresolved } from '../line/board';
import { createReview, type ReviewState } from '../line/review';
import type { LineAddress, LineProblem } from '../line/types';
import type { ListingNotice } from '../presets/state';
import type { ApiMessage } from '../types/api';
import { useBootStore } from './boot';

/** Where the review is: not an import (or no line), loading, read, or refused. */
export type LineReviewStatus = 'none' | 'idle' | 'loading' | 'ready' | 'error';

/**
 * @pre key is a problem's cmsNode: an element id, `<id>#<n>` for a list's n-th item, or null.
 * @post Returns the element it is on (the list template's for an item), or null for the whole component.
 */
export function elementOf(key: string | null): string | null {
  return key === null || key === '' ? null : (key.split('#', 1)[0] ?? key);
}

/**
 * @pre a Pinia instance is active and its boot store is initialized before a getter is read.
 * @post Returns the line review store of that Pinia instance.
 */
export const useLineReviewStore = defineStore('fl-line-review', () => {
  const boot = useBootStore();
  const review = shallowRef<ReviewState | null>(null);
  const loading = ref(false);
  const errors = shallowRef<ReadonlyArray<ApiMessage>>([]);
  const notice = shallowRef<ListingNotice | null>(null);

  const available = computed(() => boot.line !== null);
  const address = computed<LineAddress | null>(() => (boot.line === null ? null : { fileKey: boot.line.fileKey, nodeId: boot.line.nodeId, handle: boot.line.handle }));
  const status = computed<LineReviewStatus>(() => {
    if (!available.value) {
      return 'none';
    }
    if (review.value !== null) {
      return 'ready';
    }
    return loading.value ? 'loading' : errors.value.length > 0 ? 'error' : 'idle';
  });
  const problems = computed<ReadonlyArray<LineProblem>>(() => review.value?.view.problems ?? []);
  const toFix = computed<ReadonlyArray<LineProblem>>(() => problems.value.filter(isUnresolved));
  /** How many problems to fix each element has (the key null for the whole component). */
  const toFixByElement = computed<ReadonlyMap<string | null, number>>(() => {
    const counts = new Map<string | null, number>();
    for (const problem of toFix.value) {
      const element = elementOf(problem.cmsNode);
      counts.set(element, (counts.get(element) ?? 0) + 1);
    }
    return counts;
  });

  /**
   * @pre none.
   * @post For an imported preset, the item's view is read (once at a time); on a refusal errors holds why.
   *       Resolves to whether it was read.
   */
  async function load(): Promise<boolean> {
    const at = address.value;
    if (at === null || loading.value) {
      return false;
    }
    loading.value = true;
    const result = await boot.api().lineItem(at);
    loading.value = false;
    if (!result.ok) {
      errors.value = result.errors;
      return false;
    }
    errors.value = [];
    if (review.value === null) {
      review.value = createReview(result.data, boot.api(), say);
    } else {
      review.value.view = result.data;
    }
    return true;
  }

  /**
   * @pre none.
   * @post The Review tab's status region says notice (null clears it).
   */
  function say(next: ListingNotice | null): void {
    notice.value = next;
  }

  /**
   * @pre none.
   * @post Returns the problems on element id (null: on the whole component), those to fix first by id, then the
   *       closed ones, newest first.
   */
  function problemsOf(id: string | null): LineProblem[] {
    const on = problems.value.filter((problem) => elementOf(problem.cmsNode) === id);
    const open = on.filter(isUnresolved).sort((a, b) => a.id - b.id);
    const closed = on.filter((problem) => !isUnresolved(problem)).sort((a, b) => b.id - a.id);
    return [...open, ...closed];
  }

  return { review, loading, errors, notice, available, address, status, problems, toFix, toFixByElement, load, say, problemsOf };
});

export type LineReviewStore = ReturnType<typeof useLineReviewStore>;
