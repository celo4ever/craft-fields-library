/**
 * The Templates pages' calls (docs/specs/PAGE-TEMPLATES.md §4.1, §4.2): the templates API, a component's presets, and the
 * page of a draft, which the preview answers as an HTML document (or an envelope with the draft's errors).
 */
import { buildUrl, send, type FetchLike } from '../api/http';
import type { ApiMessage, Result } from '../types/api';
import type { PresetChoice, StoredTemplate } from './types';

/** What the Templates pages ask the server. */
export interface TemplatesApi {
  /** The presets of component, by name. */
  presets(component: string): Promise<Result<PresetChoice[]>>;
  /** Creates or updates a template; a 409 carries the current template. */
  save(body: Record<string, unknown>): Promise<Result<StoredTemplate, StoredTemplate>>;
  /** Deletes a template at its version; a 409 carries the current template. */
  remove(uid: string, version: string): Promise<Result<StoredTemplate, StoredTemplate>>;
  /** A new page following template uid, in section (the only one when null); it opens in the entry editor. */
  newPage(uid: string, section: number | null): Promise<Result<{ readonly id: number; readonly cpEditUrl: string }>>;
  /** The page of a draft, or the draft's errors. */
  preview(body: Record<string, unknown>): Promise<{ readonly ok: true; readonly html: string } | { readonly ok: false; readonly errors: ReadonlyArray<ApiMessage> }>;
}

/** Where the calls go. */
export interface TemplatesApiOptions {
  readonly api: string;
  readonly templates: string;
  readonly csrfToken: string;
  readonly fetch?: FetchLike;
}

/**
 * @pre options.api is the plugin API's base URL; options.templates the Templates pages' base URL.
 * @post Returns the calls, each resolving (never rejecting) as api/http's send() does.
 */
export function createTemplatesApi(options: TemplatesApiOptions): TemplatesApi {
  const fetch = options.fetch ?? ((input: string, init?: RequestInit) => window.fetch(input, init));
  const csrfToken = options.csrfToken;

  return {
    async presets(component) {
      const result = await send<ReadonlyArray<PresetChoice>>({ method: 'GET', url: buildUrl(options.api, 'presets', { component }), csrfToken, fetch });
      return result.ok ? { ...result, data: result.data.map(({ uid, handle, name }) => ({ uid, handle, name })) } : result;
    },
    save: (body) => send<StoredTemplate, StoredTemplate>({ method: 'POST', url: buildUrl(options.api, 'templates'), body, csrfToken, fetch }),
    remove: (uid, version) => send<StoredTemplate, StoredTemplate>({ method: 'POST', url: buildUrl(options.api, `templates/${uid}/delete`), body: { expectedVersion: version }, csrfToken, fetch }),
    newPage: (uid, section) => send<{ readonly id: number; readonly cpEditUrl: string }>({ method: 'POST', url: buildUrl(options.api, `templates/${uid}/page`), body: section === null ? {} : { section }, csrfToken, fetch }),
    async preview(body) {
      try {
        const response = await fetch(buildUrl(options.templates, 'preview'), {
          method: 'POST',
          credentials: 'same-origin',
          headers: { Accept: 'text/html', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrfToken },
          body: JSON.stringify(body),
        });
        const text = await response.text();
        if (response.ok) {
          return { ok: true, html: text };
        }
        const envelope = JSON.parse(text) as { errors?: ApiMessage[] };
        return { ok: false, errors: envelope.errors ?? [{ path: '', code: `http_${response.status}`, message: `The preview answered ${response.status}.` }] };
      } catch (error) {
        return { ok: false, errors: [{ path: '', code: 'network_error', message: error instanceof Error ? error.message : String(error) }] };
      }
    },
  };
}
