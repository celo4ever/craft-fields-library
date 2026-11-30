import { type App, createApp } from 'vue';
import { type Pinia, createPinia } from 'pinia';
import EditorApp from './EditorApp.vue';
import type { EditorPanes } from './panes';
import type { FetchLike } from '../../api/http';
import { useBootStore } from '../../store/boot';
import { useEditorStore } from '../../store/editor';
import { useLineReviewStore } from '../../store/lineReview';
import { useViewStore } from '../../store/view';
import type { Bootstrap } from '../../types/api';

/** Raised when the page's boot data is missing or not a bootstrap object. */
export class BootDataError extends Error {
  /**
   * @pre none.
   * @post this.name === 'BootDataError'.
   */
  constructor(message: string) {
    super(message);
    this.name = 'BootDataError';
  }
}

/**
 * @pre none.
 * @post Returns the bootstrap parsed from el's `data-boot` JSON; throws BootDataError when it is missing,
 *       not JSON, or lacks the registry, manifest, urls or preset the editor needs.
 */
export function readBoot(el: Element): Bootstrap {
  const raw = el.getAttribute('data-boot');
  if (raw === null || raw.trim() === '') {
    throw new BootDataError('The editor mount point has no data-boot attribute.');
  }
  let data: unknown;
  try {
    data = JSON.parse(raw);
  } catch (error) {
    throw new BootDataError(`The editor boot data is not valid JSON: ${error instanceof Error ? error.message : String(error)}`);
  }
  if (typeof data !== 'object' || data === null) {
    throw new BootDataError('The editor boot data is not an object.');
  }
  const boot = data as Partial<Bootstrap>;
  for (const key of ['registry', 'manifest', 'urls', 'preset'] as const) {
    if (typeof boot[key] !== 'object' || boot[key] === null) {
      throw new BootDataError(`The editor boot data has no '${key}'.`);
    }
  }
  return { presets: [], ...boot } as Bootstrap;
}

/** Options of mountEditor(), for tests: the fetch, the panes and the page's query (default the location's). */
export interface MountOptions {
  readonly fetch?: FetchLike;
  readonly panes?: EditorPanes;
  readonly search?: string;
}

/** The query that opens the editor on an element (docs/figma/ASSEMBLY-LINE.md §7: a problem's editor link). */
export const NODE_QUERY = 'node';

/** The query that opens the editor at a breakpoint (a problem's breakpoint, §9.26). */
export const BREAKPOINT_QUERY = 'breakpoint';

/** The query that opens the panel on a tab: `review`, an import's review on the line (the Imports pages' «Review»). */
export const PANEL_QUERY = 'panel';

/**
 * @pre the stores of pinia hold the page's preset (boot and editor stores initialized, the preset loaded).
 * @post When search's `breakpoint` query is a registry breakpoint, the editor previews and edits at it; when its
 *       `node` query names an element of the edited variant, that element is selected through the editor's
 *       selection and both side panes are shown, so the tree and the panel open on it. An unknown breakpoint or
 *       an element the variant lacks changes nothing and the editor's notice says so; without the queries nothing
 *       changes. Returns the selected node, or null.
 */
export function openOnNode(pinia: Pinia, search: string): string | null {
  const query = new URLSearchParams(search);
  const id = query.get(NODE_QUERY);
  const breakpoint = query.get(BREAKPOINT_QUERY);
  const boot = useBootStore(pinia);
  const editor = useEditorStore(pinia);
  const view = useViewStore(pinia);
  const notices: string[] = [];
  if (breakpoint !== null && breakpoint !== '' && !view.setBreakpoint(breakpoint)) {
    notices.push(`The editor has no breakpoint “${breakpoint}”, so it opened at ${view.breakpoint}.`);
  }
  let selected: string | null = null;
  if (id !== null && id !== '') {
    if (boot.node(id) === null) {
      notices.push(`This preset has no element “${id}”, so the editor opened on none: the component changed since the link was made.`);
    } else {
      editor.select(id);
      view.revealPanes();
      selected = id;
    }
  }
  if (notices.length > 0) {
    view.say(notices.join(' '));
  }
  return selected;
}

/**
 * @pre the stores of pinia hold the page's preset.
 * @post When search's `panel` query is `review` and the preset is an import on the line, the panel shows its Review
 *       tab and the side panes are shown; for a preset that is no import, the editor's notice says why it opened on
 *       its design. Any other value, or none, changes nothing.
 */
export function openOnPanel(pinia: Pinia, search: string): void {
  if (new URLSearchParams(search).get(PANEL_QUERY) !== 'review') {
    return;
  }
  const view = useViewStore(pinia);
  if (!useLineReviewStore(pinia).available) {
    view.say([...(view.notice === null ? [] : [view.notice]), 'This preset is not an import on the line, so the editor opened on its design.'].join(' '));
    return;
  }
  view.setPanelMode('review');
  view.revealPanes();
}

/**
 * @pre el carries the editor `data-boot` JSON.
 * @post Returns the mounted app: Pinia installed, the boot store initialized from the boot data, the
 *       preset loaded in the editor store, the element of the page's `?node=` selected (openOnNode()) and the panel
 *       on the tab of its `?panel=` (openOnPanel()), the
 *       boot's brandNotice, customNotice and contextNotice shown (an import whose Brand is not active, docs/specs/P4-BRAND.md §9;
 *       a site template or a fork rendering the preset, docs/specs/P2-CONTRACTS.md §1.6; a page in the address that no
 *       longer holds the preset there, docs/specs/PAGE-TEMPLATES.md §4.4), the
 *       referenced style presets and, for an imported preset, its review on the import line (the panel's Review
 *       tab, the tree's marks) loading in the background, and EditorApp rendered into el. A bad boot payload
 *       renders an error notice in el and rethrows.
 */
export function mountEditor(el: HTMLElement, options: MountOptions = {}): App {
  let boot: Bootstrap;
  try {
    boot = readBoot(el);
  } catch (error) {
    el.textContent = error instanceof Error ? error.message : String(error);
    el.setAttribute('role', 'alert');
    throw error;
  }
  const pinia = createPinia();
  const app = createApp(EditorApp, options.panes !== undefined ? { panes: options.panes } : {});
  app.use(pinia);

  const bootStore = useBootStore(pinia);
  bootStore.init(boot, options.fetch !== undefined ? { fetch: options.fetch } : {});
  const editor = useEditorStore(pinia);
  if (boot.preset !== undefined) {
    editor.load(boot.preset);
    const search = options.search ?? (typeof window !== 'undefined' ? window.location.search : '');
    openOnNode(pinia, search);
    openOnPanel(pinia, search);
    const notices = [boot.brandNotice, boot.customNotice, boot.contextNotice].filter((notice): notice is string => typeof notice === 'string' && notice !== '');
    if (notices.length > 0) {
      const view = useViewStore(pinia);
      view.say([...notices, ...(view.notice === null ? [] : [view.notice])].join(' '));
    }
  }
  void bootStore.loadReferencedPresets();
  const line = useLineReviewStore(pinia);
  if (line.available) {
    void line.load();
  }

  app.mount(el);
  return app;
}
