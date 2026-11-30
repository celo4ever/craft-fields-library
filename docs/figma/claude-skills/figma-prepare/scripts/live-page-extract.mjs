// A live page's blocks as layout trees at one width, for live-page-build.js (references/live-page.md).
// Usage, from a directory where Playwright is installed (a project's browser tests):
//   node live-page-extract.mjs <url> <width> <out dir>
// Writes <out dir>/tree-<width>.json, an image per scene (asset-<width>-scene<n>.png) and per gradient
// background (asset-<width>-bg<n>.png), and live-<width>.png, the whole page, for live-page-compare.mjs.
import { createRequire } from 'node:module';
import { writeFileSync } from 'node:fs';
const require = createRequire(`${process.cwd()}/`);
const { chromium } = (() => { try { return require('playwright'); } catch { return require('@playwright/test'); } })();
const [url, widthArg, out] = process.argv.slice(2);
const W = Number(widthArg);
const browser = await chromium.launch();
// Reduced motion shows each scene's still frame, the one a design draws.
const page = await browser.newPage({ viewport: { width: W, height: 900 }, ignoreHTTPSErrors: true, reducedMotion: 'reduce' });
await page.goto(url, { waitUntil: 'networkidle' });
await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 500) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 80)); } window.scrollTo(0, 0); });
await page.waitForTimeout(800);

const data = await page.evaluate(() => {
  const hex = (c) => { const m = c.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).filter(Boolean).map(Number); const a = p.length > 3 ? p[3] : 1; if (a === 0) return null; return { hex: '#' + p.slice(0, 3).map(v => Math.round(v).toString(16).padStart(2, '0')).join(''), a: Math.round(a * 1000) / 1000 }; };
  const px = (v) => { const n = parseFloat(v); return Number.isFinite(n) ? Math.round(n * 100) / 100 : 0; };
  const R = (v) => Math.round(v * 100) / 100;
  const INLINE = new Set(['SPAN', 'STRONG', 'EM', 'B', 'I', 'A', 'BR', 'MARK', 'SMALL', 'SUP', 'SUB', 'CODE', 'ABBR']);
  const assets = [];
  let capN = 0;
  const visible = (el) => { const cs = getComputedStyle(el); if (cs.display === 'none' || cs.visibility === 'hidden' || Number(cs.opacity) === 0) return false; const r = el.getBoundingClientRect(); if (r.width < 0.5 || r.height < 0.5) return false; if (cs.position === 'absolute' && cs.clip === 'rect(0px, 0px, 0px, 0px)') return false; if (cs.clipPath === 'inset(50%)') return false; return true; };
  const box = (el, pr) => { const r = el.getBoundingClientRect(); return { x: R(r.left - pr.left), y: R(r.top - pr.top), w: R(r.width), h: R(r.height) }; };
  const visuals = (el, cs) => {
    const v = {};
    const bg = hex(cs.backgroundColor); if (bg) v.bg = bg;
    const gradient = (s) => s && s !== 'none';
    if (gradient(cs.backgroundImage) || gradient(getComputedStyle(el, '::before').backgroundImage) || gradient(getComputedStyle(el, '::after').backgroundImage)) { const id = 'bg' + (++capN); el.setAttribute('data-bgcap', id); v.bgcap = id; assets.push({ kind: 'bgcap', id }); }
    const bw = ['Top', 'Right', 'Bottom', 'Left'].map(s => px(cs['border' + s + 'Width']));
    if (bw.some(w => w > 0)) { const bc = hex(cs.borderTopColor) || hex(cs.borderLeftColor) || hex(cs.borderBottomColor); if (bc) v.bd = { w: bw, c: bc }; }
    const rad = ['TopLeft', 'TopRight', 'BottomRight', 'BottomLeft'].map(s => px(cs['border' + s + 'Radius']));
    if (rad.some(r => r > 0)) v.rad = rad;
    if (cs.boxShadow && cs.boxShadow !== 'none') v.sh = cs.boxShadow;
    if (Number(cs.opacity) < 1) v.op = Number(cs.opacity);
    if (cs.overflow !== 'visible' || cs.overflowX !== 'visible') v.clip = true;
    return v;
  };
  const textOf = (el) => {
    const runs = []; let s = '';
    const walk = (n) => {
      for (const c of n.childNodes) {
        if (c.nodeType === 3) { const t = c.textContent.replace(/\s+/g, ' '); if (!t) continue; const cs = getComputedStyle(c.parentElement); const col = hex(cs.color); runs.push({ i: s.length, j: s.length + t.length, c: col, wt: Number(cs.fontWeight), fs: px(cs.fontSize), it: cs.fontStyle === 'italic', u: cs.textDecorationLine.includes('underline'), cls: c.parentElement === el ? null : (c.parentElement.className || '').toString() }); s += t; }
        else if (c.nodeType === 1 && c.tagName === 'BR') { runs.push({ br: true, i: s.length }); s += '\n'; }
        else if (c.nodeType === 1 && visible(c)) walk(c);
      }
    };
    walk(el);
    // collapse spaces around line breaks and at the ends, shifting the runs
    let out = '', map = [];
    for (let k = 0; k < s.length; k++) { const ch = s[k]; const prev = out[out.length - 1]; if (ch === ' ' && (out.length === 0 || prev === '\n' || prev === ' ')) { map.push(out.length); continue; } if (ch === '\n' && prev === ' ') { out = out.slice(0, -1); } map.push(out.length); out += ch; }
    map.push(out.length);
    while (out.endsWith(' ')) out = out.slice(0, -1);
    const rr = runs.filter(r => !r.br).map(r => ({ ...r, i: map[r.i], j: Math.min(map[r.j], out.length) })).filter(r => r.j > r.i);
    return { s: out, runs: rr };
  };
  const isTextLeaf = (el) => { let direct = false; for (const c of el.childNodes) { if (c.nodeType === 3 && c.textContent.trim()) direct = true; if (c.nodeType === 1 && visible(c) && !INLINE.has(c.tagName)) return false; if (c.nodeType === 1 && c.tagName !== 'BR' && visible(c) && (getComputedStyle(c).display.includes('flex') || getComputedStyle(c).display.includes('grid') || c.querySelector('svg,img'))) return false; } return direct || (el.childNodes.length > 0 && [...el.children].every(c => INLINE.has(c.tagName)) && el.textContent.trim() && !el.querySelector('svg,img')); };
  const textProps = (el, cs) => {
    const style = [...el.classList].map(c => c.match(/^fl-text-([a-z0-9-]+)$/)).find(Boolean) || [...(el.closest('[class*="fl-text-"]')?.classList || [])].map(c => c.match(/^fl-text-([a-z0-9-]+)$/)).find(Boolean);
    const lh = cs.lineHeight === 'normal' ? null : px(cs.lineHeight);
    return { fs: px(cs.fontSize), wt: Number(cs.fontWeight), lh, ls: cs.letterSpacing === 'normal' ? 0 : px(cs.letterSpacing), c: hex(cs.color), al: cs.textAlign, tt: cs.textTransform, ff: cs.fontFamily.split(',')[0].replace(/["']/g, '').trim(), st: style ? style[1] : null, it: cs.fontStyle === 'italic', u: cs.textDecorationLine.includes('underline') };
  };
  const node = (el, pr, depth) => {
    if (!visible(el)) return null;
    const cs = getComputedStyle(el);
    const b = box(el, pr);
    const r = el.getBoundingClientRect();
    const name = (el.getAttribute('data-fl-node') || el.getAttribute('aria-label') || el.tagName.toLowerCase());
    const base = { n: name, tag: el.tagName.toLowerCase(), ...b };
    if (cs.position === 'absolute' || cs.position === 'fixed') base.abs = true;
    if (el.tagName === 'IMG') { const id = 'img' + (++capN); assets.push({ kind: 'img', id, src: el.currentSrc || el.src }); return { ...base, t: 'i', img: id, fit: cs.objectFit === 'contain' ? 'FIT' : 'FILL', ...visuals(el, cs) }; }
    if (el.tagName.toLowerCase() === 'svg') { const c = hex(cs.color); let svg = el.outerHTML.replace(/currentColor/g, c ? c.hex : '#000000'); svg = svg.replace(/<svg([^>]*?)\swidth="[^"]*"/, '<svg$1').replace(/<svg([^>]*?)\sheight="[^"]*"/, '<svg$1').replace('<svg', `<svg width="${b.w}" height="${b.h}"`); if (!/xmlns=/.test(svg)) svg = svg.replace('<svg', '<svg xmlns="http://www.w3.org/2000/svg"'); return { ...base, t: 'v', svg, op: c && c.a < 1 ? c.a : undefined }; }
    if (el.hasAttribute('data-fl-animation') || el.shadowRoot) { const id = 'scene' + (++capN); el.setAttribute('data-cap', id); assets.push({ kind: 'cap', id }); return { ...base, t: 'i', img: id, fit: 'FILL', ...visuals(el, cs) }; }
    if (isTextLeaf(el)) {
      const t = { ...base, t: 't', ...textOf(el), ...textProps(el, cs) };
      const v = visuals(el, cs);
      const pad = ['Top', 'Right', 'Bottom', 'Left'].map(s => px(cs['padding' + s]));
      if (Object.keys(v).length || pad.some(p => p > 0)) {
        const inner = el.getBoundingClientRect();
        const tb = { x: R(pad[3] + px(cs.borderLeftWidth)), y: R(pad[0] + px(cs.borderTopWidth)), w: R(inner.width - pad[1] - pad[3] - px(cs.borderLeftWidth) - px(cs.borderRightWidth)), h: R(inner.height - pad[0] - pad[2] - px(cs.borderTopWidth) - px(cs.borderBottomWidth)) };
        return { ...base, t: 'f', lay: 'H', jc: cs.textAlign === 'center' || cs.justifyContent === 'center' ? 'CENTER' : 'MIN', ai: 'CENTER', gap: 0, pad, ...v, k: [{ ...t, ...tb, abs: false }] };
      }
      return t;
    }
    const kids = [];
    for (const c of el.childNodes) {
      if (c.nodeType === 3) { const t = c.textContent.replace(/\s+/g, ' ').trim(); if (!t) continue; const rg = document.createRange(); rg.selectNodeContents(c); const tr = rg.getBoundingClientRect(); kids.push({ n: 'text', tag: 'span', t: 't', x: R(tr.left - r.left), y: R(tr.top - r.top), w: R(tr.width), h: R(tr.height), s: t, runs: [], ...textProps(el, cs) }); continue; }
      if (c.nodeType !== 1 || ['TEMPLATE', 'SCRIPT', 'STYLE', 'NOSCRIPT'].includes(c.tagName)) continue; const k = node(c, r, depth + 1); if (k) kids.push(k);
    }
    const v = visuals(el, cs);
    // the order the page draws, which CSS order and reversed directions may change from the DOM's
    const horizontal = cs.display.includes('flex') && cs.flexDirection.startsWith('row') || (cs.display.includes('grid') && cs.gridTemplateColumns.split(' ').filter(Boolean).length > 1);
    const same = (a, b) => a.y < b.y + b.h - 1 && b.y < a.y + a.h - 1;
    kids.sort((a, b) => (a.abs ? 1 : 0) - (b.abs ? 1 : 0) || (horizontal ? (same(a, b) ? a.x - b.x : a.y - b.y) : a.y - b.y));
    const flow = kids.filter(k => !k.abs);
    // a wrapper that draws nothing and holds one child of its own size is that child
    if (!Object.keys(v).length && kids.length === 1 && !base.abs && Math.abs(kids[0].w - b.w) < 1 && Math.abs(kids[0].h - b.h) < 1) { return { ...kids[0], x: b.x, y: b.y, abs: kids[0].abs && base.abs }; }
    if (!kids.length && !Object.keys(v).length) return null;
    let lay = 'V', wrap = false, gap = 0, cgap = 0, jc = 'MIN', ai = 'MIN';
    const d = cs.display;
    const bl = px(cs.borderLeftWidth), bt = px(cs.borderTopWidth), brw = px(cs.borderRightWidth), bbw = px(cs.borderBottomWidth);
    const pad = [px(cs.paddingTop) + bt, px(cs.paddingRight) + brw, px(cs.paddingBottom) + bbw, px(cs.paddingLeft) + bl];
    const cw = b.w - pad[1] - pad[3];
    if (d.includes('flex')) {
      lay = cs.flexDirection.startsWith('row') ? 'H' : 'V';
      wrap = cs.flexWrap === 'wrap';
      const map = { 'flex-start': 'MIN', start: 'MIN', normal: 'MIN', left: 'MIN', center: 'CENTER', 'flex-end': 'MAX', end: 'MAX', right: 'MAX', 'space-between': 'SPACE_BETWEEN', 'space-around': 'SPACE_BETWEEN', 'space-evenly': 'SPACE_BETWEEN' };
      jc = map[cs.justifyContent] || 'MIN';
      ai = { center: 'CENTER', 'flex-end': 'MAX', end: 'MAX', baseline: 'BASELINE' }[cs.alignItems] || 'MIN';
    } else if (d.includes('grid')) {
      const cols = cs.gridTemplateColumns.split(' ').filter(Boolean).length;
      lay = cols > 1 ? 'H' : 'V'; wrap = cols > 1;
      ai = { center: 'CENTER', end: 'MAX' }[cs.alignItems] || 'MIN';
    } else {
      lay = 'V';
    }
    // auto margins centre a column's children whatever its align-items says
    if (lay === 'V' && ai === 'MIN' && flow.some(k => k.w < cw - 1) && flow.every(k => k.w >= cw - 1 || Math.abs((k.x - pad[3]) - (cw - k.w) / 2) < 1.5)) ai = 'CENTER';
    // measured spacing: the gaps between the children in the flow, and the first and last margins
    const main = lay === 'V' ? ['y', 'h'] : ['x', 'w'];
    const gaps = [];
    const sameRow = (a, b) => a.y < b.y + b.h - 1 && b.y < a.y + a.h - 1;
    for (let i = 1; i < flow.length; i++) { const a = flow[i - 1], c = flow[i]; if (wrap && lay === 'H' && !sameRow(a, c)) continue; gaps.push(R(c[main[0]] - (a[main[0]] + a[main[1]]))); }
    if (wrap && lay === 'H') { const second = flow.findIndex(k => !sameRow(flow[0], k)); if (second > 0) { const r0 = flow.slice(0, second); cgap = Math.max(0, R(flow[second].y - Math.max(...r0.map(k => k.y + k.h)))); } else wrap = false; }
    if (lay === 'H' && !wrap && jc === 'MIN' && flow.length === 2 && Math.abs(flow[1].x + flow[1].w - (b.w - pad[1])) < 1 && gaps[0] > px(cs.columnGap) + 1) jc = 'SPACE_BETWEEN';
    const uniform = gaps.length && gaps.every(g => Math.abs(g - gaps[0]) < 1);
    if (jc !== 'SPACE_BETWEEN') { if (uniform) gap = Math.max(0, gaps[0]); else if (gaps.length) { gap = 0; flow.forEach((k, i) => { if (i > 0) k.sp = Math.max(0, gaps[i - 1]); }); } }
    if (flow.length) {
      if (lay === 'V') { const first = flow[0].y - pad[0]; if (first > 0.5) pad[0] = R(pad[0] + first); const last = b.h - pad[2] - (flow[flow.length - 1].y + flow[flow.length - 1].h); if (last > 0.5 && !(jc === 'MAX' || jc === 'CENTER')) pad[2] = R(pad[2] + last); }
      else { const first = Math.min(...flow.map(k => k.x)) - pad[3]; if (first > 0.5 && jc === 'MIN') pad[3] = R(pad[3] + first); }
    }
    return { ...base, t: 'f', lay, wrap, gap, cgap, jc, ai, pad: pad.map(R), ...v, k: kids };
  };
  // The page's blocks: body's children, through display: contents wrappers, <main> and a lone wrapper div.
  const flat = (els) => els.flatMap(el => getComputedStyle(el).display === 'contents' || el.tagName === 'MAIN' || (el.tagName === 'DIV' && [...el.children].some(c => ['SECTION', 'HEADER', 'FOOTER', 'NAV'].includes(c.tagName))) ? flat([...el.children]) : [el]);
  const blocks = flat([...document.body.children]).filter(el => !['SCRIPT', 'STYLE', 'TEMPLATE', 'NOSCRIPT'].includes(el.tagName) && visible(el));
  const sections = blocks.map((b, i) => { const r = b.getBoundingClientRect(); return { i, y: Math.round(r.top + scrollY), h: Math.round(r.height), tree: node(b, { left: 0, top: r.top }, 0) }; });
  return { width: innerWidth, height: document.documentElement.scrollHeight, sections, assets };
});
writeFileSync(`${out}/tree-${W}.json`, JSON.stringify(data));
// scenes and backgrounds as images, and each block's live crop for the comparison
for (const a of data.assets) {
  if (a.kind === 'cap') await page.locator(`[data-cap="${a.id}"]`).screenshot({ path: `${out}/asset-${W}-${a.id}.png`, animations: 'disabled' });
  if (a.kind === 'bgcap') {
    await page.addStyleTag({ content: `[data-bgcap="${a.id}"] * { visibility: hidden !important; }` });
    await page.locator(`[data-bgcap="${a.id}"]`).screenshot({ path: `${out}/asset-${W}-${a.id}.png`, animations: 'disabled' });
    await page.evaluate((id) => { for (const s of document.querySelectorAll('style')) if (s.textContent.includes(`[data-bgcap="${id}"]`)) s.remove(); }, a.id);
  }
}
await page.screenshot({ path: `${out}/live-${W}.png`, fullPage: true, animations: 'disabled' });
await browser.close();
console.log(JSON.stringify({ width: data.width, height: data.height, sections: data.sections.map(s => ({ i: s.i, y: s.y, h: s.h, n: s.tree && s.tree.n, kids: s.tree && s.tree.k ? s.tree.k.length : 0 })), assets: data.assets.map(a => a.kind + ':' + a.id + (a.src ? ' ' + a.src.split('/').pop() : '')) }));
