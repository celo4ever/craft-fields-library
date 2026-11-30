import { NODE_ATTR, OVERLAY_ATTR, nodeElements, topLevelNodeElements } from './hooks';

/** Spacing values below this many px get no label (E70). */
export const SPACING_LABEL_MIN = 6;

/** Label height and the estimated width of one label character, in px (10px semibold UI font). */
const LABEL_HEIGHT = 15;
const LABEL_CHAR_WIDTH = 6.2;
const LABEL_PADDING = 10;

/**
 * @pre placed holds the label boxes already drawn.
 * @post Returns where the annotation label text of box goes: above its top-left corner (inside when there
 *       is no room above), moved right past every placed label it would cover, so labels of boxes that
 *       share a corner stay readable.
 */
export function labelSpot(box: Box, text: string, placed: ReadonlyArray<Box>): Box {
  const width = Math.ceil(text.length * LABEL_CHAR_WIDTH + LABEL_PADDING);
  let x = box.x;
  const y = box.y >= LABEL_HEIGHT ? box.y - LABEL_HEIGHT : box.y;
  let moved = true;
  while (moved) {
    moved = false;
    for (const other of placed) {
      if (x < other.x + other.width && x + width > other.x && y < other.y + other.height && y + LABEL_HEIGHT > other.y) {
        x = other.x + other.width + 2;
        moved = true;
      }
    }
  }
  return { x, y, width, height: LABEL_HEIGHT };
}

const STYLE = `
:host { all: initial; }
.box { position: absolute; box-sizing: border-box; pointer-events: none; }
.ann { outline: 1px dashed rgb(124 58 237 / 55%); outline-offset: -1px; }
.hover { outline: 1px dashed rgb(124 58 237); outline-offset: -1px; background: rgb(124 58 237 / 8%); }
.select { outline: 2px solid rgb(124 58 237); outline-offset: -2px; }
.label {
  position: absolute; box-sizing: border-box; pointer-events: none; white-space: nowrap;
  padding: 1px 4px; border-radius: 2px; color: #fff; background: rgb(124 58 237);
  font: 600 10px/1.3 ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif; letter-spacing: 0;
}
.label.ann-label { background: rgb(124 58 237 / 80%); }
.margin { background: rgb(249 115 22 / 30%); }
.padding { background: rgb(34 197 94 / 30%); }
.px {
  display: flex; align-items: center; justify-content: center; overflow: hidden;
  font: 600 10px/1 ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif; color: rgb(17 24 39);
}
`;

/** A box in document coordinates (px). */
export interface Box {
  readonly x: number;
  readonly y: number;
  readonly width: number;
  readonly height: number;
}

/** One drawn spacing band: a margin or padding side with its size. */
export interface SpacingBand extends Box {
  readonly kind: 'margin' | 'padding';
  readonly side: 'top' | 'right' | 'bottom' | 'left';
  readonly size: number;
}

/**
 * @pre none.
 * @post Returns the four margin bands (outside the border box) and four padding bands (inside the border,
 *       around the content) of a border box `box` with the given computed sizes; zero-size bands are left
 *       out. Pure, so the spacing overlay (E70) maths is testable.
 */
export function spacingBands(
  box: Box,
  margin: { top: number; right: number; bottom: number; left: number },
  border: { top: number; right: number; bottom: number; left: number },
  padding: { top: number; right: number; bottom: number; left: number },
): SpacingBand[] {
  const bands: SpacingBand[] = [];
  const add = (band: SpacingBand): void => {
    if (band.size > 0 && band.width > 0 && band.height > 0) {
      bands.push(band);
    }
  };
  const { x, y, width, height } = box;
  add({ kind: 'margin', side: 'top', size: margin.top, x: x - margin.left, y: y - margin.top, width: width + margin.left + margin.right, height: margin.top });
  add({ kind: 'margin', side: 'bottom', size: margin.bottom, x: x - margin.left, y: y + height, width: width + margin.left + margin.right, height: margin.bottom });
  add({ kind: 'margin', side: 'left', size: margin.left, x: x - margin.left, y, width: margin.left, height });
  add({ kind: 'margin', side: 'right', size: margin.right, x: x + width, y, width: margin.right, height });
  const ix = x + border.left;
  const iy = y + border.top;
  const iw = Math.max(0, width - border.left - border.right);
  const ih = Math.max(0, height - border.top - border.bottom);
  add({ kind: 'padding', side: 'top', size: padding.top, x: ix, y: iy, width: iw, height: Math.min(padding.top, ih) });
  add({ kind: 'padding', side: 'bottom', size: padding.bottom, x: ix, y: iy + ih - Math.min(padding.bottom, ih), width: iw, height: Math.min(padding.bottom, ih) });
  const midY = iy + padding.top;
  const midH = Math.max(0, ih - padding.top - padding.bottom);
  add({ kind: 'padding', side: 'left', size: padding.left, x: ix, y: midY, width: Math.min(padding.left, iw), height: midH });
  add({ kind: 'padding', side: 'right', size: padding.right, x: ix + iw - Math.min(padding.right, iw), y: midY, width: Math.min(padding.right, iw), height: midH });
  return bands;
}

/**
 * @pre none.
 * @post Returns the four sides of a computed style property family (`margin`, `padding`, or
 *       `border-*-width` through suffix) in px.
 */
function sides(style: CSSStyleDeclaration, prefix: string, suffix = ''): { top: number; right: number; bottom: number; left: number } {
  const read = (side: string): number => parseFloat(style.getPropertyValue(`${prefix}-${side}${suffix}`)) || 0;
  return { top: read('top'), right: read('right'), bottom: read('bottom'), left: read('left') };
}

/**
 * The editor's drawing layer in the frame: outlines (select, hover), annotations (E69) and the spacing
 * overlay (E70). It lives in a shadow root on its own host element at the end of the body, so it adds no
 * class or style to the component markup, site CSS cannot reach it, and the frame's mutation observers
 * (Tailwind's, the bridge's) never see it change.
 */
export class Overlay {
  readonly host: HTMLElement;
  private readonly root: ShadowRoot;
  private readonly layer: HTMLElement;
  private selectId: string | null = null;
  private hoverId: string | null = null;
  private spacingId: string | null = null;
  private annotations = false;

  /**
   * @pre doc has a body.
   * @post The host exists (detached until attach()), with its shadow root, style and empty layer.
   */
  constructor(private readonly doc: Document) {
    this.host = doc.createElement('div');
    this.host.setAttribute(OVERLAY_ATTR, '');
    this.host.setAttribute('aria-hidden', 'true');
    this.host.style.cssText = 'position:absolute;top:0;left:0;width:0;height:0;overflow:visible;pointer-events:none;z-index:2147483647;';
    this.root = this.host.attachShadow({ mode: 'open' });
    const style = doc.createElement('style');
    style.textContent = STYLE;
    this.layer = doc.createElement('div');
    this.root.append(style, this.layer);
  }

  /**
   * @pre none.
   * @post The host is the last child of the body.
   */
  attach(): void {
    const body = this.doc.body;
    if (body !== null && body.lastElementChild !== this.host) {
      body.append(this.host);
    }
  }

  /**
   * @pre none.
   * @post The select or hover outline follows nodeId (null clears it); the layer is redrawn.
   */
  setOutline(mode: 'select' | 'hover', nodeId: string | null): void {
    if (mode === 'select') {
      this.selectId = nodeId;
    } else {
      this.hoverId = nodeId;
    }
    this.redraw();
  }

  /**
   * @pre none.
   * @post Annotations are on or off; the layer is redrawn.
   */
  setAnnotations(on: boolean): void {
    this.annotations = on;
    this.redraw();
  }

  /**
   * @pre none.
   * @post The spacing overlay follows nodeId (null clears it); the layer is redrawn.
   */
  setSpacing(nodeId: string | null): void {
    this.spacingId = nodeId;
    this.redraw();
  }

  /**
   * @pre none.
   * @post The layer is rebuilt from the current DOM: annotation outlines on every visible top-level hooked
   *       element and a label on the first element of each node; dashed hover boxes and solid select boxes
   *       on every element of those nodes, the select label on the first; the spacing bands of the first
   *       visible element of the spacing node. Absent nodes draw nothing (PV7).
   */
  redraw(): void {
    this.attach();
    const parts: HTMLElement[] = [];
    if (this.annotations) {
      const labelled = new Set<string>();
      const placed: Box[] = [];
      for (const el of topLevelNodeElements(this.doc)) {
        const box = this.boxOf(el);
        if (box === null) {
          continue;
        }
        parts.push(this.box(box, 'ann'));
        const id = el.getAttribute(NODE_ATTR) ?? '';
        if (!labelled.has(id)) {
          labelled.add(id);
          const spot = labelSpot(box, id, placed);
          placed.push(spot);
          parts.push(this.label(spot, id, 'label ann-label', true));
        }
      }
    }
    if (this.hoverId !== null && this.hoverId !== this.selectId) {
      for (const box of this.boxesOf(this.hoverId)) {
        parts.push(this.box(box, 'hover'));
      }
    }
    if (this.selectId !== null) {
      const boxes = this.boxesOf(this.selectId);
      boxes.forEach((box, index) => {
        parts.push(this.box(box, 'select'));
        if (index === 0 && this.selectId !== null) {
          parts.push(this.label(box, this.selectId, 'label'));
        }
      });
    }
    if (this.spacingId !== null) {
      parts.push(...this.spacingParts(this.spacingId));
    }
    this.layer.replaceChildren(...parts);
  }

  /**
   * @pre none.
   * @post The host is removed from the document.
   */
  dispose(): void {
    this.host.remove();
  }

  /**
   * @pre none.
   * @post Returns el's border box in document coordinates, or null when it has no size (not rendered).
   */
  private boxOf(el: Element): Box | null {
    const rect = el.getBoundingClientRect();
    if (rect.width <= 0 && rect.height <= 0) {
      return null;
    }
    const win = this.doc.defaultView;
    const sx = win?.scrollX ?? 0;
    const sy = win?.scrollY ?? 0;
    return { x: rect.left + sx, y: rect.top + sy, width: rect.width, height: rect.height };
  }

  /**
   * @pre none.
   * @post Returns the boxes of node id's rendered top-level elements.
   */
  private boxesOf(id: string): Box[] {
    return nodeElements(this.doc, id)
      .map((el) => this.boxOf(el))
      .filter((box): box is Box => box !== null);
  }

  /**
   * @pre none.
   * @post Returns a positioned box element with class kind.
   */
  private box(box: Box, kind: string): HTMLElement {
    const el = this.doc.createElement('div');
    el.className = `box ${kind}`;
    el.style.cssText = `left:${box.x}px;top:${box.y}px;width:${box.width}px;height:${box.height}px;`;
    return el;
  }

  /**
   * @pre none.
   * @post Returns a label with text at spot (exact) or, otherwise, above box's top-left corner (just inside
   *       it when there is no room above).
   */
  private label(box: Box, text: string, className: string, exact = false): HTMLElement {
    const el = this.doc.createElement('div');
    el.className = className;
    el.textContent = text;
    const top = exact ? box.y : box.y >= LABEL_HEIGHT ? box.y - LABEL_HEIGHT : box.y;
    el.style.cssText = `left:${box.x}px;top:${top}px;`;
    return el;
  }

  /**
   * @pre none.
   * @post Returns the margin and padding bands of node id's first rendered element, labelled with their px
   *       size when it is at least SPACING_LABEL_MIN.
   */
  private spacingParts(id: string): HTMLElement[] {
    const win = this.doc.defaultView;
    const el = nodeElements(this.doc, id).find((candidate) => this.boxOf(candidate) !== null);
    const box = el === undefined ? null : this.boxOf(el);
    if (win === null || el === undefined || box === null) {
      return [];
    }
    const style = win.getComputedStyle(el);
    const bands = spacingBands(box, sides(style, 'margin'), sides(style, 'border', '-width'), sides(style, 'padding'));
    return bands.map((band) => {
      const part = this.box(band, `${band.kind} px`);
      part.setAttribute('data-side', `${band.kind}-${band.side}`);
      if (band.size >= SPACING_LABEL_MIN) {
        part.textContent = String(Math.round(band.size));
      }
      return part;
    });
  }
}
