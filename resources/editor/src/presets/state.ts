/**
 * The presets listing state (P4-CONTRACTS §7.2–7.4): the boot data, the presets and reviews the page
 * shows, and the CRUD, import and review actions over the API client. Every write is refused locally
 * while read-only (the API refuses too, 403); review is the exception, being DB-only, and so are the import
 * line's actions (docs/figma/ASSEMBLY-LINE.md §7): the Imports pages' board by Figma file and its sync.
 */
import { type InjectionKey, inject, reactive } from 'vue';
import { type ApiClient, createApiClient, inUseOf } from '../api/client';
import type { FetchLike } from '../api/http';
import { type ApiMessage, type BatchReport, ErrorCode, type Result, type ReviewStatus, type Usage } from '../types/api';
import type { Preset, PresetFile } from '../types/preset';
import type { Settings } from '../types/settings';
import { syncNotice, withFile } from '../line/board';
import { withElevatedSession } from '../structure/elevated';
import type { LineBoot, LineSync } from '../line/types';
import { type ImportMap, importMapOf } from './imports';
import { sortPresets } from './listing';
import type { ListingBoot, ListingComponent, ReviewRow } from './types';
import { defaultKeptText } from './usage';

/** A page-level message shown in the status region, with the users of a preset when a 409 'in_use' refused the action. */
export interface ListingNotice {
  readonly kind: 'success' | 'error' | 'warning';
  readonly text: string;
  readonly messages?: ReadonlyArray<ApiMessage>;
  readonly usage?: Usage;
  /** The component of the preset whose users `usage` lists. */
  readonly component?: string;
}

/** The input of a create: a variant's empty settings, or a copy of `from`. */
export interface CreateInput {
  readonly name: string;
  readonly handle: string;
  readonly variant: string;
  readonly from: string | null;
}

/** The meta fields the details dialog edits. */
export interface MetaInput {
  readonly name?: string;
  readonly handle?: string;
  readonly sortOrder?: number | null;
}

/** The outcome of a delete: done, refused because the preset is in use, or another failure. */
export type DeleteOutcome =
  | { readonly kind: 'deleted'; readonly warnings: ReadonlyArray<ApiMessage> }
  | { readonly kind: 'in_use'; readonly usage: Usage; readonly errors: ReadonlyArray<ApiMessage> }
  | { readonly kind: 'error'; readonly status: number; readonly errors: ReadonlyArray<ApiMessage> };

/** The outcome of removing imports: done, refused because some are in use (their users by handle), cancelled, or failed. */
export type RemovalOutcome =
  | { readonly kind: 'removed'; readonly removed: ReadonlyArray<string> }
  | { readonly kind: 'in_use'; readonly usages: Readonly<Record<string, Usage | null>>; readonly errors: ReadonlyArray<ApiMessage> }
  | { readonly kind: 'cancelled' }
  | { readonly kind: 'error'; readonly errors: ReadonlyArray<ApiMessage> };

/** Settings sent for a new preset: the server fills the variant's canonical defaults (§7.2). */
export const EMPTY_SETTINGS: Settings = Object.freeze({ nodes: {}, toggles: {}, options: {}, refs: {}, samples: {} });

/** The reactive listing state and its actions. */
export interface ListingState {
  readonly boot: ListingBoot;
  readonly api: ApiClient;
  readonly canEdit: boolean;
  /** The Figma file of every imported component, by handle, so links reach each preset's own section. */
  readonly imports: ImportMap;
  /** The component page's presets, sorted; [] on the index. */
  presets: Preset[];
  /** The component page's reviews (any status), or every open review on the index. */
  reviews: ReviewRow[];
  components: ListingComponent[];
  /** The import line's board by Figma file on the Imports pages, null elsewhere. */
  line: LineBoot | null;
  /** The Figma files a sync is reading now. */
  syncing: string[];
  notice: ListingNotice | null;
  busy: boolean;
  /**
   * @pre none.
   * @post Presets, counts and reviews are fetched again; false when a request failed (notice set).
   */
  refresh(): Promise<boolean>;
  /**
   * @pre the component page.
   * @post Creates the preset: a copy of input.from (duplicate API) or the variant's empty settings; no
   *       refresh (the caller navigates to the editor). Read-only: a read_only failure, no request.
   */
  create(input: CreateInput): Promise<Result<Preset>>;
  /**
   * @pre none.
   * @post Duplicates preset with that name and handle; on success the list is refreshed and a notice set.
   */
  duplicate(preset: Preset, meta: { name: string; handle: string }): Promise<Result<Preset>>;
  /**
   * @pre none.
   * @post Saves the given meta with expectedVersion = preset.version; refreshes on success and on 409.
   */
  updateMeta(preset: Preset, meta: MetaInput): Promise<Result<Preset, Preset>>;
  /**
   * @pre none.
   * @post Saves isDefault (the server clears the other default, E60); refreshes and sets a notice. A 409
   *       'in_use' (content with no preset of its own, or presets, still rely on the default) puts its
   *       usage in the notice.
   */
  setDefault(preset: Preset, isDefault: boolean): Promise<Result<Preset, Preset>>;
  /**
   * @pre none.
   * @post Resolves to the preset's users (API5).
   */
  usage(preset: Preset): Promise<Result<Usage>>;
  /**
   * @pre none.
   * @post Deletes preset (expectedVersion = its version): 'deleted' (list refreshed), 'in_use' with the
   *       usage of the 409 refusal, or 'error' (refreshed on 404/409). A preset of an imported component leaves the
   *       import for good (`POST api/imports/<component>/presets/<preset>/drop`), so no later import brings it back.
   */
  remove(preset: Preset): Promise<DeleteOutcome>;
  /**
   * @pre none.
   * @post Runs the import (a dry run when dryRun); a real import that succeeds refreshes the list.
   */
  importPresets(payload: unknown, dryRun: boolean): Promise<Result<BatchReport, BatchReport>>;
  /**
   * @pre none; allowed while read-only (an export writes nothing).
   * @post Resolves to the preset file of preset with the presets it uses, or of the component's presets when preset is
   *       null; its warnings show in the notice. A refusal resolves to null, with the notice saying why.
   */
  exportPresets(preset: Preset | null): Promise<PresetFile | null>;
  /**
   * @pre none; allowed while read-only (review is DB-only).
   * @post Stores the review (the note is kept when note is undefined); the review list and counts follow.
   */
  setReview(preset: Pick<Preset, 'uid'>, status: ReviewStatus, note?: string | null): Promise<Result<ReviewRow>>;
  /**
   * @pre none; allowed while read-only (the line is DB-only).
   * @post Reads Figma file fileKey's marks and fingerprints (`POST api/line/files/<fileKey>/sync`): on success its
   *       board replaces the file's in `line` and the notice says what was read, with the sets' warnings; on a
   *       failure the notice says why. fileKey is in `syncing` while the request runs.
   */
  syncFile(fileKey: string): Promise<Result<LineSync>>;

  /**
   * @pre none; an admin's (the server refuses anyone else).
   * @post Takes Figma file fileKey off the import line (`POST api/line/files/<fileKey>/forget`); returns whether it
   *       went; on a failure the notice says why.
   */
  forgetFile(fileKey: string): Promise<boolean>;

  /**
   * @pre none; an admin's (the server refuses anyone else).
   * @post Removes the imported component, or every component imported from a Figma file, as figma/remove does; when
   *       the server wants an elevated session, Craft asks for the password and the removal is sent again. Resolves
   *       to 'removed' with the handles, 'in_use' with each refused import's users (nothing removed), 'cancelled'
   *       when the password prompt was cancelled, or 'error' (the notice says why).
   */
  removeImports(target: { readonly component: string } | { readonly fileKey: string }): Promise<RemovalOutcome>;
  /**
   * @pre none.
   * @post The status region shows notice (null clears it).
   */
  say(notice: ListingNotice | null): void;
}

export const LISTING_KEY: InjectionKey<ListingState> = Symbol('fl-listing');

/** Options of createListingState(), for tests. */
export interface ListingStateOptions {
  readonly fetch?: FetchLike;
  readonly api?: ApiClient;
}

/**
 * @pre a component tree provided LISTING_KEY.
 * @post Returns the listing state; throws when none was provided.
 */
export function useListing(): ListingState {
  const state = inject(LISTING_KEY, null);
  if (state === null) {
    throw new Error('useListing() needs a provided listing state.');
  }
  return state;
}

/**
 * @pre none.
 * @post Returns a read_only failure, the local twin of the API's 403.
 */
function readOnly<T, E = unknown>(): Result<T, E> {
  return { ok: false, status: 403, errors: [{ path: '', code: ErrorCode.readOnly, message: 'Presets are read-only on this environment.' }], warnings: [] };
}

/**
 * @pre boot is the page's boot payload.
 * @post Returns the reactive state: the boot's presets (sorted), reviews and components; the API client
 *       is options.api or one built from the boot URLs and CSRF token. Writes resolve to a read_only
 *       failure without a request while boot.canEdit is false (setReview excepted). After a successful
 *       write the component's presets and the reviews are fetched again and the counts follow.
 */
export function createListingState(boot: ListingBoot, options: ListingStateOptions = {}): ListingState {
  const api =
    options.api ??
    createApiClient({ urls: boot.urls, csrfToken: boot.csrfToken, ...(options.fetch !== undefined ? { fetch: options.fetch } : {}) });
  const component = boot.page === 'component' ? boot.component : null;
  const syncingCounts = new Map<string, number>();
  const latestSyncByFile = new Map<string, number>();
  let syncSeq = 0;

  const state: ListingState = reactive({
    boot,
    api,
    canEdit: boot.canEdit,
    imports: Object.freeze(importMapOf(boot.components)),
    presets: sortPresets(boot.presets),
    reviews: [...boot.reviews],
    components: boot.components.map((item) => ({ ...item })),
    line: boot.line ?? null,
    syncing: [],
    notice: null,
    busy: false,

    /**
     * @pre none.
     * @post The presets (component page: that component's; index: none kept, counts recomputed from all)
     *       and the reviews are fetched again; returns false when a request failed (the notice says why).
     */
    async refresh(): Promise<boolean> {
      const presets = await api.listPresets(component ?? '');
      const reviews = await api.reviews(component === null ? 'open' : null);
      if (presets.ok) {
        const list = Array.isArray(presets.data) ? presets.data : [];
        if (component !== null) {
          state.presets = sortPresets(list.filter((p) => p.component === component));
        }
        recount(list, component);
      }
      if (reviews.ok && Array.isArray(reviews.data)) {
        state.reviews = (reviews.data as ReviewRow[]).filter((r) => component === null || r.component === component);
        recountReviews(component === null ? state.reviews : null);
      }
      if (!presets.ok || !reviews.ok) {
        state.notice = { kind: 'error', text: 'The list could not be refreshed.', messages: [...(presets.ok ? [] : presets.errors), ...(reviews.ok ? [] : reviews.errors)] };
        return false;
      }
      return true;
    },

    async create(input: CreateInput): Promise<Result<Preset>> {
      if (!state.canEdit || component === null) {
        return readOnly();
      }
      state.busy = true;
      try {
        return input.from !== null
          ? await api.duplicatePreset(input.from, { name: input.name.trim(), handle: input.handle })
          : await api.createPreset({ component, variant: input.variant, handle: input.handle, name: input.name.trim(), settings: EMPTY_SETTINGS });
      } finally {
        state.busy = false;
      }
    },

    async duplicate(preset: Preset, meta: { name: string; handle: string }): Promise<Result<Preset>> {
      if (!state.canEdit) {
        return readOnly();
      }
      state.busy = true;
      try {
        const result = await api.duplicatePreset(preset.uid, { name: meta.name.trim(), handle: meta.handle });
        if (result.ok) {
          await state.refresh();
          state.notice = { kind: 'success', text: `Created “${result.data.name}”, a copy of “${preset.name}”.` };
        }
        return result;
      } finally {
        state.busy = false;
      }
    },

    async updateMeta(preset: Preset, meta: MetaInput): Promise<Result<Preset, Preset>> {
      if (!state.canEdit) {
        return readOnly();
      }
      state.busy = true;
      try {
        const patch = {
          ...(meta.name !== undefined ? { name: meta.name.trim() } : {}),
          ...(meta.handle !== undefined ? { handle: meta.handle } : {}),
          ...(meta.sortOrder !== undefined ? { sortOrder: meta.sortOrder } : {}),
        };
        const result = await api.updatePreset(preset.uid, patch, preset.version);
        if (result.ok) {
          await state.refresh();
          state.notice = { kind: 'success', text: `Saved “${result.data.name}”.` };
        } else if (result.status === 409) {
          await state.refresh();
        }
        return result;
      } finally {
        state.busy = false;
      }
    },

    async setDefault(preset: Preset, isDefault: boolean): Promise<Result<Preset, Preset>> {
      if (!state.canEdit) {
        return readOnly();
      }
      state.busy = true;
      try {
        const result = await api.updatePreset(preset.uid, { isDefault }, preset.version);
        await state.refresh();
        const usage = inUseOf(result);
        if (result.ok) {
          state.notice = { kind: 'success', text: isDefault ? `“${preset.name}” is now the default preset.` : `“${preset.name}” is no longer the default preset.` };
        } else if (usage !== null) {
          state.notice = { kind: 'error', text: defaultKeptText(preset.name, usage), messages: result.errors, usage, component: preset.component };
        } else {
          state.notice = { kind: 'error', text: 'The default could not be changed.', messages: result.errors };
        }
        return result;
      } finally {
        state.busy = false;
      }
    },

    usage: (preset: Preset): Promise<Result<Usage>> => api.usage(preset.uid),

    async remove(preset: Preset): Promise<DeleteOutcome> {
      if (!state.canEdit) {
        const denied = readOnly<never>();
        return { kind: 'error', status: 403, errors: denied.ok ? [] : denied.errors };
      }
      state.busy = true;
      try {
        const result = state.imports[preset.component] !== undefined ? await api.dropImportPreset(preset.component, preset.handle) : await api.deletePreset(preset.uid, preset.version);
        if (result.ok) {
          await state.refresh();
          state.notice = { kind: 'success', text: `Deleted “${preset.name}”.`, messages: result.warnings };
          return { kind: 'deleted', warnings: result.warnings };
        }
        const usage = inUseOf(result);
        if (usage !== null) {
          return { kind: 'in_use', usage, errors: result.errors };
        }
        if (result.status === 409 || result.status === 404) {
          await state.refresh();
        }
        return { kind: 'error', status: result.status, errors: result.errors };
      } finally {
        state.busy = false;
      }
    },

    async importPresets(payload: unknown, dryRun: boolean): Promise<Result<BatchReport, BatchReport>> {
      if (!state.canEdit) {
        return readOnly();
      }
      state.busy = true;
      try {
        const result = await api.importPresets(payload, { dryRun });
        if (result.ok && !dryRun) {
          await state.refresh();
          state.notice = { kind: 'success', text: 'Import applied.', messages: result.warnings };
        }
        return result;
      } finally {
        state.busy = false;
      }
    },

    async exportPresets(preset: Preset | null): Promise<PresetFile | null> {
      const scope = preset !== null ? { uid: preset.uid } : component !== null ? { component } : null;
      if (scope === null) {
        return null;
      }
      state.busy = true;
      try {
        const result = await api.exportPresets(scope);
        if (!result.ok) {
          state.notice = { kind: 'error', text: 'The export was refused.', messages: result.errors };
          return null;
        }
        state.notice = result.warnings.length > 0 ? { kind: 'warning', text: 'Exported. On another site, mind these presets:', messages: result.warnings } : null;
        return result.data;
      } finally {
        state.busy = false;
      }
    },

    async setReview(preset: Pick<Preset, 'uid'>, status: ReviewStatus, note?: string | null): Promise<Result<ReviewRow>> {
      state.busy = true;
      try {
        const result = (await api.setReview(preset.uid, note === undefined ? { status } : { status, note })) as Result<ReviewRow>;
        if (result.ok) {
          const others = state.reviews.filter((review) => review.presetUid !== preset.uid);
          state.reviews = component === null && result.data.status !== 'open' ? others : [result.data, ...others];
          recountReviews(null);
        }
        return result;
      } finally {
        state.busy = false;
      }
    },

    async syncFile(fileKey: string): Promise<Result<LineSync>> {
      const seq = ++syncSeq;
      latestSyncByFile.set(fileKey, seq);
      syncingCounts.set(fileKey, (syncingCounts.get(fileKey) ?? 0) + 1);
      state.syncing = [...syncingCounts.keys()];
      let result: Result<LineSync>;
      try {
        result = await api.lineSync(fileKey);
      } finally {
        const next = (syncingCounts.get(fileKey) ?? 1) - 1;
        if (next <= 0) {
          syncingCounts.delete(fileKey);
        } else {
          syncingCounts.set(fileKey, next);
        }
        state.syncing = [...syncingCounts.keys()];
      }
      if (latestSyncByFile.get(fileKey) !== seq) {
        return result;
      }
      if (result.ok) {
        state.line = withFile(state.line ?? { files: [] }, result.data.file);
        const notice = syncNotice(result.data);
        state.notice = { kind: notice.messages.length > 0 ? 'warning' : 'success', text: notice.text, messages: notice.messages };
      } else {
        state.notice = { kind: 'error', text: 'Figma could not be checked.', messages: result.errors };
      }
      return result;
    },

    async forgetFile(fileKey: string): Promise<boolean> {
      const result = await api.lineForget(fileKey);
      if (!result.ok) {
        state.notice = { kind: 'error', text: 'The file could not be removed from Imports.', messages: result.errors };
      }
      return result.ok;
    },

    async removeImports(target: { readonly component: string } | { readonly fileKey: string }): Promise<RemovalOutcome> {
      if (!state.canEdit) {
        const denied = readOnly<never>();
        return { kind: 'error', errors: denied.ok ? [] : denied.errors };
      }
      state.busy = true;
      try {
        const result = await withElevatedSession(() => ('component' in target ? api.removeImport(target.component) : api.removeFileImports(target.fileKey)));
        if (result === null) {
          return { kind: 'cancelled' };
        }
        if (result.ok) {
          return { kind: 'removed', removed: result.data.removed };
        }
        const usage = inUseOf(result);
        if (usage !== null && 'component' in target) {
          return { kind: 'in_use', usages: { [target.component]: usage }, errors: result.errors };
        }
        const data = result.data as { readonly components?: Readonly<Record<string, Usage | null>> } | undefined;
        if (data?.components !== undefined) {
          return { kind: 'in_use', usages: data.components, errors: result.errors };
        }
        state.notice = { kind: 'error', text: 'The import could not be removed.', messages: result.errors };
        return { kind: 'error', errors: result.errors };
      } finally {
        state.busy = false;
      }
    },

    say(notice: ListingNotice | null): void {
      state.notice = notice;
    },
  }) as ListingState;

  /**
   * @pre list holds stored presets (all of them when scope is null).
   * @post presetCount of the components list follows list: every component when scope is null, else only
   *       scope's.
   */
  function recount(list: ReadonlyArray<Preset>, scope: string | null): void {
    const counts = new Map<string, number>();
    for (const preset of list) {
      counts.set(preset.component, (counts.get(preset.component) ?? 0) + 1);
    }
    state.components = state.components.map((item) =>
      scope === null || item.handle === scope ? { ...item, presetCount: counts.get(item.handle) ?? 0 } : item,
    );
  }

  /**
   * @pre openReviews is the full list of open reviews, or null to count the open ones among state.reviews
   *      for the page's component only.
   * @post openReviews of the components list follows.
   */
  function recountReviews(openReviews: ReadonlyArray<ReviewRow> | null): void {
    const source = openReviews ?? state.reviews;
    const counts = new Map<string, number>();
    for (const review of source) {
      if (review.status === 'open' && review.component !== undefined) {
        counts.set(review.component, (counts.get(review.component) ?? 0) + 1);
      }
    }
    state.components = state.components.map((item) =>
      openReviews !== null || component === null || item.handle === component ? { ...item, openReviews: counts.get(item.handle) ?? 0 } : item,
    );
  }

  return state;
}
