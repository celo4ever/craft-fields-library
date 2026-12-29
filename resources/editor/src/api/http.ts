import { type ApiMessage, ErrorCode, type Result } from '../types/api';

/** The fetch the client uses; tests pass a fake. */
export type FetchLike = (input: string, init?: RequestInit) => Promise<Response>;

/** Query parameters; null and undefined entries are left out. */
export type Query = Readonly<Record<string, string | number | boolean | null | undefined>>;

/**
 * @pre base is an absolute or root-relative URL, possibly in Craft's `?p=<path>` form.
 * @post Returns base with path appended (to its path, or to its `p` parameter when it has one) and query
 *       merged into its search parameters; a hash in base is dropped.
 */
export function buildUrl(base: string, path: string, query: Query = {}): string {
  const noHash = base.split('#')[0] ?? '';
  const q = noHash.indexOf('?');
  let pathPart = q === -1 ? noHash : noHash.slice(0, q);
  const search = new URLSearchParams(q === -1 ? '' : noHash.slice(q + 1));
  const segment = path.replace(/^\/+/, '');
  if (segment !== '') {
    const p = search.get('p');
    if (p !== null) {
      search.set('p', `${p.replace(/\/+$/, '')}/${segment}`);
    } else {
      pathPart = `${pathPart.replace(/\/+$/, '')}/${segment}`;
    }
  }
  for (const [key, value] of Object.entries(query)) {
    if (value !== null && value !== undefined) {
      search.set(key, String(value));
    }
  }
  const text = search.toString();
  return text === '' ? pathPart : `${pathPart}?${text}`;
}

/**
 * @pre none.
 * @post Returns true when value is an `{path, code, message}` entry.
 */
function isMessage(value: unknown): value is ApiMessage {
  if (typeof value !== 'object' || value === null) {
    return false;
  }
  const entry = value as Record<string, unknown>;
  return typeof entry.code === 'string' && typeof entry.message === 'string' && (entry.path === undefined || typeof entry.path === 'string');
}

/**
 * @pre none.
 * @post Returns the valid message entries of value (path defaulting to ''), or [] when it is not a list.
 */
function messages(value: unknown): ApiMessage[] {
  if (!Array.isArray(value)) {
    return [];
  }
  return value.filter(isMessage).map((entry) => ({ path: entry.path ?? '', code: entry.code, message: entry.message }));
}

/**
 * @pre none.
 * @post Returns a failed Result with one error.
 */
export function failure<T, E = unknown>(status: number, code: string, message: string, path = ''): Result<T, E> {
  return { ok: false, status, errors: [{ path, code, message }], warnings: [] };
}

/** Request options of send(). */
export interface SendOptions {
  readonly method: 'GET' | 'POST';
  readonly url: string;
  readonly body?: unknown;
  readonly csrfToken: string | null | (() => string | null);
  readonly signal?: AbortSignal;
  readonly fetch: FetchLike;
}

/**
 * @pre none.
 * @post Extracts Craft's `{message}` or `{error}` text from a non-envelope JSON error response, or null when none.
 */
function plainErrorMessage(parsed: unknown): string | null {
  if (typeof parsed !== 'object' || parsed === null || Array.isArray(parsed)) {
    return null;
  }
  const obj = parsed as { message?: unknown; error?: unknown };
  const candidate = typeof obj.message === 'string' ? obj.message : typeof obj.error === 'string' ? obj.error : null;
  if (candidate === null) {
    return null;
  }
  const trimmed = candidate.trim();
  return trimmed === '' ? null : trimmed;
}

/**
 * @pre options.url is the full request URL.
 * @post Resolves (never rejects) to the Result of the call:
 *       - a JSON envelope with `ok: true` and a 2xx status: `{ok: true, data, warnings}` (data as sent;
 *         undefined when the server sent none);
 *       - a JSON envelope otherwise: `{ok: false, status, errors, warnings, data?}`, with one `http_<status>`
 *         error when the envelope listed none;
 *       - a non-2xx JSON response carrying `{message}` or `{error}` (Craft auth/CSRF errors): failed Result with
 *         that message and code (`forbidden` for 403, `unauthorized` for 401, else `http_<status>`);
 *       - a response that is not an envelope (an HTML error or login page): `invalid_response`;
 *       - an aborted or throwing fetch: status 0, `network_error`.
 *       POSTs carry a JSON body and the CSRF token in `X-CSRF-Token`; every request asks for JSON and is
 *       marked as AJAX so Craft answers auth failures with JSON.
 */
export async function send<T, E = unknown>(options: SendOptions): Promise<Result<T, E>> {
  if (options.signal?.aborted) {
    return failure(0, ErrorCode.network, 'The request was aborted.');
  }
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  const init: RequestInit = {
    method: options.method,
    headers,
    credentials: 'same-origin',
    ...(options.signal !== undefined ? { signal: options.signal } : {}),
  };
  if (options.method === 'POST') {
    headers['Content-Type'] = 'application/json';
    const token = typeof options.csrfToken === 'function' ? options.csrfToken() : options.csrfToken;
    if (token !== null && token !== '') {
      headers['X-CSRF-Token'] = token;
    }
    init.body = JSON.stringify(options.body ?? {});
  }

  let response: Response;
  try {
    response = await options.fetch(options.url, init);
  } catch (error) {
    const message = error instanceof Error ? error.message : String(error);
    return failure(0, ErrorCode.network, `The request failed: ${message}`);
  }

  let parsed: unknown;
  try {
    parsed = JSON.parse(await response.text());
  } catch {
    parsed = undefined;
  }
  if (typeof parsed !== 'object' || parsed === null || typeof (parsed as { ok?: unknown }).ok !== 'boolean') {
    if (!response.ok) {
      const plain = plainErrorMessage(parsed);
      if (plain !== null) {
        const code = response.status === 403 ? ErrorCode.forbidden : response.status === 401 ? 'unauthorized' : `http_${response.status}`;
        return failure(response.status, code, plain);
      }
    }
    return failure(response.status, ErrorCode.invalidResponse, `The server answered ${response.status} without a JSON envelope.`);
  }

  const envelope = parsed as { ok: boolean; data?: unknown; errors?: unknown; warnings?: unknown };
  const warnings = messages(envelope.warnings);
  if (envelope.ok && response.ok) {
    return { ok: true, data: envelope.data as T, warnings };
  }
  const errors = messages(envelope.errors);
  return {
    ok: false,
    status: response.status,
    errors: errors.length > 0 ? errors : [{ path: '', code: `http_${response.status}`, message: `The server answered ${response.status}.` }],
    warnings,
    ...(envelope.data !== undefined ? { data: envelope.data as E } : {}),
  };
}
