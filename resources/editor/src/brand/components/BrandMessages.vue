<script setup lang="ts">
import { computed } from 'vue';
import { useBrandStore } from '../store';

/**
 * Save feedback: the errors of a refused save, the warnings of any save, and the version conflict choice
 * (reload the stored brand, or overwrite it with this page's values).
 */
const brand = useBrandStore();
const hasMessages = computed(() => brand.errors.length > 0 || brand.warnings.length > 0);

/**
 * @pre path is an API error path.
 * @post Returns its field, readable, a list entry named by its slug in the draft: 'brand.spacing.3.value' →
 *       'spacing › md › value'; '' for none.
 */
function where(path: string): string {
  const parts = path.replace(/^brand\.?/, '').split('.').filter(Boolean);
  const list = (brand.draft as Record<string, unknown> | null)?.[parts[0] ?? ''];
  const entry = Array.isArray(list) && parts[1] !== undefined && /^\d+$/.test(parts[1]) ? (list[Number(parts[1])] as { slug?: unknown; name?: unknown } | undefined) : undefined;
  const name = entry?.slug !== undefined && entry.slug !== '' ? entry.slug : entry?.name;
  if (typeof name === 'string' && name !== '') {
    parts[1] = name;
  }
  return parts.join(' › ');
}
</script>

<template>
  <div v-if="brand.conflict !== null" class="fl-brand-msg fl-brand-msg--warning" role="alertdialog" aria-labelledby="fl-brand-conflict-title" data-conflict>
    <p id="fl-brand-conflict-title" class="fl-brand-msg__heading">Brand was changed elsewhere since this page loaded it.</p>
    <p class="fl-brand-msg__text">Reload it and lose the changes made here, or overwrite it with this page’s values.</p>
    <div class="fl-brand-msg__actions">
      <button type="button" class="btn" data-action="reload" @click="brand.reloadFromConflict()">Reload</button>
      <button type="button" class="btn submit" data-action="overwrite" @click="brand.save(true)">Overwrite</button>
    </div>
  </div>
  <section v-if="hasMessages" class="fl-brand-msgs" aria-label="Save messages">
    <div v-if="brand.errors.length > 0" class="fl-brand-msg fl-brand-msg--error" role="alert">
      <p class="fl-brand-msg__heading">{{ brand.errors.length === 1 ? 'Brand was not saved: 1 error' : `Brand was not saved: ${brand.errors.length} errors` }}</p>
      <ul class="fl-brand-msg__list">
        <li v-for="(message, i) in brand.errors" :key="`e${i}`" :data-code="message.code">
          <strong v-if="where(message.path) !== ''">{{ where(message.path) }}:</strong> {{ message.message }}
        </li>
      </ul>
    </div>
    <div v-if="brand.warnings.length > 0" class="fl-brand-msg fl-brand-msg--warning" role="status">
      <ul class="fl-brand-msg__list">
        <li v-for="(message, i) in brand.warnings" :key="`w${i}`" :data-code="message.code">{{ message.message }}</li>
      </ul>
    </div>
    <button type="button" class="fl-brand-msgs__dismiss" data-action="dismiss-messages" @click="brand.clearMessages()">Dismiss</button>
  </section>
</template>

<style scoped>
.fl-brand-msgs {
  position: relative;
  display: grid;
  gap: 0.5rem;
  padding-right: 5.5rem;
}

.fl-brand-msg {
  padding: 0.5rem 0.75rem;
  border-left: 3px solid currentcolor;
  border-radius: var(--fl-ed-radius-sm);
  font-size: 0.8125rem;
}

.fl-brand-msg--error {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-brand-msg--warning {
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-warning);
}

.fl-brand-msg__heading {
  margin: 0 0 0.25rem;
  font-weight: 600;
}

.fl-brand-msg__text {
  margin: 0 0 0.5rem;
  color: var(--fl-ed-fg);
}

.fl-brand-msg__list {
  margin: 0;
  padding-left: 1rem;
  color: var(--fl-ed-fg);
}

.fl-brand-msg__actions {
  display: flex;
  gap: 0.5rem;
}

.fl-brand-msgs__dismiss {
  position: absolute;
  top: 0;
  right: 0;
  padding: 0.25rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  cursor: pointer;
}
</style>
