<script setup lang="ts">
/**
 * "Activates on" (P9, P10): the choice of a tab shared by several states, as a segmented strip, one button per
 * state with its `display.stateTriggers` label (This element | The item | The component). The pressed button
 * is the edit state; picking another emits `choose`, and the panel moves the node's values with it. Disabled
 * in read-only mode, where it still shows which state the node's values use. An information button opens
 * the help (StateChoiceHelp): a small animation of each choice; Escape closes it.
 */
import { computed, ref, useId } from 'vue';
import StateChoiceHelp from './StateChoiceHelp.vue';
import { helpScenes } from './stateHelp';
import type { StateChoice } from '../store/editState';

const props = defineProps<{ choices: ReadonlyArray<StateChoice>; value: string; disabled: boolean }>();
const emit = defineEmits<{ choose: [state: string] }>();

const id = useId();
const labelId = `fl-state-choice-${id}`;
const helpId = `fl-state-help-${id}`;
const helpOpen = ref(false);
const scenes = computed(() => helpScenes(props.choices, props.value));
</script>

<template>
  <div class="fl-choice" data-fl-state-choice>
    <span class="fl-choice__label">
      <span :id="labelId">Activates on</span>
      <button
        v-if="scenes.length > 0"
        type="button"
        class="fl-choice__info"
        :aria-expanded="helpOpen"
        :aria-controls="helpId"
        aria-label="What the choices do"
        title="What the choices do"
        data-fl-state-help-toggle
        @click="helpOpen = !helpOpen"
        @keydown.esc="helpOpen = false"
      >
        i
      </button>
    </span>
    <div class="fl-choice__strip" role="group" :aria-labelledby="labelId">
      <button
        v-for="choice in choices"
        :key="choice.state"
        type="button"
        class="fl-choice__option"
        :aria-pressed="choice.state === value"
        :disabled="disabled"
        :title="`These values apply while the pointer is over ${choice.label.toLowerCase()}`"
        :data-choice="choice.state"
        @click="choice.state !== value && emit('choose', choice.state)"
      >
        {{ choice.label }}
      </button>
    </div>
    <StateChoiceHelp v-if="helpOpen && scenes.length > 0" :id="helpId" :scenes="scenes" @keydown.esc="helpOpen = false" />
  </div>
</template>

<style scoped>
.fl-choice {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.25rem 0.5rem;
}

.fl-choice__label {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  font-weight: 600;
}

.fl-choice__info {
  display: inline-grid;
  place-items: center;
  width: 0.875rem;
  height: 0.875rem;
  padding: 0;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 50%;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.5625rem;
  font-weight: 700;
  font-style: italic;
  line-height: 1;
  cursor: pointer;
}

.fl-choice__info:hover,
.fl-choice__info[aria-expanded='true'] {
  border-color: var(--fl-ed-accent);
  color: var(--fl-ed-accent);
}

.fl-choice__info:focus-visible {
  outline: 2px solid var(--fl-ed-focus-ring);
  outline-offset: 1px;
}

/* Three choices (This element | The item | The component, P10) need the row: the label then goes above. */
.fl-choice__strip {
  display: flex;
  flex: 1 1 16rem;
  min-width: 0;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  overflow: hidden;
}

.fl-choice__option {
  flex: 1 1 0;
  min-width: 0;
  min-height: 1.5rem;
  padding: 0 0.5rem;
  border: 0;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.6875rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.fl-choice__option + .fl-choice__option {
  border-left: 1px solid var(--fl-ed-border-strong);
}

.fl-choice__option:hover:not(:disabled, [aria-pressed='true']) {
  color: var(--fl-ed-fg);
}

.fl-choice__option[aria-pressed='true'] {
  background: color-mix(in srgb, var(--fl-ed-accent) 12%, var(--fl-ed-bg));
  color: var(--fl-ed-accent-fg);
  font-weight: 600;
}

.fl-choice__option:disabled {
  cursor: not-allowed;
}

.fl-choice__option:disabled:not([aria-pressed='true']) {
  opacity: 0.55;
}
</style>
