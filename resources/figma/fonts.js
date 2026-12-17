// The Google Fonts a render loads, kept on the disk, so the bench measures offline: bin/figma-bench --prefill fills
// the copy, untimed, and its timed run (shoot.mjs --offline) answers every font from it, so a network that stalls or
// changes never stops a run (docs/figma/CONTRACTS.md §8). The copy is tests/e2e/.cache/google-fonts/, in the layout
// tests/e2e/test.ts's serveRemoteCopies() keeps, so the browser specs and the bench share one: an entry is the sha1 of
// its id, <key>.body, and its head <key>.json {status, headers, url}, written last, each whole through a rename; a
// stylesheet's id is '<engine> <url>', since Google writes it for the browser that asks, a font file's its url.

import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

export const GOOGLE_FONTS = /^https:\/\/fonts\.(googleapis|gstatic)\.com\//;
// Every request a page can send to the network; a page's own files (file:, data:, blob:) never leave the machine.
export const NETWORK = /^https?:/i;

// What a font or a stylesheet needs of the answer: its type, and the header that lets the page's origin use it.
const KEPT_HEADERS = ['content-type', 'access-control-allow-origin'];

/**
 * @pre dir is the folder that holds the Playwright install shoot.mjs is given (tests/e2e).
 * @post Returns the copy's folder in it.
 * @param {string} dir
 * @returns {string}
 */
export const copyOf = (dir) => join(dir, '.cache', 'google-fonts');

/**
 * @pre url is a Google Fonts URL; engine a Playwright engine's name.
 * @post Returns the id of its entry in the copy: the url for a font file, '<engine> <url>' for a stylesheet.
 * @param {string} engine
 * @param {string} url
 * @returns {string}
 */
export const copyId = (engine, url) => (url.startsWith('https://fonts.gstatic.com/') ? url : `${engine} ${url}`);

/**
 * @pre none.
 * @post Returns the paths of the entry for id in the copy dir: {body, head}.
 * @param {string} dir
 * @param {string} id
 * @returns {{body: string, head: string}}
 */
export function entryFiles(dir, id) {
  const key = createHash('sha1').update(id).digest('hex');
  return { body: join(dir, `${key}.body`), head: join(dir, `${key}.json`) };
}

/**
 * @pre dir is a copy's folder.
 * @post Returns the entry for id, {status, headers, body}, or null when the copy lacks it.
 * @param {string} dir
 * @param {string} id
 * @returns {{status: number, headers: Record<string, string>, body: Buffer} | null}
 */
export function copyEntry(dir, id) {
  const { body, head } = entryFiles(dir, id);
  if (!existsSync(head)) return null;
  const { status, headers } = JSON.parse(readFileSync(head, 'utf8'));
  return { status, headers, body: readFileSync(body) };
}

/**
 * @pre url was answered 200 with headers (names in lower case) and body; id is its copyId().
 * @post The copy dir holds its entry: the body first, then the head with the headers a font needs, each written whole
 *       through a rename, so another process never reads half an entry.
 * @param {string} dir
 * @param {string} id
 * @param {string} url
 * @param {Record<string, string>} headers
 * @param {Buffer} body
 * @returns {void}
 */
export function keep(dir, id, url, headers, body) {
  const files = entryFiles(dir, id);
  const kept = Object.fromEntries(Object.entries(headers).filter(([name]) => KEPT_HEADERS.includes(name)));
  mkdirSync(dir, { recursive: true });
  writeFileSync(`${files.body}.${process.pid}`, body);
  renameSync(`${files.body}.${process.pid}`, files.body);
  writeFileSync(`${files.head}.${process.pid}`, JSON.stringify({ status: 200, headers: kept, url }));
  renameSync(`${files.head}.${process.pid}`, files.head);
}

/**
 * @pre html is a page's source.
 * @post Returns the Google Fonts stylesheets it links (link rel=stylesheet), each once, in order, as the browser
 *       asks for them (entities decoded, the URL parsed); a preconnect is no stylesheet.
 * @param {string} html
 * @returns {string[]}
 */
export function fontSheets(html) {
  const sheets = [];
  for (const [tag] of html.matchAll(/<link\b[^>]*>/gi)) {
    const rel = tag.match(/\brel\s*=\s*["']?([^"'\s>]+)/i)?.[1] ?? '';
    const href = tag.match(/\bhref\s*=\s*["']([^"']+)["']/i)?.[1]?.replaceAll('&amp;', '&') ?? '';
    const url = href.startsWith('https://fonts.googleapis.com/') ? new URL(href).href : '';
    if (rel.toLowerCase() === 'stylesheet' && url !== '' && !sheets.includes(url)) sheets.push(url);
  }
  return sheets;
}

/**
 * @pre css is a Google Fonts stylesheet.
 * @post Returns every font file it names, each once, in order: every subset's, not only those a page's text asks for,
 *       since a tab or a menu shows its text later.
 * @param {string} css
 * @returns {string[]}
 */
export const fontFiles = (css) => [...new Set([...css.matchAll(/url\(\s*["']?(https:\/\/fonts\.gstatic\.com\/[^"')\s]+)["']?\s*\)/g)].map((m) => new URL(m[1]).href))];

/**
 * @pre dir is the copy's folder; engine the engine that shoots; record is {answered: number, unanswered: array}.
 * @post Returns a Playwright route handler for a render page's network requests (NETWORK), offline: a Google Fonts
 *       request the copy holds is fulfilled from it, counted in record.answered; any other is aborted, never sent, and
 *       pushed to record.unanswered as {url, why}: 'missing' for a Google Fonts one the copy lacks, 'outside' for
 *       another host's.
 * @param {string} dir
 * @param {string} engine
 * @param {{answered: number, unanswered: {url: string, why: 'missing' | 'outside'}[]}} record
 * @returns {(route: {request(): {url(): string}, fulfill(answer: object): Promise<void>, abort(code: string): Promise<void>}) => Promise<void>}
 */
export const answerOffline = (dir, engine, record) => async (route) => {
  const url = route.request().url();
  const entry = GOOGLE_FONTS.test(url) ? copyEntry(dir, copyId(engine, url)) : null;
  if (entry !== null) {
    record.answered += 1;
    await route.fulfill(entry);
    return;
  }
  record.unanswered.push({ url, why: GOOGLE_FONTS.test(url) ? 'missing' : 'outside' });
  await route.abort('internetdisconnected');
};
