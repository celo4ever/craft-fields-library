/** The PresetField picker data (`PresetField::pickerData()`, P4-CONTRACTS §7.5). */

/** One preset choice. */
export interface PickerOption {
  readonly uid: string;
  readonly name: string;
  readonly handle: string;
  readonly variant: string;
  readonly variantLabel: string;
  readonly isDefault: boolean;
}

/** The UI strings, translated by the server; `missing` holds a `{uid}` placeholder. */
export interface PickerLabels {
  readonly none: string;
  readonly missing: string;
  readonly search: string;
  readonly empty: string;
  readonly choose: string;
  readonly edit: string;
  readonly default: string;
}

/** The data-fl-preset-picker JSON. */
export interface PickerData {
  readonly component: string | null;
  readonly value: string | null;
  readonly options: ReadonlyArray<PickerOption>;
  readonly grouped: boolean;
  readonly missing: string | null;
  /** The uid of the preset an empty value draws (the component's default), or null when the block's preset chooses. */
  readonly fallback: string | null;
  readonly urls: { readonly preview: string | null; readonly editor: string | null };
  readonly labels: PickerLabels;
  /** The page the block sits on and the block's slot, which «Edit preset» opens the saved preset in; null for none. */
  readonly context?: { readonly value: string; readonly slot: string } | null;
}

/** A row of the listbox: the "None" choice, a missing value, or a preset. */
export interface PickerChoice {
  readonly uid: string;
  readonly label: string;
  readonly option: PickerOption | null;
}
