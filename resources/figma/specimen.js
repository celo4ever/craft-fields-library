// What figma-verify checks of a style set (figma-verify@1, kind styles): each button or link style's preset,
// rendered alone with its Figma variant's «Label», against that variant (VerifyMeta::styles()). Its height always,
// within 1 px; its width only where Figma lets the variant fit its label, since a style has no width of its own and a
// fixed or filling width is its host's; its background and its label's colour by ΔE2000 and size, as Verify's looks.
// Pure, so specimens.mjs and the tests share it.
import { LOOK, colourCheck } from './fidelity.js';

export const SPECIMEN_TOLERANCE = 1;

const round = (value) => Math.round(value * 100) / 100;

// Pre:  colour is #rrggbb or #rrggbbaa
// Post: returns [#rrggbb, alpha 0–1]
const split = (colour) => [colour.slice(0, 7), colour.length === 9 ? Number.parseInt(colour.slice(7, 9), 16) / 255 : 1];

/**
 * @pre spec is one of meta.json's specimens ({preset, figma {width, height}, sizing, label {text, fontSize, color} |
 *      null, background | null}); measured is its render's {width, height, background, color, fontSize}, the last
 *      three as the browser computes them
 * @post Returns {preset, ok, checks [{check, figma, render, ok, note?}]}: height, width, background (when Figma
 *       paints one), label colour and label size (when the variant has a «Label»); a spec with no variant fails
 */
export function compareSpecimen(spec, measured) {
  if (!spec.variant || !spec.figma) {
    return { preset: spec.preset, ok: false, checks: [{ check: 'variant', figma: null, render: 'rendered', ok: false, note: 'no Figma variant to measure it against' }] };
  }
  const near = (figma, render, within) => Math.abs(render - figma) <= within + 1e-9;
  const checks = [
    { check: 'height', figma: round(spec.figma.height), render: round(measured.height), ok: near(spec.figma.height, measured.height, SPECIMEN_TOLERANCE) },
    spec.sizing === 'HUG'
      ? { check: 'width', figma: round(spec.figma.width), render: round(measured.width), ok: near(spec.figma.width, measured.width, SPECIMEN_TOLERANCE) }
      : { check: 'width', figma: round(spec.figma.width), render: round(measured.width), ok: true, note: `${spec.sizing === 'FILL' ? 'fills its parent' : 'fixed'} in Figma: its host sets it` },
  ];
  const colour = (name, figma, css) => {
    const [hex, alpha] = split(figma);
    const result = colourCheck(name, hex, alpha, css, 1);
    checks.push({ check: name, figma: result.figma, render: result.render, ok: result.ok });
  };
  if (spec.background) colour('background', spec.background, measured.background);
  if (spec.label) {
    if (spec.label.color) colour('label colour', spec.label.color, measured.color);
    const size = Number.parseFloat(String(measured.fontSize));
    checks.push({ check: 'label size', figma: round(spec.label.fontSize), render: round(size), ok: near(spec.label.fontSize, size, LOOK.sizePx) });
  }
  return { preset: spec.preset, ok: checks.every((c) => c.ok), checks };
}
