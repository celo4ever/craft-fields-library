/**
 * The row context (P7): what a panel row tells the widget it renders about the row's value, so the
 * widget's label can show it the way Webflow and Framer do (a coloured label, a reset, the values per
 * breakpoint) without every widget taking more props. GroupRow provides it; WidgetFrame reads it.
 */
import type { InjectionKey, Ref } from 'vue';
import type { WidgetScope } from './types';

/** Where the value the row shows comes from: its own scope, a smaller breakpoint, or nowhere. */
export type RowStatus = 'set' | 'inherited' | 'empty';

/** One stored value of the group, for the values popover. */
export interface RowEntry {
  /** The style-map key (`base`, `md`, `hover`, `md:hover`). */
  readonly key: string;
  readonly scope: WidgetScope;
  /** The scope as the editor names it (`Tablet`, `Base Hover`). */
  readonly scopeLabel: string;
  readonly valueLabel: string;
  /** The row edits this key. */
  readonly current: boolean;
}

/** What GroupRow provides to the widget it renders. */
export interface RowContext {
  readonly status: RowStatus;
  /** The scope label the inherited value comes from, or null. */
  readonly inheritedFrom: string | null;
  /**
   * What the element's text style gives the group at the row's breakpoint (`Heading 1 · 56px`), while the row sets
   * nothing and inherits nothing, so the value it draws with shows; else null.
   */
  readonly fromStyle: string | null;
  /** Every stored value of the group, in stored order. */
  readonly entries: ReadonlyArray<RowEntry>;
  /** The group has no per-breakpoint values and the tab is not Base: it applies at every size. */
  readonly allSizes: boolean;
  /** The prefixed class of the value the row shows, or null. */
  readonly copyText: string | null;
  /** Advanced classes that belong to this group. */
  readonly custom: ReadonlyArray<string>;
  /** An alignment's icons turn a quarter: the cross axis they follow runs top to bottom (the row model's `turned`). */
  readonly turned?: boolean;
  readonly disabled: boolean;
  /** Clears the value at the row's scope. */
  reset(): void;
  /** Switches the view to scope (its breakpoint tab and state tab). */
  select(scope: WidgetScope): void;
}

/** The injection key of the row context, provided as a ref so the label follows the row's changes. */
export const ROW_CONTEXT: InjectionKey<Readonly<Ref<RowContext>>> = Symbol('fl-row-context');
