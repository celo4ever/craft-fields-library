<script setup lang="ts">
/**
 * The panel's Review tab for an imported preset (docs/figma/ASSEMBLY-LINE.md §7, §9.27): the import's review on the
 * line, read where the person inspects it. It shows the item's station, how many problems are to fix and a link to
 * the full review page; its verdict, with Ok (refused, with the reason, while a problem is to fix; Needs changes and
 * a note stay on the full page); the problems of the selected element (or of the whole component, with no
 * selection), each movable, resolvable and dismissable; «Report a problem» on the selected element at the previewed
 * breakpoint (still changeable); and the other elements with problems to fix, each selecting its element at its first
 * problem's breakpoint. The line is DB-only: nothing here is a command, dirties the preset or needs canEdit.
 */
import { computed, ref, useId } from 'vue';
import AddProblemForm from '../line/AddProblemForm.vue';
import ProblemItem from '../line/ProblemItem.vue';
import StationBadge from '../line/StationBadge.vue';
import { isUnresolved, okRefusal, verdictText } from '../line/board';
import { keepingFocus } from '../line/focus';
import type { LineProblemInput, ProblemTarget } from '../line/types';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { elementOf, useLineReviewStore } from '../store/lineReview';
import { useViewStore } from '../store/view';

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();
const line = useLineReviewStore();
const id = `fl-review-tab-${useId()}`;
const root = ref<HTMLElement | null>(null);

const review = computed(() => line.review);
const selected = computed(() => (editor.selection === null ? null : boot.node(editor.selection)));
const element = computed(() => ({ id: selected.value?.id ?? null, label: selected.value?.label ?? 'The whole component' }));
const problems = computed(() => (review.value === null ? [] : line.problemsOf(element.value.id)));
const toFix = computed(() => line.toFix.length);
const breakpoints = computed(() => view.breakpoints.map((bp) => bp.key));
/** The targets the site offers (all three in a view that does not say). */
const targets = computed<ReadonlyArray<ProblemTarget>>(() => review.value?.view.targets ?? ['figma', 'preset', 'importer']);
/** What the last action did, or why it was refused, with the refusal's messages. */
const status = computed(() => (line.notice === null ? '' : [line.notice.text, ...(line.notice.messages ?? []).map((message) => message.message)].join(' ')));
/** Why Ok is refused, or null when it may be given. */
const refusal = computed(() => (review.value === null ? null : okRefusal(review.value.view)));
/** Why the review could not be read. */
const errorText = computed(() => ['The review could not be read.', ...line.errors.map((message) => message.message)].join(' '));
/** The other places with problems to fix: each element once, in tree order, then the whole component. */
const others = computed(() => {
  const counts = line.toFixByElement;
  const rows: Array<{ id: string | null; label: string; count: number }> = [];
  for (const flat of boot.nodes) {
    const count = counts.get(flat.id) ?? 0;
    if (count > 0 && flat.id !== element.value.id) {
      rows.push({ id: flat.id, label: flat.label, count });
    }
  }
  const unplaced = [...counts.entries()].filter(([key]) => key !== null && !boot.nodes.some((flat) => flat.id === key));
  for (const [key, count] of unplaced) {
    if (key !== element.value.id) {
      rows.push({ id: key, label: key ?? '', count });
    }
  }
  const whole = counts.get(null) ?? 0;
  if (whole > 0 && element.value.id !== null) {
    rows.push({ id: null, label: 'The whole component', count: whole });
  }
  return rows;
});

/**
 * @pre none.
 * @post The import is approved on the line, keeping the focus; refused while a problem is to fix.
 */
function approve(): void {
  const state = review.value;
  if (state !== null && !state.busy && refusal.value === null) {
    void keepingFocus(root.value, () => state.verdict('ok', null), 'problems');
  }
}

/**
 * @pre input comes from the form.
 * @post The problem is reported on the line, keeping the focus; done(added) clears the message once it is.
 */
function add(input: LineProblemInput, done: (added: boolean) => void): void {
  const state = review.value;
  if (state === null || state.busy) {
    return;
  }
  void keepingFocus(root.value, async () => done(await state.addProblem(input)), 'problems');
}

/**
 * @pre problemId is a problem of the item.
 * @post It moves to target, keeping the focus.
 */
function move(problemId: number, target: ProblemTarget): void {
  const state = review.value;
  if (state !== null && !state.busy) {
    void keepingFocus(root.value, () => state.move(problemId, target), 'problems');
  }
}

/**
 * @pre problemId is a problem of the item.
 * @post It is resolved or dismissed, keeping the focus (the next control when its own is gone).
 */
function close(problemId: number, status: 'resolved' | 'dismissed'): void {
  const state = review.value;
  if (state !== null && !state.busy) {
    void keepingFocus(root.value, () => state.close(problemId, status), 'problems');
  }
}

/**
 * @pre id is an element of the preset, or null for the whole component.
 * @post The editor selects it (none for the whole component) and previews at its first problem's breakpoint, so
 *       the person sees what was reported where it was.
 */
function goTo(target: string | null): void {
  editor.select(target);
  const first = line.problemsOf(target).find((problem) => isUnresolved(problem) && problem.breakpoint !== null && elementOf(problem.cmsNode) === target);
  if (first?.breakpoint) {
    view.setBreakpoint(first.breakpoint);
  }
}
</script>

<template>
  <section ref="root" class="fl-review-tab" :aria-labelledby="`${id}-title`" data-fl-review-tab>
    <h2 :id="`${id}-title`" class="fl-ed-visually-hidden">Review of this import</h2>
    <header class="fl-review-tab__head">
      <StationBadge v-if="review !== null" :station="review.view.station" />
      <span v-if="review !== null" class="fl-review-tab__count" data-fl-to-fix>{{ toFix === 0 ? 'Nothing to fix' : `${toFix} to fix` }}</span>
      <a v-if="boot.line !== null" class="fl-pl-link fl-review-tab__full" :href="boot.line.review" data-link="review-page" data-focus="review-page">
        Full review<span aria-hidden="true"> ↗</span>
      </a>
    </header>
    <p class="fl-review-tab__status" role="status" aria-live="polite" data-fl-review-status>{{ status }}</p>
    <p v-if="line.status === 'loading' || line.status === 'idle'" class="fl-panel__empty">Reading the review…</p>
    <div v-else-if="line.status === 'error'" class="fl-review-tab__error" role="alert" data-fl-review-error>
      <p>{{ errorText }}</p>
      <button type="button" class="fl-pl-btn fl-pl-btn--small" data-action="retry" @click="line.load()">Try again</button>
    </div>
    <template v-else-if="review !== null">
      <section class="fl-review-tab__section" :aria-labelledby="`${id}-verdict`" data-fl-review-verdict>
        <h3 :id="`${id}-verdict`" class="fl-review-tab__subtitle">Verdict</h3>
        <p class="fl-review-tab__hint" data-fl-verdict-state>{{ verdictText(review.view) }}</p>
        <div v-if="review.view.station !== 'ok'" class="fl-review-tab__verdict">
          <button
            type="button"
            class="fl-pl-btn fl-pl-btn--small fl-pl-btn--primary"
            :disabled="refusal !== null"
            :aria-disabled="review.busy ? 'true' : undefined"
            :aria-describedby="refusal !== null ? `${id}-ok-reason` : undefined"
            data-action="ok"
            data-focus="ok"
            @click="approve"
          >
            Ok
          </button>
          <p v-if="refusal !== null" :id="`${id}-ok-reason`" class="fl-review-tab__hint" data-fl-ok-reason>{{ refusal }}</p>
        </div>
      </section>

      <section class="fl-review-tab__section" :aria-labelledby="`${id}-element`" data-fl-review-element>
        <h3 :id="`${id}-element`" class="fl-review-tab__subtitle" tabindex="-1" data-focus="problems">
          {{ element.label }}<code v-if="element.id !== null" class="fl-panel__tag">{{ element.id }}</code>
        </h3>
        <p v-if="element.id === null" class="fl-review-tab__hint">Select an element in the tree or the preview to review it; with none, a problem is on the whole component.</p>
        <ul v-if="problems.length > 0" class="fl-review-tab__problems" data-fl-problems>
          <ProblemItem
            v-for="problem in problems"
            :key="problem.id"
            :problem="problem"
            :busy="review.busy"
            :editor-link="false"
            :targets="targets"
            @move="(target: ProblemTarget) => move(problem.id, target)"
            @close="(status: 'resolved' | 'dismissed') => close(problem.id, status)"
          />
        </ul>
        <p v-else class="fl-review-tab__hint" data-fl-review-none>No problem is recorded on {{ element.id === null ? 'the whole component' : 'this element' }}.</p>
      </section>

      <section class="fl-review-tab__section" :aria-labelledby="`${id}-report`" data-fl-review-report>
        <h3 :id="`${id}-report`" class="fl-review-tab__subtitle">Report a problem</h3>
        <AddProblemForm
          :nodes="[]"
          :breakpoints="breakpoints"
          :element="element"
          :breakpoint-value="view.breakpoint"
          :errors="review.problemErrors"
          :busy="review.busy"
          submit-label="Report problem"
          :targets="targets"
          @submit="add"
        />
      </section>

      <section v-if="others.length > 0" class="fl-review-tab__section" :aria-labelledby="`${id}-others`" data-fl-review-others>
        <h3 :id="`${id}-others`" class="fl-review-tab__subtitle">Elsewhere in this component</h3>
        <ul class="fl-review-tab__others">
          <li v-for="row in others" :key="row.id ?? '(component)'">
            <button type="button" class="fl-review-tab__other" :data-focus="`other-${row.id ?? 'component'}`" :data-element="row.id ?? ''" @click="goTo(row.id)">
              <span class="fl-review-tab__other-label">{{ row.label }}</span>
              <span class="fl-review-tab__badge">{{ row.count }}<span class="fl-ed-visually-hidden"> to fix</span></span>
            </button>
          </li>
        </ul>
      </section>
    </template>
  </section>
</template>

<style scoped>
.fl-review-tab {
  display: grid;
  gap: 0.75rem;
  padding: 0.75rem;
}

.fl-review-tab__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.fl-review-tab__count {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-review-tab__full {
  margin-left: auto;
  font-size: 0.8125rem;
}

.fl-review-tab__status:empty {
  display: none;
}

.fl-review-tab__status,
.fl-review-tab__hint {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-review-tab__error {
  display: grid;
  gap: 0.5rem;
  color: var(--fl-ed-error);
  font-size: 0.8125rem;
}

.fl-review-tab__error p {
  margin: 0;
}

.fl-review-tab__error .fl-pl-btn {
  justify-self: start;
}

.fl-review-tab__verdict {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.fl-review-tab__section {
  display: grid;
  gap: 0.5rem;
  padding-top: 0.75rem;
  border-top: 1px solid var(--fl-ed-border);
}

.fl-review-tab__subtitle {
  display: flex;
  align-items: baseline;
  gap: 0.375rem;
  margin: 0;
  font-size: 0.875rem;
  font-weight: 600;
}

.fl-review-tab__subtitle:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-review-tab__problems,
.fl-review-tab__others {
  display: grid;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-review-tab__others {
  gap: 0.25rem;
}

.fl-review-tab__other {
  display: flex;
  width: 100%;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.375rem 0.5rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
  text-align: left;
  cursor: pointer;
}

.fl-review-tab__other:hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-review-tab__other:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-review-tab__other-label {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-review-tab__badge {
  flex: none;
  min-width: 1.25rem;
  padding: 0 0.375rem;
  border-radius: 999px;
  background: var(--fl-ed-station-review-bg);
  color: var(--fl-ed-station-review-fg);
  font-size: 0.75rem;
  font-variant-numeric: tabular-nums;
  text-align: center;
}
</style>
