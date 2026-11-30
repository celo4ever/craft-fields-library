import { type App, createApp } from 'vue';
import { createPinia } from 'pinia';
import type { FetchLike } from '../../api/http';
import TemplatesApp from '../../templates/TemplatesApp.vue';
import { createTemplatesApi } from '../../templates/api';
import { useTemplatesStore } from '../../templates/store';
import type { TemplatesBoot } from '../../templates/types';

/**
 * @pre none.
 * @post Returns the boot data parsed from el's `data-boot` JSON; throws an Error when it is missing, not JSON, or lacks
 *       the page or the urls.
 */
export function readTemplatesBoot(el: Element): TemplatesBoot {
  const raw = el.getAttribute('data-boot');
  if (raw === null || raw.trim() === '') {
    throw new Error('The Templates mount point has no data-boot attribute.');
  }
  const data = JSON.parse(raw) as Partial<TemplatesBoot>;
  if ((data.page !== 'list' && data.page !== 'edit') || typeof data.urls !== 'object' || data.urls === null) {
    throw new Error('The Templates boot data has no page or urls.');
  }
  return { canEdit: false, csrfTokenName: '', csrfToken: '', templates: [], template: null, components: { section: null, modules: [] }, ...data } as TemplatesBoot;
}

/**
 * @pre el carries the Templates `data-boot` JSON.
 * @post Returns the mounted app: Pinia installed, the templates store initialised from the boot data with its API, and
 *       TemplatesApp rendered into el. Bad boot data renders an error notice in el and rethrows.
 */
export function mountTemplates(el: HTMLElement, options: { readonly fetch?: FetchLike } = {}): App {
  let boot: TemplatesBoot;
  try {
    boot = readTemplatesBoot(el);
  } catch (error) {
    el.textContent = error instanceof Error ? error.message : String(error);
    el.setAttribute('role', 'alert');
    throw error;
  }
  const pinia = createPinia();
  const app = createApp(TemplatesApp);
  app.use(pinia);
  useTemplatesStore(pinia).init(
    boot,
    createTemplatesApi({ api: boot.urls.api, templates: boot.urls.templates, csrfToken: boot.csrfToken, ...(options.fetch !== undefined ? { fetch: options.fetch } : {}) }),
  );
  app.mount(el);
  return app;
}
