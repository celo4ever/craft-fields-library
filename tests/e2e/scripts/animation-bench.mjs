// The animations' fidelity bench (docs/specs/ANIMATIONS.md § The bench): every corpus scene (tests/fixtures/animation/corpus)
// drawn as pasted and as the sanitizer writes it into its capsule, each in a 640 px box, its animations frozen at 0, 25,
// 50 and 75 % of the original's longest, and the pixels that differ beyond anti-aliasing counted at each instant. The result is compared with
// the baseline tests/fixtures/animation/bench.json: a scene the sanitizer no longer accepts, or one that differs in more
// pixels than its baseline at any instant, is a regression. --save writes the new baseline.
//
// Usage (host, Node 26 and PHP 8.5, from tests/e2e so Playwright resolves): node scripts/animation-bench.mjs [--save]
// Exits 1 on a regression.
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';
import { pixelsApart } from './pixels.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '../../..');
const baselineFile = join(root, 'tests/fixtures/animation/bench.json');
const save = process.argv.includes('--save');
const INSTANTS = [0, 0.25, 0.5, 0.75];
// How far a channel may differ and the pixel count as the same: a shape's edge rasterizes a few units apart in a shadow
// tree (2 pixels, 9/255, on svg-gradient-mask's turning dot), which is no loss.
const ANTI_ALIASING = 24;
const SHELL = '<!doctype html><meta charset="utf-8"><style>body { margin: 0; } #box { width: 640px; }</style>';

// Pre:  scene is a capsules.php entry
// Post: returns the two pages of the scene: as pasted, and as its capsule (the host as _fragments/image.twig writes it,
//       with its node's starting look: a column that centres the scene and fills the box)
function pages(scene) {
  return {
    original: `${SHELL}<div id="box">${scene.paste}</div>`,
    capsule: `${SHELL}<div id="box"><div data-fl-animation="playing" style="display: flex; flex-direction: column; justify-content: center; width: 100%; height: 100%"><template shadowrootmode="open"><style>${scene.css}</style>${scene.html}</template></div></div>`,
  };
}

// Pre:  page shows a bench page
// Post: every animation of the page, its capsule's included, is paused at time ms (the original's longest, × an instant,
//       when ms is null: 0); returns the longest animation's end in ms
async function freeze(page, ms) {
  return page.evaluate(async (at) => {
    const roots = [document, ...[...document.querySelectorAll('[data-fl-animation]')].map((host) => host.shadowRoot).filter(Boolean)];
    const animations = [...new Set(roots.flatMap((r) => r.getAnimations()))];
    const longest = Math.max(0, ...animations.map((a) => {
      const timing = a.effect.getComputedTiming();
      return (Number.isFinite(timing.duration) ? timing.duration : 0) + (a.effect.getTiming().delay ?? 0);
    }));
    for (const a of animations) {
      a.pause();
      a.currentTime = at ?? 0;
    }
    await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    return longest;
  }, ms);
}

// Pre:  file is a bench page's file; ms the instant
// Post: returns the box's capture at that instant, and the page's longest animation
async function shoot(page, file, ms) {
  await page.goto(`file://${file}`);
  const longest = await freeze(page, ms);
  return { png: await page.locator('#box').screenshot({ animations: 'allow' }), longest };
}

const scenes = JSON.parse(execFileSync('php', [join(here, 'animation-capsules.php')], { maxBuffer: 64 * 1024 * 1024 }).toString());
const baseline = save ? {} : JSON.parse(readFileSync(baselineFile, 'utf8'));
const work = mkdtempSync(join(tmpdir(), 'fl-animation-bench-'));
const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 800, height: 1200 }, reducedMotion: 'no-preference' });
const results = {};
const regressions = [];

for (const [name, scene] of Object.entries(scenes)) {
  const row = { accepted: scene.accepted, keptBytes: scene.bytes, removed: scene.removed, differing: [], total: 0 };
  if (scene.accepted) {
    const files = {};
    for (const [kind, html] of Object.entries(pages(scene))) {
      files[kind] = join(work, `${name}.${kind}.html`);
      writeFileSync(files[kind], html);
    }
    const { longest } = await shoot(page, files.original, null);
    for (const fraction of INSTANTS) {
      const ms = Math.round(longest * fraction);
      const original = await shoot(page, files.original, ms);
      const capsule = await shoot(page, files.capsule, ms);
      const differing = await pixelsApart(page, original.png, capsule.png, ANTI_ALIASING);
      const box = await page.evaluate(() => { const r = document.querySelector('#box').getBoundingClientRect(); return Math.round(r.width) * Math.round(r.height); });
      row.total = box;
      row.differing.push(differing);
    }
  }
  results[name] = row;
  const before = baseline[name];
  if (!save && before) {
    if (before.accepted && !row.accepted) {
      regressions.push(`${name}: no longer accepted`);
    }
    row.differing.forEach((n, i) => {
      const was = before.differing?.[i];
      if (was !== undefined && (n === -1 ? was !== -1 : n > was && was !== -1)) {
        regressions.push(`${name} at ${INSTANTS[i] * 100} %: ${n === -1 ? 'its size differs' : `${n} px`} (was ${was === -1 ? 'a different size' : `${was} px`})`);
      }
    });
  }
  const shown = row.accepted ? row.differing.map((n) => (n === -1 ? 'size' : n)).join(' / ') : 'not accepted';
  console.log(`${name.padEnd(18)} ${(row.keptBytes / 1024).toFixed(1).padStart(5)} KB  ${shown}${scene.known ? `  (known: ${scene.known})` : ''}`);
}

await browser.close();
rmSync(work, { recursive: true, force: true });
if (save) {
  writeFileSync(baselineFile, `${JSON.stringify(results, null, 1)}\n`);
  console.log(`saved ${baselineFile}`);
}
if (regressions.length > 0) {
  console.log(`\n${regressions.length} regression(s):\n${regressions.join('\n')}`);
  process.exit(1);
}
