/**
 * The Brand page's «Figma» tab store (docs/specs/BRAND-TOKENS.md §5, phase 5): the view of the Figma export on disk
 * against the Brand (GET api/brand/figma), the person's choice for each row, and the load of those choices
 * (POST api/brand/figma) through the Brand page store, which then holds the loaded Brand.
 */
import { defineStore } from 'pinia';
import { computed, ref, watch } from 'vue';
import { useBrandStore } from './store';
import { ErrorCode, type ApiMessage } from '../types/api';
import type { FigmaChoice, FigmaRow, FigmaView } from './types';

/** The 409 code of an export that changed since the tab read it (PHP FoundationsExport::E_CHANGED). */
export const EXPORT_CHANGED = 'export_changed';

/**
 * @pre a Pinia is active and the Brand page store was initialised.
 * @post Returns the store: the view, the choices (row key → choice, null for a «both» row not chosen yet), loading
 *       and applying flags, a notice, errors and warnings, the rows still to choose, why a load cannot run now
 *       (blocker), and load(), refresh(), choose(), chooseAll() and apply(). The view is read again when the Brand's
 *       version moves (a save on the page), so a load never posts a version its rows were not computed for; while a
 *       load runs the Brand page takes no edit (brand.busy), since its answer replaces the Brand the page holds.
 */
export const useBrandFigmaStore = defineStore('fl-brand-figma', () => {
  const brand = useBrandStore();
  const view = ref<FigmaView | null>(null);
  const choices = ref<Record<string, FigmaChoice | null>>({});
  const loading = ref(false);
  const applying = ref(false);
  const notice = ref<string | null>(null);
  const errors = ref<ApiMessage[]>([]);
  const warnings = ref<ApiMessage[]>([]);

  /** The rows a person must choose before a load: those changed in both, still unchosen. */
  const unchosen = computed<FigmaRow[]>(() => (view.value?.rows ?? []).filter((row) => (choices.value[row.key] ?? null) === null));

  /** Why a load cannot run now, or null when it can. */
  const blocker = computed<string | null>(() => {
    const current = view.value;
    if (!brand.canEdit) {
      return 'Read-only: changes to the Brand aren’t permitted in this environment.';
    }
    if (current === null || current.export.state !== 'ready') {
      return 'There is no export to load.';
    }
    if (current.errors.length > 0) {
      return 'The export holds values no Brand takes: fix them in Figma and export again.';
    }
    if (brand.dirty) {
      return 'Save or discard the changes on this page first: a load replaces the Brand this page edits.';
    }
    if (unchosen.value.length > 0) {
      return `Choose ${unchosen.value.length === 1 ? 'the row' : `the ${unchosen.value.length} rows`} changed both in Figma and in the Brand.`;
    }
    if (current.export.loaded && current.rows.length === 0 && current.source?.fingerprint != null) {
      return 'Nothing to load: the Brand holds this export as it stands.';
    }
    return null;
  });

  /**
   * @pre next is a Figma view.
   * @post The view is next. Read again for the same Brand and export (a return to the tab), its rows keep the choices
   *       made; otherwise each takes its default.
   */
  function show(next: FigmaView): void {
    const same = view.value !== null && view.value.version === next.version && view.value.export.stamp === next.export.stamp;
    const kept = choices.value;
    view.value = next;
    choices.value = Object.fromEntries(
      next.rows.map((row) => {
        const made = kept[row.key];
        return [row.key, same && made !== undefined && (made === null || row.choices.includes(made)) ? made : row.default];
      }),
    );
  }

  /** A read asked for while one ran: it runs once that one ends, so its answer is never older than the request. */
  let again = false;

  /**
   * @pre the Brand page store was initialised.
   * @post Reads the view (GET api/brand/figma): on success it is shown (show()); on a failure the errors are listed.
   *       Asked for while a read runs, it reads again once that one ends; does nothing while a load runs.
   */
  async function load(): Promise<void> {
    const api = brand.client();
    if (api === null || applying.value) {
      return;
    }
    if (loading.value) {
      again = true;
      return;
    }
    loading.value = true;
    errors.value = [];
    const result = await api.figma();
    loading.value = false;
    if (result.ok) {
      show(result.data);
    } else {
      errors.value = [...result.errors];
    }
    if (again) {
      again = false;
      void load();
    }
  }

  /**
   * @pre none.
   * @post The notice is cleared and the export on disk read again (load()): «Check again» after an export.
   */
  function refresh(): Promise<void> {
    notice.value = null;
    return load();
  }

  /**
   * @pre key is a row's key and choice one of its choices.
   * @post The row's choice is choice.
   */
  function choose(key: string, choice: FigmaChoice): void {
    const row = view.value?.rows.find((r) => r.key === key);
    if (row !== undefined && row.choices.includes(choice)) {
      choices.value = { ...choices.value, [key]: choice };
    }
  }

  /**
   * @pre none.
   * @post Every row that offers choice takes it.
   */
  function chooseAll(choice: 'take' | 'keep'): void {
    const next = { ...choices.value };
    for (const row of view.value?.rows ?? []) {
      if (row.choices.includes(choice)) {
        next[row.key] = choice;
      }
    }
    choices.value = next;
  }

  /**
   * @pre none.
   * @post Returns how many rows the current choices take, keep and remove, as a sentence.
   */
  function summary(): string {
    const counted = { take: 0, keep: 0, remove: 0 };
    for (const choice of Object.values(choices.value)) {
      if (choice !== null) {
        counted[choice]++;
      }
    }
    return `${counted.take} taken from Figma, ${counted.keep} kept, ${counted.remove} removed`;
  }

  /**
   * @pre the view is shown.
   * @post When no blocker stands, posts the choices with the view's version and export stamp. On success the Brand
   *       page store holds the loaded Brand, the new view is shown and a notice says what the load did; on a 409
   *       the fresh view is shown with a notice (and the Brand now, for a version conflict: the page is clean, since
   *       a load waits for a save); on any other refusal the errors are listed (a 403 read_only also turns the page
   *       read-only). Does nothing while blocked, reading or loading.
   */
  async function apply(): Promise<void> {
    const api = brand.client();
    const current = view.value;
    if (api === null || current === null || current.export.stamp === null || blocker.value !== null || applying.value || loading.value) {
      return;
    }
    applying.value = true;
    brand.busy = true;
    errors.value = [];
    warnings.value = [];
    notice.value = null;
    const chosen = Object.fromEntries(Object.entries(choices.value).filter((entry): entry is [string, FigmaChoice] => entry[1] !== null));
    const done = summary();
    const result = await api.applyFigma(chosen, current.version, current.export.stamp);
    applying.value = false;
    brand.busy = false;
    warnings.value = [...result.warnings];

    if (result.ok) {
      brand.load(result.data);
      show(result.data.figma);
      notice.value =
        result.data.status === 'saved'
          ? `Loaded “${current.export.file?.fileName ?? 'the export'}”: ${done}. Build the site’s CSS (npm run build) to see it on the site.`
          : 'The Brand already holds this export: nothing changed.';
      return;
    }
    if (result.status === 409 && result.data !== undefined) {
      if (result.errors.some((e) => e.code === ErrorCode.versionConflict)) {
        brand.load(result.data);
        notice.value = 'The Brand was changed elsewhere since this tab read it. These are its rows now: choose again, then load.';
      } else {
        notice.value = 'The Figma export changed since this tab read it. These are its rows now: choose again, then load.';
      }
      show(result.data.figma);
      return;
    }
    errors.value = [...result.errors];
    if (result.status === 403 && result.errors.some((e) => e.code === ErrorCode.readOnly)) {
      brand.canEdit = false;
    }
  }

  // A save on the page moves the Brand's version: the rows are computed again for it.
  watch(
    () => brand.version,
    (version) => {
      if (!applying.value && (loading.value || (view.value !== null && view.value.version !== version))) {
        void load();
      }
    },
  );

  return { view, choices, loading, applying, notice, errors, warnings, unchosen, blocker, load, refresh, choose, chooseAll, apply };
});
