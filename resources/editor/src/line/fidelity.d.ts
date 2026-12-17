/**
 * What Verify measures (resources/figma/fidelity.js, CONTRACTS §8), shared by its host shooter and the CP's
 * «Check automatically» (measure.ts): the nodes a render must place, the comparison with their Figma boxes and the
 * range check between the versions.
 */
declare module '*/figma/fidelity.js' {
  export interface Box { readonly x: number; readonly y: number; readonly w: number; readonly h: number }

  export interface Target {
    readonly key: string;
    readonly id: string;
    readonly item: number;
    readonly menu: boolean;
    readonly parent: string | null;
    axis(bp: string): 'x' | 'y' | null;
    box(bp: string): Box | null;
    openBox(bp: string): Box | null;
    look(bp: string): Look;
  }

  /** What Figma draws of an element at a breakpoint: its role, its text, its fills, its layer opacity and its edge. */
  export interface Look {
    readonly role: string;
    readonly text: Readonly<Record<string, unknown>> | null;
    readonly fills: ReadonlyArray<Readonly<Record<string, unknown>>>;
    readonly opacity: number;
    readonly edge: Edge;
    readonly hoverOnly: boolean;
  }

  /** An element's strokes and their widths per side, its corners' radius and its effects, as Figma draws them. */
  export interface Edge {
    readonly strokes: ReadonlyArray<Readonly<Record<string, unknown>>>;
    readonly widths: readonly number[];
    readonly radius: readonly number[];
    readonly effects: ReadonlyArray<Readonly<Record<string, unknown>>>;
  }

  /** What an element computes (styleIn()). */
  export interface Style {
    readonly w: number;
    readonly h: number;
    readonly color: string;
    readonly background: string;
    readonly fontSize: string;
    readonly fontWeight: string;
    readonly lineHeight: string;
    readonly letterSpacing: string;
    readonly visibility: string;
    readonly opacity: string;
    readonly borderWidths: readonly string[];
    readonly borderColors: readonly string[];
    readonly outlineWidth: string;
    readonly outlineColor: string;
    readonly outlineStyle: string;
    readonly boxShadow: string;
    readonly radii: readonly number[];
  }

  /** One check of a node's look against LOOK, or what is not compared. */
  export interface LookCheck {
    readonly prop: string;
    readonly figma?: string | number;
    readonly render?: string | number;
    readonly deltaE?: number;
    readonly ok?: boolean;
    readonly skipped?: string;
  }

  export interface LookResult {
    readonly checks: ReadonlyArray<LookCheck>;
    readonly ok: boolean;
  }

  export interface NodeResult {
    readonly figma: Box | null;
    readonly render: Box | null;
    readonly delta: Box | null;
    readonly moved: { readonly x: number; readonly y: number } | null;
    readonly off: number | null;
    readonly ok: boolean;
  }

  export interface Layout {
    readonly scroll: number;
    readonly nodes: ReadonlyArray<{ readonly id: string; readonly parent: number | null; readonly box: Readonly<Record<'l' | 't' | 'r' | 'b', number>> | null }>;
  }

  export type Structure = Readonly<Record<string, unknown>>;

  /** What a focused element computes for its ring (ringIn()): its outline, and its box shadow, where a media ring's band is. */
  export interface Ring {
    readonly style: string;
    readonly width: string;
    readonly offset: string;
    readonly color: string;
    readonly shadow: string;
    readonly radii: number[];
    readonly w: number;
    readonly h: number;
  }

  /** The Brand's ring on one side, as the page computes it. */
  export interface RingLook {
    readonly style: string;
    readonly width: string;
    readonly offset: string;
    readonly color: string;
  }

  /** The media ring of a control over a picture on one side, as the page computes it, its band a box shadow. */
  export interface MediaRingLook extends RingLook {
    readonly shadow: string;
  }

  export interface RingRead {
    readonly key: string;
    readonly seen: boolean;
    readonly ring: Ring;
    readonly around: number[] | null;
    readonly want: {
      readonly outside: RingLook | null;
      readonly inside: RingLook | null;
      readonly media?: { readonly outside: MediaRingLook | null; readonly inside: MediaRingLook | null };
    };
  }

  /** How far a clip cuts a ring's outer edge, and by what (cutIn()). */
  export interface Cut {
    readonly px: number;
    readonly by: string | null;
  }

  export const TOLERANCE: number;
  export const LOOK: { readonly deltaE: number; readonly sizePx: number; readonly lineHeightPx: number; readonly letterSpacingPx: number; readonly strokePx: number; readonly radiusPx: number; readonly shadowPx: number };
  export function nodesById(structure: Structure): Record<string, Record<string, unknown>>;
  export function widthsOf(structure: Structure): Record<string, number>;
  export function targetsOf(structure: Structure): { targets: Target[]; switched: Record<string, string> };
  export function compare(targets: ReadonlyArray<Target>, measured: Record<string, Box[]>, bp: string, open?: boolean): Record<string, NodeResult>;
  export function compareLooks(targets: ReadonlyArray<Target>, styles: Record<string, Array<Style | null>>, bp: string, open?: boolean): Record<string, LookResult>;
  export function lookScore(looks: Record<string, LookResult> | ReadonlyArray<{ readonly checks: ReadonlyArray<Record<string, unknown>> }>): { checks: number; within: number };
  export function parseColor(css: string): { r: number; g: number; b: number; a: number } | null;
  export function deltaE2000(lab1: readonly number[], lab2: readonly number[]): number;
  export function rangeWidths(widths: Record<string, number>): Record<string, number[]>;
  export function rangeProblems(byId: Record<string, Record<string, unknown>>, design: Layout, at: Layout, width: number, bp: string): Array<Record<string, unknown>>;
  export function settleIn(doc?: Document): Promise<void>;
  export function unloadedIn(doc?: Document): Array<{ family: string; weight: string | null; style: string | null }>;
  export function unloadedMessage(unloaded: ReadonlyArray<{ family: string; weight: string | null; style: string | null }>, requests?: ReadonlyArray<{ url: string; reason: string }>): string;
  export function hideAdded(ids: string[], doc?: Document): string[];
  export const FOCUS_STOPS: number;
  export function focusablesIn(args: { root: string }, doc?: Document): Element[];
  export function keyboardFocus(element: Element): 'shown' | 'refused' | 'plain';
  export function ringIn(args: { root: string }, doc?: Document): RingRead | null;
  export function cutIn(args?: { selector?: string }, doc?: Document): Cut | null;
  export function compareRing(read: { ring: Ring; around: number[] | null; cut: Cut; want: RingRead['want'] }): { checks: Array<Record<string, unknown>>; ok: boolean; against?: 'media' };
  export function measureIn(args: { root: string; switched: Record<string, string> }, doc?: Document): Record<string, Box[]>;
  export function styleIn(args: { switched: Record<string, string> }, doc?: Document): Record<string, Array<Style | null>>;
  export function layoutIn(doc?: Document): Layout;
}
