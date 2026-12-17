// The bench's prefill (bin/figma-bench --prefill): fills the font copy its timed run reads offline (shoot.mjs --offline,
// resources/figma/fonts.js) from the renders the bench just wrote, so that run sends nothing to the network. For each
// Google Fonts stylesheet a page of the renders links, the copy keeps the stylesheet as the engine is sent it, and
// every font file it names, each subset's, since a tab or a menu shows its text later. It fetches only what the copy
// lacks, so a run a network blip cut short is finished by running it again. Then each page loads once offline, so a
// request the copy cannot answer (another host's font, an image) shows here, not in the timed run. Prints what it
// fetched, held and could not fetch, and the copy's size; exits 1 when a file could not be fetched or a page asks for
// what the copy does not hold.
//
// Usage: node bin/figma-bench-fonts.mjs <bench dir> <dir with @playwright/test installed> [chromium|firefox|webkit]

import { existsSync, readFileSync, readdirSync, statSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join, relative, resolve } from 'node:path';
import { pathToFileURL } from 'node:url';
import { NETWORK, answerOffline, copyEntry, copyId, copyOf, fontFiles, fontSheets, keep } from '../resources/figma/fonts.js';

const [, , benchArg, playwrightArg, engineName = 'chromium'] = process.argv;
if (!benchArg || !playwrightArg || !['chromium', 'firefox', 'webkit'].includes(engineName)) {
  console.error('usage: node figma-bench-fonts.mjs <bench dir> <dir with @playwright/test> [chromium|firefox|webkit]');
  process.exit(64);
}
const [benchDir, playwrightDir] = [resolve(benchArg), resolve(playwrightArg)];
const copy = copyOf(playwrightDir);
const pages = readdirSync(benchDir).flatMap((name) => {
  const verify = join(benchDir, name, 'verify');
  return existsSync(verify) ? readdirSync(verify).filter((file) => file.endsWith('.html')).map((file) => join(verify, file)) : [];
});
const browser = await createRequire(join(playwrightDir, 'package.json'))('@playwright/test')[engineName].launch();
// Google writes a stylesheet for the browser that asks, so it is fetched as the engine's pages ask for it.
const probe = await browser.newPage();
const userAgent = await probe.evaluate(() => navigator.userAgent);
await probe.close();

const tally = { sheets: { fetched: 0, held: 0 }, files: { fetched: 0, held: 0 }, failed: [] };

// Pre:  url is a Google Fonts URL; kind is 'sheets' or 'files'
// Post: returns its body from the copy, fetched and kept there first when the copy lacks it, counted in tally; or
//       null when it could not be fetched, recorded in tally.failed
async function fill(url, kind) {
  const id = copyId(engineName, url);
  const held = copyEntry(copy, id);
  if (held !== null) {
    tally[kind].held += 1;
    return held.body;
  }
  try {
    const response = await fetch(url, { headers: { 'user-agent': userAgent }, signal: AbortSignal.timeout(15_000) });
    if (response.status !== 200) throw new Error(`HTTP ${response.status}`);
    const body = Buffer.from(await response.arrayBuffer());
    keep(copy, id, url, Object.fromEntries(response.headers), body);
    tally[kind].fetched += 1;
    return body;
  } catch (error) {
    tally.failed.push({ url, reason: error instanceof Error ? error.message : String(error) });
    return null;
  }
}

const sheets = [...new Set(pages.flatMap((file) => fontSheets(readFileSync(file, 'utf8'))))];
const files = new Set();
for (const sheet of sheets) {
  const css = await fill(sheet, 'sheets');
  if (css !== null) fontFiles(css.toString('utf8')).forEach((file) => files.add(file));
}
for (const file of files) await fill(file, 'files');

// Each page once offline, as the timed run loads it: what it asks for that the copy cannot answer.
const unanswered = [];
for (const file of pages) {
  const record = { answered: 0, unanswered: [] };
  const page = await browser.newPage();
  await page.route(NETWORK, answerOffline(copy, engineName, record));
  try {
    await page.goto(pathToFileURL(file).href);
    await page.evaluate(() => document.fonts.ready);
  } catch (error) {
    record.unanswered.push({ url: '', why: `did not load: ${(error instanceof Error ? error.message : String(error)).split('\n')[0]}` });
  }
  await page.close();
  unanswered.push(...record.unanswered.map((request) => ({ page: relative(benchDir, file), ...request })));
}
await browser.close();

const held = existsSync(copy) ? readdirSync(copy) : [];
const megabytes = held.reduce((sum, file) => sum + statSync(join(copy, file)).size, 0) / 1_048_576;
console.log(`The font copy for ${engineName}, ${copy}:`);
console.log(`  ${sheets.length} stylesheets linked by ${pages.length} pages: ${tally.sheets.fetched} fetched, ${tally.sheets.held} held`);
console.log(`  ${files.size} font files they name, every subset: ${tally.files.fetched} fetched, ${tally.files.held} held`);
for (const { url, reason } of tally.failed) console.log(`  not fetched: ${url} (${reason})`);
console.log(`  it holds ${held.length} files (${held.filter((file) => file.endsWith('.json')).length} entries), ${megabytes.toFixed(1)} MB`);
console.log(`  ${pages.length} pages loaded offline: ${unanswered.length === 0 ? 'none asked for what the copy does not hold' : `${unanswered.length} request${unanswered.length === 1 ? '' : 's'} the copy does not hold`}`);
for (const { page, url, why } of unanswered) console.log(`    ${page}: ${url} (${why})`);
process.exit(tally.failed.length + unanswered.length > 0 ? 1 : 0);
