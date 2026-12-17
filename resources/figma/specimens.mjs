// Verify's browser half for a style set (figma-verify@1, kind styles): loads the page figma/render wrote, where each
// button or link style's preset renders alone, gives each its Figma variant's «Label» text, and checks it against
// that variant (specimen.js: height, width where Figma fits it to its label, background, label colour and size).
// Prints a line per preset, writes verify/specimens.json, and exits 1 when one does not hold. A page whose fonts or
// stylesheets did not load, or that does not load within 30 s, is not checked (exit 69, no specimens.json): its labels
// would draw in a fallback font.
//
// Usage: node specimens.mjs <workspace dir> <dir with @playwright/test installed> [chromium|firefox|webkit]

import { readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { notLoadedMessage, unloadedIn, unloadedMessage } from './fidelity.js';
import { compareSpecimen } from './specimen.js';

const [, , workspace, playwrightDir, engineName = 'chromium'] = process.argv;
if (!workspace || !playwrightDir || !['chromium', 'firefox', 'webkit'].includes(engineName)) {
  console.error('usage: node specimens.mjs <workspace dir> <dir with @playwright/test> [chromium|firefox|webkit]');
  process.exit(64);
}
const engine = createRequire(join(playwrightDir, 'package.json'))('@playwright/test')[engineName];
const meta = JSON.parse(readFileSync(join(workspace, 'verify', 'meta.json'), 'utf8'));

// Pre:  the page shows the specimens; preset names one; text is its variant's «Label», or null
// Post: its first non-blank text outside an icon reads text; returns its root's box and look, or null without one
function measureSpecimen({ preset, text }) {
  const root = document.querySelector(`[data-fl-specimen="${CSS.escape(preset)}"]`)?.firstElementChild;
  if (!root) return null;
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
    acceptNode: (node) => (node.nodeValue.trim() !== '' && !node.parentElement.closest('svg') ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP),
  });
  const label = walker.nextNode();
  if (label && text !== null) label.nodeValue = text;
  const box = root.getBoundingClientRect();
  const look = getComputedStyle(label ? label.parentElement : root);
  return { width: box.width, height: box.height, background: getComputedStyle(root).backgroundColor, color: look.color, fontSize: look.fontSize };
}

const browser = await engine.launch();
const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
// The font and stylesheet requests that fail, so a stop says why each did not load.
const failed = [];
page.on('requestfailed', (request) => {
  if (['font', 'stylesheet'].includes(request.resourceType())) failed.push({ url: request.url(), reason: request.failure()?.errorText ?? 'failed' });
});
page.on('response', (response) => {
  if (response.status() >= 400 && ['font', 'stylesheet'].includes(response.request().resourceType())) failed.push({ url: response.url(), reason: `HTTP ${response.status()}` });
});

// Pre:  message says why nothing was checked
// Post: closes the browser, prints the message and exits 69, writing no specimens.json
async function halt(message) {
  await browser.close();
  console.error(`${meta.set}: ${message}`);
  process.exit(69);
}

// Pre:  the page shows the specimens, a label maybe just changed
// Post: resolves once its fonts are loaded; stops the run (halt()) when one it asked for, or a stylesheet, did not
//       load (unloadedIn())
async function fontsLoaded() {
  await page.evaluate(() => document.fonts.ready);
  const unloaded = await page.evaluate(unloadedIn);
  if (unloaded.length > 0) {
    await halt(unloadedMessage(unloaded, failed));
  }
}

try {
  await page.goto(pathToFileURL(join(workspace, 'verify', 'render.html')).href);
} catch (error) {
  await halt(notLoadedMessage(error));
}
await fontsLoaded();
const results = [];
for (const spec of meta.specimens) {
  // A variant with no «Label» draws none: the preview's sample text would widen a box Figma fits to its icon.
  const measured = await page.evaluate(measureSpecimen, { preset: spec.preset, text: spec.label ? spec.label.text : '' });
  await fontsLoaded();
  const again = measured === null ? null : await page.evaluate(measureSpecimen, { preset: spec.preset, text: null });
  results.push(again === null
    ? { preset: spec.preset, ok: false, checks: [{ check: 'render', figma: spec.variant, render: 'missing', ok: false }] }
    : compareSpecimen(spec, again));
}
await browser.close();

const text = (value) => String(value);
for (const result of results) {
  const off = result.checks.filter((c) => !c.ok);
  const notes = result.checks.filter((c) => c.note).map((c) => `${c.check} ${c.figma} → ${c.render}, ${c.note}`);
  const box = result.checks.filter((c) => c.check === 'width' || c.check === 'height');
  console.log(`  ${result.ok ? 'ok ' : 'off'}  ${result.preset.padEnd(28)} ${box.map((c) => `${c.check} ${text(c.figma)} → ${text(c.render)}`).join(', ')}`);
  for (const c of off) console.log(`         ${c.check}: Figma ${text(c.figma)}, render ${text(c.render)}`);
  for (const note of notes) console.log(`         ${note}`);
}
const held = results.filter((r) => r.ok).length;
console.log(`${meta.set}: ${held}/${results.length} style presets hold against their Figma variants (1 px, looks ΔE ≤ 2)`);
writeFileSync(join(workspace, 'verify', 'specimens.json'), JSON.stringify({ schema: meta.schema, set: meta.set, engine: engineName, results }, null, 2) + '\n');
process.exit(held === results.length ? 0 : 1);
