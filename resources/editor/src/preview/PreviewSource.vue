<script setup lang="ts">
import { computed, ref } from 'vue';
import { stripEditorHooks, tokenizeHtml } from './source';

/**
 * The source view (E73): the production markup of the last server render, editor hooks stripped (§4.5),
 * highlighted, with a copy button. It follows every server render, so it is always in sync with the
 * frame (Q18).
 */
const props = defineProps<{
  /** The last server render's markup, or null before the first one. */
  html: string | null;
  /** A server render is on its way. */
  pending: boolean;
}>();

const source = computed<string>(() => (props.html === null ? '' : stripEditorHooks(props.html).trim()));
const tokens = computed(() => tokenizeHtml(source.value));
const copied = ref(false);
let copiedTimer: ReturnType<typeof setTimeout> | null = null;

/**
 * @pre none.
 * @post The stripped markup is on the clipboard and the button says so for 1.5 s; nothing happens without
 *       a clipboard.
 */
async function copy(): Promise<void> {
  const clipboard = typeof navigator === 'undefined' ? undefined : navigator.clipboard;
  if (clipboard === undefined || source.value === '') {
    return;
  }
  try {
    await clipboard.writeText(source.value);
  } catch {
    return;
  }
  copied.value = true;
  if (copiedTimer !== null) {
    clearTimeout(copiedTimer);
  }
  copiedTimer = setTimeout(() => {
    copied.value = false;
  }, 1500);
}
</script>

<template>
  <section class="fl-pv-src" aria-label="HTML source">
    <header class="fl-pv-src__bar">
      <span class="fl-pv-src__title">Production markup<span v-if="pending" class="fl-pv-src__pending"> · updating…</span></span>
      <button type="button" class="fl-pv-src__copy" :disabled="source === ''" data-action="copy-source" @click="copy">
        {{ copied ? 'Copied' : 'Copy' }}
      </button>
    </header>
    <p v-if="html === null" class="fl-pv-src__empty">{{ pending ? 'Rendering…' : 'No render yet.' }}</p>
    <pre v-else class="fl-pv-src__code" tabindex="0"><code><span v-for="(token, index) in tokens" :key="index" :class="`t-${token.kind}`">{{ token.text }}</span></code></pre>
  </section>
</template>

<style scoped>
.fl-pv-src {
  display: flex;
  flex-direction: column;
  flex: 1 1 auto;
  min-height: 0;
  background: var(--fl-ed-bg);
}

.fl-pv-src__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.5rem;
  padding: 0.375rem 0.75rem;
  border-bottom: 1px solid var(--fl-ed-border);
  color: var(--fl-ed-fg-muted);
  font-size: 0.75rem;
}

.fl-pv-src__pending {
  font-style: italic;
}

.fl-pv-src__copy {
  min-height: 1.75rem;
  padding: 0 0.625rem;
  border: 1px solid var(--fl-ed-border-strong);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-bg);
  color: var(--fl-ed-fg);
  font: inherit;
  cursor: pointer;
}

.fl-pv-src__copy:disabled {
  opacity: 0.5;
  cursor: default;
}

.fl-pv-src__empty {
  margin: 1rem;
  color: var(--fl-ed-fg-muted);
}

.fl-pv-src__code {
  flex: 1 1 auto;
  min-height: 0;
  margin: 0;
  padding: 0.75rem 1rem;
  overflow: auto;
  tab-size: 2;
  white-space: pre;
  font-family: var(--fl-ed-font-mono);
  font-size: 0.75rem;
  line-height: 1.55;
  color: var(--fl-ed-fg);
  background: var(--fl-ed-bg-subtle);
}

.t-punct,
.t-doctype {
  color: var(--fl-ed-fg-muted);
}

.t-tag {
  color: var(--fl-ed-code-tag);
}

.t-attr {
  color: var(--fl-ed-code-attr);
}

.t-value {
  color: var(--fl-ed-code-value);
}

.t-comment {
  color: var(--fl-ed-fg-muted);
  font-style: italic;
}

.t-entity {
  color: var(--fl-ed-code-entity);
}
</style>
