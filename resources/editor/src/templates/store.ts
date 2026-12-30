import { defineStore } from 'pinia';
import { computed, ref, shallowRef } from 'vue';
import { slugify } from '../presets/handle';
import { ErrorCode, type ApiMessage } from '../types/api';
import type { TemplatesApi } from './api';
import { body, rename } from './document';
import type { PresetChoice, StoredTemplate, TemplateDraft, TemplatesBoot } from './types';

/** How many changes the history keeps. */
export const HISTORY_LIMIT = 100;

/** Window (ms) in which consecutive edits with the same coalesce key merge into one undo step. */
const COALESCE_MS = 400;

/** What a save came to. */
export type SaveOutcome = 'saved' | 'conflict' | 'invalid' | 'error';

/** A new template's draft. */
const EMPTY: TemplateDraft = { uid: null, handle: '', name: '', sections: [] };

/**
 * The Templates pages' state (docs/specs/PAGE-TEMPLATES.md §4.3): the list's templates, or a template's draft with its
 * own undo and redo against the stored template, its save at the stored version, and each component's presets, loaded
 * once when first asked for. A new template's handle follows its name until the handle is edited.
 */
export const useTemplatesStore = defineStore('fl-templates', () => {
  const boot = shallowRef<TemplatesBoot | null>(null);
  const api = shallowRef<TemplatesApi | null>(null);
  const templates = shallowRef<ReadonlyArray<StoredTemplate>>([]);
  const stored = shallowRef<StoredTemplate | null>(null);
  const draft = shallowRef<TemplateDraft>(EMPTY);
  const past = shallowRef<ReadonlyArray<TemplateDraft>>([]);
  const future = shallowRef<ReadonlyArray<TemplateDraft>>([]);
  const presets = ref<Readonly<Record<string, ReadonlyArray<PresetChoice>>>>({});
  const handleFollows = ref(true);
  const saving = ref(false);
  const errors = ref<ReadonlyArray<ApiMessage>>([]);
  let lastCoalesceKey: string | null = null;
  let lastCoalesceAt = 0;

  const canEdit = computed(() => boot.value?.canEdit === true);
  const canUndo = computed(() => past.value.length > 0);
  const canRedo = computed(() => future.value.length > 0);
  const dirty = computed(() => JSON.stringify(body(draft.value)) !== JSON.stringify(body(stored.value ?? EMPTY)));

  /**
   * @pre none.
   * @post The store holds data's templates, or its template as the stored one and the draft (an empty draft for a new
   *       template), with no history, and answers through client.
   */
  function init(data: TemplatesBoot, client: TemplatesApi): void {
    boot.value = data;
    api.value = client;
    templates.value = data.templates;
    stored.value = data.template;
    draft.value = data.template ?? EMPTY;
    handleFollows.value = data.template === null;
    past.value = [];
    future.value = [];
    lastCoalesceKey = null;
    lastCoalesceAt = 0;
  }

  /**
   * @pre next is an edit's result over the current draft (document.ts).
   * @post When next is a draft and editing is allowed, it is the draft, the one before it is the last undo step (the
   *       oldest dropped past HISTORY_LIMIT) and the redo steps are gone; returns whether it was.
   */
  function run(next: TemplateDraft | null, coalesceKey?: string): boolean {
    if (next === null || !canEdit.value) {
      return false;
    }
    const now = Date.now();
    const coalesce = coalesceKey !== undefined && coalesceKey === lastCoalesceKey && now - lastCoalesceAt <= COALESCE_MS && past.value.length > 0;
    if (!coalesce) {
      past.value = [...past.value, draft.value].slice(-HISTORY_LIMIT);
    }
    lastCoalesceKey = coalesceKey ?? null;
    lastCoalesceAt = now;
    future.value = [];
    draft.value = next;
    errors.value = [];
    return true;
  }

  /**
   * @pre none.
   * @post The draft is named name, its handle made from it while the handle follows the name (run()).
   */
  function setName(name: string): void {
    run(rename(draft.value, name, handleFollows.value ? slugify(name) : draft.value.handle), 'name');
  }

  /**
   * @pre none.
   * @post The draft's handle is handle, which no longer follows the name (run()).
   */
  function setHandle(handle: string): void {
    handleFollows.value = false;
    run(rename(draft.value, draft.value.name, handle), 'handle');
  }

  /**
   * @pre none.
   * @post The draft is the last undo step's, and the draft it replaces the next redo step; nothing without one.
   */
  function undo(): void {
    const last = past.value.at(-1);
    if (last === undefined || !canEdit.value) {
      return;
    }
    lastCoalesceKey = null;
    future.value = [draft.value, ...future.value];
    past.value = past.value.slice(0, -1);
    draft.value = last;
  }

  /**
   * @pre none.
   * @post The draft is the next redo step's, and the draft it replaces the last undo step; nothing without one.
   */
  function redo(): void {
    const next = future.value[0];
    if (next === undefined || !canEdit.value) {
      return;
    }
    lastCoalesceKey = null;
    past.value = [...past.value, draft.value];
    future.value = future.value.slice(1);
    draft.value = next;
  }

  /**
   * @pre init() ran.
   * @post Returns component's presets, asking the server once per component; [] while they load or when it refuses.
   */
  async function loadPresets(component: string): Promise<ReadonlyArray<PresetChoice>> {
    const known = presets.value[component];
    if (known !== undefined || api.value === null) {
      return known ?? [];
    }
    presets.value = { ...presets.value, [component]: [] };
    const result = await api.value.presets(component);
    presets.value = { ...presets.value, [component]: result.ok ? result.data : [] };
    return presets.value[component] ?? [];
  }

  /**
   * @pre init() ran.
   * @post Saves the draft at the stored version: on success the stored template and the draft are the saved one (its uid
   *       given, the history kept) and 'saved' is returned; a 409 keeps the draft and returns 'conflict'; refused errors
   *       are in errors ('invalid' for the draft's own, 'error' otherwise). Nothing is sent while saving or read-only.
   */
  async function save(): Promise<SaveOutcome> {
    if (api.value === null || saving.value || !canEdit.value) {
      return 'error';
    }
    saving.value = true;
    try {
      const result = await api.value.save({ ...body(draft.value), ...(stored.value !== null ? { expectedVersion: stored.value.version } : {}) });
      if (result.ok) {
        stored.value = result.data;
        draft.value = result.data;
        handleFollows.value = false;
        errors.value = [];
        return 'saved';
      }
      errors.value = result.errors;
      if (result.errors.some((error) => error.code === ErrorCode.versionConflict)) {
        return 'conflict';
      }
      return result.status === 400 ? 'invalid' : 'error';
    } finally {
      saving.value = false;
    }
  }

  /**
   * @pre init() ran; template is one of the list's templates.
   * @post Deletes it at its version: on success it leaves the list and true is returned; otherwise errors holds why and
   *       false is returned.
   */
  async function remove(template: StoredTemplate): Promise<boolean> {
    if (api.value === null || !canEdit.value) {
      return false;
    }
    const result = await api.value.remove(template.uid, template.version);
    if (!result.ok) {
      errors.value = result.errors;
      return false;
    }
    templates.value = templates.value.filter((t) => t.uid !== template.uid);
    errors.value = [];
    return true;
  }

  return { boot, api, templates, stored, draft, presets, handleFollows, saving, errors, canEdit, canUndo, canRedo, dirty, init, run, setName, setHandle, undo, redo, loadPresets, save, remove };
});
