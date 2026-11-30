<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId } from 'vue';
import type { MenuItem } from './menu';

/**
 * A menu button (WAI-ARIA menu button pattern): the trigger has `aria-haspopup="menu"` and
 * `aria-expanded`; the menu opens on click, Enter, Space or ArrowDown (first item) and ArrowUp (last item);
 * ArrowUp/ArrowDown/Home/End move between items, Escape closes and returns focus to the trigger, Tab and
 * an outside click close it. With `text`, the trigger shows it beside a chevron instead of the dots.
 */
const props = defineProps<{ items: ReadonlyArray<MenuItem>; label: string; text?: string }>();
const emit = defineEmits<{ select: [key: string] }>();

const open = ref(false);
const trigger = ref<HTMLButtonElement | null>(null);
const menu = ref<HTMLElement | null>(null);
const menuId = `fl-pl-menu-${useId()}`;
const enabled = computed(() => props.items.filter((item) => item.disabled !== true));

/**
 * @pre the menu is rendered.
 * @post Returns its enabled item elements in order.
 */
function itemElements(): HTMLElement[] {
  return menu.value === null ? [] : [...menu.value.querySelectorAll<HTMLElement>('[role="menuitem"]:not([aria-disabled="true"])')];
}

/**
 * @pre none.
 * @post The menu is open with the item at index (negative counts from the end) focused.
 */
async function show(index = 0): Promise<void> {
  open.value = true;
  document.addEventListener('mousedown', onOutside, true);
  await nextTick();
  const items = itemElements();
  items.at(index)?.focus();
}

/**
 * @pre none.
 * @post The menu is closed; focus returns to the trigger when refocus.
 */
function hide(refocus = true): void {
  open.value = false;
  document.removeEventListener('mousedown', onOutside, true);
  if (refocus) {
    trigger.value?.focus();
  }
}

/**
 * @pre a mousedown anywhere while open.
 * @post The menu closes when the press is outside the trigger and the menu.
 */
function onOutside(event: MouseEvent): void {
  const target = event.target as Node | null;
  if (target !== null && (menu.value?.contains(target) || trigger.value?.contains(target))) {
    return;
  }
  hide(false);
}

/**
 * @pre a keydown on the trigger.
 * @post ArrowDown opens on the first item, ArrowUp on the last.
 */
function onTriggerKey(event: KeyboardEvent): void {
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    event.preventDefault();
    void show(event.key === 'ArrowDown' ? 0 : -1);
  }
}

/**
 * @pre a keydown inside the open menu.
 * @post Moves focus (ArrowUp/ArrowDown wrap, Home, End), or closes (Escape refocuses the trigger, Tab not).
 */
function onMenuKey(event: KeyboardEvent): void {
  const items = itemElements();
  const index = items.indexOf(document.activeElement as HTMLElement);
  let next: number | null = null;
  switch (event.key) {
    case 'ArrowDown':
      next = (index + 1) % items.length;
      break;
    case 'ArrowUp':
      next = (index - 1 + items.length) % items.length;
      break;
    case 'Home':
      next = 0;
      break;
    case 'End':
      next = items.length - 1;
      break;
    case 'Escape':
      event.preventDefault();
      event.stopPropagation();
      hide();
      return;
    case 'Tab':
      hide(false);
      return;
    default:
      return;
  }
  event.preventDefault();
  items[next]?.focus();
}

/**
 * @pre item is an enabled button item.
 * @post The menu closes and `select` is emitted with the item's key.
 */
function choose(item: MenuItem): void {
  if (item.disabled === true) {
    return;
  }
  hide();
  emit('select', item.key);
}

onBeforeUnmount(() => document.removeEventListener('mousedown', onOutside, true));
</script>

<template>
  <div class="fl-pl-menu">
    <button
      ref="trigger"
      type="button"
      class="fl-pl-menu__trigger"
      :class="{ 'fl-pl-menu__trigger--text': text !== undefined }"
      aria-haspopup="menu"
      :aria-expanded="open"
      :aria-controls="open ? menuId : undefined"
      :aria-label="text === undefined ? label : undefined"
      :title="label"
      :disabled="enabled.length === 0"
      data-action="menu"
      @click="open ? hide() : show()"
      @keydown="onTriggerKey"
    >
      <template v-if="text !== undefined">
        <span>{{ text }}</span>
        <svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true"><path d="m6 8 4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" /></svg>
      </template>
      <svg v-else viewBox="0 0 20 20" width="18" height="18" aria-hidden="true"><circle cx="4.5" cy="10" r="1.6" fill="currentColor" /><circle cx="10" cy="10" r="1.6" fill="currentColor" /><circle cx="15.5" cy="10" r="1.6" fill="currentColor" /></svg>
    </button>
    <ul v-if="open" :id="menuId" ref="menu" class="fl-pl-menu__list" role="menu" :aria-label="label" @keydown="onMenuKey">
      <li v-for="item in items" :key="item.key" role="none">
        <a
          v-if="item.href !== undefined && item.disabled !== true"
          role="menuitem"
          tabindex="-1"
          class="fl-pl-menu__item"
          :href="item.href"
          :data-menu-item="item.key"
          @click="hide(false)"
          >{{ item.label }}</a
        >
        <button
          v-else
          type="button"
          role="menuitem"
          tabindex="-1"
          class="fl-pl-menu__item"
          :class="{ 'fl-pl-menu__item--danger': item.danger === true }"
          :aria-disabled="item.disabled === true ? 'true' : undefined"
          :data-menu-item="item.key"
          @click="choose(item)"
        >
          {{ item.label }}
        </button>
      </li>
    </ul>
  </div>
</template>

<style scoped>
.fl-pl-menu {
  position: relative;
  flex: none;
}

.fl-pl-menu__trigger {
  display: inline-grid;
  place-items: center;
  width: 2rem;
  height: 2rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: var(--fl-ed-fg-muted);
  cursor: pointer;
}

.fl-pl-menu__trigger--text {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  width: auto;
  height: var(--fl-ed-control-height, 2rem);
  padding: 0 0.625rem;
  font: inherit;
  font-size: 0.875rem;
  white-space: nowrap;
}

.fl-pl-menu__trigger:not(:disabled):hover,
.fl-pl-menu__trigger[aria-expanded='true'] {
  background: var(--fl-ed-bg-muted);
  color: var(--fl-ed-fg);
}

.fl-pl-menu__list {
  position: absolute;
  top: calc(100% + 0.25rem);
  right: 0;
  z-index: 20;
  min-width: 12rem;
  margin: 0;
  padding: 0.25rem;
  list-style: none;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  box-shadow: var(--fl-ed-shadow);
}

.fl-pl-menu__item {
  display: block;
  box-sizing: border-box;
  width: 100%;
  padding: 0.4375rem 0.625rem;
  border: 0;
  border-radius: var(--fl-ed-radius-sm);
  background: transparent;
  color: var(--fl-ed-fg);
  font: inherit;
  font-size: 0.8125rem;
  text-align: left;
  text-decoration: none;
  cursor: pointer;
}

.fl-pl-menu__item:hover,
.fl-pl-menu__item:focus-visible {
  background: var(--fl-ed-bg-muted);
}

.fl-pl-menu__item[aria-disabled='true'] {
  opacity: 0.5;
  cursor: default;
}

.fl-pl-menu__item--danger {
  color: var(--fl-ed-error);
}
</style>
