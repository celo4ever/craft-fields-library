// What Verify measures (resources/figma/fidelity.js), shared by its host shooter and the CP's «Check automatically»:
// the nodes a render must place, read from real plans; the comparison of measured boxes, each from what places it;
// the range widths and checks.
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { LOOK, RING_CONTRAST, TOLERANCE, colourCheck, compare, compareLooks, compareRing, deltaE2000, focusablesIn, keyboardFocus, measureIn, nodesById, notLoadedMessage, parseColor, parseShadows, rangeProblems, rangeWidths, ringContrast, settleIn, targetsOf, unloadedIn, unloadedMessage, widthsOf } from '../../resources/figma/fidelity.js';

// The real plans read here are the design kits' fixtures, which only the makers' private repository holds, cloned at
// docs/internal/ (tests/Figma/support.php, FL_FG_PRIVATE); their tests are skipped where it is not.
const kits = join(dirname(fileURLToPath(import.meta.url)), '../../docs/internal/fixtures/figma');
const itKit = it.skipIf(!existsSync(kits));
const fixture = (name) => JSON.parse(readFileSync(join(kits, `${name}/expected/structure.json`), 'utf8'));
const box = (x, y, w, h) => ({ x, y, w, h });

describe('the nodes a render must place (targetsOf)', () => {
  // The bench's node count of a fixture is its targets at every version (tests/fixtures/figma/bench.json).
  const benchNodes = (name) => JSON.parse(readFileSync(join(dirname(fileURLToPath(import.meta.url)), '../fixtures/figma/bench.json'), 'utf8')).fixtures[name].nodes;

  itKit('counts a list inside a list once per inner item, as the bench measures Area\'s comparison', () => {
    const structure = fixture('area-comparison');
    const { targets } = targetsOf(structure);

    expect(targets.length * Object.keys(widthsOf(structure)).length).toBe(benchNodes('area-comparison'));
    expect(new Set(targets.map((t) => t.key)).size).toBe(targets.length);
  });

  itKit('matches a node a switch shows to its items by its list\'s template, as Ilumnia\'s pricing cards', () => {
    const structure = fixture('ilumnia-pricing');
    const { targets, switched } = targetsOf(structure);

    expect(targets.length * Object.keys(widthsOf(structure)).length).toBe(benchNodes('ilumnia-pricing'));
    expect(Object.keys(switched).length).toBeGreaterThan(0);
    expect(Object.values(switched).every((template) => nodesById(structure)[template].list)).toBe(true);
  });

  itKit('boxes a menu panel\'s nodes only while the menu is open', () => {
    const structure = fixture('area-nav');
    const panel = targetsOf(structure).targets.find((t) => nodesById(structure)[t.id].menu?.panel);

    expect(panel.box('base')).toBeNull();
    expect(panel.openBox('base')).not.toBeNull();
  });

  itKit('gives each target the one it lies in: the same item in its list, the outer item for a list inside a list', () => {
    const structure = fixture('area-comparison');
    const { targets } = targetsOf(structure);
    const byKey = Object.fromEntries(targets.map((t) => [t.key, t]));
    const rows = targets.filter((t) => t.id === 'row2');
    const inside = (c, p) => c.x >= p.x - 1 && c.y >= p.y - 1 && c.x + c.w <= p.x + p.w + 1 && c.y + c.h <= p.y + p.h + 1;

    expect(rows.map((t) => t.parent)).toEqual([...Array(6).fill('rows2'), ...Array(6).fill('rows2#2')]);
    for (const row of rows) {
      for (const bp of Object.keys(widthsOf(structure))) {
        const [child, parent] = [row.box(bp), byKey[row.parent].box(bp)];
        if (child !== null && parent !== null) expect(inside(child, parent)).toBe(true);
      }
    }
    const services = targetsOf(fixture('ilumnia-services')).targets;
    expect(services.find((t) => t.key === 'section').parent).toBeNull();
    expect(services.find((t) => t.key === 'cardService#3').parent).toBe('cards');
    expect(services.find((t) => t.key === 'serviceHeading#3').parent).toBe('cardService#3');
  });

  it('stacks a node after its previous sibling only in an auto layout from its start, unwrapped, in its flow', () => {
    const layout = (direction, justify = 'start', wrap = false) => ({ base: { mode: 'flex', direction, justify, wrap } });
    const node = (id, parent, extra = {}) => ({ id, parent, children: [], size: { base: { box: box(0, 0, 10, 10) } }, ...extra });
    const { targets } = targetsOf({ nodes: [
      node('root', null, { layout: layout('column') }),
      node('stacked', 'root'),
      node('pinned', 'root', { position: { base: { fill: false, h: 'start', v: 'start', inset: [0, 0, 0, 0] } } }),
      node('row', 'root', { layout: layout('row') }),
      node('inRow', 'row'),
      node('spaced', 'root', { layout: layout('row', 'between') }),
      node('inSpaced', 'spaced'),
      node('wrapped', 'root', { layout: layout('row', 'start', true) }),
      node('inWrapped', 'wrapped'),
      node('grid', 'root', { layout: { base: { mode: 'grid' } } }),
      node('inGrid', 'grid'),
    ] });
    const axis = Object.fromEntries(targets.map((t) => [t.key, t.axis('base')]));

    expect(axis).toEqual({ root: null, stacked: 'y', pinned: null, row: 'y', inRow: 'x', spaced: 'y', inSpaced: null, wrapped: 'y', inWrapped: null, grid: 'y', inGrid: null });
  });
});

describe('the design widths and the range (widthsOf, rangeWidths)', () => {
  itKit('takes each version\'s width from its root, and checks every range end but the design width', () => {
    expect(widthsOf(fixture('area-features'))).toEqual({ base: 375, md: 800, lg: 1280 });
    expect(rangeWidths({ base: 375, md: 800, lg: 1280 })).toEqual({ base: [360, 767], md: [768, 1023], lg: [1024, 1920] });
    expect(rangeWidths({ base: 390, lg: 1440 })).toEqual({ base: [360, 1023], lg: [1024, 1920] });
  });
});

describe('the comparison (compare)', () => {
  // A target as targetsOf() gives it: its Figma box, the key it lies in and the axis that one stacks it on.
  const target = (key, figma, parent = null, axis = null) => {
    const [id, n] = key.split('#');
    return { key, id, item: n === undefined ? 0 : Number(n) - 1, menu: false, parent, axis: () => axis, box: () => figma, openBox: () => figma };
  };

  it('is ok within the tolerance, off past it, missing where Figma has the node and shown where it has none', () => {
    const targets = [
      target('title', box(10, 10, 100, 40)),
      target('cta', box(10, 60, 80, 40)),
      target('gone', box(0, 0, 10, 10)),
      target('extra', null),
      target('item#2', box(0, 100, 50, 50)),
    ];
    const nodes = compare(targets, {
      title: [box(10 + TOLERANCE, 10, 100, 40)],
      cta: [box(10, 60 + TOLERANCE + 1, 80, 40)],
      gone: [box(0, 0, 0, 0)],
      extra: [box(0, 0, 5, 5)],
      item: [box(0, 0, 50, 50), box(0, 100.004, 50, 50)],
    }, 'base');

    expect(nodes.title).toMatchObject({ ok: true, off: TOLERANCE, moved: { x: 0, y: 0 } });
    expect(nodes.cta).toMatchObject({ ok: false, off: TOLERANCE + 1, delta: { x: 0, y: TOLERANCE + 1, w: 0, h: 0 } });
    expect(nodes.gone).toMatchObject({ ok: false, render: null, delta: null, moved: null });
    expect(nodes.extra).toMatchObject({ ok: false, figma: null });
    expect(nodes['item#2']).toMatchObject({ ok: true, render: { x: 0, y: 100, w: 50, h: 50 } });
  });

  it('counts a shift once: in the element that grows, and in every container it grows, not in what it pushes', () => {
    // Three cards in a column, each 3 px taller than in Figma, as Ilumnia's Services on phones.
    const targets = [
      target('list', box(0, 0, 100, 300)),
      target('card', box(0, 0, 100, 100), 'list', 'y'),
      target('card#2', box(0, 100, 100, 100), 'list', 'y'),
      target('card#3', box(0, 200, 100, 100), 'list', 'y'),
      target('title#3', box(10, 210, 80, 20), 'card#3', 'y'),
    ];
    const nodes = compare(targets, {
      list: [box(0, 0, 100, 309)],
      card: [box(0, 0, 100, 103), box(0, 103, 100, 103), box(0, 206, 100, 103)],
      title: [null, null, box(10, 216, 80, 20)],
    }, 'base');

    expect(nodes.list).toMatchObject({ ok: false, off: 9 });
    expect(nodes['card#2']).toMatchObject({ ok: true, off: 3, moved: { x: 0, y: 3 } });
    expect(nodes['card#3']).toMatchObject({ ok: true, off: 3, delta: { x: 0, y: 6, w: 0, h: 3 }, moved: { x: 0, y: 6 } });
    expect(nodes['title#3']).toMatchObject({ ok: true, off: 0, moved: { x: 0, y: 6 } });
  });

  it('counts a padding in the first element it moves, and a gap in every element after it', () => {
    const column = (render) => compare([
      target('stack', box(0, 0, 100, 100)),
      target('a', box(0, 0, 100, 20), 'stack', 'y'),
      target('b', box(0, 30, 100, 20), 'stack', 'y'),
      target('c', box(0, 60, 100, 20), 'stack', 'y'),
    ], { stack: [box(0, 0, 100, 100)], a: [render[0]], b: [render[1]], c: [render[2]] }, 'base');

    const padded = column([box(0, 6, 100, 20), box(0, 36, 100, 20), box(0, 66, 100, 20)]);
    expect([padded.a.off, padded.b.off, padded.c.off]).toEqual([6, 0, 0]);
    const spaced = column([box(0, 0, 100, 20), box(0, 36, 100, 20), box(0, 72, 100, 20)]);
    expect([spaced.a.off, spaced.b.off, spaced.c.off]).toEqual([0, 6, 6]);
  });

  it('measures a node its parent does not stack from its start (centred, spaced, wrapped, a grid, absolute) from that parent', () => {
    const nodes = compare([
      target('row', box(0, 0, 300, 100)),
      target('a', box(0, 0, 100, 20), 'row'),
      target('b', box(0, 30, 100, 20), 'row'),
      target('label', box(10, 35, 80, 10), 'b', 'y'),
    ], { row: [box(0, 0, 300, 100)], a: [box(0, 0, 100, 30)], b: [box(0, 40, 100, 20)], label: [box(10, 45, 80, 10)] }, 'base');

    expect(nodes.b).toMatchObject({ ok: false, off: 10, moved: { x: 0, y: 0 } });
    expect(nodes.label).toMatchObject({ ok: true, off: 0, moved: { x: 0, y: 10 } });
  });

  it('places a node from its closest ancestor measured, and the root from nothing', () => {
    const nodes = compare([
      target('root', box(0, 0, 300, 100)),
      target('gone', box(10, 10, 100, 50), 'root', 'y'),
      target('inside', box(20, 20, 50, 20), 'gone', 'y'),
    ], { root: [box(6, 0, 300, 100)], gone: [box(0, 0, 0, 0)], inside: [box(26, 20, 50, 20)] }, 'base');

    expect(nodes.root).toMatchObject({ ok: false, off: 6, moved: { x: 0, y: 0 } });
    expect(nodes.inside).toMatchObject({ ok: true, off: 0, moved: { x: 6, y: 0 } });
  });

  it('compares the open menu\'s nodes with their open boxes, the panel from nothing when its parent is not compared', () => {
    const panel = { ...target('panel', null, 'nav', 'y'), menu: true, openBox: () => box(0, 60, 375, 300) };
    const nodes = compare([panel], { panel: [box(0, 62, 375, 300)] }, 'base', true);

    expect(nodes.panel).toMatchObject({ ok: true, off: 2, moved: { x: 0, y: 0 } });
  });
});

describe('the range check (rangeProblems)', () => {
  const layout = (scroll, nodes) => ({ scroll, nodes });
  const byId = { section: { id: 'section', parent: null }, a: { id: 'a', parent: 'section' }, b: { id: 'b', parent: 'section' } };

  it('reports what goes wrong between the versions that does not at the design width', () => {
    const design = layout(375, [
      { id: 'section', parent: null, box: { l: 0, t: 0, r: 375, b: 200 } },
      { id: 'a', parent: 0, box: { l: 10, t: 10, r: 180, b: 50 } },
      { id: 'b', parent: 0, box: { l: 190, t: 10, r: 360, b: 50 } },
    ]);
    const at = layout(372, [
      { id: 'section', parent: null, box: { l: 0, t: 0, r: 360, b: 200 } },
      { id: 'a', parent: 0, box: { l: 10, t: 10, r: 200, b: 50 } },
      { id: 'b', parent: 0, box: { l: 190, t: 10, r: 370, b: 50 } },
    ]);

    expect(rangeProblems(byId, design, at, 360, 'base')).toEqual([
      { kind: 'overflow', by: 12 },
      { kind: 'escape', node: 'b', parent: 'section', by: 10 },
      { kind: 'collision', node: 'a', with: 'b', by: 10 },
    ]);
    expect(rangeProblems(byId, design, design, 375, 'base')).toEqual([]);
  });
});

describe('the colour difference (deltaE2000)', () => {
  // Sharma, Wu and Dalal's test data (2005): pairs 1, 7, 17 and 25.
  it('gives the published CIEDE2000 values', () => {
    expect(deltaE2000([50, 2.6772, -79.7751], [50, 0, -82.7485])).toBeCloseTo(2.0425, 4);
    expect(deltaE2000([50, 0, 0], [50, -1, 2])).toBeCloseTo(2.3669, 4);
    expect(deltaE2000([50, 2.5, 0], [73, 25, -18])).toBeCloseTo(27.1492, 4);
    expect(deltaE2000([60.2574, -34.0099, 36.2677], [60.4626, -34.1751, 39.4387])).toBeCloseTo(1.2644, 4);
  });
});

describe('a computed colour (parseColor)', () => {
  it('reads every syntax a browser computes, and nothing else', () => {
    expect(parseColor('rgb(32, 33, 31)')).toEqual({ r: 32, g: 33, b: 31, a: 1 });
    expect(parseColor('rgba(0, 0, 0, 0.5)')).toEqual({ r: 0, g: 0, b: 0, a: 0.5 });
    expect(parseColor('rgb(32 33 31 / 50%)')).toEqual({ r: 32, g: 33, b: 31, a: 0.5 });
    expect(parseColor('color(srgb 1 0 0.5)')).toEqual({ r: 255, g: 0, b: 127.5, a: 1 });
    expect(parseColor('#3154e980')).toEqual({ r: 49, g: 84, b: 233, a: 128 / 255 });
    expect(parseColor('transparent')).toEqual({ r: 0, g: 0, b: 0, a: 0 });
    expect(parseColor('display-p3(1 0 0)')).toBeNull();
    const red = parseColor('oklch(62.8% 0.2577 29.23)');
    expect([red.r, red.g, red.b].map(Math.round)).toEqual([255, 0, 0]);
    const grayNone = parseColor('oklch(0.5 0 none)');
    expect(Number.isFinite(grayNone.r) && Number.isFinite(grayNone.g) && Number.isFinite(grayNone.b)).toBe(true);
    expect(parseColor('#f0a')).toEqual({ r: 255, g: 0, b: 170, a: 1 });
    expect(parseColor('hsl(120 100% 50%)')).toEqual({ r: 0, g: 255, b: 0, a: 1 });
    expect(parseColor('lab(50 20 -10)')).not.toBeNull();
    expect(parseColor('lch(50 30 120)')).not.toBeNull();
    expect(parseColor('color(display-p3 1 0 0)')).not.toBeNull();
  });

  it('composites colourCheck over the given backdrop instead of assuming white', () => {
    const onDark = colourCheck('colour', '#ffffff', 0.5, 'rgba(0, 0, 0, 0.5)', 1, { r: 0, g: 0, b: 0 });
    expect(onDark.ok).toBe(false);
    expect(onDark.deltaE).toBeGreaterThan(20);
  });

  it('returns an empty map from measureIn when the root selector matches nothing', () => {
    expect(measureIn({ root: '#missing', switched: {} }, { querySelector: () => null })).toEqual({});
  });
});

describe('the comparison of looks (compareLooks)', () => {
  const text = (over = {}) => ({ color: { hex: '#20211f', opacity: 1, type: 'solid', variable: null }, sizePx: 16, weight: 500, lineHeight: { unit: 'percent', value: 150 }, letterSpacingPx: -0.4, mixed: false, ...over });
  const target = (key, look, figma = box(0, 0, 100, 24)) => {
    const [id, n] = key.split('#');
    return { key, id, item: n === undefined ? 0 : Number(n) - 1, menu: false, parent: null, axis: () => null, box: () => figma, openBox: () => figma, look: () => look };
  };
  const style = (over = {}) => ({ w: 100, h: 24, color: 'rgb(32, 33, 31)', background: 'rgba(0, 0, 0, 0)', fontSize: '16px', fontWeight: '500', lineHeight: '24px', letterSpacing: '-0.4px', visibility: 'visible', opacity: '1', ...over });
  const check = (result, prop) => result.checks.find((c) => c.prop === prop);

  it('passes a text drawn as Figma declares it, and each type property at the edge of LOOK', () => {
    const looks = compareLooks([target('title', { role: 'text', text: text(), fills: [], opacity: 1 })], { title: [style({ fontSize: `${16 + LOOK.sizePx}px`, lineHeight: `${24 + LOOK.lineHeightPx}px`, letterSpacing: `${-0.4 - LOOK.letterSpacingPx}px` })] }, 'base');

    expect(looks.title.ok).toBe(true);
    expect(looks.title.checks.map((c) => c.prop)).toEqual(['visibility', 'colour', 'size', 'weight', 'lineHeight', 'letterSpacing']);
  });

  it('fails each type property just past LOOK, naming both values', () => {
    const looks = compareLooks([target('title', { role: 'text', text: text(), fills: [], opacity: 1 })], { title: [style({ fontSize: '16.6px', fontWeight: '400', lineHeight: '25.5px', letterSpacing: '-0.55px' })] }, 'base');

    expect(looks.title.ok).toBe(false);
    expect(check(looks.title, 'size')).toMatchObject({ figma: 16, render: 16.6, ok: false });
    expect(check(looks.title, 'weight')).toMatchObject({ figma: 500, render: 400, ok: false });
    expect(check(looks.title, 'lineHeight')).toMatchObject({ figma: 24, render: 25.5, ok: false });
    expect(check(looks.title, 'letterSpacing')).toMatchObject({ figma: -0.4, render: -0.55, ok: false });
  });

  it('fails a list item drawn with the template\'s colour, against its own instance\'s', () => {
    // Pricing's Premium title is blue in Figma; the fused list drew Basic's ink.
    const targets = [target('title', { role: 'text', text: text(), fills: [], opacity: 1 }), target('title#2', { role: 'text', text: text({ color: { hex: '#3154e9', opacity: 1, type: 'solid' } }), fills: [], opacity: 1 })];
    const looks = compareLooks(targets, { title: [style(), style()] }, 'lg');

    expect(looks.title.ok).toBe(true);
    expect(looks['title#2'].ok).toBe(false);
    expect(check(looks['title#2'], 'colour')).toMatchObject({ figma: '#3154e9', render: '#20211f', ok: false });
  });

  it('folds the fill\'s and the layer\'s opacity into the colour, composited over white', () => {
    const faded = { role: 'text', text: text({ color: { hex: '#000000', opacity: 0.5, type: 'solid' } }), fills: [], opacity: 1 };

    expect(check(compareLooks([target('note', faded)], { note: [style({ color: 'rgba(0, 0, 0, 0.5)' })] }, 'base').note, 'colour').ok).toBe(true);
    expect(check(compareLooks([target('note', faded)], { note: [style({ color: 'rgb(0, 0, 0)', opacity: '0.5' })] }, 'base').note, 'colour').ok).toBe(true);
    expect(check(compareLooks([target('note', faded)], { note: [style({ color: 'rgb(0, 0, 0)' })] }, 'base').note, 'colour')).toMatchObject({ figma: '#000000 50%', render: '#000000', ok: false });
  });

  it('compares a container\'s one solid fill with its background, and skips what it cannot compare, saying why', () => {
    const solid = { type: 'solid', hex: '#fafaf8', opacity: 1 };
    const targets = [
      target('panel', { role: 'container', text: null, fills: [solid], opacity: 1 }),
      target('band', { role: 'container', text: null, fills: [{ type: 'gradient', stops: [] }], opacity: 1 }),
      target('cta', { role: 'button', text: null, fills: [], opacity: 1 }),
      target('arrow', { role: 'icon', text: null, fills: [], opacity: 1 }),
      target('rich', { role: 'text', text: text({ mixed: true }), fills: [], opacity: 1 }),
      target('auto', { role: 'text', text: text({ lineHeight: { unit: 'auto', value: null } }), fills: [], opacity: 1 }),
      target('plain', { role: 'container', text: null, fills: [], opacity: 1 }),
    ];
    const looks = compareLooks(targets, Object.fromEntries(targets.map((t) => [t.id, [style({ background: t.id === 'panel' ? 'rgb(250, 250, 248)' : 'rgba(0, 0, 0, 0)' })]])), 'base');

    expect(check(looks.panel, 'background')).toMatchObject({ figma: '#fafaf8', render: '#fafaf8', ok: true });
    expect(check(looks.band, 'background').skipped).toBe('a gradient fill');
    expect(looks.cta.checks.map((c) => c.prop)).toEqual(['visibility']);
    expect(check(looks.arrow, 'colour').skipped).toBe('an icon: its drawing');
    expect(check(looks.rich, 'type').skipped).toBe('mixed runs');
    expect(check(looks.auto, 'lineHeight').skipped).toBe('auto');
    expect(looks.plain.checks.map((c) => c.prop)).toEqual(['visibility']);
    expect(Object.values(looks).every((look) => look.ok)).toBe(true);
  });

  const edge = (over = {}) => ({ strokes: [], widths: [0, 0, 0, 0], radius: [0, 0, 0, 0], effects: [], ...over });
  const grey = { type: 'solid', hex: '#e9e9e9', opacity: 1 };
  const flat = { borderWidths: ['0px', '0px', '0px', '0px'], borderColors: [], outlineWidth: '0px', outlineColor: '', outlineStyle: 'none', boxShadow: 'none', radii: [0, 0, 0, 0] };
  const card = (over = {}) => ({ role: 'container', text: null, fills: [{ type: 'solid', hex: '#ffffff', opacity: 1 }], opacity: 1, edge: edge(over) });
  const edges = (look, styleOver) => compareLooks([target('card', look, box(0, 0, 200, 100))], { card: [style({ w: 200, h: 100, background: 'rgb(255, 255, 255)', ...flat, ...styleOver })] }, 'base').card;

  it('compares a stroke per side, drawn as a border, an outline or the stroke group\'s inset layers, at the edge of LOOK', () => {
    const top = card({ strokes: [grey], widths: [0.5, 0, 0, 0] });

    expect(check(edges(top, { boxShadow: 'rgb(233, 233, 233) 0px 0.5px 0px 0px inset' }), 'stroke')).toMatchObject({ figma: '0.5 0 0 0 #e9e9e9', ok: true });
    expect(check(edges(card({ strokes: [grey], widths: [1, 1, 1, 1] }), { borderWidths: ['1px', '1px', '1px', '1px'], borderColors: Array(4).fill('rgb(233, 233, 233)') }), 'stroke').ok).toBe(true);
    expect(check(edges(card({ strokes: [grey], widths: [1, 1, 1, 1] }), { outlineWidth: '1.5px', outlineColor: 'rgb(233, 233, 233)', outlineStyle: 'solid' }), 'stroke').ok).toBe(true);
    expect(check(edges(card({ strokes: [grey], widths: [1, 1, 1, 1] }), { borderWidths: ['1.6px', '1px', '1px', '1px'], borderColors: Array(4).fill('rgb(233, 233, 233)') }), 'stroke').ok).toBe(false);
    // Another colour, a side Figma does not draw, and a stroke the render lacks.
    expect(check(edges(top, { boxShadow: 'rgb(0, 0, 0) 0px 0.5px 0px 0px inset' }), 'stroke').ok).toBe(false);
    expect(check(edges(top, { boxShadow: 'rgb(233, 233, 233) 0px 0.5px 0px 0px inset, rgb(233, 233, 233) 0px -0.5px 0px 0px inset' }), 'stroke').ok).toBe(false);
    expect(check(edges(top, {}), 'stroke')).toMatchObject({ render: '0 0 0 0', ok: false });
    // A gradient stroke is skipped; a translucent one, which the borders draw opaque, is compared by its widths.
    expect(check(edges(card({ strokes: [{ type: 'gradient', stops: [] }], widths: [1, 1, 1, 1] }), {}), 'stroke').skipped).toBe('a gradient stroke');
    expect(check(edges(card({ strokes: [{ ...grey, opacity: 0.5 }], widths: [1, 0, 0, 0] }), { borderWidths: ['1px', '0px', '0px', '0px'], borderColors: ['rgb(0, 0, 0)'] }), 'stroke').ok).toBe(true);
  });

  it('compares each corner\'s radius, clamped to half the box, only on an element that paints', () => {
    const round = card({ radius: [12, 12, 0, 0] });

    expect(check(edges(round, { radii: [12 + LOOK.radiusPx, 12, 0, 0] }), 'radius')).toMatchObject({ figma: '12 12 0 0', ok: true });
    expect(check(edges(round, { radii: [14, 12, 0, 0] }), 'radius').ok).toBe(false);
    // A pill: Figma's 999 and the render's infinite radius are both half its height.
    expect(check(edges(card({ radius: [999, 999, 999, 999] }), { radii: [3.4e38, 3.4e38, 3.4e38, 3.4e38] }), 'radius')).toMatchObject({ figma: '50 50 50 50', render: '50 50 50 50', ok: true });
    // An ellipse is round whatever its corners say.
    expect(check(edges({ ...card(), role: 'shape', shape: 'ellipse' }, { radii: [50, 50, 50, 50] }), 'radius')).toMatchObject({ figma: '50 50 50 50', ok: true });
    // A radius on a frame that paints nothing shows nowhere.
    expect(edges({ ...round, fills: [] }, { radii: [0, 0, 0, 0] }).checks.map((c) => c.prop)).not.toContain('radius');
  });

  it('compares the shadows, drop and inner, by their offsets, blur, spread and colour, apart from the stroke\'s layers', () => {
    const lifted = card({ effects: [{ type: 'shadow', x: 0, y: -4, blur: 20, spread: 0, hex: '#000000', opacity: 0.1 }] });

    expect(check(edges(lifted, { boxShadow: 'rgba(0, 0, 0, 0.1) 0px -4px 20px 0px' }), 'shadow')).toMatchObject({ figma: '0 -4 20 0 #000000 10%', ok: true });
    expect(check(edges(lifted, { boxShadow: 'rgba(0, 0, 0, 0.1) 0px -4px 22px 0px' }), 'shadow').ok).toBe(false);
    expect(check(edges(lifted, { boxShadow: 'rgba(0, 0, 0, 0.4) 0px -4px 20px 0px' }), 'shadow').ok).toBe(false);
    expect(check(edges(lifted, {}), 'shadow')).toMatchObject({ render: 'none', ok: false });
    // Tailwind's unset shadow and ring variables compose transparent layers of no size, which draw nothing.
    const composed = 'rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0.1) 0px -4px 20px 0px';
    expect(check(edges(lifted, { boxShadow: composed }), 'shadow').ok).toBe(true);
    expect(edges(card(), { boxShadow: 'rgba(0, 0, 0, 0) 0px 0px 0px 0px, rgba(0, 0, 0, 0) 0px 0px 0px 0px' }).checks.map((c) => c.prop)).not.toContain('shadow');
    // The stroke group's layer and the node's shadow in one box-shadow: each read by its own check.
    const both = card({ strokes: [grey], widths: [0.5, 0, 0, 0], effects: lifted.edge.effects });
    const result = edges(both, { boxShadow: 'rgba(0, 0, 0, 0.1) 0px -4px 20px 0px, rgb(233, 233, 233) 0px 0.5px 0px 0px inset' });
    expect([check(result, 'stroke').ok, check(result, 'shadow').ok]).toEqual([true, true]);
  });

  it('compares a button drawn by its style preset with its instance: its label, its background and its edge; a link by its label', () => {
    const filled = { role: 'button', cms: 'button', text: text({ color: { hex: '#ffffff', opacity: 1, type: 'solid' } }), fills: [{ type: 'solid', hex: '#485c11', opacity: 1 }], opacity: 1, edge: edge({ radius: [5, 5, 5, 5] }) };
    const right = { color: 'rgb(255, 255, 255)', background: 'rgb(72, 92, 17)', radii: [5, 5, 5, 5] };
    const button = (over) => compareLooks([target('cta', filled, box(0, 0, 200, 100))], { cta: [style({ w: 200, h: 100, ...flat, ...right, ...over })] }, 'base').cta;

    expect(button({}).checks.map((c) => c.prop)).toEqual(['visibility', 'colour', 'size', 'weight', 'lineHeight', 'letterSpacing', 'background', 'radius']);
    expect(button({}).ok).toBe(true);
    expect(check(button({ background: 'rgb(0, 0, 0)' }), 'background').ok).toBe(false);
    expect(check(button({ radii: [0, 0, 0, 0] }), 'radius').ok).toBe(false);
    expect(check(button({ color: 'rgb(0, 0, 0)' }), 'colour').ok).toBe(false);
    // A link's underline is its style's own layer, never the instance's paint: only its label is compared.
    const link = compareLooks([target('more', { ...filled, cms: 'link' }, box(0, 0, 200, 100))], { more: [style({ w: 200, h: 100, ...flat, ...right, borderWidths: ['0px', '0px', '1px', '0px'] })] }, 'base').more;
    expect(link.checks.map((c) => c.prop)).toEqual(['visibility', 'colour', 'size', 'weight', 'lineHeight', 'letterSpacing']);
  });

  it('reads a computed box-shadow\'s layers, whatever their colour\'s space', () => {
    expect(parseShadows('none')).toEqual([]);
    expect(parseShadows('rgba(0, 0, 0, 0.1) 0px -4px 20px 0px, oklch(0.9 0 0) 0px 0.5px 0px 0px inset').map(({ inset, x, y, blur, spread }) => [inset, x, y, blur, spread])).toEqual([[false, 0, -4, 20, 0], [true, 0, 0.5, 0, 0]]);
    expect(parseShadows('rgba(0, 0, 0, 0.1) 0px -4px 20px 0px')[0].color).toEqual({ r: 0, g: 0, b: 0, a: 0.1 });
    const nested = parseShadows('color-mix(in oklch, rgb(0, 0, 0) 50%, transparent) 0px 2px 4px 0px');
    expect(nested[0].css).toBe('color-mix(in oklch, rgb(0, 0, 0) 50%, transparent)');
    expect([nested[0].x, nested[0].y, nested[0].blur, nested[0].spread]).toEqual([0, 2, 4, 0]);
  });

  itKit('reads at rest the open tab\'s trigger in its active colours, and a card\'s hover layer as hidden, from real plans', () => {
    // Ilumnia's Steps: the first trigger is open at rest, its text white; the structure keeps the inactive black apart.
    const steps = targetsOf(fixture('ilumnia-steps')).targets;
    const look = (targets, key, bp) => targets.find((t) => t.key === key).look(bp);
    expect(look(steps, 'description', 'lg').text.color.hex).toBe('#ffffff');
    expect(look(steps, 'description#2', 'lg').text.color.hex).toBe('#000000');
    // Ilumnia's Services: a card's image and overlay show only on the card's hover.
    const services = targetsOf(fixture('ilumnia-services')).targets;
    expect(look(services, 'background', 'lg').hoverOnly).toBe(true);
    expect(look(services, 'title', 'lg').hoverOnly).toBe(false);
  });

  it('wants a layer Figma shows only on a hover hidden at rest, and checks nothing else of it', () => {
    const look = { role: 'shape', text: null, fills: [{ type: 'solid', hex: '#001113', opacity: 0.72 }], opacity: 1, hoverOnly: true };

    expect(compareLooks([target('overlay', look)], { overlay: [style({ opacity: '0' })] }, 'lg').overlay).toEqual({ checks: [{ prop: 'visibility', figma: 'hidden', render: 'hidden', ok: true }], ok: true });
    expect(compareLooks([target('overlay', look)], { overlay: [style()] }, 'lg').overlay.ok).toBe(false);
  });

  it('fails a node Figma shows that the render hides with CSS, and leaves presence to compare()', () => {
    const look = { role: 'container', text: null, fills: [], opacity: 1 };
    const looks = compareLooks([target('shown', look), target('faded', look), target('absent', look), target('notInFigma', look, null)], {
      shown: [style({ visibility: 'hidden' })],
      faded: [style({ opacity: '0' })],
      absent: [style({ w: 0, h: 0 })],
      notInFigma: [style()],
    }, 'base');

    expect(looks.shown.ok).toBe(false);
    expect(check(looks.faded, 'visibility')).toMatchObject({ render: 'hidden', ok: false });
    expect(looks.absent).toBeUndefined();
    expect(looks.notInFigma).toBeUndefined();
  });
});

describe('settling a render before a shot (settleIn)', () => {
  /**
   * @pre none.
   * @post Returns a stand-in image: lazy, not loaded until load() runs, counting its decodes.
   */
  const image = () => {
    const listeners = {};
    const img = { loading: 'lazy', complete: false, naturalWidth: 0, decoded: 0, addEventListener: (type, fn) => { listeners[type] = fn; }, decode: async () => { img.decoded += 1; } };
    img.load = () => { img.complete = true; img.naturalWidth = 10; listeners.load?.(); };
    img.fail = () => { img.complete = true; listeners.error?.(); };
    return img;
  };
  const doc = (images) => ({ defaultView: { requestAnimationFrame: (callback) => callback() }, fonts: { ready: Promise.resolve() }, images, getAnimations: () => [] });

  it('loads a lazy image at once and waits until every image is loaded and decoded, not for one that fails', async () => {
    const below = image();
    const broken = image();
    let settled = false;
    const done = settleIn(doc([below, broken])).then(() => { settled = true; });
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(below.loading).toBe('eager');
    expect(settled).toBe(false);
    below.load();
    broken.fail();
    await done;
    expect(settled).toBe(true);
    expect(below.decoded).toBe(1);
    expect(broken.decoded).toBe(0);
  });

  it('waits for an animation the clock runs to its end, not for an endless one or one the scroll drives', async () => {
    class DocumentTimeline {}
    class ViewTimeline {}
    /**
     * @pre timeline is the animation's; endTime its computed end, a number or a share of a scroll range.
     * @post Returns a stand-in animation whose finished promise resolves when end() runs.
     */
    const animation = (timeline, endTime) => {
      let end;
      const finished = new Promise((resolve) => { end = resolve; });
      return { timeline, effect: { getComputedTiming: () => ({ endTime }) }, finished, end };
    };
    const fade = animation(new DocumentTimeline(), 300);
    const animations = [
      fade,
      animation(new DocumentTimeline(), Infinity),
      animation(new ViewTimeline(), { value: 100, unit: 'percent' }),
      // An engine may give a scroll timeline's times as plain numbers: the timeline still tells.
      animation(new ViewTimeline(), 100),
    ];
    const page = { ...doc([]), defaultView: { requestAnimationFrame: (callback) => callback(), DocumentTimeline }, getAnimations: () => animations };
    let settled = false;
    const done = settleIn(page).then(() => { settled = true; });
    await new Promise((resolve) => setTimeout(resolve, 0));
    expect(settled).toBe(false);
    fade.end();
    await done;
    expect(settled).toBe(true);
  });
});

describe('what a settled render asked for and did not load (unloadedIn, unloadedMessage)', () => {
  /**
   * @pre faces are stand-in FontFaces; families what the page's <meta name="fl-fonts"> declares, or undefined without one.
   * @post Returns a stand-in document with those faces and that declaration.
   */
  const doc = (faces, families) => ({
    fonts: faces,
    querySelector: (selector) => (selector === 'meta[name="fl-fonts"]' && families !== undefined ? { getAttribute: () => JSON.stringify(families) } : null),
  });

  it('names a face that failed and a declared family with no face at all, and nothing that loaded or was never asked for', () => {
    // A failed font stylesheet leaves no face, and a page cannot see that it failed: the family it declares has none.
    const unloaded = unloadedIn(doc(
      [
        { family: '"Manrope"', weight: '400', style: 'normal', status: 'error' },
        { family: '"Manrope"', weight: '800', style: 'italic', status: 'unloaded' },
        { family: 'inter', weight: '700', style: 'normal', status: 'loaded' },
      ],
      ['Manrope', 'Inter', 'Playfair Display'],
    ));

    expect(unloaded).toEqual([
      { family: 'Manrope', weight: '400', style: 'normal' },
      { family: 'Playfair Display', weight: null, style: null },
    ]);
  });

  it('finds nothing when every declared family has a face and none failed, or in a page that declares none', () => {
    const loaded = [{ family: 'Inter', weight: '400', style: 'normal', status: 'loaded' }];

    expect(unloadedIn(doc(loaded, ['Inter']))).toEqual([]);
    expect(unloadedIn(doc(loaded, undefined))).toEqual([]);
    expect(unloadedIn(doc([], []))).toEqual([]);
  });

  it('says the render was not measured, what did not load with each failed request\'s reason, and what to do', () => {
    const message = unloadedMessage(
      [
        { family: 'Manrope', weight: '400', style: 'normal' },
        { family: 'Inter', weight: null, style: null },
      ],
      [
        { url: 'https://fonts.googleapis.com/css2?family=Inter', reason: 'net::ERR_INTERNET_DISCONNECTED' },
        { url: 'https://fonts.gstatic.com/s/manrope/v1/a.woff2', reason: 'HTTP 404' },
      ],
    );

    expect(message).toContain('not measured');
    expect(message).toContain('Manrope 400 normal');
    expect(message).toContain('Inter, which has no font face: its stylesheet did not load');
    expect(message).toContain('https://fonts.googleapis.com/css2?family=Inter (net::ERR_INTERNET_DISCONNECTED)');
    expect(message).toContain('https://fonts.gstatic.com/s/manrope/v1/a.woff2 (HTTP 404)');
    expect(message).toContain('Check the network or the Brand\'s font URLs');
  });

  it('says a render whose page did not load was not measured, with the first line of why', () => {
    const timeout = new Error('page.goto: Timeout 30000ms exceeded.\nCall log:\n  - navigating to "file:///w/verify/render.html", waiting until "load"');

    expect(notLoadedMessage(timeout)).toContain('not measured: page.goto: Timeout 30000ms exceeded. A page waits');
    expect(notLoadedMessage(timeout)).not.toContain('Call log');
    expect(notLoadedMessage(timeout)).toContain('Check the network or the Brand\'s font URLs');
    expect(notLoadedMessage('net::ERR_NETWORK_CHANGED')).toContain('not measured: net::ERR_NETWORK_CHANGED.');
  });
});

describe('an element\'s focus ring against the Brand\'s (compareRing)', () => {
  // The Brand's ring as a page computes it (Registry::FOCUS_RING, ink-accent at #0c5fd6).
  const want = { outside: { style: 'solid', width: '2px', offset: '2px', color: 'rgb(12, 95, 214)' }, inside: { style: 'solid', width: '2px', offset: '-2px', color: 'rgb(12, 95, 214)' } };
  const read = (ring = {}, extra = {}) => ({ ring: { style: 'solid', width: '2px', offset: '2px', color: 'rgb(12, 95, 214)', radii: [0, 0, 0, 0], w: 120, h: 40, ...ring }, around: null, cut: { px: 0, by: null }, want, ...extra });
  const failing = (result) => result.checks.filter((check) => check.skipped === undefined && !check.ok).map((check) => check.prop);

  it('holds the Brand\'s ring on either side, nothing cutting it', () => {
    expect(compareRing(read()).ok).toBe(true);
    expect(compareRing(read({ offset: '-2px' })).ok).toBe(true);
    expect(compareRing(read()).checks.map((check) => check.prop)).toEqual(['style', 'width', 'offset', 'colour', 'cut']);
  });

  it('checks an element with no ring for that alone', () => {
    expect(compareRing(read({ style: 'none', width: '0px' })).checks).toEqual([{ prop: 'style', brand: 'solid', render: 'none', ok: false }]);
  });

  it('fails a ring of another width, offset or colour', () => {
    expect(failing(compareRing(read({ width: '1px', offset: '4px', color: 'rgb(220, 40, 40)' })))).toEqual(['width', 'offset', 'colour']);
  });

  it('fails a ring a clip cuts, and square corners on the rounded box the element fills', () => {
    expect(failing(compareRing(read({}, { cut: { px: 4, by: 'player' } })))).toEqual(['cut']);
    expect(compareRing(read({}, { cut: { px: 4, by: 'player' } })).checks.at(-1)).toEqual({ prop: 'cut', brand: 0, render: '4 by player', ok: false });
    expect(failing(compareRing(read({}, { around: [16, 16, 16, 16] })))).toEqual(['corners']);
    expect(compareRing(read({ radii: [16, 16, 16, 16] }, { around: [16, 16, 16, 16] })).ok).toBe(true);
    // A pill's 9999px reads as half its box, on both.
    expect(compareRing(read({ radii: [20, 20, 20, 20] }, { around: [9999, 9999, 9999, 9999] })).ok).toBe(true);
  });

  it('skips a page with no Brand ring to read', () => {
    expect(compareRing(read({}, { want: { outside: null, inside: null } }))).toEqual({ checks: [{ prop: 'ring', skipped: 'no Brand ring on the page' }], ok: true });
  });

  // The media ring of a control over a picture as a page computes it (Registry::MEDIA_RING): a black outline and a white
  // band against it, outside the box or inside it; Tailwind composes the band with its unset ring layers.
  const unset = 'rgba(0, 0, 0, 0) 0px 0px 0px 0px';
  const media = {
    outside: { style: 'solid', width: '2px', offset: '2px', color: 'rgb(0, 0, 0)', shadow: `${unset}, rgb(255, 255, 255) 0px 0px 0px 2px` },
    inside: { style: 'solid', width: '2px', offset: '-2px', color: 'rgb(0, 0, 0)', shadow: `${unset}, rgb(255, 255, 255) 0px 0px 0px 4px inset` },
  };
  const control = (ring = {}, extra = {}) => read({ color: 'rgb(0, 0, 0)', shadow: media.outside.shadow, ...ring }, { want: { ...want, media }, ...extra });

  it('holds a control that draws the media ring\'s band against the media ring, on the band\'s side, and says so', () => {
    expect(compareRing(control())).toMatchObject({ ok: true, against: 'media' });
    expect(compareRing(control({ offset: '-2px', shadow: media.inside.shadow })).ok).toBe(true);
    expect(compareRing(control()).checks.find((check) => check.prop === 'colour')).toMatchObject({ brand: '#000000', ok: true });
  });

  it('fails a media ring on the other side than its band, or in another colour', () => {
    expect(failing(compareRing(control({ offset: '-2px' })))).toEqual(['offset']);
    expect(failing(compareRing(control({ color: 'rgb(12, 95, 214)' })))).toEqual(['colour']);
  });

  it('holds a black ring without its band against the Brand\'s, which it is not, and a page with no media ring against the Brand\'s', () => {
    expect(compareRing(control({ shadow: unset })).against).toBeUndefined();
    expect(failing(compareRing(control({ shadow: unset })))).toEqual(['colour']);
    expect(compareRing(control({}, { want })).against).toBeUndefined();
    expect(compareRing(read({}, { want: { ...want, media: { outside: null, inside: null } } }))).toMatchObject({ ok: true });
  });
});

describe('what «Check automatically» focuses, and how (focusablesIn, keyboardFocus)', () => {
  /**
   * @pre id names it; options override what it reports.
   * @post Returns a stand-in element: tabindex 0, enabled, outside an inert box, rendered and visible.
   */
  const element = (id, options = {}) => ({ id, tabIndex: 0, disabled: false, inert: false, rects: 1, visibility: 'visible', self: false, ...options,
    matches(selector) { return selector === ':disabled' ? this.disabled : this.self; },
    closest() { return this.inert ? {} : null; },
    getClientRects() { return { length: this.rects }; } });
  /**
   * @pre elements are stand-ins in document order, root (when given) the root itself.
   * @post Returns a stand-in document whose root holds them.
   */
  const doc = (elements, root = element('root', { self: false })) => ({
    defaultView: { getComputedStyle: (el) => ({ visibility: el.visibility }) },
    querySelector: (selector) => (selector === '[data-fl-node="root"]' ? { ...root, querySelectorAll: () => elements } : null),
  });
  const ids = (list) => list.map((el) => el.id);

  it('lists what Tab reaches in the HTML focus order: a positive tabindex first, ascending, then the rest in document order', () => {
    const list = focusablesIn({ root: '[data-fl-node="root"]' }, doc([
      element('a'), element('b', { tabIndex: 2 }), element('c'), element('d', { tabIndex: 1 }), element('e', { tabIndex: 2 }),
    ]));

    expect(ids(list)).toEqual(['d', 'b', 'e', 'a', 'c']);
  });

  it('leaves out what Tab skips: tabindex -1, disabled, inside an inert box, not rendered, invisible', () => {
    const list = focusablesIn({ root: '[data-fl-node="root"]' }, doc([
      element('kept'), element('skipped', { tabIndex: -1 }), element('disabled', { disabled: true }), element('inert', { inert: true }),
      element('none', { rects: 0 }), element('hidden', { visibility: 'hidden' }),
    ]));

    expect(ids(list)).toEqual(['kept']);
    expect(focusablesIn({ root: '[data-fl-node="other"]' }, doc([element('a')]))).toEqual([]);
  });

  it('counts the root itself when a visitor focuses it', () => {
    expect(ids(focusablesIn({ root: '[data-fl-node="root"]' }, doc([element('a')], element('root', { self: true }))))).toEqual(['root', 'a']);
  });

  /**
   * @pre knows says whether the browser reads FocusOptions.focusVisible; takes whether the element takes the focus;
   *      visible whether it then matches :focus-visible.
   * @post Returns a stand-in element in a document whose active element starts as another, and that document.
   */
  const focusable = ({ knows = true, takes = true, visible = true } = {}) => {
    const document = { activeElement: null, body: {} };
    const before = { blur: () => { document.activeElement = document.body; } };
    document.activeElement = before;
    const el = {
      ownerDocument: document,
      options: null,
      focus(options) {
        this.options = { preventScroll: options.preventScroll, focusVisible: knows ? options.focusVisible : undefined };
        if (takes) document.activeElement = el;
      },
      matches: (selector) => selector === ':focus-visible' && visible,
    };
    return { el, document, before };
  };

  it('focuses an element as the keyboard shows it, blurring what had the focus, scrolling it into view as Tab does', () => {
    const { el, document } = focusable();

    expect(keyboardFocus(el)).toBe('shown');
    expect(document.activeElement).toBe(el);
    expect(el.options).toEqual({ preventScroll: undefined, focusVisible: true });
  });

  it('says plain where the browser does not know focusVisible or the element shows no keyboard look, and refused where it takes no focus', () => {
    expect(keyboardFocus(focusable({ knows: false }).el)).toBe('plain');
    expect(keyboardFocus(focusable({ visible: false }).el)).toBe('plain');
    expect(keyboardFocus(focusable({ takes: false }).el)).toBe('refused');
  });
});

// Pre:  width and height in px; paint(x, y) returns a pixel's [r, g, b]
// Post: returns the image as ringContrast() reads a shot, {width, height, data} RGBA
const shot = (width, height, paint) => {
  const data = new Uint8ClampedArray(width * height * 4);
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      data.set([...paint(x, y), 255], (y * width + x) * 4);
    }
  }
  return { width, height, data };
};
const rgb = (hex) => [1, 3, 5].map((i) => Number.parseInt(hex.slice(i, i + 2), 16));
// A pixel's signed distance from a rounded box's edge, at its centre: negative inside.
const distance = (b, r) => (x, y) => {
  const [qx, qy] = [Math.abs(x + 0.5 - (b.x + b.w / 2)) - (b.w / 2 - r), Math.abs(y + 0.5 - (b.y + b.h / 2)) - (b.h / 2 - r)];
  return Math.hypot(Math.max(qx, 0), Math.max(qy, 0)) + Math.min(Math.max(qx, qy), 0) - r;
};
// Pre:  rest is a shot; b a box in it with corners of radius r; tones [{from, to, hex}] the ring's bands, from and to
//       in px from the edge (negative inside), on the sides listed (all by default)
// Post: returns the shot of the element focused: rest with the ring drawn over it
const ringed = (rest, b, r, tones, sides = ['top', 'right', 'bottom', 'left']) => shot(rest.width, rest.height, (x, y) => {
  const d = distance(b, r)(x, y);
  const side = Math.abs(x + 0.5 - (b.x + b.w / 2)) / b.w > Math.abs(y + 0.5 - (b.y + b.h / 2)) / b.h ? (x < b.x + b.w / 2 ? 'left' : 'right') : y < b.y + b.h / 2 ? 'top' : 'bottom';
  const tone = sides.includes(side) ? tones.find((t) => d >= t.from && d < t.to) : undefined;
  return tone === undefined ? [...rest.data.slice((y * rest.width + x) * 4, (y * rest.width + x) * 4 + 3)] : rgb(tone.hex);
});
const NAVY = '#062c9c'; // the fill fieldslibrary.com's header paints under its links
const INK_ACCENT = '#0e12f1'; // the page ground's ink-accent there: 1.29:1 on NAVY
const LIGHT_ACCENT = '#a5b4fc'; // a dark ground's lighter accent: 5.7:1 on NAVY
const element = { x: 24, y: 20, w: 120, h: 40 };
const at = (b, r = 0) => ({ ...b, radii: [r, r, r, r], scale: 1 });
const outside = (hex) => [{ from: 2, to: 4, hex }];
const contrastOf = (rest, focused, box, ring = null, open = undefined) => ringContrast({ focused, rest, box, ring: ring === null ? null : rgb(ring), limits: RING_CONTRAST, open });

describe('a focus ring\'s contrast on what it sits on (ringContrast)', () => {
  const navy = shot(168, 80, () => rgb(NAVY));

  it('holds a ring that reads 3:1 on the fill it sits on, along every side', () => {
    expect(contrastOf(navy, ringed(navy, element, 0, outside(LIGHT_ACCENT)), at(element))).toEqual({ sides: { top: 1, right: 1, bottom: 1, left: 1 }, ok: true });
  });

  it('fails the page ground\'s accent on a navy fill, which reads 1.29:1', () => {
    expect(contrastOf(navy, ringed(navy, element, 0, outside(INK_ACCENT)), at(element))).toEqual({ sides: { top: 0, right: 0, bottom: 0, left: 0 }, ok: false });
  });

  it('judges each side on its own', () => {
    expect(contrastOf(navy, ringed(navy, element, 0, outside(LIGHT_ACCENT), ['top', 'bottom']), at(element))).toEqual({ sides: { top: 1, right: 0, bottom: 1, left: 0 }, ok: false });
  });

  it('holds a ring of two tones 9:1 apart on any backdrop, where one tone fails on part of it', () => {
    // From black to white along the element: every grey a photo could put under its top and bottom.
    const sweep = shot(168, 80, (x) => { const v = Math.round((255 * x) / 167); return [v, v, v]; });
    const twoTone = ringed(sweep, element, 0, [{ from: 0, to: 2, hex: '#ffffff' }, { from: 2, to: 4, hex: '#111111' }]);
    const oneTone = ringed(sweep, element, 0, [{ from: 0, to: 4, hex: '#ffffff' }]);

    expect(contrastOf(sweep, twoTone, at(element))).toMatchObject({ sides: { top: 1, bottom: 1 }, ok: true });
    expect(contrastOf(sweep, oneTone, at(element)).ok).toBe(false);
    expect(contrastOf(sweep, oneTone, at(element)).sides.top).toBeLessThan(RING_CONTRAST.share);
  });

  it('holds a ring drawn inside the element, on its own fill', () => {
    const filled = shot(168, 80, (x, y) => (distance(element, 0)(x, y) < 0 ? rgb('#ffffff') : rgb(NAVY)));

    expect(contrastOf(filled, ringed(filled, element, 0, [{ from: -4, to: -2, hex: INK_ACCENT }]), at(element)).ok).toBe(true);
  });

  it('follows the corners\' radius along a side its arcs take up', () => {
    // A pill 100 px tall: at a tenth of its side, its arc lies 20 px inside the box, past a square box's band.
    const tall = shot(200, 140, () => rgb(NAVY));
    const pill = { x: 24, y: 20, w: 150, h: 100 };
    const focused = ringed(tall, pill, 50, outside(LIGHT_ACCENT));

    expect(contrastOf(tall, focused, at(pill, 50))).toEqual({ sides: { top: 1, right: 1, bottom: 1, left: 1 }, ok: true });
    expect(contrastOf(tall, focused, at(pill, 0)).sides.left).toBeLessThan(RING_CONTRAST.share);
  });

  it('judges only the sides in the shots, and nothing when none is', () => {
    const cut = { x: -40, y: 20, w: 120, h: 40 };

    expect(contrastOf(navy, ringed(navy, cut, 0, outside(LIGHT_ACCENT)), at(cut))).toEqual({ sides: { top: 1, right: 1, bottom: 1, left: null }, ok: true });
    expect(contrastOf(navy, navy, at({ x: 400, y: 400, w: 20, h: 20 }))).toEqual({ sides: { top: null, right: null, bottom: null, left: null }, ok: null });
  });

  it('leaves out a side whose ring runs past an edge of the shot where the page goes on, and fails it at the page\'s own end', () => {
    // A box Tab left flush with the screen's bottom, or a box taller than the screen: its ring lies past the shot.
    const low = { x: 24, y: 20, w: 120, h: 60 };
    const high = { x: 24, y: 0, w: 120, h: 40 };

    expect(contrastOf(navy, ringed(navy, low, 0, outside(LIGHT_ACCENT)), at(low), null, { bottom: true })).toEqual({ sides: { top: 1, right: 1, bottom: null, left: 1 }, ok: true });
    expect(contrastOf(navy, ringed(navy, high, 0, outside(LIGHT_ACCENT)), at(high), null, { top: true })).toEqual({ sides: { top: null, right: 1, bottom: 1, left: 1 }, ok: true });
    expect(contrastOf(navy, ringed(navy, low, 0, outside(LIGHT_ACCENT)), at(low))).toEqual({ sides: { top: 1, right: 1, bottom: 0, left: 1 }, ok: false });
  });

  it('holds a ring laid on a line of its own luminance, against the unchanged ground beside it', () => {
    // An active tab's underline, #1f4e79, under the ring: focus changes it by 1.02:1, yet the ring reads 8.9:1 on the white.
    const white = shot(168, 80, () => rgb('#ffffff'));
    const lined = ringed(white, element, 0, [{ from: 2, to: 4, hex: '#1f4e79' }]);
    const focused = ringed(white, element, 0, outside(INK_ACCENT));

    expect(contrastOf(lined, focused, at(element), INK_ACCENT)).toEqual({ sides: { top: 1, right: 1, bottom: 1, left: 1 }, ok: true });
  });

  it('gives the comparison with the pixel beside it only to the ring\'s colour: a fill focus shifts a little, with no ring, fails', () => {
    // #333 to #444 is 1.30:1, and its edge sits beside the white page at 9:1 or more: no indicator, and no pass.
    const white = shot(168, 80, () => rgb('#ffffff'));
    const filled = (hex) => shot(168, 80, (x, y) => (distance(element, 0)(x, y) <= 0 ? rgb(hex) : rgb('#ffffff')));

    expect(contrastOf(filled('#333333'), filled('#444444'), at(element)).ok).toBe(false);
    expect(contrastOf(filled('#333333'), filled('#444444'), at(element), INK_ACCENT).ok).toBe(false);
    expect(contrastOf(white, white, at(element), INK_ACCENT).ok).toBe(false);
  });

  it('fails the same ring on a block of that luminance, and counts no pixel that was the ring\'s colour at rest', () => {
    const white = shot(168, 80, () => rgb('#ffffff'));
    const block = shot(168, 80, (x, y) => (distance(element, 0)(x, y) < 10 ? rgb('#1f4e79') : rgb('#ffffff')));
    const framed = ringed(white, element, 0, outside(INK_ACCENT));

    expect(contrastOf(block, ringed(block, element, 0, outside(INK_ACCENT)), at(element), INK_ACCENT)).toEqual({ sides: { top: 0, right: 0, bottom: 0, left: 0 }, ok: false });
    expect(contrastOf(framed, framed, at(element), INK_ACCENT).ok).toBe(false);
  });

  it('measures its band in CSS px, at the shots\' scale', () => {
    const wide = { x: 48, y: 40, w: 240, h: 80 };
    const twice = shot(336, 160, () => rgb(NAVY));
    // A ring 12 to 14 device px outside the edge: in the band at 2 px per CSS px (16), past it at 1 (8).
    const far = ringed(twice, wide, 0, [{ from: 12, to: 14, hex: LIGHT_ACCENT }]);

    expect(contrastOf(twice, far, { ...at(wide), scale: 2 }).ok).toBe(true);
    expect(contrastOf(twice, far, at(wide)).ok).toBe(false);
  });
});

describe('review noise reductions (tabs, symbols, backdrops, translucent strokes)', () => {
  it('excludes inactive tab panels and duplicate list-panel items from resting box()', () => {
    const structure = {
      nodes: [
        { id: 'section', parent: null, children: ['panel1', 'panel2', 'listPanel'], role: 'container', size: { lg: { box: box(0, 0, 1440, 600) } } },
        { id: 'panel1', parent: 'section', children: [], role: 'container', tab: { panel: 1 }, size: { lg: { box: box(0, 0, 400, 100) } } },
        { id: 'panel2', parent: 'section', children: ['panel2Child'], role: 'container', tab: { panel: 2 }, size: { lg: { box: box(0, 0, 400, 100) } } },
        { id: 'panel2Child', parent: 'panel2', children: [], role: 'text', size: { lg: { box: box(0, 0, 200, 20) } } },
        {
          id: 'listPanel',
          parent: 'section',
          children: [],
          role: 'container',
          tab: { panel: [1, 2] },
          list: {
            items: [
              { boxes: { listPanel: { lg: box(0, 100, 400, 100) } } },
              { boxes: { listPanel: { lg: box(0, 100, 400, 100) } } },
            ],
          },
          size: { lg: { box: box(0, 100, 400, 100) } },
        },
      ],
    };
    const byKey = Object.fromEntries(targetsOf(structure).targets.map((t) => [t.key, t]));

    expect(byKey.panel1.box('lg')).not.toBeNull();
    expect(byKey.panel2.box('lg')).toBeNull();
    expect(byKey.panel2Child.box('lg')).toBeNull();
    expect(byKey.listPanel.box('lg')).not.toBeNull();
    expect(byKey['listPanel#2'].box('lg')).toBeNull();
  });

  it('allows +4 px width slack on text containing Unicode symbols or arrows', () => {
    const structure = {
      nodes: [
        { id: 'section', parent: null, children: ['cta', 'plain'], role: 'container', size: { lg: { box: box(0, 0, 1440, 200) } } },
        { id: 'cta', parent: 'section', children: [], role: 'text', content: 'Explore ↗', size: { lg: { box: box(0, 0, 100, 24) } } },
        { id: 'plain', parent: 'section', children: [], role: 'text', content: 'Explore', size: { lg: { box: box(0, 40, 100, 24) } } },
      ],
    };
    const { targets } = targetsOf(structure);
    const result = compare(targets, {
      section: [box(0, 0, 1440, 200)],
      cta: [box(0, 0, 107, 24)],
      plain: [box(0, 40, 107, 24)],
    }, 'lg');

    expect(result.cta.ok).toBe(true);
    expect(result.plain.ok).toBe(false);
  });

  it('composites translucent colours over ancestor backdrops and checks translucent CSS strokes', () => {
    const target = {
      key: 'note', id: 'note', item: 0, menu: false, parent: null, axis: () => null,
      openBox: () => box(0, 0, 100, 24), box: () => box(0, 0, 100, 24),
      look: () => ({
        role: 'container',
        cms: null,
        shape: null,
        text: null,
        fills: [{ type: 'solid', hex: '#ffffff', opacity: 0.5 }],
        opacity: 1,
        edge: { strokes: [{ type: 'solid', hex: '#ffffff', opacity: 0.5 }], widths: [1, 1, 1, 1], radius: [0, 0, 0, 0], effects: [] },
      }),
    };
    const style = {
      w: 100, h: 24,
      color: 'rgb(255, 255, 255)',
      background: 'rgba(255, 255, 255, 0.5)',
      backdrops: ['rgb(16, 16, 16)'],
      fontSize: '16px', fontWeight: '400', lineHeight: '24px', letterSpacing: '0px',
      visibility: 'visible', opacity: '1',
      borderWidths: ['1px', '1px', '1px', '1px'],
      borderColors: Array(4).fill('rgba(255, 255, 255, 0.5)'),
      outlineWidth: '0px', outlineColor: '', outlineStyle: 'none', boxShadow: 'none', radii: [0, 0, 0, 0],
    };
    const mismatch = { ...style, borderColors: Array(4).fill('rgba(0, 0, 0, 0.5)') };

    expect(compareLooks([target], { note: [style] }, 'lg').note.ok).toBe(true);
    expect(compareLooks([target], { note: [mismatch] }, 'lg').note.checks.find((c) => c.prop === 'stroke').ok).toBe(false);
  });
});
