/**
 * Brand types (docs/specs/BRAND-TOKENS.md §2): the model `GET/POST api/brand` exchanges, the API data and the page boot
 * data.
 */

/** Where a font loads from. */
export type FontSource = 'google' | 'link' | 'upload';

/** A breakpoint a text style may set a value at (PHP BrandModel::BREAKPOINTS). */
export type Breakpoint = 'base' | 'sm' | 'md' | 'lg' | 'xl';

/** A text style's values per breakpoint: base always, another breakpoint only where it differs. */
export type PerBreakpoint = { base: number } & Partial<Record<Exclude<Breakpoint, 'base'>, number>>;

/**
 * A colour group (PHP BrandModel): primary, secondary (off by default), neutral and the Brand's own. `slug` names its
 * colours ('<slug>-<stop>'); the page gives a group it creates its slug, which never changes once stored.
 */
export interface ColorGroup {
  slug: string;
  name: string;
  role: string;
  enabled: boolean;
}

/**
 * A colour: a stop of a group ('<group>-<stop>'), or a named colour of no group. `name` is the name a person reads
 * (a Figma variable's, 'navy / bg'), '' for a stop.
 */
export interface BrandColor {
  slug: string;
  group: string | null;
  hex: string;
  name: string;
}

/** A text mark's decoration, as a Figma mark's (PHP FigmaFoundations::DECORATIONS). */
export type MarkDecoration = 'underline' | 'line-through';

/** A text style's or a mark's case: a CSS text-transform or font-variant-caps value (PHP FigmaFoundations::CASES). */
export type TextCase = 'uppercase' | 'lowercase' | 'capitalize' | 'small-caps' | 'all-small-caps';

/** A stop of a mark's gradient fill: a colour slug, or null for none, its opacity (0–1) and its position (0–100). */
export interface MarkFillStop {
  color: string | null;
  opacity: number;
  position: number;
}

/**
 * A Figma fill a mark's colour cannot say (PHP BrandMarks): one colour below full opacity, or a gradient at an angle
 * (deg).
 */
export type MarkFill = { color: string | null; opacity: number } | { gradient: { angle: number; stops: MarkFillStop[] } };

/**
 * A text mark (PHP BrandMarks, docs/figma/TEXT-MARKS.md): the Brand's own, or one its Figma source declares. `uid`
 * and `slug` are null/'' until the server stores it; `color` is null, 'gradient' (the Brand's gradient) or a colour
 * slug, and a mark sets a colour or a `fill`, not both; `font` a font slug; `italic` true, false (upright) or null;
 * `letterSpacing` in em; `size` the slug of a text style whose size it takes. Null leaves that property as the text
 * has it.
 */
export interface BrandMark {
  uid: string | null;
  name: string;
  slug: string;
  color: string | null;
  fill: MarkFill | null;
  font: string | null;
  weight: number | null;
  italic: boolean | null;
  letterSpacing: number | null;
  size: string | null;
  case: TextCase | null;
  decoration: MarkDecoration | null;
}

/** A system font sized to a Brand font's metrics (PHP FontFallback): percentages, measured for a link or upload. */
export interface FontFallbackModel {
  local: 'Arial' | 'Times New Roman' | 'Courier New';
  sizeAdjust: number;
  ascent: number;
  descent: number;
  lineGap: number;
}

/** A font. `assetId` is input-only: the id Craft's element selector returns, turned into `assetUid` on save. */
export interface BrandFont {
  slug: string;
  family: string;
  source: FontSource;
  url: string;
  assetUid: string | null;
  assetId?: number;
  /** The fallback the Brand page measured for a link or upload font; null for a Google font or until measured. */
  fallback: FontFallbackModel | null;
}

/**
 * A text style: its font (a font slug), weight, italic and case, and per breakpoint its size (px), line height and
 * letter spacing (em). `lineHeightUnit` 'percent' rounds the line height to the pixel at the element's size, as Figma
 * lays it out; 'auto' is Figma's AUTO, the font's own (CSS normal), its ratio unused; 'px' and null leave it unitless.
 */
export interface TextStyle {
  slug: string;
  name: string;
  font: string;
  weight: number;
  italic: boolean;
  case: TextCase | null;
  lineHeightUnit: 'percent' | 'px' | 'auto' | null;
  sizes: PerBreakpoint;
  lineHeights: PerBreakpoint;
  letterSpacings: PerBreakpoint;
}

/** A spacing or radius token; `name` is the name a person reads (a Figma variable's), '' when it has none. */
export interface LengthToken {
  slug: string;
  value: string;
  name: string;
}

/**
 * The Figma file the Brand was last loaded from (PHP FoundationsMerge): its file, when it was exported and loaded, and
 * its foundations as loaded (PHP FigmaFoundations, without its source), which the next load compares with. A load
 * writes it; the page sends it back as it came.
 */
export interface BrandSource {
  readonly fileKey: string;
  readonly fileName: string;
  readonly exportedAt: string;
  readonly fingerprint: string | null;
  readonly loadedAt: string | null;
  readonly foundations: Readonly<Record<string, unknown>>;
}

/**
 * The Brand model, schema 2 (docs/specs/BRAND-TOKENS.md §2, PHP BrandModel): every list holds the library's names
 * (BrandNames) and may hold more. The page edits it in place, so what it does not edit is sent back as it came.
 */
/** A Background tone (PHP BrandGrounds::TONES). */
export type GroundTone = 'page' | 'tinted' | 'dark' | 'brand';

/** An ink token a tone gives a colour (PHP BrandGrounds::INKS). */
export type GroundInk = 'ink-strong' | 'ink' | 'ink-body' | 'ink-soft' | 'ink-muted' | 'ink-accent' | 'ink-accent-strong' | 'ink-surface' | 'ink-surface-accent';

/** A motion timing token (PHP BrandTiming::DEFAULTS). */
export type TimingToken = 'fast' | 'base' | 'slow' | 'page' | 'easeOut' | 'easeInOut' | 'stagger' | 'staggerSpan';

/** The motion timing (PHP BrandTiming): fast, base, slow, page, stagger and staggerSpan in ms, easeOut and easeInOut CSS easings. */
export interface BrandTiming {
  fast: number;
  base: number;
  slow: number;
  page: number;
  easeOut: string;
  easeInOut: string;
  stagger: number;
  staggerSpan: number;
}

/** `GET api/brand/motion-sample` (PHP brand\MotionSample): the texts the Motion tab's mock of the site is drawn with. */
export interface MotionSample {
  readonly name: string;
  readonly host: string;
  /** The header's first four link labels, the fallbacks' where it has fewer. */
  readonly links: ReadonlyArray<string>;
  /** The Home's first headline as plain text, else the site's name. */
  readonly headline: string;
}

/** A motion system choice (PHP BrandMotionSystem::CHOICES), each 'auto' or one of its options. */
export type MotionChoice = 'rhythm' | 'navHover' | 'buttonHover' | 'titleEntrance' | 'scrollIndicator' | 'scrollPace' | 'listHover' | 'scrollReveal' | 'viewTransition';

/** A rhythm of the motion system (PHP BrandMotionSystem::RHYTHMS). */
export type MotionRhythm = 'soft' | 'quiet' | 'lively' | 'crisp';

/** A value each rhythm sets (PHP BrandMotionSystem::RHYTHMS' columns). */
export type RhythmValue = 'ease' | 'curtainEase' | 'navMs' | 'enterMs' | 'leaveMs' | 'frameMs' | 'charDelayMs' | 'wordDelayMs' | 'charOffset' | 'frameScale' | 'dimOpacity' | 'progressPx' | 'slidePx' | 'scrollShiftPx';

/** A colour the motion system draws with (PHP BrandMotionSystem::COLOURS). */
export type MotionColour = 'ink' | 'paper' | 'surface' | 'tint' | 'rule';

/** A value of the motion system (PHP BrandMotionSystem::VALUES). */
export type MotionValue = RhythmValue | MotionColour
  | 'lineThickness' | 'centerLineThickness' | 'lineOffset' | 'dotSize' | 'dotOffset' | 'blockPadding' | 'invertMs' | 'liftPx' | 'arrowPx'
  | 'wordOffset' | 'riseOffset' | 'fadeOffset' | 'clipOffset'
  | 'hairlineOpacity' | 'railWidth' | 'railHeight' | 'railInset' | 'railRadius' | 'railScrollbar' | 'percentInset' | 'percentSize' | 'percentPadding' | 'percentOpacity' | 'percentFont' | 'indicatorLayer'
  | 'scrubScale' | 'scrubOpacity' | 'scrubFrom' | 'scrubTo' | 'viewOffset' | 'paceSmooth' | 'paceInertia' | 'linkGlide';

/** How a motion value is written (PHP BrandMotionSystem::VALUES' kinds). */
export type MotionValueKind = 'ms' | 'px' | 'em' | 'vh' | 'factor' | 'int' | 'curve' | 'pair' | 'colour' | 'font' | 'switch';

export interface BrandModel {
  schema: 2;
  uid: string;
  colorGroups: ColorGroup[];
  colors: BrandColor[];
  gradient: { enabled: boolean; from: string | null; to: string | null };
  /** The colour each ink takes on each Background tone: a colour slug, white or black, '<colour>/<1–99>' below full. */
  grounds: Record<GroundTone, Record<GroundInk, string>>;
  fonts: BrandFont[];
  textStyles: TextStyle[];
  spacing: LengthToken[];
  radius: LengthToken[];
  layout: { sectionPy: string; sectionPx: string; sectionMax: string };
  /** The text marks: the Brand's own, edited on the Typography tab, and those its source declares, shown read-only. */
  marks: BrandMark[];
  /** The motions a preset's Motion plays: the library's, then the Brand's own (PHP BrandMotions). */
  motions: BrandMotion[];
  /** The durations and curves transitions and motions follow when a preset names a token. */
  timing: BrandTiming;
  /** Whether the site's pages crossfade into each other where the browser offers it (PHP BrandCss::PAGE_TRANSITION). */
  pageTransition: boolean;
  /** The motion system's choices, each 'auto' or one of its options (docs/specs/MOTION-SYSTEM.md). */
  motionSystem: Record<MotionChoice, string>;
  /**
   * The motion values the site set, over its rhythm's (PHP BrandMotionSystem::values()). The server sends an empty map as
   * [], which the store holds as an object from the moment it receives it (store.ts received()).
   */
  motionValues: Partial<Record<MotionValue, number | string>>;
  /** The Figma file the Brand was last loaded from, or null. */
  source: BrandSource | null;
}

/** A motion's keyframe: its selectors ('from', 'to' or percentages) and its declarations, [property, value]. */
export interface MotionKeyframe {
  at: string[];
  declarations: Array<[string, string]>;
}

/** A Brand duration a motion may follow instead of its own ms (PHP BrandMotions::DURATION_TOKENS). */
export type MotionDurationToken = 'fast' | 'base' | 'slow';

/**
 * A Brand motion (PHP BrandMotions): its keyframes, its duration in ms or a Brand duration, its CSS easing or a Brand curve
 * (brand-out, brand-in-out) and its repeats, 1 to 10 or 'infinite'.
 */
export interface BrandMotion {
  /** Fixed when saved, '' for a new motion until then. */
  slug: string;
  name: string;
  keyframes: MotionKeyframe[];
  duration: number | MotionDurationToken;
  easing: string;
  iterations: string;
}

/** A font file asset. */
export interface BrandAsset {
  readonly uid: string;
  readonly title: string;
  readonly filename: string;
  readonly url: string | null;
}

/** A text mark's specimen (PHP BrandMarks::specimens()): its name and its inline CSS, with hex colours and families. */
export interface MarkSpecimen {
  readonly name: string;
  readonly css: string;
}

/** `GET/POST api/brand` data. */
export interface BrandData {
  readonly brand: BrandModel;
  readonly version: string;
  readonly canEdit: boolean;
  /** Whether the user may set or change a link font's stylesheet URL: an admin's (SECURITY-REVIEW-2026-11.md F23). */
  readonly mayLink: boolean;
  readonly assets: Readonly<Record<string, BrandAsset>>;
  /** The specimens of the marks the Brand's source declares, by slug; read-only on the page. */
  readonly marks: Readonly<Record<string, MarkSpecimen>>;
  /**
   * Where each token the Brand's Figma file holds stands, by '<kind>:<slug>' (PHP FoundationsMerge::provenance()):
   * as the file gave it, or edited since; a token left out is the Brand's own.
   */
  readonly provenance?: Readonly<Record<string, Provenance>>;
}

/** A token of the Brand's Figma file: as the file gave it, or edited in the Brand since. */
export type Provenance = 'figma' | 'edited';

/** A choice for a row of a Figma load (PHP FoundationsMerge::TAKE, KEEP, REMOVE). */
export type FigmaChoice = 'take' | 'keep' | 'remove';

/**
 * Where a token stands between the Figma export and the Brand (PHP FoundationsMerge): new in Figma, changed in Figma,
 * changed in the Brand, changed in both, or removed in Figma.
 */
export type FigmaStatus = 'new' | 'figma' | 'brand' | 'both' | 'removed';

/** A row of a Figma load: one token, or one field of a text style, the Figma export and the Brand differ on. */
export interface FigmaRow {
  readonly key: string;
  readonly kind: 'font' | 'color' | 'textStyle' | 'spacing' | 'radius' | 'layout' | 'mark';
  readonly slug: string;
  readonly field: string | null;
  readonly figma: unknown;
  readonly brand: unknown;
  readonly status: FigmaStatus;
  /** The choice the load takes when none is given; null for a «both» row, which must be chosen. */
  readonly default: FigmaChoice | null;
  readonly choices: ReadonlyArray<FigmaChoice>;
}

/** The state of the Figma export on disk (PHP FoundationsExport::state()). */
export type FigmaExportState = 'missing' | 'unreadable' | 'refused' | 'invalid' | 'ready';

/** A Figma file named by an export or the Brand's source. */
export interface FigmaFileRef {
  readonly fileKey: string;
  readonly fileName: string;
  readonly exportedAt: string;
}

/** `GET api/brand/figma`: the Brand's «Figma» tab (PHP Brand::figmaView()). */
export interface FigmaView {
  /** The Figma file the Brand was last loaded from, or null. */
  readonly source: (FigmaFileRef & { readonly fingerprint: string | null; readonly loadedAt: string | null }) | null;
  readonly export: {
    readonly state: FigmaExportState;
    readonly file: FigmaFileRef | null;
    readonly fingerprint: string | null;
    /** What a load of this export posts back, so a changed export is refused (409 export_changed). */
    readonly stamp: string | null;
    readonly lines: ReadonlyArray<string>;
    readonly errors: ReadonlyArray<string>;
    /** It is the export of the Brand's source file. */
    readonly sameFile: boolean;
    /** It is the file as last loaded: nothing in Figma changed since. */
    readonly loaded: boolean;
  };
  readonly rows: ReadonlyArray<FigmaRow>;
  /** What in the export refuses every load. */
  readonly errors: ReadonlyArray<string>;
  readonly notes: ReadonlyArray<string>;
  /** The library names the export does not fill, as row keys. */
  readonly unfilled: ReadonlyArray<string>;
  /** The Brand's version the view was computed for; a load posts it back. */
  readonly version: string;
}

/** `POST api/brand/figma`: the Brand loaded (or already holding the export), with its new view. */
export interface FigmaApplied extends BrandData {
  readonly figma: FigmaView;
  readonly status: 'saved' | 'unchanged';
}

/** What a refused `POST api/brand/figma` carries on a 409: the Brand now and its fresh view. */
export interface FigmaRefusal extends BrandData {
  readonly figma: FigmaView;
}

/**
 * A Brand file (`fields-library-brand@2`, docs/specs/P4-BRAND.md §9): the whole Brand as Project Config stores it, the
 * Figma file it was loaded from included, with when it was saved and on which site. The server still reads an `@1` file.
 */
export interface BrandFile {
  readonly schema: string;
  readonly savedAt: string;
  readonly site: string;
  readonly brand: Readonly<Record<string, unknown>>;
}

/** What loading a Brand file answers: the Brand data, what it changes, and whether it was only a preview. */
export interface BrandLoad extends BrandData {
  readonly changes: ReadonlyArray<string>;
  readonly dryRun: boolean;
}

/** A preset the live component preview can show. */
export interface PreviewPreset {
  readonly uid: string;
  readonly component: string;
  readonly handle: string;
  readonly name: string;
  /** False while the preset waits for its Brand (another design system's): it draws with tokens of another file's Brand. */
  readonly active: boolean;
}

/** The page's `data-boot` JSON. */
export interface BrandBoot extends BrandData {
  readonly urls: { readonly api: string; readonly preview: string; readonly cp: string };
  readonly csrfTokenName: string;
  readonly csrfToken: string;
  readonly googleFamilies: ReadonlyArray<string>;
  readonly previewPresets: ReadonlyArray<PreviewPreset>;
  /** Whether CKEditor for Craft is installed: its «Styles» menu is where editors apply the text marks. */
  readonly ckeditor: boolean;
}

/** An advisory audit finding (E103, E106, E107). */
export interface Finding {
  readonly rule: string;
  readonly status: 'ok' | 'warn';
  readonly message: string;
}

/** The tabs of the page (E96). */
export type BrandTab = 'colors' | 'typography' | 'spacing' | 'motion' | 'figma';

/** The tabs of the page, in order; a URL's `tab` parameter opens one of them. */
export const BRAND_TABS: ReadonlyArray<BrandTab> = ['colors', 'typography', 'spacing', 'motion', 'figma'];
