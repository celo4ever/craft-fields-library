<script setup lang="ts">
import { computed } from 'vue';
import { describeTarget } from './describe';
import type { TargetedMessage } from '../core/errorPaths';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import { useViewStore } from '../store/view';

const boot = useBootStore();
const editor = useEditorStore();
const view = useViewStore();

const describeContext = computed(() => ({ registry: boot.registry, display: boot.display, manifest: boot.manifest, nodes: boot.nodes }));
const errors = computed(() => editor.status.errors);
const warnings = computed(() => editor.status.warnings);
const hasMessages = computed(() => errors.value.length > 0 || warnings.value.length > 0);

/**
 * @pre none.
 * @post Returns the message's human location ('' for a request-level message).
 */
function where(message: TargetedMessage): string {
  return describeTarget(message.target, describeContext.value);
}

/**
 * @pre none.
 * @post When the message names a node, that node is selected; when its path names a style key, the
 *       breakpoint tab and the edit state switch to it (base and no state for a bare state or breakpoint);
 *       both side panes are shown.
 */
function reveal(message: TargetedMessage): void {
  const { nodeId, key } = message.target;
  if (nodeId === undefined) {
    return;
  }
  editor.select(nodeId);
  if (key !== undefined) {
    const parts = key.split(':');
    view.setBreakpoint(parts.find((part) => view.breakpoints.some((bp) => bp.key === part)) ?? 'base');
    view.setState(parts.find((part) => view.states.some((st) => st.key === part && part !== 'base')) ?? 'base');
  }
  view.revealPanes();
}
</script>

<template>
  <section v-if="hasMessages" class="fl-ed-messages" aria-label="Save messages">
    <div v-if="errors.length > 0" class="fl-ed-messages__block fl-ed-messages__block--error" role="alert">
      <p class="fl-ed-messages__heading">{{ errors.length === 1 ? 'The preset was not saved: 1 error' : `The preset was not saved: ${errors.length} errors` }}</p>
      <ul class="fl-ed-messages__list">
        <li v-for="(message, index) in errors" :key="`e${index}`" class="fl-ed-messages__item" :data-code="message.code">
          <button v-if="message.target.nodeId !== undefined" type="button" class="fl-ed-messages__where" @click="reveal(message)">{{ where(message) }}</button>
          <span v-else-if="where(message) !== ''" class="fl-ed-messages__where fl-ed-messages__where--static">{{ where(message) }}</span>
          <span class="fl-ed-messages__text">{{ message.message }}</span>
        </li>
      </ul>
    </div>
    <div v-if="warnings.length > 0" class="fl-ed-messages__block fl-ed-messages__block--warning" role="status">
      <p class="fl-ed-messages__heading">{{ warnings.length === 1 ? '1 warning' : `${warnings.length} warnings` }}</p>
      <ul class="fl-ed-messages__list">
        <li v-for="(message, index) in warnings" :key="`w${index}`" class="fl-ed-messages__item" :data-code="message.code">
          <button v-if="message.target.nodeId !== undefined" type="button" class="fl-ed-messages__where" @click="reveal(message)">{{ where(message) }}</button>
          <span v-else-if="where(message) !== ''" class="fl-ed-messages__where fl-ed-messages__where--static">{{ where(message) }}</span>
          <span class="fl-ed-messages__text">{{ message.message }}</span>
        </li>
      </ul>
    </div>
    <button type="button" class="fl-ed-messages__dismiss" data-action="dismiss-messages" @click="editor.clearMessages()">Dismiss</button>
  </section>
</template>

<style scoped>
.fl-ed-messages {
  position: relative;
  flex: none;
  display: grid;
  gap: 0.5rem;
  max-height: 30vh;
  overflow: auto;
  padding: 0.625rem 5.5rem 0.625rem 0.875rem;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg-subtle);
  font-size: 0.8125rem;
}

.fl-ed-messages__block {
  padding: 0.5rem 0.75rem;
  border-left: 3px solid currentcolor;
  border-radius: var(--fl-ed-radius-sm);
}

.fl-ed-messages__block--error {
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-ed-messages__block--warning {
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-warning);
}

.fl-ed-messages__heading {
  margin: 0 0 0.25rem;
  font-weight: 600;
}

.fl-ed-messages__list {
  display: grid;
  gap: 0.25rem;
  margin: 0;
  padding: 0;
  list-style: none;
}

.fl-ed-messages__item {
  display: flex;
  flex-wrap: wrap;
  gap: 0.25rem 0.5rem;
  color: var(--fl-ed-fg);
}

.fl-ed-messages__where {
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  font-weight: 600;
  text-align: left;
}

button.fl-ed-messages__where {
  color: var(--fl-ed-accent);
  text-decoration: underline;
  cursor: pointer;
}

.fl-ed-messages__dismiss {
  position: absolute;
  top: 0.625rem;
  right: 0.875rem;
  padding: 0.25rem 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  cursor: pointer;
}
</style>
