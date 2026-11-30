<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue';
import '../presets/ui/controls.css';
import { splitErrors } from '../presets/errors';
import TargetHelp from './TargetHelp.vue';
import { TARGETS } from './board';
import type { ApiMessage } from '../types/api';
import type { LineProblemInput, ProblemTarget } from './types';
import SelectMenu from '../presets/ui/SelectMenu.vue';

/**
 * «Add a problem» (docs/figma/ASSEMBLY-LINE.md §2, §7): a person's note on an import, what is wrong and where it is
 * fixed, optionally on one of the component's elements and at one breakpoint. It emits `submit`; the page sends it
 * and hands back the refusal's errors, shown at their fields. The message clears once the problem is added. In the
 * editor's Review tab (§9.27) the element is the selection (`element`, shown by name instead of a choice) and the
 * breakpoint starts at, and follows, the previewed one (`breakpointValue`), still changeable.
 */
const props = withDefaults(
  defineProps<{
    nodes: ReadonlyArray<{ id: string; label: string }>;
    breakpoints: ReadonlyArray<string>;
    errors?: ReadonlyArray<ApiMessage>;
    busy?: boolean;
    /** The element the problem is on when the page names it (null: the whole component); undefined offers a choice. */
    element?: { readonly id: string | null; readonly label: string };
    /** The breakpoint the form starts at and follows ('' for every breakpoint). */
    breakpointValue?: string;
    submitLabel?: string;
    /** The targets the site offers. */
    targets?: ReadonlyArray<ProblemTarget>;
  }>(),
  { errors: () => [], busy: false, element: undefined, breakpointValue: '', submitLabel: 'Add problem', targets: () => ['figma', 'preset', 'importer'] },
);

const emit = defineEmits<{ submit: [input: LineProblemInput, done: (added: boolean) => void] }>();

const id = `fl-ln-add-${useId()}`;
const message = ref('');
const target = ref<ProblemTarget>('figma');
const node = ref(props.element?.id ?? '');
const breakpoint = ref(props.breakpointValue);
watch(
  () => props.element?.id,
  (next) => {
    if (props.element !== undefined) {
      node.value = next ?? '';
    }
  },
);
watch(
  () => props.breakpointValue,
  (next) => {
    breakpoint.value = next;
  },
);

const fieldErrors = computed(() => splitErrors(props.errors, ['message', 'target', 'node', 'breakpoint']));

/**
 * @pre none.
 * @post Emits submit with the trimmed message, the target and the node and breakpoint when chosen; once the page
 *       says it was added, the message clears.
 */
function submit(): void {
  if (props.busy) {
    return;
  }
  emit(
    'submit',
    { message: message.value.trim(), target: target.value, node: node.value === '' ? null : node.value, breakpoint: breakpoint.value === '' ? null : breakpoint.value },
    (added) => {
      if (added) {
        message.value = '';
      }
    },
  );
}
</script>

<template>
  <form class="fl-ln-add" novalidate data-fl-add-problem @submit.prevent="submit">
    <div class="fl-pl-field">
      <label class="fl-pl-label" :for="`${id}-message`">What is wrong</label>
      <textarea
        :id="`${id}-message`"
        v-model="message"
        class="fl-pl-textarea"
        rows="3"
        maxlength="5000"
        required
        :aria-invalid="fieldErrors.message.length > 0 ? 'true' : undefined"
        :aria-describedby="fieldErrors.message.length > 0 ? `${id}-message-error` : undefined"
        data-field="message"
        data-focus="add-message"
      />
      <p v-if="fieldErrors.message.length > 0" :id="`${id}-message-error`" class="fl-pl-error">{{ fieldErrors.message.join(' ') }}</p>
    </div>
    <div class="fl-ln-add__row">
      <div class="fl-pl-field">
        <span class="fl-ln-add__label">
          <label :id="`${id}-target-label`" class="fl-pl-label" :for="`${id}-target`">Fixed in</label>
          <TargetHelp :targets="targets" />
        </span>
        <SelectMenu
          :id="`${id}-target`"
          :model-value="target"
          :options="TARGETS.filter((t) => targets.includes(t.key)).map((entry) => ({ value: entry.key, label: entry.place[0]!.toUpperCase() + entry.place.slice(1) }))"
          :labelledby="`${id}-target-label`"
          :invalid="fieldErrors.target.length > 0"
          data-field="target"
          @update:model-value="target = ($event ?? target) as typeof target"
        />
        <p v-if="fieldErrors.target.length > 0" class="fl-pl-error">{{ fieldErrors.target.join(' ') }}</p>
      </div>
      <div v-if="element !== undefined" class="fl-pl-field" data-fl-add-element>
        <span class="fl-pl-label" :id="`${id}-element`">Element</span>
        <p class="fl-ln-add__element" :aria-labelledby="`${id}-element`">{{ element.id === null ? 'The whole component' : `${element.label} (${element.id})` }}</p>
        <p v-if="fieldErrors.node.length > 0" class="fl-pl-error">{{ fieldErrors.node.join(' ') }}</p>
      </div>
      <div v-else-if="nodes.length > 0" class="fl-pl-field">
        <label :id="`${id}-node-label`" class="fl-pl-label" :for="`${id}-node`">Element</label>
        <SelectMenu
          :id="`${id}-node`"
          :model-value="node === '' ? null : node"
          :options="nodes.map((entry) => ({ value: entry.id, label: entry.label, detail: entry.id }))"
          empty-label="The whole component"
          :labelledby="`${id}-node-label`"
          :invalid="fieldErrors.node.length > 0"
          data-field="node"
          @update:model-value="node = $event ?? ''"
        />
        <p v-if="fieldErrors.node.length > 0" class="fl-pl-error">{{ fieldErrors.node.join(' ') }}</p>
      </div>
      <div class="fl-pl-field">
        <label :id="`${id}-breakpoint-label`" class="fl-pl-label" :for="`${id}-breakpoint`">Breakpoint</label>
        <SelectMenu
          :id="`${id}-breakpoint`"
          :model-value="breakpoint === '' ? null : breakpoint"
          :options="breakpoints.map((entry) => ({ value: entry, label: entry }))"
          empty-label="Every breakpoint"
          :labelledby="`${id}-breakpoint-label`"
          :invalid="fieldErrors.breakpoint.length > 0"
          data-field="breakpoint"
          @update:model-value="breakpoint = $event ?? ''"
        />
        <p v-if="fieldErrors.breakpoint.length > 0" class="fl-pl-error">{{ fieldErrors.breakpoint.join(' ') }}</p>
      </div>
    </div>
    <p v-if="fieldErrors.other.length > 0" class="fl-pl-error" role="alert">{{ fieldErrors.other.join(' ') }}</p>
    <button type="submit" class="fl-pl-btn" :aria-disabled="busy ? 'true' : undefined" data-action="add-problem" data-focus="add-problem">{{ submitLabel }}</button>
  </form>
</template>

<style scoped>
.fl-ln-add {
  display: grid;
  gap: 0.25rem;
}

.fl-ln-add__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(100%, 12rem), 1fr));
  gap: 0 0.75rem;
}

/* The row's fields line up: each keeps its margin and its label and control at their own height. */
.fl-ln-add__row > .fl-pl-field {
  align-content: start;
  margin-bottom: 0.875rem;
}

.fl-ln-add > .fl-pl-btn {
  justify-self: start;
}

.fl-ln-add__label {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
}

.fl-ln-add__label > .fl-pl-label {
  margin-bottom: 0;
}

.fl-ln-add__element {
  margin: 0;
  min-height: 2rem;
  display: flex;
  align-items: center;
  overflow-wrap: anywhere;
}
</style>
