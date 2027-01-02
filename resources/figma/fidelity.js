// What Verify measures (docs/figma/CONTRACTS.md §8), shared by its shooter on the host (shoot.mjs, Playwright) and by
// the CP's «Check automatically» in the reviewer's own browser (resources/editor/src/line/measure.ts): the nodes a
// render must place where their Figma layers are, the comparison of the measured boxes with them (each box's place
// from what places it, so a shift counts once), the comparison of each node's look (its colour, type and visibility,
// a list item's against its own Figma instance), and the range check between the versions; and what a render asked
// for and did not load, which stops the measurement instead. The in-page functions
// (settleIn, unloadedIn, measureIn, styleIn, layoutIn) are self-contained, so
// Playwright can serialize them into a page and the CP can run them on a frame's document. Pure otherwise.

/** A node box may be this many px off its Figma box. */
export const TOLERANCE = 4;

/**
 * How far a node's look may be from its Figma layer's (docs/internal/figma/IMPORTER-DIRECTION.md, decisions §2): a colour by
 * ΔE2000, the font size, line height and letter spacing in px, a stroke's width per side, a corner's radius and a
 * shadow's offsets, blur and spread in px; the weight and the visibility exactly.
 */
export const LOOK = { deltaE: 2, sizePx: 0.5, lineHeightPx: 1, letterSpacingPx: 0.1, strokePx: 0.5, radiusPx: 1, shadowPx: 1 };

/** A focus walk reaches at most this many elements at a width: a render with more stops than this is not a component. */
export const FOCUS_STOPS = 500;

/**
 * When a keyboard focus ring can be seen on what it sits on (WCAG 2.2 SC 1.4.11 and 2.4.13), ringContrast()'s limits:
 * along the middle share of each side of the focused element, a position holds when a pixel within bandPx of the
 * element's edge reads ratio or more, and a side holds when share of its positions do. A pixel reads when focus changed
 * it by ratio from its colour at rest, or when focus painted it in the ring's own colour (within channel in each colour
 * channel, and not that colour at rest) and it reads ratio against a pixel within nearPx across the edge: a ring laid on
 * a line of its own luminance (an active tab's underline) changes it by little and still reads against the ground
 * beside it. Only the ring's colour earns that comparison: a fill that focus shifts a little (#333 to #444) sits beside
 * the page at 9:1 and shows no ring. The definition the site's ring check and web-blueprint's ring gate measure by. A ring of two tones 9:1 apart holds on any backdrop: contrast is a ratio of the
 * luminances plus 0.05, so with the tones' a ≥ 9b and a backdrop c, either c ≤ a/3 and the light tone reads a/c ≥ 3, or
 * c > a/3 ≥ 3b and the dark one reads c/b > 3.
 */
export const RING_CONTRAST = { ratio: 3, share: 0.9, middle: 0.8, bandPx: 8, nearPx: 2, channel: 8 };

// The narrowest width each breakpoint applies from (the registry's breakpoints; base from the narrowest phone the
// design contract checks), and the widest the range check renders (DESIGN-CONTRACT §5.1).
const RANGE_FROM = { base: 360, sm: 640, md: 768, lg: 1024, xl: 1280 };
const RANGE_WIDEST = 1920;

const round = (n) => Math.round(n * 100) / 100;

/**
 * @pre structure is a figma-structure@1 document.
 * @post Returns its nodes by id.
 * @param {{nodes: Array<Record<string, any>>}} structure
 * @returns {Record<string, Record<string, any>>}
 */
export function nodesById(structure) {
  return Object.fromEntries(structure.nodes.map((node) => [node.id, node]));
}

/**
 * @pre structure is a figma-structure@1 document.
 * @post Returns each version's design width, its root's box width in Figma (as VerifyMeta's widths).
 * @param {{nodes: Array<Record<string, any>>}} structure
 * @returns {Record<string, number>}
 */
export function widthsOf(structure) {
  const root = structure.nodes.find((node) => node.parent === null);
  return Object.fromEntries(Object.entries(root.size).map(([bp, size]) => [bp, Math.round(size.box.w)]));
}

/**
 * @pre structure is a figma-structure@1 document, its nodes in document order.
 * @post Returns {targets, switched}: one target per element a render must place, {key, id, item, menu, parent,
 *       axis(bp), box(bp), openBox(bp), look(bp)}, in document order, a list template's and its nodes' once per item, under
 *       '<id>#<n>' from the second item on; inside a list inside another, every outer item's own inner items in
 *       document order, each shown at a width only where its outer item shows the inner list's parent; a menu
 *       panel's nodes (C16) boxed only while open (openBox). parent is the key of the target its element lies in
 *       (null at the root); axis(bp) is the axis along which its parent stacks it after its previous sibling at bp
 *       ('y' in a column, 'x' in a row: an auto layout from its start, unwrapped, the node in its flow), else null.
 *       switched maps each node a BOOLEAN shows per item (C3) to its list's template, since its elements are
 *       matched to their items by the item they are in, not by their order. look(bp) is what Figma draws of the
 *       element at bp at rest, {role, text, fills, opacity, hoverOnly}: the node's own text, fills and layer opacity,
 *       a list item's from its own layers (the item's looks), since the template keeps one look; in the trigger of the
 *       tab open at rest (the first, J6) the colours of its active look; hoverOnly for a layer Figma shows only on a
 *       hover (its own or its card's), which the render keeps hidden at rest.
 * @param {{nodes: Array<Record<string, any>>}} structure
 * @returns {{targets: Array<Record<string, any>>, switched: Record<string, string>}}
 */
export function targetsOf(structure) {
  const byId = nodesById(structure);
  const parentOf = Object.fromEntries(structure.nodes.map((node) => [node.id, node.parent]));
  const keyOf = (id, item) => (item === 0 ? id : `${id}#${item + 1}`);
  // Each item also keeps the index of the outer item it is in, the one its list's parent is measured in.
  const itemsOf = (id) => {
    const templates = [];
    for (let at = id; at !== null; at = parentOf[at]) { if (byId[at].list) templates.push(at); }
    if (templates.length === 0) return null;
    let items = byId[templates[templates.length - 1]].list.items.map((item) => ({ item, shows: () => true, outer: null }));
    for (let level = templates.length - 2; level >= 0; level--) {
      const holder = parentOf[templates[level]];
      items = items.flatMap(({ item, shows }, outer) => (item.lists?.[templates[level]] ?? []).map((inner) => ({ item: inner, shows: (bp) => shows(bp) && (item.boxes[holder]?.[bp] ?? null) !== null, outer })));
    }
    return items;
  };
  const axisOf = (node) => (bp) => {
    const layout = byId[node.parent]?.layout?.[bp];
    if (layout?.mode !== 'flex' || layout.justify !== 'start' || layout.wrap || node.position?.[bp]) return null;
    return layout.direction === 'column' ? 'y' : 'x';
  };
  const templateOf = (id) => { for (let at = id; at !== null; at = parentOf[at]) { if (byId[at].list) return at; } return null; };
  const switched = Object.fromEntries(structure.nodes.filter((node) => node.references?.visible && templateOf(node.id) !== null && templateOf(node.id) !== node.id).map((node) => [node.id, templateOf(node.id)]));
  // The tab open at rest is the first (J6): its trigger draws its active look, whose colours the structure keeps apart.
  const triggerOf = (id) => { for (let at = id; at !== null; at = parentOf[at]) { if (byId[at].tab?.trigger !== undefined) return at; } return null; };
  const restLook = (node, own, item) => {
    const trigger = triggerOf(node.id);
    const open = trigger !== null && (byId[trigger].list ? item === 0 : byId[trigger].tab.trigger === 1);
    const active = open ? node.active ?? null : null;
    const text = own.text && active?.text?.color ? { ...own.text, color: active.text.color } : own.text;
    return { role: node.role, cms: node.instance?.cms ?? null, shape: node.shape ?? null, text, fills: active?.paint?.fills ?? own.fills, opacity: own.opacity, edge: own.edge, hoverOnly: Boolean(node.hoverOnly || node.itemHoverOnly) };
  };
  const SYMBOL_RE = /[↗↘↖↙→←↑↓↔↕•·—–…]/u;
  const menuPanel = structure.nodes.find((node) => node.menu?.panel)?.id ?? null;
  const inMenu = new Set();
  for (const stack = menuPanel === null ? [] : [menuPanel]; stack.length > 0;) {
    const id = stack.pop();
    inMenu.add(id);
    stack.push(...byId[id].children);
  }
  const inInactiveTab = new Set();
  const inactiveRoots = structure.nodes.filter((node) => {
    const panel = node.tab?.panel;
    return panel !== undefined && !(Array.isArray(panel) ? panel.includes(1) : panel === 1);
  }).map((node) => node.id);
  for (const stack = [...inactiveRoots]; stack.length > 0;) {
    const id = stack.pop();
    if (inInactiveTab.has(id)) continue;
    inInactiveTab.add(id);
    stack.push(...byId[id].children);
  }
  const listPanelOf = (id) => {
    for (let at = id; at !== null; at = parentOf[at]) {
      if (byId[at].tab?.panel !== undefined && byId[at].list) return at;
    }
    return null;
  };
  const targets = structure.nodes.flatMap((node) => {
    const items = itemsOf(node.id);
    const menu = inMenu.has(node.id);
    const inactiveTab = inInactiveTab.has(node.id);
    const axis = axisOf(node);
    // A layer its switch hides in the design shows nowhere in Figma.
    if (items === null) {
      const openBox = (bp) => (node.shown === false ? null : node.size[bp]?.box ?? null);
      const look = (bp) => restLook(node, ownLook(node, bp), 0);
      const hasSymbol = typeof node.content === 'string' && SYMBOL_RE.test(node.content);
      return [{ key: node.id, id: node.id, item: 0, menu, hasSymbol, parent: node.parent, axis, openBox, box: (bp) => (menu || inactiveTab ? null : openBox(bp)), look }];
    }
    const inListPanel = listPanelOf(node.id) !== null;
    return items.map(({ item, shows, outer }, k) => {
      const openBox = (bp) => (shows(bp) ? item.boxes[node.id]?.[bp] ?? null : null);
      // A list's template lies in the scope around its list: the outer item's, or none.
      const parent = node.list ? (outer === null ? node.parent : keyOf(node.parent, outer)) : keyOf(node.parent, k);
      // A button in an item keeps its template's look: the item's own button is a variant the CMS draws as the template's.
      const look = (bp) => { const own = item.looks?.[node.id]?.[bp]; return restLook(node, own === undefined && node.role === 'button' ? ownLook(node, bp) : { text: own?.text ?? null, fills: own?.fills ?? [], opacity: own?.opacity ?? 1, edge: edgeOf(own) }, k); };
      const textContent = item.content?.[node.id] ?? node.content;
      const hasSymbol = typeof textContent === 'string' && SYMBOL_RE.test(textContent);
      return { key: keyOf(node.id, k), id: node.id, item: k, menu, hasSymbol, parent, axis, openBox, box: (bp) => (menu || inactiveTab || (k > 0 && inListPanel) ? null : openBox(bp)), look };
    });
  });
  return { targets, switched };
}

/**
 * @pre targets are targetsOf()'s, in its order (an element after the one it lies in and after its previous
 *      siblings); measured is measureIn()'s of one render at bp; open compares the menu panel's nodes open (their
 *      openBox(bp)), else every target's box(bp).
 * @post Returns key => {figma, render, delta, moved, off, ok}. delta is the render's box less Figma's; moved is how
 *       far what places the node moved it: along the axis its parent stacks it on, the far edge of its closest
 *       previous sibling measured there (the start of its parent's box for the first), across it and otherwise the
 *       origin of its closest ancestor measured, nothing at the root. A node Figma has is ok when it renders within
 *       TOLERANCE on every side once moved is taken off its place (off, the largest), so a shift counts in the node
 *       that causes it, and a size change in every container it grows; one Figma has not is ok when it does not
 *       render.
 * @param {Array<Record<string, any>>} targets
 * @param {Record<string, Array<{x: number, y: number, w: number, h: number}>>} measured
 * @param {string} bp
 * @param {boolean} [open]
 * @returns {Record<string, Record<string, any>>}
 */
export function compare(targets, measured, bp, open = false) {
  const nodes = {};
  const still = { x: 0, y: 0 };
  // Per measured key, what its children move with: its own delta, or its closest measured ancestor's.
  const origins = {};
  // Per parent key, the delta of its last measured child in its stack.
  const stacked = {};
  for (const target of targets) {
    const figma = open ? target.openBox(bp) : target.box(bp);
    const box = measured[target.id]?.[target.item] ?? null;
    const render = box && { x: round(box.x), y: round(box.y), w: round(box.w), h: round(box.h) };
    const shown = render !== null && (render.w > 0 || render.h > 0);
    const delta = figma && shown ? { x: round(render.x - figma.x), y: round(render.y - figma.y), w: round(render.w - figma.w), h: round(render.h - figma.h) } : null;
    const origin = origins[target.parent] ?? still;
    const axis = target.axis(bp);
    const before = axis === null ? null : stacked[target.parent] ?? null;
    const moved = delta && {
      x: axis === 'x' && before !== null ? round(before.x + before.w) : origin.x,
      y: axis === 'y' && before !== null ? round(before.y + before.h) : origin.y,
    };
    const off = delta && round(Math.max(Math.abs(delta.x - moved.x), Math.abs(delta.y - moved.y), Math.abs(delta.w), Math.abs(delta.h)));
    const ok = figma === null
      ? !shown
      : shown && (target.hasSymbol
        ? Math.abs(delta.x - moved.x) <= TOLERANCE && Math.abs(delta.y - moved.y) <= TOLERANCE && Math.abs(delta.h) <= TOLERANCE && Math.abs(delta.w) <= TOLERANCE + 4
        : off <= TOLERANCE);
    origins[target.key] = delta ?? origin;
    if (delta && axis !== null) stacked[target.parent] = delta;
    nodes[target.key] = { figma, render: shown ? render : null, delta, moved, off, ok };
  }
  return nodes;
}

/**
 * @pre targets are targetsOf()'s; styles is styleIn()'s of one render at bp; open compares the menu panel's nodes
 *      open (their openBox(bp)), else every target's box(bp).
 * @post Returns key => {checks, ok} for every node Figma shows at bp that the render draws with a size: each check
 *       {prop, figma, render, ok} against LOOK, or {prop, skipped} for what is not compared, ok when every check
 *       compared is. Visibility: the render must not hide a node Figma shows (visibility, an opacity of 0); whether it
 *       renders at all is compare()'s; a layer Figma shows only on a hover must be hidden at rest, and is checked for
 *       nothing else. A text: its colour (the fill's and the layer's alpha composited over white,
 *       then ΔE2000), size, weight, line height (Figma's percent laid out to the pixel) and letter spacing. A
 *       container or shape with one solid fill: its background colour. A container, a shape or an image: its stroke
 *       (each side's width and its colour), its corners' radius and its shadows, where Figma or the render draws
 *       any (edgeChecks()). A button or link, drawn by its style preset, against its instance: its label's colour
 *       and type, and a button's background and edge. Skipped: an icon (its drawing), a text with mixed runs (its
 *       type), an auto line height, a gradient, image or several fills.
 * @param {Array<Record<string, any>>} targets
 * @param {Record<string, Array<Record<string, any> | null>>} styles
 * @param {string} bp
 * @param {boolean} [open]
 * @returns {Record<string, {checks: Array<Record<string, any>>, ok: boolean}>}
 */
export function compareLooks(targets, styles, bp, open = false) {
  const looks = {};
  for (const target of targets) {
    const figma = open ? target.openBox(bp) : target.box(bp);
    const style = styles[target.id]?.[target.item] ?? null;
    if (figma === null || style === null || (style.w <= 0 && style.h <= 0)) continue;
    const look = target.look(bp);
    const opacity = style.opacity === '' ? 1 : Number(style.opacity);
    const hidden = style.visibility === 'hidden' || style.visibility === 'collapse' || opacity <= 0;
    if (look.hoverOnly) {
      looks[target.key] = { checks: [{ prop: 'visibility', figma: 'hidden', render: hidden ? 'hidden' : 'visible', ok: hidden }], ok: hidden };
      continue;
    }
    const backdrop = backdropOf(style);
    const checks = [{ prop: 'visibility', figma: 'visible', render: hidden ? 'hidden' : 'visible', ok: !hidden }];
    if (look.role === 'button') {
      // Its style preset draws it: its label's colour and type, and a button's background and edge, against its
      // instance in Figma. A link's underline is the style's own layer, so a link is compared by its label.
      if (look.text) checks.push(...textChecks(look, style, opacity, backdrop));
      if (look.cms !== 'link') {
        const fill = fillCheck(look, style, opacity, backdrop);
        if (fill !== null) checks.push(fill);
        checks.push(...edgeChecks(look, style, opacity, backdrop));
      }
    } else if (look.role === 'icon') {
      checks.push({ prop: 'colour', skipped: 'an icon: its drawing' });
    } else if (look.text) {
      checks.push(...textChecks(look, style, opacity, backdrop));
    } else if (look.role === 'container' || look.role === 'shape') {
      const fill = fillCheck(look, style, opacity, backdrop);
      if (fill !== null) checks.push(fill);
    }
    if (look.role === 'container' || look.role === 'shape' || look.role === 'image') {
      checks.push(...edgeChecks(look, style, opacity, backdrop));
    }
    looks[target.key] = { checks, ok: checks.every((check) => check.skipped !== undefined || check.ok) };
  }
  return looks;
}

/**
 * @pre read is ringIn()'s of a focused element, with cut, cutIn()'s of it.
 * @post Returns {checks, ok, against?}: its ring against the Brand's (DESIGN-CONTRACT §1, the library's keyboard focus),
 *       or, on an element that draws the band of the media ring a page holds (bandSide()), against that side of the
 *       media ring, a control over a picture's (Registry::MEDIA_RING), against 'media' then. Each check is {prop, brand,
 *       render, ok} or {prop, skipped}, ok when every check compared is. Its style must be the ring's; without one it is
 *       checked for nothing else. Its width within LOOK.strokePx, its offset within it of the Brand's outside or inside
 *       ring (which side fits is Translate's rule) or of the media ring's side its band draws, its colour within
 *       LOOK.deltaE, each corner within LOOK.radiusPx of the rounded box it fills, where it fills one (both clamped to
 *       half its box, as a browser draws them), and nothing cut off it by a box that clips or the screen's side (named
 *       in the check's render). Skipped whole when the page has no Brand ring to read (a render from before the
 *       measure).
 * @param {Record<string, any>} read
 * @returns {{checks: Array<Record<string, any>>, ok: boolean, against?: 'media'}}
 */
export function compareRing({ ring, around, cut, want }) {
  if (want.outside === null || want.inside === null) {
    return { checks: [{ prop: 'ring', skipped: 'no Brand ring on the page' }], ok: true };
  }
  const side = bandSide(ring, want.media);
  const sides = side === null ? [want.outside, want.inside] : [want.media[side]];
  const checks = [{ prop: 'style', brand: sides[0].style, render: ring.style, ok: ring.style === sides[0].style }];
  if (checks[0].ok) {
    const offsets = sides.map((one) => px(one.offset));
    const offset = px(ring.offset);
    const [brand, render] = [parseColor(sides[0].color), parseColor(ring.color)];
    const deltaE = brand === null || render === null ? null : deltaE2000(lab(overWhite(brand)), lab(overWhite(render)));
    checks.push(
      { prop: 'width', brand: px(sides[0].width), render: round(px(ring.width)), ok: Math.abs(px(ring.width) - px(sides[0].width)) <= LOOK.strokePx + 1e-9 },
      { prop: 'offset', brand: offsets.join(' or '), render: round(offset), ok: offsets.some((o) => Math.abs(o - offset) <= LOOK.strokePx + 1e-9) },
      { prop: 'colour', brand: brand === null ? sides[0].color : colourText(brand), render: render === null ? ring.color : colourText(render), deltaE: deltaE === null ? undefined : round(deltaE), ok: deltaE !== null && deltaE <= LOOK.deltaE },
    );
    if (around !== null) {
      const half = Math.min(ring.w, ring.h) / 2;
      const [box, own] = [around, ring.radii].map((list) => list.map((r) => round(Math.min(r, half))));
      checks.push({ prop: 'corners', brand: box.join(' '), render: own.join(' '), ok: box.every((r, k) => Math.abs(r - own[k]) <= LOOK.radiusPx + 1e-9) });
    }
    checks.push({ prop: 'cut', brand: 0, render: cut.by === null ? round(cut.px) : `${round(cut.px)} by ${cut.by}`, ok: cut.px <= LOOK.strokePx + 1e-9 });
  }
  return { checks, ok: checks.every((check) => check.skipped !== undefined || check.ok), ...(side === null ? {} : { against: 'media' }) };
}

// Pre:  ring is ringIn()'s ring; media ringIn()'s want.media, or none (a read from before it)
// Post: returns the side of the media ring, 'outside' or 'inside', whose band (every visible layer of its box shadow)
//       the ring's box shadow draws, each layer within LOOK.shadowPx and LOOK.deltaE; else null. The band is what tells
//       the media ring from the Brand's: a black outline without it is no media ring.
function bandSide(ring, media) {
  const band = (css) => parseShadows(css).filter(visibleLayer);
  const own = band(ring.shadow);
  const same = (a, b) => a.inset === b.inset && ['x', 'y', 'blur', 'spread'].every((k) => Math.abs(a[k] - b[k]) <= LOOK.shadowPx + 1e-9)
    && a.color !== null && b.color !== null && deltaE2000(lab(overWhite(a.color)), lab(overWhite(b.color))) <= LOOK.deltaE;
  for (const side of ['outside', 'inside']) {
    const want = media?.[side] ?? null;
    const layers = want === null ? [] : band(want.shadow);
    if (layers.length > 0 && layers.every((layer) => own.some((mine) => same(layer, mine)))) return side;
  }
  return null;
}

/**
 * @pre looks is compareLooks()'s, or the rings of compareRing().
 * @post Returns {checks, within}: how many checks it compared (skips left out), and how many of them hold.
 * @param {Record<string, {checks: Array<Record<string, any>>}>} looks
 * @returns {{checks: number, within: number}}
 */
export function lookScore(looks) {
  const checks = Object.values(looks).flatMap((look) => look.checks.filter((check) => check.skipped === undefined));
  return { checks: checks.length, within: checks.filter((check) => check.ok).length };
}

// Pre:  style is styleIn()'s (may carry backdrops: closest-first CSS colours, or backdrop: string|{r,g,b})
// Post: returns the composited RGB backdrop behind the element, defaulting to white
function backdropOf(style) {
  let bg = { r: 255, g: 255, b: 255 };
  if (Array.isArray(style?.backdrops) && style.backdrops.length > 0) {
    for (let i = style.backdrops.length - 1; i >= 0; i--) {
      const colour = parseColor(style.backdrops[i]);
      if (colour !== null && colour.a > 0) bg = overBackdrop(colour, bg);
    }
    return bg;
  }
  if (typeof style?.backdrop === 'string') {
    const colour = parseColor(style.backdrop);
    if (colour !== null && colour.a > 0) return overBackdrop(colour, bg);
  } else if (style?.backdrop && typeof style.backdrop.r === 'number') {
    return style.backdrop;
  }
  return bg;
}

// Pre:  look is a text node's (targetsOf()'s look(bp)); style its element's (styleIn()); opacity the element's own; backdrop its composited surface
// Post: returns the checks of its colour and, unless its runs are mixed, of its type
function textChecks({ text, opacity: layer }, style, opacity, backdrop = { r: 255, g: 255, b: 255 }) {
  const color = text.color;
  const checks = [color?.type === 'solid' ? colourCheck('colour', color.hex, (color.opacity ?? 1) * layer, style.color, opacity, backdrop) : { prop: 'colour', skipped: color ? `a ${color.type} fill` : 'no fill' }];
  if (text.mixed) return [...checks, { prop: 'type', skipped: 'mixed runs' }];
  const lineHeight = text.lineHeight;
  return [
    ...checks,
    numberCheck('size', text.sizePx, px(style.fontSize), LOOK.sizePx),
    { prop: 'weight', figma: text.weight, render: Number(style.fontWeight), ok: text.weight === Number(style.fontWeight) },
    !lineHeight || lineHeight.unit === 'auto'
      ? { prop: 'lineHeight', skipped: 'auto' }
      : numberCheck('lineHeight', lineHeight.unit === 'percent' ? Math.round((text.sizePx * lineHeight.value) / 100) : lineHeight.value, style.lineHeight === 'normal' ? null : px(style.lineHeight), LOOK.lineHeightPx),
    numberCheck('letterSpacing', text.letterSpacingPx, style.letterSpacing === 'normal' ? 0 : px(style.letterSpacing), LOOK.letterSpacingPx),
  ];
}

// Pre:  look is a container's or a shape's; style its element's; opacity the element's own; backdrop its composited surface
// Post: returns the check of its one solid fill against its background colour, a skip for a gradient, an image or
//       several fills, or null when Figma fills it with nothing
function fillCheck({ fills, opacity: layer }, style, opacity, backdrop = { r: 255, g: 255, b: 255 }) {
  const visible = fills.filter((fill) => (fill.opacity ?? 1) > 0);
  if (visible.length === 0) return null;
  if (visible.length > 1) return { prop: 'background', skipped: `${visible.length} fills` };
  const [fill] = visible;
  if (fill.type !== 'solid') return { prop: 'background', skipped: `a ${fill.type ?? (fill.stops ? 'gradient' : 'image')} fill` };
  return colourCheck('background', fill.hex, (fill.opacity ?? 1) * layer, style.background, opacity, backdrop);
}

// Pre:  node is a structure node; bp a breakpoint
// Post: returns what Figma draws of the node itself at bp, {text, fills, opacity, edge}: a button's from its instance's
//       own paint and its label's text (its look), any other node's from its text and paint
function ownLook(node, bp) {
  const paint = node.role === 'button' ? node.look?.[bp]?.paint : node.paint?.[bp];
  const text = node.role === 'button' ? node.look?.[bp]?.text : node.text?.[bp];
  return { text: text ?? null, fills: paint?.fills ?? [], opacity: paint?.opacity ?? 1, edge: edgeOf(paint) };
}

// Pre:  paint is a node's paint at a breakpoint (Normalize::paint()), or a list item's look there, or undefined
// Post: returns what Verify compares of its edge: {strokes, widths [t, r, b, l], radius [tl, tr, br, bl], effects}
function edgeOf(paint) {
  return { strokes: paint?.strokes ?? [], widths: paint?.strokeWidths ?? [0, 0, 0, 0], radius: paint?.radius ?? [0, 0, 0, 0], effects: paint?.effects ?? [] };
}

// Pre:  look is a container's, a shape's or an image's (with its edge, edgeOf()); style its element's (styleIn());
//       opacity the element's own
// Post: returns the checks of its stroke, its radius and its shadows, each only where Figma or the render draws one:
//       the stroke's width per side, drawn on the same sides, and its colour (the top visible solid stroke, as Translate draws one; a
//       gradient or image stroke skipped, and a translucent one's colour, which the borders draw opaque), each
//       corner's radius (both clamped to half the element's box, as each tool draws it; only on an element that
//       paints, where a radius shows), and the shadows, drop and inner, each by its offsets, blur, spread and colour
function edgeChecks(look, style, opacity, backdrop = { r: 255, g: 255, b: 255 }) {
  const edge = look.edge ?? edgeOf(undefined);
  const checks = [];
  const strokes = edge.strokes.filter((stroke) => (stroke.opacity ?? 1) > 0);
  const top = strokes[strokes.length - 1] ?? null;
  const widths = top === null ? [0, 0, 0, 0] : edge.widths;
  const drawn = renderStroke(style);
  if (widths.some((w) => w > 0) || drawn.some((side) => side.width > 0)) {
    if (top !== null && top.type !== 'solid') {
      checks.push({ prop: 'stroke', skipped: `a ${top.type} stroke` });
    } else {
      // A side one draws and the other does not is off at any width; a drawn side, within strokePx.
      const sides = widths.map((w, k) => ({ ok: (w > 0) === (drawn[k].width > 0) && Math.abs(w - drawn[k].width) <= LOOK.strokePx + 1e-9, figma: w, render: round(drawn[k].width) }));
      const topAlpha = top === null ? 1 : (top.opacity ?? 1);
      const colour = top === null
        ? null
        : drawn.filter((side) => side.width > 0)
          .filter((side) => topAlpha >= 0.995 || (parseColor(side.color)?.a ?? 1) < 0.995)
          .map((side) => colourCheck('stroke', top.hex, topAlpha, side.color, 1, backdrop))
          .find((check) => !check.ok) ?? null;
      const text = (ws, hex) => `${ws.join(' ')}${hex ? ` ${hex}` : ''}`;
      checks.push({ prop: 'stroke', figma: text(sides.map((side) => side.figma), top?.hex ?? null), render: text(sides.map((side) => side.render), drawn.find((side) => side.width > 0)?.color ?? null), ok: sides.every((side) => side.ok) && colour === null });
    }
  }
  const paints = look.fills.some((fill) => (fill.opacity ?? 1) > 0) || strokes.length > 0 || edge.effects.length > 0 || look.role === 'image';
  const half = Math.min(style.w, style.h) / 2;
  const corners = (list) => list.map((r) => round(Math.min(Number(r) || 0, half)));
  // An ellipse is round whatever its corners say, as Figma draws it.
  const [want, got] = [corners(look.shape === 'ellipse' ? [Infinity, Infinity, Infinity, Infinity] : edge.radius), corners(style.radii ?? [0, 0, 0, 0])];
  if (paints && (want.some((r) => r > 0) || got.some((r) => r > 0))) {
    checks.push({ prop: 'radius', figma: want.join(' '), render: got.join(' '), ok: want.every((r, k) => Math.abs(r - got[k]) <= LOOK.radiusPx + 1e-9) });
  }
  const figmaShadows = edge.effects.filter((effect) => (effect.type === 'shadow' || effect.type === 'innerShadow') && (effect.opacity ?? 1) > 0).map((effect) => ({ inset: effect.type === 'innerShadow', x: effect.x, y: effect.y, blur: effect.blur, spread: effect.spread ?? 0, color: { ...hexRgb(effect.hex), a: (effect.opacity ?? 1) * look.opacity } }));
  const renderShadows = parseShadows(style.boxShadow).filter((layer) => visibleLayer(layer) && !strokeLayer(layer));
  if (figmaShadows.length > 0 || renderShadows.length > 0) {
    const order = (a, b) => Number(a.inset) - Number(b.inset) || a.y - b.y || a.x - b.x || a.blur - b.blur;
    const [want2, got2] = [[...figmaShadows].sort(order), [...renderShadows].sort(order)];
    const same = (a, b) => a.inset === b.inset && ['x', 'y', 'blur', 'spread'].every((k) => Math.abs(a[k] - b[k]) <= LOOK.shadowPx + 1e-9)
      && b.color !== null && deltaE2000(lab(overWhite(a.color)), lab(overWhite({ ...b.color, a: b.color.a * opacity }))) <= LOOK.deltaE;
    const text = (list) => list.map((l) => `${l.inset ? 'inset ' : ''}${round(l.x)} ${round(l.y)} ${round(l.blur)} ${round(l.spread)}${l.color ? ` ${colourText(l.color)}` : ''}`).join(', ') || 'none';
    checks.push({ prop: 'shadow', figma: text(want2), render: text(got2), ok: want2.length === got2.length && want2.every((a, k) => same(a, got2[k])) });
  }
  return checks;
}

// A box-shadow layer the stroke group draws (P14): inset, no blur or spread, offset along one axis.
const strokeLayer = (layer) => layer.inset && layer.blur === 0 && layer.spread === 0 && (layer.x === 0) !== (layer.y === 0);

// Whether a box-shadow layer draws anything: Tailwind composes box-shadow of every shadow and ring variable, the
// unset ones a transparent layer of no size.
const visibleLayer = (layer) => layer.color === null || layer.color.a > 0;

// Pre:  style is styleIn()'s
// Post: returns the stroke the element draws on each side [t, r, b, l], {width, color}: its borders, else its outline
//       (on every side), else the stroke group's inset layers of its box shadow, as Paint::strokeMode() writes a
//       stroke one of those three ways
function renderStroke(style) {
  const borders = (style.borderWidths ?? [0, 0, 0, 0]).map((w, k) => ({ width: px(w) || 0, color: (style.borderColors ?? [])[k] ?? null }));
  if (borders.some((side) => side.width > 0)) return borders;
  const outline = px(style.outlineWidth) || 0;
  if (outline > 0 && style.outlineStyle !== 'none') return [0, 1, 2, 3].map(() => ({ width: outline, color: style.outlineColor }));
  const sides = [0, 1, 2, 3].map(() => ({ width: 0, color: null }));
  for (const layer of parseShadows(style.boxShadow).filter((one) => visibleLayer(one) && strokeLayer(one))) {
    const k = layer.y > 0 ? 0 : layer.x < 0 ? 1 : layer.y < 0 ? 2 : 3;
    sides[k] = { width: Math.abs(layer.x || layer.y), color: layer.css };
  }
  return sides;
}

/**
 * @pre css is a computed box-shadow: none, or layers of a colour, two to four lengths and an optional inset.
 * @post Returns its layers in order, {inset, x, y, blur, spread, color, css}: color as parseColor()'s (null when it
 *       reads none), css the layer's colour as written (balanced parentheses supported for nested functions such as color-mix()).
 * @param {string | undefined} css
 * @returns {Array<{inset: boolean, x: number, y: number, blur: number, spread: number, color: {r: number, g: number, b: number, a: number} | null, css: string | null}>}
 */
export function parseShadows(css) {
  const value = String(css ?? 'none').trim();
  if (value === '' || value === 'none') return [];
  const layers = [];
  let depth = 0;
  let start = 0;
  for (let i = 0; i <= value.length; i++) {
    const ch = value[i];
    if (ch === '(') depth++;
    else if (ch === ')') depth--;
    if (i === value.length || (ch === ',' && depth === 0)) {
      layers.push(value.slice(start, i).trim());
      start = i + 1;
    }
  }
  const extractColor = (layer) => {
    const fn = layer.match(/[a-z-]+\(/i);
    if (fn && fn.index !== undefined) {
      let d = 0;
      for (let i = fn.index + fn[0].length - 1; i < layer.length; i++) {
        if (layer[i] === '(') d++;
        else if (layer[i] === ')') {
          d--;
          if (d === 0) return layer.slice(fn.index, i + 1);
        }
      }
    }
    return layer.match(/#[0-9a-f]{3,8}\b|transparent/i)?.[0] ?? null;
  };
  return layers.map((layer) => {
    const css = extractColor(layer);
    const rest = css === null ? layer : layer.replace(css, ' ');
    const [x = 0, y = 0, blur = 0, spread = 0] = (rest.match(/-?[\d.]+(?:px)?/g) ?? []).map((n) => Number.parseFloat(n));
    return { inset: /\binset\b/.test(rest), x, y, blur, spread, color: css === null ? null : parseColor(css), css };
  });
}

// Pre:  figma and render are lengths in px, render null when the render has none (normal); within the threshold
// Post: returns the check, ok when they differ by no more than within
function numberCheck(prop, figma, render, within) {
  return { prop, figma: round(figma), render: render === null ? 'normal' : round(render), ok: render !== null && Math.abs(render - figma) <= within + 1e-9 };
}

// Pre:  hex and alpha are Figma's colour; css the render's computed colour; opacity the element's own; backdrop the RGB surface behind it (default white)
// Post: returns the check of both composited over backdrop, by ΔE2000 (LOOK.deltaE)
export function colourCheck(prop, hex, alpha, css, opacity, backdrop = { r: 255, g: 255, b: 255 }) {
  const want = { ...hexRgb(hex), a: alpha };
  const got = parseColor(css);
  if (got === null) return { prop, figma: colourText(want), render: String(css), ok: false };
  got.a *= opacity;
  const deltaE = deltaE2000(lab(overBackdrop(want, backdrop)), lab(overBackdrop(got, backdrop)));
  return { prop, figma: colourText(want), render: colourText(got), deltaE: round(deltaE), ok: deltaE <= LOOK.deltaE };
}

const px = (value) => Number.parseFloat(String(value));

const hexRgb = (hex) => ({ r: Number.parseInt(hex.slice(1, 3), 16), g: Number.parseInt(hex.slice(3, 5), 16), b: Number.parseInt(hex.slice(5, 7), 16) });

const overBackdrop = ({ r, g, b, a }, bg) => ({ r: r * a + bg.r * (1 - a), g: g * a + bg.g * (1 - a), b: b * a + bg.b * (1 - a) });

const overWhite = (colour) => overBackdrop(colour, { r: 255, g: 255, b: 255 });

const colourText = ({ r, g, b, a }) => `#${[r, g, b].map((c) => Math.round(c).toString(16).padStart(2, '0')).join('')}${a < 0.995 ? ` ${Math.round(a * 100)}%` : ''}`;

const hslRgb = (hDeg, s, l) => {
  const h = ((hDeg % 360) + 360) % 360 / 60;
  const c = (1 - Math.abs(2 * l - 1)) * s;
  const x = c * (1 - Math.abs((h % 2) - 1));
  const [r1, g1, b1] = h < 1 ? [c, x, 0] : h < 2 ? [x, c, 0] : h < 3 ? [0, c, x] : h < 4 ? [0, x, c] : h < 5 ? [x, 0, c] : [c, 0, x];
  const m = l - c / 2;
  return { r: Math.round((r1 + m) * 255), g: Math.round((g1 + m) * 255), b: Math.round((b1 + m) * 255) };
};

const labRgb = (L, a, b) => {
  const fy = (L + 16) / 116;
  const fx = a / 500 + fy;
  const fz = fy - b / 200;
  const inv = (t) => (t ** 3 > 0.008856 ? t ** 3 : (t - 16 / 116) / 7.787);
  const X = 0.95047 * inv(fx);
  const Y = 1.0 * inv(fy);
  const Z = 1.08883 * inv(fz);
  const toSrgb = (v) => Math.max(0, Math.min(255, Math.round((v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055) * 255)));
  return {
    r: toSrgb(3.2406 * X - 1.5372 * Y - 0.4986 * Z),
    g: toSrgb(-0.9689 * X + 1.8758 * Y + 0.0415 * Z),
    b: toSrgb(0.0557 * X - 0.2040 * Y + 1.0570 * Z),
  };
};

const displayP3ToSrgb = (r, g, b) => {
  const lin = (c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
  const lr = lin(r), lg = lin(g), lb = lin(b);
  const toSrgb = (v) => Math.max(0, Math.min(255, Math.round((v <= 0.0031308 ? 12.92 * v : 1.055 * v ** (1 / 2.4) - 0.055) * 255)));
  return {
    r: toSrgb(1.2249401 * lr - 0.2249402 * lg),
    g: toSrgb(-0.0420569 * lr + 1.0420571 * lg),
    b: toSrgb(-0.0196376 * lr - 0.0786361 * lg + 1.0982735 * lb),
  };
};

/**
 * @pre css is a computed CSS colour: hex (#rgb/#rgba/#rrggbb/#rrggbbaa), rgb()/rgba(), hsl()/hsla(),
 *      color(srgb|display-p3 …), oklch(), oklab(), lab(), lch() or transparent.
 * @post Returns {r, g, b, a}, channels 0–255 and alpha 0–1 (CSS Color 4 `none` treated as 0), or null for another space.
 * @param {string} css
 * @returns {{r: number, g: number, b: number, a: number} | null}
 */
export function parseColor(css) {
  const value = String(css).trim().toLowerCase();
  if (value === 'transparent') return { r: 0, g: 0, b: 0, a: 0 };
  const shortHex = value.match(/^#([0-9a-f]{3})([0-9a-f])?$/);
  if (shortHex) {
    const exp = shortHex[1].split('').map((c) => c + c).join('');
    return { ...hexRgb(`#${exp}`), a: shortHex[2] ? Number.parseInt(shortHex[2] + shortHex[2], 16) / 255 : 1 };
  }
  const hex = value.match(/^#([0-9a-f]{6})([0-9a-f]{2})?$/);
  if (hex) return { ...hexRgb(`#${hex[1]}`), a: hex[2] ? Number.parseInt(hex[2], 16) / 255 : 1 };
  const call = value.match(/^([a-z]+)\((.*)\)$/);
  if (!call) return null;
  const [name, rawBody] = [call[1], call[2].trim()];
  const isP3 = name === 'color' && rawBody.startsWith('display-p3 ');
  const isSrgb = name === 'color' && rawBody.startsWith('srgb ');
  const body = (isP3 || isSrgb) ? rawBody.replace(/^(?:display-p3|srgb)\s+/, '') : rawBody;
  const parts = body.split(/[\s,/]+/).filter(Boolean);
  const number = (part, scale) => (part === 'none' || part === undefined ? 0 : (part.endsWith('%') ? (Number.parseFloat(part) / 100) * scale : Number.parseFloat(part)));
  const angle = (part) => (part === 'none' || part === undefined ? 0 : Number.parseFloat(part));
  const alpha = parts[3] === undefined ? 1 : number(parts[3], 1);
  if (name === 'rgb' || name === 'rgba') return { r: number(parts[0], 255), g: number(parts[1], 255), b: number(parts[2], 255), a: alpha };
  if (name === 'hsl' || name === 'hsla') return { ...hslRgb(angle(parts[0]), number(parts[1], 100) / 100, number(parts[2], 100) / 100), a: alpha };
  if (isSrgb) return { r: number(parts[0], 1) * 255, g: number(parts[1], 1) * 255, b: number(parts[2], 1) * 255, a: alpha };
  if (isP3) return { ...displayP3ToSrgb(number(parts[0], 1), number(parts[1], 1), number(parts[2], 1)), a: alpha };
  if (name === 'lab' || name === 'lch') {
    const L = number(parts[0], 100);
    const [a, b] = name === 'lab'
      ? [number(parts[1], 125), number(parts[2], 125)]
      : [number(parts[1], 150) * Math.cos((angle(parts[2]) * Math.PI) / 180), number(parts[1], 150) * Math.sin((angle(parts[2]) * Math.PI) / 180)];
    return { ...labRgb(L, a, b), a: alpha };
  }
  if (name === 'oklch' || name === 'oklab') {
    const l = number(parts[0], 1);
    const [a, b] = name === 'oklab'
      ? [number(parts[1], 0.4), number(parts[2], 0.4)]
      : [number(parts[1], 0.4) * Math.cos((angle(parts[2]) * Math.PI) / 180), number(parts[1], 0.4) * Math.sin((angle(parts[2]) * Math.PI) / 180)];
    return { ...oklabRgb(l, a, b), a: alpha };
  }
  return null;
}

// Pre:  l, a, b are an OKLab colour
// Post: returns its sRGB channels, 0–255, clamped (Björn Ottosson's matrices)
function oklabRgb(l, a, b) {
  const lms = [l + 0.3963377774 * a + 0.2158037573 * b, l - 0.1055613458 * a - 0.0638541728 * b, l - 0.0894841775 * a - 1.291485548 * b].map((v) => v ** 3);
  const linear = [
    4.0767416621 * lms[0] - 3.3077115913 * lms[1] + 0.2309699292 * lms[2],
    -1.2684380046 * lms[0] + 2.6097574011 * lms[1] - 0.3413193965 * lms[2],
    -0.0041960863 * lms[0] - 0.7034186147 * lms[1] + 1.707614701 * lms[2],
  ];
  const [r, g, bl] = linear.map((c) => 255 * Math.min(1, Math.max(0, c <= 0.0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) - 0.055)));
  return { r, g, b: bl };
}

// Pre:  {r, g, b} are sRGB channels, 0–255
// Post: returns the colour in CIELAB, under D65
function lab({ r, g, b }) {
  const linear = (c) => { const v = c / 255; return v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; };
  const [lr, lg, lb] = [linear(r), linear(g), linear(b)];
  const f = (t) => (t > 216 / 24389 ? Math.cbrt(t) : ((24389 / 27) * t + 16) / 116);
  const x = f((0.4124564 * lr + 0.3575761 * lg + 0.1804375 * lb) / 0.95047);
  const y = f(0.2126729 * lr + 0.7151522 * lg + 0.072175 * lb);
  const z = f((0.0193339 * lr + 0.119192 * lg + 0.9503041 * lb) / 1.08883);
  return [116 * y - 16, 500 * (x - y), 200 * (y - z)];
}

/**
 * @pre lab1 and lab2 are CIELAB colours, [L, a, b].
 * @post Returns their CIEDE2000 difference (Sharma, Wu and Dalal, 2005).
 * @param {number[]} lab1
 * @param {number[]} lab2
 * @returns {number}
 */
export function deltaE2000([l1, a1, b1], [l2, a2, b2]) {
  const deg = Math.PI / 180;
  const chroma = (Math.hypot(a1, b1) + Math.hypot(a2, b2)) / 2;
  const g = 0.5 * (1 - Math.sqrt(chroma ** 7 / (chroma ** 7 + 25 ** 7)));
  const [a1p, a2p] = [(1 + g) * a1, (1 + g) * a2];
  const [c1, c2] = [Math.hypot(a1p, b1), Math.hypot(a2p, b2)];
  const hue = (b, a) => (a === 0 && b === 0 ? 0 : (Math.atan2(b, a) / deg + 360) % 360);
  const [h1, h2] = [hue(b1, a1p), hue(b2, a2p)];
  let dh = 0;
  if (c1 * c2 !== 0) dh = h2 - h1 > 180 ? h2 - h1 - 360 : h2 - h1 < -180 ? h2 - h1 + 360 : h2 - h1;
  const dH = 2 * Math.sqrt(c1 * c2) * Math.sin((dh / 2) * deg);
  const [lm, cm] = [(l1 + l2) / 2, (c1 + c2) / 2];
  let hm = h1 + h2;
  if (c1 * c2 !== 0) hm = Math.abs(h1 - h2) <= 180 ? hm / 2 : hm < 360 ? (hm + 360) / 2 : (hm - 360) / 2;
  const t = 1 - 0.17 * Math.cos((hm - 30) * deg) + 0.24 * Math.cos(2 * hm * deg) + 0.32 * Math.cos((3 * hm + 6) * deg) - 0.2 * Math.cos((4 * hm - 63) * deg);
  const rotation = -Math.sin(60 * Math.exp(-(((hm - 275) / 25) ** 2)) * deg) * 2 * Math.sqrt(cm ** 7 / (cm ** 7 + 25 ** 7));
  const sl = 1 + (0.015 * (lm - 50) ** 2) / Math.sqrt(20 + (lm - 50) ** 2);
  const sc = 1 + 0.045 * cm;
  const sh = 1 + 0.015 * cm * t;
  const [dl, dc] = [(l2 - l1) / sl, (c2 - c1) / sc];
  return Math.sqrt(dl ** 2 + dc ** 2 + (dH / sh) ** 2 + rotation * dc * (dH / sh));
}

/**
 * @pre widths holds every version's design width (widthsOf()).
 * @post Returns, per breakpoint, its range ends that are not its design width: from RANGE_FROM to the next
 *       version's first width less one, the widest version's up to RANGE_WIDEST.
 * @param {Record<string, number>} widths
 * @returns {Record<string, number[]>}
 */
export function rangeWidths(widths) {
  const order = Object.keys(widths).sort((a, b) => (RANGE_FROM[a] ?? 0) - (RANGE_FROM[b] ?? 0));
  return Object.fromEntries(order.map((bp, i) => {
    const from = i === 0 ? RANGE_FROM.base : RANGE_FROM[bp] ?? widths[bp];
    const to = i === order.length - 1 ? Math.max(RANGE_WIDEST, widths[bp]) : (RANGE_FROM[order[i + 1]] ?? widths[order[i + 1]]) - 1;
    return [bp, [...new Set([from, to])].filter((w) => w !== widths[bp])];
  }));
}

/**
 * @pre node is a structure node (or undefined); byId the structure's nodes by id; bp a breakpoint of its version.
 * @post Returns whether Figma declares it filling the width of the column it is in at bp, up to no maximum: its
 *       sides then stay where its parent's are at every width of the range (an absolute layer is out of the flow).
 * @param {Record<string, any> | undefined} node
 * @param {Record<string, Record<string, any>>} byId
 * @param {string} bp
 * @returns {boolean}
 */
function fillsAcross(node, byId, bp) {
  const parent = byId[node?.parent];
  const size = node?.size?.[bp];
  return size?.h?.sizing === 'fill' && (size.maxWidth ?? null) === null && !node.position?.[bp] && parent?.layout?.[bp]?.mode === 'flex' && parent.layout[bp].direction === 'column';
}

/**
 * @pre design and at are layoutIn() of one render at bp's design width and at width, in its range; byId the
 *      structure's nodes by id.
 * @post Returns what goes wrong at width that does not at the design width: the page scrolling sideways (overflow,
 *       by how much), a node leaving the parent it lies within (escape), two siblings that come to overlap
 *       (collision), and a node Figma declares filling its column's width whose sides move away from the column's
 *       (detach), each by its largest overshoot in px.
 * @param {Record<string, Record<string, any>>} byId
 * @param {{scroll: number, nodes: Array<Record<string, any>>}} design
 * @param {{scroll: number, nodes: Array<Record<string, any>>}} at
 * @param {number} width
 * @param {string} bp
 * @returns {Array<Record<string, any>>}
 */
export function rangeProblems(byId, design, at, width, bp) {
  const inside = (c, p) => Math.max(p.l - c.l, c.r - p.r, p.t - c.t, c.b - p.b, 0);
  const overlap = (a, b) => Math.min(Math.min(a.r, b.r) - Math.max(a.l, b.l), Math.min(a.b, b.b) - Math.max(a.t, b.t));
  const sides = (c, p) => [c.l - p.l, p.r - c.r];
  const problems = [];
  if (at.scroll > width + 1) problems.push({ kind: 'overflow', by: round(at.scroll - width) });
  const siblings = new Map();
  at.nodes.forEach((node, i) => {
    const before = design.nodes[i];
    if (node.parent === null || node.box === null || before?.box == null) return;
    (siblings.get(node.parent) ?? siblings.set(node.parent, []).get(node.parent)).push(i);
    const parent = at.nodes[node.parent].box;
    const parentBefore = design.nodes[node.parent].box;
    if (parent !== null && parentBefore !== null && inside(before.box, parentBefore) <= 1 && inside(node.box, parent) > 2) {
      problems.push({ kind: 'escape', node: node.id, parent: at.nodes[node.parent].id, by: round(inside(node.box, parent)) });
    }
    if (parent !== null && parentBefore !== null && at.nodes[node.parent].id === byId[node.id]?.parent && fillsAcross(byId[node.id], byId, bp)) {
      const [l, r] = sides(node.box, parent);
      const [l0, r0] = sides(before.box, parentBefore);
      const drift = Math.max(Math.abs(l - l0), Math.abs(r - r0));
      if (drift > 2) problems.push({ kind: 'detach', node: node.id, parent: at.nodes[node.parent].id, by: round(drift) });
    }
  });
  for (const group of siblings.values()) {
    for (let a = 0; a < group.length; a++) {
      for (let b = a + 1; b < group.length; b++) {
        const [i, j] = [group[a], group[b]];
        if (overlap(design.nodes[i].box, design.nodes[j].box) <= 1 && overlap(at.nodes[i].box, at.nodes[j].box) > 2) {
          problems.push({ kind: 'collision', node: at.nodes[i].id, with: at.nodes[j].id, by: round(overlap(at.nodes[i].box, at.nodes[j].box)) });
        }
      }
    }
  }
  return problems;
}

/**
 * @pre doc has loaded a render, and may just have changed its state or its width.
 * @post Resolves once that change is drawn, the fonts are loaded, every image is loaded and decoded (a lazy one loaded
 *       at once, wherever it lies: a shot of a tall component can be taken before an image below the first screen
 *       paints) and every finite animation and transition the document's clock runs is over, however long it runs; an
 *       endless one (a marquee) is not waited for, nor one the scroll drives (a motion With the scroll), which stands
 *       where the scroll leaves it. An image that fails to load is not waited for again. Self-contained.
 * @param {Document} [doc]
 * @returns {Promise<void>}
 */
export async function settleIn(doc = document) {
  const view = doc.defaultView;
  // Two frames, so the state change has been styled and its transitions exist before they are collected.
  await new Promise((resolve) => view.requestAnimationFrame(() => view.requestAnimationFrame(resolve)));
  await doc.fonts.ready;
  await Promise.all([...doc.images].map(async (image) => {
    image.loading = 'eager';
    if (!image.complete) {
      await new Promise((resolve) => ['load', 'error'].map((type) => image.addEventListener(type, resolve, { once: true })));
    }
    if (image.naturalWidth > 0) {
      await image.decode().catch(() => null);
    }
  }));
  // A scroll-driven animation finishes only when the page scrolls past its element, which a measuring frame never does;
  // its times are a share of the scroll range, so only the document's timeline says the clock runs it.
  const clocked = (a) => a.timeline instanceof view.DocumentTimeline && Number.isFinite(a.effect?.getComputedTiming().endTime);
  await Promise.all(doc.getAnimations().filter(clocked).map((a) => a.finished.catch(() => null)));
}

/**
 * @pre doc has settled (settleIn()).
 * @post Returns what the render asked for and did not load, which would draw its text in a fallback font: every font
 *       face whose load failed (document.fonts.ready resolves after a failed load too), and every family the page
 *       declares (<meta name="fl-fonts">, BrandFonts::declaration()) that has no face at all. A font stylesheet that
 *       fails leaves no face, and a page cannot see that it failed: Chromium gives it a sheet all the same, and its
 *       timing reads as a cross-origin one that loaded. A face no text asked for stays unloaded and is not reported,
 *       nor is a family a page without the declaration uses. Empty when everything loaded. Self-contained.
 * @param {Document} [doc]
 * @returns {Array<{family: string, weight: string|null, style: string|null}>}
 */
export function unloadedIn(doc = document) {
  const name = (family) => family.replace(/^["']|["']$/g, '');
  const faces = [...doc.fonts];
  const declared = JSON.parse(doc.querySelector('meta[name="fl-fonts"]')?.getAttribute('content') ?? '[]');
  const known = new Set(faces.map((face) => name(face.family).toLowerCase()));
  return [
    ...faces.filter((face) => face.status === 'error').map((face) => ({ family: name(face.family), weight: face.weight, style: face.style })),
    ...declared.filter((family) => !known.has(family.toLowerCase())).map((family) => ({ family, weight: null, style: null })),
  ];
}

/**
 * @pre unloaded is unloadedIn()'s, not empty; requests are the font and stylesheet requests the host saw fail, each
 *      {url, reason} (a network error's text, or «HTTP <status>»), or none where the host cannot see them (the CP).
 * @post Returns the one text Verify, the bench and «Check automatically» give for it: the render was not measured and
 *       why, what did not load (each face, each family left with no face, then each failed request and its reason),
 *       and what to do. A failed load is the machine's or the Brand's font URL's, never a fidelity finding.
 * @param {Array<{family: string, weight: string|null, style: string|null}>} unloaded
 * @param {Array<{url: string, reason: string}>} [requests]
 * @returns {string}
 */
export function unloadedMessage(unloaded, requests = []) {
  const what = [
    ...unloaded.map((entry) => (entry.weight === null ? `${entry.family}, which has no font face: its stylesheet did not load` : `${entry.family} ${entry.weight} ${entry.style}`)),
    ...requests.map((request) => `${request.url} (${request.reason})`),
  ];
  return `The render's fonts did not load, so it was not measured: its text would draw in a fallback font and read as a regression. Did not load: ${what.join('; ')}. Check the network or the Brand's font URLs, then measure again.`;
}

/**
 * @pre error is what opening a render's page threw (a navigation's timeout or failure).
 * @post Returns why the render was not measured, with the error's first line: a page's load waits for its stylesheets
 *       and fonts, so one that does not load is most likely one of them stalled on the network, not the import.
 * @param {unknown} error
 * @returns {string}
 */
export function notLoadedMessage(error) {
  const reason = String(error instanceof Error ? error.message : error).split('\n')[0].replace(/\.+$/, '');
  return `The render did not load, so it was not measured: ${reason}. A page waits for its stylesheets and fonts, so one of them most likely stalled on the network. Check the network or the Brand's font URLs, then measure again.`;
}

/**
 * @pre doc shows a render; ids are its structure's node ids.
 * @post Hides, with one style rule, every element whose data-fl-node is neither a structure node nor an element Build
 *       writes for one, named '<node>.<part>' (a drawing, a list, a video's controls, a background image: Translate's
 *       parts, docs/figma/CONTRACTS.md §4): what the build added after the import (a form's place,
 *       docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md §2), which Figma never drew, so it neither shows nor moves what
 *       Figma did. Returns the hidden node ids. Self-contained.
 * @param {string[]} ids
 * @param {Document} [doc]
 * @returns {string[]}
 */
export function hideAdded(ids, doc = document) {
  const known = new Set(ids);
  const drawn = (id) => known.has(id) || [...id.matchAll(/\./g)].some((dot) => known.has(id.slice(0, dot.index)));
  const added = [...new Set([...doc.querySelectorAll('[data-fl-node]')].map((el) => el.getAttribute('data-fl-node') ?? ''))].filter((id) => !drawn(id));
  if (added.length > 0) {
    const style = doc.createElement('style');
    style.textContent = added.map((id) => `[data-fl-node="${CSS.escape(id)}"]`).join(',') + '{display:none!important}';
    doc.head.append(style);
  }
  return added;
}

/**
 * @pre doc shows a render at one width; root selects its root element; switched is targetsOf()'s.
 * @post Returns node id => the boxes of its elements in document order, relative to the root (a zero box when
 *       hidden); a switched node's one per item of its list, in the item's order, a zero box where the item does
 *       not render it. Self-contained.
 * @param {{root: string, switched: Record<string, string>}} args
 * @param {Document} [doc]
 * @returns {Record<string, Array<{x: number, y: number, w: number, h: number}>>}
 */
export function measureIn({ root, switched }, doc = document) {
  const rootEl = doc.querySelector(root);
  if (!rootEl) return {};
  const origin = rootEl.getBoundingClientRect();
  const box = (element) => { const r = element.getBoundingClientRect(); return { x: r.x - origin.x, y: r.y - origin.y, w: r.width, h: r.height }; };
  const boxes = {};
  for (const element of doc.querySelectorAll('[data-fl-node]')) {
    const id = element.getAttribute('data-fl-node');
    if (!(id in switched)) (boxes[id] ??= []).push(box(element));
  }
  for (const [id, template] of Object.entries(switched)) {
    boxes[id] = [...doc.querySelectorAll(`[data-fl-node="${template}"]`)].map((item) => { const element = item.querySelector(`[data-fl-node="${id}"]`); return element ? box(element) : { x: 0, y: 0, w: 0, h: 0 }; });
  }
  return boxes;
}

/**
 * @pre doc shows a render at one width; switched is targetsOf()'s.
 * @post Returns node id => what each of its elements computes, in document order (as measureIn()'s boxes): {w, h,
 *       color, background, fontSize, fontWeight, lineHeight, letterSpacing, visibility, opacity, borderWidths and
 *       borderColors [t, r, b, l], outlineWidth, outlineColor, outlineStyle, boxShadow, radii [tl, tr, br, bl] in px},
 *       as getComputedStyle gives them; a switched node's one per item of its list, null where the item does not
 *       render it. Self-contained.
 * @param {{switched: Record<string, string>}} args
 * @param {Document} [doc]
 * @returns {Record<string, Array<Record<string, any> | null>>}
 */
export function styleIn({ switched }, doc = document) {
  const view = doc.defaultView;
  const read = (element) => {
    const s = view.getComputedStyle(element);
    const r = element.getBoundingClientRect();
    const backdrops = [];
    for (let at = element.parentElement; at !== null && at !== doc.documentElement; at = at.parentElement) {
      const bg = view.getComputedStyle(at).backgroundColor;
      if (bg !== '' && bg !== 'transparent' && bg !== 'rgba(0, 0, 0, 0)') {
        backdrops.push(bg);
      }
    }
    return {
      w: r.width, h: r.height, color: s.color, background: s.backgroundColor, backdrops, fontSize: s.fontSize, fontWeight: s.fontWeight, lineHeight: s.lineHeight, letterSpacing: s.letterSpacing, visibility: s.visibility, opacity: s.opacity,
      borderWidths: [s.borderTopWidth, s.borderRightWidth, s.borderBottomWidth, s.borderLeftWidth], borderColors: [s.borderTopColor, s.borderRightColor, s.borderBottomColor, s.borderLeftColor],
      outlineWidth: s.outlineWidth, outlineColor: s.outlineColor, outlineStyle: s.outlineStyle, boxShadow: s.boxShadow,
      radii: [s.borderTopLeftRadius, s.borderTopRightRadius, s.borderBottomRightRadius, s.borderBottomLeftRadius].map((v) => Number.parseFloat(v) || 0),
    };
  };
  const styles = {};
  for (const element of doc.querySelectorAll('[data-fl-node]')) {
    const id = element.getAttribute('data-fl-node');
    if (!(id in switched)) (styles[id] ??= []).push(read(element));
  }
  for (const [id, template] of Object.entries(switched)) {
    styles[id] = [...doc.querySelectorAll(`[data-fl-node="${template}"]`)].map((item) => { const element = item.querySelector(`[data-fl-node="${id}"]`); return element ? read(element) : null; });
  }
  return styles;
}

/**
 * @pre doc shows a render; root selects its root element.
 * @post Returns the elements of root a visitor reaches with Tab, the root itself included, in the HTML focus order:
 *       those with a positive tabindex, ascending (document order between equals), then those at 0 in document order.
 *       An element counts when its tag or a tabindex makes it focusable, its tabIndex is 0 or more, and it is not
 *       disabled, not inside an inert box, renders and is visible: «Check automatically» walks these, since a page
 *       cannot press Tab in its frame. Self-contained.
 * @param {{root: string}} args
 * @param {Document} [doc]
 * @returns {Element[]}
 */
export function focusablesIn({ root }, doc = document) {
  const FOCUSABLE = 'a[href], area[href], button, input:not([type="hidden"]), select, textarea, summary, iframe, [contenteditable]:not([contenteditable="false"]), [tabindex], audio[controls], video[controls]';
  const top = doc.querySelector(root);
  if (top === null) return [];
  const view = doc.defaultView;
  const reached = (el) => el.tabIndex >= 0 && !el.matches(':disabled') && el.closest('[inert]') === null && el.getClientRects().length > 0 && view.getComputedStyle(el).visibility === 'visible';
  const all = [...(top.matches(FOCUSABLE) ? [top] : []), ...top.querySelectorAll(FOCUSABLE)].filter(reached);
  return [...all.filter((el) => el.tabIndex > 0).sort((a, b) => a.tabIndex - b.tabIndex), ...all.filter((el) => el.tabIndex === 0)];
}

/**
 * @pre element is in a document.
 * @post Moves the focus to element as a keyboard does, scrolling it into view: what had the focus blurred first, then
 *       focus() with FocusOptions.focusVisible, which shows the keyboard's look (:focus-visible) whatever the page's
 *       history. A plain focus() shows it or not by that history: none of Chromium, Firefox and WebKit shows it after a
 *       mouse click focused an element of the same document. Returns 'shown' when element has the focus and the
 *       keyboard's look, 'refused' when it took no focus, else 'plain': the browser does not know focusVisible (read
 *       through the option's getter, which only a browser that implements it reads), or it shows no keyboard look.
 *       Self-contained.
 * @param {Element} element
 * @returns {'shown' | 'refused' | 'plain'}
 */
export function keyboardFocus(element) {
  const doc = element.ownerDocument;
  if (doc.activeElement !== null && doc.activeElement !== doc.body) doc.activeElement.blur();
  let known = false;
  element.focus({ get focusVisible() { known = true; return true; } });
  if (doc.activeElement !== element) return 'refused';
  return known && element.matches(':focus-visible') ? 'shown' : 'plain';
}

/**
 * @pre doc shows a render at one width, an element of it may have the keyboard focus; root selects the render's root;
 *      the page holds a template[data-fl-focus-ring] per side of the Brand's ring, its class the ring's classes
 *      (PreviewRenderer), or none.
 * @post Returns null when the focus is not on an element of root that lies in a node. Else what compareRing() checks
 *       beside cutIn()'s of the same element, {key, seen, ring, around, want}:
 *       - key: the closest node's id, '#<n>' from its second element on (as targetsOf()'s);
 *       - seen: whether this element had the focus before (the walk is back where it began); the element is marked;
 *       - ring: what it computes, {style, width, offset, color, radii [tl, tr, br, bl] in px, w, h};
 *       - around: the radii of the rounded box it fills, the nearest ancestor with a radius whose box is its own
 *         within 1 px, every box between too, or null;
 *       - want: the Brand's ring as the page's CSS computes it, {outside, inside}, each {style, width, offset, color}
 *         from a probe given its template's classes, or null without one; and media, the media ring of a control over
 *         a picture, {outside, inside} from the templates 'media' and 'media-inside', each with its band, shadow, the
 *         box shadow it computes.
 *       The ring holds the element's computed box shadow as shadow beside its outline. Self-contained.
 * @param {{root: string}} args
 * @param {Document} [doc]
 * @returns {Record<string, any> | null}
 */
export function ringIn({ root }, doc = document) {
  const view = doc.defaultView;
  const element = doc.activeElement;
  const node = element?.closest('[data-fl-node]') ?? null;
  if (element === null || node === null || !doc.querySelector(root)?.contains(element)) return null;
  const id = node.getAttribute('data-fl-node');
  const index = [...doc.querySelectorAll('[data-fl-node]')].filter((el) => el.getAttribute('data-fl-node') === id).indexOf(node);
  const seen = element.hasAttribute('data-fl-focus-seen');
  element.setAttribute('data-fl-focus-seen', '');
  const length = (value) => Number.parseFloat(value) || 0;
  const outline = (el) => { const s = view.getComputedStyle(el); return { style: s.outlineStyle, width: s.outlineWidth, offset: s.outlineOffset, color: s.outlineColor }; };
  const radii = (el) => { const s = view.getComputedStyle(el); return [s.borderTopLeftRadius, s.borderTopRightRadius, s.borderBottomRightRadius, s.borderBottomLeftRadius].map(length); };
  const rect = element.getBoundingClientRect();
  const ring = { ...outline(element), shadow: view.getComputedStyle(element).boxShadow, radii: radii(element), w: rect.width, h: rect.height };
  const same = (r) => ['left', 'top', 'right', 'bottom'].every((side) => Math.abs(r[side] - rect[side]) <= 1);
  let around = null;
  for (let at = element.parentElement; around === null && at !== null && at !== doc.body && same(at.getBoundingClientRect()); at = at.parentElement) {
    if (radii(at).some((r) => r > 0)) around = radii(at);
  }
  const ground = element.closest('[data-fl-ground], [class*="fl-ground-"]');
  const probe = (name, band = false) => {
    const template = doc.querySelector(`template[data-fl-focus-ring="${name}"]`);
    if (template === null) return null;
    const el = doc.createElement('div');
    el.className = template.className;
    if (ground !== null) {
      const wrap = doc.createElement('div');
      wrap.style.cssText = 'position:absolute;left:-10000px;top:0;width:1px;height:1px';
      const attr = ground.getAttribute('data-fl-ground');
      if (attr !== null) wrap.setAttribute('data-fl-ground', attr);
      for (const cls of ground.classList) {
        if (cls.startsWith('fl-ground-')) wrap.classList.add(cls);
      }
      wrap.append(el);
      doc.body.append(wrap);
      const read = band ? { ...outline(el), shadow: view.getComputedStyle(el).boxShadow } : outline(el);
      wrap.remove();
      return read;
    }
    el.style.cssText = 'position:absolute;left:-10000px;top:0;width:1px;height:1px';
    doc.body.append(el);
    const read = band ? { ...outline(el), shadow: view.getComputedStyle(el).boxShadow } : outline(el);
    el.remove();
    return read;
  };
  const want = { outside: probe('outside'), inside: probe('inside'), media: { outside: probe('media', true), inside: probe('media-inside', true) } };
  return { key: index > 0 ? `${id}#${index + 1}` : id, seen, ring, around, want };
}

/**
 * @pre doc shows a render or a page; selector selects the element whose ring to measure (a hidden checkbox's label,
 *      which draws its ring), else the focused element is.
 * @post Returns null without such an element. Else {px, by}: the farthest, in px, the ring's outer edge reaches past
 *       what clips it, and what that is: its closest node's id (data-fl-node), else its tag, 'viewport' for the
 *       screen's side, null when nothing cuts it. The edge is the element's box grown by its outline's width and
 *       offset, each rounded corner grown as much (a square one stays square), as a browser draws an outline. What
 *       clips it is each ancestor whose overflow is hidden, clip, auto or scroll along an axis, at its padding box, its
 *       corners rounded (the border's radius less the border's width there) where it clips along both, and the screen's
 *       sides; the page's top and foot are left out, since a render stands at the page's top where a component on a
 *       page does not. Only a box that is the element's containing block or holds it clips it, as CSS clips; an
 *       element with no outline has nothing cut. One definition for Verify's focus walk and the shipped presets' focus
 *       spec. Self-contained.
 * @param {{selector?: string}} [args]
 * @param {Document} [doc]
 * @returns {{px: number, by: string | null} | null}
 */
export function cutIn({ selector } = {}, doc = document) {
  const view = doc.defaultView;
  const CLIPS = ['hidden', 'clip', 'auto', 'scroll'];
  const element = selector ? doc.querySelector(selector) : doc.activeElement;
  if (element === null || element === doc.body) return null;
  const own = view.getComputedStyle(element);
  if (own.outlineStyle === 'none') return { px: 0, by: null };
  const length = (value) => Number.parseFloat(value) || 0;
  const radii = (el) => { const s = view.getComputedStyle(el); return [s.borderTopLeftRadius, s.borderTopRightRadius, s.borderBottomRightRadius, s.borderBottomLeftRadius].map(length); };
  const rect = element.getBoundingClientRect();
  // The ring's outer edge, as a browser draws an outline: the box grown by its width and offset, each rounded corner
  // grown as much (a square one stays square), sampled along its corners' arcs. The edge is convex, so a box that
  // holds the arcs' points holds the straight runs between them.
  const half = (r, w, h) => Math.max(0, Math.min(r, w / 2, h / 2));
  const grow = length(own.outlineWidth) + length(own.outlineOffset);
  const edge = { left: rect.left - grow, top: rect.top - grow, right: rect.right + grow, bottom: rect.bottom + grow };
  const bend = radii(element).map((r) => { const own = half(r, rect.width, rect.height); return own > 0 ? half(own + grow, edge.right - edge.left, edge.bottom - edge.top) : 0; });
  const STEPS = 12;
  const centres = [[edge.left + bend[0], edge.top + bend[0]], [edge.right - bend[1], edge.top + bend[1]], [edge.right - bend[2], edge.bottom - bend[2]], [edge.left + bend[3], edge.bottom - bend[3]]];
  const points = centres.flatMap(([x, y], k) => Array.from({ length: STEPS + 1 }, (_, i) => { const a = Math.PI * (1 + k / 2 + i / (2 * STEPS)); return [x + bend[k] * Math.cos(a), y + bend[k] * Math.sin(a)]; }));
  // How far a point lies outside a box that clips along x, y or both, past its rounded corner where it clips both.
  const past = ([x, y], box, round, axes) => {
    const dx = axes.x ? Math.max(box.left - x, x - box.right, 0) : 0;
    const dy = axes.y ? Math.max(box.top - y, y - box.bottom, 0) : 0;
    if (dx > 0 || dy > 0 || !axes.x || !axes.y) return Math.hypot(dx, dy);
    const arcs = [[box.left + round[0], box.top + round[0], x < box.left + round[0] && y < box.top + round[0]], [box.right - round[1], box.top + round[1], x > box.right - round[1] && y < box.top + round[1]], [box.right - round[2], box.bottom - round[2], x > box.right - round[2] && y > box.bottom - round[2]], [box.left + round[3], box.bottom - round[3], x < box.left + round[3] && y > box.bottom - round[3]]];
    const k = arcs.findIndex(([, , within]) => within);
    return k === -1 || round[k] === 0 ? 0 : Math.max(0, Math.hypot(x - arcs[k][0], y - arcs[k][1]) - round[k]);
  };
  // The screen cuts sideways only: a render stands at the page's top, where a component on a page does not.
  const clips = [{ by: 'viewport', box: { left: 0, top: -Infinity, right: doc.documentElement.clientWidth, bottom: Infinity }, round: [0, 0, 0, 0], axes: { x: true, y: false } }];
  // A box clips the element only when it is the element's containing block or holds it (CSS 2 §11.1.1): an absolute
  // element escapes the boxes up to its nearest positioned or transformed one, a fixed one all but a transformed,
  // filtered or contained one, and each containing block in turn escapes as its own position says. A property an
  // engine leaves uncomputed reads empty, as unset.
  const set = (value) => value !== '' && value !== 'none';
  const holds = (s) => set(s.transform) || set(s.perspective) || set(s.filter) || /paint|layout|strict|content/.test(s.contain);
  const escapes = (position) => (position === 'absolute' || position === 'fixed' ? position : null);
  let escaping = escapes(own.position);
  for (let at = element.parentElement; at !== null && at !== doc.documentElement; at = at.parentElement) {
    const s = view.getComputedStyle(at);
    if (escaping !== null && !holds(s) && !(escaping === 'absolute' && s.position !== '' && s.position !== 'static')) continue;
    escaping = escapes(s.position);
    const axes = { x: CLIPS.includes(s.overflowX), y: CLIPS.includes(s.overflowY) };
    if (!axes.x && !axes.y) continue;
    const r = at.getBoundingClientRect();
    const [bt, br, bb, bl] = [s.borderTopWidth, s.borderRightWidth, s.borderBottomWidth, s.borderLeftWidth].map(length);
    const box = { left: r.left + bl, top: r.top + bt, right: r.right - br, bottom: r.bottom - bb };
    // Its padding box's corners: the border's radius less the border's width there.
    const round = radii(at).map((radius, k) => half(radius - Math.max([bl, br, br, bl][k], [bt, bt, bb, bb][k]), box.right - box.left, box.bottom - box.top));
    clips.push({ by: at.getAttribute('data-fl-node') ?? at.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? at.tagName.toLowerCase(), box, round, axes });
  }
  let cut = 0;
  let cutBy = null;
  for (const clip of clips) {
    for (const point of points) {
      const far = past(point, clip.box, clip.round, clip.axes);
      if (far > cut) [cut, cutBy] = [far, clip.by];
    }
  }
  const px = Math.round(cut * 100) / 100;
  return { px, by: px > 0 ? cutBy : null };
}

/**
 * @pre focused and rest are two shots of the same clip, {width, height, data} with data RGBA (an ImageData): the
 *      element with the keyboard's focus, then at rest; box is the element's box in the shots' pixels, {x, y, w, h,
 *      radii [tl, tr, br, bl], scale} with scale the shots' pixels per CSS px; ring the ring's colour as [r, g, b] (its
 *      outline's, else its box shadow's), or null; limits are RING_CONTRAST's; open {top, bottom} says which of the
 *      shots' top and bottom edges is the screen's with more of the page past it (none by default).
 * @post Returns {sides: {top, right, bottom, left}, ok}: each side's share of positions along its middle (limits.middle
 *       of its length) where a ring pixel within limits.bandPx of the edge, inside or outside it and following the
 *       corner radius at that end, reads limits.ratio or more (WCAG relative luminance) as RING_CONTRAST says, rounded
 *       to hundredths, or null when the side is not in the shots; a position whose band runs past an open edge is
 *       not counted, since scrolling shows what lies there; ok true when every side in the shots holds limits.share,
 *       null when none is. Self-contained.
 * @param {{focused: {width: number, height: number, data: ArrayLike<number>}, rest: {width: number, height: number, data: ArrayLike<number>}, box: {x: number, y: number, w: number, h: number, radii: number[], scale: number}, ring: number[] | null, limits: {ratio: number, share: number, middle: number, bandPx: number, nearPx: number, channel: number}, open?: {top?: boolean, bottom?: boolean}}} args
 * @returns {{sides: {top: number | null, right: number | null, bottom: number | null, left: number | null}, ok: boolean | null}}
 */
export function ringContrast({ focused, rest, box, ring, limits, open = {} }) {
  const { width, height } = focused;
  const linear = (v) => { const c = v / 255; return c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4; };
  const luminance = (data, k) => 0.2126 * linear(data[k]) + 0.7152 * linear(data[k + 1]) + 0.0722 * linear(data[k + 2]);
  const ratio = (a, b) => (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
  const lit = new Float32Array(width * height);
  const change = new Float32Array(width * height);
  for (let i = 0; i < width * height; i++) {
    lit[i] = luminance(focused.data, i * 4);
    change[i] = ratio(lit[i], luminance(rest.data, i * 4));
  }
  const index = ([px, py]) => py * width + px;
  const close = (i, colour, data) => [0, 1, 2].every((c) => Math.abs(data[i * 4 + c] - colour[c]) <= limits.channel);
  // In the ring's colour, and changed by focus: a pixel that colour at rest is no ring.
  const painted = (i) => ring !== null && close(i, ring, focused.data) && !close(i, [focused.data[i * 4], focused.data[i * 4 + 1], focused.data[i * 4 + 2]], rest.data);
  const { x, y, w, h, scale } = box;
  const band = Math.round(limits.bandPx * scale);
  const across = Math.max(1, Math.round(limits.nearPx * scale));
  const half = (r) => Math.max(0, Math.min(r, w / 2, h / 2));
  // How far the edge lies inside the box at t along a side of length L, its corners' radii r0 at its start and r1 at
  // its end: on a corner's arc, the circle's depth there.
  const inset = (t, L, r0, r1) => {
    const [r, d] = t < r0 ? [r0, r0 - t] : t > L - r1 ? [r1, t - (L - r1)] : [0, 0];
    return r - Math.sqrt(Math.max(0, r * r - d * d));
  };
  const inShot = ([px, py]) => px >= 0 && py >= 0 && px < width && py < height;
  const past = ([, py]) => (open.top === true && py < 0) || (open.bottom === true && py >= height);
  // A pixel at depth k that reads: against itself at rest, or, painted in the ring's colour, against a pixel across
  // the edge within reach.
  const reads = (at, t, k) => {
    const point = at(t, k);
    if (!inShot(point)) return false;
    const i = index(point);
    if (change[i] >= limits.ratio) return true;
    if (!painted(i)) return false;
    for (let d = 1; d <= across; d++) {
      for (const beside of [at(t, k - d), at(t, k + d)]) {
        if (inShot(beside) && ratio(lit[i], lit[index(beside)]) >= limits.ratio) return true;
      }
    }
    return false;
  };
  // A side as positions t along it and depths k into the box, the point at each.
  const side = (L, r0, r1, at) => {
    let reached = 0;
    let held = 0;
    for (let t = Math.ceil(((1 - limits.middle) / 2) * L); t < ((1 + limits.middle) / 2) * L; t++) {
      const edge = inset(t, L, r0, r1);
      if (!inShot(at(t, edge)) || past(at(t, edge - band)) || past(at(t, edge + band))) continue;
      reached++;
      for (let k = -band; k <= band; k++) {
        if (reads(at, t, edge + k)) { held++; break; }
      }
    }
    return reached === 0 ? null : Math.round((held / reached) * 100) / 100;
  };
  const [tl, tr, br, bl] = box.radii.map(half);
  const sides = {
    top: side(w, tl, tr, (t, k) => [Math.round(x + t), Math.round(y + k)]),
    right: side(h, tr, br, (t, k) => [Math.round(x + w - 1 - k), Math.round(y + t)]),
    bottom: side(w, bl, br, (t, k) => [Math.round(x + t), Math.round(y + h - 1 - k)]),
    left: side(h, tl, bl, (t, k) => [Math.round(x + k), Math.round(y + t)]),
  };
  const judged = Object.values(sides).filter((share) => share !== null);
  return { sides, ok: judged.length === 0 ? null : judged.every((share) => share >= limits.share) };
}

/**
 * @pre doc shows a render with the keyboard's focus on an element.
 * @post Returns null without a focused element. Else, per side, what its ring sits on at the side's middle, {node,
 *       media} or null when nothing there paints: the top element at the ring's middle line (its outline's offset
 *       plus half its width outside the edge, 2 px without an outline) that paints a background, an image or a
 *       drawing, the element's own content aside; node its closest node's id (data-fl-node), else null; media true
 *       when it paints an image, a video, a canvas, a drawing (svg) or a background image, which no Background tone
 *       makes a ring hold on. Self-contained.
 * @param {Document} [doc]
 * @returns {Record<'top' | 'right' | 'bottom' | 'left', {node: string | null, media: boolean} | null> | null}
 */
export function backdropIn(doc = document) {
  const view = doc.defaultView;
  const element = doc.activeElement;
  if (element === null || element === doc.body) return null;
  const own = view.getComputedStyle(element);
  // A property an engine leaves uncomputed reads empty, as unset.
  const set = (value) => value !== '' && value !== 'none';
  const away = set(own.outlineStyle) ? (Number.parseFloat(own.outlineOffset) || 0) + (Number.parseFloat(own.outlineWidth) || 0) / 2 : 2;
  const r = element.getBoundingClientRect();
  const MEDIA = 'img, video, canvas, svg, picture';
  const clear = (colour) => { const alpha = colour.match(/[\d.]+%?/g)?.[3]; return colour === '' || colour === 'transparent' || (alpha !== undefined && Number.parseFloat(alpha) === 0); };
  const paints = (el) => {
    const s = view.getComputedStyle(el);
    return el.matches(MEDIA) || el.closest('svg') !== null || set(s.backgroundImage) || !clear(s.backgroundColor);
  };
  const at = (px, py) => {
    const under = doc.elementsFromPoint(px, py).find((el) => (el === element || !element.contains(el)) && paints(el));
    if (under === undefined || under === doc.documentElement || under === doc.body) return null;
    const media = under.matches(MEDIA) || under.closest('svg') !== null || /url\(/.test(view.getComputedStyle(under).backgroundImage);
    return { node: under.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? null, media };
  };
  const [cx, cy] = [r.left + r.width / 2, r.top + r.height / 2];
  return { top: at(cx, r.top - away), right: at(r.right + away, cy), bottom: at(cx, r.bottom + away), left: at(r.left - away, cy) };
}

/**
 * @pre doc shows a render at one width.
 * @post Returns what the range check compares: the width the page scrolls to, and per element with data-fl-node,
 *       in document order, its node id, the index of its closest node element above (null at the top) and its box
 *       in page coordinates (null when it is not rendered). Self-contained.
 * @param {Document} [doc]
 * @returns {{scroll: number, nodes: Array<Record<string, any>>}}
 */
export function layoutIn(doc = document) {
  const view = doc.defaultView;
  const elements = [...doc.querySelectorAll('[data-fl-node]')];
  const index = new Map(elements.map((element, i) => [element, i]));
  return {
    scroll: doc.documentElement.scrollWidth,
    nodes: elements.map((element) => {
      const r = element.getBoundingClientRect();
      const parent = element.parentElement?.closest('[data-fl-node]') ?? null;
      return { id: element.getAttribute('data-fl-node'), parent: parent === null ? null : index.get(parent), box: r.width > 0 || r.height > 0 ? { l: r.left + view.scrollX, t: r.top + view.scrollY, r: r.right + view.scrollX, b: r.bottom + view.scrollY } : null };
    }),
  };
}
