<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import { keepingFocus } from './focus';
import './line.css';
import '../presets/ui/controls.css';
import AddProblemForm from './AddProblemForm.vue';
import CommandList from './CommandList.vue';
import CopyFallback from './CopyFallback.vue';
import ProblemItem from './ProblemItem.vue';
import StationBadge from './StationBadge.vue';
import { copyText } from './clipboard';
import { createReview } from './review';
import { eventText, figmaStatusText, formatWhen, okRefusal, pendingCheck, problemGroups, tokenValue, verdictText, whoOf } from './board';
import { useListing } from '../presets/state';
import type { LineProblemInput, LineView, ProblemTarget } from './types';

/**
 * An item's review page on the import line (docs/figma/ASSEMBLY-LINE.md §7): its station and its links (the set
 * in Figma, its presets, the editor); the verdict, Ok (refused, with the reason, while a problem is to fix or the
 * set is not imported) or Needs changes, with a note; its problems by where they are fixed, each with its links
 * and actions, and «Check automatically» (measured in this page, measure.ts) on an import, with the check Claude asked
 * for when none ran since; adding a problem; the channels («Copy report», whose Markdown is shown to copy by hand when
 * the browser refuses, and «Send to Figma» when the site has that channel); and its history, newest first. Every
 * action answers the item's view, the status region says what was done, and the focus stays on the control that
 * acted, or moves to the next one when the action removed it from the list.
 */
const props = defineProps<{ view: LineView }>();

const listing = useListing();
const review = createReview(props.view, listing.api, (notice) => listing.say(notice));
const id = useId();
const root = ref<HTMLElement | null>(null);
const note = ref(props.view.item?.note ?? '');
const report = ref<string | null>(null);

const view = computed(() => review.view);
const component = computed(() => (view.value.ref.handle === null ? null : (listing.components.find((item) => item.handle === view.value.ref.handle) ?? null)));
const name = computed(() => component.value?.name ?? view.value.ref.name ?? `Node ${view.value.ref.nodeId}`);
const refusal = computed(() => okRefusal(view.value));
const groups = computed(() => problemGroups(view.value.problems));
const toFix = computed(() => (view.value.counts.open ?? 0) + (view.value.counts.sent ?? 0));
const closed = computed(() => (view.value.counts.resolved ?? 0) + (view.value.counts.dismissed ?? 0));
const history = computed(() => [...view.value.history].reverse());
const figma = computed(() => view.value.channels.find((channel) => channel.key === 'figma') ?? null);
const requested = computed(() => pendingCheck(view.value.history));
/** The targets the site offers (all three in a view that does not say). */
const targets = computed<ReadonlyArray<ProblemTarget>>(() => view.value.targets ?? ['figma', 'preset', 'importer']);
const synced = computed(() => {
  const item = view.value.item;
  if (item === null || item.figmaSyncedAt === null) {
    return 'Figma: not synced yet.';
  }
  return `Figma: ${figmaStatusText(item.figmaStatus).toLowerCase()}, synced ${formatWhen(item.figmaSyncedAt)}.`;
});

/**
 * @pre none.
 * @post Gives the verdict with the note (none when blank), keeping the focus.
 */
function verdict(value: 'ok' | 'review'): void {
  if (review.busy || (value === 'ok' && refusal.value !== null)) {
    return;
  }
  const text = note.value.trim();
  void keepingFocus(root.value, () => review.verdict(value, text === '' ? null : text));
}

/**
 * @pre the item is imported.
 * @post «Check automatically» measured the import in this page and recorded its check, keeping the focus.
 */
function check(): void {
  if (review.busy) {
    return;
  }
  void keepingFocus(root.value, () => review.check(document));
}

/**
 * @pre none.
 * @post Moves problem problemId to target, keeping the focus.
 */
function move(problemId: number, target: ProblemTarget): void {
  if (review.busy) {
    return;
  }
  void keepingFocus(root.value, () => review.move(problemId, target));
}

/**
 * @pre none.
 * @post Resolves or dismisses problem problemId, the focus moving to the next control when the problem leaves
 *       the list of those to fix.
 */
function close(problemId: number, status: 'resolved' | 'dismissed'): void {
  if (review.busy) {
    return;
  }
  void keepingFocus(root.value, () => review.close(problemId, status));
}

/**
 * @pre none.
 * @post Adds the problem, keeping the focus; done(true) once it is added.
 */
function add(input: LineProblemInput, done: (added: boolean) => void): void {
  if (review.busy) {
    return;
  }
  void keepingFocus(root.value, async () => done(await review.addProblem(input)));
}

/**
 * @pre none.
 * @post The report's Markdown is on the clipboard and the page says so; when the browser refuses, it is shown
 *       selected to copy by hand.
 */
async function copyReport(): Promise<void> {
  if (review.busy) {
    return;
  }
  const delivery = await review.deliver('report');
  if (delivery === null || delivery.output === null) {
    return;
  }
  if (await copyText(delivery.output)) {
    report.value = null;
    listing.say({ kind: 'success', text: 'Copied the report: paste it to Claude Code.' });
  } else {
    report.value = delivery.output;
    listing.say({ kind: 'warning', text: 'The browser refused to copy the report: it is shown below to copy by hand.' });
  }
}

/**
 * @pre the site has the Figma channel.
 * @post The problems to fix in Figma are posted as a comment on the set (the sent ones again, in a new comment, when
 *       resend), keeping the focus; the page says how many.
 */
function sendToFigma(resend = false): void {
  if (review.busy) {
    return;
  }
  void keepingFocus(root.value, async () => {
    const delivery = await review.deliver('figma', resend);
    if (delivery !== null) {
      const sent = delivery.posted.length;
      listing.say({ kind: 'success', text: sent === 0 ? 'Nothing was sent: no problem to fix in Figma is open.' : `${resend ? 'Sent again' : 'Sent'} ${sent} problem${sent === 1 ? '' : 's'} to Figma as a comment on the component set.` });
    }
  });
}
</script>

<template>
  <section ref="root" class="fl-ln-review" :aria-labelledby="`${id}-title`" :data-node="view.ref.nodeId" data-fl-review>
    <header class="fl-ln-review__header">
      <div class="fl-ln-review__heading">
        <h2 :id="`${id}-title`" class="fl-ln-review__title">{{ name }}</h2>
        <p class="fl-ln-review__meta">
          <StationBadge :station="view.station" />
          <span>{{ view.ref.imported ? `Imported as ${view.ref.handle}` : 'Not imported yet' }} · Figma node {{ view.ref.nodeId }}.</span>
          <span data-fl-synced>{{ synced }}</span>
        </p>
      </div>
      <nav class="fl-ln-review__links" aria-label="Links">
        <a class="fl-pl-btn" :href="view.links.figma" target="_blank" rel="noopener" data-link="figma-node">
          Open in Figma<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden">, opens Figma in a new tab</span>
        </a>
        <a v-if="view.links.grid" class="fl-pl-btn" :href="view.links.grid" data-link="grid">Presets</a>
        <a v-if="view.links.editor" class="fl-pl-btn" :href="view.links.editor" data-link="editor">Open in the editor</a>
      </nav>
    </header>

    <section class="fl-ln-review__section" :aria-labelledby="`${id}-verdict`" data-fl-verdict>
      <h3 :id="`${id}-verdict`" class="fl-ln-review__subtitle">Verdict</h3>
      <p class="fl-ln-review__state" data-fl-verdict-state>{{ verdictText(view) }}</p>
      <template v-if="view.ref.imported">
        <div class="fl-pl-field">
          <label class="fl-pl-label" :for="`${id}-note`">Note <span class="fl-ln-muted">(optional)</span></label>
          <textarea :id="`${id}-note`" v-model="note" class="fl-pl-textarea" rows="2" maxlength="5000" placeholder="What needs changes, or why it is approved" data-field="note" data-focus="note" />
        </div>
        <div class="fl-ln-review__verdicts">
          <button
            type="button"
            class="fl-pl-btn fl-pl-btn--primary"
            :disabled="refusal !== null"
            :aria-disabled="review.busy ? 'true' : undefined"
            :aria-describedby="refusal !== null ? `${id}-ok-reason` : undefined"
            data-action="ok"
            data-focus="ok"
            @click="verdict('ok')"
          >
            Ok
          </button>
          <button type="button" class="fl-pl-btn" :aria-disabled="review.busy ? 'true' : undefined" data-action="needs-changes" data-focus="needs-changes" @click="verdict('review')">Needs changes</button>
          <p v-if="refusal !== null" :id="`${id}-ok-reason`" class="fl-ln-review__reason" data-fl-ok-reason>{{ refusal }}</p>
        </div>
      </template>
      <template v-else>
        <p class="fl-ln-review__hint">Import it from the site’s root with these commands; its review then starts at «To check».</p>
        <CommandList :commands="view.commands" :name="name" />
      </template>
    </section>

    <section class="fl-ln-review__section" :aria-labelledby="`${id}-problems`" data-fl-problems>
      <h3 :id="`${id}-problems`" class="fl-ln-review__subtitle" tabindex="-1" data-focus="problems">
        Problems <span class="fl-ln-muted" data-fl-problem-counts>{{ toFix }} to fix<template v-if="closed > 0"> · {{ closed }} closed</template></span>
      </h3>
      <div v-if="view.ref.imported" class="fl-ln-review__channels" data-fl-check>
        <button type="button" class="fl-pl-btn" :aria-disabled="review.busy ? 'true' : undefined" :aria-describedby="`${id}-check-hint`" data-action="check" data-focus="check" @click="check">Check automatically</button>
        <span class="fl-ln-muted" role="status" data-fl-measuring>{{ review.measuring === null ? '' : `Measuring at ${review.measuring} px…` }}</span>
      </div>
      <p v-if="view.ref.imported" :id="`${id}-check-hint`" class="fl-ln-review__hint">Measures this import as stored, its presets' edits included, against its Figma design at each version's width and between them, and records what it finds.</p>
      <p v-if="view.ref.imported && requested !== null" class="fl-ln-review__requested" data-fl-check-requested>
        {{ eventText(requested) }} <span class="fl-ln-muted">{{ whoOf(requested) }}, {{ formatWhen(requested.dateCreated) }}.</span> «Check automatically» measures the import as it is now.
      </p>
      <p v-if="groups.length === 0" class="fl-ln-review__hint" data-fl-no-problems>
        No problem is recorded.<template v-if="view.ref.imported"> «Check automatically» records the importer’s.</template> Add your own below.
      </p>
      <section v-for="group in groups" :key="group.key" class="fl-ln-review__group" :aria-labelledby="`${id}-group-${group.key}`" :data-target="group.key">
        <h4 :id="`${id}-group-${group.key}`" class="fl-ln-review__group-title">{{ group.label }} <span class="fl-ln-muted">({{ group.open.length }})</span></h4>
        <ol v-if="group.open.length > 0" class="fl-ln-review__problems">
          <ProblemItem v-for="problem in group.open" :key="problem.id" :problem="problem" :busy="review.busy" :targets="targets" @move="move(problem.id, $event)" @close="close(problem.id, $event)" />
        </ol>
        <details v-if="group.closed.length > 0" class="fl-ln-review__closed" data-fl-closed>
          <summary>{{ group.closed.length }} closed</summary>
          <ol class="fl-ln-review__problems">
            <ProblemItem v-for="problem in group.closed" :key="problem.id" :problem="problem" :targets="targets" />
          </ol>
        </details>
      </section>
    </section>

    <section v-if="view.brandEdits.length > 0" class="fl-ln-review__section" :aria-labelledby="`${id}-brand-edits`" data-fl-brand-edits>
      <h3 :id="`${id}-brand-edits`" class="fl-ln-review__subtitle">Brand edits <span class="fl-ln-muted">({{ view.brandEdits.length }})</span></h3>
      <p class="fl-ln-review__hint">The Brand draws these tokens of the Figma file otherwise since it was loaded. They are the site’s choice, not problems of the import: «Check automatically» measures the file’s values.</p>
      <ul class="fl-ln-review__edits">
        <li v-for="edit in view.brandEdits" :key="edit.key" :data-key="edit.key"><code>{{ edit.key }}</code> Figma {{ tokenValue(edit.figma) }} → Brand {{ tokenValue(edit.brand) }}</li>
      </ul>
    </section>

    <section class="fl-ln-review__section" :aria-labelledby="`${id}-add`">
      <h3 :id="`${id}-add`" class="fl-ln-review__subtitle">Add a problem</h3>
      <AddProblemForm :nodes="view.nodes" :breakpoints="view.breakpoints" :errors="review.problemErrors" :busy="review.busy" :targets="targets" @submit="add" />
    </section>

    <section class="fl-ln-review__section" :aria-labelledby="`${id}-deliver`" data-fl-channels>
      <h3 :id="`${id}-deliver`" class="fl-ln-review__subtitle">Hand over</h3>
      <div class="fl-ln-review__channels">
        <button type="button" class="fl-pl-btn" :aria-disabled="review.busy ? 'true' : undefined" data-action="copy-report" data-focus="copy-report" @click="copyReport">Copy report</button>
        <button
          v-if="figma !== null"
          type="button"
          class="fl-pl-btn"
          :disabled="figma.takes === 0"
          :aria-disabled="review.busy ? 'true' : undefined"
          :aria-describedby="figma.takes === 0 ? `${id}-figma-reason` : undefined"
          data-action="send-figma"
          data-focus="send-figma"
          @click="sendToFigma(false)"
        >
          Send to Figma ({{ figma.takes }})
        </button>
        <button
          v-if="figma !== null && (figma.resends ?? 0) > 0"
          type="button"
          class="fl-pl-btn"
          :aria-disabled="review.busy ? 'true' : undefined"
          :aria-describedby="`${id}-resend-hint`"
          data-action="resend-figma"
          data-focus="resend-figma"
          @click="sendToFigma(true)"
        >
          Send again ({{ figma.resends }})
        </button>
        <p v-if="figma !== null && figma.takes === 0" :id="`${id}-figma-reason`" class="fl-ln-review__reason">No open problem is fixed in Figma.</p>
      </div>
      <p class="fl-ln-review__hint">The report lists the problems to fix as Markdown, for Claude Code. With the Fields Library connector, Claude Code reads it and fixes them itself.</p>
      <p v-if="figma !== null && (figma.resends ?? 0) > 0" :id="`${id}-resend-hint`" class="fl-ln-review__hint">Send again posts the problems already sent in a new comment, for when the designer deleted the first one; the old comment stays in Figma.</p>
      <CopyFallback v-if="report !== null" :text="report" label="The review report" @close="report = null" />
    </section>

    <section class="fl-ln-review__section" :aria-labelledby="`${id}-history`" data-fl-history>
      <h3 :id="`${id}-history`" class="fl-ln-review__subtitle">History</h3>
      <p v-if="history.length === 0" class="fl-ln-review__hint">Nothing has happened to this item on the line yet.</p>
      <ol v-else class="fl-ln-review__history">
        <li v-for="event in history" :key="event.id" :data-event="event.type">
          <time v-if="event.dateCreated" class="fl-ln-muted" :datetime="event.dateCreated">{{ formatWhen(event.dateCreated) }}</time>
          <span>{{ eventText(event) }}</span>
          <span class="fl-ln-muted">{{ whoOf(event) }}</span>
        </li>
      </ol>
    </section>
  </section>
</template>

<style scoped>
.fl-ln-review {
  display: grid;
  gap: 1.5rem;
}

.fl-ln-review__header {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.75rem 1.25rem;
}

.fl-ln-review__title {
  margin: 0;
  font-size: 1.125rem;
  font-weight: 600;
}

.fl-ln-review__meta {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.75rem;
  margin: 0.375rem 0 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-ln-review__links {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
}

.fl-ln-review__section {
  display: grid;
  gap: 0.625rem;
  padding-top: 1.25rem;
  border-top: 1px solid var(--fl-ed-border);
}

.fl-ln-review__subtitle {
  margin: 0;
  font-size: 0.9375rem;
  font-weight: 600;
}

.fl-ln-review__subtitle:focus {
  outline: none;
}

.fl-ln-review__state,
.fl-ln-review__hint {
  margin: 0;
}

.fl-ln-review__hint {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-ln-review__verdicts,
.fl-ln-review__channels {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem 0.75rem;
}

.fl-ln-review__reason {
  margin: 0;
  color: var(--fl-ed-warning);
  font-size: 0.8125rem;
}

.fl-ln-review__requested {
  margin: 0;
  padding: 0.5rem 0.75rem;
  border-left: 3px solid var(--fl-ed-accent);
  background: var(--fl-ed-bg-subtle);
  font-size: 0.875rem;
}

.fl-ln-review__group {
  display: grid;
  gap: 0.5rem;
}

.fl-ln-review__group-title {
  margin: 0.25rem 0 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-ln-review__edits {
  margin: 0;
  padding-left: 1.25rem;
  display: grid;
  gap: 0.25rem;
}

.fl-ln-review__problems {
  display: grid;
  gap: 0.5rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-ln-review__closed > summary {
  margin-bottom: 0.5rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
  cursor: pointer;
}

.fl-ln-review__history {
  display: grid;
  gap: 0.375rem;
  margin: 0;
  padding: 0;
  font-size: 0.8125rem;
  list-style: none;
}

.fl-ln-review__history li {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 0.75rem;
}
</style>
