// Verify's browser half (docs/internal/figma/PLAN.md §3, tools 3 and 4): loads the page figma/render wrote at the
// width of every version, measures the box of every node (data-fl-node) against the box of its Figma layer
// in that version (structure.json), counts the pixels that differ from that version's PNG, and writes
// verify/fidelity.json, verify/render-<bp>.png and verify/diff-<bp>.png: the Figma frame faded, the
// differing pixels in red, and for every node more than the tolerance off its Figma box (blue) and its
// rendered box (orange). A node missing from a version must render hidden at its width; a list item is
// measured against its own Figma item. A tabs component is also shot with each other tab active, against
// that option's variant (J6), and an item with a hover variant of its own with the pointer on it, at its
// variant's width, against that variant (P10). A version with a hover variant is also shot with the pointer on the
// component and diffed with that variant, and every style variant's preset with its own variants. The range
// check renders the widths between the versions too, where Figma draws nothing: each version's range ends
// must lay out as its design width does, without scrolling sideways, a node leaving its parent, siblings
// running into each other or a node that fills its column's width no longer filling it. The focus walk tabs through
// the render at each version's width and checks each focused element's ring against the Brand's, and by its pixels
// whether it can be seen on what it sits on (RING_CONTRAST). Runs on the host, with
// the Playwright of tests/e2e, in Chromium unless another engine is named (firefox, webkit), which fidelity.json
// records. A page whose fonts or stylesheets did not load, or that does not load within 30 s, stops the run before it
// is measured (exit 69, no fidelity.json): its text would draw in a fallback font and read as a regression of the
// import. With --offline, which the bench passes, a page sends nothing to the network: its Google Fonts are answered
// from the copy bin/figma-bench --prefill fills (fonts.js), and a request the copy cannot answer stops the run the same
// way. It then prints, on stderr since stdout is the report, how many requests the copy answered.
//
// Usage: node shoot.mjs <workspace dir> <dir with @playwright/test installed> [chromium|firefox|webkit] [--offline]

import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { pathToFileURL } from 'node:url';
import { FOCUS_STOPS, RING_CONTRAST, TOLERANCE, backdropIn, compare, compareLooks, compareRing, cutIn, hideAdded, layoutIn, lookScore, measureIn, nodesById, notLoadedMessage, rangeProblems, rangeWidths, ringContrast, ringIn, settleIn, styleIn, targetsOf, unloadedIn, unloadedMessage } from './fidelity.js';
import { NETWORK, answerOffline, copyOf } from './fonts.js';

// A pixel differs when one of its colour channels is more than this far apart (of 255) in the render and in Figma:
// the two rasterizers antialias edges and glyphs differently by less than this on shapes and texts that match, so a
// smaller difference is noise, not a fidelity gap.
const CHANNEL_TOLERANCE = 40;

const args = process.argv.slice(2);
const offline = args.includes('--offline');
const [workspace, playwrightDir, engineName = 'chromium'] = args.filter((arg) => arg !== '--offline');
const ENGINES = ['chromium', 'firefox', 'webkit'];
if (!workspace || !playwrightDir || !ENGINES.includes(engineName)) {
  console.error('usage: node shoot.mjs <workspace dir> <dir with @playwright/test> [chromium|firefox|webkit] [--offline]');
  process.exit(64);
}
const engine = createRequire(join(playwrightDir, 'package.json'))('@playwright/test')[engineName];
const read = (file) => JSON.parse(readFileSync(join(workspace, file), 'utf8'));
const meta = read('verify/meta.json');
const structure = read('structure.json');
const styles = read('styles.json');
const png = (file) => 'data:image/png;base64,' + readFileSync(join(workspace, file)).toString('base64');

// The nodes a render must place where their Figma layers are, and the switched ones matched to their items
// (fidelity.js, shared with the CP's «Check automatically»).
const { targets, switched } = targetsOf(structure);
const byId = nodesById(structure);

// Pre:  page shows the render at one width
// Post: returns measureIn() of it, from the render's root
const measure = (page) => page.evaluate(measureIn, { root: '#' + meta.root, switched });

// Pre:  page shows the render at one width
// Post: returns styleIn() of it: what each node's elements compute, for the comparison of looks
const style = (page) => page.evaluate(styleIn, { switched });

// The font and stylesheet requests each page saw fail, so a stop says why each did not load.
const failedLoads = new WeakMap();

// Pre:  page is new, not yet navigated
// Post: page records each font or stylesheet request that fails, or is answered 400 or more, as {url, reason}
function watch(page) {
  const failed = [];
  const kinds = ['font', 'stylesheet'];
  failedLoads.set(page, failed);
  page.on('requestfailed', (request) => {
    if (kinds.includes(request.resourceType())) failed.push({ url: request.url(), reason: request.failure()?.errorText ?? 'failed' });
  });
  page.on('response', (response) => {
    if (response.status() >= 400 && kinds.includes(response.request().resourceType())) failed.push({ url: response.url(), reason: `HTTP ${response.status()}` });
  });
}

// Offline, what the copy answered of every page's requests, and what it could not (answerOffline()).
const copy = copyOf(playwrightDir);
const offlineRecord = { answered: 0, unanswered: [] };

// Pre:  page is new; file is a page under verify/
// Post: page shows it, its failed loads watched (watch()) and, offline, its network requests answered from the copy;
//       stops the run (halt()) when it does not load
async function load(page, file) {
  watch(page);
  if (offline) await page.route(NETWORK, answerOffline(copy, engineName, offlineRecord));
  try {
    await page.goto(pathToFileURL(join(workspace, 'verify', file)).href);
  } catch (error) {
    await halt(notLoadedMessage(error));
  }
}

// Pre:  page is new; file is a render page under verify/ (render.html unless given)
// Post: page shows it, without what the build added that Figma never drew (hideAdded())
async function open(page, file = 'render.html') {
  await load(page, file);
  await page.evaluate(hideAdded, Object.keys(byId));
}

// Pre:  canvasPage is a blank page; nodes are one breakpoint's node results
// Post: draws the diff of the two images and the off boxes, returns the pixel statistics. A Figma image that
//       reaches past its node (meta.origins: a shadow) is drawn with the node's top-left on the render's, over the
//       render's area: what it shows past the node is not in an element's shot
async function diff(canvasPage, figmaFile, renderFile, nodes) {
  return canvasPage.evaluate(async ({ figmaUrl, renderUrl, boxes, channelTolerance, origin }) => {
    const load = (src) => new Promise((resolve, reject) => { const image = new Image(); image.onload = () => resolve(image); image.onerror = reject; image.src = src; });
    const [figma, render] = await Promise.all([load(figmaUrl), load(renderUrl)]);
    const width = origin ? render.width : Math.max(figma.width, render.width);
    const height = origin ? render.height : Math.max(figma.height, render.height);
    const at = (image) => (image === figma && origin ? [-origin.x, -origin.y] : [0, 0]);
    const layer = (image) => { const c = new OffscreenCanvas(width, height); const g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, width, height); g.drawImage(image, ...at(image)); return g.getImageData(0, 0, width, height).data; };
    const a = layer(figma);
    const b = layer(render);
    document.body.innerHTML = '';
    document.body.style.margin = '0';
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    document.body.appendChild(canvas);
    const g = canvas.getContext('2d');
    g.fillStyle = '#fff';
    g.fillRect(0, 0, width, height);
    g.globalAlpha = 0.35;
    g.drawImage(figma, ...at(figma));
    g.globalAlpha = 1;
    const out = g.getImageData(0, 0, width, height);
    let differing = 0;
    for (let i = 0; i < a.length; i += 4) {
      if (Math.max(Math.abs(a[i] - b[i]), Math.abs(a[i + 1] - b[i + 1]), Math.abs(a[i + 2] - b[i + 2])) > channelTolerance) {
        differing++;
        out.data[i] = 230; out.data[i + 1] = 40; out.data[i + 2] = 40; out.data[i + 3] = 255;
      }
    }
    g.putImageData(out, 0, 0);
    g.lineWidth = 2;
    g.font = '12px sans-serif';
    for (const [id, node] of Object.entries(boxes)) {
      if (node.ok || node.render === null || node.figma === null) continue;
      g.strokeStyle = '#2458a6';
      g.strokeRect(node.figma.x, node.figma.y, node.figma.w, node.figma.h);
      g.strokeStyle = '#d9730d';
      g.strokeRect(node.render.x, node.render.y, node.render.w, node.render.h);
      g.fillStyle = '#d9730d';
      g.fillText(id, node.render.x + 3, node.render.y + 13);
    }
    return { figma: [figma.width, figma.height], render: [render.width, render.height], differing: Math.round((differing / (width * height)) * 10000) / 100 };
  }, { figmaUrl: png(figmaFile), renderUrl: png(renderFile), boxes: nodes, channelTolerance: CHANNEL_TOLERANCE, origin: meta.origins?.[figmaFile] ?? null });
}

// Pre:  the version at $bp has a hover variant (meta.hoverImages)
// Post: shoots the render with the pointer on the component root, once its transitions are over, as
//       verify/render-<bp>-hover.png, diffs it with the hover variant's PNG (verify/diff-<bp>-hover.png) and
//       returns the pixel statistics
async function shootHover(bp, width) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  await open(page);
  await settle(page);
  await page.hover(`#${meta.root} [data-fl-node="${structure.root}"]`);
  await settle(page);
  await page.locator('#' + meta.root).screenshot({ path: join(workspace, `verify/render-${bp}-hover.png`) });
  await page.close();
  const canvasPage = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  const pixels = await diff(canvasPage, meta.hoverImages[bp], `verify/render-${bp}-hover.png`, {});
  await canvasPage.locator('canvas').screenshot({ path: join(workspace, `verify/diff-${bp}-hover.png`) });
  await canvasPage.close();
  return pixels;
}

// Pre:  item is a node id with a hover variant image at bp (meta.itemHoverImages, P10)
// Post: shoots the item's first occurrence with the pointer on it, laid out at the width of its hover variant
//       (the component's own frame, which Figma renders), as verify/render-<bp>-item-<item>.png, diffs it with that
//       image (verify/diff-<bp>-item-<item>.png) and returns the pixel statistics
async function shootItemHover(bp, width, item) {
  const image = meta.itemHoverImages[item][bp];
  const own = readFileSync(join(workspace, image)).readUInt32BE(16);
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  await open(page);
  const target = page.locator(`#${meta.root} [data-fl-node="${item}"]`).first();
  await target.evaluate((el, w) => { el.style.width = `${w}px`; el.style.flex = 'none'; el.style.maxWidth = 'none'; }, own);
  await settle(page);
  await target.hover();
  await settle(page);
  const file = `verify/render-${bp}-item-${item}.png`;
  await target.screenshot({ path: join(workspace, file) });
  await page.close();
  const canvasPage = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  const pixels = await diff(canvasPage, image, file, {});
  await canvasPage.locator('canvas').screenshot({ path: join(workspace, `verify/diff-${bp}-item-${item}.png`) });
  await canvasPage.close();
  return pixels;
}

// Pre:  the component is a tabs component and tab $key has an image at $bp (meta.tabImages, J6)
// Post: shoots the render with tab $key active, as the runtime leaves it (resources/runtime/tabs.js): its
//       triggers and panels data-active, every other panel hidden; as verify/render-<bp>-tab<key>.png, diffs it
//       with that option's PNG (verify/diff-<bp>-tab<key>.png) and returns the pixel statistics
async function shootTab(bp, width, key) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  await open(page);
  await settle(page);
  await page.evaluate(({ root, key }) => {
    const group = document.querySelector(`#${root} [data-fl-tabs]`);
    if (!group) return;
    group.querySelectorAll('[data-fl-tab]').forEach((t) => t.toggleAttribute('data-active', t.getAttribute('data-fl-tab') === key));
    group.querySelectorAll('[data-fl-tab-panel]').forEach((p) => {
      const on = p.getAttribute('data-fl-tab-panel') === key;
      p.toggleAttribute('data-active', on);
      p.hidden = !on;
    });
  }, { root: meta.root, key });
  await settle(page);
  await page.locator('#' + meta.root).screenshot({ path: join(workspace, `verify/render-${bp}-tab${key}.png`) });
  await page.close();
  const canvasPage = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  const pixels = await diff(canvasPage, meta.tabImages[key][bp], `verify/render-${bp}-tab${key}.png`, {});
  await canvasPage.locator('canvas').screenshot({ path: join(workspace, `verify/diff-${bp}-tab${key}.png`) });
  await canvasPage.close();
  return pixels;
}

// Pre:  the component is a menu on phones (C16) whose Open variant has an image at $bp (meta.menuImages)
// Post: opens the menu as a click on its toggle leaves it (resources/runtime/nav.js: the target's open mark
//       `data-fl-open`, whose looks its preset styles, the toggle aria-expanded; the render page runs no runtime), then
//       measures the panel's
//       nodes against the Open variant's boxes and shoots the image's height from the root's top as
//       verify/render-<bp>-menu.png, diffed with the Open variant's PNG (verify/diff-<bp>-menu.png); returns
//       {pixels, score, nodes}
async function shootMenu(bp, width) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  await open(page);
  await settle(page);
  await page.evaluate((root) => {
    const toggle = document.querySelector(`#${root} [data-fl-toggle]`);
    const target = toggle && document.getElementById(toggle.getAttribute('data-fl-toggle'));
    if (!target) return;
    target.setAttribute('data-fl-open', '');
    toggle.setAttribute('aria-expanded', 'true');
  }, meta.root);
  await settle(page);
  const rendered = await measure(page);
  const nodes = compare(targets.filter((t) => t.menu), rendered, bp, true);
  const image = readFileSync(join(workspace, meta.menuImages[bp]));
  const height = image.readUInt32BE(20) - (meta.origins?.[meta.menuImages[bp]]?.y ?? 0);
  const origin = await page.locator('#' + meta.root).boundingBox();
  await page.screenshot({ path: join(workspace, `verify/render-${bp}-menu.png`), clip: { x: origin.x, y: origin.y, width, height } });
  await page.close();
  const canvasPage = await browser.newPage({ viewport: { width, height: Math.max(900, height) }, deviceScaleFactor: 1 });
  const pixels = await diff(canvasPage, meta.menuImages[bp], `verify/render-${bp}-menu.png`, {});
  await canvasPage.locator('canvas').screenshot({ path: join(workspace, `verify/diff-${bp}-menu.png`) });
  await canvasPage.close();
  const within = Object.values(nodes).filter((n) => n.ok).length;
  return { pixels, score: { nodes: Object.keys(nodes).length, withinTolerance: within }, nodes };
}

// WebKit on macOS moves the focus to links and buttons only with Option held, as Safari does with its «Press Tab to
// highlight each item» off; a plain Tab there would reach nothing and check nothing.
const TAB = engineName === 'webkit' && process.platform === 'darwin' ? 'Alt+Tab' : 'Tab';

// Pre:  root is the render's wrapper id; the page runs no runtime
// Post: each tab group's stops are as the tabs runtime leaves them on load (resources/runtime/tabs.js, the WAI-ARIA
//       tabs pattern): its active trigger tabindex 0 and the others -1, and each panel that has no tabindex of its own
//       0 unless the first of its content in document order takes the focus; in accordion mode, where the triggers do
//       not render, the panels take none
const tabStops = (root) => {
  const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), iframe, [contenteditable]:not([contenteditable="false"]), [tabindex]:not([tabindex="-1"]), audio[controls], video[controls]';
  const MEDIA = 'img, picture, video, svg, canvas, audio, iframe';
  const firstTakesFocus = (panel) => {
    const walker = document.createTreeWalker(panel, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
      if (node.nodeType === Node.TEXT_NODE) { if (node.textContent.trim() !== '') return false; } else if (node.matches(FOCUSABLE)) return true; else if (node.matches(MEDIA)) return false;
    }
    return false;
  };
  for (const group of document.querySelectorAll(`#${root} [data-fl-tabs]`)) {
    const tabs = [...group.querySelectorAll('[data-fl-tab]')];
    const accordion = tabs.every((tab) => tab.getClientRects().length === 0);
    tabs.forEach((tab) => tab.setAttribute('tabindex', tab.hasAttribute('data-active') ? '0' : '-1'));
    for (const panel of group.querySelectorAll('[data-fl-tab-panel]')) {
      if (!panel.hasAttribute('tabindex') && !accordion && !firstTakesFocus(panel)) panel.setAttribute('tabindex', '0');
    }
  }
};

// Pre:  root is the render's wrapper id; the page runs no runtime
// Post: every loop's pause control under it is shown, as resources/runtime/video.js initVideos() leaves it on load:
//       `(pause).hidden = false`. Under reduced motion the runtime also presses it, which the bench does not emulate.
//       tests/Figma/ModulesTest.php reads both, so a change to what the runtime does there fails until this follows
const pauseStops = (root) => {
  for (const pause of document.querySelectorAll(`#${root} [data-fl-video-pause]`)) pause.hidden = false;
};

// The key of a loop's pause control, an image's, a slot's or a box's own background's (Translator::imageVideo(),
// video(), background()), '#<n>' from its second element on: on the video page only these are read, the rest being
// the render's, read on render.html.
const PAUSE_KEY = /\.(video|background)\.pause(#\d+)?$/;

// The shots of a ring's contrast reach this many CSS px past the element's box, past its band (RING_CONTRAST.bandPx).
const RING_MARGIN = 12;

// Pre:  page shows the render with the keyboard's focus on an element; canvas is a blank page whose ringContrast is
//       fidelity.js's
// Post: returns ringContrast()'s of the element's ring, from a shot of it focused and one at rest, with over: what the
//       first side that does not hold sits on (backdropIn()), else null. The element is blurred for the shot at rest,
//       then given the keyboard's focus again, so the walk goes on from it as it was. The page is first scrolled to
//       show the ring's reach (RING_MARGIN past the box) where the screen holds it, since Tab shows only the box: one
//       Tab brought up from below the fold sits on the screen's edge, its ring past it. The browser's own ring
//       (outline auto, no box shadow) is not judged, as WCAG leaves the user agent's indicator out (2.4.13), nor an
//       element out of the screen
async function contrastOf(page, canvas) {
  const unjudged = { sides: { top: null, right: null, bottom: null, left: null }, ok: null, over: null };
  const { width, height } = page.viewportSize();
  const scrolled = await page.evaluate((margin) => {
    const r = document.activeElement.getBoundingClientRect();
    const below = Math.ceil(r.bottom + margin - innerHeight);
    const above = Math.ceil(margin - r.top);
    const by = r.height + 2 * margin > innerHeight ? 0 : below > 0 ? below : above > 0 ? -above : 0;
    if (by !== 0) window.scrollBy({ top: by, behavior: 'instant' });
    return by !== 0;
  }, RING_MARGIN);
  if (scrolled) await settle(page);
  const at = await page.evaluate(() => {
    const element = document.activeElement;
    const r = element.getBoundingClientRect();
    const s = getComputedStyle(element);
    const radius = (value) => (value.endsWith('%') ? (Math.min(r.width, r.height) * Number.parseFloat(value)) / 100 : Number.parseFloat(value) || 0);
    // A colour as sRGB, in whatever space the page wrote it: a canvas resolves it.
    const rgb = (colour) => {
      const g = document.createElement('canvas').getContext('2d');
      g.fillStyle = colour;
      g.fillRect(0, 0, 1, 1);
      return [...g.getImageData(0, 0, 1, 1).data.slice(0, 3)];
    };
    const shadow = s.boxShadow === 'none' ? null : s.boxShadow.match(/(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\([^)]*\)|#[0-9a-f]{3,8}\b/i)?.[0] ?? null;
    const browser = s.outlineStyle === 'auto' && s.boxShadow === 'none';
    const ring = !browser && s.outlineStyle !== 'none' ? rgb(s.outlineColor) : shadow === null ? null : rgb(shadow);
    // The screen's top and bottom, where the page goes on past them.
    const open = { top: scrollY > 0, bottom: Math.ceil(scrollY + innerHeight) < document.documentElement.scrollHeight };
    return { x: r.left, y: r.top, w: r.width, h: r.height, scale: devicePixelRatio, radii: [s.borderTopLeftRadius, s.borderTopRightRadius, s.borderBottomRightRadius, s.borderBottomLeftRadius].map(radius), ring, browser, open };
  });
  const [left, top] = [Math.max(0, Math.floor(at.x - RING_MARGIN)), Math.max(0, Math.floor(at.y - RING_MARGIN))];
  const clip = { x: left, y: top, width: Math.min(width, Math.ceil(at.x + at.w + RING_MARGIN)) - left, height: Math.min(height, Math.ceil(at.y + at.h + RING_MARGIN)) - top };
  if (at.browser || clip.width <= 0 || clip.height <= 0) {
    return unjudged;
  }
  const focused = await page.screenshot({ clip });
  const backdrop = await page.evaluate(backdropIn);
  await page.evaluate(() => { window.flRingAt = document.activeElement; window.flRingAt.blur(); });
  await settle(page);
  const rest = await page.screenshot({ clip });
  await page.evaluate(() => { window.flRingAt.focus({ focusVisible: true, preventScroll: true }); delete window.flRingAt; });
  await settle(page);
  const url = (shot) => 'data:image/png;base64,' + shot.toString('base64');
  const box = { x: (at.x - clip.x) * at.scale, y: (at.y - clip.y) * at.scale, w: at.w * at.scale, h: at.h * at.scale, radii: at.radii.map((r) => r * at.scale), scale: at.scale };
  // An edge of the shot is open where it is the screen's: the clip reaches it and the page goes on.
  const open = { top: at.open.top && clip.y === 0, bottom: at.open.bottom && clip.y + clip.height >= height };
  const result = await canvas.evaluate(async (args) => {
    const decode = async (src) => {
      const image = new Image();
      image.src = src;
      await image.decode();
      const c = new OffscreenCanvas(image.width, image.height);
      const g = c.getContext('2d');
      g.drawImage(image, 0, 0);
      return g.getImageData(0, 0, image.width, image.height);
    };
    return window.ringContrast({ ...args, focused: await decode(args.focused), rest: await decode(args.rest) });
  }, { focused: url(focused), rest: url(rest), box, ring: at.ring, limits: RING_CONTRAST, open });
  const failing = Object.entries(result.sides).find(([, share]) => share !== null && share < RING_CONTRAST.share)?.[0];
  return { ...result, over: failing === undefined ? null : backdrop?.[failing] ?? null };
}

// Pre:  width is a version's design width
// Post: walks the render at width (walkFocus()), then, where meta.video names the page that draws each image and loop
//       a site may fill with a looping video as one (VerifyMeta::loops()), that page for its pause controls, and
//       returns {reached, rings, score, contrast} over both: each element read in order, their checks' score, and
//       {rings, within}: how many rings had a side in the shots, and how many of them hold
async function shootFocus(width) {
  const rings = await walkFocus(width, 'render.html', false);
  if (meta.video) rings.push(...await walkFocus(width, meta.video.html, true));
  const measured = rings.filter((ring) => ring.contrast.ok !== null);
  return { reached: rings.length, rings, score: lookScore(rings), contrast: { rings: measured.length, within: measured.filter((ring) => ring.contrast.ok).length } };
}

// Pre:  width as shootFocus(); file is a render page under verify/; pauses says it is the video page
// Post: tabs through file at width, its tabs as the runtime leaves them (tabStops()) and, on the video page, its pause
//       controls (pauseStops()), from the page's top until the focus leaves the render or comes back to where it began
//       (at most FOCUS_STOPS), and returns each element the focus reached in order, on the video page each pause
//       control only (PAUSE_KEY): ringIn()'s and cutIn()'s of it with compareRing()'s checks and its contrast
//       (contrastOf())
async function walkFocus(width, file, pauses) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  const canvas = await browser.newPage();
  await canvas.addScriptTag({ content: `window.ringContrast = ${ringContrast};` });
  await open(page, file);
  await settle(page);
  await page.evaluate(tabStops, meta.root);
  if (pauses) await page.evaluate(pauseStops, meta.root);
  const rings = [];
  for (let step = 0; step < FOCUS_STOPS; step++) {
    await page.keyboard.press(TAB);
    await settle(page);
    const read = await page.evaluate(ringIn, { root: '#' + meta.root });
    if (read === null || read.seen) break;
    const { seen, ...ring } = read;
    if (pauses && !PAUSE_KEY.test(ring.key)) continue;
    const cut = await page.evaluate(cutIn, {});
    const contrast = await contrastOf(page, canvas);
    rings.push({ ...ring, cut, ...compareRing({ ...ring, cut }), contrast });
  }
  await canvas.close();
  await page.close();
  return rings;
}

// Pre:  id is the render's wrapper (meta.root), at the page's top left
// Post: the wrapper holds a root that leaves the flow (a header over the first section, C21: fixed, or absolute) at the
//       root's height, so a shot of the wrapper covers it instead of finding no box; a root in the flow leaves the
//       wrapper its own height
const holdRoot = (id) => {
  const wrapper = document.getElementById(id);
  const root = wrapper?.firstElementChild;
  const out = root !== null && root !== undefined && ['fixed', 'absolute'].includes(getComputedStyle(root).position);
  wrapper.style.position = out ? 'relative' : '';
  wrapper.style.height = out ? `${root.getBoundingClientRect().height}px` : '';
};

// Pre:  page has loaded a render, and may just have changed its state (a hover, a tab)
// Post: resolves once it is drawn and settled (settleIn()) and its wrapper holds its root (holdRoot()); stops the run
//       when, offline, a page asked for what the copy does not hold, or a font or a stylesheet it asked for did not
//       load (unloadedIn())
const settle = async (page) => {
  await page.evaluate(settleIn);
  if (offlineRecord.unanswered.length > 0) {
    await halt(unansweredMessage());
  }
  const unloaded = await page.evaluate(unloadedIn);
  if (unloaded.length > 0) {
    await halt(unloadedMessage(unloaded, failedLoads.get(page) ?? []));
  }
  await page.evaluate(holdRoot, meta.root);
};

// Pre:  offline, a page asked for what the copy does not hold (offlineRecord.unanswered is not empty)
// Post: returns which requests, and where the copy is
const unansweredMessage = () => `The render asked for what the font copy (${copy}) does not hold, so it was not measured offline: `
  + offlineRecord.unanswered.map(({ url, why }) => `${url} (${why === 'missing' ? 'not in the copy' : 'not a Google font'})`).join('; ')
  + '. Fill the copy, then measure again.';

// Pre:  message says why the render was not measured
// Post: closes the browser, prints the message, and exits 69 (EX_UNAVAILABLE, as verify.mjs gives an environment it
//       cannot run in): no fidelity.json is written, an earlier one stays, and no problem is read from a measurement
//       that did not happen
async function halt(message) {
  await browser.close();
  console.error(`${structure.handle}: ${message}`);
  process.exit(69);
}

// Pre:  page shows the render at one width
// Post: returns layoutIn() of it
const layout = (page) => page.evaluate(layoutIn);

// Pre:  page loads the render
// Post: returns its layout() at width, once settled
async function layoutAt(width) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  await open(page);
  await settle(page);
  const facts = await layout(page);
  await page.close();
  return facts;
}

// Pre:  meta.presets names a style variant preset (I4i): its page and its variants' images
// Post: shoots its page at every version's width as verify/render-<preset>-<bp>.png, diffs it with that
//       variant's PNG (verify/diff-<preset>-<bp>.png) and returns {breakpoints {<bp>: pixels}, differing}
async function shootPreset(preset, spec) {
  const out = { breakpoints: {} };
  for (const [bp, width] of Object.entries(meta.widths)) {
    if (!spec.images[bp] || !existsSync(join(workspace, spec.images[bp]))) continue;
    const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
    await load(page, spec.html);
    await page.evaluate(hideAdded, Object.keys(byId));
    await settle(page);
    await page.locator('#' + meta.root).screenshot({ path: join(workspace, `verify/render-${preset}-${bp}.png`) });
    await page.close();
    const canvasPage = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
    out.breakpoints[bp] = await diff(canvasPage, spec.images[bp], `verify/render-${preset}-${bp}.png`, {});
    await canvasPage.locator('canvas').screenshot({ path: join(workspace, `verify/diff-${preset}-${bp}.png`) });
    await canvasPage.close();
  }
  const values = Object.values(out.breakpoints).map((p) => p.differing);
  out.differing = values.length === 0 ? null : Math.round((values.reduce((a, b) => a + b, 0) / values.length) * 100) / 100;
  return out;
}

const browser = await engine.launch();
const breakpoints = {};
for (const [bp, width] of Object.entries(meta.widths)) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  await open(page);
  await settle(page);
  const rendered = await measure(page);
  const computed = await style(page);
  await page.locator('#' + meta.root).screenshot({ path: join(workspace, `verify/render-${bp}.png`) });
  await page.close();

  const nodes = compare(targets, rendered, bp);
  const canvasPage = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: 1 });
  const pixels = await diff(canvasPage, meta.images[bp], `verify/render-${bp}.png`, nodes);
  await canvasPage.locator('canvas').screenshot({ path: join(workspace, `verify/diff-${bp}.png`) });
  await canvasPage.close();
  const matched = Object.values(nodes).filter((n) => n.ok).length;
  const looks = compareLooks(targets, computed, bp);
  breakpoints[bp] = { width, score: { nodes: targets.length, withinTolerance: matched, ratio: Math.round((matched / targets.length) * 1000) / 1000 }, pixels, nodes, looks: { score: lookScore(looks), nodes: looks } };
  if (meta.hoverImages?.[bp] && existsSync(join(workspace, meta.hoverImages[bp]))) {
    breakpoints[bp].hover = { pixels: await shootHover(bp, width) };
  }
  for (const [item, images] of Object.entries(meta.itemHoverImages ?? {})) {
    if (images[bp] && existsSync(join(workspace, images[bp]))) {
      breakpoints[bp].items ??= {};
      breakpoints[bp].items[item] = { pixels: await shootItemHover(bp, width, item) };
    }
  }
  for (const [key, images] of Object.entries(meta.tabImages ?? {})) {
    if (images[bp] && existsSync(join(workspace, images[bp]))) {
      breakpoints[bp].tabs ??= {};
      breakpoints[bp].tabs[key] = { pixels: await shootTab(bp, width, key) };
    }
  }
  if (meta.menuImages?.[bp] && existsSync(join(workspace, meta.menuImages[bp]))) {
    breakpoints[bp].menu = await shootMenu(bp, width);
  }
  breakpoints[bp].focus = await shootFocus(width);
}
const range = [];
for (const [bp, widths] of Object.entries(rangeWidths(meta.widths))) {
  const design = await layoutAt(meta.widths[bp]);
  for (const width of widths) {
    range.push({ breakpoint: bp, width, problems: rangeProblems(byId, design, await layoutAt(width), width, bp) });
  }
}
const presets = {};
for (const [preset, spec] of Object.entries(meta.presets ?? {})) {
  presets[preset] = await shootPreset(preset, spec);
}
if (offlineRecord.unanswered.length > 0) {
  await halt(unansweredMessage());
}
await browser.close();

const total = Object.values(breakpoints).reduce((sum, b) => sum + b.score.nodes, 0);
const matched = Object.values(breakpoints).reduce((sum, b) => sum + b.score.withinTolerance, 0);
const pixels = Math.round((Object.values(breakpoints).reduce((sum, b) => sum + b.pixels.differing, 0) / Object.keys(breakpoints).length) * 100) / 100;
const hovered = Object.values(breakpoints).filter((b) => b.hover);
const hoverPixels = hovered.length === 0 ? null : Math.round((hovered.reduce((sum, b) => sum + b.hover.pixels.differing, 0) / hovered.length) * 100) / 100;
const looked = { checks: Object.values(breakpoints).reduce((sum, b) => sum + b.looks.score.checks, 0), within: Object.values(breakpoints).reduce((sum, b) => sum + b.looks.score.within, 0) };
const focused = { checks: Object.values(breakpoints).reduce((sum, b) => sum + b.focus.score.checks, 0), within: Object.values(breakpoints).reduce((sum, b) => sum + b.focus.score.within, 0) };
const contrasted = { rings: Object.values(breakpoints).reduce((sum, b) => sum + b.focus.contrast.rings, 0), within: Object.values(breakpoints).reduce((sum, b) => sum + b.focus.contrast.within, 0) };
writeFileSync(join(workspace, 'verify/fidelity.json'), JSON.stringify({
  schema: 'figma-fidelity@1',
  handle: structure.handle,
  engine: engineName,
  tolerancePx: TOLERANCE,
  score: { nodes: total, withinTolerance: matched, ratio: Math.round((matched / total) * 1000) / 1000 },
  pixels: { differing: pixels, hover: hoverPixels },
  looks: looked,
  focus: focused,
  contrast: contrasted,
  breakpoints,
  range,
  presets,
}, null, 2) + '\n');
if (offline) {
  const count = (why) => offlineRecord.unanswered.filter((request) => request.why === why).length;
  console.error(`${structure.handle}: offline, ${offlineRecord.answered} requests answered from the font copy, ${count('missing')} missing from it, ${count('outside')} outside it`);
}

const pad = (s, n) => String(s).padEnd(n);
const box = (b) => (b === null ? '—' : `${Math.round(b.x)},${Math.round(b.y)} ${Math.round(b.w)}×${Math.round(b.h)}`);
console.log(`${structure.handle}: ${matched}/${total} node boxes within ${TOLERANCE} px over ${Object.keys(breakpoints).join(', ')}; ${pixels} % of pixels differ on average` + (hoverPixels === null ? '' : `, ${hoverPixels} % on hover`) + `; looks: ${looked.within}/${looked.checks} checks hold; focus: ${focused.within}/${focused.checks} checks hold; contrast: ${contrasted.within}/${contrasted.rings} rings hold`);
const failing = range.filter((r) => r.problems.length > 0);
console.log(`range: ${range.length - failing.length}/${range.length} widths between the versions lay out as their design width (` + range.map((r) => `${r.width}${r.problems.length > 0 ? ' ✗' : ''}`).join(', ') + ')');
for (const r of failing) {
  for (const p of r.problems) {
    console.log(`  ${r.width} px (${r.breakpoint}): ` + (p.kind === 'overflow' ? `the page scrolls sideways by ${p.by} px` : p.kind === 'escape' ? `${p.node} leaves ${p.parent} by ${p.by} px` : p.kind === 'detach' ? `${p.node} no longer fills ${p.parent}: its sides are ${p.by} px off` : `${p.node} runs into ${p.with} by ${p.by} px`) + ' ✗');
  }
}
for (const [preset, result] of Object.entries(presets)) {
  console.log(`preset ${preset}: ${result.differing} % of pixels differ on average (` + Object.entries(result.breakpoints).map(([bp, p]) => `${bp} ${p.differing} %`).join(', ') + ')');
}
for (const [bp, result] of Object.entries(breakpoints)) {
  console.log(`\n${bp} at ${result.width} px: ${result.score.withinTolerance}/${result.score.nodes} nodes, ${result.pixels.differing} % pixels`);
  console.log(pad('  node', 20) + pad('figma', 22) + pad('render', 22) + 'off');
  for (const target of targets) {
    const n = result.nodes[target.key];
    const moved = n.moved && (n.moved.x !== 0 || n.moved.y !== 0) ? `, moved ${n.moved.x},${n.moved.y} with what places it` : '';
    const state = n.figma === null ? (n.ok ? 'hidden, as in Figma' : 'shown, but Figma has no layer ✗') : n.off === null ? 'missing ✗' : `${n.off} px${n.ok ? '' : ' ✗'}${moved}`;
    console.log(pad('  ' + target.key, 20) + pad(box(n.figma), 22) + pad(box(n.render), 22) + state);
    if (!n.ok && target.item === 0) {
      for (const d of styles.nodes[target.id]?.decisions ?? []) {
        if (d.breakpoint === bp && d.delta) console.log(`${' '.repeat(22)}${d.group} = ${d.value} (${d.rule}; figma ${JSON.stringify(d.figma)}, delta ${d.delta})`);
      }
    }
  }
  console.log(`  ${join(workspace, `verify/diff-${bp}.png`)}`);
  console.log(`  looks: ${result.looks.score.within}/${result.looks.score.checks} checks hold`);
  for (const [key, look] of Object.entries(result.looks.nodes).filter(([, l]) => !l.ok)) {
    for (const check of look.checks.filter((c) => c.skipped === undefined && !c.ok)) {
      console.log(`    ${key.padEnd(18)}${check.prop} ${check.figma} → ${check.render}${check.deltaE === undefined ? '' : ` (ΔE ${check.deltaE})`} ✗`);
    }
  }
  console.log(`  focus: ${result.focus.score.within}/${result.focus.score.checks} checks hold on ${result.focus.reached} elements`);
  for (const ring of result.focus.rings.filter((r) => !r.ok)) {
    for (const check of ring.checks.filter((c) => c.skipped === undefined && !c.ok)) {
      console.log(`    ${ring.key.padEnd(18)}${check.prop} ${check.brand} → ${check.render}${check.deltaE === undefined ? '' : ` (ΔE ${check.deltaE})`} ✗`);
    }
  }
  console.log(`  contrast: ${result.focus.contrast.within}/${result.focus.contrast.rings} rings hold ${RING_CONTRAST.ratio}:1 on ${RING_CONTRAST.share * 100} % of each side`);
  for (const ring of result.focus.rings.filter((r) => r.contrast.ok === false)) {
    const sides = Object.entries(ring.contrast.sides).filter(([, share]) => share !== null).map(([side, share]) => `${side} ${share}`).join(', ');
    console.log(`    ${ring.key.padEnd(18)}${sides}` + (ring.contrast.over === null ? '' : ` on ${ring.contrast.over.node ?? 'the page'}${ring.contrast.over.media ? ' (media)' : ''}`) + ' ✗');
  }
  for (const [item, shot] of Object.entries(result.items ?? {})) {
    console.log(`  ${item} on its own hover: ${shot.pixels.differing} % pixels, ${join(workspace, `verify/diff-${bp}-item-${item}.png`)}`);
  }
  for (const [key, tab] of Object.entries(result.tabs ?? {})) {
    console.log(`  tab ${key}: ${tab.pixels.differing} % pixels, ${join(workspace, `verify/diff-${bp}-tab${key}.png`)}`);
  }
  if (result.menu) {
    console.log(`  menu open: ${result.menu.score.withinTolerance}/${result.menu.score.nodes} nodes, ${result.menu.pixels.differing} % pixels, ${join(workspace, `verify/diff-${bp}-menu.png`)}`);
    for (const [key, node] of Object.entries(result.menu.nodes).filter(([, n]) => !n.ok)) {
      console.log(`    ${key.padEnd(18)}${node.figma ? `${node.figma.x},${node.figma.y} ${node.figma.w}×${node.figma.h}` : '—'}  →  ${node.render ? `${node.render.x},${node.render.y} ${node.render.w}×${node.render.h}` : 'hidden'} ✗`);
    }
  }
  if (result.hover) {
    console.log(`  on hover: ${result.hover.pixels.differing} % pixels, ${join(workspace, `verify/diff-${bp}-hover.png`)}`);
  }
}
