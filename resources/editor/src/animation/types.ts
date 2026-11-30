/** The Animation field's data (`AnimationField::inputData()`, docs/specs/ANIMATIONS.md). */

/** A colour of the scene: its variable, the value the scene gives it, and the Brand colour that stands in for it. */
export interface SceneColor {
  readonly var: string;
  readonly value: string;
  readonly brand?: string | null;
}

/** Why a paste keeps nothing: it, or the scene it keeps once cleaned, is over its limit (bytes). */
export interface TooLong {
  readonly what: 'paste' | 'scene';
  readonly bytes: number;
  readonly limit: number;
}

/** A paste as the server's sanitizer reads it (`Snippet::parse()`, POST api/animation/parse). */
export interface ParsedPaste {
  readonly html: string;
  readonly css: string;
  readonly colors: ReadonlyArray<SceneColor>;
  readonly removed: ReadonlyArray<string>;
  readonly tooLong?: TooLong | null;
}

/** A stored value (`Snippet::value()`). */
export interface AnimationValue {
  readonly schema: string;
  readonly html: string;
  readonly css: string;
  readonly colors: ReadonlyArray<SceneColor>;
  readonly label: string;
}

/** A Brand colour a scene colour may take (`BrandColors::options()`). */
export interface BrandColor {
  readonly slug: string;
  readonly label: string;
  readonly hex: string;
  readonly group: string;
}

/** The UI strings, translated by the server; `removed` holds a `{list}` placeholder. */
export interface AnimationLabels {
  readonly paste: string;
  readonly pasteHelp: string;
  readonly preview: string;
  readonly colors: string;
  readonly keep: string;
  readonly search: string;
  readonly description: string;
  readonly descriptionHelp: string;
  readonly remove: string;
  /** One sentence per code of the report (`Snippet::ISSUES`). */
  readonly issues: Readonly<Record<string, string>>;
  /** The scene lists no colour, so the Brand cannot stand in for any. */
  readonly noColors: string;
  readonly empty: string;
  /** `{size}` and `{limit}` mark the sizes, in KB. */
  readonly tooLongPaste: string;
  readonly tooLongScene: string;
  readonly failed: string;
}

/** The data-fl-animation-input JSON. */
export interface AnimationData {
  readonly value: AnimationValue | null;
  readonly paste: string;
  readonly brandColors: ReadonlyArray<BrandColor>;
  readonly capsuleCss: string;
  /** The scene's root: the box its HTML is drawn in, which its root rules and the Brand colours style. */
  readonly sceneClass: string;
  readonly urls: { readonly parse: string };
  readonly csrfToken: string | null;
  readonly labels: AnimationLabels;
}

/** The names Craft gave the input's form fields (namespaced in a Matrix block or a slideout). */
export interface AnimationNames {
  readonly paste: string;
  readonly label: string;
  /** The name of a colour's field: its variable appended in brackets. */
  readonly colors: string;
}
