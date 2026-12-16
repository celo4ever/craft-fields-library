// The bench's measures and its gates (bin/figma-bench, bench-report.mjs), apart from the files so they are tested:
// what a fixture's verify/fidelity.json and plan issues give, whether a run is worse than its baseline, and whether
// it meets the fidelity targets or has a cause written for each one it misses.

// Pre:  values are numbers
// Post: returns their mean to two decimals, or null when there are none
export const mean = (values) => (values.length === 0 ? null : Math.round((values.reduce((a, b) => a + b, 0) / values.length) * 100) / 100);

// Pre:  before and after are a measure of the baseline and of this run, null when a run has none
// Post: returns after − before to two decimals, 0 when either is missing
export const delta = (after, before) => (after === null || after === undefined || before === null || before === undefined ? 0 : Math.round((after - before) * 100) / 100);

// The modules whose issues the bench counts apart: a code names its module first, or the design contract's rule
// ('contract.token'), whichever module finds it (docs/figma/CONTRACTS.md §1).
export const MODULES = ['interpret', 'translate', 'model', 'contract'];

// Pixels may differ by this much more than the baseline before the bench calls it a regression: a render's
// antialiasing moves a few tenths of a percent between runs.
export const PIXEL_SLACK = 0.5;

// Pre:  fidelity is a fixture's verify/fidelity.json (figma-fidelity@1); issues are its plan's issues (structure,
//       styles and content)
// Post: returns the fixture's row: its nodes within tolerance, its differing pixels at rest, on hover, per tab, per
//       item hover, per preset and with its phone menu open (means; the open menu's nodes, and those within
//       tolerance, too),
//       its look checks and those that hold (null for a report from before looks), its focus checks and those that
//       hold (null for a report from before the focus walk), its rings whose contrast was measured and those that hold
//       (null for a report from before the measure),
//       its range problems, its issues by severity and by module, and the engine it was shot in
export function measure(fidelity, issues) {
  const count = (severity) => issues.filter((issue) => issue.severity === severity).length;

  return {
    nodes: fidelity.score.nodes,
    withinTolerance: fidelity.score.withinTolerance,
    pixelsDiffering: fidelity.pixels.differing,
    hoverPixelsDiffering: fidelity.pixels.hover ?? null,
    tabPixelsDiffering: mean(Object.values(fidelity.breakpoints).flatMap((b) => Object.values(b.tabs ?? {}).map((t) => t.pixels.differing))),
    itemPixelsDiffering: mean(Object.values(fidelity.breakpoints).flatMap((b) => Object.values(b.items ?? {}).map((t) => t.pixels.differing))),
    presetPixelsDiffering: mean(Object.values(fidelity.presets ?? {}).map((p) => p.differing).filter((d) => d !== null)),
    menuPixelsDiffering: mean(Object.values(fidelity.breakpoints).filter((b) => b.menu).map((b) => b.menu.pixels.differing)),
    menuNodes: Object.values(fidelity.breakpoints).filter((b) => b.menu).reduce((sum, b) => sum + b.menu.score.nodes, 0),
    menuWithinTolerance: Object.values(fidelity.breakpoints).filter((b) => b.menu).reduce((sum, b) => sum + b.menu.score.withinTolerance, 0),
    looks: fidelity.looks?.checks ?? null,
    looksWithin: fidelity.looks?.within ?? null,
    focus: fidelity.focus?.checks ?? null,
    focusWithin: fidelity.focus?.within ?? null,
    contrast: fidelity.contrast?.rings ?? null,
    contrastWithin: fidelity.contrast?.within ?? null,
    rangeProblems: fidelity.range ? fidelity.range.reduce((sum, r) => sum + r.problems.length, 0) : null,
    issues: { info: count('info'), warning: count('warning'), error: count('error') },
    byModule: Object.fromEntries(MODULES.map((module) => [module, issues.filter((issue) => issue.code.startsWith(module + '.')).length])),
    engine: fidelity.engine ?? 'chromium',
  };
}

// Pre:  result is measure()'s row of this run; before the baseline's row of the fixture, or undefined for a new one
// Post: returns {change, regressed}: the change in words ('new' for a new fixture), and whether the run regressed:
//       fewer nodes within tolerance (the open menu's too), more look or focus checks off, more rings that cannot be
//       seen on what they sit on, more than PIXEL_SLACK % more
//       differing pixels in any measure, more range problems, more errors, or more contract issues than a baseline
//       that counts them
export function compare(result, before) {
  if (!before) {
    return { change: 'new', regressed: false };
  }
  const nodes = result.withinTolerance - before.withinTolerance;
  const pixels = delta(result.pixelsDiffering, before.pixelsDiffering);
  const moved = {
    'on hover': delta(result.hoverPixelsDiffering, before.hoverPixelsDiffering),
    tabs: delta(result.tabPixelsDiffering, before.tabPixelsDiffering),
    items: delta(result.itemPixelsDiffering, before.itemPixelsDiffering),
    presets: delta(result.presetPixelsDiffering, before.presetPixelsDiffering),
    menu: delta(result.menuPixelsDiffering, before.menuPixelsDiffering ?? null),
  };
  const menuNodes = (result.menuWithinTolerance ?? 0) - (before.menuWithinTolerance ?? 0);
  const looksOff = (row) => (row.looks ?? 0) - (row.looksWithin ?? 0);
  const looks = looksOff(result) - looksOff(before);
  const focusOff = (row) => (row.focus ?? 0) - (row.focusWithin ?? 0);
  const focus = focusOff(result) - focusOff(before);
  const contrastOff = (row) => (row.contrast ?? 0) - (row.contrastWithin ?? 0);
  const contrast = contrastOff(result) - contrastOff(before);
  const range = delta(result.rangeProblems, before.rangeProblems);
  const errors = result.issues.error - before.issues.error;
  const contract = delta(result.byModule.contract, before.byModule?.contract);
  const signed = (n) => `${n > 0 ? '+' : ''}${n}`;
  let change = `${nodes >= 0 ? '+' : ''}${nodes} nodes, ${pixels > 0 ? '+' : ''}${pixels} % pixels`
    + (menuNodes === 0 ? '' : `, ${signed(menuNodes)} menu nodes`)
    + (looks === 0 ? '' : `, ${signed(looks)} looks off`)
    + (focus === 0 ? '' : `, ${signed(focus)} focus off`)
    + (contrast === 0 ? '' : `, ${signed(contrast)} rings unseen`)
    + Object.entries(moved).filter(([, d]) => d !== 0).map(([what, d]) => `, ${signed(d)} % ${what}`).join('')
    + (range === 0 ? '' : `, ${signed(range)} range problems`)
    + (errors === 0 ? '' : `, ${signed(errors)} errors`)
    + (contract === 0 ? '' : `, ${signed(contract)} contract issues`);
  const regressed = nodes < 0 || menuNodes < 0 || looks > 0 || focus > 0 || contrast > 0 || pixels > PIXEL_SLACK || Object.values(moved).some((d) => d > PIXEL_SLACK) || range > 0 || errors > 0 || contract > 0;
  if (regressed) {
    change += '  REGRESSION';
  }

  return { change, regressed };
}

// The fidelity targets (owner decision D13, 2026-10-28): every node box within tolerance, the open menu's too; every
// look check holding (2026-11-10, in every engine: a computed style is not drawn), and every focus check (2026-12-16,
// the Brand's ring on each element the keyboard reaches, nothing cutting it), and every ring seen on what it sits on
// (2026-12-16, RING_CONTRAST: by pixels, in every engine); at
// most PIXEL_TARGET % of pixels differing in every pixel measure; no range problem and no plan error. A fixture that
// misses one names its cause in its fixture.json (`known`), except past PIXEL_LIMIT %, which nothing excuses.
export const PIXEL_TARGET = 3;
export const PIXEL_LIMIT = 5;
const none = (key, read, what) => ({ key, read, target: 0, unit: ` ${what}` });
const pixels = (key, read) => ({ key, read, target: PIXEL_TARGET, limit: PIXEL_LIMIT, unit: ' %', pixel: true });
export const TARGETS = [
  none('nodes', (r) => r.nodes - r.withinTolerance, 'out of tolerance'),
  none('menuNodes', (r) => (r.menuNodes ?? 0) - (r.menuWithinTolerance ?? 0), 'out of tolerance with the menu open'),
  none('looks', (r) => (r.looks === null || r.looks === undefined ? null : r.looks - r.looksWithin), 'look checks off'),
  none('focus', (r) => (r.focus === null || r.focus === undefined ? null : r.focus - r.focusWithin), 'focus checks off'),
  none('contrast', (r) => (r.contrast === null || r.contrast === undefined ? null : r.contrast - r.contrastWithin), 'rings unseen on what they sit on'),
  pixels('pixels', (r) => r.pixelsDiffering),
  pixels('hover', (r) => r.hoverPixelsDiffering),
  pixels('tabs', (r) => r.tabPixelsDiffering),
  pixels('items', (r) => r.itemPixelsDiffering),
  pixels('presets', (r) => r.presetPixelsDiffering),
  pixels('menu', (r) => r.menuPixelsDiffering),
  none('range', (r) => r.rangeProblems, 'range problems'),
  none('errors', (r) => r.issues.error, 'errors'),
];

// Pre:  result is measure()'s row of this run; known maps a TARGETS key to the cause the fixture's fixture.json
//       writes for missing it
// Post: returns {known, missed, stale}: the keys of the targets it misses for a written cause; the targets it misses
//       with none, or past PIXEL_LIMIT, in words ('pixels 3.4 % > 3 %'); and the keys whose cause it no longer needs.
//       The pixel targets hold in Chromium only, the engine they were set in: another draws text its own way, both
//       against Chromium and against Figma, so there its pixels are measured and its boxes held to the same tolerance
export function targets(result, known = {}) {
  const out = { known: [], missed: [], stale: [] };
  for (const { key, read, target, limit, unit, pixel } of TARGETS) {
    if (pixel && (result.engine ?? 'chromium') !== 'chromium') {
      continue;
    }
    const value = read(result) ?? null;
    const past = limit !== undefined && value !== null && value > limit;
    if (value === null || value <= target) {
      if (key in known) out.stale.push(key);
    } else if (key in known && !past) {
      out.known.push(key);
    } else {
      out.missed.push(`${key} ${value}${unit}` + (past ? ` > ${limit} % limit` : target === 0 ? '' : ` > ${target} %`));
    }
  }

  return out;
}
