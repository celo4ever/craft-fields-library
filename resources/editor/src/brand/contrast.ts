/**
 * The Brand contrast check (docs/specs/A11Y.md §3): axe-core's `color-contrast` rule, the one the accessibility specs
 * gate, run inside a preview frame over a preset rendered with the draft Brand, so the texts a Brand would put
 * below WCAG AA show before it is saved. The render is measured rather than token pairs deduced, since a text's
 * background depends on its tree, its section and its layers. Advisory, like the other Brand audits.
 */
import type { AxeResults, NodeResult } from 'axe-core';
import axeUrl from 'axe-core/axe.min.js?url';
import { settleIn } from '../../../figma/fidelity.js';
import { buildUrl } from '../api/http';
import { frameLoaded, measuringFrame } from '../preview/measuringFrame';
import type { PreviewPreset } from './types';

/** Texts of one element of a preset below AA, with the same colours. */
export interface ContrastFailure {
  /** The element: the closest `data-fl-node`, or null outside every node. */
  readonly node: string | null;
  readonly ratio: number;
  /** 4.5, or 3 for large text. */
  readonly required: number;
  readonly fg: string;
  readonly bg: string;
  /** How many texts of that element fail with these colours. */
  readonly count: number;
}

/** A render's contrast. */
export interface ContrastResult {
  readonly failing: ReadonlyArray<ContrastFailure>;
  /** The texts axe cannot decide: over an image or a gradient. */
  readonly unmeasured: number;
}

/** A preset's contrast under the draft. */
export interface PresetContrast {
  readonly preset: PreviewPreset;
  readonly result: ContrastResult;
}

/** The width the check renders at: the accessibility specs' viewport. */
export const CHECK_WIDTH = 1600;

const RULE = 'color-contrast';

type AxeApi = typeof import('axe-core');

/**
 * @pre results come from axe.run() with RULE; nodeOf maps an axe target selector to its element's node id.
 * @post Returns the failing texts of RULE grouped by node and colours, in order of appearance, and the count of
 *       its incomplete texts.
 */
export function findingsOf(results: Pick<AxeResults, 'violations' | 'incomplete'>, nodeOf: (selector: string) => string | null): ContrastResult {
  const groups = new Map<string, ContrastFailure>();
  for (const node of results.violations.filter((rule) => rule.id === RULE).flatMap((rule) => rule.nodes)) {
    const data = node.any.find((check) => check.id === RULE)?.data as { fgColor?: string; bgColor?: string; contrastRatio?: number; expectedContrastRatio?: string } | undefined;
    if (data?.fgColor === undefined || data.bgColor === undefined) {
      continue;
    }
    const failure = { node: nodeOf(selectorOf(node)), ratio: data.contrastRatio ?? 0, required: parseFloat(data.expectedContrastRatio ?? '4.5'), fg: data.fgColor, bg: data.bgColor };
    const key = `${failure.node}|${failure.fg}|${failure.bg}|${failure.ratio}`;
    const seen = groups.get(key);
    groups.set(key, { ...failure, count: (seen?.count ?? 0) + 1 });
  }
  const unmeasured = results.incomplete.filter((rule) => rule.id === RULE).reduce((sum, rule) => sum + rule.nodes.length, 0);
  return { failing: [...groups.values()], unmeasured };
}

/**
 * @pre none.
 * @post Returns the selector of node's element in its own document (the last of a frame or shadow path).
 */
function selectorOf(node: NodeResult): string {
  const last = node.target[node.target.length - 1];
  return Array.isArray(last) ? String(last[last.length - 1] ?? '') : String(last ?? '');
}

/**
 * @pre doc is a same-origin document.
 * @post Resolves to doc's window's axe, loading the axe-core script into doc once.
 */
async function axeIn(doc: Document): Promise<AxeApi> {
  const view = doc.defaultView as (Window & { axe?: AxeApi }) | null;
  if (view === null) {
    throw new Error('The preview has no window.');
  }
  if (view.axe === undefined) {
    await new Promise<void>((resolve, reject) => {
      const script = doc.createElement('script');
      script.src = axeUrl;
      script.addEventListener('load', () => resolve(), { once: true });
      script.addEventListener('error', () => reject(new Error('The contrast check could not load axe-core.')), { once: true });
      doc.head.append(script);
    });
  }
  if (view.axe === undefined) {
    throw new Error('The contrast check could not load axe-core.');
  }
  return view.axe;
}

/**
 * @pre doc is a same-origin preview frame's document, styled as it should be measured.
 * @post Resolves to the contrast of every text in doc, each failing element named by its closest data-fl-node.
 */
export async function contrastIn(doc: Document): Promise<ContrastResult> {
  const axe = await axeIn(doc);
  const results = await axe.run(doc, { runOnly: { type: 'rule', values: [RULE] }, resultTypes: ['violations', 'incomplete'] });
  return findingsOf(results, (selector) => {
    try {
      return doc.querySelector(selector)?.closest('[data-fl-node]')?.getAttribute('data-fl-node') ?? null;
    } catch {
      return null;
    }
  });
}

/**
 * @pre none.
 * @post Resolves when promise settles or rejects immediately with AbortError if signal aborts.
 */
function abortable<T>(promise: Promise<T>, signal?: AbortSignal): Promise<T> {
  if (signal === undefined) {
    return promise;
  }
  if (signal.aborted) {
    return Promise.reject(new DOMException('Aborted', 'AbortError'));
  }
  return new Promise<T>((resolve, reject) => {
    const onAbort = (): void => reject(new DOMException('Aborted', 'AbortError'));
    signal.addEventListener('abort', onAbort, { once: true });
    promise.then(
      (value) => {
        signal.removeEventListener('abort', onAbort);
        resolve(value);
      },
      (err: unknown) => {
        signal.removeEventListener('abort', onAbort);
        reject(err);
      },
    );
  });
}

/**
 * @pre previewUrl is the preview route; style(doc) styles a loaded preview document with the draft Brand; host
 *      is the page's document.
 * @post Renders each preset in turn in one measuring frame CHECK_WIDTH px wide, styled by style(), and resolves to
 *       their contrast in the order given; onPreset(i) is told before preset i is measured. Stops early and rejects
 *       with AbortError when signal aborts. The frame is removed whatever happens; rejects when a preview does not load.
 */
export async function checkPresets(
  presets: ReadonlyArray<PreviewPreset>,
  previewUrl: string,
  style: (doc: Document) => void,
  host: Document,
  onPreset: (index: number) => void,
  signal?: AbortSignal,
): Promise<PresetContrast[]> {
  const out: PresetContrast[] = [];
  if (presets.length === 0) {
    return out;
  }
  if (signal?.aborted) {
    throw new DOMException('Aborted', 'AbortError');
  }
  const url = (preset: PreviewPreset): string => buildUrl(previewUrl, encodeURIComponent(preset.uid));
  const frame = measuringFrame(host, url(presets[0] as PreviewPreset));
  frame.style.width = `${CHECK_WIDTH}px`;
  try {
    for (const [i, preset] of presets.entries()) {
      if (signal?.aborted) {
        throw new DOMException('Aborted', 'AbortError');
      }
      onPreset(i);
      if (i > 0) {
        frame.src = url(preset);
      }
      await abortable(frameLoaded(frame), signal);
      const doc = frame.contentDocument;
      if (doc === null) {
        throw new Error('The preview could not be read.');
      }
      style(doc);
      await abortable(settleIn(doc), signal);
      out.push({ preset, result: await abortable(contrastIn(doc), signal) });
    }
    return out;
  } finally {
    frame.remove();
  }
}
