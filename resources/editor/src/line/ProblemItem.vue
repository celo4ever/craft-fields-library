<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import './line.css';
import '../presets/ui/controls.css';
import TargetHelp from './TargetHelp.vue';
import { TARGETS, formatWhen, isUnresolved } from './board';
import type { LineProblem, ProblemTarget } from './types';
import SelectMenu from '../presets/ui/SelectMenu.vue';

/**
 * One problem of an import (docs/figma/ASSEMBLY-LINE.md §2, §7), in plain words first: its severity, status and id;
 * what is wrong and what to do, in the user guide's words for its code (`plain`), else its message and fix as written
 * (a person's); where it is (the element and the breakpoint); then, folded under Details for the plugin's makers, its
 * code, its source, its element's id and the importer's own message and fix (a paragraph per line, as the importer
 * joins the findings of one problem). Then the links to its Figma layer and to the preset editor on its element, and,
 * while it is to fix, the actions: move it to another target, resolve it, dismiss it. Every control carries a
 * `data-focus` key, so the page can keep the focus after an action re-renders the list.
 */
// editorLink: false in the editor's own Review tab, which is already on the element; targets: those the site offers
// (the problem's own kept, so a problem the site no longer offers shows where it is).
const props = withDefaults(defineProps<{ problem: LineProblem; busy?: boolean; editorLink?: boolean; targets?: ReadonlyArray<ProblemTarget> }>(), {
  busy: false,
  editorLink: true,
  targets: () => ['figma', 'preset', 'importer'],
});

const emit = defineEmits<{ move: [target: ProblemTarget]; close: [status: 'resolved' | 'dismissed'] }>();

const id = `fl-ln-problem-${useId()}`;
const target = ref<ProblemTarget>(props.problem.target);
watch(
  () => props.problem.target,
  (value) => {
    target.value = value;
  },
);

const open = computed(() => isUnresolved(props.problem));
const choices = computed(() => TARGETS.filter((entry) => props.targets.includes(entry.key) || entry.key === props.problem.target));
const lines = computed(() => props.problem.message.split('\n').filter((line) => line.trim() !== ''));
const fixes = computed(() => (props.problem.fix ?? '').split('\n').filter((line) => line.trim() !== ''));
/** What to do: the guide's, else the problem's own fix. */
const toDo = computed(() => (props.problem.plain?.fix != null ? [props.problem.plain.fix] : fixes.value));

/**
 * @pre text is a guide text, whose code spans are between backticks.
 * @post Returns its runs in order, each marked code or not, so the template draws a code span with no HTML of its own.
 */
function runs(text: string): Array<{ code: boolean; text: string }> {
  return text.split('`').map((part, index) => ({ code: index % 2 === 1, text: part })).filter((run) => run.text !== '');
}
const closedText = computed(() => {
  const when = formatWhen(props.problem.resolvedAt);
  return `${props.problem.status === 'resolved' ? 'Resolved' : 'Dismissed'}${when === '' ? '' : ` on ${when}`}.`;
});
const key = (action: string): string => `problem-${props.problem.id}-${action}`;
const where = computed(() => {
  const problem = props.problem;
  const element = problem.cmsNode === null ? 'the whole component' : (problem.nodeLabel ?? problem.cmsNode);
  return `Where: ${[element, ...(problem.breakpoint === null ? [] : [problem.breakpoint])].join(' · ')}`;
});
const technical = computed(() => {
  const problem = props.problem;
  return [`Source: ${problem.source}`, ...(problem.cmsNode === null ? [] : [`Element: ${problem.cmsNode}`])].join(' · ');
});
</script>

<template>
  <li class="fl-ln-problem" :class="{ 'is-closed': !open }" :data-problem="problem.id" :data-status="problem.status" :aria-labelledby="`${id}-title`">
    <p :id="`${id}-title`" class="fl-ln-problem__title">
      <span v-if="problem.severity" class="fl-pl-badge" :class="problem.severity === 'error' ? 'fl-ln-problem__severity--error' : ''">{{ problem.severity }}</span>
      <span class="fl-pl-badge" :class="open ? 'fl-pl-badge--open' : 'fl-pl-badge--resolved'">{{ problem.status }}</span>
      <span class="fl-ln-problem__id">#{{ problem.id }}</span>
    </p>
    <div class="fl-ln-problem__message" data-fl-problem-what>
      <p v-if="problem.plain !== null">
        <template v-for="(run, i) in runs(problem.plain.what)" :key="i"><code v-if="run.code">{{ run.text }}</code><template v-else>{{ run.text }}</template></template>
      </p>
      <template v-else>
        <p v-for="(line, i) in lines" :key="i">{{ line }}</p>
      </template>
    </div>
    <p class="fl-ln-problem__where">{{ where }}</p>
    <div v-if="toDo.length > 0" class="fl-ln-problem__fix" data-fl-problem-todo>
      <p v-for="(line, i) in toDo" :key="i">
        <strong>What to do:</strong> <template v-for="(run, j) in runs(line)" :key="j"><code v-if="run.code">{{ run.text }}</code><template v-else>{{ run.text }}</template></template>
      </p>
    </div>
    <details v-if="problem.plain !== null || problem.code !== null" class="fl-ln-problem__details" data-fl-problem-details>
      <summary>Details<span class="fl-pl-visually-hidden"> of problem #{{ problem.id }}</span></summary>
      <p class="fl-ln-problem__technical"><code class="fl-ln-problem__code">{{ problem.code ?? problem.source }}</code> · {{ technical }}</p>
      <template v-if="problem.plain !== null">
        <p v-for="(line, i) in lines" :key="`m${i}`">{{ line }}</p>
        <p v-for="(line, i) in fixes" :key="`f${i}`"><strong>Fix:</strong> {{ line }}</p>
      </template>
    </details>
    <p v-if="problem.figmaUrl || (editorLink && problem.editorUrl)" class="fl-ln-problem__links">
      <a v-if="problem.figmaUrl" class="fl-pl-link" :href="problem.figmaUrl" target="_blank" rel="noopener" data-link="figma-layer">
        Figma layer<span aria-hidden="true"> ↗</span><span class="fl-pl-visually-hidden"> of problem #{{ problem.id }}, opens Figma in a new tab</span>
      </a>
      <a v-if="editorLink && problem.editorUrl" class="fl-pl-link" :href="problem.editorUrl" data-link="editor">
        Open in the editor<span class="fl-pl-visually-hidden"> on the element of problem #{{ problem.id }}</span>
      </a>
    </p>
    <div v-if="open" class="fl-ln-problem__actions">
      <label :id="`${id}-target-label`" class="fl-ln-problem__label" :for="`${id}-target`">Fixed in<span class="fl-pl-visually-hidden"> (problem #{{ problem.id }})</span></label>
      <TargetHelp :targets="targets" />
      <SelectMenu
        :id="`${id}-target`"
        class="fl-ln-problem__target"
        compact
        :model-value="target"
        :options="choices.map((entry) => ({ value: entry.key, label: entry.place[0]!.toUpperCase() + entry.place.slice(1) }))"
        :labelledby="`${id}-target-label`"
        :data-focus="key('target')"
        data-field="target"
        @update:model-value="target = ($event ?? target) as typeof target"
      />
      <button
        type="button"
        class="fl-pl-btn fl-pl-btn--small"
        :disabled="target === problem.target"
        :aria-disabled="busy ? 'true' : undefined"
        :data-focus="key('move')"
        data-action="move"
        @click="!busy && emit('move', target)"
      >
        Move<span class="fl-pl-visually-hidden"> problem #{{ problem.id }}</span>
      </button>
      <span class="fl-ln-problem__spacer" />
      <button type="button" class="fl-pl-btn fl-pl-btn--small" :aria-disabled="busy ? 'true' : undefined" :data-focus="key('resolve')" data-action="resolve" @click="!busy && emit('close', 'resolved')">
        Resolve<span class="fl-pl-visually-hidden"> problem #{{ problem.id }}</span>
      </button>
      <button type="button" class="fl-pl-btn fl-pl-btn--small fl-pl-btn--quiet" :aria-disabled="busy ? 'true' : undefined" :data-focus="key('dismiss')" data-action="dismiss" @click="!busy && emit('close', 'dismissed')">
        Dismiss<span class="fl-pl-visually-hidden"> problem #{{ problem.id }}</span>
      </button>
    </div>
    <p v-else class="fl-ln-problem__closed">{{ closedText }}</p>
  </li>
</template>

<style scoped>
.fl-ln-problem {
  display: grid;
  gap: 0.375rem;
  padding: 0.75rem 0.875rem;
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
}

.fl-ln-problem.is-closed {
  background: var(--fl-ed-bg-subtle);
}

.fl-ln-problem p {
  margin: 0;
}

.fl-ln-problem__title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
}

.fl-ln-problem__code {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-ln-problem__severity--error {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-ln-problem__id {
  margin-left: auto;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
  font-variant-numeric: tabular-nums;
}

.fl-ln-problem__message,
.fl-ln-problem__fix {
  display: grid;
  gap: 0.25rem;
}

.fl-ln-problem__fix {
  color: var(--fl-ed-fg-muted);
}

.fl-ln-problem__where {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-ln-problem code {
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
}

/* The makers' view of a problem: its code, its source and element id, and the importer's own words. */
.fl-ln-problem__details {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-ln-problem__details > summary {
  width: fit-content;
  cursor: pointer;
}

.fl-ln-problem__details > p {
  margin-top: 0.25rem;
}

.fl-ln-problem__links {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 0.875rem;
  font-size: 0.8125rem;
}

.fl-ln-problem__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
  padding-top: 0.25rem;
}

.fl-ln-problem__label {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-ln-problem__target {
  width: auto;
}

.fl-ln-problem__spacer {
  flex: 1 1 auto;
}

.fl-ln-problem__closed {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}
</style>
