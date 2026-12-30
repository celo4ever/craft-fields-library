import { defineStore } from 'pinia';
import { computed, ref, shallowRef } from 'vue';
import { useBootStore } from '../store/boot';
import { useEditorStore } from '../store/editor';
import type { ApiMessage } from '../types/api';
import type { ContentPlace, StructureApplied, StructureDocument, StructureKind } from '../types/structure';
import { type StructureEdit, add as addElement, duplicate as duplicateElement, idsOf, indent as indentElement, move as moveElement, outdent as outdentElement, remove as removeElement, setLabel, setPreview, setTag } from './document';
import { withElevatedSession } from './elevated';

/** The editor's two modes: the presets' look, or the component's structure. */
export type EditorMode = 'look' | 'structure';

/** Why Apply cannot run now. */
export type ApplyBlock = 'unchanged' | 'unsaved' | 'applying';

/** What an Apply came to. */
export type ApplyOutcome =
  | { readonly kind: 'applied'; readonly data: StructureApplied; readonly warnings: ReadonlyArray<ApiMessage> }
  | { readonly kind: 'in_use'; readonly message: string; readonly places: ReadonlyArray<ContentPlace> }
  | { readonly kind: 'conflict'; readonly message: string }
  | { readonly kind: 'cancelled' }
  | { readonly kind: 'blocked'; readonly reason: ApplyBlock }
  | { readonly kind: 'error'; readonly errors: ReadonlyArray<ApiMessage> };

/** A step of the history: the document and the element selected with it. */
interface Snapshot {
  readonly document: StructureDocument;
  readonly select: string | null;
}

/** How many changes the history keeps. */
export const HISTORY_LIMIT = 100;

/** Window (ms) in which consecutive edits with the same coalesce key merge into one undo step. */
const COALESCE_MS = 400;

/**
 * Structure mode's state (docs/specs/STRUCTURE-MODE.md §4.6): the applied document and its hash from the boot, the draft
 * with its own undo and redo, the selected element, the mode, and Apply. Look edits wait while the draft differs from
 * the applied document, so the Look side only ever sees the applied manifest. It reads the boot store when first used,
 * so the boot store is initialised before it.
 */
export const useStructureStore = defineStore('fl-structure', () => {
  const boot = useBootStore();
  const editor = useEditorStore();
  const start = boot.data?.structure ?? null;

  const applied = shallowRef<StructureDocument | null>(start?.document ?? null);
  const draft = shallowRef<StructureDocument | null>(start?.document ?? null);
  const selected = ref<string | null>(null);
  const mode = ref<EditorMode>('look');
  const applying = ref(false);
  const past = shallowRef<ReadonlyArray<Snapshot>>([]);
  const future = shallowRef<ReadonlyArray<Snapshot>>([]);
  let lastCoalesceKey: string | null = null;
  let lastCoalesceAt = 0;

  const available = computed(() => start !== null);
  const dirty = computed(() => draft.value !== null && JSON.stringify(draft.value) !== JSON.stringify(applied.value));
  const appliedIds = computed(() => (applied.value === null ? [] : idsOf(applied.value.root)));
  const canUndo = computed(() => past.value.length > 0);
  const canRedo = computed(() => future.value.length > 0);
  const blockedBy = computed<ApplyBlock | null>(() => (applying.value ? 'applying' : !dirty.value ? 'unchanged' : editor.dirty ? 'unsaved' : null));

  /**
   * @pre none.
   * @post Selects element id (null: nothing).
   */
  function select(id: string | null): void {
    selected.value = id;
  }

  /**
   * @pre none.
   * @post Switches to next and returns true; Look is refused (false) while the draft differs from the applied document.
   */
  function setMode(next: EditorMode): boolean {
    if (next === 'look' && dirty.value) {
      return false;
    }
    mode.value = next;
    return true;
  }

  /**
   * @pre none.
   * @post Takes edit as the draft, the element it names selected, the step before it in the history (the redo steps
   *       dropped, at most HISTORY_LIMIT kept), and returns true; returns false and changes nothing for a refused one.
   */
  function run(edit: StructureEdit | null, coalesceKey?: string): boolean {
    if (edit === null || draft.value === null) {
      return false;
    }
    const now = Date.now();
    const coalesce = coalesceKey !== undefined && coalesceKey === lastCoalesceKey && now - lastCoalesceAt <= COALESCE_MS && past.value.length > 0;
    if (!coalesce) {
      past.value = [...past.value, { document: draft.value, select: selected.value }].slice(-HISTORY_LIMIT);
    }
    lastCoalesceKey = coalesceKey ?? null;
    lastCoalesceAt = now;
    future.value = [];
    draft.value = edit.document;
    selected.value = edit.select;
    return true;
  }

  /**
   * @pre none.
   * @post Applies change to the draft and the selection, as run() does; false without a draft.
   */
  function onDraft(change: (document: StructureDocument, id: string | null) => StructureEdit | null, coalesceKey?: string): boolean {
    return draft.value !== null && run(change(draft.value, selected.value), coalesceKey);
  }

  const rules = () => start!;

  return {
    applied,
    draft,
    selected,
    mode,
    applying,
    available,
    dirty,
    canUndo,
    canRedo,
    blockedBy,
    rules,
    select,
    setMode,

    /** @pre none. @post Adds an element of kind at the selection (inside a box, else after it); false when refused. */
    add: (kind: StructureKind) => onDraft((doc, id) => addElement(doc, id, kind, rules())),
    /** @pre none. @post Moves the selected element up (-1) or down (1); false when refused. */
    move: (direction: -1 | 1) => onDraft((doc, id) => (id === null ? null : moveElement(doc, id, direction))),
    /** @pre none. @post Moves the selected element into the box before it; false when refused. */
    indent: () => onDraft((doc, id) => (id === null ? null : indentElement(doc, id, rules().limits))),
    /** @pre none. @post Moves the selected element out of its box; false when refused. */
    outdent: () => onDraft((doc, id) => (id === null ? null : outdentElement(doc, id))),
    /** @pre none. @post Copies the selected element after it; false when refused. */
    duplicate: () => onDraft((doc, id) => (id === null ? null : duplicateElement(doc, id, rules()))),
    /** @pre none. @post Removes the selected element; false when refused. */
    remove: () => onDraft((doc, id) => (id === null ? null : removeElement(doc, id))),
    /** @pre none. @post Names the selected element label (a new one takes its id too); false when refused. */
    rename: (label: string) => onDraft((doc, id) => (id === null ? null : setLabel(doc, id, label, appliedIds.value, rules())), selected.value === null ? undefined : `rename:${selected.value}`),
    /** @pre none. @post Sets the selected element's tag; false when its kind does not take it. */
    retag: (tag: string) => onDraft((doc, id) => (id === null ? null : setTag(doc, id, tag, rules()))),
    /** @pre none. @post Sets the selected list's preview count; false outside the limits. */
    preview: (items: number) => onDraft((doc, id) => (id === null ? null : setPreview(doc, id, items, rules())), selected.value === null ? undefined : `preview:${selected.value}`),

    /**
     * @pre none.
     * @post Goes back one change, its selection with it; false when there is none.
     */
    undo(): boolean {
      const last = past.value[past.value.length - 1];
      if (last === undefined || draft.value === null) {
        return false;
      }
      lastCoalesceKey = null;
      future.value = [{ document: draft.value, select: selected.value }, ...future.value];
      past.value = past.value.slice(0, -1);
      draft.value = last.document;
      selected.value = last.select;
      return true;
    },

    /**
     * @pre none.
     * @post Goes forward one undone change; false when there is none.
     */
    redo(): boolean {
      const next = future.value[0];
      if (next === undefined || draft.value === null) {
        return false;
      }
      lastCoalesceKey = null;
      past.value = [...past.value, { document: draft.value, select: selected.value }];
      future.value = future.value.slice(1);
      draft.value = next.document;
      selected.value = next.select;
      return true;
    },

    /**
     * @pre none.
     * @post The draft is the applied document again, with no history.
     */
    discard(): void {
      lastCoalesceKey = null;
      lastCoalesceAt = 0;
      draft.value = applied.value;
      past.value = [];
      future.value = [];
      selected.value = null;
    },

    /**
     * @pre none.
     * @post Resolves to what applying the draft came to (`POST api/structure/<component>/apply` with the hash the boot
     *       read): blocked while unchanged, applying or with unsaved Look changes (nothing sent); when the server wants
     *       an elevated session, Craft's password prompt once, then the request again (cancelled: nothing more sent).
     *       Once applied, the draft is the applied document (nothing left unapplied); the editor reloads to read the
     *       new package and its hash.
     */
    async apply(): Promise<ApplyOutcome> {
      if (blockedBy.value !== null || draft.value === null) {
        return { kind: 'blocked', reason: blockedBy.value ?? 'unchanged' };
      }
      applying.value = true;
      try {
        const sent = draft.value;
        const result = await withElevatedSession(() => boot.api().structureApply(boot.component, sent, start!.hash));
        if (result === null) {
          return { kind: 'cancelled' };
        }
        if (result.ok) {
          applied.value = sent;
          return { kind: 'applied', data: result.data, warnings: result.warnings };
        }
        const first = result.errors[0];
        if (first?.code === 'in_use') {
          return { kind: 'in_use', message: first.message, places: result.data?.places ?? [] };
        }
        if (first?.code === 'version_conflict') {
          return { kind: 'conflict', message: first.message };
        }
        return { kind: 'error', errors: result.errors };
      } finally {
        applying.value = false;
      }
    },
  };
});

export type StructureStore = ReturnType<typeof useStructureStore>;
