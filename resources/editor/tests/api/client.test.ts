import { afterEach, describe, expect, it } from 'vitest';
import { conflictOf, createApiClient, inUseOf, nodeSegment } from '../../src/api/client';
import { buildUrl, send, type FetchLike } from '../../src/api/http';
import type { Preset } from '../../src/types/preset';
import { shipped } from '../core/support';

/** One request the fake fetch saw. */
interface Seen {
  readonly url: string;
  readonly method: string;
  readonly headers: Record<string, string>;
  readonly body: unknown;
  readonly signal?: AbortSignal | null;
}

/**
 * @pre respond maps a request to [status, body text] or throws to simulate a network failure.
 * @post Returns a fake fetch recording every request into seen.
 */
function fakeFetch(respond: (req: Seen) => [number, string], seen: Seen[] = []): { fetch: FetchLike; seen: Seen[] } {
  const fetch: FetchLike = async (input, init) => {
    const headers = (init?.headers ?? {}) as Record<string, string>;
    const req: Seen = {
      url: input,
      method: init?.method ?? 'GET',
      headers,
      body: typeof init?.body === 'string' ? (JSON.parse(init.body) as unknown) : undefined,
      ...(init?.signal !== undefined ? { signal: init.signal } : {}),
    };
    seen.push(req);
    const [status, text] = respond(req);
    return new Response(text, { status, headers: { 'Content-Type': 'application/json' } });
  };
  return { fetch, seen };
}

const json = (status: number, body: unknown): [number, string] => [status, JSON.stringify(body)];
const urls = { api: 'https://cp.test/admin/fields-library/api', preview: 'https://cp.test/admin/fields-library/preview' };
const preset: Preset = { ...shipped('hero', 'split'), version: '2026-10-15T10:00:00+00:00' };

describe('buildUrl', () => {
  it('appends paths and queries, also in the ?p= form', () => {
    expect(buildUrl('https://x/admin/api/', 'presets', { component: 'hero', uid: null })).toBe('https://x/admin/api/presets?component=hero');
    expect(buildUrl('/index.php?p=admin/fields-library/api', 'presets/u/delete', { dryRun: 1 })).toBe(
      '/index.php?p=admin%2Ffields-library%2Fapi%2Fpresets%2Fu%2Fdelete&dryRun=1',
    );
    expect(buildUrl('https://x/preview#h', '', { format: 'json' })).toBe('https://x/preview?format=json');
  });
});

describe('createApiClient', () => {
  it('GETs with JSON headers and no CSRF token, and unwraps the envelope', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: [preset], warnings: [{ path: 'x', code: 'w', message: 'm' }] }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    const result = await api.listPresets('hero');
    expect(result).toEqual({ ok: true, data: [preset], warnings: [{ path: 'x', code: 'w', message: 'm' }] });
    expect(seen[0]?.url).toBe(`${urls.api}/presets?component=hero`);
    expect(seen[0]?.method).toBe('GET');
    expect(seen[0]?.headers.Accept).toBe('application/json');
    expect(seen[0]?.headers['X-CSRF-Token']).toBeUndefined();
  });

  it('POSTs JSON with the CSRF header and expectedVersion on update', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: preset }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    const result = await api.updatePreset(preset.uid, { name: 'Split', settings: preset.settings }, preset.version);
    expect(result.ok).toBe(true);
    expect(seen[0]?.url).toBe(`${urls.api}/presets/${preset.uid}`);
    expect(seen[0]?.headers['X-CSRF-Token']).toBe('tok');
    expect(seen[0]?.headers['Content-Type']).toBe('application/json');
    expect(seen[0]?.body).toEqual({ name: 'Split', settings: preset.settings, expectedVersion: preset.version });
  });

  it('leaves expectedVersion out when the version is unknown', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: preset }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    await api.updatePreset(preset.uid, { name: 'x' }, undefined);
    await api.deletePreset(preset.uid, null);
    expect(seen[0]?.body).toEqual({ name: 'x' });
    expect(seen[1]?.body).toEqual({});
  });

  it('returns the current preset of a 409 version conflict', async () => {
    const current = { ...preset, name: 'Theirs', version: '2026-10-15T11:00:00+00:00' };
    const { fetch } = fakeFetch(() => json(409, { ok: false, data: current, errors: [{ path: 'expectedVersion', code: 'version_conflict', message: 'Changed.' }] }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    const result = await api.updatePreset(preset.uid, { name: 'Mine' }, preset.version);
    expect(result.ok).toBe(false);
    expect(!result.ok && result.status).toBe(409);
    expect(conflictOf(result)).toEqual(current);
    expect(inUseOf(result)).toBeNull();
  });

  it('returns the usage of a 409 in_use delete refusal', async () => {
    const usage = { content: [{ elementId: 4, siteId: 1, title: 'Home', cpEditUrl: '/e/4', type: 'entry', field: 'fl_hero_dropdown' }], presets: [] };
    const { fetch, seen } = fakeFetch(() => json(409, { ok: false, data: usage, errors: [{ path: '', code: 'in_use', message: 'In use.' }] }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    const result = await api.deletePreset(preset.uid, preset.version);
    expect(seen[0]?.url).toBe(`${urls.api}/presets/${preset.uid}/delete`);
    expect(seen[0]?.body).toEqual({ expectedVersion: preset.version });
    expect(inUseOf(result)).toEqual(usage);
    expect(conflictOf(result)).toBeNull();
  });

  it('never throws: network failure, HTML responses, envelopes without errors', async () => {
    const failing = createApiClient({
      urls,
      csrfToken: null,
      fetch: async () => {
        throw new TypeError('Failed to fetch');
      },
    });
    const network = await failing.asset('a');
    expect(network).toMatchObject({ ok: false, status: 0, errors: [{ code: 'network_error' }] });

    const html = createApiClient({ urls, csrfToken: null, fetch: fakeFetch(() => [500, '<html>Error</html>']).fetch });
    expect(await html.brand()).toMatchObject({ ok: false, status: 500, errors: [{ code: 'invalid_response' }] });

    const bare = createApiClient({ urls, csrfToken: null, fetch: fakeFetch(() => json(403, { ok: false })).fetch });
    expect(await bare.reviews('open')).toMatchObject({ ok: false, status: 403, errors: [{ code: 'http_403' }] });

    const mismatch = createApiClient({ urls, csrfToken: null, fetch: fakeFetch(() => json(500, { ok: true, data: 1 })).fetch });
    expect((await mismatch.usage('u')).ok).toBe(false);
  });

  it('keeps read_only 403 errors and warnings', async () => {
    const body = { ok: false, errors: [{ path: '', code: 'read_only', message: 'Read-only.' }], warnings: [{ path: 'a', code: 'w', message: 'x' }] };
    const api = createApiClient({ urls, csrfToken: 'tok', fetch: fakeFetch(() => json(403, body)).fetch });
    const result = await api.createPreset({ component: 'hero', variant: 'default', handle: 'h', name: 'H', settings: preset.settings });
    expect(result).toEqual({ ok: false, status: 403, errors: body.errors, warnings: body.warnings });
  });

  it('maps getPreset to the list endpoint and a 404 when empty', async () => {
    const { fetch, seen } = fakeFetch((req) => json(200, { ok: true, data: req.url.includes('missing') ? [] : [preset] }));
    const api = createApiClient({ urls, csrfToken: null, fetch });
    expect(await api.getPreset(preset.uid)).toEqual({ ok: true, data: preset, warnings: [] });
    expect(await api.getPreset('missing')).toMatchObject({ ok: false, status: 404, errors: [{ code: 'not_found' }] });
    expect(seen[0]?.url).toBe(`${urls.api}/presets?uid=${preset.uid}`);
  });

  it('calls every route at its contract URL', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: {} }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    await api.bootstrap('hero', preset.uid);
    await api.bootstrap('hero');
    await api.createPreset({ component: 'hero', variant: 'default', handle: 'h', name: 'H', settings: preset.settings });
    await api.duplicatePreset(preset.uid, { handle: 'copy' });
    await api.validateSettings({ component: 'hero', variant: 'default', settings: preset.settings });
    await api.importPresets({ presets: [] }, { dryRun: true });
    await api.importPresets([]);
    await api.preview({ component: 'hero', variant: 'default', settings: preset.settings, repeat: 3, states: ['dropdownOpen'], presetUid: preset.uid });
    await api.usage(preset.uid);
    await api.reviews();
    await api.reviews('open');
    await api.setReview(preset.uid, { status: 'open', note: 'Check' });
    await api.asset('asset-uid');
    await api.brand();
    await api.saveBrand({ fonts: [] });
    expect(seen.map((r) => `${r.method} ${r.url.replace(urls.api, 'API').replace(urls.preview, 'PREVIEW')}`)).toEqual([
      `GET API/editor/bootstrap?component=hero&preset=${preset.uid}`,
      'GET API/editor/bootstrap?component=hero',
      'POST API/presets',
      `POST API/presets/${preset.uid}/duplicate`,
      'POST API/presets/validate',
      'POST API/presets/import?dryRun=1',
      'POST API/presets/import',
      'POST PREVIEW?format=json',
      `GET API/presets/${preset.uid}/usage`,
      'GET API/reviews',
      'GET API/reviews?status=open',
      `POST API/presets/${preset.uid}/review`,
      'GET API/assets/asset-uid',
      'GET API/brand',
      'POST API/brand',
    ]);
    expect(seen[3]?.body).toEqual({ handle: 'copy' });
    expect(seen[7]?.body).toMatchObject({ component: 'hero', repeat: 3, states: ['dropdownOpen'], presetUid: preset.uid });
    expect(seen[11]?.body).toEqual({ status: 'open', note: 'Check' });
  });
});

describe('the import line\'s endpoints', () => {
  it('address a file by its key and an item by its file and its node in Figma\'s URL form, its import named', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: {} }));
    const api = createApiClient({ urls, csrfToken: 'tok', fetch });
    const services = { fileKey: 'aBO6tKTGKPyZFnKAWRG9Vn', nodeId: '2087:4348', handle: 'ilumnia-services' };
    const set = { fileKey: 'aBO6tKTGKPyZFnKAWRG9Vn', nodeId: '3000:1', handle: null };
    await api.lineFile('aBO6tKTGKPyZFnKAWRG9Vn');
    await api.lineSync('aBO6tKTGKPyZFnKAWRG9Vn');
    await api.lineItem(services);
    await api.lineItem(set);
    await api.lineVerdict(services, 'review', 'Too dark.', 'h1');
    await api.lineVerdict(services, 'ok', null, 'h1');
    await api.lineAddProblem(set, { message: 'Needs a Mobile version.', target: 'figma' });
    await api.lineMoveProblem(services, 10, 'preset');
    await api.lineCloseProblem(services, 13, 'dismissed');
    await api.lineDeliver(services, 'report');

    expect(seen.map((r) => `${r.method} ${r.url.replace(urls.api, 'API')}`)).toEqual([
      'GET API/line/files/aBO6tKTGKPyZFnKAWRG9Vn',
      'POST API/line/files/aBO6tKTGKPyZFnKAWRG9Vn/sync',
      'GET API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/2087-4348?component=ilumnia-services',
      'GET API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/3000-1',
      'POST API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/2087-4348/verdict?component=ilumnia-services',
      'POST API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/2087-4348/verdict?component=ilumnia-services',
      'POST API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/3000-1/problems',
      'POST API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/2087-4348/problems/10/move?component=ilumnia-services',
      'POST API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/2087-4348/problems/13/close?component=ilumnia-services',
      'POST API/line/items/aBO6tKTGKPyZFnKAWRG9Vn/2087-4348/deliver?component=ilumnia-services',
    ]);
    expect(seen.map((r) => r.body)).toEqual([
      undefined,
      {},
      undefined,
      undefined,
      { verdict: 'review', buildHash: 'h1', note: 'Too dark.' },
      { verdict: 'ok', buildHash: 'h1' },
      { message: 'Needs a Mobile version.', target: 'figma' },
      { target: 'preset' },
      { status: 'dismissed' },
      { channel: 'report' },
    ]);
    expect(seen[1]?.headers['X-CSRF-Token']).toBe('tok');
  });

  it('write a node as Figma\'s URLs do', () => {
    expect(nodeSegment('2087:4348')).toBe('2087-4348');
    expect(nodeSegment('12')).toBe('12');
  });

  it('build the line\'s URLs in Craft\'s ?p= form too', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: {} }));
    const api = createApiClient({ urls: { api: '/index.php?p=admin/fields-library/api', preview: '/index.php?p=admin/fields-library/preview' }, csrfToken: null, fetch });
    await api.lineItem({ fileKey: 'K1', nodeId: '1:2', handle: 'h' });
    expect(seen[0]?.url).toBe('/index.php?p=admin%2Ffields-library%2Fapi%2Fline%2Fitems%2FK1%2F1-2&component=h');
  });
});

describe('live CSRF token, Craft JSON errors and AbortSignal', () => {
  afterEach(() => {
    delete (globalThis as { Craft?: unknown }).Craft;
  });

  it('reads window.Craft.csrfTokenValue dynamically on each POST', async () => {
    const { fetch, seen } = fakeFetch(() => json(200, { ok: true, data: preset }));
    const api = createApiClient({ urls, csrfToken: 'boot-token', fetch });
    await api.updatePreset(preset.uid, { name: 'One' }, preset.version);
    (globalThis as { Craft?: unknown }).Craft = { csrfTokenValue: 'refreshed-token' };
    await api.updatePreset(preset.uid, { name: 'Two' }, preset.version);

    expect(seen.map((req) => req.headers['X-CSRF-Token'])).toEqual(['boot-token', 'refreshed-token']);
  });

  it('extracts message/error from Craft 400/401/403 non-envelope JSON responses', async () => {
    const api400 = createApiClient({ urls, csrfToken: 'tok', fetch: fakeFetch(() => json(400, { message: 'Unable to verify your data submission.' })).fetch });
    expect(await api400.brand()).toEqual({ ok: false, status: 400, errors: [{ path: '', code: 'http_400', message: 'Unable to verify your data submission.' }], warnings: [] });

    const api401 = createApiClient({ urls, csrfToken: 'tok', fetch: fakeFetch(() => json(401, { error: 'Your session has expired.' })).fetch });
    expect(await api401.brand()).toEqual({ ok: false, status: 401, errors: [{ path: '', code: 'unauthorized', message: 'Your session has expired.' }], warnings: [] });

    const api403 = createApiClient({ urls, csrfToken: 'tok', fetch: fakeFetch(() => json(403, { message: 'User is not permitted to perform this action.' })).fetch });
    expect(await api403.brand()).toEqual({ ok: false, status: 403, errors: [{ path: '', code: 'forbidden', message: 'User is not permitted to perform this action.' }], warnings: [] });
  });

  it('supports AbortSignal and resolves to network_error without rejecting when aborted', async () => {
    const preAborted = new AbortController();
    preAborted.abort();
    const { fetch: skippedFetch, seen: skippedSeen } = fakeFetch(() => json(200, { ok: true, data: {} }));
    const skippedResult = await send({ method: 'GET', url: `${urls.api}/brand`, csrfToken: null, signal: preAborted.signal, fetch: skippedFetch });
    expect(skippedSeen).toHaveLength(0);
    expect(skippedResult).toMatchObject({ ok: false, status: 0, errors: [{ code: 'network_error' }] });

    const controller = new AbortController();
    const { fetch: signalFetch, seen: signalSeen } = fakeFetch((req) => {
      expect(req.signal).toBe(controller.signal);
      controller.abort();
      throw new DOMException('The operation was aborted.', 'AbortError');
    });
    const abortedResult = await send({ method: 'GET', url: `${urls.api}/brand`, csrfToken: null, signal: controller.signal, fetch: signalFetch });
    expect(signalSeen).toHaveLength(1);
    expect(abortedResult).toMatchObject({ ok: false, status: 0, errors: [{ code: 'network_error' }] });
  });
});
