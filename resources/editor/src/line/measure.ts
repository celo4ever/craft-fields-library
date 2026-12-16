/**
 * «Check automatically»'s measurement (docs/figma/ASSEMBLY-LINE.md §9.25, CONTRACTS §8): the import's default preset,
 * as stored, rendered in a frame of the reviewer's own page and measured as Verify measures it
 * (resources/figma/fidelity.js), at every version's design width and at the range check's widths, so the site needs
 * no browser of its own: each node's box and look. Only the pixel share is left out: a page cannot photograph a frame.
 */
import { TOLERANCE, compare, compareLooks, hideAdded, layoutIn, lookScore, measureIn, nodesById, rangeProblems, rangeWidths, settleIn, styleIn, targetsOf, unloadedIn, unloadedMessage, widthsOf } from '../../../figma/fidelity.js';
import { frameLoaded, measuringFrame } from '../preview/measuringFrame';
import type { LineMeasureSpec } from './types';

/**
 * @pre spec is LineApi::measure()'s; host is the reviewer's document.
 * @post Loads spec.previewUrl in a frame of host that takes no room and no pointer, and resolves to the
 *       figma-fidelity@1 report Verify writes, without pixels: per version {width, score, nodes, looks}, measured at its
 *       design width, then the range check's widths against their version's; onWidth(width) is told each width
 *       before it is measured. The frame is removed whatever happens; rejects when the preview does not load, and
 *       with unloadedMessage() when a font or a stylesheet it asked for did not load, which no measurement reports:
 *       the check records nothing then, so the line's problems stay as they are.
 */
export async function measureImport(spec: LineMeasureSpec, host: Document, onWidth: (width: number) => void): Promise<Record<string, unknown>> {
  const { structure } = spec;
  const { targets, switched } = targetsOf(structure);
  const byId = nodesById(structure);
  const widths = widthsOf(structure);
  const root = `[data-fl-node="${String(structure.root)}"]`;
  const frame = measuringFrame(host, spec.previewUrl);
  try {
    await frameLoaded(frame);
    const doc = frame.contentDocument;
    if (doc === null) {
      throw new Error('The preview could not be read.');
    }
    // Verify measures without scrollbars (headless Chromium hides them); a classic scrollbar would take its width off
    // the layout's.
    const bars = doc.createElement('style');
    bars.textContent = 'html { scrollbar-width: none; } ::-webkit-scrollbar { display: none; }';
    doc.head.append(bars);
    // Measured as Verify measures: without what the build added that Figma never drew (a form's place).
    hideAdded(Object.keys(byId), doc);
    const at = async (width: number): Promise<void> => {
      frame.style.width = `${width}px`;
      await settleIn(doc);
      const unloaded = unloadedIn(doc);
      if (unloaded.length > 0) {
        throw new Error(unloadedMessage(unloaded));
      }
    };
    const breakpoints: Record<string, unknown> = {};
    let total = 0;
    let within = 0;
    const looked = { checks: 0, within: 0 };
    for (const [bp, width] of Object.entries(widths)) {
      onWidth(width);
      await at(width);
      const nodes = compare(targets, measureIn({ root, switched }, doc), bp);
      const matched = Object.values(nodes).filter((node) => node.ok).length;
      const looks = compareLooks(targets, styleIn({ switched }, doc), bp);
      const score = lookScore(looks);
      total += targets.length;
      within += matched;
      looked.checks += score.checks;
      looked.within += score.within;
      breakpoints[bp] = { width, score: { nodes: targets.length, withinTolerance: matched, ratio: Math.round((matched / targets.length) * 1000) / 1000 }, nodes, looks: { score, nodes: looks } };
    }
    const range = [];
    for (const [bp, list] of Object.entries(rangeWidths(widths))) {
      await at(widths[bp] ?? 0);
      const design = layoutIn(doc);
      for (const width of list) {
        onWidth(width);
        await at(width);
        range.push({ breakpoint: bp, width, problems: rangeProblems(byId, design, layoutIn(doc), width, bp) });
      }
    }

    return {
      schema: 'figma-fidelity@1',
      handle: structure.handle,
      tolerancePx: TOLERANCE,
      score: { nodes: total, withinTolerance: within, ratio: total === 0 ? 1 : Math.round((within / total) * 1000) / 1000 },
      looks: looked,
      breakpoints,
      range,
    };
  } finally {
    frame.remove();
  }
}
