// The bench's measures and gates (resources/figma/bench.mjs): a fixture's row from its fidelity and plan issues,
// what counts as a regression against the baseline, and the fidelity targets with the causes written for missing them.
import { PIXEL_LIMIT, PIXEL_TARGET, compare, measure, targets } from '../../resources/figma/bench.mjs';

const fidelity = (overrides = {}) => ({
  score: { nodes: 10, withinTolerance: 10 },
  pixels: { differing: 2.5, hover: null },
  breakpoints: { base: { tabs: { 2: { pixels: { differing: 3 } } } }, lg: { tabs: { 2: { pixels: { differing: 4 } } }, items: { card: { pixels: { differing: 1 } } } } },
  presets: { dark: { differing: 5 }, light: { differing: null } },
  range: [{ problems: [{ kind: 'overflow' }] }, { problems: [] }],
  ...overrides,
});
const issue = (code, severity) => ({ code, severity });
const issues = [issue('interpret.layer.hidden', 'info'), issue('translate.value.exact', 'info'), issue('contract.token', 'error'), issue('contract.text_size', 'warning'), issue('model.image.sample', 'info')];

describe('the bench (bench.mjs)', () => {
  it('measures a fixture: its nodes, its pixels per state, its range problems, its issues by severity and module, and its engine', () => {
    expect(measure(fidelity(), issues)).toEqual({
      nodes: 10, withinTolerance: 10, pixelsDiffering: 2.5, hoverPixelsDiffering: null,
      tabPixelsDiffering: 3.5, itemPixelsDiffering: 1, presetPixelsDiffering: 5, menuPixelsDiffering: null, menuNodes: 0, menuWithinTolerance: 0, looks: null, looksWithin: null, focus: null, focusWithin: null, contrast: null, contrastWithin: null, rangeProblems: 1,
      issues: { info: 3, warning: 1, error: 1 },
      byModule: { interpret: 1, translate: 1, model: 1, contract: 2 },
      engine: 'chromium',
    });
  });

  it('counts the look checks a report compared and those that hold, and gates a run that holds fewer, in every engine', () => {
    const row = measure(fidelity({ looks: { checks: 40, within: 40 } }), issues);
    const worse = measure(fidelity({ looks: { checks: 40, within: 38 } }), issues);

    expect([row.looks, row.looksWithin]).toEqual([40, 40]);
    expect(compare(worse, row)).toEqual({ change: '+0 nodes, 0 % pixels, +2 looks off  REGRESSION', regressed: true });
    expect(compare(row, measure(fidelity(), issues)).regressed).toBe(false);
    expect(targets({ ...worse, engine: 'webkit' }).missed).toContain('looks 2 look checks off');
    expect(targets(worse, { looks: 'a measured cause' }).known).toContain('looks');
    expect(targets(row, { looks: 'a cause no longer needed' }).stale).toContain('looks');
  });

  it('counts the focus checks a report compared and those that hold, and gates a run that holds fewer, in every engine', () => {
    const row = measure(fidelity({ focus: { checks: 12, within: 12 } }), issues);
    const worse = measure(fidelity({ focus: { checks: 12, within: 11 } }), issues);

    expect([row.focus, row.focusWithin]).toEqual([12, 12]);
    expect(compare(worse, row)).toEqual({ change: '+0 nodes, 0 % pixels, +1 focus off  REGRESSION', regressed: true });
    // A baseline from before the walk counts none off.
    expect(compare(row, measure(fidelity(), issues)).regressed).toBe(false);
    expect(targets({ ...worse, engine: 'firefox' }).missed).toContain('focus 1 focus checks off');
    expect(targets(worse, { focus: 'a measured cause' }).known).toContain('focus');
  });

  it('counts the rings whose contrast a report measured and those that hold, and gates a run where more cannot be seen', () => {
    const row = measure(fidelity({ contrast: { rings: 6, within: 5 } }), issues);
    const worse = measure(fidelity({ contrast: { rings: 6, within: 3 } }), issues);

    expect([row.contrast, row.contrastWithin]).toEqual([6, 5]);
    expect(compare(worse, row)).toEqual({ change: '+0 nodes, 0 % pixels, +2 rings unseen  REGRESSION', regressed: true });
    // A baseline from before the measure counts none unseen, and a run that sees more is no regression.
    expect(compare(row, measure(fidelity(), issues)).regressed).toBe(true);
    expect(compare(row, worse).regressed).toBe(false);
    expect(targets({ ...worse, engine: 'webkit' }).missed).toContain('contrast 3 rings unseen on what they sit on');
    expect(targets(worse, { contrast: 'its links sit on a fill that declares no ground' }).known).toContain('contrast');
  });

  it('passes a run no worse than its baseline, and calls a new fixture new', () => {
    const row = measure(fidelity(), issues);

    expect(compare(row, row)).toEqual({ change: '+0 nodes, 0 % pixels', regressed: false });
    expect(compare(row, undefined)).toEqual({ change: 'new', regressed: false });
    expect(compare(measure(fidelity({ pixels: { differing: 2.9, hover: null } }), issues), row).regressed).toBe(false);
  });

  it('fails a run that loses nodes, gains pixels or range problems, or gains errors or contract issues', () => {
    const row = measure(fidelity(), issues);
    const worse = (fid, list = issues) => compare(measure(fid, list), row);

    expect(worse(fidelity({ score: { nodes: 10, withinTolerance: 9 } })).regressed).toBe(true);
    expect(worse(fidelity({ pixels: { differing: 3.1, hover: null } })).regressed).toBe(true);
    expect(worse(fidelity({ range: [{ problems: [{}, {}] }] })).regressed).toBe(true);
    expect(worse(fidelity(), [...issues, issue('translate.vocabulary.missing', 'error')])).toEqual({ change: '+0 nodes, 0 % pixels, +1 errors  REGRESSION', regressed: true });
    expect(worse(fidelity(), [...issues, issue('contract.scale', 'warning')])).toEqual({ change: '+0 nodes, 0 % pixels, +1 contract issues  REGRESSION', regressed: true });
  });

  it('measures a phone menu open (C16) and fails a run whose open menu loses nodes or gains pixels', () => {
    const menu = (within, differing) => fidelity({ breakpoints: { base: { menu: { pixels: { differing }, score: { nodes: 7, withinTolerance: within } } }, lg: {} } });
    const row = measure(menu(7, 2), issues);

    expect([row.menuPixelsDiffering, row.menuNodes, row.menuWithinTolerance]).toEqual([2, 7, 7]);
    expect(compare(measure(menu(6, 2), issues), row)).toEqual({ change: '+0 nodes, 0 % pixels, -1 menu nodes  REGRESSION', regressed: true });
    expect(compare(measure(menu(7, 2.6), issues), row).regressed).toBe(true);
    expect(compare(row, { ...row, menuPixelsDiffering: undefined, menuWithinTolerance: undefined }).regressed).toBe(false);
  });

  it('gates contract issues only against a baseline that counts them', () => {
    const row = measure(fidelity(), issues);
    const { contract, ...older } = row.byModule;

    expect(compare(measure(fidelity(), [...issues, issue('contract.scale', 'warning')]), { ...row, byModule: older }).regressed).toBe(false);
  });

  describe('the fidelity targets (targets)', () => {
    // A row that meets every target: all boxes within, every pixel measure under the target, no range problem or error.
    const row = (overrides = {}) => ({ ...measure(fidelity({ pixels: { differing: 2.5, hover: 1 }, breakpoints: {}, presets: {}, range: [] }), []), ...overrides });

    it('meets them with every box within, every pixel measure at the target or under, and no range problem or error', () => {
      expect(targets(row())).toEqual({ known: [], missed: [], stale: [] });
      expect(targets(row({ pixelsDiffering: PIXEL_TARGET })).missed).toEqual([]);
    });

    it('misses one with no cause written, and names it with its value', () => {
      expect(targets(row({ withinTolerance: 8, pixelsDiffering: 3.4, rangeProblems: 1, issues: { info: 0, warning: 0, error: 2 } })).missed).toEqual([
        'nodes 2 out of tolerance', 'pixels 3.4 % > 3 %', 'range 1 range problems', 'errors 2 errors',
      ]);
      expect(targets(row({ menuNodes: 7, menuWithinTolerance: 6, hoverPixelsDiffering: 3.2 })).missed).toEqual(['menuNodes 1 out of tolerance with the menu open', 'hover 3.2 % > 3 %']);
    });

    it('takes a target missed for a written cause as known, but never past the pixel limit', () => {
      const known = { nodes: 'a text wraps once', pixels: 'glyphs drift' };

      expect(targets(row({ withinTolerance: 9, pixelsDiffering: 4.5 }), known)).toEqual({ known: ['nodes', 'pixels'], missed: [], stale: [] });
      expect(targets(row({ pixelsDiffering: PIXEL_LIMIT + 0.2 }), known).missed).toEqual([`pixels ${PIXEL_LIMIT + 0.2} % > ${PIXEL_LIMIT} % limit`]);
    });

    it('holds every engine to the boxes, the range and the errors, and only Chromium to the pixels', () => {
      const webkit = row({ engine: 'webkit', pixelsDiffering: PIXEL_LIMIT + 1, hoverPixelsDiffering: 4 });

      expect(measure(fidelity({ engine: 'firefox', pixels: { differing: 1, hover: null }, breakpoints: {}, presets: {}, range: [] }), []).engine).toBe('firefox');
      expect(measure(fidelity({ pixels: { differing: 1, hover: null }, breakpoints: {}, presets: {}, range: [] }), []).engine).toBe('chromium');
      expect(targets(webkit)).toEqual({ known: [], missed: [], stale: [] });
      expect(targets({ ...webkit, withinTolerance: 9, rangeProblems: 1 }).missed).toEqual(['nodes 1 out of tolerance', 'range 1 range problems']);
    });

    it('says when a written cause is no longer needed, and leaves a measure a fixture lacks alone', () => {
      expect(targets(row(), { items: 'the hovered card grows' })).toEqual({ known: [], missed: [], stale: ['items'] });
      expect(targets(row({ tabPixelsDiffering: null, rangeProblems: null }))).toEqual({ known: [], missed: [], stale: [] });
    });
  });
});
