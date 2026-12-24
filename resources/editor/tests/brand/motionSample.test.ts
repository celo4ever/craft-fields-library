import { describe, expect, it } from 'vitest';
import { createBrandApi } from '../../src/brand/api';
import { fakeServer } from './support';

// GET api/brand/motion-sample (PHP brand\MotionSample): the texts of the Motion tab's mock of the site.

describe('motionSample()', () => {
  it('reads the mock\'s texts with a GET and no body', async () => {
    const server = fakeServer();
    const sample = { name: 'Vela', host: 'vela.example', links: ['Projects', 'Studio', 'Approach', 'Contact'], headline: 'Move unhurried' };
    server.queue([200, { ok: true, data: sample }]);
    const result = await createBrandApi({ api: '/admin/fields-library/api', csrfToken: 'tok', fetch: server.fetch }).motionSample();

    expect(result).toMatchObject({ ok: true, data: sample });
    expect(server.requests.map((r) => [r.method, r.url, r.body])).toEqual([['GET', '/admin/fields-library/api/brand/motion-sample', undefined]]);
  });

  it('resolves a refusal as a failed result, never a rejection', async () => {
    const server = fakeServer();
    server.queue([403, { ok: false, errors: [{ path: '', code: 'forbidden', message: 'No.' }] }]);
    const result = await createBrandApi({ api: '/admin/fields-library/api', csrfToken: null, fetch: server.fetch }).motionSample();

    expect(result.ok).toBe(false);
  });
});
