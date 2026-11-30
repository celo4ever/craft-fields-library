// A site's look before and after a change that must not move it (docs/specs/BRAND-TOKENS.md §8): full-page captures and
// the computed styles of every visible element, by its DOM path, at several widths; then a comparison of two captures
// that counts the pixels and the style properties that differ. Pages render with motion off, so a carousel or a
// transition does not count as a change.
//
// Usage (host, Node 26, from tests/e2e so Playwright resolves):
//   node scripts/look-diff.mjs capture <dir> <base url> <path>... [--widths=390,768,1024,1280,1920]
//   node scripts/look-diff.mjs compare <before dir> <after dir> [--max=20]
// compare exits 1 when any page differs, 2 when the two captures do not hold the same pages.
import { existsSync, mkdirSync, readFileSync, readdirSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { chromium } from '@playwright/test';
import { pixelsApart } from './pixels.mjs';

const PROPS = [
  'display', 'position', 'width', 'height', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
  'padding-top', 'padding-right', 'padding-bottom', 'padding-left', 'gap', 'font-family', 'font-size', 'font-weight',
  'font-style', 'line-height', 'letter-spacing', 'text-transform', 'font-variant-caps', 'text-decoration-line',
  'text-align', 'color', 'background-color', 'background-image', 'border-top-width', 'border-right-width',
  'border-bottom-width', 'border-left-width', 'border-top-color', 'border-right-color', 'border-bottom-color',
  'border-left-color', 'border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius',
  'border-bottom-left-radius', 'box-shadow', 'opacity', 'transform', 'translate', 'scale',
];

const STILL = '*, *::before, *::after { animation: none !important; transition: none !important; caret-color: transparent !important; }';

// Pre:  argv holds `--<name>=<value>` options and positional arguments
// Post: returns {args: the positional ones, opts: {name: value}}
function parse(argv) {
  const args = [];
  const opts = {};
  for (const arg of argv) {
    const m = arg.match(/^--([a-z]+)=(.*)$/);
    if (m) opts[m[1]] = m[2];
    else args.push(arg);
  }
  return { args, opts };
}

// Pre:  path is a site path such as / or /fl-posts/a-post
// Post: returns a file-name-safe slug for it (home for /)
function slugOf(path) {
  return path.replace(/^\/+|\/+$/g, '').replace(/[^a-z0-9]+/gi, '-') || 'home';
}

// Pre:  props is PROPS; runs in the page
// Post: returns {height, elements: {<DOM path>: {<prop>: value}}} for every rendered element under body, a path
//       naming each step by tag and its place among siblings of that tag
function readStyles(props) {
  const pathOf = (el) => {
    const steps = [];
    for (let e = el; e && e !== document.body; e = e.parentElement) {
      const same = [...e.parentElement.children].filter((c) => c.tagName === e.tagName);
      steps.unshift(`${e.tagName.toLowerCase()}${same.length > 1 ? `:nth-of-type(${same.indexOf(e) + 1})` : ''}`);
    }
    return `body>${steps.join('>')}`;
  };
  const elements = {};
  for (const el of document.body.querySelectorAll('*')) {
    if (['SCRIPT', 'STYLE', 'NOSCRIPT', 'TEMPLATE'].includes(el.tagName)) continue;
    const box = el.getBoundingClientRect();
    const cs = getComputedStyle(el);
    if (cs.display === 'none' || (box.width === 0 && box.height === 0)) continue;
    const values = {};
    for (const p of props) values[p] = cs.getPropertyValue(p);
    values.x = String(Math.round(box.left + scrollX));
    values.y = String(Math.round(box.top + scrollY));
    elements[pathOf(el)] = values;
  }
  return { height: document.documentElement.scrollHeight, elements };
}

// Pre:  runs in a loaded page
// Post: resolves once every <img> of the document has loaded or failed, a lazy one included, or after 15 s, and the
//       fonts its text needs are in: a full-page capture starts lazy images below the fold without waiting for them,
//       so the same page would be captured with and without them from one run to the next. An iframe's content is
//       not waited for (the guide's lazy preview iframes): such a page can still differ from one run to the next.
async function settle() {
  const images = [...document.images];
  for (const image of images) image.loading = 'eager';
  const loaded = Promise.all(images.map((image) => image.decode().catch(() => undefined)));
  await Promise.race([loaded, new Promise((resolve) => setTimeout(resolve, 15_000))]);
  await document.fonts.ready;
}

// Pre:  dir is writable; base answers the paths over HTTPS (DDEV's mkcert certificates trusted)
// Post: dir holds <slug>@<width>.png and .json for every path and width
async function capture(dir, base, paths, widths) {
  mkdirSync(dir, { recursive: true });
  const browser = await chromium.launch();
  for (const width of widths) {
    const ctx = await browser.newContext({ viewport: { width, height: 900 }, reducedMotion: 'reduce' });
    const page = await ctx.newPage();
    for (const path of paths) {
      await page.goto(new URL(path, base).href, { waitUntil: 'networkidle' });
      await page.addStyleTag({ content: STILL });
      await page.evaluate(settle);
      const name = `${slugOf(path)}@${width}`;
      await page.screenshot({ path: join(dir, `${name}.png`), fullPage: true });
      writeFileSync(join(dir, `${name}.json`), JSON.stringify(await page.evaluate(readStyles, PROPS)));
      console.log(`captured ${name}`);
    }
    await ctx.close();
  }
  await browser.close();
}

// Pre:  before and after are capture directories
// Post: prints, per page and width, the differing pixels and style properties (at most max of each page's), and
//       returns the exit code: 0 when all are equal, 1 when any differs, 2 when the pages captured are not the same
async function compare(before, after, max) {
  const names = (d) => readdirSync(d).filter((f) => f.endsWith('.json')).map((f) => f.slice(0, -5)).sort();
  const [nb, na] = [names(before), names(after)];
  if (nb.join() !== na.join()) {
    console.log(`not the same pages: only before ${nb.filter((n) => !na.includes(n)).join(', ') || '-'}; only after ${na.filter((n) => !nb.includes(n)).join(', ') || '-'}`);
    return 2;
  }
  const browser = await chromium.launch();
  const page = await browser.newPage();
  let failed = 0;
  for (const name of nb) {
    const [sb, sa] = [before, after].map((d) => JSON.parse(readFileSync(join(d, `${name}.json`), 'utf8')));
    const lines = [];
    for (const path of new Set([...Object.keys(sb.elements), ...Object.keys(sa.elements)])) {
      const [eb, ea] = [sb.elements[path], sa.elements[path]];
      if (!eb || !ea) {
        lines.push(`${eb ? 'gone' : 'new'} ${path}`);
        continue;
      }
      for (const p of Object.keys(eb)) if (eb[p] !== ea[p]) lines.push(`${path} ${p}: ${eb[p]} → ${ea[p]}`);
    }
    const png = (d) => join(d, `${name}.png`);
    const pixels = existsSync(png(before)) && existsSync(png(after)) ? await pixelsApart(page, readFileSync(png(before)), readFileSync(png(after))) : -1;
    const same = pixels === 0 && lines.length === 0 && sb.height === sa.height;
    if (!same) failed++;
    console.log(`${same ? 'same' : 'DIFF'} ${name}: ${pixels === -1 ? 'size differs' : `${pixels} px`}, ${lines.length} style differences, height ${sb.height} → ${sa.height}`);
    for (const line of lines.slice(0, max)) console.log(`    ${line}`);
  }
  await browser.close();
  console.log(`${nb.length - failed} of ${nb.length} identical`);
  return failed === 0 ? 0 : 1;
}

const [mode, ...rest] = process.argv.slice(2);
const { args, opts } = parse(rest);
if (mode === 'capture' && args.length >= 3) {
  const widths = (opts.widths ?? '390,768,1024,1280,1920').split(',').map(Number);
  await capture(args[0], args[1], args.slice(2), widths);
} else if (mode === 'compare' && args.length === 2) {
  process.exitCode = await compare(args[0], args[1], Number(opts.max ?? 20));
} else {
  console.error('usage: look-diff.mjs capture <dir> <base url> <path>... [--widths=…] | compare <before> <after> [--max=…]');
  process.exitCode = 64;
}
