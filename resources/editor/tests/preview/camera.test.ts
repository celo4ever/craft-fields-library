import { describe, expect, it } from 'vitest';
import { MIN_VISIBLE, clampPan, homePan, wheelPan, zoomPan } from '../../src/preview/camera';

// The preview camera (P7): the stage on a free canvas, as in Figma.

const canvas = { width: 800, height: 600 };

describe('camera', () => {
  it('centres the home view horizontally at the top, or keeps the padding when the stage is wider', () => {
    expect(homePan({ width: 390, height: 900 }, canvas, 24)).toEqual({ x: 205, y: 24 });
    expect(homePan({ width: 1200, height: 900 }, canvas, 24)).toEqual({ x: 24, y: 24 });
  });

  it('keeps at least MIN_VISIBLE px of the stage in view, or all of a smaller stage', () => {
    const stage = { width: 390, height: 900 };
    expect(clampPan({ x: 10_000, y: -10_000 }, stage, canvas)).toEqual({ x: canvas.width - MIN_VISIBLE, y: MIN_VISIBLE - stage.height });
    expect(clampPan({ x: -10_000, y: 10_000 }, stage, canvas)).toEqual({ x: MIN_VISIBLE - stage.width, y: canvas.height - MIN_VISIBLE });
    expect(clampPan({ x: 100, y: 50 }, stage, canvas)).toEqual({ x: 100, y: 50 });
    expect(clampPan({ x: 10_000, y: 0 }, { width: 40, height: 20 }, canvas)).toEqual({ x: 760, y: 0 });
  });

  it('keeps the point under the anchor under it when the scale changes', () => {
    const pan = { x: 100, y: 50 };
    const anchor = { x: 300, y: 250 };
    const next = zoomPan(pan, anchor, 1, 2);
    expect(next).toEqual({ x: -100, y: -150 });
    // The stage point under the anchor: (anchor - pan) / scale, the same before and after.
    expect((anchor.x - pan.x) / 1).toBe((anchor.x - next.x) / 2);
  });

  it('moves against the wheel deltas, counting lines and pages, and sideways with Shift', () => {
    expect(wheelPan(0, 100, 0, false, canvas)).toEqual({ x: -0, y: -100 });
    expect(wheelPan(20, 0, 0, false, canvas)).toEqual({ x: -20, y: -0 });
    expect(wheelPan(0, 3, 1, false, canvas)).toEqual({ x: -0, y: -48 });
    expect(wheelPan(0, 1, 2, false, canvas)).toEqual({ x: -0, y: -600 });
    expect(wheelPan(0, 50, 0, true, canvas)).toEqual({ x: -50, y: 0 });
  });
});
