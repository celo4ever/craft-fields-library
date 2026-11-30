import { type App, createApp } from 'vue';
import { createPinia } from 'pinia';
import BrandApp from '../../brand/components/BrandApp.vue';
import { createBrandApi } from '../../brand/api';
import { useBrandStore } from '../../brand/store';
import { BRAND_TABS, type BrandBoot, type BrandTab } from '../../brand/types';
import type { FetchLike } from '../../api/http';

/** Raised when the page's boot data is missing or not Brand boot data. */
export class BrandBootError extends Error {
  /**
   * @pre none.
   * @post this.name === 'BrandBootError'.
   */
  constructor(message: string) {
    super(message);
    this.name = 'BrandBootError';
  }
}

/**
 * @pre none.
 * @post Returns the boot data parsed from el's `data-boot` JSON; throws BrandBootError when it is missing,
 *       not JSON, or lacks the brand, version or urls.
 */
export function readBrandBoot(el: Element): BrandBoot {
  const raw = el.getAttribute('data-boot');
  if (raw === null || raw.trim() === '') {
    throw new BrandBootError('The Brand mount point has no data-boot attribute.');
  }
  let data: unknown;
  try {
    data = JSON.parse(raw);
  } catch (error) {
    throw new BrandBootError(`The Brand boot data is not valid JSON: ${error instanceof Error ? error.message : String(error)}`);
  }
  if (typeof data !== 'object' || data === null) {
    throw new BrandBootError('The Brand boot data is not an object.');
  }
  const boot = data as Partial<BrandBoot>;
  if (typeof boot.brand !== 'object' || boot.brand === null || typeof boot.version !== 'string' || typeof boot.urls !== 'object' || boot.urls === null) {
    throw new BrandBootError('The Brand boot data has no brand, version or urls.');
  }
  return { assets: {}, googleFamilies: [], previewPresets: [], ckeditor: true, csrfTokenName: '', csrfToken: '', canEdit: false, ...boot } as BrandBoot;
}

/** Options of mountBrand(), for tests. */
export interface BrandMountOptions {
  readonly fetch?: FetchLike;
  readonly toastMs?: number;
}

/**
 * @pre el carries the Brand `data-boot` JSON.
 * @post Returns the mounted app: Pinia installed, the Brand store initialized from the boot data with an API
 *       client on boot.urls.api, the tab the URL's `tab` parameter names open (a link to the Figma tab), and BrandApp
 *       rendered into el. Bad boot data renders an error notice in el
 *       and rethrows.
 */
export function mountBrand(el: HTMLElement, options: BrandMountOptions = {}): App {
  let boot: BrandBoot;
  try {
    boot = readBrandBoot(el);
  } catch (error) {
    el.textContent = error instanceof Error ? error.message : String(error);
    el.setAttribute('role', 'alert');
    throw error;
  }
  const pinia = createPinia();
  const app = createApp(BrandApp, { boot, ...(options.toastMs !== undefined ? { toastMs: options.toastMs } : {}) });
  app.use(pinia);
  const brand = useBrandStore(pinia);
  brand.init(boot, createBrandApi({ api: boot.urls.api, csrfToken: boot.csrfToken, ...(options.fetch !== undefined ? { fetch: options.fetch } : {}) }));
  const tab = new URLSearchParams(window.location.search).get('tab');
  if (tab !== null && (BRAND_TABS as ReadonlyArray<string>).includes(tab)) {
    brand.tab = tab as BrandTab;
  }
  app.mount(el);
  return app;
}
