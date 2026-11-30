<script setup lang="ts">
/**
 * The Advanced box [owner §0.1.2] (E44, E46, E47, N15, P7, P9): edits the node's `extra` class tokens through
 * `setExtra` (typing coalesces into one undo entry), suggests registry classes (with any `md:`/`hover:`
 * prefix typed) and, inside `var(`, brand custom properties, and flags the tokens a structured group
 * already covers (`extraConflicts`) with a remove action. Each edit state shows its part of the list
 * (stateExtra.ts): Base the tokens with no state, a state its tokens written without the state's registry
 * prefix (`hover:`, `group-hover/fl:` for The component); editing one part keeps the others.
 */
import { computed, nextTick, ref, useId, watch } from 'vue';
import {
  type Suggestion,
  type SuggestTrigger,
  acceptSuggestion,
  classVocabulary,
  detectTrigger,
  filterClasses,
  filterTokens,
  triggerAtCursor,
} from './autocomplete';
import { caretBox } from './caret';
import { baseTokens, extraTokensAt, hasState, replaceTabTokens } from './stateExtra';
import { setExtra } from '../commands';
import { splitTokens } from '../core/compile';
import { extraConflicts, hasStateVariant } from '../core/extraConflicts';
import type { StyleNode } from '../core/types';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { groupLabel, scopeLabel } from '../widgets';

const props = withDefaults(defineProps<{ nodeId: string; disabled: boolean; state?: string | null }>(), { state: null });

const boot = useBootStore();
const editor = useEditorStore();
const id = useId();
const listId = `${id}-suggestions`;

const nodeSettings = computed(() => {
  const settings = editor.settings;
  return settings !== null && Object.hasOwn(settings.nodes, props.nodeId) ? settings.nodes[props.nodeId] : undefined;
});
const stored = computed(() => nodeSettings.value?.extra ?? '');
const shown = computed(() => (props.state === null ? baseTokens(stored.value, boot.registry) : extraTokensAt(stored.value, props.state, boot.registry)).join(' '));
const text = ref(shown.value);
const stateDef = computed(() => (props.state === null ? null : (boot.registry.states.find((st) => st.key === props.state) ?? null)));
const stateName = computed(() => (props.state === null ? null : (stateDef.value?.label ?? props.state).toLowerCase()));
const statePrefix = computed(() => stateDef.value?.prefix ?? `${props.state ?? ''}:`);
const focused = ref(false);
const textarea = ref<HTMLTextAreaElement | null>(null);
const list = ref<HTMLElement | null>(null);

const trigger = ref<SuggestTrigger | null>(null);
const items = ref<Suggestion[]>([]);
const active = ref(0);
const position = ref<{ top: number; left: number }>({ top: 0, left: 0 });

const vocabulary = computed(() => classVocabulary(boot.registry, boot.display));
const conflicts = computed(() =>
  extraConflicts(stored.value, (nodeSettings.value ?? {}) as StyleNode, boot.registry).filter((conflict) =>
    props.state === null ? !hasState(conflict.token, boot.registry) : hasStateVariant(conflict.token, props.state, boot.registry),
  ),
);
const open = computed(() => items.value.length > 0 && trigger.value !== null);

watch(shown, (value) => {
  if (!focused.value) {
    text.value = value;
  }
});

watch(
  () => [props.nodeId, props.state],
  () => {
    text.value = shown.value;
    close();
  },
);

/**
 * @pre none.
 * @post The suggestion list is closed.
 */
function close(): void {
  trigger.value = null;
  items.value = [];
  active.value = 0;
}

/**
 * @pre none.
 * @post The node's extra is the box text (normalized by setExtra); a no-op change records nothing.
 */
function commit(): void {
  if (props.disabled) {
    return;
  }
  editor.execute(setExtra(props.nodeId, replaceTabTokens(stored.value, props.state, splitTokens(text.value), boot.registry)));
}

/**
 * @pre the textarea is mounted.
 * @post The list sits under the caret line, or above it when there is no room below in the viewport.
 */
async function place(): Promise<void> {
  const el = textarea.value;
  if (el === null) {
    return;
  }
  await nextTick();
  const caret = caretBox(el, el.selectionStart ?? 0);
  const top = el.offsetTop + caret.top + caret.height + 3;
  const height = list.value?.offsetHeight ?? 0;
  const rect = el.getBoundingClientRect();
  const view = el.ownerDocument.defaultView;
  const below = (view?.innerHeight ?? Infinity) - (rect.top + caret.top + caret.height);
  const up = height > 0 && below < height + 8 && rect.top + caret.top - height - 8 > 0;
  position.value = { top: up ? el.offsetTop + caret.top - height - 3 : top, left: el.offsetLeft + Math.max(0, caret.left) };
}

/**
 * @pre none.
 * @post Opens the list for next (classes or brand tokens), or closes it when nothing matches.
 */
function suggest(next: SuggestTrigger | null): void {
  if (next === null || props.disabled) {
    close();
    return;
  }
  const found = next.kind === 'token' ? filterTokens(boot.brand.vars, next.query) : filterClasses(vocabulary.value, next.query, next.prefix);
  if (found.length === 0) {
    close();
    return;
  }
  trigger.value = next;
  items.value = found;
  active.value = 0;
  void place();
}

/**
 * @pre event comes from the textarea.
 * @post The text is committed and the suggestions follow the token being typed.
 */
function onInput(event: Event): void {
  const el = event.target as HTMLTextAreaElement;
  text.value = el.value;
  commit();
  suggest(detectTrigger(el.value, el.selectionStart ?? el.value.length));
}

/**
 * @pre none.
 * @post Suggestions for the whole token under the cursor (E47).
 */
function syncFromCursor(): void {
  const el = textarea.value;
  if (el === null) {
    return;
  }
  suggest(triggerAtCursor(el.value, el.selectionStart ?? 0));
}

/**
 * @pre trigger is set.
 * @post suggestion is spliced into the text at the trigger, committed, and the caret placed after it.
 */
async function accept(suggestion: Suggestion): Promise<void> {
  const at = trigger.value;
  const el = textarea.value;
  if (at === null || el === null) {
    return;
  }
  const result = acceptSuggestion(text.value, at, suggestion);
  text.value = result.text;
  el.value = result.text;
  close();
  commit();
  await nextTick();
  el.focus();
  el.setSelectionRange(result.caret, result.caret);
}

/**
 * @pre event comes from the textarea.
 * @post While the list is open: Up/Down move, Enter/Tab accept, Escape closes (E47); other keys type.
 */
function onKeydown(event: KeyboardEvent): void {
  if (!open.value) {
    return;
  }
  if (event.key === 'ArrowDown') {
    event.preventDefault();
    active.value = Math.min(active.value + 1, items.value.length - 1);
  } else if (event.key === 'ArrowUp') {
    event.preventDefault();
    active.value = Math.max(active.value - 1, 0);
  } else if (event.key === 'Enter' || event.key === 'Tab') {
    event.preventDefault();
    const chosen = items.value[active.value];
    if (chosen !== undefined) {
      void accept(chosen);
    }
  } else if (event.key === 'Escape') {
    event.preventDefault();
    event.stopPropagation();
    close();
  }
}

/**
 * @pre event comes from the textarea.
 * @post With the list closed, moving the caret with the arrows, Home or End suggests for its token.
 */
function onKeyup(event: KeyboardEvent): void {
  if (!open.value && ['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) {
    syncFromCursor();
  }
}

/**
 * @pre none.
 * @post The list is closed and the text shows the stored (normalized) part of the tab again.
 */
function onBlur(): void {
  focused.value = false;
  close();
  text.value = shown.value;
}

/**
 * @pre token is one of the stored extra tokens.
 * @post extra no longer holds token.
 */
function remove(token: string): void {
  editor.execute(setExtra(props.nodeId, splitTokens(stored.value).filter((item) => item !== token)));
}
</script>

<template>
  <div class="fl-adv" data-fl-advanced>
    <label class="fl-adv__label" :for="id">{{ stateName === null ? 'Extra classes' : `Extra ${stateName} classes` }}</label>
    <p v-if="stateName === null" :id="`${id}-help`" class="fl-adv__help">
      Classes added after this element's settings. Prefix them for a breakpoint, e.g. <code>md:</code>; hover classes go in the Hover tab.
    </p>
    <p v-else :id="`${id}-help`" class="fl-adv__help" data-fl-state-help>
      Classes applied on {{ stateName }}, written without <code>{{ statePrefix }}</code>, e.g. <code>shadow-xl</code> or <code>md:scale-110</code>.
    </p>
    <div class="fl-adv__field">
      <textarea
        :id="id"
        ref="textarea"
        class="fl-adv__input"
        :value="text"
        rows="3"
        spellcheck="false"
        autocomplete="off"
        autocapitalize="off"
        :readonly="disabled"
        :aria-readonly="disabled"
        :aria-describedby="`${id}-help`"
        aria-autocomplete="list"
        :aria-controls="listId"
        :aria-activedescendant="open ? `${listId}-${active}` : undefined"
        @input="onInput"
        @keydown="onKeydown"
        @keyup="onKeyup"
        @click="syncFromCursor"
        @focus="focused = true"
        @blur="onBlur"
      />
      <ul
        v-show="open"
        :id="listId"
        ref="list"
        class="fl-adv__list"
        role="listbox"
        aria-label="Suggestions"
        :style="{ top: `${position.top}px`, left: `${position.left}px` }"
      >
        <li
          v-for="(item, index) in items"
          :id="`${listId}-${index}`"
          :key="item.insert"
          class="fl-adv__option"
          :class="{ 'is-active': index === active }"
          role="option"
          :aria-selected="index === active"
          @mousedown.prevent="accept(item)"
          @mouseenter="active = index"
        >
          <span class="fl-adv__name">{{ item.label }}</span>
          <span class="fl-adv__detail">{{ item.detail }}</span>
        </li>
      </ul>
    </div>

    <div v-if="conflicts.length > 0" class="fl-adv__conflicts" role="status" data-fl-conflicts>
      <p class="fl-adv__conflicts-title">Already set by a control above:</p>
      <ul class="fl-adv__conflict-list">
        <li v-for="conflict in conflicts" :key="conflict.token" class="fl-adv__conflict">
          <code>{{ conflict.token }}</code>
          <span class="fl-adv__conflict-where">{{ groupLabel(conflict.group, boot.registry, boot.display) }} · {{ scopeLabel(conflict.key, boot.registry) }}</span>
          <button v-if="!disabled" type="button" class="fl-adv__remove" :aria-label="`Remove ${conflict.token}`" @click="remove(conflict.token)">
            Remove
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.fl-adv {
  display: grid;
  gap: 0.375rem;
}

.fl-adv__label {
  font-size: 0.75rem;
  font-weight: 600;
}

.fl-adv__help {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-adv__help code {
  font-family: var(--fl-ed-font-mono);
}

.fl-adv__field {
  position: relative;
}

.fl-adv__input {
  display: block;
  width: 100%;
  min-height: 4.5rem;
  padding: 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
  line-height: 1.5;
  resize: vertical;
  box-sizing: border-box;
}

.fl-adv__input[readonly] {
  background: var(--fl-ed-bg-subtle);
  color: var(--fl-ed-fg-muted);
}

.fl-adv__list {
  position: absolute;
  z-index: 20;
  min-width: 14rem;
  max-width: 20rem;
  max-height: 14rem;
  margin: 0;
  padding: 0.25rem 0;
  overflow-y: auto;
  list-style: none;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow);
}

.fl-adv__option {
  display: flex;
  justify-content: space-between;
  gap: 0.75rem;
  padding: 0.25rem 0.625rem;
  font-size: 0.75rem;
  cursor: pointer;
}

.fl-adv__option.is-active {
  background: var(--fl-ed-bg-muted);
}

.fl-adv__name {
  font-family: var(--fl-ed-font-mono);
  overflow-wrap: anywhere;
}

.fl-adv__detail {
  flex: none;
  max-width: 45%;
  overflow: hidden;
  color: var(--fl-ed-fg-muted);
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-adv__conflicts {
  padding: 0.5rem 0.625rem;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-fg);
  font-size: 0.75rem;
}

.fl-adv__conflicts-title {
  margin: 0 0 0.25rem;
  color: var(--fl-ed-warning);
  font-weight: 600;
}

.fl-adv__conflict-list {
  display: grid;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-adv__conflict {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.375rem;
}

.fl-adv__conflict code {
  font-family: var(--fl-ed-font-mono);
}

.fl-adv__conflict-where {
  flex: 1 1 auto;
  color: var(--fl-ed-fg-muted);
}

.fl-adv__remove {
  padding: 0 0.375rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  cursor: pointer;
}
</style>
