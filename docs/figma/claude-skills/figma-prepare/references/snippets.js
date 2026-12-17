// Reusable blocks for use_figma scripts. Each call runs alone, so paste the blocks a script needs at its top.
// They come from the scripts that prepared Ilumnia (2026-10-20). Return every created or mutated node id.

// ── Prelude: hidden instance layers, one page, the spacing and Font Size collections ──────────────────────
figma.skipInvisibleInstanceChildren = false;
const page = figma.root.children.find(p => p.name === '<Context> / Base');      // the page this call works on — one of the six fixed pages (workspace-layout.md)
await figma.setCurrentPageAsync(page);
const cols = await figma.variables.getLocalVariableCollectionsAsync();
const spCol = cols.find(c => c.name === 'Spacing'), fsCol = cols.find(c => c.name === 'Font Size');
const modeId = name => fsCol.modes.find(m => m.name === name).modeId;
const vars = await figma.variables.getLocalVariablesAsync('FLOAT');
const createdVars = [];
// space/<px>, created on demand (scope GAP) instead of rounding to a neighbour
const V = name => {
  let v = vars.find(x => x.name === name);
  if (!v) { v = figma.variables.createVariable(name, spCol, 'FLOAT'); v.scopes = ['GAP']; v.setValueForMode(spCol.modes[0].modeId, Number(name.split('/')[1])); vars.push(v); createdVars.push(name); }
  return v;
};
// set a padding or gap and bind it; 0 needs no variable
const bind = (n, k, px) => { n[k] = px; if (px === 0) { if (n.boundVariables && n.boundVariables[k]) n.setBoundVariable(k, null); return; } n.setBoundVariable(k, V('space/' + px)); };
const pad = (n, t, r, b, l) => { bind(n, 'paddingTop', t); bind(n, 'paddingRight', r); bind(n, 'paddingBottom', b); bind(n, 'paddingLeft', l); };
// load every font a subtree uses before touching its texts
const loadAll = async n => { for (const t of n.findAll(x => x.type === 'TEXT')) for (const s of t.getStyledTextSegments(['fontName'])) await figma.loadFontAsync(s.fontName); };
// true for a layer inside a nested instance (its property references belong to that instance's component)
const inInstance = n => { let p = n.parent; while (p && p.type !== 'COMPONENT') { if (p.type === 'INSTANCE') return true; p = p.parent; } return false; };

// ── Clone a version and reconnect its properties (clone() drops componentPropertyReferences) ──────────────
const copyRefs = (s, d) => {
  if (s.componentPropertyReferences && Object.keys(s.componentPropertyReferences).length) d.componentPropertyReferences = s.componentPropertyReferences;
  if (s.type === 'INSTANCE') { if (s.isExposedInstance) d.isExposedInstance = true; return; }
  if ('children' in s) s.children.forEach((c, i) => copyRefs(c, d.children[i]));
};
// a new version of a variant: 'Breakpoint=Desktop' → 'Breakpoint=<name>', its Font Size mode, its design width
const versionOf = async (srcId, name, mode, width) => {
  const s = await figma.getNodeByIdAsync(srcId); await loadAll(s.parent);
  const t = s.clone(); s.parent.appendChild(t);
  t.name = s.name.replace(/Breakpoint=\w+/, 'Breakpoint=' + name);
  if (mode) t.setExplicitVariableModeForCollection(fsCol, modeId(mode));
  t.resize(width, t.height);
  // resize() fixes both axes: give the hug back to the axis that hugged.
  if (t.layoutMode === 'VERTICAL' && s.primaryAxisSizingMode === 'AUTO') t.primaryAxisSizingMode = 'AUTO';
  if (t.layoutMode === 'HORIZONTAL' && s.counterAxisSizingMode === 'AUTO') t.counterAxisSizingMode = 'AUTO';
  for (let i = 0; i < s.children.length; i++) copyRefs(s.children[i], t.children[i]);
  return t;
};

// ── A lone component becomes a set with Breakpoint=Desktop (keeps its id and instances) ───────────────────
const toSet = (comp, setName) => {
  const parent = comp.parent, x = comp.x, y = comp.y, index = parent.children.indexOf(comp);
  comp.name = 'Breakpoint=Desktop';
  const set = figma.combineAsVariants([comp], parent, index);
  set.name = setName; set.x = x; set.y = y; comp.x = 20; comp.y = 20;
  return set;                                  // property keys change: read them again from set.componentPropertyDefinitions
};

// ── Lay a set out in columns (one column per version, variants stacked), and restack a library frame ──────
const layColumns = set => {
  const byX = {};
  for (const c of set.children) (byX[Math.round(c.x)] = byX[Math.round(c.x)] || []).push(c);
  for (const list of Object.values(byX)) { list.sort((a, b) => a.y - b.y); let y = list[0].y; for (const c of list) { c.y = y; y += c.height + 40; } }
  const r = Math.max(...set.children.map(c => c.x + c.width)), b = Math.max(...set.children.map(c => c.y + c.height));
  set.resizeWithoutConstraints(r + 20, b + 20);
};
const restack = frame => { const kids = frame.children.slice().sort((a, b) => a.y - b.y); let y = kids[0].y; for (const k of kids) { if (k.y < y) k.y = y; y = k.y + k.height + 120; } };

// ── Replace nested instances with fresh ones of another variant, keeping their values ──────────────────────
// (a switched instance keeps the old variant's text style for non-default values)
const refresh = (container, match, target, keys) => {
  const made = [];
  for (const old of container.findAll(match)) {
    const p = old.parent, idx = p.children.indexOf(old);
    const vals = Object.fromEntries(keys.map(k => [k, old.componentProperties[k].value]));
    const n = target.createInstance(); p.insertChild(idx, n); n.setProperties(vals);
    n.name = old.name; n.visible = old.visible;
    if (p.layoutMode === 'NONE') { n.x = old.x; n.y = old.y; n.resize(old.width, old.height); }
    old.remove(); made.push(n.id);
  }
  return made;
};

// ── A list as a grid with shared 1 px borders (gap-px over the border colour, borderless «Flat» items) ─────
const toSharedGrid = (frame, columns, borderPaint, itemProps = {}) => {
  const list = frame.children.slice();
  if (frame.boundVariables && frame.boundVariables.itemSpacing) frame.setBoundVariable('itemSpacing', null);
  frame.itemSpacing = 0;
  frame.layoutMode = 'GRID'; frame.gridColumnCount = columns; frame.gridRowCount = Math.ceil(list.length / columns);
  frame.gridColumnGap = 1; frame.gridRowGap = 1;
  for (const r of frame.gridRowSizes) r.type = 'HUG';                          // FLEX rows are invalid in a hugging grid
  list.forEach((c, i) => frame.appendChildAt(c, Math.floor(i / columns), i % columns));
  frame.fills = [{ ...borderPaint }]; frame.strokes = [{ ...borderPaint }]; frame.strokeWeight = 1; frame.strokeAlign = 'INSIDE'; frame.strokesIncludedInLayout = true;
  frame.layoutSizingHorizontal = 'FILL'; frame.layoutSizingVertical = 'HUG';
  for (const c of list) { if (Object.keys(itemProps).length) c.setProperties(itemProps); c.layoutSizingHorizontal = 'FILL'; c.layoutSizingVertical = 'FILL'; }
  return list;                                 // give the items an opaque fill if their main has none
};

// ── Measure text (for lockups at the narrowest width of a range) ───────────────────────────────────────────
const width = (s, font, size) => { const t = figma.createText(); t.fontName = font; t.fontSize = size; t.characters = s; t.textAutoResize = 'WIDTH_AND_HEIGHT'; const w = t.width; t.remove(); return Math.ceil(w); };
const lines = (s, font, size, w, lh = 1.1) => { const t = figma.createText(); t.fontName = font; t.fontSize = size; t.lineHeight = { unit: 'PERCENT', value: lh * 100 }; t.characters = s; t.resize(w, 10); t.textAutoResize = 'HEIGHT'; const n = t.height / (size * lh); t.remove(); return Math.round(n * 10) / 10; };

// ── Read a tree (sizing with three letters: FIL / FIX / HUG) ──────────────────────────────────────────────
const R = n => Math.round(n * 10) / 10;
const styleName = async t => { try { const s = typeof t.textStyleId === 'string' && t.textStyleId ? await figma.getStyleByIdAsync(t.textStyleId) : null; return s ? s.name : 'none'; } catch (e) { return 'mixed'; } };
const dump = async (n, depth) => {
  let s = `${n.type[0]} ${n.id} "${n.name}" ${R(n.x)},${R(n.y)} ${R(n.width)}x${R(n.height)}${n.visible ? '' : ' HIDDEN'}`;
  if (n.parent && n.parent.layoutMode && n.parent.layoutMode !== 'NONE') s += ` [${n.layoutPositioning === 'ABSOLUTE' ? 'ABS' : (n.layoutSizingHorizontal || '').slice(0, 3) + '/' + (n.layoutSizingVertical || '').slice(0, 3)}]`;
  if ('layoutMode' in n && n.layoutMode !== 'NONE') s += ` ${n.layoutMode} g${R(n.itemSpacing)} p${[n.paddingTop, n.paddingRight, n.paddingBottom, n.paddingLeft].map(R).join('/')} ${n.primaryAxisAlignItems}/${n.counterAxisAlignItems}`;
  if (n.type === 'TEXT') s += ` "${n.characters.slice(0, 20)}" ${await styleName(n)} ${typeof n.fontSize === 'number' ? n.fontSize : 'mixed'}`;
  if (n.type === 'INSTANCE') s += ` ⟶ ${(await n.getMainComponentAsync()).name}`;
  if (n.componentPropertyReferences && Object.keys(n.componentPropertyReferences).length) s += ` refs${JSON.stringify(n.componentPropertyReferences)}`;
  const kids = 'children' in n && depth > 0 && n.type !== 'INSTANCE' ? await Promise.all(n.children.map(c => dump(c, depth - 1))) : [];
  return [s, ...kids.flat().map(x => '  ' + x)];
};

// ── Contract check over prepared sets (read-only) ──────────────────────────────────────────────────────────
const checkContract = async ids => {
  const out = {};
  for (const [label, id] of Object.entries(ids)) {
    const root = await figma.getNodeByIdAsync(id);
    const issues = {}, add = (k, v) => (issues[k] = issues[k] || []).push(v);
    const visit = (n, v) => {
      const at = `${v}›${n.name}`;
      if (n.type === 'GROUP') add('group', at);
      // The CMS draws no mask (contract.mask) and no blend mode (translate.blend.unsupported).
      if (n.isMask) add('mask', at);
      if ('blendMode' in n && !['PASS_THROUGH', 'NORMAL'].includes(n.blendMode)) add('blend mode', `${at}=${n.blendMode}`);
      if ((n.type === 'FRAME' || n.type === 'COMPONENT') && n.layoutMode === 'NONE' && n.children && n.children.length) add('no auto layout', at);
      if (n.type === 'TEXT') {
        if (!(n.componentPropertyReferences && n.componentPropertyReferences.characters)) add('text without property', at);
        if (!n.textStyleId || typeof n.textStyleId !== 'string') add('text without style', at);
      }
      for (const key of ['fills', 'strokes']) if (key in n && Array.isArray(n[key])) for (const f of n[key]) if (f.type === 'SOLID' && f.visible !== false && !(f.boundVariables && f.boundVariables.color)) add('raw ' + key, at);
      // A gradient's visible stops are bound like a solid colour (C4); a stop at 0 alpha needs none, and CSS has no diamond.
      if ('fills' in n && Array.isArray(n.fills)) for (const f of n.fills) if (f.visible !== false && f.type.startsWith('GRADIENT_')) {
        if (f.type === 'GRADIENT_DIAMOND') add('diamond gradient', at);
        f.gradientStops.forEach((s, i) => { if (s.color.a > 0 && !(s.boundVariables && s.boundVariables.color)) add('raw gradient stop', `${at}#${i + 1}`); });
      }
      if ('layoutMode' in n && n.layoutMode !== 'NONE') {
        const bv = n.boundVariables || {};
        for (const k of ['paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft', 'itemSpacing']) if (n[k] > 0 && !bv[k] && !(k === 'itemSpacing' && n.primaryAxisAlignItems === 'SPACE_BETWEEN')) add('raw spacing', `${at}.${k}=${n[k]}`);
      }
      if (n.type !== 'TEXT' && ((n.layoutSizingHorizontal === 'FIXED' && n.width % 1) || (n.layoutSizingVertical === 'FIXED' && n.height % 1))) add('decimal size', at);
      if ('children' in n && n.type !== 'INSTANCE') for (const c of n.children) visit(c, v);
    };
    if (root.type === 'COMPONENT_SET') {
      const sb = root.absoluteBoundingBox;
      for (const v of root.children) {
        const r = v.absoluteRenderBounds;
        if (r === null) { add('not drawn', v.name); continue; }
        const over = Object.fromEntries(Object.entries({
          top: sb.y - r.y, right: r.x + r.width - (sb.x + sb.width), bottom: r.y + r.height - (sb.y + sb.height), left: sb.x - r.x,
        }).filter(([, d]) => d > 0.5).map(([k, d]) => [k, R(d)]));
        if (Object.keys(over).length) add('outside its set', `${v.name}=${JSON.stringify(over)}`);
      }
    }
    for (const v of root.type === 'COMPONENT_SET' ? root.children : [root]) visit(v, v.name);
    out[label] = Object.fromEntries(Object.entries(issues).map(([k, v]) => [k, `${v.length}: ${[...new Set(v)].slice(0, 5).join(' | ')}`]));
  }
  return out;
};

// ── Square boxes over prepared sets (read-only) ────────────────────────────────────────────────────────────
// Every visible box lies within its parent: a layer in the flow inside the parent's content box (inside its padding),
// an absolute layer too unless it covers the parent (an overlay: Stretch or Scale both ways), then inside its box.
// Findings: 'out' (fix it: a fixed child too big, a stale size), 'off-centre' (an absolute layer in a centred row
// whose centre is not the row's line: re-centre it), 'start-aligned row' (items of different heights on a row
// aligned to the start: centre it unless the tops are the design), 'crop' (the parent clips what sticks out: fine
// when it is the design's crop) and 'break-out' (an absolute layer the parent does not clip: fine only when the
// design shows it, a device rising out of its backdrop, or a phone's menu panel dropping below its bar (C16), which
// is off its row's line too; never a side effect of a padding or a stale position).
// Hidden layers are skipped: Figma does not lay them out, so their boxes are stale. A set's variant is checked against
// the set: 'outside its set' when what it draws (its render bounds: a shadow, a layer overflowing it, an open menu)
// reaches past the set, which clips its variants, and 'not drawn' when Figma has no render bounds for it (a variant
// left outside the set by a script: the editor never draws it, so its export and its bounds are unreliable).
const checkBoxes = async ids => {
  const R = v => Math.round(v * 100) / 100;
  const auto = n => 'layoutMode' in n && n.layoutMode !== 'NONE';
  const out = {};
  for (const [label, id] of Object.entries(ids)) {
    const root = await figma.getNodeByIdAsync(id);
    const found = [];
    const visit = (n, at) => {
      if (n.visible === false) return;
      const p = n.parent;
      if (n !== root && p && p.absoluteBoundingBox && n.absoluteBoundingBox && !(p.type === 'COMPONENT_SET')) {
        const pb = p.absoluteBoundingBox, b = n.absoluteBoundingBox;
        const absolute = n.layoutPositioning === 'ABSOLUTE';
        const c = n.constraints || {};
        const covers = absolute && ['STRETCH', 'SCALE'].includes(c.horizontal) && ['STRETCH', 'SCALE'].includes(c.vertical);
        const pad = auto(p) && !covers ? [p.paddingTop, p.paddingRight, p.paddingBottom, p.paddingLeft] : [0, 0, 0, 0];
        const over = Object.fromEntries(Object.entries({
          top: pb.y + pad[0] - b.y, right: b.x + b.width - (pb.x + pb.width - pad[1]),
          bottom: b.y + b.height - (pb.y + pb.height - pad[2]), left: pb.x + pad[3] - b.x,
        }).filter(([, v]) => v > 0.5).map(([k, v]) => [k, R(v)]));
        const scrolls = 'overflowDirection' in p && p.overflowDirection !== 'NONE';
        if (Object.keys(over).length && !(scrolls && !absolute)) {
          found.push({ kind: p.clipsContent ? 'crop' : absolute ? 'break-out' : 'out', at, id: n.id, over });
        }
        if (absolute && !covers && auto(p) && p.layoutMode === 'HORIZONTAL' && p.counterAxisAlignItems === 'CENTER') {
          const line = pb.y + p.paddingTop + (pb.height - p.paddingTop - p.paddingBottom) / 2;
          if (Math.abs(b.y + b.height / 2 - line) > 0.5) found.push({ kind: 'off-centre', at, id: n.id, by: R(b.y + b.height / 2 - line) });
        }
      }
      if (auto(n) && n.layoutMode === 'HORIZONTAL' && n.counterAxisAlignItems === 'MIN') {
        const items = n.children.filter(k => k.visible !== false && k.layoutPositioning !== 'ABSOLUTE');
        const heights = [...new Set(items.map(k => R(k.height)))];
        if (heights.length > 1) found.push({ kind: 'start-aligned row', at, id: n.id, heights });
      }
      if ('children' in n && n.type !== 'INSTANCE') for (const k of n.children) visit(k, `${at}›${k.name}`);
    };
    if (root.type === 'COMPONENT_SET') {
      const sb = root.absoluteBoundingBox;
      for (const v of root.children) {
        const r = v.absoluteRenderBounds;
        if (r === null) { found.push({ kind: 'not drawn', at: v.name, id: v.id }); continue; }
        const over = Object.fromEntries(Object.entries({
          top: sb.y - r.y, right: r.x + r.width - (sb.x + sb.width), bottom: r.y + r.height - (sb.y + sb.height), left: sb.x - r.x,
        }).filter(([, d]) => d > 0.5).map(([k, d]) => [k, R(d)]));
        if (Object.keys(over).length) found.push({ kind: 'outside its set', at: v.name, id: v.id, over });
      }
    }
    for (const v of root.type === 'COMPONENT_SET' ? root.children : [root]) visit(v, v.name);
    out[label] = found;
  }
  return out;
};
// Usage: checkBoxes(Object.fromEntries(page.findAll(n => n.type === 'COMPONENT_SET').map(s => [s.name, s.id]))).
// The importer's validator reports the two findings that are always a mistake as contract.box ('out' and
// 'off-centre'); this lists the crops and break-outs too, for a person to judge.

// ── The asset pass: every image, video, icon, drawing and stand-in of prepared sets (read-only) ───────────────
// One row per layer of each set, its versions merged by path, for the survey's «Assets» table (survey.md): 'image' or
// 'video' (a fill: the Plugin API tells them apart, REST reads both as an image), 'icon' (an instance whose component
// or set declares CMS: icon, C15), 'vectors' (a frame or group of vector shapes only, outside an icon: a drawn logo, an
// illustration or a loose glyph), 'stand-in' (a layer named like media that paints a solid or a gradient, with no image
// or video fill on it or below it: the importer's interpret.media.undeclared). A person then marks each content or
// decoration (docs/figma/MEDIA-ASSETS.md). Hidden layers are left out.
const MEDIA_NAME = /\b(video|image|img|photo|picture|poster|thumbnail|media|illustration|screenshot|mockup|placeholder|avatar|logo)s?\b/i;
const listAssets = async ids => {
  const VECTORS = ['VECTOR', 'BOOLEAN_OPERATION', 'STAR', 'POLYGON', 'LINE'];
  const shown = n => n.visible !== false;
  const mediaFill = n => Array.isArray(n.fills) && n.fills.find(f => f.visible !== false && (f.type === 'IMAGE' || f.type === 'VIDEO'));
  const holdsMedia = n => !!mediaFill(n) || ('children' in n && n.children.some(k => shown(k) && holdsMedia(k)));
  const paints = n => Array.isArray(n.fills) && n.fills.some(f => f.visible !== false && (f.type === 'SOLID' || f.type.startsWith('GRADIENT')));
  const vectorsOnly = n => ['FRAME', 'GROUP'].includes(n.type) && n.children.length > 0 && n.children.every(k => VECTORS.includes(k.type) || vectorsOnly(k));
  const isIcon = async n => {
    const main = n.type === 'INSTANCE' ? await n.getMainComponentAsync() : null;
    const owner = main && main.parent && main.parent.type === 'COMPONENT_SET' ? main.parent : main;
    return !!owner && /^\s*CMS:\s*icon\s*$/mi.test(owner.description || '');
  };
  const out = {};
  for (const [label, id] of Object.entries(ids)) {
    const root = await figma.getNodeByIdAsync(id);
    const rows = new Map();
    const add = (path, kind, n, version) => {
      const row = rows.get(path) || { layer: path, kind, size: `${Math.round(n.width)}×${Math.round(n.height)}`, versions: [] };
      row.versions.push(version);
      rows.set(path, row);
    };
    const visit = async (n, path, version) => {
      if (!shown(n)) return;
      if (await isIcon(n)) return add(path, 'icon', n, version);
      const fill = mediaFill(n);
      if (fill) add(path, fill.type === 'VIDEO' ? 'video' : 'image', n, version);
      else if (vectorsOnly(n)) return add(path, 'vectors', n, version);
      else if (MEDIA_NAME.test(n.name) && paints(n) && !holdsMedia(n) && n.type !== 'TEXT') add(path, 'stand-in', n, version);
      if ('children' in n) for (const k of n.children) await visit(k, `${path} › ${k.name}`, version);
    };
    for (const v of root.type === 'COMPONENT_SET' ? root.children : [root]) for (const k of v.children) await visit(k, k.name, v.name);
    out[label] = [...rows.values()];
  }
  return out;
};
// Usage: listAssets(Object.fromEntries(page.findAll(n => n.type === 'COMPONENT_SET').map(s => [s.name, s.id]))).

// ── The motion pass: every action of the prototype of prepared sets (read-only) ────────────────────────────
// One row per action of each reaction on a set's variants and the layers in them, for the motion notes
// (designer-notes.md, How to read the design). A nested instance's own reaction is read (a menu's toggle, C16); the
// layers inside an instance are not, their reactions being its own set's. Hidden layers are left out, and a trigger left
// with no action (Ilumnia's Services had three) is one row whose navigation is null. A row says where the action is,
// its trigger with its delay or timeout in ms, its navigation (an action that goes to no node, BACK, CLOSE or URL, by
// its type), where it goes (its variant's name, '<set> › <variant>' outside the set), the variant
// properties a CHANGE_TO changes ({ State: ['Default', 'Hover'] }, compared with the variant it starts from, or with a
// nested instance's own when it changes that instance), its role, and its transition: the type (null for Instant),
// its ms and its curve, with a custom bezier's four numbers or a custom spring's mass, stiffness and damping. The roles
// are designer-notes.md's table «The role of an action», which a test holds equal to MOTION_ROLES, in its order.
const MOTION_ROLES = ['press', 'hover', 'state', 'popup', 'page'];
const listMotion = async ids => {
  const R = v => Math.round(v * 10000) / 10000;
  const role = (navigation, changes) => {
    if (navigation === 'CHANGE_TO') {
      const state = changes && changes.State;
      return !state ? 'state' : state.includes('Pressed') ? 'press' : state.includes('Hover') ? 'hover' : 'state';
    }
    return { OVERLAY: 'popup', SWAP: 'popup', NAVIGATE: 'page' }[navigation] ?? null;
  };
  const changed = (from, to) => {
    if (!from || !from.variantProperties || !to || !to.variantProperties) return null;
    const a = from.variantProperties, b = to.variantProperties;
    return Object.fromEntries(Object.keys(b).filter(k => a[k] !== b[k]).map(k => [k, [a[k], b[k]]]));
  };
  const out = {};
  for (const [label, id] of Object.entries(ids)) {
    const root = await figma.getNodeByIdAsync(id);
    const rows = [];
    const read = async (n, layer, variant) => {
      for (const reaction of n.reactions || []) {
        const t = reaction.trigger || {};
        for (const action of reaction.actions && reaction.actions.length ? reaction.actions : [{}]) {
          const navigation = action.type === 'NODE' ? action.navigation : action.type ?? null;
          const dest = action.destinationId ? await figma.getNodeByIdAsync(action.destinationId) : null;
          const set = dest && dest.parent && dest.parent.type === 'COMPONENT_SET' ? dest.parent : null;
          let from = variant;
          if (set && set.id !== (variant.parent && variant.parent.id) && n.type === 'INSTANCE') {
            const main = await n.getMainComponentAsync();
            if (main && main.parent && main.parent.id === set.id) from = main;
          }
          const changes = navigation === 'CHANGE_TO' ? changed(from, dest) : null;
          const tr = action.transition || null;
          const row = { variant: variant.name, layer, trigger: t.type ?? null };
          if (typeof t.delay === 'number') row.delayMs = Math.round(t.delay * 1000);
          if (typeof t.timeout === 'number') row.timeoutMs = Math.round(t.timeout * 1000);
          Object.assign(row, {
            navigation, to: !dest ? null : set && set.id !== root.id ? `${set.name} › ${dest.name}` : dest.name,
            changes, role: role(navigation, changes),
            transition: tr ? tr.type : null, ms: tr ? Math.round(tr.duration * 1000) : null, curve: tr ? tr.easing.type : null,
          });
          const bezier = tr && tr.easing.type === 'CUSTOM_CUBIC_BEZIER' ? tr.easing.easingFunctionCubicBezier : null;
          if (bezier) row.bezier = [bezier.x1, bezier.y1, bezier.x2, bezier.y2].map(R);
          const spring = tr && tr.easing.type === 'CUSTOM_SPRING' ? tr.easing.easingFunctionSpring : null;
          if (spring) row.spring = { mass: R(spring.mass), stiffness: R(spring.stiffness), damping: R(spring.damping) };
          rows.push(row);
        }
      }
      if (n.type === 'INSTANCE' || !('children' in n)) return;
      for (const k of n.children) if (k.visible !== false) await read(k, layer ? `${layer} › ${k.name}` : k.name, variant);
    };
    for (const v of root.type === 'COMPONENT_SET' ? root.children : [root]) if (v.visible !== false) await read(v, null, v);
    out[label] = rows;
  }
  return out;
};
// Usage: listMotion(Object.fromEntries(page.findAll(n => n.type === 'COMPONENT_SET').map(s => [s.name, s.id]))).

// ── The type pass: every local text style, per Font Size mode (read-only) ───────────────────────────────────
// One row per local text style, for the type notes (designer-notes.md, How to read the design): its family and face,
// whether it is italic, its case, its kind ('heading' when a #h1–#h6 layer of the sets in ids uses it, 'mark' for a
// Marks/ style, else 'body') with the marks that use it, and per mode of the Font Size collection its size, its line
// height as a ratio of that size and its letter spacing in em. A value bound to a variable reads it in that mode, an
// alias followed, in its own collection's default mode when that is another collection (a line height or a letter
// spacing variable is in px, design-rules.md, Type); an unbound one is the style's own: a PERCENT over 100, PIXELS
// over the size, AUTO 'auto'. Rounded to 4 decimals. A file with no Font Size collection reads one mode, 'all'.
const listType = async ids => {
  const R = v => Math.round(v * 10000) / 10000;
  const collections = await figma.variables.getLocalVariableCollectionsAsync();
  const fontSize = collections.find(c => c.name === 'Font Size');
  const value = async (alias, modeId) => {
    const v = await figma.variables.getVariableByIdAsync(alias.id);
    const collection = collections.find(c => c.id === v.variableCollectionId);
    const raw = v.valuesByMode[collection === fontSize && modeId ? modeId : collection.defaultModeId];
    return raw && typeof raw === 'object' && raw.type === 'VARIABLE_ALIAS' ? value(raw, modeId) : raw;
  };
  const ratio = async (style, key, size, modeId) => {
    const bound = style.boundVariables && style.boundVariables[key];
    if (bound) return R((await value(bound, modeId)) / size);
    const own = style[key];
    return own.unit === 'AUTO' ? 'auto' : own.unit === 'PERCENT' ? R(own.value / 100) : R(own.value / size);
  };
  const marks = new Map();
  for (const id of Object.values(ids)) {
    const root = await figma.getNodeByIdAsync(id);
    for (const t of root.findAll(n => n.type === 'TEXT' && /#h[1-6]\b/.test(n.name))) {
      const mark = t.name.match(/#h[1-6]\b/)[0];
      const styles = t.textStyleId === figma.mixed ? t.getStyledTextSegments(['textStyleId']).map(s => s.textStyleId) : [t.textStyleId];
      for (const s of styles) marks.set(s, new Set([...(marks.get(s) || []), mark]));
    }
  }
  const rows = [];
  for (const s of await figma.getLocalTextStylesAsync()) {
    const used = [...(marks.get(s.id) || [])].sort();
    const modes = {};
    for (const [name, modeId] of fontSize ? fontSize.modes.map(m => [m.name, m.modeId]) : [['all', null]]) {
      const size = s.boundVariables && s.boundVariables.fontSize ? await value(s.boundVariables.fontSize, modeId) : s.fontSize;
      modes[name] = { size: R(size), lineHeight: await ratio(s, 'lineHeight', size, modeId), letterSpacing: await ratio(s, 'letterSpacing', size, modeId) };
    }
    rows.push({
      name: s.name, family: s.fontName.family, fontStyle: s.fontName.style, italic: /italic|oblique/i.test(s.fontName.style), case: s.textCase,
      kind: used.length ? 'heading' : /^\s*Marks\s*\//.test(s.name) ? 'mark' : 'body', marks: used, modes,
    });
  }
  return rows;
};
// Usage: listType(Object.fromEntries(page.findAll(n => n.type === 'COMPONENT_SET').map(s => [s.name, s.id]))), its sets
// the ones whose #h marks say which styles are headings.

// ── A section's content in a Container capped at the content width (C8 · S2) ─────────────────────────────────
// The root keeps its background and its top and bottom padding; a new «Container» first in it takes the root's side
// padding, its direction, alignment, gap and wrap (their variables too), FILL width, its maxWidth bound to the
// foundations' content-width, and the root's layers in the flow. An absolute layer (a phone menu's «Menu panel»,
// C16) stays on the root, last. The root becomes a column that centres the Container, at the same width and height
// mode, so at the design width no shown layer moves: compare every box before and after (it returns the moved ones;
// a hidden layer's stored box may move, Figma not laying it out). Rename an inner layer already named «Container»
// first, after its function. Run it on each variant of a set; it skips one already wrapped.
const capContent = async (variant, contentWidth) => {
  const box = n => { const b = n.absoluteBoundingBox; return b ? [b.x, b.y, b.width, b.height].map(v => Math.round(v * 100) / 100) : null; };
  if (variant.children.some(c => c.name === 'Container' && c.boundVariables && c.boundVariables.maxWidth)) return { id: variant.id, skipped: 'already wrapped' };
  const before = Object.fromEntries(variant.findAll(n => n.visible).map(n => [n.id, box(n)]));
  const kids = variant.children.filter(c => c.layoutPositioning !== 'ABSOLUTE');
  const sizing = kids.map(c => [c, c.layoutSizingHorizontal, c.layoutSizingVertical]);
  const bound = {};
  for (const k of ['paddingLeft', 'paddingRight', 'itemSpacing', 'counterAxisSpacing']) {
    const ref = (variant.boundVariables || {})[k];
    if (ref) bound[k] = await figma.variables.getVariableByIdAsync(ref.id);
  }
  const was = { mode: variant.layoutMode, primary: variant.primaryAxisAlignItems, counter: variant.counterAxisAlignItems, gap: variant.itemSpacing, wrap: variant.layoutWrap, crossGap: variant.counterAxisSpacing, left: variant.paddingLeft, right: variant.paddingRight, height: variant.layoutSizingVertical, w: variant.width, h: variant.height };
  const container = figma.createAutoLayout(was.mode === 'HORIZONTAL' ? 'HORIZONTAL' : 'VERTICAL', { name: 'Container' });
  container.fills = []; container.clipsContent = false; container.strokesIncludedInLayout = variant.strokesIncludedInLayout;
  variant.insertChild(0, container);
  for (const k of Object.keys(bound)) variant.setBoundVariable(k, null);
  variant.layoutMode = 'VERTICAL'; variant.paddingLeft = 0; variant.paddingRight = 0; variant.itemSpacing = 0;
  variant.primaryAxisAlignItems = 'MIN'; variant.counterAxisAlignItems = 'CENTER';
  variant.layoutSizingHorizontal = 'FIXED';
  if (was.height === 'HUG') { variant.resize(was.w, was.h); variant.layoutSizingVertical = 'HUG'; } else { variant.layoutSizingVertical = 'FIXED'; variant.resize(was.w, was.h); }
  container.layoutSizingHorizontal = 'FILL'; container.layoutSizingVertical = was.height === 'HUG' ? 'HUG' : 'FILL';
  container.primaryAxisAlignItems = was.primary; container.counterAxisAlignItems = was.counter; container.layoutWrap = was.wrap;
  container.itemSpacing = was.gap; if (was.wrap === 'WRAP') container.counterAxisSpacing = was.crossGap;
  container.paddingLeft = was.left; container.paddingRight = was.right;
  for (const [k, v] of Object.entries(bound)) container.setBoundVariable(k, v);
  for (const k of kids) container.appendChild(k);
  for (const [c, h, v] of sizing) { c.layoutSizingHorizontal = h; c.layoutSizingVertical = v; }
  container.setBoundVariable('maxWidth', contentWidth);
  const moved = [];
  for (const [id, b] of Object.entries(before)) { const n = await figma.getNodeByIdAsync(id); if (JSON.stringify(n && box(n)) !== JSON.stringify(b)) moved.push({ id, name: n && n.name }); }
  return { id: variant.id, container: container.id, moved };
};
// Usage: for (const v of set.children) results.push(await capContent(v, contentWidthVariable)); then frender.py the
// variants before and after (pngdiff.py: identical), and grow the set's frame if a variant reaches past it.

// ── A range-check row on the QA page: fresh instances of a version at several widths ──────────────────────
const rangeRow = async (qa, label, mainId, widths, y) => {
  await figma.loadFontAsync({ family: 'Inter', style: 'Medium' });
  const main = await figma.getNodeByIdAsync(mainId); await loadAll(main);
  const row = figma.createAutoLayout('HORIZONTAL', { name: `Range check · ${label}`, itemSpacing: 40, paddingTop: 40, paddingRight: 40, paddingBottom: 40, paddingLeft: 40 });
  row.fills = [{ type: 'SOLID', color: { r: 0.925, g: 0.937, b: 0.949 } }]; qa.appendChild(row); row.x = 0; row.y = y;
  for (const w of widths) {
    const col = figma.createAutoLayout('VERTICAL', { name: `${label} · ${w}`, itemSpacing: 12 }); col.fills = []; row.appendChild(col);
    const t = figma.createText(); t.fontName = { family: 'Inter', style: 'Medium' }; t.fontSize = 14; t.characters = `${label} · ${w} px`; col.appendChild(t);
    const inst = main.createInstance(); col.appendChild(inst); inst.resize(w, inst.height);
  }
  return row;                                  // render it with scripts/frender.py, then shrink.py and Read
};

// ── The Ground collection: the Brand's Background tones (C22, DESIGN-CONTRACT §2) ─────────────────────────────
// inks is what `php craft fields-library/brand/grounds` prints, {<tone>: {<ink>: '#rrggbb' | '#rrggbbaa'}}. Creates the
// collection «Ground», or brings the one there up to date: modes Page, Tinted, Dark and Brand (the first mode renamed
// Page when none names a tone), one COLOR variable per ink named after it (an existing one found as the importer reads
// it, its name's slug), each mode's value the Brand's colour. The values are a copy for designers: the CMS reads a
// frame's mode, never the colour, so run it again after a Brand change. Then each frame that paints its own fill and
// holds a link or a button sets its tone in every version, frame.setExplicitVariableModeForCollection(collection,
// modes.dark), and its texts and icons bind to the inks. Four modes need a Figma plan that has them, as Font Size's
// three do. Export the foundations afterwards.
const GROUND_TONES = { page: 'Page', tinted: 'Tinted', dark: 'Dark', brand: 'Brand' };
const groundCollection = async inks => {
  const slug = name => name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  const rgba = hex => ({ r: parseInt(hex.slice(1, 3), 16) / 255, g: parseInt(hex.slice(3, 5), 16) / 255, b: parseInt(hex.slice(5, 7), 16) / 255, a: hex.length > 7 ? parseInt(hex.slice(7, 9), 16) / 255 : 1 });
  const collection = (await figma.variables.getLocalVariableCollectionsAsync()).find(c => c.name.trim().toLowerCase() === 'ground') ?? figma.variables.createVariableCollection('Ground');
  const modes = Object.fromEntries(Object.keys(GROUND_TONES).map(tone => [tone, collection.modes.find(m => m.name.trim().toLowerCase() === tone)?.modeId ?? null]));
  if (Object.values(modes).every(id => id === null)) { collection.renameMode(collection.modes[0].modeId, GROUND_TONES.page); modes.page = collection.modes[0].modeId; }
  for (const [tone, name] of Object.entries(GROUND_TONES)) if (modes[tone] === null) modes[tone] = collection.addMode(name);
  const existing = [];
  for (const id of collection.variableIds) existing.push(await figma.variables.getVariableByIdAsync(id));
  const variables = {};
  for (const ink of Object.keys(inks.page)) {
    const variable = existing.find(v => v && v.resolvedType === 'COLOR' && slug(v.name) === ink) ?? figma.variables.createVariable(ink, collection, 'COLOR');
    for (const tone of Object.keys(GROUND_TONES)) variable.setValueForMode(modes[tone], rgba(inks[tone][ink]));
    variables[ink] = variable.id;
  }
  return { collection: collection.id, modes, variables };
};
// Usage: const ground = await groundCollection(<brand/grounds' JSON>); then, per frame and version,
// frame.setExplicitVariableModeForCollection(collection, ground.modes.dark), the collection from
// figma.variables.getVariableCollectionByIdAsync(ground.collection).

// ── Export the foundations (figma-foundations@1, docs/figma/J3-FOUNDATIONS.md) ─────────────────────────────
// The REST variables API needs Enterprise, so the foundations come from here. Return this from a read-only
// use_figma call: it is the file, {schema, fingerprint, collections, variables, textStyles, paintStyles}. Add
// source: {fileKey, fileName, exportedAt, via}, write the rest whole and unchanged to the site's
// fields-library/figma/foundations.json, then run `php craft fields-library/figma/foundations --dry-run`: it refuses
// a file whose content is not the one the fingerprint was taken of (a value mistyped, an entry dropped).

// The export's fingerprint, the one src/brand/FoundationsFingerprint.php recomputes, character for character: the
// four sections' content in a canonical text (keys sorted, a number as its whole ten-thousandths, a string with its
// length, an empty object as an empty list, a key whose value is undefined left out as JSON leaves it), FNV-1a over
// its code points, eight hex digits.
const foundationsFingerprint = (exported) => {
  const canonical = (v) => {
    if (v === null || v === undefined || (typeof v === 'number' && !Number.isFinite(v))) return 'n';
    if (v === true) return 't';
    if (v === false) return 'f';
    if (typeof v === 'number') return 'd' + String(Math.floor(v * 10000 + 0.5));
    if (typeof v === 'string') return 's' + [...v].length + ':' + v;
    if (Array.isArray(v)) return '[' + v.map(canonical).join('') + ']';
    const keys = Object.keys(v).filter(k => v[k] !== undefined).sort();
    if (keys.length === 0) return '[]';
    return '{' + keys.map(k => 's' + [...k].length + ':' + k + canonical(v[k])).join('') + '}';
  };
  const content = {};
  for (const section of ['collections', 'variables', 'textStyles', 'paintStyles']) content[section] = exported[section] ?? [];
  let hash = 0x811c9dc5;
  for (const ch of canonical(content)) { hash ^= ch.codePointAt(0); hash = Math.imul(hash, 0x01000193) >>> 0; }
  return hash.toString(16).padStart(8, '0');
};

const exportFoundations = async () => {
  const hex = c => '#' + [c.r, c.g, c.b].map(v => Math.round(v * 255).toString(16).padStart(2, '0')).join('') + (c.a !== undefined && c.a < 1 ? Math.round(c.a * 255).toString(16).padStart(2, '0') : '');
  const collectionsRaw = await figma.variables.getLocalVariableCollectionsAsync();
  const collections = collectionsRaw.map(c => ({ id: c.id, name: c.name, defaultModeId: c.defaultModeId, modes: c.modes.map(m => ({ id: m.modeId, name: m.name })) }));
  const variables = [];
  for (const c of collectionsRaw) for (const id of c.variableIds) {
    const v = await figma.variables.getVariableByIdAsync(id);
    const values = {};
    for (const [mode, val] of Object.entries(v.valuesByMode)) values[mode] = (val && typeof val === 'object' && val.type === 'VARIABLE_ALIAS') ? { alias: val.id } : (v.resolvedType === 'COLOR' ? hex(val) : val);
    variables.push({ id: v.id, name: v.name, type: v.resolvedType, collection: c.id, scopes: v.scopes, values });
  }
  const textStyles = (await figma.getLocalTextStylesAsync()).map(s => ({ key: s.key, name: s.name, family: s.fontName.family, style: s.fontName.style, size: s.fontSize, sizeVariable: s.boundVariables && s.boundVariables.fontSize ? s.boundVariables.fontSize.id : null, lineHeightVariable: s.boundVariables && s.boundVariables.lineHeight ? s.boundVariables.lineHeight.id : null, letterSpacingVariable: s.boundVariables && s.boundVariables.letterSpacing ? s.boundVariables.letterSpacing.id : null, lineHeight: s.lineHeight, letterSpacing: s.letterSpacing, textCase: s.textCase, textDecoration: s.textDecoration }));
  // Text marks (docs/figma/TEXT-MARKS.md): the paint styles named Marks/<name>, each paint with its colour variables
  // and a gradient's three handles in the normalized box, as REST reports a fill's (the inverse of its transform
  // applied to its start, end and width points); a text style named so is in textStyles, which the Brand reads as a mark.
  const handles = ([[a, b, c], [d, e, f]]) => {
    const det = a * e - b * d;
    const inv = [[e / det, -b / det, (b * f - e * c) / det], [-d / det, a / det, (d * c - a * f) / det]];
    return [[0, 0.5], [1, 0.5], [0, 1]].map(([x, y]) => [inv[0][0] * x + inv[0][1] * y + inv[0][2], inv[1][0] * x + inv[1][1] * y + inv[1][2]]);
  };
  const paintStyles = (await figma.getLocalPaintStylesAsync()).filter(s => /^\s*Marks\s*\//.test(s.name)).map(s => ({ key: s.key, name: s.name, paints: s.paints.filter(p => p.visible !== false).map(p => p.type === 'SOLID'
    ? { type: p.type, opacity: p.opacity ?? 1, variable: p.boundVariables && p.boundVariables.color ? p.boundVariables.color.id : null }
    : { type: p.type, opacity: p.opacity ?? 1, handles: p.gradientTransform ? handles(p.gradientTransform) : null, stops: (p.gradientStops || []).map(g => ({ position: g.position, opacity: g.color.a, variable: g.boundVariables && g.boundVariables.color ? g.boundVariables.color.id : null })) }) }));
  const content = { collections, variables, textStyles, paintStyles };
  return { schema: 'figma-foundations@1', fingerprint: foundationsFingerprint(content), ...content };
};
