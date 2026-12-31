/**
 * The site runtime (resources/runtime/index.js, HOOKS.md §8). The bridge bundles it to re-run `init(root)`
 * after a `replace`; its state lives on the document, so this copy and the frame's own copy share it.
 */
declare module '*/runtime/index.js' {
  export interface RuntimeInitOptions {
    readonly EmblaCarousel?: unknown;
    readonly Autoplay?: unknown;
    readonly smoothScroll?: boolean;
  }

  export function init(root?: Document | Element | DocumentFragment, options?: RuntimeInitOptions): void;
  export function destroy(root?: Document | Element | DocumentFragment): void;
}

/**
 * The runtime's carousels (resources/runtime/carousel.js, HOOKS.md §3): the bridge stops those of the markup a server
 * render replaces, so no timer or listener of theirs outlives it.
 */
declare module '*/runtime/carousel.js' {
  export function destroyCarousels(root: Document | Element | DocumentFragment): void;
}

/**
 * The runtime's nav hooks (resources/runtime/nav.js, HOOKS.md §1): the bridge pins preview states with the
 * runtime's own open and closed markup, so both sides share one vocabulary.
 */
declare module '*/runtime/nav.js' {
  export const DROPDOWN: string;
  export const TOGGLE: string;
  export const BAR: string;
  export const PREVIEW_STATES: Readonly<{ dropdowns: string; menu: string; subLists: string }>;

  export function applyDropdown(dropdown: Element, open: boolean): void;
  export function decorateToggle(button: Element, open: boolean): void;
  export function showToggleTarget(target: Element, open: boolean): void;
  export function toggleTarget(doc: Document, button: Element): HTMLElement | null;
}

/**
 * The runtime's tabs (resources/runtime/tabs.js, HOOKS.md §9): the bridge keeps the tab the preview shows across a
 * server render and opens the panel of a selected element no panel shows.
 */
declare module '*/runtime/tabs.js' {
  export function shownTab(group: Element): string | null;
  export function showTab(group: Element, key: string): void;
  export function revealTab(el: Element): void;
}
