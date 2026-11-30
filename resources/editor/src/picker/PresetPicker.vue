<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId } from 'vue';
import PresetThumb from '../presets/ui/PresetThumb.vue';
import { buildUrl } from '../api/http';
import { choiceGroups, fallbackOption, flatChoices, labelFor } from './choices';
import type { PickerChoice, PickerData } from './types';

/**
 * The PresetField thumbnail combobox (§7.5, E94, Q28), in front of the field's native select, which stays
 * the form value: picking a row sets the select's value and dispatches `input` and `change`, so Craft
 * sees the change; a change made to the select from outside shows here too.
 * - Trigger: the current preset's thumbnail, name and variant; Enter, Space, ArrowDown or ArrowUp open.
 * - Popup: a search box (WAI-ARIA combobox with `aria-activedescendant`) over a listbox grouped by variant;
 *   ArrowUp/ArrowDown move, Enter picks, Escape closes and refocuses the trigger, Tab or a press outside
 *   closes. Thumbnails (`GET preview/<uid>`) load on the first open, only for users who may see them.
 * - Disabled when the select is (static and revision views).
 */
const props = defineProps<{ data: PickerData; select: HTMLSelectElement }>();

const uid = useId();
const listId = `fl-pp-list-${uid}`;
const value = ref(props.select.value);
const open = ref(false);
const query = ref('');
const active = ref(0);
const seen = ref(false);
const disabled = ref(props.select.disabled);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const search = ref<HTMLInputElement | null>(null);
const list = ref<HTMLElement | null>(null);

const groups = computed(() => choiceGroups(props.data, value.value, query.value));
const rows = computed(() => flatChoices(groups.value));
const current = computed(() => props.data.options.find((option) => option.uid === value.value) ?? (value.value === '' ? fallbackOption(props.data) : null));
const label = computed(() => labelFor(props.data, value.value));
// The saved preset opens in its page (PAGE-TEMPLATES.md §4.4); one chosen since draws there only once the entry is saved.
const editHref = computed(() => {
  if (current.value === null || props.data.urls.editor === null || props.data.component === null) {
    return null;
  }
  const context = props.data.context ?? null;
  const saved = value.value === (props.data.value ?? '');
  return buildUrl(props.data.urls.editor, `${props.data.component}/${current.value.uid}`, context !== null && saved ? { context: context.value, slot: context.slot } : {});
});

/**
 * @pre none.
 * @post Returns the thumbnail URL of preset uid, or null when thumbnails are not offered.
 */
function thumbFor(presetUid: string): string | null {
  return props.data.urls.preview === null ? null : buildUrl(props.data.urls.preview, encodeURIComponent(presetUid));
}

/**
 * @pre none.
 * @post Returns the DOM id of row index.
 */
function rowId(index: number): string {
  return `fl-pp-opt-${uid}-${index}`;
}

/**
 * @pre none.
 * @post The popup is open, the search box focused, the current value's row active; thumbnails may load.
 */
async function show(): Promise<void> {
  if (disabled.value) {
    return;
  }
  query.value = '';
  open.value = true;
  seen.value = true;
  active.value = Math.max(0, rows.value.findIndex((row) => row.uid === value.value));
  document.addEventListener('mousedown', onOutside, true);
  await nextTick();
  search.value?.focus();
  scrollActive();
}

/**
 * @pre none.
 * @post The popup is closed; focus returns to the trigger when refocus.
 */
function hide(refocus = true): void {
  open.value = false;
  document.removeEventListener('mousedown', onOutside, true);
  if (refocus) {
    trigger.value?.focus();
  }
}

/**
 * @pre a mousedown while open.
 * @post Closes the popup when the press is outside the picker.
 */
function onOutside(event: MouseEvent): void {
  if (root.value !== null && event.target instanceof Node && root.value.contains(event.target)) {
    return;
  }
  hide(false);
}

/**
 * @pre row is a listbox row.
 * @post The select holds row.uid (input and change dispatched when it changed); the popup closes.
 */
function pick(row: PickerChoice): void {
  if (props.select.value !== row.uid) {
    props.select.value = row.uid;
    value.value = props.select.value;
    props.select.dispatchEvent(new Event('input', { bubbles: true }));
    props.select.dispatchEvent(new Event('change', { bubbles: true }));
  }
  hide();
}

/**
 * @pre the popup is open.
 * @post The active row is scrolled into view.
 */
function scrollActive(): void {
  void nextTick(() => {
    const el = list.value?.querySelector<HTMLElement>(`#${CSS.escape(rowId(active.value))}`);
    el?.scrollIntoView?.({ block: 'nearest' });
  });
}

/**
 * @pre a keydown on the trigger.
 * @post Enter, Space, ArrowDown and ArrowUp open the popup.
 */
function onTriggerKey(event: KeyboardEvent): void {
  if (['Enter', ' ', 'ArrowDown', 'ArrowUp'].includes(event.key)) {
    event.preventDefault();
    void show();
  }
}

/**
 * @pre a keydown in the search box.
 * @post ArrowDown/ArrowUp move the active row (wrapping), Enter picks it, Escape closes and refocuses the
 *       trigger, Tab closes.
 */
function onSearchKey(event: KeyboardEvent): void {
  const count = rows.value.length;
  switch (event.key) {
    case 'ArrowDown':
      event.preventDefault();
      active.value = count === 0 ? 0 : (active.value + 1) % count;
      scrollActive();
      return;
    case 'ArrowUp':
      event.preventDefault();
      active.value = count === 0 ? 0 : (active.value - 1 + count) % count;
      scrollActive();
      return;
    case 'Enter': {
      event.preventDefault();
      const row = rows.value[active.value];
      if (row !== undefined) {
        pick(row);
      }
      return;
    }
    case 'Escape':
      event.preventDefault();
      event.stopPropagation();
      hide();
      return;
    case 'Tab':
      hide(false);
      return;
    default:
  }
}

/**
 * @pre the search text changed.
 * @post The first row is active.
 */
function onQuery(): void {
  active.value = 0;
}

/**
 * @pre the select changed from outside the picker.
 * @post The picker shows the select's value and disabled state.
 */
function syncFromSelect(): void {
  value.value = props.select.value;
  disabled.value = props.select.disabled;
}

onMounted(() => props.select.addEventListener('change', syncFromSelect));
onBeforeUnmount(() => {
  props.select.removeEventListener('change', syncFromSelect);
  document.removeEventListener('mousedown', onOutside, true);
});

/**
 * @pre none.
 * @post Returns the index of row in the flat row list.
 */
function indexOf(row: PickerChoice): number {
  return rows.value.indexOf(row);
}
</script>

<template>
  <div ref="root" class="fl-ed fl-pp" :class="{ 'fl-pp--open': open }" data-fl-picker>
    <div class="fl-pp__bar">
      <button
        ref="trigger"
        type="button"
        class="fl-pp__trigger"
        aria-haspopup="listbox"
        :aria-expanded="open"
        :aria-controls="open ? listId : undefined"
        :disabled="disabled"
        :aria-label="`${data.labels.choose}: ${[label, current?.variantLabel].filter(Boolean).join(' ')}`"
        data-action="open-picker"
        @click="open ? hide() : show()"
        @keydown="onTriggerKey"
      >
        <span class="fl-pp__current-thumb" aria-hidden="true">
          <PresetThumb v-if="current !== null && thumbFor(current.uid) !== null" :key="current.uid" :src="thumbFor(current.uid)!" :label="current.name" />
        </span>
        <span class="fl-pp__current">
          <span class="fl-pp__name">{{ label }}</span>{{ current !== null ? ' ' : '' }}<span v-if="current !== null" class="fl-pp__variant">{{ current.variantLabel }}</span>
        </span>
        <svg class="fl-pp__caret" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="m5 8 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
      </button>
      <a v-if="editHref !== null" class="fl-pp__edit" :href="editHref" target="_blank" rel="noopener" data-action="edit-preset">{{ data.labels.edit }}</a>
    </div>

    <div v-show="open" class="fl-pp__popup">
      <input
        ref="search"
        v-model="query"
        class="fl-pp__search"
        type="search"
        role="combobox"
        aria-autocomplete="list"
        :aria-expanded="open"
        :aria-controls="listId"
        :aria-activedescendant="rows.length > 0 ? rowId(active) : undefined"
        :aria-label="data.labels.search"
        :placeholder="data.labels.search"
        autocomplete="off"
        spellcheck="false"
        data-field="picker-search"
        @input="onQuery"
        @keydown="onSearchKey"
      />
      <div :id="listId" ref="list" class="fl-pp__list" role="listbox" :aria-label="data.labels.choose">
        <template v-for="group in groups" :key="group.key">
          <div v-if="group.label !== ''" class="fl-pp__group" role="group" :aria-labelledby="`${listId}-g-${group.key}`">
            <div :id="`${listId}-g-${group.key}`" class="fl-pp__group-label" role="presentation">{{ group.label }}</div>
            <div
              v-for="row in group.choices"
              :id="rowId(indexOf(row))"
              :key="row.uid"
              class="fl-pp__option"
              :class="{ 'fl-pp__option--active': indexOf(row) === active }"
              role="option"
              :aria-selected="row.uid === value"
              :data-value="row.uid"
              @mousedown.prevent
              @click="pick(row)"
              @mousemove="active = indexOf(row)"
            >
              <span class="fl-pp__thumb">
                <PresetThumb v-if="seen && row.option !== null && thumbFor(row.option.uid) !== null" :src="thumbFor(row.option.uid)!" :label="row.label" />
              </span>
              <span class="fl-pp__text">
                <span class="fl-pp__name">{{ row.label }}</span>
                <span v-if="row.option !== null" class="fl-pp__handle">{{ row.option.handle }}<template v-if="row.option.isDefault"> · {{ data.labels.default }}</template></span>
              </span>
            </div>
          </div>
          <template v-else>
            <div
              v-for="row in group.choices"
              :id="rowId(indexOf(row))"
              :key="row.uid"
              class="fl-pp__option"
              :class="{ 'fl-pp__option--active': indexOf(row) === active, 'fl-pp__option--plain': row.option === null }"
              role="option"
              :aria-selected="row.uid === value"
              :data-value="row.uid"
              @mousedown.prevent
              @click="pick(row)"
              @mousemove="active = indexOf(row)"
            >
              <span class="fl-pp__thumb">
                <PresetThumb v-if="seen && row.option !== null && thumbFor(row.option.uid) !== null" :src="thumbFor(row.option.uid)!" :label="row.label" />
              </span>
              <span class="fl-pp__text">
                <span class="fl-pp__name">{{ row.label }}</span>
                <span v-if="row.option !== null" class="fl-pp__handle">{{ row.option.handle }}<template v-if="row.option.isDefault"> · {{ data.labels.default }}</template></span>
              </span>
            </div>
          </template>
        </template>
        <p v-if="rows.length === 0" class="fl-pp__empty" role="presentation">{{ data.labels.empty }}</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-pp {
  position: relative;
  max-width: 34rem;
  background: transparent;
  font-size: 0.875rem;
  line-height: 1.35;
}

.fl-pp__bar {
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.fl-pp__trigger {
  display: flex;
  flex: 1 1 auto;
  align-items: center;
  gap: 0.75rem;
  min-width: 0;
  padding: 0.375rem 0.625rem 0.375rem 0.375rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.fl-pp__trigger:disabled {
  opacity: 0.6;
  cursor: default;
}

.fl-pp__trigger:not(:disabled):hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-pp__current-thumb {
  flex: none;
  width: 6rem;
  overflow: hidden;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  aspect-ratio: 16 / 9;
}

.fl-pp__current,
.fl-pp__text {
  display: grid;
  flex: 1 1 auto;
  min-width: 0;
}

.fl-pp__name {
  overflow: hidden;
  font-weight: 600;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-pp__variant,
.fl-pp__handle {
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-pp__handle {
  font-family: var(--fl-ed-font-mono);
}

.fl-pp__caret {
  flex: none;
  color: var(--fl-ed-fg-muted);
}

.fl-pp__edit {
  flex: none;
  color: var(--fl-ed-accent);
  font-size: 0.8125rem;
}

.fl-pp__popup {
  position: absolute;
  top: calc(100% + 0.25rem);
  left: 0;
  z-index: 100;
  box-sizing: border-box;
  width: 100%;
  min-width: 20rem;
  padding: 0.5rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow);
}

.fl-pp__search {
  box-sizing: border-box;
  width: 100%;
  margin-bottom: 0.5rem;
  padding: 0.375rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
}

.fl-pp__list {
  max-height: 22rem;
  overflow: auto;
}

.fl-pp__group-label {
  padding: 0.5rem 0.5rem 0.25rem;
  color: var(--fl-ed-fg-muted);
  font-size: 0.6875rem;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.fl-pp__option {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.375rem 0.5rem;
  border-radius: var(--fl-ed-radius-sm);
  cursor: pointer;
}

.fl-pp__option--active {
  background: var(--fl-ed-bg-muted);
}

.fl-pp__option[aria-selected='true'] {
  box-shadow: inset 3px 0 0 var(--fl-ed-accent);
}

.fl-pp__thumb {
  flex: none;
  width: 8rem;
  overflow: hidden;
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg-muted);
  aspect-ratio: 16 / 9;
}

.fl-pp__option--plain .fl-pp__thumb {
  background: repeating-linear-gradient(45deg, var(--fl-ed-bg-subtle) 0 6px, var(--fl-ed-bg-muted) 6px 12px);
}

.fl-pp__empty {
  margin: 0;
  padding: 0.75rem 0.5rem;
  color: var(--fl-ed-fg-muted);
}
</style>
