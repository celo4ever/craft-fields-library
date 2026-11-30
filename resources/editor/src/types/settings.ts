/**
 * Preset settings (P2-CONTRACTS §2, canonical form §7.1): `nodes.<id>.style[group][scope]`, `extra`, `ref`,
 * `stateRefs` (P10), `bg` and `tag` (P12), plus the named sections toggles, options, refs and samples.
 */
import type { StyleValue } from '../core/types';

/** The five settings sections, in canonical order (PHP `SettingsForm::SECTIONS`, pinned by canonical-presets.json). */
export const SETTINGS_SECTIONS = ['nodes', 'toggles', 'options', 'refs', 'samples'] as const;

export type SettingsSection = (typeof SETTINGS_SECTIONS)[number];

/** The node fields, in canonical order (PHP `SettingsForm::NODE_KEYS`, pinned by canonical-presets.json). */
export const NODE_KEYS = ['style', 'extra', 'ref', 'stateRefs', 'bg', 'tag'] as const;

export type NodeKey = (typeof NODE_KEYS)[number];

/** The background slots of a node, in canonical order (PHP `SettingsForm::BG_SLOTS`, pinned by canonical-presets.json). */
export const BG_SLOTS = ['image', 'hover'] as const;

export type BgSlot = (typeof BG_SLOTS)[number];

/** A node's background image uids; present in canonical settings only when one slot is set. */
export interface BgSlots {
  readonly image: string | null;
  readonly hover: string | null;
}

/** The settings of one node. In canonical form only the set fields are present. */
export interface NodeSettings {
  readonly style?: Readonly<Record<string, StyleValue>>;
  readonly extra?: string;
  readonly ref?: string;
  /** The style presets the node takes while its item or component is hovered, by state key (P10). */
  readonly stateRefs?: Readonly<Record<string, string>>;
  readonly bg?: BgSlots;
  /** The text's HTML tag when it differs from the manifest's (P12): a heading level or `p`. */
  readonly tag?: string;
}

/** Preset settings. In canonical form every section is present and ordered. */
export interface Settings {
  readonly nodes: Readonly<Record<string, NodeSettings>>;
  readonly toggles: Readonly<Record<string, boolean>>;
  readonly options: Readonly<Record<string, string>>;
  readonly refs: Readonly<Record<string, string>>;
  readonly samples: Readonly<Record<string, string>>;
}

/** A mutable node, as a command's draft holds it. */
export interface NodeSettingsDraft {
  style?: Record<string, StyleValue>;
  extra?: string;
  ref?: string;
  stateRefs?: Record<string, string>;
  bg?: { image: string | null; hover: string | null };
  tag?: string;
}

/** Mutable settings handed to `Command.apply()`; the store canonicalizes the result. */
export interface SettingsDraft {
  nodes: Record<string, NodeSettingsDraft>;
  toggles: Record<string, boolean>;
  options: Record<string, string>;
  refs: Record<string, string>;
  samples: Record<string, string>;
}

/**
 * Where a style value applies: a breakpoint key (`base`, `sm`, …) and a state key (`hover`), or null for
 * no state. `'base'` as a state is read as null.
 */
export interface StyleScope {
  readonly bp: string;
  readonly state: string | null;
}
