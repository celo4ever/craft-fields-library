/**
 * An item's review page state (docs/figma/ASSEMBLY-LINE.md §7): the item's view and a person's actions on it over
 * the API client, a verdict, a problem added, moved, resolved or dismissed, a delivery through a channel. Each
 * action answers the item's view after it, which replaces the page's; the page's status region says what was done,
 * or why it was refused. The line is DB-only, so nothing here depends on canEdit.
 */
import { reactive } from 'vue';
import type { ApiClient } from '../api/client';
import type { ApiMessage, Result } from '../types/api';
import type { ListingNotice } from '../presets/state';
import { targetPlace } from './board';
import { FOCUS_STOPS } from '../../../figma/fidelity.js';
import { measureImport, type Unwalked } from './measure';
import type { LineAddress, LineCheck, LineDelivery, LineProblem, LineProblemInput, LineView, LineWrite, ProblemTarget, Verdict } from './types';

/** The reactive review state and its actions. */
export interface ReviewState {
  view: LineView;
  busy: boolean;
  /** The width «Check automatically» is measuring the import at, or null. */
  measuring: number | null;
  /** The refused add-problem's errors, shown at their fields. */
  problemErrors: ApiMessage[];
  /**
   * @pre none.
   * @post Gives the verdict (with note, null for none); on success the view follows and the notice says so; Ok
   *       refused while problems are unresolved says so with the refusal's messages, and the view is read again.
   */
  verdict(verdict: Verdict, note: string | null): Promise<boolean>;
  /**
   * @pre the view's item is imported; host is the page's document.
   * @post «Check automatically»: measures the import in a frame of host as Verify does (measureImport(), measuring
   *       saying the width), then records the check of that report and the plan's problems; on success the view
   *       follows and the notice says what the check found, else why it did not run.
   */
  check(host: Document): Promise<boolean>;
  /**
   * @pre none.
   * @post Adds the problem; on success the view follows and problemErrors clears, else problemErrors holds the
   *       refusal.
   */
  addProblem(input: LineProblemInput): Promise<boolean>;
  /**
   * @pre id is a problem of the view.
   * @post Moves it to target.
   */
  move(id: number, target: ProblemTarget): Promise<boolean>;
  /**
   * @pre id is a problem of the view.
   * @post Resolves or dismisses it.
   */
  close(id: number, status: 'resolved' | 'dismissed'): Promise<boolean>;
  /**
   * @pre channel is one of the view's channels; resend only for a channel that resends (its `resends` is a number).
   * @post Delivers the item's problems through it (the sent ones again when resend); resolves to the delivery (its
   *       output, what it posted), or null when it was refused (the notice says why).
   */
  deliver(channel: string, resend?: boolean): Promise<LineDelivery | null>;
  /**
   * @pre none.
   * @post The view is read again; false when the request failed.
   */
  refresh(): Promise<boolean>;
}

/**
 * @pre check is a check's counts; unwalked is why its measurement walked no focus (measureImport()), or null.
 * @post Returns the notice's sentence: what the check added and resolved, and what it found again; then, when the
 *       focus was not walked, why its rings were not checked, whose problems the check left as they were.
 */
export function checkText(check: LineCheck, unwalked: Unwalked = null): string {
  const count = (n: number, one: string): string => `${n} ${one}${n === 1 ? '' : 's'}`;
  const found = `Checked against Figma: ${count(check.added, 'new problem')}, ${count(check.resolved, 'problem')} resolved, ${count(check.kept + check.reopened, 'problem')} still found.`;
  if (unwalked === null) {
    return found;
  }
  return unwalked.reason === 'browser'
    ? `${found} This browser could not show the keyboard focus, so focus rings were not checked: check again in a current browser.`
    : `${found} At ${unwalked.width} px the keyboard focus reached more than ${FOCUS_STOPS} elements, more than one component holds, so focus rings were not checked.`;
}

/**
 * @pre view is the page's item view; say shows a notice in the page's status region.
 * @post Returns the review state over api.
 */
export function createReview(view: LineView, api: ApiClient, say: (notice: ListingNotice | null) => void): ReviewState {
  const address = (): LineAddress => ({ fileKey: state.view.ref.fileKey, nodeId: state.view.ref.nodeId, handle: state.view.ref.handle });

  /**
   * @pre work runs one write.
   * @post While it runs the state is busy; on success the view is its answer's and done(result) says what was done,
   *       as a warning with the answer's warnings when it has some (an Ok whose set Figma did not link); on a refusal
   *       the notice says failed with its messages, and on a 404 or 409 the view is read again (the item changed
   *       elsewhere). Resolves to whether it succeeded, with its result.
   */
  async function write<R>(work: () => Promise<Result<LineWrite<R>, unknown>>, done: (result: R) => string, failed: string): Promise<R | null> {
    state.busy = true;
    let result: Result<LineWrite<R>, unknown>;
    try {
      result = await work();
    } finally {
      state.busy = false;
    }
    if (result.ok) {
      state.view = result.data.view;
      say(result.warnings.length === 0 ? { kind: 'success', text: done(result.data.result) } : { kind: 'warning', text: done(result.data.result), messages: result.warnings });
      return result.data.result;
    }
    say({ kind: 'error', text: failed, messages: result.errors });
    if (result.status === 404 || result.status === 409) {
      await state.refresh();
    }
    return null;
  }

  const state: ReviewState = reactive({
    view,
    busy: false,
    measuring: null,
    problemErrors: [],

    async verdict(verdict: Verdict, note: string | null): Promise<boolean> {
      if (state.busy) {
        return false;
      }
      const done = await write(
        () => api.lineVerdict(address(), verdict, note, state.view.ref.buildHash),
        () => (verdict === 'ok' ? 'Ok: this import is approved.' : 'Needs changes: this import is at Review.'),
        verdict === 'ok' ? 'Ok was refused.' : 'The verdict was not saved.',
      );
      return done !== null;
    },

    async check(host: Document): Promise<boolean> {
      if (state.busy) {
        return false;
      }
      state.busy = true;
      let measured: Awaited<ReturnType<typeof measureImport>>;
      try {
        const spec = await api.lineMeasure(address());
        if (!spec.ok) {
          say({ kind: 'error', text: 'The import could not be checked.', messages: spec.errors });
          return false;
        }
        try {
          measured = await measureImport(spec.data, host, (width) => {
            state.measuring = width;
          });
        } catch (error) {
          say({ kind: 'error', text: error instanceof Error ? error.message : 'The import could not be measured.' });
          return false;
        } finally {
          state.measuring = null;
        }
      } finally {
        state.busy = false;
      }
      return (await write(() => api.lineCheck(address(), measured.report), (check) => checkText(check, measured.unwalked), 'The check was not recorded.')) !== null;
    },

    async addProblem(input: LineProblemInput): Promise<boolean> {
      if (state.busy) {
        return false;
      }
      state.busy = true;
      let result: Result<LineWrite<LineProblem>>;
      try {
        result = await api.lineAddProblem(address(), input);
      } finally {
        state.busy = false;
      }
      if (result.ok) {
        state.problemErrors = [];
        state.view = result.data.view;
        say({ kind: 'success', text: `Problem #${result.data.result.id} added, to fix in ${targetPlace(result.data.result.target)}.` });
        return true;
      }
      state.problemErrors = [...result.errors];
      say({ kind: 'error', text: 'The problem was not added.', messages: result.errors });
      return false;
    },

    async move(id: number, target: ProblemTarget): Promise<boolean> {
      if (state.busy) {
        return false;
      }
      return (await write(() => api.lineMoveProblem(address(), id, target), (problem) => `Problem #${problem.id} moved: it is fixed in ${targetPlace(problem.target)}.`, `Problem #${id} was not moved.`)) !== null;
    },

    async close(id: number, status: 'resolved' | 'dismissed'): Promise<boolean> {
      if (state.busy) {
        return false;
      }
      return (await write(() => api.lineCloseProblem(address(), id, status), (problem) => `Problem #${problem.id} ${problem.status}.`, `Problem #${id} was not ${status}.`)) !== null;
    },

    async deliver(channel: string, resend = false): Promise<LineDelivery | null> {
      if (state.busy) {
        return null;
      }
      state.busy = true;
      let result: Result<LineWrite<LineDelivery>>;
      try {
        result = await api.lineDeliver(address(), channel, resend);
      } finally {
        state.busy = false;
      }
      if (result.ok) {
        state.view = result.data.view;
        return result.data.result;
      }
      say({ kind: 'error', text: channel === 'report' ? 'The report could not be made.' : `Nothing was sent to ${channel === 'figma' ? 'Figma' : channel}.`, messages: result.errors });
      return null;
    },

    async refresh(): Promise<boolean> {
      const result = await api.lineItem(address());
      if (result.ok) {
        state.view = result.data;
      }
      return result.ok;
    },
  }) as ReviewState;

  return state;
}
