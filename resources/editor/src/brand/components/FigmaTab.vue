<script setup lang="ts">
import { computed, onMounted, ref, useId } from 'vue';
import BrandCard from './BrandCard.vue';
import FigmaRows from './FigmaRows.vue';
import ModalDialog from '../../presets/ui/ModalDialog.vue';
import { useBrandFigmaStore } from '../figma';
import { figmaFileUrl, timeLabel } from '../figmaFormat';
import { useBrandStore } from '../store';

/**
 * The Brand page's «Figma» tab (docs/specs/BRAND-TOKENS.md §5, phase 5): the Figma file the Brand was loaded from, the
 * export on disk (fields-library/figma/foundations.json, written by the figma-prepare skill), what in it no load
 * takes, and the rows a load would write, each with its choice; «Load into the Brand» writes them. A load of another
 * file than the Brand's own asks first: that file's look replaces this one's.
 */
const brand = useBrandStore();
const figma = useBrandFigmaStore();
const id = `fl-brand-figma-${useId()}`;
const confirming = ref(false);

const view = computed(() => figma.view);
const exportFile = computed(() => view.value?.export.file ?? null);
const otherFile = computed(() => view.value !== null && view.value.source !== null && view.value.export.state === 'ready' && !view.value.export.sameFile);

/** What the export card says of its state. */
const exportSays = computed<string>(() => {
  switch (view.value?.export.state) {
    case 'missing':
      return 'There is no export of a Figma file’s foundations yet. The figma-prepare skill writes one to fields-library/figma/foundations.json (its exportFoundations step).';
    case 'unreadable':
      return 'fields-library/figma/foundations.json is no JSON export. Export the foundations again with the figma-prepare skill.';
    case 'refused':
      return 'This file is not the export Figma gave: its content changed after it was exported. Export the foundations again and write the result whole.';
    case 'invalid':
      return 'This export does not read as a Figma file’s foundations:';
    case 'ready':
      return view.value?.export.loaded ? 'The Brand holds this export: nothing changed in Figma since it was loaded.' : 'This export is newer than the Brand’s last load: its rows are below.';
    default:
      return '';
  }
});

/**
 * @pre none.
 * @post Loads the choices, or first asks when the export is another file than the Brand's own.
 */
function requestLoad(): void {
  if (otherFile.value) {
    confirming.value = true;
    return;
  }
  void figma.apply();
}

/**
 * @pre the other-file question is open.
 * @post It closes and the choices are loaded.
 */
function confirmLoad(): void {
  confirming.value = false;
  void figma.apply();
}

// Read on every visit: an export written since (the figma-prepare skill) shows without a page reload.
onMounted(() => {
  void figma.load();
});
</script>

<template>
  <div class="fl-brand-figma" data-fl-figma-tab :aria-busy="figma.loading ? 'true' : undefined">
    <p v-if="figma.loading && view === null" class="fl-brand-figma__loading" role="status">Reading the Figma export…</p>
    <div v-if="figma.errors.length > 0" class="fl-brand-figma__errors" role="alert" data-fl-figma-errors>
      <p v-for="error in figma.errors" :key="error.message">{{ error.message }}</p>
      <button v-if="view === null" type="button" class="btn small" data-action="figma-retry" @click="figma.load()">Try again</button>
    </div>
    <p v-if="figma.notice !== null" class="fl-brand-figma__notice" role="status" data-fl-figma-notice>{{ figma.notice }}</p>
    <ul v-if="figma.warnings.length > 0" class="fl-brand-figma__warnings" data-fl-figma-warnings>
      <li v-for="warning in figma.warnings" :key="warning.message" :data-code="warning.code">{{ warning.message }}</li>
    </ul>

    <template v-if="view !== null">
      <BrandCard title="Brand source" :heading-id="`${id}-source`">
        <dl v-if="view.source !== null" class="fl-brand-figma__facts" data-fl-figma-source>
          <dt>Figma file</dt>
          <dd><a :href="figmaFileUrl(view.source.fileKey)" target="_blank" rel="noopener noreferrer">{{ view.source.fileName }}</a></dd>
          <dt>Exported</dt>
          <dd>{{ timeLabel(view.source.exportedAt) ?? '—' }}</dd>
          <dt>Loaded</dt>
          <dd>{{ timeLabel(view.source.loadedAt) ?? 'Before loads were recorded' }}</dd>
        </dl>
        <p v-else class="fl-brand-figma__note" data-fl-figma-source>This Brand was not loaded from a Figma file: its tokens are its own.</p>
      </BrandCard>

      <BrandCard title="Figma export" :heading-id="`${id}-export`">
        <div class="fl-brand-figma__state">
          <p class="fl-brand-figma__note" :data-state="view.export.state" data-fl-figma-export>{{ exportSays }}</p>
          <button type="button" class="btn small" :disabled="figma.loading || figma.applying" data-action="figma-check" @click="figma.refresh()">Check again</button>
        </div>
        <ul v-if="view.export.errors.length > 0" class="fl-brand-figma__list">
          <li v-for="error in view.export.errors" :key="error">{{ error }}</li>
        </ul>
        <dl v-if="exportFile !== null && view.export.state === 'ready'" class="fl-brand-figma__facts">
          <dt>Figma file</dt>
          <dd>{{ exportFile.fileName }}</dd>
          <dt>Exported</dt>
          <dd>{{ timeLabel(exportFile.exportedAt) ?? '—' }}</dd>
        </dl>
        <p v-if="otherFile" class="fl-brand-figma__warn" data-fl-figma-other-file>
          This export is another Figma file than the Brand’s own. Loading it gives the site that file’s look, and the imports of
          “{{ view.source?.fileName }}” read as «Brand not active».
        </p>
      </BrandCard>

      <BrandCard v-if="view.errors.length > 0 || view.notes.length > 0 || view.unfilled.length > 0" title="Before loading" :heading-id="`${id}-check`">
        <div v-if="view.errors.length > 0" data-fl-figma-blocking>
          <p class="fl-brand-figma__warn">No load takes these values. Fix them in Figma and export again:</p>
          <ul class="fl-brand-figma__list"><li v-for="error in view.errors" :key="error">{{ error }}</li></ul>
        </div>
        <ul v-if="view.notes.length > 0" class="fl-brand-figma__list" data-fl-figma-notes><li v-for="note in view.notes" :key="note">{{ note }}</li></ul>
        <p v-if="view.unfilled.length > 0" class="fl-brand-figma__note" data-fl-figma-unfilled>
          The export does not fill these library names, which keep the Brand’s values: <code>{{ view.unfilled.join(', ') }}</code>.
        </p>
      </BrandCard>

      <BrandCard v-if="view.export.state === 'ready'" title="What a load changes" :heading-id="`${id}-rows`">
        <template v-if="view.rows.length > 0" #aside>
          <button type="button" class="btn small" :disabled="!brand.editable" data-action="figma-take-all" @click="figma.chooseAll('take')">Take all from Figma</button>
          <button type="button" class="btn small" :disabled="!brand.editable" data-action="figma-keep-all" @click="figma.chooseAll('keep')">Keep all</button>
        </template>
        <p v-if="view.rows.length === 0" class="fl-brand-figma__note">Nothing to choose: the Brand and the export agree on every token.</p>
        <FigmaRows v-else :rows="view.rows" :choices="figma.choices" :disabled="!brand.editable" @choose="figma.choose" />
        <div class="fl-brand-figma__load">
          <button
            type="button"
            class="btn submit"
            :disabled="figma.blocker !== null || figma.applying"
            :aria-describedby="figma.blocker !== null ? `${id}-blocker` : undefined"
            :aria-busy="figma.applying ? 'true' : undefined"
            data-action="figma-load"
            @click="requestLoad"
          >
            {{ figma.applying ? 'Loading…' : 'Load into the Brand' }}
          </button>
          <p v-if="figma.blocker !== null" :id="`${id}-blocker`" class="fl-brand-figma__note" data-fl-figma-blocker>{{ figma.blocker }}</p>
        </div>
      </BrandCard>
    </template>

    <ModalDialog :open="confirming" :title="`Load “${exportFile?.fileName ?? ''}” into the Brand?`" :described-by="`${id}-other`" @close="confirming = false">
      <p :id="`${id}-other`">
        The Brand was loaded from “{{ view?.source?.fileName }}”. Loading another Figma file gives the whole site that file’s look,
        and that file’s imports read as «Brand not active» until it is loaded again.
      </p>
      <template #footer>
        <button type="button" class="btn" data-action="figma-cancel-other" @click="confirming = false">Cancel</button>
        <button type="button" class="btn submit" data-action="figma-confirm-other" @click="confirmLoad">Load it</button>
      </template>
    </ModalDialog>
  </div>
</template>

<style scoped>
.fl-brand-figma {
  display: grid;
  gap: 0.75rem;
}

.fl-brand-figma__facts {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 0.25rem 0.75rem;
  margin: 0;
  font-size: 0.8125rem;
}

.fl-brand-figma__facts dt {
  color: var(--fl-ed-fg-muted);
}

.fl-brand-figma__facts dd {
  margin: 0;
}

.fl-brand-figma__note,
.fl-brand-figma__loading {
  margin: 0;
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-brand-figma__warn,
.fl-brand-figma__notice,
.fl-brand-figma__errors {
  margin: 0;
  padding: 0.5rem 0.75rem;
  border-radius: var(--fl-ed-radius-sm);
  font-size: 0.8125rem;
}

.fl-brand-figma__warn {
  background: var(--fl-ed-warning-bg);
}

.fl-brand-figma__notice {
  background: var(--fl-ed-success-bg);
}

.fl-brand-figma__errors {
  display: grid;
  gap: 0.375rem;
  background: var(--fl-ed-error-bg);
  color: var(--fl-ed-error);
}

.fl-brand-figma__errors p {
  margin: 0;
}

.fl-brand-figma__list {
  margin: 0;
  padding-left: 1.25rem;
  font-size: 0.8125rem;
}

.fl-brand-figma__state {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 0.5rem;
}

.fl-brand-figma__load {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.5rem;
}

.fl-brand-figma__warnings {
  margin: 0;
  padding-left: 1.25rem;
  color: var(--fl-ed-warning);
  font-size: 0.8125rem;
}
</style>
