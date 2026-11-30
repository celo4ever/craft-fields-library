import { type App, createApp, h } from 'vue';
import { buildUrl } from '../../api/http';
import IndexApp from '../../presets/IndexApp.vue';
import { stationFromQuery } from '../../line/board';
import { createListingState, type ListingStateOptions } from '../../presets/state';
import type { ListingBoot, ListingComponent, ListingPage, ListingUrls, ReviewFilter } from '../../presets/types';

const PAGES: ReadonlyArray<ListingPage> = ['index', 'component', 'imports', 'import', 'review'];

/** Raised when the listing page's boot data is missing or malformed. */
export class ListingBootError extends Error {
  /**
   * @pre none.
   * @post this.name === 'ListingBootError'.
   */
  constructor(message: string) {
    super(message);
    this.name = 'ListingBootError';
  }
}

/**
 * @pre none.
 * @post Returns the listing boot parsed from el's `data-boot` JSON; throws ListingBootError when it is
 *       missing, not JSON, or lacks the page, URLs, categories or components. A field a boot of the presets
 *       pages alone lacks takes its value there: the presets section, no import, every component a library
 *       one, the imports index under the plugin's URL.
 */
export function readListingBoot(el: Element): ListingBoot {
  const raw = el.getAttribute('data-boot');
  if (raw === null || raw.trim() === '') {
    throw new ListingBootError('The presets page has no data-boot attribute.');
  }
  let data: unknown;
  try {
    data = JSON.parse(raw);
  } catch (error) {
    throw new ListingBootError(`The presets page boot data is not valid JSON: ${error instanceof Error ? error.message : String(error)}`);
  }
  const boot = data as Partial<ListingBoot> | null;
  if (typeof boot !== 'object' || boot === null || !PAGES.includes(boot.page as ListingPage)) {
    throw new ListingBootError('The presets page boot data has no page.');
  }
  if (typeof boot.urls !== 'object' || boot.urls === null || !Array.isArray(boot.categories) || !Array.isArray(boot.components)) {
    throw new ListingBootError('The presets page boot data lacks its URLs, categories or components.');
  }
  const urls: ListingUrls = { ...boot.urls, imports: boot.urls.imports ?? buildUrl(boot.urls.cp, 'imports') };
  const components = boot.components.map((item): ListingComponent => ({ ...item, import: item.import ?? null, customisation: item.customisation ?? null }));
  return {
    presets: [],
    reviews: [],
    manifest: null,
    component: null,
    canEdit: false,
    csrfTokenName: '',
    csrfToken: '',
    version: 1,
    section: 'presets',
    import: null,
    imports: [],
    line: null,
    review: null,
    ...boot,
    urls,
    components,
  } as ListingBoot;
}

/**
 * @pre none.
 * @post Returns the review filter named by search's `review` query (open, resolved, none), else 'all'.
 */
export function filterFromQuery(search: string): ReviewFilter {
  const value = new URLSearchParams(search).get('review');
  return value === 'open' || value === 'resolved' || value === 'none' ? value : 'all';
}

/**
 * @pre el carries the listing `data-boot` JSON.
 * @post Returns the mounted listing app: its state built from the boot data (options.fetch / options.api
 *       for tests), the initial review filter from the page's `review` query and the initial station filter
 *       from its `station` query. A bad boot payload renders an error notice in el and rethrows.
 */
export function mountListing(el: HTMLElement, options: ListingStateOptions & { readonly search?: string } = {}): App {
  let boot: ListingBoot;
  try {
    boot = readListingBoot(el);
  } catch (error) {
    el.textContent = error instanceof Error ? error.message : String(error);
    el.setAttribute('role', 'alert');
    throw error;
  }
  const state = createListingState(boot, options);
  const search = options.search ?? (typeof window !== 'undefined' ? window.location.search : '');
  const initialFilter = filterFromQuery(search);
  const initialStation = stationFromQuery(search);
  const app = createApp({ render: () => h(IndexApp, { state, initialFilter, initialStation }) });
  app.mount(el);
  return app;
}
