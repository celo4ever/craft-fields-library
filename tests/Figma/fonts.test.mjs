import { createHash } from 'node:crypto';
import { mkdtempSync, readFileSync, readdirSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { afterEach, describe, expect, it } from 'vitest';
import { NETWORK, answerOffline, copyEntry, copyId, copyOf, entryFiles, fontFiles, fontSheets, keep } from '../../resources/figma/fonts.js';

// The bench's font copy (resources/figma/fonts.js): the layout it shares with the browser specs, what the prefill reads
// from a render and a stylesheet, and the offline answer, which never lets a render page's request reach the network.

const SHEET = 'https://fonts.googleapis.com/css2?family=Inter:wght@400;700&display=swap';
const FILE = 'https://fonts.gstatic.com/s/inter/v20/latin.woff2';
const dirs = [];
const temporary = () => {
  const dir = mkdtempSync(join(tmpdir(), 'fl-fonts-'));
  dirs.push(dir);
  return dir;
};
afterEach(() => dirs.splice(0).forEach((dir) => rmSync(dir, { recursive: true, force: true })));

// Pre:  url is the request's address
// Post: returns a route as Playwright gives a handler, recording whether it was fulfilled (with what) or aborted
const route = (url) => {
  const seen = { fulfilled: null, aborted: null };
  return { seen, request: () => ({ url: () => url }), fulfill: async (answer) => { seen.fulfilled = answer; }, abort: async (code) => { seen.aborted = code; } };
};

describe('the font copy', () => {
  it('keeps a stylesheet per engine and a font file once, under the sha1 of its id', () => {
    const dir = temporary();
    keep(dir, copyId('webkit', SHEET), SHEET, { 'content-type': 'text/css; charset=utf-8', 'content-encoding': 'gzip', 'access-control-allow-origin': '*' }, Buffer.from('@font-face{}'));
    keep(dir, copyId('webkit', FILE), FILE, { 'content-type': 'font/woff2' }, Buffer.from([1, 2, 3]));

    expect(copyId('chromium', SHEET)).toBe(`chromium ${SHEET}`);
    expect(copyId('chromium', FILE)).toBe(FILE);
    const key = createHash('sha1').update(`webkit ${SHEET}`).digest('hex');
    expect(readdirSync(dir).sort()).toEqual([`${createHash('sha1').update(FILE).digest('hex')}.body`, `${createHash('sha1').update(FILE).digest('hex')}.json`, `${key}.body`, `${key}.json`].sort());
    expect(JSON.parse(readFileSync(join(dir, `${key}.json`), 'utf8'))).toEqual({ status: 200, headers: { 'content-type': 'text/css; charset=utf-8', 'access-control-allow-origin': '*' }, url: SHEET });
    expect(copyEntry(dir, copyId('webkit', SHEET))?.body.toString()).toBe('@font-face{}');
    expect(copyEntry(dir, copyId('chromium', SHEET))).toBeNull();
    expect(entryFiles(dir, FILE).head).toBe(join(dir, `${createHash('sha1').update(FILE).digest('hex')}.json`));
    expect(copyOf('/p/tests/e2e')).toBe(join('/p/tests/e2e', '.cache', 'google-fonts'));
  });

  it('is the copy the browser specs read and fill', () => {
    // tests/e2e/test.ts's serveRemoteCopies() keeps the same entries in the same folder: a change to one is a change
    // to both, or the specs and the bench each fetch their own.
    const specs = readFileSync(fileURLToPath(new URL('../e2e/test.ts', import.meta.url)), 'utf8');

    for (const part of [
      "const GOOGLE_FONTS = /^https:\\/\\/fonts\\.(googleapis|gstatic)\\.com\\//;",
      "const COPY = fileURLToPath(new URL('./.cache/', import.meta.url));",
      "answer(route, 'google-fonts', url.startsWith('https://fonts.gstatic.com/') ? url : `${engine} ${url}`)",
      "const key = createHash('sha1').update(id).digest('hex');",
      "join(COPY, folder, `${key}.body`)",
      "join(COPY, folder, `${key}.json`)",
      "JSON.stringify({ status: 200, headers, url })",
      "const KEPT_HEADERS = ['content-type', 'access-control-allow-origin'];",
    ]) {
      expect(specs).toContain(part);
    }
  });
});

describe('what the prefill reads', () => {
  it('reads the Google Fonts stylesheets a render links, once each, as the browser asks for them', () => {
    const html = [
      '<link rel="preconnect" href="https://fonts.googleapis.com">',
      `<link rel="stylesheet" href="${SHEET.replace('&', '&amp;')}">`,
      '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>',
      "<link href='https://fonts.googleapis.com/css2?family=Manrope:wght@400;800&amp;display=swap' rel='stylesheet'>",
      `<link rel="stylesheet" href="${SHEET.replace('&', '&amp;')}">`,
      '<link rel="stylesheet" href="/dist/app.css">',
      '<link rel="stylesheet" href="https://use.typekit.net/abc.css">',
    ].join('\n');

    expect(fontSheets(html)).toEqual([SHEET, 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;800&display=swap']);
  });

  it('reads every font file a stylesheet names, every subset, once each', () => {
    const css = [
      '/* cyrillic */ @font-face { src: url(https://fonts.gstatic.com/s/inter/v20/cyrillic.woff2) format(\'woff2\'); unicode-range: U+0301; }',
      '/* latin-ext */ @font-face { src: url("https://fonts.gstatic.com/s/inter/v20/latin-ext.woff2") format(\'woff2\'); }',
      `/* latin */ @font-face { src: url('${FILE}') format('woff2'); }`,
      `/* latin, 700 */ @font-face { src: url(${FILE}) format('woff2'); }`,
    ].join('\n');

    expect(fontFiles(css)).toEqual(['https://fonts.gstatic.com/s/inter/v20/cyrillic.woff2', 'https://fonts.gstatic.com/s/inter/v20/latin-ext.woff2', FILE]);
  });
});

describe('a render page offline', () => {
  it('routes every request to the network, and no file of its own', () => {
    for (const url of [SHEET, FILE, 'https://cdn.example.com/a.png', 'http://example.com/', 'HTTPS://EXAMPLE.COM/']) expect(NETWORK.test(url)).toBe(true);
    for (const url of ['file:///w/verify/render.html', 'data:image/png;base64,AA==', 'blob:null/1']) expect(NETWORK.test(url)).toBe(false);
  });

  it('answers what the copy holds from it, and sends nothing else anywhere', async () => {
    const dir = temporary();
    keep(dir, copyId('chromium', SHEET), SHEET, { 'content-type': 'text/css' }, Buffer.from('@font-face{}'));
    const record = { answered: 0, unanswered: [] };
    const answer = answerOffline(dir, 'chromium', record);
    const held = route(SHEET);
    const otherEngine = route(SHEET);
    const missing = route(FILE);
    const outside = route('https://cdn.example.com/a.png');
    const insecure = route('http://fonts.googleapis.com/css2?family=Inter');

    await answer(held);
    await answerOffline(dir, 'firefox', record)(otherEngine);
    await answer(missing);
    await answer(outside);
    await answer(insecure);

    expect(held.seen).toEqual({ fulfilled: { status: 200, headers: { 'content-type': 'text/css' }, body: Buffer.from('@font-face{}') }, aborted: null });
    for (const unsent of [otherEngine, missing, outside, insecure]) expect(unsent.seen).toEqual({ fulfilled: null, aborted: 'internetdisconnected' });
    expect(record).toEqual({
      answered: 1,
      unanswered: [
        { url: SHEET, why: 'missing' },
        { url: FILE, why: 'missing' },
        { url: 'https://cdn.example.com/a.png', why: 'outside' },
        { url: 'http://fonts.googleapis.com/css2?family=Inter', why: 'outside' },
      ],
    });
  });
});
