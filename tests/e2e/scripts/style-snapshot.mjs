// The look oracle of docs/specs/P15-EVERY-VALUE.md: every element's box and computed style, for every shipped preset (the
// docs preview route) and the given pages, at three widths, at rest and with :hover forced on each element that
// carries a hover class or a group marker. A later run compares against a saved one, element by element, so moving a
// look from a template into a preset is proved to change nothing.
//
// Usage (host, Node 26, from the plugin's tests/e2e):
//   node scripts/style-snapshot.mjs --base=https://fields-library-e2e.ddev.site --plugin=<plugin dir> --out=<dir> [--pages=/,/fixture-kit] [--only=hero] [--resume]
//   (--resume keeps every record already in --out, so a run a slow page cut short goes on where it stopped)
//   node scripts/style-snapshot.mjs ... --out=<dir> --compare=<saved dir>
//   node scripts/style-snapshot.mjs --out=<dir> --compare=<saved dir> --compare-only    (two saved runs, nothing recorded)
//   --visual compares what each element paints, matched by its content and order rather than its path, so a change of
//   structure that draws the same (a wrapper added, a node split) compares equal (P15 phase 2 onward)
import { chromium } from 'playwright';
import { mkdirSync, readdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { join } from 'node:path';
import { gzipSync, gunzipSync } from 'node:zlib';

const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split('=')).map(([k, ...v]) => [k, v.join('=') || true]));
const base = args.base;
const plugin = args.plugin;
const out = args.out;
const widths = [375, 768, 1280];
const PROPS = [
  'display', 'position', 'top', 'right', 'bottom', 'left', 'z-index', 'float', 'box-sizing',
  'width', 'height', 'min-width', 'min-height', 'max-width', 'max-height',
  'margin-top', 'margin-right', 'margin-bottom', 'margin-left', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
  'flex-direction', 'flex-wrap', 'flex-grow', 'flex-shrink', 'flex-basis', 'order', 'align-items', 'align-self', 'align-content',
  'justify-content', 'justify-items', 'justify-self', 'row-gap', 'column-gap', 'grid-template-columns', 'grid-template-rows',
  'grid-column-start', 'grid-column-end', 'grid-row-start', 'grid-row-end', 'grid-auto-flow',
  'overflow-x', 'overflow-y', 'opacity', 'visibility', 'pointer-events', 'cursor', 'isolation', 'contain',
  'transform', 'translate', 'scale', 'rotate', 'transform-origin',
  'transition-property', 'transition-duration', 'transition-timing-function', 'transition-delay', 'animation-name', 'animation-duration',
  'color', 'background-color', 'background-image', 'background-size', 'background-position', 'background-repeat',
  'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width', 'border-top-style', 'border-top-color',
  'border-right-color', 'border-bottom-color', 'border-left-color', 'border-top-left-radius', 'border-top-right-radius',
  'border-bottom-right-radius', 'border-bottom-left-radius', 'outline-style', 'outline-width', 'outline-color', 'outline-offset', 'box-shadow',
  'font-family', 'font-size', 'font-weight', 'font-style', 'line-height', 'letter-spacing', 'text-align', 'text-transform',
  'text-decoration-line', 'white-space', 'fill', 'stroke', 'stroke-width', 'object-fit', 'object-position', 'aspect-ratio',
  'list-style-type', 'border-collapse', 'vertical-align', 'mix-blend-mode', 'filter', 'backdrop-filter', 'mask-image',
  'user-select', 'touch-action',
];

// Pre:  the page shows a component
// Post: returns {path: {box, style, tag, text, matrix}} for every element under body, path the chain of tag:index from
//       body, text its own text (not its children's), matrix the 2D transform it paints with: translate, rotate, scale
//       and transform composed as CSS applies them, so an inline transform and the individual properties compare alike
async function snapshot(page) {
  return page.evaluate((props) => {
    const result = {};
    const round = (n) => Math.round(n * 1000) / 1000;
    const matrixOf = (cs, box) => {
      const m = new DOMMatrix();
      const length = (value, size) => (value.endsWith('%') ? (parseFloat(value) / 100) * size : parseFloat(value) || 0);
      if (cs.translate && cs.translate !== 'none') {
        const [x = '0px', y = '0px'] = cs.translate.split(' ');
        m.translateSelf(length(x, box.width), length(y, box.height));
      }
      if (cs.rotate && cs.rotate !== 'none') {
        const deg = cs.rotate.split(' ').pop();
        m.rotateSelf(deg.endsWith('turn') ? parseFloat(deg) * 360 : deg.endsWith('rad') ? (parseFloat(deg) * 180) / Math.PI : parseFloat(deg));
      }
      if (cs.scale && cs.scale !== 'none') {
        const [sx, sy = sx] = cs.scale.split(' ').map(parseFloat);
        m.scaleSelf(sx, sy);
      }
      if (cs.transform && cs.transform !== 'none') m.multiplySelf(new DOMMatrix(cs.transform));
      return [m.a, m.b, m.c, m.d, m.e, m.f].map(round).join(' ');
    };
    const walk = (el, path) => {
      const box = el.getBoundingClientRect();
      const cs = getComputedStyle(el);
      const style = {};
      for (const p of props) style[p] = cs.getPropertyValue(p);
      const text = [...el.childNodes].filter((n) => n.nodeType === 3).map((n) => n.textContent).join('').replace(/\s+/g, ' ').trim().slice(0, 60);
      result[path] = { box: [box.x, box.y, box.width, box.height].map((n) => Math.round(n * 2) / 2), style, tag: el.tagName.toLowerCase(), text, matrix: matrixOf(cs, box) };
      [...el.children].forEach((child, i) => {
        if (['SCRIPT', 'STYLE', 'LINK', 'META', 'NOSCRIPT', 'TEMPLATE'].includes(child.tagName)) return;
        walk(child, `${path}/${child.tagName.toLowerCase()}:${i}`);
      });
    };
    walk(document.body, 'body');
    return result;
  }, PROPS);
}

// Pre:  page is loaded
// Post: returns the paths of the elements whose hover would change a look: a hover: or group-hover class, or a group marker
async function hoverTargets(page) {
  return page.evaluate(() => {
    const paths = [];
    const walk = (el, path) => {
      const cls = typeof el.className === 'string' ? el.className : el.getAttribute('class') ?? '';
      if (/(^|\s)(hover:|group(\/[\w-]+)?(\s|$))/.test(cls)) paths.push(path);
      [...el.children].forEach((child, i) => {
        if (['SCRIPT', 'STYLE', 'LINK', 'META', 'NOSCRIPT', 'TEMPLATE'].includes(child.tagName)) return;
        walk(child, `${path}/${child.tagName.toLowerCase()}:${i}`);
      });
    };
    walk(document.body, 'body');
    return paths;
  });
}

// Pre:  path is one of snapshot()'s
// Post: returns the CDP node id of that element
async function nodeId(cdp, path) {
  const { root } = await cdp.send('DOM.getDocument', { depth: -1 });
  const body = root.children.find((n) => n.nodeName === 'HTML').children.find((n) => n.nodeName === 'BODY');
  let node = body;
  for (const step of path.split('/').slice(1)) {
    const index = Number(step.split(':')[1]);
    const children = (node.children ?? []).filter((n) => n.nodeType === 1 && !['SCRIPT', 'STYLE', 'LINK', 'META', 'NOSCRIPT', 'TEMPLATE'].includes(n.nodeName));
    const all = (node.children ?? []).filter((n) => n.nodeType === 1);
    node = all[index] ?? children[index];
    if (!node) return null;
  }
  return node.nodeId;
}

// Pre:  page has loaded
// Post: every font face the page declares has loaded, the page reloaded up to three times while one failed (a font
//       request the network drops draws its texts in their fallback, a few px narrower); throws when one still fails.
//       fonts.ready alone resolves before a face no laid-out text has asked for yet is requested.
async function fontsLoaded(page) {
  for (let attempt = 0; ; attempt++) {
    const failed = await page.evaluate(async () => {
      await Promise.all([...document.fonts].map((face) => face.load().catch(() => null)));
      await document.fonts.ready;
      return [...document.fonts].filter((face) => face.status === 'error').length;
    });
    if (failed === 0) return;
    if (attempt === 3) throw new Error(`${failed} font face(s) failed to load on ${page.url()}`);
    await page.reload({ waitUntil: 'load' });
  }
}

// Pre:  page has loaded
// Post: every CSS transition running in the page has ended, or 3 s have passed: the stylesheet loads after the markup,
//       so an element with a transition-all moves from its unstyled box to its own, and a box read during that move
//       differs from run to run; a transition that never ends (one held by a state) does not hold the run
async function settled(page) {
  await page.evaluate(async () => {
    const ends = document.getAnimations().filter((animation) => animation instanceof CSSTransition).map((animation) => animation.finished.catch(() => null));
    await Promise.race([Promise.all(ends), new Promise((resolve) => setTimeout(resolve, 3000))]);
  });
}

// Pre:  page is open; url renders
// Post: returns the response of url loaded in page, tried a second time with a longer wait when the first load times
//       out (a busy host), so one slow page does not end the run
async function load(page, url) {
  try {
    return await page.goto(url, { waitUntil: 'load' });
  } catch (error) {
    if (error.name !== 'TimeoutError') throw error;
    return page.goto(url, { waitUntil: 'load', timeout: 90000 });
  }
}

// Pre:  page has settled (settled())
// Post: returns a snapshot() whose boxes held across two reads 400 ms apart, the last of up to six: a face or an image
//       that lands late moves the boxes after every wait above, and a box read before it differs from run to run
async function stable(page) {
  const boxes = (snap) => JSON.stringify(Object.values(snap).map((el) => el.box));
  let last = await snapshot(page);
  for (let i = 0; i < 5; i++) {
    await page.waitForTimeout(400);
    const next = await snapshot(page);
    if (boxes(next) === boxes(last)) return next;
    last = next;
  }
  return last;
}

// Pre:  url renders; key names the record
// Post: records rest and hover snapshots of url at every width under out/<key>.json.gz
async function record(browser, url, key, interactions = []) {
  if (args.resume && existsSync(join(out, `${key}.json.gz`))) return;
  const record = {};
  for (const width of widths) {
    const context = await browser.newContext({ ignoreHTTPSErrors: true, viewport: { width, height: 900 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    // A page with a video or a moving strip never goes quiet on the network, so it waits for its load and its fonts.
    const response = await load(page, url);
    await fontsLoaded(page);
    await page.waitForTimeout(800);
    await settled(page);
    if (!response || response.status() !== 200) {
      record[width] = { status: response?.status() ?? 0 };
      await context.close();
      continue;
    }
    await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise((r) => setTimeout(r, 30)); } window.scrollTo(0, 0); });
    await page.waitForTimeout(400);
    await settled(page);
    record[width] = { rest: await stable(page), hover: {}, interactions: {} };
    // The states are read with motion stopped, so a transition halfway through never reads as a difference; the
    // timing values themselves are read at rest, above.
    const still = '*,*::before,*::after{transition:none!important;animation:none!important}';
    await page.addStyleTag({ content: still });
    const cdp = await context.newCDPSession(page);
    await cdp.send('DOM.enable');
    await cdp.send('CSS.enable');
    for (const path of await hoverTargets(page)) {
      const id = await nodeId(cdp, path);
      if (id === null) continue;
      await cdp.send('CSS.forcePseudoState', { nodeId: id, forcedPseudoClasses: ['hover'] });
      await page.waitForTimeout(60);
      record[width].hover[path] = await snapshot(page);
      await cdp.send('CSS.forcePseudoState', { nodeId: id, forcedPseudoClasses: [] });
    }
    for (const [name, act] of interactions) {
      const done = await act(page, width).catch(() => false);
      if (done) {
        await page.waitForTimeout(300);
        record[width].interactions[name] = await snapshot(page);
        await page.reload({ waitUntil: 'load' });
        await fontsLoaded(page);
        await page.waitForTimeout(800);
        await settled(page);
        await page.addStyleTag({ content: still });
      }
    }
    await context.close();
  }
  writeFileSync(join(out, `${key}.json.gz`), gzipSync(JSON.stringify(record)));
}

// The interactions a page offers: the phone menu at 375, the first dropdown at 1280, the first FAQ.
const INTERACTIONS = [
  ['menu', async (page, width) => { if (width !== 375) return false; const t = page.locator('[data-fl-toggle]').first(); if (!(await t.isVisible())) return false; await t.click(); return true; }],
  ['dropdown', async (page, width) => { if (width !== 1280) return false; const t = page.locator('[data-fl-dropdown-toggle], [data-fl-dropdown] button').first(); if (!(await t.count())) return false; await t.click(); return true; }],
  ['faq', async (page) => { const t = page.locator('[data-fl-faq-toggle], [data-fl-faq] button').first(); if (!(await t.count())) return false; await t.scrollIntoViewIfNeeded(); await t.click(); return true; }],
];

// Pre:  x and y are two computed values or boxes, as strings
// Post: returns whether they say the same apart from sub-pixel layout: the same text around their numbers, and each
//       number within 0.6 of the other (two runs round a centred box's edges differently)
function same(x, y) {
  if (x === y) return true;
  const number = /-?\d+(?:\.\d+)?/g;
  if (x.replace(number, '#') !== y.replace(number, '#')) return false;
  const a = x.match(number) ?? [];
  const b = y.match(number) ?? [];
  return a.length === b.length && a.every((n, i) => Math.abs(Number(n) - Number(b[i])) <= 0.6);
}

// Pre:  a and b are two snapshot() results
// Post: returns the differences: {path: [prop, a, b] list}, a missing path as ['(element)', present, missing]
function diff(a, b) {
  const out = {};
  for (const path of new Set([...Object.keys(a ?? {}), ...Object.keys(b ?? {})])) {
    const x = a?.[path];
    const y = b?.[path];
    if (!x || !y) { out[path] = [['(element)', !!x, !!y]]; continue; }
    const d = [];
    if (!same(x.box.join(' '), y.box.join(' '))) d.push(['box', x.box.join(' '), y.box.join(' ')]);
    for (const p of Object.keys(x.style)) if (!same(x.style[p], y.style[p])) d.push([p, x.style[p], y.style[p]]);
    if (d.length) out[path] = d;
  }
  return out;
}

mkdirSync(out, { recursive: true });
const browser = args['compare-only'] ? null : await chromium.launch();
const presets = [];
for (const dir of args['compare-only'] ? [] : readdirSync(join(plugin, 'src/components'))) {
  const presetDir = join(plugin, 'src/components', dir, 'presets');
  if (!existsSync(presetDir)) continue;
  for (const file of readdirSync(presetDir).filter((f) => f.endsWith('.json'))) {
    const handle = JSON.parse(readFileSync(join(presetDir, file), 'utf8')).handle ?? file.replace(/\.json$/, '');
    if (!args.only || args.only.split(',').includes(dir)) presets.push([dir, handle]);
  }
}
for (const [component, handle] of args['compare-only'] ? [] : presets) {
  await record(browser, `${base}/docs/preview/${component}/${handle}`, `preset-${component}-${handle}`, INTERACTIONS);
  process.stdout.write('.');
}
for (const page of (args.pages && !args['compare-only'] ? String(args.pages).split(',') : [])) {
  await record(browser, `${base}${page}`, `page${page.replace(/\//g, '-') || '-home'}`, INTERACTIONS);
  process.stdout.write('p');
}
await browser?.close();
process.stdout.write('\n');

// The groups a painted element is compared on (the --visual compare): what draws it, its box aside.
const PAINT = ['color', 'background-color', 'background-image', 'border-top-width', 'border-right-width', 'border-bottom-width', 'border-left-width',
  'border-top-color', 'border-top-left-radius', 'border-top-right-radius', 'border-bottom-right-radius', 'border-bottom-left-radius', 'box-shadow',
  'outline-style', 'outline-width', 'outline-color', 'opacity', 'visibility', 'font-family', 'font-size', 'font-weight', 'font-style', 'line-height',
  'letter-spacing', 'text-transform', 'text-decoration-line', 'fill', 'stroke', 'filter', 'backdrop-filter', 'mask-image', 'cursor'];

// Pre:  snap is a snapshot() result
// Post: returns key => element for every element that paints something a visitor sees, keyed by what it is and its
//       place among its likes, not by its path: a text by its words, an image, svg or video by its tag, a box by its
//       paint, each with its occurrence; an element hidden itself (display none, or a zero box) is left out
function painted(snap) {
  const out = {};
  const seen = {};
  for (const el of Object.values(snap ?? {})) {
    if (!el.tag || el.style.display === 'none' || el.box[2] === 0 || el.box[3] === 0) continue;
    const s = el.style;
    const box = s['background-color'] !== 'rgba(0, 0, 0, 0)' || s['background-image'] !== 'none' || s['box-shadow'] !== 'none'
      || ['top', 'right', 'bottom', 'left'].some((side) => s[`border-${side}-width`] !== '0px');
    const kind = el.text ? `text:${el.text}` : ['img', 'svg', 'video', 'iframe', 'input', 'textarea', 'select'].includes(el.tag) ? el.tag : box ? 'box' : null;
    if (kind === null) continue;
    seen[kind] = (seen[kind] ?? 0) + 1;
    out[`${kind}#${seen[kind]}`] = el;
  }
  return out;
}

// Pre:  a and b are two snapshot() results
// Post: returns the differences between what they paint (painted()): key => [prop, a, b] list, matched by key
function visualDiff(a, b) {
  const pa = painted(a);
  const pb = painted(b);
  const out = {};
  for (const key of new Set([...Object.keys(pa), ...Object.keys(pb)])) {
    const x = pa[key];
    const y = pb[key];
    if (!x || !y) { out[key] = [['(painted)', !!x, !!y]]; continue; }
    const d = [];
    if (!same(x.box.join(' '), y.box.join(' '))) d.push(['box', x.box.join(' '), y.box.join(' ')]);
    if (!same(x.matrix ?? '', y.matrix ?? '')) d.push(['matrix', x.matrix, y.matrix]);
    for (const p of PAINT) if (!same(x.style[p] ?? '', y.style[p] ?? '')) d.push([p, x.style[p], y.style[p]]);
    if (d.length) out[key] = d;
  }
  return out;
}

if (args.compare) {
  let changed = 0;
  const differ = args.visual ? visualDiff : diff;
  for (const file of readdirSync(out).filter((f) => f.endsWith('.json.gz'))) {
    const saved = join(args.compare, file);
    if (!existsSync(saved)) { console.log(`NEW ${file}`); changed++; continue; }
    const a = JSON.parse(gunzipSync(readFileSync(saved)));
    const b = JSON.parse(gunzipSync(readFileSync(join(out, file))));
    for (const width of widths) {
      const parts = [['rest', a[width]?.rest, b[width]?.rest]];
      for (const k of new Set([...Object.keys(a[width]?.hover ?? {}), ...Object.keys(b[width]?.hover ?? {})])) parts.push([`hover ${k}`, a[width]?.hover?.[k], b[width]?.hover?.[k]]);
      for (const k of new Set([...Object.keys(a[width]?.interactions ?? {}), ...Object.keys(b[width]?.interactions ?? {})])) parts.push([`after ${k}`, a[width]?.interactions?.[k], b[width]?.interactions?.[k]]);
      for (const [label, x, y] of parts) {
        const d = differ(x, y);
        if (Object.keys(d).length) {
          changed++;
          console.log(`DIFF ${file} ${width} ${label}`);
          for (const [path, rows] of Object.entries(d).slice(0, 8)) console.log(`  ${path}\n    ${rows.slice(0, 6).map((r) => r.join(': ')).join('\n    ')}`);
        }
      }
    }
  }
  console.log(changed === 0 ? 'IDENTICAL' : `${changed} difference(s)`);
  process.exitCode = changed === 0 ? 0 : 1;
}
