import { describe, expect, it } from 'vitest';
import {
  ZOOM_STEPS,
  fitScale,
  frameHeight,
  percentOf,
  scaleOf,
  stageSize,
  steppedZoom,
  wheelZoomDelta,
  zoomAccumulator,
} from '../../src/preview/viewport';
import { registry } from '../core/support';

describe('fit', () => {
  it('scales a wide breakpoint down to the canvas and never enlarges a narrow one (Q15)', () => {
    expect(fitScale(1280, 640)).toBe(0.5);
    expect(fitScale(390, 900)).toBe(1);
    expect(fitScale(1440, 200)).toBe(0.25);
    expect(fitScale(1280, 0)).toBe(1);
  });

  it('keeps every registry breakpoint at its real width: the scale, not the width, adapts', () => {
    for (const bp of Object.values(registry.display!.breakpoints)) {
      const scale = fitScale(bp.previewWidth, 700);
      expect(stageSize(bp.previewWidth, 100, scale).width).toBeLessThanOrEqual(700);
    }
  });
});

describe('zoom', () => {
  it('turns a zoom level into a scale, with fit standing for the fit scale', () => {
    expect(scaleOf('fit', 0.42)).toBe(0.42);
    expect(scaleOf(150, 0.42)).toBe(1.5);
    expect(scaleOf(10, 1)).toBe(0.25);
    expect(scaleOf(500, 1)).toBe(2);
    expect(percentOf(0.425)).toBe(43);
  });

  it('steps through the zoom steps and stops at the bounds (25–200 %)', () => {
    expect(steppedZoom(100, 1)).toBe(110);
    expect(steppedZoom(100, -1)).toBe(90);
    expect(steppedZoom(43, 1)).toBe(50);
    expect(steppedZoom(43, -1)).toBe(33);
    expect(steppedZoom(200, 1)).toBe(200);
    expect(steppedZoom(25, -1)).toBe(25);
    expect(ZOOM_STEPS[0]).toBe(25);
    expect(ZOOM_STEPS.at(-1)).toBe(200);
  });

  it('maps Ctrl+wheel and pinch deltas to percent: 10 per 100 px, out on positive delta, capped (E65)', () => {
    expect(wheelZoomDelta(100)).toBe(-10);
    expect(wheelZoomDelta(-100)).toBe(10);
    expect(wheelZoomDelta(-3, 1)).toBeCloseTo(4.8);
    expect(wheelZoomDelta(1, 2, 800)).toBe(-25);
    expect(wheelZoomDelta(-2000)).toBe(25);
  });

  it('accumulates small pinch deltas until they make a whole percent', () => {
    const add = zoomAccumulator();
    expect(add(0.4)).toBe(0);
    expect(add(0.4)).toBe(0);
    expect(add(0.4)).toBe(1);
    expect(add(-2.5)).toBe(-2);
    expect(add(-0.8)).toBe(-1);
  });
});

describe('auto height (E67, Q17)', () => {
  it('follows the content but fills at least the visible canvas', () => {
    expect(frameHeight(1800, 600, 0.5)).toBe(1800);
    expect(frameHeight(300, 600, 0.5)).toBe(1200);
    expect(frameHeight(300, 600, 2)).toBe(300);
    expect(frameHeight(250.2, 0, 1)).toBe(251);
    expect(frameHeight(0, 0, 1)).toBe(1);
  });

  it('sizes the stage to the scaled frame, so the canvas scrolls over the real content', () => {
    expect(stageSize(1280, 2000, 0.5)).toEqual({ width: 640, height: 1000 });
    expect(stageSize(390, 844, 1.5)).toEqual({ width: 585, height: 1266 });
  });
});
