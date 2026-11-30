<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import ModalDialog from '../../presets/ui/ModalDialog.vue';
import { useBrandStore } from '../store';

/**
 * Save and load the Brand as a file (docs/specs/P4-BRAND.md §9): «Export» downloads the whole Brand, the Figma file it
 * was loaded from included, as a Brand file; «Import» reads a Brand file, shows what loading it changes (the server
 * previews it, writing nothing) and loads it on confirm. Export works while read-only; Import needs editing.
 */
const brand = useBrandStore();
const id = `fl-brand-files-${useId()}`;
const input = ref<HTMLInputElement | null>(null);
const pending = computed(() => brand.pendingFile);

/**
 * @pre site is a site's name; savedAt an ISO 8601 time.
 * @post Returns the download's name: brand-<site, as a slug>-<YYYY-MM-DD>.json.
 */
function fileName(site: string, savedAt: string): string {
  const slug = site.toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'site';
  return `brand-${slug}-${savedAt.slice(0, 10)}.json`;
}

/**
 * @pre none.
 * @post The stored Brand is downloaded as a Brand file (pretty JSON); a refusal shows in the page's messages.
 */
async function exportBrand(): Promise<void> {
  const file = await brand.exportFile();
  if (file === null) {
    return;
  }
  const url = URL.createObjectURL(new Blob([`${JSON.stringify(file, null, 2)}\n`], { type: 'application/json' }));
  const link = document.createElement('a');
  link.href = url;
  link.download = fileName(file.site, file.savedAt);
  document.body.append(link);
  link.click();
  link.remove();
  URL.revokeObjectURL(url);
}

/**
 * @pre the file input changed.
 * @post The chosen file is read and previewed; the input is cleared, so the same file can be chosen again.
 */
async function chosen(event: Event): Promise<void> {
  const target = event.target as HTMLInputElement;
  const file = target.files?.[0];
  target.value = '';
  if (file !== undefined) {
    await brand.previewFile(file.name, await file.text());
  }
}
</script>

<template>
  <div class="fl-brand-files" role="group" aria-label="Brand file" data-fl-brand-files>
    <button type="button" class="btn" :disabled="brand.transferring" data-action="export-brand" @click="exportBrand">Export</button>
    <template v-if="brand.canEdit">
      <button type="button" class="btn" :disabled="brand.transferring" data-action="import-brand" @click="input?.click()">Import…</button>
      <input ref="input" class="fl-brand-files__input" type="file" accept="application/json,.json" tabindex="-1" aria-label="Brand file to import" data-field="brand-file" @change="chosen" />
    </template>
    <ModalDialog :open="pending !== null" :title="pending === null ? '' : `Load the Brand of “${pending.name}”?`" :busy="brand.transferring" :described-by="`${id}-what`" wide @close="brand.cancelFile()">
      <template v-if="pending !== null">
        <p :id="`${id}-what`" class="fl-brand-files__what">
          {{ pending.changes.length === 0 ? 'It holds the Brand this site already has: loading it changes nothing.' : 'Loading it replaces this site’s Brand. It changes:' }}
        </p>
        <ul v-if="pending.changes.length > 0" class="fl-brand-files__changes" data-fl-brand-changes>
          <li v-for="change in pending.changes" :key="change">{{ change }}</li>
        </ul>
        <ul v-if="pending.warnings.length > 0" class="fl-brand-files__warnings" data-fl-brand-load-warnings>
          <li v-for="warning in pending.warnings" :key="warning.message" :data-code="warning.code">{{ warning.message }}</li>
        </ul>
        <p v-if="brand.dirty" class="fl-brand-files__dirty" data-fl-brand-dirty-note>The unsaved changes on this page are discarded.</p>
        <p class="fl-brand-files__hint">Export this Brand first to bring it back later. After loading, build the site’s CSS (<code>npm run build</code>) to see it on the site.</p>
      </template>
      <template #footer>
        <button type="button" class="btn" :disabled="brand.transferring" data-action="cancel-load" @click="brand.cancelFile()">Cancel</button>
        <button type="button" class="btn submit" :disabled="brand.transferring || (pending?.changes.length ?? 0) === 0" data-action="confirm-load" @click="brand.confirmFile()">
          {{ brand.transferring ? 'Loading…' : 'Load Brand' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>

<style scoped>
.fl-brand-files {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.fl-brand-files__input {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}

.fl-brand-files__what,
.fl-brand-files__hint,
.fl-brand-files__dirty {
  margin: 0 0 0.75rem;
}

.fl-brand-files__hint {
  color: var(--fl-ed-fg-muted);
  font-size: 0.8125rem;
}

.fl-brand-files__dirty {
  color: var(--fl-ed-warning);
}

.fl-brand-files__changes,
.fl-brand-files__warnings {
  margin: 0 0 0.75rem;
  padding-left: 1.25rem;
}

.fl-brand-files__warnings {
  color: var(--fl-ed-warning);
}
</style>
