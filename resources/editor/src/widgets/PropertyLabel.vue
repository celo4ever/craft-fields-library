<script setup lang="ts">
/**
 * The label of a panel property (P7), the way Webflow and Framer show it: the label is coloured when the
 * edited breakpoint sets the value (accent) or inherits it from a smaller one (amber); a reset clears the
 * value set here; a values popover lists every breakpoint and state that holds a value, to jump there, and
 * copies the class. A row the element's text style gives its value names that style and value beside the label. The row context comes from GroupRow (ROW_CONTEXT); the label keeps labelId, which the
 * widget's controls reference.
 */
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';
import Icon from './Icon.vue';
import type { RowContext } from './rowContext';

const props = defineProps<{ row: RowContext; label: string; labelId: string; help?: string | null }>();

const open = ref(false);
const copied = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const panelId = `fl-prop-values-${useId()}`;
let timer: ReturnType<typeof setTimeout> | null = null;

const title = computed(() => {
  switch (props.row.status) {
    case 'set':
      return `${props.label}: set here`;
    case 'inherited':
      return `${props.label}: inherited from ${props.row.inheritedFrom ?? 'a smaller breakpoint'}`;
    default:
      return props.label;
  }
});
const hasValues = computed(() => props.row.entries.length > 0 || props.row.copyText !== null);

/**
 * @pre none.
 * @post The values popover is open (focus on its first button) or closed (focus back on its trigger).
 */
async function toggle(): Promise<void> {
  if (open.value) {
    close();
    return;
  }
  open.value = true;
  document.addEventListener('mousedown', onOutside, true);
  await nextTick();
  root.value?.querySelector<HTMLElement>('.fl-prop__menu button')?.focus();
}

/**
 * @pre none.
 * @post The popover is closed; focus returns to the trigger when refocus.
 */
function close(refocus = true): void {
  open.value = false;
  document.removeEventListener('mousedown', onOutside, true);
  if (refocus) {
    trigger.value?.focus();
  }
}

/**
 * @pre a mousedown while open.
 * @post A press outside the label closes the popover.
 */
function onOutside(event: MouseEvent): void {
  if (root.value !== null && event.target instanceof Node && root.value.contains(event.target)) {
    return;
  }
  close(false);
}

/**
 * @pre a keydown inside the label.
 * @post Escape closes the open popover.
 */
function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape' && open.value) {
    event.preventDefault();
    event.stopPropagation();
    close();
  }
}

/**
 * @pre row.copyText is not null.
 * @post The class is on the clipboard when the browser allows it, and the item shows a check for 1.2 s.
 */
async function copy(): Promise<void> {
  const text = props.row.copyText;
  if (text === null) {
    return;
  }
  try {
    await navigator.clipboard?.writeText(text);
  } catch {
    // The clipboard may be refused (no permission, insecure context).
  }
  copied.value = true;
  if (timer !== null) {
    clearTimeout(timer);
  }
  timer = setTimeout(() => {
    copied.value = false;
    timer = null;
  }, 1200);
}

onBeforeUnmount(() => {
  document.removeEventListener('mousedown', onOutside, true);
  if (timer !== null) {
    clearTimeout(timer);
  }
});
</script>

<template>
  <div ref="root" class="fl-prop" :class="`is-${row.status}`" :data-status="row.status" @keydown="onKeydown">
    <span :id="labelId" class="fl-prop__label" :title="title">{{ label }}</span>
    <span v-if="row.fromStyle" class="fl-prop__from" :title="`From the text style: ${row.fromStyle}`" data-from-style>{{ row.fromStyle }}</span>
    <span v-if="row.allSizes" class="fl-prop__note" title="This setting has no per-breakpoint values: it applies at every size.">All sizes</span>
    <span v-if="row.custom.length > 0" class="fl-prop__note fl-prop__note--custom" :title="`Advanced classes for this setting: ${row.custom.join(' ')}`" data-custom>Custom</span>
    <span class="fl-prop__actions">
      <button
        v-if="row.status === 'set' && !row.disabled"
        type="button"
        class="fl-prop__action"
        :aria-label="`Reset ${label}`"
        :title="`Reset ${label}`"
        data-action="reset"
        @click="row.reset()"
      >
        <Icon name="none" :size="12" />
      </button>
      <button
        v-if="hasValues"
        ref="trigger"
        type="button"
        class="fl-prop__action"
        :aria-expanded="open"
        :aria-controls="panelId"
        :aria-label="`Values of ${label}`"
        :title="`Values of ${label}`"
        data-action="values"
        @click="toggle"
      >
        <Icon name="more" :size="12" />
      </button>
    </span>
    <span v-if="help" class="fl-prop__help">{{ help }}</span>
    <div v-show="open" :id="panelId" class="fl-prop__menu" role="group" :aria-label="`Values of ${label}`">
      <p v-if="row.entries.length === 0" class="fl-prop__empty">No value set.</p>
      <button
        v-for="entry in row.entries"
        :key="entry.key"
        type="button"
        class="fl-prop__item"
        :class="{ 'is-current': entry.current }"
        :aria-current="entry.current ? 'true' : undefined"
        :data-key="entry.key"
        @click="
          row.select(entry.scope);
          close();
        "
      >
        <span class="fl-prop__item-scope">{{ entry.scopeLabel }}</span>
        <span class="fl-prop__item-value">{{ entry.valueLabel }}</span>
      </button>
      <button v-if="row.copyText !== null" type="button" class="fl-prop__item fl-prop__item--copy" data-action="copy" @click="copy">
        <Icon :name="copied ? 'check' : 'copy'" :size="12" />
        <span>{{ copied ? 'Copied' : 'Copy class' }}</span>
        <code class="fl-prop__class">{{ row.copyText }}</code>
      </button>
    </div>
  </div>
</template>

<style scoped>
.fl-prop {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 2px 6px;
  min-height: 18px;
}

.fl-prop__label {
  font-size: 12px;
  font-weight: 600;
  color: var(--fl-ed-fg);
}

.fl-prop.is-set .fl-prop__label {
  padding: 0 4px;
  margin-left: -4px;
  border-radius: var(--fl-ed-radius-sm);
  background: color-mix(in srgb, var(--fl-ed-accent) 12%, transparent);
  color: var(--fl-ed-accent-fg);
}

.fl-prop.is-inherited .fl-prop__label {
  padding: 0 4px;
  margin-left: -4px;
  border-radius: var(--fl-ed-radius-sm);
  background: color-mix(in srgb, var(--fl-ed-inherited) 12%, transparent);
  color: var(--fl-ed-inherited-fg);
}

.fl-prop__from {
  min-width: 0;
  overflow: hidden;
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
  font-variant-numeric: tabular-nums;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fl-prop__note {
  padding: 0 5px;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: 999px;
  color: var(--fl-ed-fg-muted);
  font-size: 10px;
  line-height: 15px;
}

.fl-prop__note--custom {
  border-style: dashed;
}

.fl-prop__actions {
  display: inline-flex;
  /* 18 px targets 24 px apart, centre to centre: WCAG 2.5.8's spacing for a target under 24 px. */
  gap: 6px;
  margin-left: auto;
  opacity: 0;
  transition: opacity 120ms;
}

.fl-prop:hover .fl-prop__actions,
.fl-prop:focus-within .fl-prop__actions,
.fl-prop.is-set .fl-prop__actions {
  opacity: 1;
}

.fl-prop__action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 18px;
  height: 18px;
  padding: 0;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-prop__action:hover {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
}

.fl-prop__help {
  flex-basis: 100%;
  font-size: 11px;
  color: var(--fl-ed-fg-muted);
}

.fl-prop__menu {
  position: absolute;
  top: calc(100% + 4px);
  right: 0;
  z-index: 20;
  display: grid;
  gap: 1px;
  box-sizing: border-box;
  min-width: 13rem;
  max-width: 100%;
  padding: 4px;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow);
}

.fl-prop__empty {
  margin: 0;
  padding: 4px 6px;
  color: var(--fl-ed-fg-muted);
  font-size: 11px;
}

.fl-prop__item {
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 4px 6px;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: none;
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 12px;
  text-align: left;
  cursor: pointer;
}

.fl-prop__item:hover {
  background: var(--fl-ed-bg-subtle);
}

.fl-prop__item.is-current {
  font-weight: 600;
}

.fl-prop__item-scope {
  flex: 1 1 auto;
  color: var(--fl-ed-fg-muted);
}

.fl-prop__item--copy {
  flex-wrap: wrap;
  border-top: 1px solid var(--fl-ed-border);
  border-radius: 0 0 var(--fl-ed-radius-sm) var(--fl-ed-radius-sm);
}

.fl-prop__class {
  flex-basis: 100%;
  overflow: hidden;
  color: var(--fl-ed-fg-muted);
  font-family: var(--fl-ed-font-mono);
  font-size: 10px;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
