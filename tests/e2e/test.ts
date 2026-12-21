import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { test as base, type BrowserContext, type Route } from '@playwright/test';
import { signIn } from './global-setup';
import { retryNetworkChanges } from './network-change';

export * from '@playwright/test';
export { retryNetworkChanges };

// Two things a page loads from the internet would fail a spec for the network's sake: the fixture site's Brand loads
// its fonts from Google, as a customer's site does, and a page's load event waits for them, so a stalled connection
// holds every spec's page for minutes; and Craft's CKEditor field loads its import-map shim from jspm, asynchronously,
// so a stalled one holds an entry editor's load event. Every context answers them from a copy on the disk instead,
// which fills itself the first time a file is fetched; a file that is neither there nor reachable within 10 seconds is
// aborted, so the page loads without it and a spec that watches failed resources says so. The CP preview's Tailwind
// browser build ships with the plugin, so it needs no copy.
const GOOGLE_FONTS = /^https:\/\/fonts\.(googleapis|gstatic)\.com\//;
// A package file from jspm at the exact version its address names (CKEditor's es-module-shims@2.0.10 today): a
// versioned file never changes, so the copy keeps it once, whichever version a CKEditor update asks for.
const JSPM_PACKAGE = /^https:\/\/ga\.jspm\.io\/npm:(@[^/]+\/)?[^/@]+@\d+\.\d+\.\d+[^/]*\//;
const COPY = fileURLToPath(new URL('./.cache/', import.meta.url));
// What a font or a script needs of the answer: its type, and the header that lets the page's origin use it.
const KEPT_HEADERS = ['content-type', 'access-control-allow-origin'];

/**
 * @pre context belongs to a browser (not a persistent context's).
 * @post Every request of context to fonts.googleapis.com or fonts.gstatic.com is answered from the copy in
 *       tests/e2e/.cache/google-fonts/, and to a versioned package file of ga.jspm.io from tests/e2e/.cache/jspm/; a
 *       request the copy lacks is fetched and, answered 200, kept there first; one that can be neither is aborted. A
 *       font stylesheet is kept per engine, since Google may write it for the browser that asks; a font file and a
 *       script once.
 */
export async function serveRemoteCopies(context: BrowserContext): Promise<void> {
  const engine = context.browser()?.browserType().name() ?? '';
  await context.route(GOOGLE_FONTS, (route) => {
    const url = route.request().url();
    return answer(route, 'google-fonts', url.startsWith('https://fonts.gstatic.com/') ? url : `${engine} ${url}`);
  });
  await context.route(JSPM_PACKAGE, (route) => answer(route, 'jspm', route.request().url()));
}

/**
 * @pre route is a request serveRemoteCopies() answers; folder is its copy's folder under tests/e2e/.cache/; id says
 *      which file it asks for.
 * @post It is fulfilled from the copy, or from the network (kept in the copy when 200), or aborted.
 */
async function answer(route: Route, folder: string, id: string): Promise<void> {
  const url = route.request().url();
  const key = createHash('sha1').update(id).digest('hex');
  const body = join(COPY, folder, `${key}.body`);
  const head = join(COPY, folder, `${key}.json`);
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
    mkdirSync(join(COPY, folder), { recursive: true });
    writeFileSync(`${body}.${process.pid}`, await response.body());
    renameSync(`${body}.${process.pid}`, body);
    writeFileSync(`${head}.${process.pid}`, JSON.stringify({ status: 200, headers, url }));
    renameSync(`${head}.${process.pid}`, head);
  }
  await route.fulfill({ response });
}

// Playwright's test, every context of it answering Google Fonts and the preview's script from the copy unless a spec
// sets remoteCopies to false: one that measures what a visitor downloads, since a copy arrives uncompressed (no engine
// decodes a fulfilled body's content-encoding), the font stylesheet 35 KB where Google sends 1.4 KB. Each of its pages
// retries once a navigation the host's network change aborts, whatever remoteCopies says (network-change.ts). Each
// worker signs in once, a session of its own: PHP keeps the fixture's sessions in files, locked while a request holds
// one, so workers sharing the global setup's session would wait on each other's requests. A spec that sets its own
// storageState (a visitor's, none) keeps it.
export const test = base.extend<{ remoteCopies: boolean }, { workerSession: string }>({
  remoteCopies: [true, { option: true }],
  workerSession: [
    async ({}, use, workerInfo) => {
      const path = resolve(fileURLToPath(new URL('./.auth/', import.meta.url)), `admin.${workerInfo.project.name}.worker-${workerInfo.parallelIndex}.json`);
      await signIn(workerInfo.project, path, (event) => console.log(`environment, a worker's sign-in in ${workerInfo.project.name}: ${event}`));
      await use(path);
    },
    { scope: 'worker' },
  ],
  storageState: async ({ workerSession }, use) => {
    await use(workerSession);
  },
  context: async ({ context, remoteCopies }, use) => {
    if (remoteCopies) {
      await serveRemoteCopies(context);
    }
    retryNetworkChanges(context);
    await use(context);
  },
});
