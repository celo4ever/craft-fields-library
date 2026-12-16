import type { Usage } from '../types/api';
/**
 * The import assembly line as the CP reads it (docs/figma/ASSEMBLY-LINE.md §7): the payloads of
 * `line\LineApi`, booted by the Imports pages (`PresetsCpController::boot()`: `line`, `review`) and answered by
 * `GET/POST api/line/...`.
 */

/** A station of the line, in line order. */
export type Station = 'design' | 'ready' | 'check' | 'review' | 'ok';

/** Where a problem is fixed. */
export type ProblemTarget = 'figma' | 'preset' | 'importer';

/** A problem's status: still to fix (open, sent) or closed (resolved, dismissed). */
export type ProblemStatus = 'open' | 'sent' | 'resolved' | 'dismissed';

/** Where a problem comes from: the plan's modules, the verify report, or a person. */
export type ProblemSource = 'contract' | 'interpret' | 'translate' | 'model' | 'fidelity' | 'range' | 'focus' | 'manual';

/** The Figma Dev Mode status a sync read (unknown: not read where Figma marks it). */
export type FigmaStatus = 'none' | 'ready' | 'completed' | 'unknown';

/** A person's verdict on an import. */
export type Verdict = 'ok' | 'review';

/** One item of a file's board (`LineApi::row()`). */
export interface LineRow {
  readonly fileKey: string;
  readonly nodeId: string;
  /** The component set's Figma name, null when the line does not know it. */
  readonly name: string | null;
  /** The imported component's handle, null for a set no package imports yet. */
  readonly handle: string | null;
  readonly imported: boolean;
  readonly station: Station;
  /** Its open and sent problems. */
  readonly openProblems: number;
  /** The Figma status of its last sync, null before a sync read it. */
  readonly figmaStatus: FigmaStatus | null;
  readonly figmaSyncedAt: string | null;
  /** The CP URL of its review page. */
  readonly review: string;
  /** The commands that import it ([] when it is imported). */
  readonly commands: ReadonlyArray<string>;
}

/** One Figma file's board (`LineApi::filesOf()`). */
export interface LineFile {
  readonly fileKey: string;
  /** The import's file name, null for a file no package imports from. */
  readonly name: string | null;
  readonly imported: boolean;
  readonly counts: Readonly<Record<Station, number>>;
  readonly items: ReadonlyArray<LineRow>;
}

/** The line's part of the Imports pages' boot. */
export interface LineBoot {
  readonly files: ReadonlyArray<LineFile>;
}

/** A problem as an item's view gives it (`Problem::payload()` with its labels and links). */
export interface LineProblem {
  readonly id: number;
  readonly itemId: number;
  readonly source: ProblemSource;
  readonly code: string | null;
  readonly severity: string | null;
  readonly message: string;
  readonly fix: string | null;
  /** Its code's explanation in the user guide's words (`ProblemTexts`), null for a person's problem or an unknown code. */
  readonly plain: { readonly what: string; readonly fix: string | null } | null;
  readonly target: ProblemTarget;
  readonly figmaNodeId: string | null;
  readonly cmsNode: string | null;
  readonly presetUid: string | null;
  readonly breakpoint: string | null;
  readonly key: string | null;
  readonly status: ProblemStatus;
  readonly channelRef: string | null;
  readonly createdBy: number | null;
  readonly resolvedBy: number | null;
  readonly resolvedAt: string | null;
  readonly dateCreated: string | null;
  readonly dateUpdated: string | null;
  /** The label of its CMS node, null when it names none. */
  readonly nodeLabel: string | null;
  /** Its Figma layer's URL, null when it names none. */
  readonly figmaUrl: string | null;
  /** The preset editor opened on its node, null when it names no preset. */
  readonly editorUrl: string | null;
}

/** An item row (`Line::itemPayload()`). */
export interface LineItem {
  readonly id: number;
  readonly fileKey: string;
  readonly nodeId: string;
  readonly name: string | null;
  readonly figmaStatus: FigmaStatus;
  readonly figmaHash: string | null;
  readonly figmaSyncedAt: string | null;
  readonly verdict: Verdict | null;
  readonly verdictHash: string | null;
  readonly verdictBy: number | null;
  readonly verdictAt: string | null;
  readonly note: string | null;
  readonly dateCreated: string | null;
  readonly dateUpdated: string | null;
}

/** An event of an item's history (`Line::history()`). */
export interface LineEvent {
  readonly id: number;
  readonly itemId: number;
  readonly type: 'synced' | 'checked' | 'verdict' | 'problem' | 'sent' | 'comment_resolved' | 'check_requested';
  readonly data: Readonly<Record<string, unknown>>;
  readonly userId: number | null;
  readonly userName: string | null;
  readonly dateCreated: string | null;
}

/** Which item: its Figma file and node, and the import of it when a package imports it. */
export interface LineAddress {
  readonly fileKey: string;
  readonly nodeId: string;
  readonly handle: string | null;
}

/** An item as its review page shows it (`LineApi::view()`). */
export interface LineView {
  readonly ref: LineAddress & { readonly name: string | null; readonly imported: boolean; readonly importHash: string | null; readonly buildHash: string | null };
  readonly item: LineItem | null;
  readonly station: Station;
  readonly problems: ReadonlyArray<LineProblem>;
  readonly counts: Readonly<Record<ProblemStatus, number>>;
  readonly history: ReadonlyArray<LineEvent>;
  /** The channels that can deliver on this site, with how many of the item's problems each takes and, for one that
   *  resends (Figma), how many sent ones a resend posts again (null for one that does not). */
  readonly channels: ReadonlyArray<{ readonly key: string; readonly takes: number; readonly resends: number | null }>;
  /** The targets a problem may take on this site: Figma and the preset editor, and the importer where the plugin makers' QA is on. */
  readonly targets?: ReadonlyArray<ProblemTarget>;
  readonly links: {
    readonly figma: string;
    readonly file: string;
    readonly grid: string | null;
    readonly editor: string | null;
    readonly review: string;
  };
  /** The component's nodes a problem may name ([] when it is not imported). */
  readonly nodes: ReadonlyArray<{ readonly id: string; readonly label: string }>;
  readonly breakpoints: ReadonlyArray<string>;
  readonly commands: ReadonlyArray<string>;
  /** The tokens of the import's Figma file the Brand draws otherwise since it was loaded (PHP FoundationsMerge::edits()):
   *  notes, not problems, since «Check automatically» measures the file's values. [] for an import of another file. */
  readonly brandEdits: ReadonlyArray<BrandEdit>;
}

/** One token the Brand draws otherwise than its Figma file: a token, or a field of a text style ('textStyle:h1.letterSpacings'). */
export interface BrandEdit {
  readonly key: string;
  readonly kind: string;
  readonly slug: string;
  readonly field: string | null;
  /** The file's value: a colour's hex, a length, a style field's value or its map per breakpoint. */
  readonly figma: unknown;
  /** The Brand's value, null for a token it no longer has. */
  readonly brand: unknown;
}

/** What «Check automatically» measures: the import's plan (a figma-structure@1 document) and its default preset's
 *  preview frame, as stored (`LineApi::measure()`). */
export interface LineMeasureSpec {
  readonly structure: Readonly<Record<string, unknown>>;
  readonly previewUrl: string;
}

/** A check's counts (`Line::check()`): the problems it added, found again, reopened and resolved, and the station. */
export interface LineCheck {
  readonly added: number;
  readonly kept: number;
  readonly reopened: number;
  readonly resolved: number;
  readonly station: Station;
}

/** What a write on an item answers: the line's result and the item's view after it. */
export interface LineWrite<R> {
  readonly result: R;
  readonly view: LineView;
}

/** What a delivery produced: the channel, its output for a person, and the problems it posted. */
export interface LineDelivery {
  readonly channel: string;
  readonly output: string | null;
  readonly posted: ReadonlyArray<number>;
}

/** What taking a Figma file off the line removed (`POST api/line/files/<fileKey>/forget`). */
export interface LineForget {
  readonly fileKey: string;
  readonly items: number;
  readonly problems: number;
  readonly events: number;
}

/** What `POST api/imports/<component>/presets/<preset>/drop` answers: the preset out of the import for good. */
export interface ImportDrop {
  readonly preset: string;
  readonly uid: string;
  /** The package files the rebuild wrote, and those it removed (the preset's file among them). */
  readonly files: ReadonlyArray<string>;
  readonly removed: ReadonlyArray<string>;
}

/** What a removal of imports answers: the components removed, in order, and each step's line. */
export interface ImportRemoval {
  readonly removed: ReadonlyArray<string>;
  readonly lines: ReadonlyArray<string>;
}

/**
 * What a refused removal carries: one import's users (a 409 `in_use` of one component), every refused import's users
 * by handle (a file's), or, when a step failed, what was removed before it.
 */
export type ImportRemovalRefusal =
  | Usage
  | { readonly components: Readonly<Record<string, Usage | null>> }
  | { readonly removed: ReadonlyArray<string>; readonly failed: string; readonly lines: ReadonlyArray<string> };

/** A warning of a set a sync read, of an item on the line. */
export interface LineSyncWarning {
  readonly nodeId: string;
  readonly name: string;
  readonly code: string;
  readonly message: string;
}

/** A Figma comment the line posted that the designer resolved, read back by a sync. */
export interface LineCommentResolved {
  readonly name: string;
  readonly nodeId: string;
  readonly commentId: string;
  readonly resolvedAt: string;
  readonly problems: ReadonlyArray<number>;
}

/** The comments a sync read back (`CommentReadback::file()`): read only where problems were sent to Figma. */
export interface LineSyncComments {
  readonly read: boolean;
  readonly resolved: ReadonlyArray<LineCommentResolved>;
  /** The ids of sent comments the file no longer has (their author deleted them). */
  readonly gone: ReadonlyArray<string>;
  /** Why they were not read: forbidden when the token lacks file_comments:read. */
  readonly error: { readonly forbidden: boolean; readonly message: string } | null;
}

/** What a sync answers: what Figma gave, and the file's board after it. */
export interface LineSync {
  readonly sync: {
    readonly fileKey: string;
    readonly fileName: string;
    readonly version: string;
    readonly lastModified: string;
    readonly sets: number;
    readonly warnings: ReadonlyArray<LineSyncWarning>;
    readonly comments: LineSyncComments;
  };
  readonly file: LineFile;
}

/** The body of a new problem. */
export interface LineProblemInput {
  readonly message: string;
  readonly target: ProblemTarget;
  readonly node?: string | null;
  readonly breakpoint?: string | null;
}
