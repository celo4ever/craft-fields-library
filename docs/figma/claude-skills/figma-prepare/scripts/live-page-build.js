// Draws live-page-extract.mjs's layout trees into a version frame, on the file's variables and text styles
// (references/live-page.md). live-page-pack.py prepends `const SPEC = {page, wrapper, mode, font, sections}`; run the
// result with use_figma. Returns the sections' built and live heights, the image layers to fill with upload_assets
// (`uploads`, each with its file id), the components made from repeated items, and warnings.
figma.skipInvisibleInstanceChildren = false;
const page = await figma.getNodeByIdAsync(SPEC.page); await figma.setCurrentPageAsync(page);
const wrapper = await figma.getNodeByIdAsync(SPEC.wrapper);
const cols = await figma.variables.getLocalVariableCollectionsAsync();
const col = n => cols.find(c => c.name === n);
const vs = async c => Promise.all(c.variableIds.map(id => figma.variables.getVariableByIdAsync(id)));
const H2 = v => '#' + [v.r, v.g, v.b].map(x => Math.round(x * 255).toString(16).padStart(2, '0')).join('');
const cC = col('Color'), sC = col('Spacing'), rC = col('Radius'), fC = col('Font Size');
const MID = fC.modes.find(m => m.name === SPEC.mode).modeId;
const CV = {}, SV = {}, RV = {}, FV = {}, FVid = {};
for (const v of await vs(cC)) { const x = v.valuesByMode[cC.defaultModeId]; if (x && 'r' in x && (x.a === undefined || x.a === 1)) { const h = H2(x); if (!CV[h] || /^(primary|neutral)\//.test(v.name)) CV[h] = v; } }
for (const v of await vs(sC)) { const x = v.valuesByMode[sC.defaultModeId]; if (typeof x === 'number' && v.scopes.includes('GAP') && !(x in SV)) SV[x] = v; }
for (const v of await vs(rC)) { const x = v.valuesByMode[rC.defaultModeId]; if (typeof x === 'number' && !(x in RV)) RV[x] = v; }
for (const v of await vs(fC)) { FVid[v.id] = v; const x = v.valuesByMode[MID]; if (typeof x === 'number' && !(x in FV)) FV[Math.round(x * 100) / 100] = v; }
const TS = {}, MT = {};
for (const s of await figma.getLocalTextStylesAsync()) { if (/^Marks\//.test(s.name)) { MT[s.name.slice(6).toLowerCase().replace(/\s+/g, '-')] = s; continue; } TS[s.name === 'body-sm/relaxed' ? 'relaxed' : s.name.toLowerCase().replace(/\//g, '-')] = s; }
const MP = {}; for (const s of await figma.getLocalPaintStylesAsync()) if (/^Marks\//.test(s.name)) MP[s.name.slice(6).toLowerCase().replace(/\s+/g, '-')] = s;
const NAMES_BY_WEIGHT = { 100: ['Thin'], 200: ['ExtraLight', 'Extra Light'], 300: ['Light'], 400: ['Regular'], 500: ['Medium'], 600: ['SemiBold', 'Semi Bold', 'Semibold'], 700: ['Bold'], 800: ['ExtraBold', 'Extra Bold'], 900: ['Black'] };
const WEIGHT_OF = Object.fromEntries(Object.entries(NAMES_BY_WEIGHT).flatMap(([w, ns]) => ns.map(n => [n, Number(w)])));
const available = await figma.listAvailableFontsAsync();
// A family's style for a CSS weight, by the names Figma lists for that family (Inter's «Semi Bold», others' «SemiBold»).
const fontFor = (family, wt) => { const have = available.filter(f => f.fontName.family === family).map(f => f.fontName.style); const fam = have.length ? family : SPEC.font; const styles = have.length ? have : available.filter(f => f.fontName.family === fam).map(f => f.fontName.style); return { family: fam, style: (NAMES_BY_WEIGHT[wt] || ['Regular']).find(n => styles.includes(n)) || 'Regular' }; };
const used = new Map(); const collect = n => { if (n.t === 't') { for (const w of [n.wt, ...(n.runs || []).map(r => r.wt)]) { const f = fontFor(n.ff || SPEC.font, w); used.set(f.family + '|' + f.style, f); } } (n.k || []).forEach(collect); };
SPEC.sections.forEach(s => collect(s.tree));
for (const f of used.values()) await figma.loadFontAsync(f);
const near = (a, b, t = 0.6) => Math.abs(a - b) <= t;
const rgb = h => ({ r: parseInt(h.slice(1, 3), 16) / 255, g: parseInt(h.slice(3, 5), 16) / 255, b: parseInt(h.slice(5, 7), 16) / 255 });
const solid = c => { if (!c) return null; let p = { type: 'SOLID', color: rgb(c.hex), opacity: c.a }; const v = CV[c.hex]; if (v) p = figma.variables.setBoundVariableForPaint(p, 'color', v); return p; };
const num = (n, f, x, map) => { const v = map[x]; if (v && x !== 0) n.setBoundVariable(f, v); else n[f] = x; };
const rgba = s => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).filter(Boolean).map(Number); return { r: p[0] / 255, g: p[1] / 255, b: p[2] / 255, a: p.length > 3 ? p[3] : 1 }; };
const shadows = s => s.split(/,(?![^(]*\))/).map(p => { const m = p.trim().match(/^(rgba?\([^)]*\))\s+(-?[\d.]+)px\s+(-?[\d.]+)px\s+(-?[\d.]+)px(?:\s+(-?[\d.]+)px)?(\s+inset)?/); if (!m) return null; const c = rgba(m[1]); if (!c || c.a === 0) return null; return { type: m[6] ? 'INNER_SHADOW' : 'DROP_SHADOW', color: c, offset: { x: +m[2], y: +m[3] }, radius: +m[4], spread: +(m[5] || 0), visible: true, blendMode: 'NORMAL' }; }).filter(Boolean);
const radii = (n, r) => { if (!r) return; const q = r.map(x => x > 999 ? 9999 : x); if (q.every(x => x === q[0])) { num(n, 'topLeftRadius', q[0], RV); num(n, 'topRightRadius', q[0], RV); num(n, 'bottomRightRadius', q[0], RV); num(n, 'bottomLeftRadius', q[0], RV); } else { n.topLeftRadius = q[0]; n.topRightRadius = q[1]; n.bottomRightRadius = q[2]; n.bottomLeftRadius = q[3]; } };
const NAMES = { a: 'Link', button: 'Button', ul: 'List', ol: 'List', li: 'Item', nav: 'Nav', footer: 'Footer', section: 'Section', header: 'Header', figure: 'Figure', form: 'Form', details: 'Item', summary: 'Question' };
const up = [], warn = [], comps = [];
let SECTION = '', CM = {};
const sig = n => n.t === 't' ? 't' + [n.sp, n.c && n.c.hex, n.wt, n.fs, n.al, n.lh].join('|') : n.t === 'v' ? 'v' + n.svg.length : n.t === 'i' ? 'I' : 'f' + [n.lay, n.sp, n.pad, n.gap, n.bg && n.bg.hex, JSON.stringify(n.bd), n.rad].join('|') + '(' + (n.k || []).map(sig).join(',') + ')';
const hasImg = n => n.t === 'i' || !!n.bgcap || (n.k || []).some(hasImg);
const leaves = n => n.t === 't' ? [n] : (n.k || []).flatMap(leaves);
async function text(n) {
  const t = figma.createText();
  const fam = n.ff || SPEC.font;
  t.fontName = fontFor(fam, n.wt);
  t.characters = n.s;
  const st = n.st && TS[n.st];
  let styled = false;
  if (st) { const fs = st.boundVariables && st.boundVariables.fontSize ? FVid[st.boundVariables.fontSize.id].valuesByMode[MID] : st.fontSize; const lh = st.lineHeight.unit === 'PERCENT' ? st.lineHeight.value * fs / 100 : st.lineHeight.unit === 'PIXELS' ? st.lineHeight.value : null; const ls = st.letterSpacing.unit === 'PERCENT' ? st.letterSpacing.value * fs / 100 : st.letterSpacing.value; const wt = WEIGHT_OF[st.fontName.style] || 400;
    if (near(fs, n.fs, 0.3) && wt === n.wt && (n.lh === null || lh === null || near(lh, n.lh)) && near(ls, n.ls, 0.06)) { await t.setTextStyleIdAsync(st.id); styled = true; } }
  if (!styled) { const fv = FV[n.fs]; if (fv) t.setBoundVariable('fontSize', fv); else t.fontSize = n.fs; if (n.lh) t.lineHeight = { unit: 'PIXELS', value: n.lh }; t.letterSpacing = { unit: 'PIXELS', value: n.ls }; }
  if (n.tt === 'uppercase') t.textCase = 'UPPER';
  if (n.u) t.textDecoration = 'UNDERLINE';
  t.textAlignHorizontal = { center: 'CENTER', right: 'RIGHT', end: 'RIGHT' }[n.al] || 'LEFT';
  const p = solid(n.c); t.fills = p ? [p] : [];
  for (const r of n.runs || []) {
    const mk = (r.cls || '').match(/fl-mark-([a-z0-9-]+)/);
    if (mk && MP[mk[1]]) await t.setRangeFillStyleIdAsync(r.i, r.j, MP[mk[1]].id);
    else if (mk && MT[mk[1]]) await t.setRangeTextStyleIdAsync(r.i, r.j, MT[mk[1]].id);
    else if (r.c && (!n.c || r.c.hex !== n.c.hex || r.c.a !== n.c.a)) t.setRangeFills(r.i, r.j, [solid(r.c)]);
    if (r.wt !== n.wt && !(mk && MT[mk[1]])) t.setRangeFontName(r.i, r.j, fontFor(fam, r.wt));
    if (r.fs && r.fs !== n.fs) { t.setRangeFontSize(r.i, r.j, r.fs); if (r.fs > n.fs) t.lineHeight = { unit: 'PIXELS', value: n.h }; }
  }
  const lines = n.lh ? Math.round(n.h / n.lh) : 1;
  const single = n.lh ? (n.h < n.lh * 1.5 || n.s.split('\n').length === lines) : n.h < n.fs * 1.8;
  if (single) t.textAutoResize = 'WIDTH_AND_HEIGHT'; else { t.resize(n.w, Math.max(n.h, 1)); t.textAutoResize = 'HEIGHT'; }
  return t;
}
async function build(n) {
  if (n.t === 't') return text(n);
  if (n.t === 'v') { let v; try { v = figma.createNodeFromSvg(n.svg); v.resize(Math.max(n.w, 0.01), Math.max(n.h, 0.01)); } catch (e) { v = figma.createFrame(); v.resize(Math.max(n.w, 0.01), Math.max(n.h, 0.01)); v.fills = []; warn.push('svg: ' + e.message); } v.name = 'Icon'; if (n.op) v.opacity = n.op; return v; }
  if (n.t === 'i') { const r = figma.createRectangle(); r.name = n.img.startsWith('scene') ? 'Animation' : 'Image'; r.resize(n.w, n.h); r.fills = [{ type: 'SOLID', color: { r: 0.92, g: 0.92, b: 0.94 } }]; radii(r, n.rad); up.push({ id: r.id, file: n.img, fit: n.fit }); return r; }
  const f = figma.createAutoLayout(n.lay === 'H' ? 'HORIZONTAL' : 'VERTICAL');
  f.name = NAMES[n.tag] || (n.tag && /^h\d$/.test(n.tag) ? 'Heading' : 'Frame');
  f.resize(Math.max(n.w, 0.01), Math.max(n.h, 0.01));
  f.layoutSizingHorizontal = 'FIXED'; f.layoutSizingVertical = 'FIXED';
  f.clipsContent = !!n.clip; f.strokesIncludedInLayout = false;
  if (MID !== fC.defaultModeId) f.setExplicitVariableModeForCollection(fC, MID);
  if (n.bgcap) { f.fills = [{ type: 'SOLID', color: { r: 0.9, g: 0.9, b: 0.95 } }]; up.push({ id: f.id, file: n.bgcap, fit: 'FILL' }); } else { const p = solid(n.bg); f.fills = p ? [p] : []; }
  if (n.bd) { const p = solid(n.bd.c); f.strokes = [p]; f.strokeAlign = 'INSIDE'; const w = n.bd.w; if (w.every(x => x === w[0])) f.strokeWeight = w[0]; else { f.strokeTopWeight = w[0]; f.strokeRightWeight = w[1]; f.strokeBottomWeight = w[2]; f.strokeLeftWeight = w[3]; } }
  radii(f, n.rad);
  if (n.sh) { const e = shadows(n.sh); if (e.length) f.effects = e; }
  if (n.op) f.opacity = n.op;
  num(f, 'paddingTop', n.pad[0], SV); num(f, 'paddingRight', n.pad[1], SV); num(f, 'paddingBottom', n.pad[2], SV); num(f, 'paddingLeft', n.pad[3], SV);
  num(f, 'itemSpacing', n.gap, SV);
  if (n.wrap && n.lay === 'H') { f.layoutWrap = 'WRAP'; num(f, 'counterAxisSpacing', n.cgap || 0, SV); }
  f.primaryAxisAlignItems = n.jc;
  f.counterAxisAlignItems = n.ai === 'BASELINE' && n.lay !== 'H' ? 'MIN' : n.ai;
  const inner = n.w - n.pad[1] - n.pad[3];
  let flow = 0;
  const kids = n.k || [];
  for (let i = 0; i < kids.length; i++) {
    const k = kids[i];
    if (k.sp && !k.abs) { const s = figma.createFrame(); s.name = 'Spacer'; s.fills = []; f.appendChild(s); if (n.lay === 'V') { s.resize(1, k.sp); s.layoutSizingHorizontal = 'FILL'; } else { s.resize(k.sp, 1); } }
    const s = sig(k);
    let c;
    if (CM[s]) { c = CM[s].createInstance(); const tl = c.findAll(x => x.type === 'TEXT'); const sl = leaves(k); tl.forEach((t, j) => { if (sl[j] && t.characters !== sl[j].s) t.characters = sl[j].s; }); }
    else c = await build(k);
    f.appendChild(c);
    if (k.abs) { c.layoutPositioning = 'ABSOLUTE'; c.x = k.x; c.y = k.y; continue; }
    flow++;
    if (n.lay === 'V' && Math.abs(k.w - inner) < 1 && !(k.t === 't' && c.textAutoResize === 'WIDTH_AND_HEIGHT')) c.layoutSizingHorizontal = 'FILL';
    const nx = kids[i + 1];
    if (!CM[s] && c.type === 'FRAME' && nx && !nx.abs && sig(nx) === s && !hasImg(k) && !c.findOne(x => x.type === 'COMPONENT' || x.type === 'INSTANCE')) { CM[s] = figma.createComponentFromNode(c); CM[s].name = `${SECTION} / Item`; comps.push(CM[s].id); }
  }
  if (flow && n.lay === 'H' && n.jc === 'MIN' && !n.wrap) { const sum = n.pad[1] + n.pad[3] + kids.filter(k => !k.abs).reduce((a, k) => a + k.w + (k.sp || 0), 0) + n.gap * (flow - 1); if (Math.abs(sum - n.w) < 1.5) f.layoutSizingHorizontal = 'HUG'; }
  if (flow) { f.layoutSizingVertical = 'HUG'; if (f.height < n.h - 0.5) { f.layoutSizingVertical = 'FIXED'; f.resize(f.width, n.h); } else if (f.height > n.h + 2) warn.push(`${f.name} ${f.id} hugs ${Math.round(f.height)} > ${n.h}`); }
  return f;
}
const out = [];
for (const s of SPEC.sections) {
  SECTION = s.name; CM = {};
  const node = await build(s.tree);
  node.name = s.name;
  wrapper.appendChild(node);
  node.layoutSizingHorizontal = 'FILL';
  for (const x of [node, ...node.findAllWithCriteria({ types: ['FRAME', 'COMPONENT', 'INSTANCE'] })]) if (x.explicitVariableModes && x.explicitVariableModes[fC.id]) x.clearExplicitVariableModeForCollection(fC);
  out.push({ name: s.name, id: node.id, built: Math.round(node.height * 10) / 10, live: s.tree.h });
}
return { sections: out, uploads: up, components: comps, warn };
