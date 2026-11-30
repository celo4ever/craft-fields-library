<script setup lang="ts">
/**
 * A text or number input that keeps its own draft (Q14): typing never writes through on each keystroke and
 * a store update never replaces what is being typed. The draft is committed on blur, on Enter, or — with
 * `live` — as soon as it is valid; Escape restores the last committed value. While the input has focus,
 * an outside change of `modelValue` does not overwrite the draft, so focus and caret are never lost.
 */
import { computed, ref, useId, watch } from 'vue';
import { useBootStore } from '../store/boot';

const props = withDefaults(
  defineProps<{
    modelValue: string;
    label: string;
    type?: 'text' | 'number' | 'search';
    placeholder?: string;
    disabled?: boolean;
    live?: boolean;
    validate?: ((value: string) => boolean) | null;
    showLabel?: boolean;
    min?: number;
    max?: number;
  }>(),
  { type: 'text', placeholder: '', disabled: false, live: false, validate: null, showLabel: true, min: undefined, max: undefined },
);
const emit = defineEmits<{ (event: 'commit', value: string): void; (event: 'draft', value: string): void }>();

const boot = useBootStore();
const id = useId();
const draft = ref(props.modelValue);
const focused = ref(false);
const invalid = ref(false);
const isDisabled = computed(() => props.disabled || !boot.canEdit);

watch(
  () => props.modelValue,
  (next) => {
    if (!focused.value) {
      draft.value = next;
      invalid.value = false;
    }
  },
);

/**
 * @pre none.
 * @post Returns true when value passes the validator (always, without one).
 */
function isValid(value: string): boolean {
  return props.validate === null || props.validate(value);
}

/**
 * @pre none.
 * @post Emits commit with the draft when it is valid and differs from modelValue; marks it invalid otherwise.
 */
function commit(): void {
  if (!isValid(draft.value)) {
    invalid.value = true;
    return;
  }
  invalid.value = false;
  if (draft.value !== props.modelValue) {
    emit('commit', draft.value);
  }
}

/**
 * @pre event comes from the input.
 * @post The draft holds the typed text; with live, a valid draft is committed at once.
 */
function onInput(event: Event): void {
  draft.value = (event.target as HTMLInputElement).value;
  emit('draft', draft.value);
  invalid.value = false;
  if (props.live && isValid(draft.value)) {
    commit();
  }
}

/**
 * @pre none.
 * @post Enter commits; Escape restores modelValue into the draft.
 */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Enter') {
    event.preventDefault();
    commit();
  } else if (event.key === 'Escape') {
    draft.value = props.modelValue;
    invalid.value = false;
  }
}

/**
 * @pre none.
 * @post The input is no longer focused and the draft is committed; an invalid draft reverts to modelValue.
 */
function onBlur(): void {
  focused.value = false;
  commit();
  if (invalid.value) {
    draft.value = props.modelValue;
    invalid.value = false;
  }
}
</script>

<template>
  <div class="fl-ci" data-widget="commitInput">
    <label :for="id" :class="showLabel ? 'fl-ci__label' : 'fl-ci__sr'">{{ label }}</label>
    <input
      :id="id"
      class="fl-ci__input"
      :class="{ 'is-invalid': invalid }"
      :type="type"
      :value="draft"
      :placeholder="placeholder"
      :disabled="isDisabled"
      :aria-invalid="invalid ? 'true' : undefined"
      :min="min"
      :max="max"
      @focus="focused = true"
      @blur="onBlur"
      @input="onInput"
      @keydown="onKeydown"
    />
  </div>
</template>

<style scoped>
.fl-ci {
  display: grid;
  gap: 4px;
}

.fl-ci__label {
  font-size: 12px;
  font-weight: 600;
}

.fl-ci__sr {
  position: absolute;
  width: 1px;
  height: 1px;
  margin: -1px;
  overflow: hidden;
  clip: rect(0 0 0 0);
  white-space: nowrap;
}

.fl-ci__input {
  min-height: var(--fl-ed-control-height);
  padding: 0 8px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 12px;
}

.fl-ci__input.is-invalid {
  border-color: var(--fl-ed-error);
}

.fl-ci__input:focus-visible {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-ci__input:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}
</style>
