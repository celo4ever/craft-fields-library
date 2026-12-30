import type { Registry } from '../core/types';
import type { Manifest } from '../types/manifest';
import type { PresetMetaDraft } from '../types/preset';
import type { NodeSettings, SettingsDraft } from '../types/settings';

/**
 * What a change needs from the preview (P4 §4.4): `style` changes only the classes of the listed nodes
 * (client patch, then server reconcile, unless a node is `data-fl-server`); `render` needs a server render;
 * `meta` touches no settings.
 */
export type CommandEffect =
  | { readonly kind: 'style'; readonly nodeIds: ReadonlyArray<string> }
  | { readonly kind: 'render' }
  | { readonly kind: 'meta' };

/** What a command may read while it applies: the edited variant and the registry. */
export interface CommandContext {
  readonly registry: Registry;
  readonly manifest: Manifest;
  readonly variant: string;
  /** Optional node map of the preset being validated, used for ancestor checks such as inStuck. */
  readonly allNodes?: Readonly<Record<string, NodeSettings>>;
}

/**
 * One undoable change (P4 §5.3). `apply` mutates a draft copy of the settings; `applyMeta`, when present,
 * mutates a draft copy of the preset meta. The store canonicalizes and validates the result. Commands
 * with the same `key` executed within the coalescing window merge into one history entry.
 */
export interface Command {
  readonly key: string;
  readonly label: string;
  readonly effect: CommandEffect;
  apply(draft: SettingsDraft, ctx: CommandContext): void;
  applyMeta?(meta: PresetMetaDraft): void;
}
