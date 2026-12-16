/**
 * «Check automatically»'s measurement (docs/figma/ASSEMBLY-LINE.md §9.25, CONTRACTS §8): the import's default preset,
 * as stored, rendered in a frame of the reviewer's own page and measured as Verify measures it
 * (resources/figma/fidelity.js), at every version's design width and at the range check's widths, so the site needs
 * no browser of its own: each node's box and look, and each keyboard focus ring at the design widths. Only the pixel
 * share and each ring's contrast on what it sits on (RING_CONTRAST) are left out: a page cannot photograph a frame.
 */
import { FOCUS_STOPS, TOLERANCE, compare, compareLooks, compareRing, cutIn, focusablesIn, hideAdded, keyboardFocus, layoutIn, lookScore, measureIn, nodesById, rangeProblems, rangeWidths, ringIn, settleIn, styleIn, targetsOf, unloadedIn, unloadedMessage, widthsOf } from '../../../figma/fidelity.js';
import { frameLoaded, measuringFrame } from '../preview/measuringFrame';
import type { LineMeasureSpec } from './types';

/**
 * Why a check walked no focus: the browser cannot show the keyboard's look, or the focus kept reaching new elements
 * past FOCUS_STOPS at a design width. Null when it walked every width.
 */
export type Unwalked = { reason: 'browser' } | { reason: 'stops'; width: number } | null;

/**
 * @pre spec is LineApi::measure()'s; host is the reviewer's document.
 * @post Loads spec.previewUrl in a frame of host that takes no room and no pointer, and resolves to {report, unwalked}:
 *       report the figma-fidelity@1 report Verify writes, without pixels: per version {width, score, nodes, looks,
 *       focus}, measured at its design width, then the range check's widths against their version's; onWidth(width) is
 *       told each width before it is measured. The focus is walked as Verify's walk tabs (focusAt()); where it cannot
 *       be (unwalked says why) the report holds no focus at all, so the check reads no focus and resolves none of its
 *       problems. The frame is removed and host's focus and scroll are as they were, whatever happens; rejects when
 *       the preview does not load, and with unloadedMessage() when a font or a stylesheet it asked for did not load,
 *       which no measurement reports: the check records nothing then, so the line's problems stay as they are.
 */
export async function measureImport(spec: LineMeasureSpec, host: Document, onWidth: (width: number) => void): Promise<{ report: Record<string, unknown>; unwalked: Unwalked }> {
  const { structure } = spec;
  // The walk focuses elements of the frame, which takes the focus from the reviewer's page: it is given back after.
  const held = host.activeElement as HTMLElement | null | undefined;
  const page = host.defaultView;
  const [pageX, pageY] = [page?.scrollX ?? 0, page?.scrollY ?? 0];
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
    /**
     * @pre doc is settled at a version's design width.
     * @post Returns Verify's focus measure at that width ({reached, rings, score}, CONTRACTS §8), walked as its Tab walk
     *       moves: from the first element a visitor reaches with Tab (focusablesIn()), each given the keyboard's focus
     *       (keyboardFocus(), which scrolls it into view as Tab does), settled, its ring read and checked as Verify's
     *       walk does (ringIn(), cutIn(), compareRing()), then on to the next in the focus order as it stands now (what
     *       the focus opened counts), until none is left or it comes back to one it reached; an element that takes no
     *       focus, or lies in no node, is passed. 'browser' when the browser does not show the keyboard's look, 'stops'
     *       when a next element is left after FOCUS_STOPS. The frame is left blurred, every box the focus scrolled
     *       scrolled back.
     */
    const focusAt = async (): Promise<{ reached: number; rings: Array<Record<string, unknown>>; score: { checks: number; within: number } } | 'browser' | 'stops'> => {
      const scrolled = new Map<Element, [number, number]>();
      const passed = new Set<Element>();
      const rings: Array<{ checks: Array<Record<string, unknown>>; ok: boolean } & Record<string, unknown>> = [];
      try {
        for (let element = focusablesIn({ root }, doc)[0]; element !== undefined && !passed.has(element);) {
          if (passed.size === FOCUS_STOPS) {
            return 'stops';
          }
          passed.add(element);
          for (let box = element.parentElement; box !== null; box = box.parentElement) {
            if (!scrolled.has(box)) {
              scrolled.set(box, [box.scrollLeft, box.scrollTop]);
            }
          }
          const shown = keyboardFocus(element);
          if (shown === 'plain') {
            return 'browser';
          }
          if (shown === 'shown') {
            await settleIn(doc);
            const read = ringIn({ root }, doc);
            const cut = read === null ? null : cutIn({}, doc);
            if (read !== null && cut !== null) {
              rings.push({ key: read.key, ring: read.ring, around: read.around, want: read.want, cut, ...compareRing({ ring: read.ring, around: read.around, cut, want: read.want }) });
            }
          }
          const order = focusablesIn({ root }, doc);
          const now = order.indexOf(element);
          element = now < 0 ? undefined : order[now + 1];
        }
      } finally {
        (doc.activeElement as HTMLElement | null)?.blur();
        for (const [box, [left, top]] of scrolled) {
          box.scrollLeft = left;
          box.scrollTop = top;
        }
      }
      return { reached: rings.length, rings, score: lookScore(rings) };
    };
    const breakpoints: Record<string, Record<string, unknown>> = {};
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
    // The focus is walked last, as Verify walks it on a page of its own: what focusing scrolls or moves (a carousel
    // brings its focused slide in) is then in no box, look or range measured.
    let walked: Record<string, Exclude<Awaited<ReturnType<typeof focusAt>>, string>> | null = {};
    let unwalked: Unwalked = null;
    for (const [bp, width] of Object.entries(widths)) {
      onWidth(width);
      await at(width);
      const focus = await focusAt();
      if (typeof focus === 'string') {
        [walked, unwalked] = [null, focus === 'stops' ? { reason: 'stops', width } : { reason: 'browser' }];
        break;
      }
      walked[bp] = focus;
    }
    for (const [bp, focus] of Object.entries(walked ?? {})) {
      breakpoints[bp]!.focus = focus;
    }
    const focused = walked && Object.values(walked).reduce((sum, focus) => ({ checks: sum.checks + focus.score.checks, within: sum.within + focus.score.within }), { checks: 0, within: 0 });

    const report = {
      schema: 'figma-fidelity@1',
      handle: structure.handle,
      tolerancePx: TOLERANCE,
      score: { nodes: total, withinTolerance: within, ratio: total === 0 ? 1 : Math.round((within / total) * 1000) / 1000 },
      looks: looked,
      ...(focused === null ? {} : { focus: focused }),
      breakpoints,
      range,
    };
    return { report, unwalked };
  } finally {
    frame.remove();
    held?.focus?.({ preventScroll: true });
    page?.scrollTo(pageX, pageY);
  }
}
