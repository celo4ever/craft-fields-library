<script setup lang="ts">
import themeCss from '../../shell/theme.css?inline';
import { defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import BrandFiles from './BrandFiles.vue';
import BrandMessages from './BrandMessages.vue';
import BrandPreview from './BrandPreview.vue';
import ColorsTab from './ColorsTab.vue';
import SpacingTab from './SpacingTab.vue';
import TypographyTab from './TypographyTab.vue';

// The «Figma» tab loads with its own chunk, the first time it opens.
const FigmaTab = defineAsyncComponent(() => import('./FigmaTab.vue'));
const MotionTab = defineAsyncComponent(() => import('./MotionTab.vue'));
import { commitFocusedField, modalOpen } from '../../commands/shortcuts';
import { useBeforeUnload } from '../../shell/useBeforeUnload';
import { ensureFontVariants } from '../css';
import { useBrandStore } from '../store';
import type { BrandBoot, BrandTab } from '../types';

/**
 * The Brand page (E96–E110): a toolbar (read-only notice or unsaved-changes marker, the Brand file's Export and
 * Import, docs/specs/P4-BRAND.md §9, Save), save messages,
 * the Colours / Typography / Spacing tabs with the live preview of the active tab, the Motion tab, whose own stage
 * plays the motion system beside its choices (docs/specs/MOTION-SYSTEM.md §8) and whose rows play each motion
 * (docs/specs/MOTION.md), and the Figma tab (the Brand's Figma file and a load of its export,
 * docs/specs/BRAND-TOKENS.md §5); neither has the live preview beside it. Cmd/Ctrl+S saves; leaving
 * with unsaved changes asks first.
 */
const props = withDefaults(defineProps<{ boot: BrandBoot; toastMs?: number }>(), { toastMs: 2000 });

const TABS: ReadonlyArray<{ id: BrandTab; label: string }> = [
  { id: 'colors', label: 'Colours' },
  { id: 'typography', label: 'Typography' },
  { id: 'spacing', label: 'Spacing' },
  { id: 'motion', label: 'Motion' },
  { id: 'figma', label: 'Figma' },
];

/** The tabs in one column with no live preview beside them: Figma has nothing to draw. */
const SINGLE_TABS: ReadonlyArray<BrandTab> = ['figma'];

/** The tab that lays out two columns of its own across the page, its stage the preview (MotionTab.vue). */
const STAGE_TAB: BrandTab = 'motion';

/** The id of the style element holding the editor tokens on this page. */
const THEME_STYLE_ID = 'fl-ed-theme';

const brand = useBrandStore();
const tabButtons = ref<HTMLButtonElement[]>([]);
const toast = ref(false);
let toastTimer: ReturnType<typeof setTimeout> | null = null;

useBeforeUnload(() => brand.dirty);

/**
 * @pre tab is one of TABS.
 * @post tab is the active tab; with focus, its button takes focus.
 */
async function selectTab(tab: BrandTab, focus = false): Promise<void> {
  brand.tab = tab;
  // The tab is in the URL, so a reload keeps it and a link can open it.
  const url = new URL(window.location.href);
  url.searchParams.set('tab', tab);
  window.history.replaceState(window.history.state, '', url);
  if (focus) {
    await nextTick();
    tabButtons.value[TABS.findIndex((t) => t.id === tab)]?.focus();
  }
}

/**
 * @pre event is a keydown on a tab button.
 * @post Left/Right move to the previous/next tab (wrapping), Home/End to the first/last.
 */
function onTabKey(event: KeyboardEvent): void {
  const i = TABS.findIndex((t) => t.id === brand.tab);
  const next =
    event.key === 'ArrowRight' ? (i + 1) % TABS.length : event.key === 'ArrowLeft' ? (i - 1 + TABS.length) % TABS.length : event.key === 'Home' ? 0 : event.key === 'End' ? TABS.length - 1 : null;
  if (next !== null) {
    event.preventDefault();
    void selectTab(TABS[next]!.id, true);
  }
}

/**
 * @pre event is a window keydown.
 * @post Cmd/Ctrl+S saves (when editing is allowed) instead of the browser's save, after the focused field commits
 *       what it holds (commitFocusedField()); it does not save while a modal dialog is open (modalOpen()).
 */
function onKey(event: KeyboardEvent): void {
  if ((event.metaKey || event.ctrlKey) && !event.altKey && event.key.toLowerCase() === 's') {
    event.preventDefault();
    if (modalOpen()) {
      return;
    }
    commitFocusedField();
    void brand.save();
  }
}

watch(
  () => brand.savedAt,
  (at) => {
    if (at === null) {
      return;
    }
    toast.value = true;
    if (toastTimer !== null) {
      clearTimeout(toastTimer);
    }
    toastTimer = setTimeout(() => {
      toast.value = false;
      toastTimer = null;
    }, props.toastMs);
  },
);

/**
 * @pre none.
 * @post The page holds the editor tokens (shell/theme.css) once. They are inlined into this entry and added
 *       here, so no CSS chunk is shared with the editor entry: a CP page registers only its entry's own CSS.
 */
function ensureTheme(): void {
  if (document.getElementById(THEME_STYLE_ID) === null) {
    const style = document.createElement('style');
    style.id = THEME_STYLE_ID;
    style.textContent = themeCss;
    document.head.appendChild(style);
  }
}

ensureTheme();
void ensureFontVariants();
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKey);
  if (toastTimer !== null) {
    clearTimeout(toastTimer);
  }
});
</script>

<template>
  <div class="fl-ed fl-brand" :class="{ 'fl-brand--readonly': !brand.canEdit }" data-fl-brand>
    <div class="fl-brand__bar">
      <p v-if="!brand.canEdit" class="fl-brand__readonly" role="note">
        <span class="fl-brand__readonly-icon" aria-hidden="true">i</span>
        Read-only: changes to the Brand aren’t permitted in this environment.
      </p>
      <p v-else-if="brand.dirty" class="fl-brand__dirty" role="status" data-dirty>Unsaved changes</p>
      <p v-else class="fl-brand__clean" role="status">All changes saved</p>
      <BrandFiles />
      <button
        v-if="brand.canEdit"
        type="button"
        class="btn submit fl-brand__save"
        :class="{ 'fl-brand__save--dirty': brand.dirty }"
        :disabled="brand.saving"
        :aria-busy="brand.saving ? 'true' : undefined"
        aria-keyshortcuts="Control+S Meta+S"
        data-action="save"
        @click="brand.save()"
      >
        {{ brand.saving ? 'Saving…' : 'Save' }}
      </button>
    </div>

    <BrandMessages />
    <p v-if="brand.loadedFrom !== null" class="fl-brand__loaded" role="status" data-fl-brand-loaded>
      Loaded the Brand of “{{ brand.loadedFrom }}”. Build the site’s CSS (<code>npm run build</code>) to see it on the site.
    </p>

    <div class="fl-brand__body" :class="{ 'fl-brand__body--single': SINGLE_TABS.includes(brand.tab) || brand.tab === STAGE_TAB }">
      <section class="fl-brand__fields" aria-label="Brand settings">
        <div class="fl-brand__tabs" role="tablist" aria-label="Brand sections">
          <button
            v-for="t in TABS"
            :id="`fl-brand-tab-${t.id}`"
            :key="t.id"
            ref="tabButtons"
            type="button"
            role="tab"
            class="fl-brand__tab"
            :class="{ 'fl-brand__tab--active': brand.tab === t.id }"
            :aria-selected="brand.tab === t.id ? 'true' : 'false'"
            :aria-controls="`fl-brand-panel-${t.id}`"
            :tabindex="brand.tab === t.id ? 0 : -1"
            @click="selectTab(t.id)"
            @keydown="onTabKey"
          >
            {{ t.label }}
          </button>
        </div>
        <div :id="`fl-brand-panel-${brand.tab}`" class="fl-brand__panel" role="tabpanel" :aria-labelledby="`fl-brand-tab-${brand.tab}`" tabindex="0">
          <ColorsTab v-if="brand.tab === 'colors'" :presets="boot.previewPresets" :preview-url="boot.urls.preview" :cp-url="boot.urls.cp" />
          <TypographyTab v-else-if="brand.tab === 'typography'" :google-families="boot.googleFamilies" :ckeditor="boot.ckeditor" />
          <SpacingTab v-else-if="brand.tab === 'spacing'" />
          <MotionTab v-else-if="brand.tab === 'motion'" />
          <FigmaTab v-else />
        </div>
      </section>
      <aside v-if="!SINGLE_TABS.includes(brand.tab) && brand.tab !== STAGE_TAB" class="fl-brand__preview" aria-label="Live preview">
        <h2 class="fl-brand__preview-title">Live preview</h2>
        <BrandPreview :tab="brand.tab" :presets="boot.previewPresets" :preview-url="boot.urls.preview" />
      </aside>
    </div>

    <div class="fl-brand__toast-region" role="status" aria-live="polite">
      <p v-if="toast" class="fl-brand__toast" data-fl-toast><span aria-hidden="true">✓</span> Saved</p>
    </div>
  </div>
</template>

<style scoped>
.fl-brand {
  position: relative;
  display: grid;
  gap: 0.75rem;
  color: var(--fl-ed-fg);
  background: transparent;
}

.fl-brand__bar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  min-height: 2.25rem;
}

/* Export and Import sit beside Save, at the bar's end. */
.fl-brand__bar > .fl-brand-files {
  margin-left: auto;
}

.fl-brand__bar p {
  margin: 0;
  font-size: 0.8125rem;
}

.fl-brand__readonly {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  padding: 0.375rem 0.625rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-notice-bg);
  color: var(--fl-ed-notice);
}

.fl-brand__readonly-icon {
  display: inline-grid;
  place-items: center;
  width: 1.125rem;
  height: 1.125rem;
  border: 1.5px solid currentcolor;
  border-radius: 50%;
  font-size: 0.6875rem;
  font-weight: 700;
  font-style: italic;
}

.fl-brand__dirty {
  padding: 0.25rem 0.625rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-warning-bg);
  color: var(--fl-ed-warning);
  font-weight: 600;
}

.fl-brand__clean {
  color: var(--fl-ed-fg-muted);
}

.fl-brand__loaded {
  margin: 0;
  padding: 0.5rem 0.75rem;
  border-left: 3px solid var(--fl-ed-success);
  border-radius: var(--fl-ed-radius-sm);
  background: var(--fl-ed-success-bg);
  font-size: 0.8125rem;
}

.fl-brand__save--dirty {
  box-shadow: 0 0 0 3px var(--fl-ed-warning-bg);
}

.fl-brand__body {
  display: grid;
  grid-template-columns: minmax(0, 3fr) minmax(18rem, 2fr);
  gap: 1rem;
  align-items: start;
}

.fl-brand__body--single {
  grid-template-columns: minmax(0, 1fr);
}

@media (width < 1100px) {
  .fl-brand__body {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* Clipped, not hidden: a hidden overflow is a scroll container, which would hold the Motion tab's sticky stage still. */
.fl-brand__fields {
  border: 1px solid var(--fl-ed-border);
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-bg-subtle);
  overflow: clip;
}

.fl-brand__tabs {
  display: flex;
  border-bottom: 1px solid var(--fl-ed-border);
  background: var(--fl-ed-bg);
}

.fl-brand__tab {
  padding: 0.625rem 1rem;
  border: 0;
  border-bottom: 2px solid transparent;
  background: none;
  color: var(--fl-ed-fg-muted);
  font: inherit;
  font-size: 0.75rem;
  font-weight: 700;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  cursor: pointer;
}

.fl-brand__tab--active {
  border-bottom-color: var(--fl-ed-accent);
  color: var(--fl-ed-fg);
}

.fl-brand__panel {
  padding: 1rem;
}

.fl-brand__preview {
  position: sticky;
  top: 1rem;
  display: grid;
  gap: 0.5rem;
  max-height: calc(100vh - 2rem);
  overflow: auto;
}

.fl-brand__preview-title {
  margin: 0;
  font-size: 0.6875rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--fl-ed-fg-muted);
}

.fl-brand__toast-region {
  position: fixed;
  right: 1.5rem;
  bottom: 1.5rem;
  z-index: 100;
  pointer-events: none;
}

.fl-brand__toast {
  display: inline-flex;
  align-items: center;
  gap: 0.375rem;
  margin: 0;
  padding: 0.5rem 0.875rem;
  border-radius: var(--fl-ed-radius);
  background: var(--fl-ed-success-bg);
  color: var(--fl-ed-success);
  font-weight: 600;
  box-shadow: var(--fl-ed-shadow);
}
</style>
