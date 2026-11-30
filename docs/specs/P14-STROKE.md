# P14: a Figma stroke is the element's Stroke

Owner decision (2026-10-28, roadmap `own-stroke-shadow`, option 2): a stroke drawn as inset shadows must be edited as a stroke, its width per side and its colour, in the panel.

**Why it was not editable.**
- **What the importer wrote:** a Figma stroke on some sides, or under a pixel, taking no room (CONTRACTS §4, `Paint::strokeMode()`), as inset layers on top of the node's `boxShadow` exact value.
- **What the editor showed:** «Custom shadow», with no editor.
- **What a preset shadow did:** picking one replaced the strokes with it.

## 1. The rules

- **The group.** `stroke` (section Border, widget `stroke`, responsive, the hover family of states, appearance) takes `none` or an exact value of the custom kind `stroke`:
  - one side per width drawn, as Tailwind's `inset-shadow-[…]` takes it (Tailwind adds `inset`);
  - top `0px_W`, right `-W_0px`, bottom `0px_-W`, left `W_0px`, then `_0px_0px_` and the colour;
  - the colour a brand variable or that variable at an alpha (`color-mix()`), never a raw colour (C4).

  `Registry::canonicalCustom()` and its TS twin order the sides top, right, bottom, left, and refuse:
  - a side twice;
  - two colours;
  - a side with both offsets or none.
- **The class.** `inset-shadow-[{v}]` writes `--tw-inset-shadow`, which Tailwind composes into `box-shadow` over `--tw-shadow`. So a node's stroke and its shadow never replace each other, the stroke on top, as the old stack had it.
- **Where.** On every profile with a border colour, beside the outline, and in the Button section on button-shaped nodes.
- **The editor.** `StrokeWidget` offers:
  - None;
  - the width of every side, linked, or of each side apart (as the box model links them);
  - the brand colour (the border colours that are a brand variable) and its opacity.

  It edits the scope's own value, else the one the scope inherits, and writes the whole stroke back (`stroke.ts`: `parseStroke()`, `serializeStroke()`). A first colour or opacity draws 1 px on every side.
- **Unchanged.** The uniform stroke over the content stays the outline (`outlineWidth`, `outlineInset`, `outlineColor`): CSS paints an outline over the children, as Figma paints a frame's stroke, and an inset shadow under them.

## 2. The importer

`Paint::stroke()` writes the `stroke` group where it wrote inset layers; `boxShadow` keeps the node's own shadows only.
- **The resets.** `Responsive::RESET` gives `stroke` `none` where a wider version drops it, and `States` drops it on a look that lacks it.
- **The hover.** A look's probe (`Translator::look()`) carries its node's `strokeMode`. Its paint is the look's alone and has no layout to measure the padding against, so a whole-pixel stroke over the content became a border on the hover.

Only the five Area imports with such strokes moved (goldens and site packages): Comparison, Hero, CTA, Features and Testimonial. Their `importHash` is the Figma set's fingerprint, so their Ok verdicts stand.

## 3. The upgrade (plugin schema 2.9.0)

`StrokeUpgrade` runs last in `SettingsUpgrades`, applied by `m261028_001100_fl_stroke` through `ConfigRewrite` and by import (warning `stroke_upgraded`).
- **What it moves.** At each breakpoint and state of a `boxShadow` value, it moves the leading stroke layers to `stroke` and leaves the others. Those layers are the importer's: inset, no blur, no spread, one axis, one brand colour, each side once.
- **Equivalence.** Where one group has a value and the other draws nothing, the other gets `none`, so every key paints the same layers.
- **The result on this site:** 5 presets, each still unmodified. They equal the rebuilt packages' presets, so `presets/install` reports them unchanged.
- **Rollback:** the DDEV snapshot `pre-stroke`.

## 4. Pieces

| Piece | Change |
|---|---|
| Registry | custom kind `stroke` (`STROKE_PATTERN`, `canonicalStroke()`); group `stroke`; widget `stroke`; the profile join and the Button section override |
| Editor | `normalize.ts` twin; `widgets/stroke.ts`, `StrokeWidget.vue`; the display custom type |
| Upgrade | `StrokeUpgrade`, the 2.9.0 migration, the import warning |
| Importer | `Paint::stroke()`, `effects()` and `shadows()`; `strokeMode()` reads a probe's mode; `Responsive::RESET`; `States::DROPPABLE` |
| Tests | Pest: the registry pins and canonical cases, `StrokeUpgradeTest`, the paint and hover cases in `ModulesTest`, the goldens. Vitest: the custom cases, the conformance vocabulary, `widgets/stroke.test.ts`. The read-only e2e check in `A-widgets.spec.ts` |

## 5. Verified (2026-10-28)

- **Pest** 2290, **phpstan** 0, **Vitest** 9578, **typecheck** 0, the read-only browser suite 126/126.
- **The bench:** the five fixtures at 0 % pixels against the baseline.
- **The site packages:** all 19 byte-identical to their goldens.
- **The migration:** 5 presets upgraded and still unmodified, Project Config clean, `css/verify` 0 missing.
- **`/area` before and after at 375, 800 and 1280 px:**
  - the screenshots identical;
  - every element's computed `box-shadow` the same visible layers.
- **The line:** still Ok 11.
- **In the editor:**
  - a Comparison row shows Stroke at 0.5 px on its bottom in `c-dividers-divider-1`, and no «Custom shadow»;
  - a new width paints in the preview at once.
