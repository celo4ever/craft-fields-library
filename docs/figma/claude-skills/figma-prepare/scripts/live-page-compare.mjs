// The share of pixels that differ, block by block, between a Figma render of a version frame and the live page at
// the same width, and a side-by-side sheet (references/live-page.md). Usage, from a directory where Playwright is
// installed: node live-page-compare.mjs <out dir> <width> [names, comma separated]
// Reads <out dir>/tree-<width>.json and live-<width>.png (live-page-extract.mjs) and figma-<width>.png (the version
// frame rendered at scale 1); writes compare-<width>.png.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const require = createRequire(`${process.cwd()}/`);
const { chromium } = (() => { try { return require('playwright'); } catch { return require('@playwright/test'); } })();
const [L, W, namesArg] = process.argv.slice(2);
const tree = JSON.parse(readFileSync(`${L}/tree-${W}.json`));
const b64 = f => 'data:image/png;base64,' + readFileSync(`${L}/${f}`).toString('base64');
const names = namesArg ? namesArg.split(',') : tree.sections.map(s => `Block ${s.i + 1}`);
const browser = await chromium.launch();
const page = await browser.newPage();
const rows = await page.evaluate(async ({ live, figma, sections, names }) => {
  const load = src => new Promise(r => { const i = new Image(); i.onload = () => r(i); i.src = src; });
  const [a, b] = await Promise.all([load(live), load(figma)]);
  const w = a.width, h = Math.min(a.height, b.height);
  const ca = new OffscreenCanvas(w, h), cb = new OffscreenCanvas(w, h);
  ca.getContext('2d').drawImage(a, 0, 0); cb.getContext('2d').drawImage(b, 0, 0);
  const out = [];
  for (const s of sections) {
    const y0 = s.y, y1 = Math.min(s.y + s.h, h);
    const da = ca.getContext('2d').getImageData(0, y0, w, y1 - y0).data, db = cb.getContext('2d').getImageData(0, y0, w, y1 - y0).data;
    let diff = 0;
    for (let i = 0; i < da.length; i += 4) if (Math.abs(da[i] - db[i]) + Math.abs(da[i + 1] - db[i + 1]) + Math.abs(da[i + 2] - db[i + 2]) > 48) diff++;
    out.push({ section: names[s.i], y: y0, h: s.h, differing: Math.round(diff / (da.length / 4) * 10000) / 100 });
  }
  return { size: [a.width, a.height, b.width, b.height], out };
}, { live: b64(`live-${W}.png`), figma: b64(`figma-${W}.png`), sections: tree.sections, names });
console.log(JSON.stringify(rows));
// side by side, live left and Figma right
const scale = W === '1440' ? 0.35 : 0.6;
await page.setContent(`<body style="margin:0;background:#fff;font:600 14px system-ui"><div style="display:flex;gap:16px;padding:16px"><figure style="margin:0"><figcaption>Live · ${W}px</figcaption><img src="${b64(`live-${W}.png`)}" style="width:${W * scale}px;border:1px solid #ccc"></figure><figure style="margin:0"><figcaption>Figma · ${W}px</figcaption><img src="${b64(`figma-${W}.png`)}" style="width:${W * scale}px;border:1px solid #ccc"></figure></div></body>`);
await page.screenshot({ path: `${L}/compare-${W}.png`, fullPage: true });
await browser.close();
