import { defineStore } from 'pinia';
import { computed, markRaw, reactive, ref, shallowRef } from 'vue';
import { useBootStore } from './boot';
import { conflictOf } from '../api/client';
import { History, type Snapshot } from '../commands/history';
import { cloneJson, deepEqual, deepFreeze, share } from '../commands/snapshot';
import type { Command, CommandContext, CommandEffect } from '../commands/types';
import { changeProblem } from '../commands/validate';
import { canonicalJson, canonicalize } from '../core/canonicalize';
import { type TargetedMessage, targetMessages } from '../core/errorPaths';
import { findNode, nodeIds } from '../core/manifest';
import { effectiveRef } from '../core/styleRefs';
import type { ApiMessage } from '../types/api';
import type { Preset, PresetMeta, PresetMetaDraft } from '../types/preset';
import type { Settings, SettingsDraft } from '../types/settings';

/** The last saved state: canonical settings, meta and the version for `expectedVersion`. */
export interface SavedState {
  readonly settings: Settings;
  readonly meta: PresetMeta;
  readonly version: string | null;
}

/** A command the store refused, and why. */
export interface Rejection {
  readonly key: string;
  readonly reason: string;
}

/** Save and validation state (P4 §5.1). */
export interface EditorStatus {
  saving: boolean;
  errors: TargetedMessage[];
  warnings: TargetedMessage[];
  conflict: Preset | null;
  savedAt: number | null;
}

export type ConflictChoice = 'reload' | 'overwrite' | 'cancel';

/**
 * @pre none.
 * @post Returns the meta fields of preset.
 */
export function metaOf(preset: Pick<Preset, 'name' | 'handle' | 'isDefault'>): PresetMeta {
  return Object.freeze({ name: preset.name, handle: preset.handle, isDefault: preset.isDefault });
}

/**
 * The edited preset (P4 §5.1, §5.2): working settings and meta, the last saved state, the selection, the
 * undo history and the save status. Every change goes through execute(); dirty is derived, never set.
 *
 * @pre a Pinia instance is active and its boot store is initialized before load().
 * @post Returns the editor store of that Pinia instance.
 */
export const useEditorStore = defineStore('fl-editor', () => {
  const boot = useBootStore();

  const preset = shallowRef<Preset | null>(null);
  const saved = shallowRef<SavedState | null>(null);
  const selection = ref<string | null>(null);
  const history = markRaw(new History());
  const historyTick = ref(0);
  const revision = ref(0);
  const lastEffect = shallowRef<CommandEffect | null>(null);
  const rejection = shallowRef<Rejection | null>(null);
  const status = reactive<EditorStatus>({ saving: false, errors: [], warnings: [], conflict: null, savedAt: null });

  /**
   * @pre boot is initialized; variant is a variant of the boot manifest.
   * @post Returns the command and canonicalization context of variant.
   */
  function contextFor(variant: string): CommandContext {
    return { registry: boot.registry, manifest: boot.manifest, variant };
  }

  /**
   * @pre a preset is loaded.
   * @post Returns the context of the loaded preset's variant.
   */
  function context(): CommandContext {
    return contextFor(preset.value?.variant ?? boot.variant);
  }

  const settings = computed<Settings | null>(() => preset.value?.settings ?? null);
  const meta = computed<PresetMeta | null>(() => (preset.value === null ? null : metaOf(preset.value)));
  const variant = computed<string>(() => preset.value?.variant ?? boot.variant);
  const savedJson = computed<string | null>(() => (saved.value === null ? null : canonicalJson(saved.value.settings)));
  const dirty = computed<boolean>(() => {
    const current = preset.value;
    const base = saved.value;
    if (current === null || base === null) {
      return false;
    }
    return canonicalJson(current.settings) !== savedJson.value || !deepEqual(metaOf(current), base.meta);
  });

  /**
   * @pre none.
   * @post Returns read() evaluated with a dependency on historyTick, so derived values follow the
   *       (non-reactive) history.
   */
  function tracked<T>(read: () => T): T {
    void historyTick.value;
    return read();
  }

  const canUndo = computed<boolean>(() => tracked(() => history.canUndo) && boot.canEdit);
  const canRedo = computed<boolean>(() => tracked(() => history.canRedo) && boot.canEdit);
  const undoLabel = computed<string | null>(() => tracked(() => history.entries[history.entries.length - 1]?.label ?? null));
  const redoLabel = computed<string | null>(() => tracked(() => history.undone[history.undone.length - 1]?.label ?? null));
  const errorsByNode = computed<ReadonlyMap<string, ReadonlyArray<TargetedMessage>>>(() => {
    const byNode = new Map<string, TargetedMessage[]>();
    for (const message of status.errors) {
      const id = message.target.nodeId;
      if (id !== undefined) {
        byNode.set(id, [...(byNode.get(id) ?? []), message]);
      }
    }
    return byNode;
  });

  /**
   * @pre none.
   * @post Returns messages with their targets parsed against the edited variant's node ids.
   */
  function targeted(messages: ReadonlyArray<ApiMessage>): TargetedMessage[] {
    return targetMessages(messages, nodeIds(boot.manifest, variant.value));
  }

  /**
   * @pre preset.value is set.
   * @post The working state is snapshot; revision is bumped and lastEffect is effect.
   */
  function restore(snapshot: Snapshot, effect: CommandEffect): void {
    const current = preset.value;
    if (current === null) {
      return;
    }
    preset.value = Object.freeze({ ...current, ...snapshot.meta, settings: snapshot.settings });
    revision.value++;
    lastEffect.value = effect;
    historyTick.value++;
  }

  /**
   * @pre boot is initialized; next is a preset of the boot component.
   * @post next is the edited preset with canonical, frozen settings; saved equals it; the history and
   *       the status are reset; the selection is kept when the node still exists.
   */
  function load(next: Preset): void {
    const canonical = deepFreeze(canonicalize(next.settings, contextFor(next.variant)));
    preset.value = Object.freeze({ ...next, settings: canonical });
    saved.value = Object.freeze({ settings: canonical, meta: metaOf(next), version: next.version ?? null });
    history.clear();
    historyTick.value++;
    if (selection.value !== null && findNode(boot.manifest, next.variant, selection.value) === null) {
      selection.value = null;
    }
    status.saving = false;
    status.errors = [];
    status.warnings = [];
    status.conflict = null;
    rejection.value = null;
    revision.value++;
    lastEffect.value = { kind: 'render' };
  }

  /**
   * Runs a command (P4 §5.3).
   *
   * @pre none.
   * @post Returns true when the change was applied. It is refused (false) when no preset is loaded, the
   *       environment is read-only, the command throws, the result is a no-op, or it introduces settings
   *       the server would reject (changeProblem; `rejection` then says why). Otherwise the working state
   *       holds the canonical result (structurally shared and frozen), the history records it
   *       (coalescing by key within 500 ms) and revision/lastEffect announce it.
   */
  function execute(command: Command): boolean {
    const current = preset.value;
    if (current === null || !boot.canEdit) {
      return false;
    }
    const ctx = context();
    const before: Snapshot = { settings: current.settings, meta: metaOf(current) };
    const draft = cloneJson(before.settings) as SettingsDraft;
    const metaDraft: PresetMetaDraft = { ...before.meta };
    try {
      command.apply(draft, ctx);
      command.applyMeta?.(metaDraft);
    } catch (error) {
      rejection.value = { key: command.key, reason: error instanceof Error ? error.message : String(error) };
      return false;
    }
    const nextSettings = deepFreeze(share(before.settings, canonicalize(draft, ctx)));
    const nextMeta = deepEqual(metaDraft, before.meta) ? before.meta : metaOf(metaDraft);
    if (nextSettings === before.settings && nextMeta === before.meta) {
      return false;
    }
    const problem = changeProblem(before.settings, nextSettings, ctx);
    if (problem !== null) {
      rejection.value = { key: command.key, reason: problem };
      return false;
    }
    rejection.value = null;
    const after: Snapshot = { settings: nextSettings, meta: nextMeta };
    history.record({ key: command.key, label: command.label, effect: command.effect, before, after }, Date.now());
    restore(after, command.effect);
    return true;
  }

  /**
   * @pre none.
   * @post When editable and there is something to undo, the state before the last entry is restored;
   *       returns whether it was.
   */
  function undo(): boolean {
    if (!boot.canEdit) {
      return false;
    }
    const entry = history.undo();
    historyTick.value++;
    if (entry === null) {
      return false;
    }
    restore(entry.before, entry.effect);
    return true;
  }

  /**
   * @pre none.
   * @post When editable and there is something to redo, the state after the next undone entry is
   *       restored; returns whether it was.
   */
  function redo(): boolean {
    if (!boot.canEdit) {
      return false;
    }
    const entry = history.redo();
    historyTick.value++;
    if (entry === null) {
      return false;
    }
    restore(entry.after, entry.effect);
    return true;
  }

  /**
   * @pre none.
   * @post Returns the uid of the style preset node nodeId compiles with in the working settings (effectiveRef
   *       over the known presets of its styleRef components: its own ref, else its default), or null for a node
   *       without one, an unknown node or no loaded preset.
   */
  function styleRefOf(nodeId: string): string | null {
    const node = boot.node(nodeId);
    const current = settings.value;
    if (node === null || current === null || node.styleRef === null) {
      return null;
    }
    return effectiveRef(node, current, node.styleRef.flatMap((component) => boot.presetsOf(component)));
  }

  /**
   * @pre none.
   * @post selection is nodeId when it is a node of the edited variant, or null.
   */
  function select(nodeId: string | null): void {
    selection.value = nodeId !== null && findNode(boot.manifest, variant.value, nodeId) !== null ? nodeId : null;
  }

  /**
   * Saves the working state (P4 §5.2).
   *
   * @pre none.
   * @post Resolves to true on success. It does nothing (false) without a preset, while read-only or while
   *       a save runs. It posts name, handle, isDefault and settings with expectedVersion = saved.version.
   *       - Success: saved = the response (settings canonicalized); the working state takes the response
   *         too, except parts edited while the request was in flight; errors clear, warnings show,
   *         savedAt is set; the boot store knows the new preset.
   *       - 409 version_conflict: status.conflict holds the server's preset; nothing else changes.
   *       - Any other failure: status.errors and status.warnings hold the targeted messages.
   */
  async function save(): Promise<boolean> {
    const current = preset.value;
    const base = saved.value;
    if (current === null || base === null || !boot.canEdit || status.saving) {
      return false;
    }
    status.saving = true;
    history.seal();
    const sent: Snapshot = { settings: current.settings, meta: metaOf(current) };
    const result = await boot
      .api()
      .updatePreset(current.uid, { name: sent.meta.name, handle: sent.meta.handle, isDefault: sent.meta.isDefault, settings: sent.settings }, base.version);
    status.saving = false;

    if (result.ok) {
      const fresh = result.data;
      const serverSettings = deepFreeze(share(sent.settings, canonicalize(fresh.settings, contextFor(fresh.variant))));
      const serverMeta = metaOf(fresh);
      saved.value = Object.freeze({ settings: serverSettings, meta: serverMeta, version: fresh.version ?? null });
      const now = preset.value ?? current;
      const editedSettings = now.settings !== sent.settings;
      const editedMeta = !deepEqual(metaOf(now), sent.meta);
      preset.value = Object.freeze({
        ...fresh,
        ...(editedMeta ? metaOf(now) : serverMeta),
        settings: editedSettings ? now.settings : serverSettings,
      });
      if (!editedSettings && serverSettings !== now.settings) {
        revision.value++;
        lastEffect.value = { kind: 'render' };
      }
      status.errors = [];
      status.warnings = targeted(result.warnings);
      status.conflict = null;
      status.savedAt = Date.now();
      boot.upsertPreset(fresh);
      return true;
    }

    const conflict = conflictOf(result);
    status.warnings = targeted(result.warnings);
    if (conflict !== null) {
      status.conflict = Object.freeze(conflict);
      return false;
    }
    status.errors = targeted(result.errors);
    return false;
  }

  /**
   * Answers the 409 dialog.
   *
   * @pre status.conflict is set (otherwise nothing happens).
   * @post `reload`: the server's preset is loaded (local changes and history dropped); `overwrite`: the
   *       working state is saved again with the server's version as expectedVersion; `cancel`: the dialog
   *       closes and editing continues (the next save conflicts again). Resolves to whether a save
   *       succeeded (overwrite) or the reload happened.
   */
  async function resolveConflict(choice: ConflictChoice): Promise<boolean> {
    const conflict = status.conflict;
    if (conflict === null) {
      return false;
    }
    status.conflict = null;
    if (choice === 'reload') {
      load(conflict);
      return true;
    }
    if (choice === 'overwrite' && saved.value !== null) {
      saved.value = Object.freeze({ ...saved.value, version: conflict.version ?? null });
      return save();
    }
    return false;
  }

  /**
   * @pre none.
   * @post The error and warning lists are empty.
   */
  function clearMessages(): void {
    status.errors = [];
    status.warnings = [];
  }

  return {
    preset,
    saved,
    selection,
    status,
    revision,
    lastEffect,
    rejection,
    settings,
    meta,
    variant,
    dirty,
    canUndo,
    canRedo,
    undoLabel,
    redoLabel,
    errorsByNode,
    context,
    load,
    execute,
    undo,
    redo,
    select,
    styleRefOf,
    save,
    resolveConflict,
    clearMessages,
  };
});

export type EditorStore = ReturnType<typeof useEditorStore>;
