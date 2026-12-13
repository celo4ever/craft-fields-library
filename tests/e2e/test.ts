import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test as base, type BrowserContext, type Route } from '@playwright/test';

export * from '@playwright/test';

// The fixture site's Brand loads its fonts from Google, as a customer's site does, and a page's load event waits for
// them, so a stalled connection would hold every spec's page for minutes and fail it for the network's sake. Every
// context answers Google Fonts from a copy on the disk instead, which fills itself the first time a file is fetched; a
// file that is neither there nor reachable within 10 seconds is aborted, so the page loads with its fallback fonts and
// a spec that watches failed resources says so.
const GOOGLE_FONTS = /^https:\/\/fonts\.(googleapis|gstatic)\.com\//;
const COPY = fileURLToPath(new URL('./.cache/google-fonts/', import.meta.url));
// What a font needs of the answer: its type, and the header that lets the page's origin use it.
const KEPT_HEADERS = ['content-type', 'access-control-allow-origin'];

/**
 * @pre context belongs to a browser (not a persistent context's).
 * @post Every request of context to fonts.googleapis.com or fonts.gstatic.com is answered from the copy in
 *       tests/e2e/.cache/google-fonts/; a request it lacks is fetched and, answered 200, kept there first; one that can
 *       be neither is aborted. A stylesheet is kept per engine, since Google may write it for the browser that asks; a
 *       font file once.
 */
export async function serveGoogleFonts(context: BrowserContext): Promise<void> {
  const engine = context.browser()?.browserType().name() ?? '';
  await context.route(GOOGLE_FONTS, (route) => answer(route, engine));
}

/**
 * @pre route is a request to Google Fonts made in the engine named engine.
 * @post It is fulfilled from the copy, or from the network (kept in the copy when 200), or aborted.
 */
async function answer(route: Route, engine: string): Promise<void> {
  const url = route.request().url();
  const key = createHash('sha1').update(url.startsWith('https://fonts.gstatic.com/') ? url : `${engine} ${url}`).digest('hex');
  const body = join(COPY, `${key}.body`);
  const head = join(COPY, `${key}.json`);
  if (existsSync(head)) {
    const { status, headers } = JSON.parse(readFileSync(head, 'utf8'));
    await route.fulfill({ status, headers, body: readFileSync(body) });
    return;
  }
  let response;
  try {
    response = await route.fetch({ timeout: 10_000 });
  } catch {
    await route.abort('internetdisconnected');
    return;
  }
  if (response.status() === 200) {
    const headers = Object.fromEntries(Object.entries(response.headers()).filter(([name]) => KEPT_HEADERS.includes(name)));
    // The head is written last, each file whole through a rename, so another worker never reads half an entry.
    mkdirSync(COPY, { recursive: true });
    writeFileSync(`${body}.${process.pid}`, await response.body());
    renameSync(`${body}.${process.pid}`, body);
    writeFileSync(`${head}.${process.pid}`, JSON.stringify({ status: 200, headers, url }));
    renameSync(`${head}.${process.pid}`, head);
  }
  await route.fulfill({ response });
}

// Playwright's test, every context of it answering Google Fonts from the copy unless a spec sets googleFontsCopy to
// false: one that measures what a visitor downloads, since the copy's stylesheet arrives uncompressed (no engine
// decodes a fulfilled body's content-encoding), 35 KB where Google sends 1.4 KB.
export const test = base.extend<{ googleFontsCopy: boolean }>({
  googleFontsCopy: [true, { option: true }],
  context: async ({ context, googleFontsCopy }, use) => {
    if (googleFontsCopy) {
      await serveGoogleFonts(context);
    }
    await use(context);
  },
});
