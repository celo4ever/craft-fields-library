/**
 * Presets as the API returns them (`Preset::toArray()`, FI §1.5), plus `version` (API6): an opaque token
 * of the stored preset, sent back unchanged as `expectedVersion` on update and delete.
 */
import type { Settings } from './settings';

/** Where a preset came from (P2 §3). */
export type PresetSource = 'default' | 'user' | 'import';

/** One preset, as every preset payload carries it. */
export interface Preset {
  readonly uid: string;
  readonly component: string;
  readonly variant: string;
  readonly handle: string;
  readonly name: string;
  readonly isDefault: boolean;
  readonly settingsVersion: number;
  readonly settings: Settings;
  readonly sortOrder: number;
  readonly source: PresetSource | string;
  readonly shippedHash: string | null;
  readonly modified: boolean | null;
  readonly id: number | null;
  readonly dateCreated: string | null;
  readonly dateUpdated: string | null;
  /** API6: an opaque token that changes with every stored change; compare it, never parse it. */
  readonly version?: string;
}

/** The preset fields the editor edits besides the settings (`setMeta`). */
export interface PresetMeta {
  readonly name: string;
  readonly handle: string;
  readonly isDefault: boolean;
}

/** A mutable meta, as `Command.applyMeta()` receives it. */
export interface PresetMetaDraft {
  name: string;
  handle: string;
  isDefault: boolean;
}

/** The meta field names `setMeta` accepts. */
export type PresetMetaField = keyof PresetMeta;

/** `POST api/presets/<uid>` body fields; the settings replace the stored ones whole. */
export interface PresetUpdate {
  readonly variant?: string;
  readonly handle?: string;
  readonly name?: string;
  readonly settings?: Settings;
  readonly sortOrder?: number | null;
  readonly isDefault?: boolean;
}

/** `POST api/presets` body. */
export interface PresetCreate {
  readonly component: string;
  readonly variant: string;
  readonly handle: string;
  readonly name: string;
  readonly settings: Settings;
  readonly uid?: string;
  readonly sortOrder?: number | null;
  readonly isDefault?: boolean;
}

/** `POST api/presets/<uid>/duplicate` body. */
export interface PresetDuplicate {
  readonly handle?: string | null;
  readonly name?: string | null;
}

/** The fields of a preset that `effectiveRef` and the ref resolver read. */
export type PresetRefInfo = Pick<Preset, 'uid' | 'component' | 'variant' | 'isDefault' | 'settings'>;

/** A preset file (`GET api/presets/export`, PresetExport): presets with the ones they use, for another site's import. */
export interface PresetFile {
  readonly schema: string;
  readonly savedAt: string;
  readonly site: string;
  /** The plugin schema the presets were exported at, so an import upgrades them. */
  readonly schemaVersion: string;
  readonly presets: ReadonlyArray<Pick<Preset, 'component' | 'variant' | 'handle' | 'name' | 'uid' | 'sortOrder' | 'settingsVersion' | 'settings'>>;
}
