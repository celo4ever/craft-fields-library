<script setup lang="ts">
/**
 * The plugin's select (docs/specs/P7-EDITOR-UX.md §6f): a button that opens a listbox of the editor's own look, in place
 * of the native select whose menu the OS draws. The WAI-ARIA pattern of the field's PresetPicker:
 * - Trigger: a button (`aria-haspopup="listbox"`) named by its label and the value it shows; a press (Enter and Space
 *   are the button's own), ArrowDown and ArrowUp open the list on the chosen row.
 * - Popup: a listbox of rows (`role="option"`, a heading's rows a `role="group"`), each a label and a muted detail;
 *   from eleven options a search box first (a combobox with `aria-activedescendant`) filters them. The arrows,
 *   PageUp and PageDown (10 rows), Home and End without a search box move; Enter or a click picks; Tab picks the
 *   active row and moves on; Escape closes back to the trigger; typing jumps to a row without a search box; a press
 *   outside closes. Rows exist only while it is open.
 * - Placement: in the top layer (a manual popover), placed from the trigger's box (selectMenu.ts placement()), so
 *   neither a scrolling panel clips it nor a transformed ancestor, such as Craft's slideout, moves it; placed again on
 *   scroll and resize. Without popovers it is fixed from the same box.
 * The empty choice (emptyLabel) picks null; the value showing through while nothing is chosen (inheritedValue) is
 * marked in the list and dims the trigger.
 * - Swatches: an option's swatch draws a chip before its label, in its row and on the trigger (the chosen option's,
 *   else the one showing through), over a checkerboard so white and translucent colours read; a heading whose options
 *   are strips draws them as one run of cells, each still an option in the rows' order, the heading naming the active
 *   cell, else the chosen one (a colour scale).
 */
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { menuRows, placement, step, typeahead, type MenuPlacement, type MenuRow, type MenuSection, type SelectMenuOption } from './selectMenu';

const props = withDefaults(
  defineProps<{
    modelValue: string | null;
    options: ReadonlyArray<SelectMenuOption>;
    /** The row that picks null, also the trigger's text while nothing is chosen; null for none. */
    emptyLabel?: string | null;
    /** The trigger's text while nothing is chosen and no row picks null (`Choose…`). */
    placeholder?: string;
    /** The value that shows through while nothing is chosen. */
    inheritedValue?: string | null;
    /** The trigger's id, for a `<label for>`. */
    id?: string;
    /** The trigger's name, when no label element names it. */
    label?: string | null;
    /** The id of the label element that names it. */
    labelledby?: string | null;
    describedby?: string | null;
    disabled?: boolean;
    invalid?: boolean;
    /** The panel's size: 12 px, 28 px high, as wide as its value. */
    compact?: boolean;
    searchLabel?: string;
    /** The tallest the popup may be, in px. */
    maxHeight?: number;
  }>(),
  {
    emptyLabel: null,
    placeholder: '',
    inheritedValue: null,
    id: undefined,
    label: null,
    labelledby: null,
    describedby: null,
    disabled: false,
    invalid: false,
    compact: false,
    searchLabel: 'Search',
    maxHeight: 320,
  },
);
const emit = defineEmits<{ 'update:modelValue': [value: string | null] }>();

/** A list longer than this opens with a search box. */
const SEARCH_FROM = 11;
/** How many rows PageUp and PageDown move. */
const PAGE = 10;
/** How long typed letters add up to one search (ms). */
const TYPEAHEAD_MS = 500;

const uid = useId();
const listId = `fl-sm-list-${uid}`;
const valueId = `fl-sm-value-${uid}`;
const ownLabelId = `fl-sm-label-${uid}`;
const open = ref(false);
const query = ref('');
const active = ref(0);
const place = ref<MenuPlacement | null>(null);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const popup = ref<HTMLElement | null>(null);
const list = ref<HTMLElement | null>(null);
const search = ref<HTMLInputElement | null>(null);
let typed = '';
let typedAt = 0;

const searchable = computed(() => props.options.length >= SEARCH_FROM);
const menu = computed(() => menuRows(props.options, props.emptyLabel, query.value));
const nameId = computed(() => props.labelledby ?? (props.label !== null ? ownLabelId : null));
const shown = computed(() => {
  const option = props.modelValue === null ? undefined : props.options.find((item) => item.value === props.modelValue);
  if (option !== undefined) {
    return { label: option.label, detail: option.detail ?? null };
  }
  return { label: props.modelValue ?? props.emptyLabel ?? props.placeholder, detail: null };
});
/** The trigger's chip: the chosen option's swatch, else the swatch of the one showing through; null for none. */
const shownSwatch = computed(() => {
  const value = props.modelValue ?? props.inheritedValue;
  return value === null ? null : (props.options.find((item) => item.value === value)?.swatch ?? null);
});
const popupStyle = computed(() =>
  place.value === null ? { visibility: 'hidden' as const } : { top: `${place.value.top}px`, left: `${place.value.left}px`, width: `${place.value.width}px`, maxHeight: `${place.value.maxHeight}px` },
);

/**
 * @pre none.
 * @post Returns the DOM id of row index.
 */
function rowId(index: number): string {
  return `fl-sm-opt-${uid}-${index}`;
}

/**
 * @pre none.
 * @post Returns the DOM id of a section's heading.
 */
function headingId(label: string): string {
  return `fl-sm-head-${uid}-${menu.value.sections.findIndex((section) => section.label === label)}`;
}

/**
 * @pre section is a strip of the menu.
 * @post Returns what its heading names: the active cell's label and detail, else the chosen cell's; '' for neither.
 */
function readout(section: MenuSection): string {
  const row = section.rows.find((item) => item.index === active.value) ?? section.rows.find((item) => item.value === props.modelValue);
  return row === undefined ? '' : row.detail === null ? row.label : `${row.label} · ${row.detail}`;
}

/**
 * @pre none.
 * @post Returns whether row is the value showing through while nothing is chosen.
 */
function isInherited(row: MenuRow): boolean {
  return props.modelValue === null && row.value !== null && row.value === props.inheritedValue;
}

/**
 * @pre none.
 * @post Returns the index of the chosen row, else of the first enabled one, else 0.
 */
function chosenIndex(): number {
  const rows = menu.value.rows;
  const chosen = rows.findIndex((row) => row.value === props.modelValue);
  return chosen >= 0 ? chosen : Math.max(0, rows.findIndex((row) => !row.disabled));
}

/**
 * @pre the popup is rendered.
 * @post The popup sits by the trigger (placement()) and the active row is in view.
 */
function reposition(): void {
  if (trigger.value === null || popup.value === null || list.value === null) {
    return;
  }
  const box = trigger.value.getBoundingClientRect();
  const wanted = popup.value.scrollHeight - list.value.clientHeight + list.value.scrollHeight;
  const view = trigger.value.ownerDocument.defaultView;
  place.value = placement(box, { width: trigger.value.ownerDocument.documentElement.clientWidth || (view?.innerWidth ?? 0), height: view?.innerHeight ?? 0 }, wanted, place.value?.above, props.maxHeight);
}

/**
 * @pre the popup is open.
 * @post The active row is scrolled into view.
 */
function scrollActive(): void {
  void nextTick(() => {
    list.value?.querySelector<HTMLElement>(`#${CSS.escape(rowId(active.value))}`)?.scrollIntoView?.({ block: 'nearest' });
  });
}

/**
 * @pre none.
 * @post The popup is open on the chosen row, placed, its search box or list focused; nothing while disabled.
 */
async function show(): Promise<void> {
  if (props.disabled || open.value) {
    return;
  }
  query.value = '';
  place.value = null;
  open.value = true;
  active.value = chosenIndex();
  const doc = root.value?.ownerDocument ?? document;
  doc.addEventListener('mousedown', onOutside, true);
  doc.defaultView?.addEventListener('scroll', reposition, true);
  doc.defaultView?.addEventListener('resize', reposition);
  await nextTick();
  // A popover not yet shown takes no box, and placing it measures it.
  if (typeof popup.value?.showPopover === 'function') {
    popup.value.showPopover();
  }
  reposition();
  // Hidden until placed, and a hidden element takes no focus: focus once the placed popup is drawn, unless a pick
  // closed it meanwhile.
  await nextTick();
  if (open.value) {
    (search.value ?? list.value)?.focus();
    scrollActive();
  }
}

/**
 * @pre none.
 * @post The popup is closed and its listeners gone; focus is back on the trigger when refocus.
 */
function close(refocus: boolean): void {
  if (!open.value) {
    return;
  }
  open.value = false;
  const doc = root.value?.ownerDocument ?? document;
  doc.removeEventListener('mousedown', onOutside, true);
  doc.defaultView?.removeEventListener('scroll', reposition, true);
  doc.defaultView?.removeEventListener('resize', reposition);
  if (refocus) {
    trigger.value?.focus();
  }
}

/**
 * @pre row is a row of the menu.
 * @post An enabled row's value is emitted when it differs from the chosen one, and the popup closes (back to the
 *       trigger when refocus); a disabled row does nothing.
 */
function pick(row: MenuRow | undefined, refocus = true): void {
  if (row === undefined || row.disabled) {
    return;
  }
  if (row.value !== props.modelValue) {
    emit('update:modelValue', row.value);
  }
  close(refocus);
}

/**
 * @pre a mousedown anywhere while open.
 * @post A press outside the component closes the popup, choosing nothing.
 */
function onOutside(event: MouseEvent): void {
  if (root.value !== null && event.target instanceof Node && root.value.contains(event.target)) {
    return;
  }
  close(false);
}

/**
 * @pre a keydown on the trigger.
 * @post ArrowDown and ArrowUp open the popup; Enter and Space stay the button's, whose press opens it.
 */
function onTriggerKey(event: KeyboardEvent): void {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault();
    void show();
  }
}

/**
 * @pre a key typed in the list (no search box).
 * @post The active row is the next one whose label starts with what was typed within TYPEAHEAD_MS.
 */
function onTyped(key: string): void {
  const now = Date.now();
  typed = now - typedAt > TYPEAHEAD_MS ? key : typed + key;
  typedAt = now;
  const found = typeahead(menu.value.rows, typed.length > 1 ? active.value - 1 : active.value, typed);
  if (found !== null) {
    active.value = found;
    scrollActive();
  }
}

/**
 * @pre a keydown in the popup (its search box or its list).
 * @post The keys of the docblock move, pick or close; a key the popup handles goes no further.
 */
function onPopupKey(event: KeyboardEvent): void {
  const rows = menu.value.rows;
  const move = (delta: number): void => {
    active.value = step(rows, active.value, delta);
    scrollActive();
  };
  switch (event.key) {
    case 'ArrowDown':
      move(1);
      break;
    case 'ArrowUp':
      move(-1);
      break;
    case 'PageDown':
      move(PAGE);
      break;
    case 'PageUp':
      move(-PAGE);
      break;
    case 'Home':
    case 'End':
      if (searchable.value) {
        return;
      }
      move(event.key === 'Home' ? -Infinity : Infinity);
      break;
    case 'Enter':
      pick(rows[active.value]);
      break;
    case 'Escape':
      close(true);
      break;
    case 'Tab':
      pick(rows[active.value], false);
      close(false);
      return;
    default:
      if (searchable.value || event.key.length !== 1 || event.ctrlKey || event.metaKey || event.altKey) {
        return;
      }
      onTyped(event.key);
  }
  event.preventDefault();
  event.stopPropagation();
}

watch(query, () => {
  active.value = Math.max(0, menu.value.rows.findIndex((row) => !row.disabled));
  void nextTick(reposition);
});
watch(
  () => props.disabled,
  (disabled) => {
    if (disabled) {
      close(false);
    }
  },
);
onBeforeUnmount(() => close(false));
</script>

<template>
  <div ref="root" class="fl-sm" :class="{ 'fl-sm--compact': compact }" data-select-menu>
    <span v-if="labelledby === null && label !== null" :id="ownLabelId" class="fl-sm__hidden">{{ label }}</span>
    <button
      :id="id"
      ref="trigger"
      type="button"
      class="fl-sm__trigger"
      :class="{ 'is-set': modelValue !== null, 'is-inherited': modelValue === null && inheritedValue !== null, 'is-open': open }"
      aria-haspopup="listbox"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="open ? listId : undefined"
      :aria-labelledby="nameId === null ? valueId : `${nameId} ${valueId}`"
      :aria-describedby="describedby ?? undefined"
      :aria-invalid="invalid ? 'true' : undefined"
      :disabled="disabled"
      :data-selected="modelValue ?? ''"
      data-select-trigger
      @click="open ? close(true) : show()"
      @keydown="onTriggerKey"
    >
      <span v-if="shownSwatch !== null" class="fl-sm__swatch" :style="{ '--fl-sm-swatch': shownSwatch }" aria-hidden="true" data-select-swatch />
      <span :id="valueId" class="fl-sm__value"><span class="fl-sm__label">{{ shown.label }}</span> <span v-if="shown.detail !== null" class="fl-sm__detail">{{ shown.detail }}</span></span>
      <svg class="fl-sm__caret" viewBox="0 0 20 20" width="12" height="12" aria-hidden="true"><path d="m5 8 5 5 5-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>
    </button>
    <div v-if="open" ref="popup" class="fl-sm__popup" :class="{ 'is-above': place?.above === true }" :style="popupStyle" popover="manual" @keydown="onPopupKey">
      <input
        v-if="searchable"
        ref="search"
        v-model="query"
        class="fl-sm__search"
        type="search"
        role="combobox"
        aria-autocomplete="list"
        aria-expanded="true"
        :aria-controls="listId"
        :aria-activedescendant="menu.rows.length > 0 ? rowId(active) : undefined"
        :aria-label="searchLabel"
        :placeholder="searchLabel"
        autocomplete="off"
        spellcheck="false"
        data-select-search
      />
      <div
        :id="listId"
        ref="list"
        class="fl-sm__list"
        role="listbox"
        :aria-labelledby="nameId ?? valueId"
        :tabindex="searchable ? undefined : -1"
        :aria-activedescendant="!searchable && menu.rows.length > 0 ? rowId(active) : undefined"
      >
        <div
          v-for="section in menu.sections"
          :key="section.label ?? ''"
          class="fl-sm__section"
          :class="{ 'is-strip': section.strip }"
          :role="section.label === null ? undefined : 'group'"
          :aria-labelledby="section.label === null ? undefined : headingId(section.label)"
        >
          <div v-if="section.label !== null" class="fl-sm__heading" role="presentation">
            <span :id="headingId(section.label)">{{ section.label }}</span>
            <span v-if="section.strip" class="fl-sm__readout" aria-hidden="true" data-select-readout>{{ readout(section) }}</span>
          </div>
          <div v-if="section.strip" class="fl-sm__strip">
            <div
              v-for="row in section.rows"
              :id="rowId(row.index)"
              :key="row.value ?? ''"
              class="fl-sm__cell"
              :class="{ 'is-active': row.index === active }"
              role="option"
              :aria-selected="row.value === modelValue ? 'true' : 'false'"
              :aria-label="row.label"
              :title="row.detail === null ? row.label : `${row.label} · ${row.detail}`"
              :style="{ '--fl-sm-swatch': row.swatch ?? 'transparent' }"
              :data-value="row.value ?? ''"
              @mousedown.prevent
              @click="pick(row)"
              @mousemove="active = row.index"
            />
          </div>
          <div
            v-for="row in section.strip ? [] : section.rows"
            :id="rowId(row.index)"
            :key="row.value ?? ''"
            class="fl-sm__option"
            :class="{ 'is-active': row.index === active, 'is-empty': row.value === null, 'is-inherited': isInherited(row) }"
            role="option"
            :aria-selected="row.value === modelValue ? 'true' : 'false'"
            :aria-disabled="row.disabled ? 'true' : undefined"
            :data-value="row.value ?? ''"
            @mousedown.prevent
            @click="pick(row)"
            @mousemove="active = row.index"
          >
            <svg class="fl-sm__check" viewBox="0 0 20 20" width="12" height="12" aria-hidden="true"><path v-if="row.value === modelValue" d="m4.5 10.5 3.5 3.5 7.5-8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" /></svg>
            <span v-if="row.swatch !== null" class="fl-sm__swatch" :style="{ '--fl-sm-swatch': row.swatch }" aria-hidden="true" />
            <span class="fl-sm__label">{{ row.label }}</span>
            <span v-if="isInherited(row)" class="fl-sm__tag">inherited</span>
            <span v-if="row.detail !== null" class="fl-sm__detail">{{ row.detail }}</span>
          </div>
        </div>
        <p v-if="menu.rows.length === 0" class="fl-sm__none" data-select-empty>No match</p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.fl-sm {
  display: flex;
  min-width: 0;
  max-width: 100%;
  font-size: 0.875rem;
}

.fl-sm--compact {
  display: inline-flex;
  font-size: 12px;
}

.fl-sm__hidden {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
}

.fl-sm__trigger {
  display: flex;
  flex: 1 1 auto;
  align-items: center;
  gap: 6px;
  box-sizing: border-box;
  min-width: 0;
  min-height: var(--fl-ed-control-height);
  padding: 0 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  text-align: left;
  cursor: pointer;
}

.fl-sm--compact .fl-sm__trigger {
  min-height: 28px;
  padding: 0 6px 0 8px;
}

.fl-sm__trigger:not(:disabled):hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-sm__trigger.is-set {
  border-color: var(--fl-ed-accent);
}

.fl-sm__trigger.is-inherited {
  border-style: dashed;
  color: var(--fl-ed-fg-muted);
}

.fl-sm__trigger[aria-invalid='true'] {
  border-color: var(--fl-ed-error);
}

.fl-sm__trigger:focus-visible,
.fl-sm__trigger.is-open {
  outline: none;
  box-shadow: var(--fl-ed-focus-ring);
}

.fl-sm__trigger:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.fl-sm__value {
  display: flex;
  flex: 1 1 auto;
  align-items: baseline;
  gap: 6px;
  min-width: 0;
}

.fl-sm__label {
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
}

.fl-sm__detail {
  flex: none;
  margin-left: auto;
  color: var(--fl-ed-fg-muted);
  font-size: 0.9em;
  font-variant-numeric: tabular-nums;
}

.fl-sm__caret {
  flex: none;
  color: var(--fl-ed-fg-muted);
}

.fl-sm__popup {
  position: fixed;
  inset: auto;
  z-index: 1000;
  overflow: visible;
  margin: 0;
  border: 0;
  color: inherit;
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
  padding: 4px;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow);
  font-size: 12px;
}

.fl-sm__search {
  flex: none;
  box-sizing: border-box;
  width: 100%;
  margin-bottom: 4px;
  padding: 0.375rem 0.5rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
}

.fl-sm__list {
  flex: 1 1 auto;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
}

.fl-sm__list:focus-visible {
  outline: none;
}

.fl-sm__heading {
  position: sticky;
  top: 0;
  z-index: 1;
  display: flex;
  align-items: baseline;
  gap: 8px;
  padding: 6px 8px 2px;
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
  font-weight: 600;
}

.fl-sm__readout {
  margin-left: auto;
  overflow: hidden;
  color: var(--fl-ed-fg);
  font-weight: 400;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
  text-overflow: ellipsis;
}

/* A chip over a checkerboard, so white, translucent and transparent colours read. */
.fl-sm__swatch {
  position: relative;
  flex: none;
  width: 16px;
  height: 16px;
  border-radius: var(--fl-ed-radius-sm);
  background: repeating-conic-gradient(var(--fl-ed-bg-muted) 0 25%, var(--fl-ed-bg) 0 50%) 0 0 / 8px 8px;
}

.fl-sm__swatch::after {
  content: '';
  position: absolute;
  inset: 0;
  border-radius: inherit;
  background: var(--fl-sm-swatch);
  box-shadow: var(--fl-ed-swatch-ring);
}

.fl-sm__trigger.is-inherited .fl-sm__swatch {
  opacity: 0.6;
}

.fl-sm__strip {
  display: grid;
  grid-auto-columns: minmax(0, 1fr);
  grid-auto-flow: column;
  gap: 2px;
  padding: 2px 8px 8px;
}

.fl-sm__cell {
  height: 24px;
  border-radius: 2px;
  background: var(--fl-sm-swatch);
  box-shadow: var(--fl-ed-swatch-ring);
  cursor: pointer;
}

.fl-sm__cell.is-active {
  box-shadow: 0 0 0 2px var(--fl-ed-bg), 0 0 0 3px var(--fl-ed-fg-muted);
}

.fl-sm__cell[aria-selected='true'] {
  box-shadow: 0 0 0 2px var(--fl-ed-bg), 0 0 0 4px var(--fl-ed-accent);
}

.fl-sm__section + .fl-sm__section {
  margin-top: 2px;
  border-top: 1px solid var(--fl-ed-border);
}

.fl-sm__option {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 5px 8px 5px 4px;
  border-radius: var(--fl-ed-radius-sm);
  color: var(--fl-ed-fg);
  cursor: pointer;
}

.fl-sm__option.is-active {
  background: var(--fl-ed-bg-subtle);
  box-shadow: inset 0 0 0 1px var(--fl-ed-border-strong);
}

.fl-sm__option[aria-selected='true'] {
  font-weight: 600;
}

.fl-sm__option[aria-selected='true'] .fl-sm__check {
  color: var(--fl-ed-accent);
}

.fl-sm__option[aria-disabled='true'] {
  cursor: default;
  opacity: 0.45;
}

.fl-sm__option.is-empty {
  color: var(--fl-ed-fg-muted);
}

.fl-sm__check {
  flex: none;
}

.fl-sm__tag {
  flex: none;
  padding: 0 4px;
  border: 1px dashed var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  color: var(--fl-ed-fg-muted);
  font-size: 10px;
  font-weight: 400;
}

.fl-sm__none {
  margin: 0;
  padding: 8px;
  color: var(--fl-ed-fg-muted);
}
</style>
