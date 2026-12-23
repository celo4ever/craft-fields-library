# I3b · Exact values in the registry, and stretch

Written in I3b, 2026-10-19. Part of the Figma importer's vocabulary work (`PLAN.md` D6: "exact values when no token fits"). Branch `figma-import-i3b` of the plugin. It changes the control registry, its two engines, the parser, the display metadata, the settings schema and the editor. It changes no stored preset and no rendered page: no shipped preset uses a custom value, and `stretch` is a new value.

**Why.** A Figma import measures to the pixel. When no value of a group fits a measurement (a 547 px width, a 1.1 line height, a −0.02 em tracking), the importer had to round it to the nearest value, and Verify reported the gap (`PLAN.md`, I2 bench: "widths become fractions (547 px → 2/5)", "line height 1.1 → 1"). An exact value keeps the measurement. Translate's precedence then was a bound variable, a text style, the nearest value within tolerance, an exact value; since the one path (PLAN §27, 2026-10-21) a colour, spacing, radius and type come only from their declaration, and the tolerance and exact values serve what the contract does not declare (sizes, effects, opacity) (`CONTRACTS.md` §4).

## 1. Decisions

| # | Topic | Decision |
|---|---|---|
| X1 | Where | A group opts in with the group key `custom`: `{kind, class}`. The default is `null`, so no other group changes. |
| X2 | Kinds | Three, each a decimal number with a fixed unit: `length` (px), `ratio` (no unit) and `em` (signed). No rem, %, vh or calc: a Figma measurement is px, a line height a ratio and a tracking em, and the other units already exist as values where they are needed. J4b added a fourth, `cqw`, a share of the component's width for a Scale text (J4B-LAYOUT.md §6); the exact gradients a fifth, `gradient` (PLAN §27); the exact shadows another, `shadow` (`boxShadow`, `shadow-[{v}]`, 2026-10-24); review A7 two more, `percent` (an opacity, `72.2%`, `opacity-[{v}]`) and `ms` (a duration, `400ms`, `duration-[{v}]`), their units keeping them apart from the groups' unitless steps. |
| X3 | Canonical form | The stored value is the canonical string: no `+`, no leading zeros in the whole part, no trailing zeros in the fraction, no point without a fraction, no negative zero. `547.0px` → `547px`, `0547.50px` → `547.5px`, `1.10` → `1.1`, `-0.0em` → `0em`. The canonicalization works on the digits, never on a float, so PHP and TS give the same string. |
| X4 | Values win | A value key or alias always wins over a custom value with the same text: `100.0px` on `imageWidth` resolves to the value `100px`, not to a custom value. |
| X5 | The groups | The width and height groups, text size, line height, letter spacing and the radius groups (§3). Spacing, gaps, colours, weights and the other groups take none in this iteration. J4b (J4B-LAYOUT.md) added the seven padding groups, the three gap groups and the aspect ratio (a ratio); J8 S4 the seven border widths; the exact gradients `bgColor` (PLAN §27); the exact shadows `boxShadow` (2026-10-24); the outline's `outlineWidth` and `outlineInset` (a length, 2026-10-24: a Figma stroke drawn over the content, CONTRACTS.md §4); review A7 (2026-10-22) `opacity`, `transitionDuration` and the two blurs (a length), so Translate never rounds a value to a step; 1.15.0 `bgSize` (a length, a square tile: `bg-size-[{v}_{v}]`, the template naming its value twice), `backdropSaturate` and `scale` (a percentage, past 100 % as CSS allows: only an opacity's input stops there). `transitionDelay` takes none: no Figma value lands in it. |
| X6 | Class template | One class token holding `{v}` once, in the group's own utility (`w-[{v}]`, `rounded-tl-[{v}]`, `[font-size:{v}]`). The group's `match` must accept it, so the Advanced box's conflict check and the "Custom" chip see a custom class as the group's. |
| X7 | Range groups | Refused: a range group's value per breakpoint must be enumerable (P8). |
| X8 | Parser | Only the canonical spelling parses to a custom value, because only it compiles back to the same token (the §7 invariant); `w-[547.0px]` stays in `extra`. |
| X9 | Editor | One shared input, `CustomValueInput`, in every widget that lists these groups' values. |
| X10 | `stretch` (I3c) | A fourth value of `alignItems` and `alignSelf`, after the three positions, so a wider breakpoint can undo a narrower one's alignment. |

## 2. Value syntax

| Kind | Pattern (`Registry::customPattern()`) | Accepts | Refuses | Canonical examples |
|---|---|---|---|---|
| `length` | `^\d+(?:\.\d+)?px$` | `547px`, `0.5px`, `0px` | `547`, `2rem`, `-4px`, `+4px`, `.5px`, `5.px` | `547.0px` → `547px`, `0547.50px` → `547.5px`, `0.00px` → `0px` |
| `ratio` | `^\d+(?:\.\d+)?$` | `1.1`, `2`, `0` | `1.1px`, `110%` | `1.10` → `1.1`, `2.0` → `2` |
| `em` | `^-?\d+(?:\.\d+)?em$` | `-0.02em`, `0.1em` | `+0.1em`, `0.1` | `-0.020em` → `-0.02em`, `-0.0em` → `0em` |
| `cqw` (J4b) | `^\d+(?:\.\d+)?cqw$` | `22.08cqw` | `22.08`, `-1cqw` | `022.080cqw` → `22.08cqw` |

A malformed value is an unknown value: `InvalidValueException` / `InvalidValueError` at `style.<group>` or `style.<group>.<key>`, as for any other value.

## 3. The groups

| Group | Kind | Template | Widget | Responsive |
|---|---|---|---|---|
| `textSize` | length | `[font-size:{v}]` | textSizeList | yes |
| `lineHeight` | ratio | `leading-[{v}]` | segmented | yes |
| `letterSpacing` | em | `tracking-[{v}]` | segmented | yes |
| `maxWidth` | length | `max-w-[{v}]` | pills | yes |
| `imageWidth` | length | `w-[{v}]` | sized | yes |
| `imageHeight` | length | `h-[{v}]` | sized | yes |
| `minHeight` | length | `min-h-[{v}]` | sized | yes |
| `minWidth` | length | `min-w-[{v}]` | sized | yes |
| `maxHeight` | length | `max-h-[{v}]` | sized | yes |
| `borderRadius` | length | `rounded-[{v}]` | corner radius (boxModel) | yes (since J4c) |
| `borderRadiusTopLeft`, `…TopRight`, `…BottomRight`, `…BottomLeft` | length | `rounded-tl-[{v}]`, `rounded-tr-[{v}]`, `rounded-br-[{v}]`, `rounded-bl-[{v}]` | corner radius (boxModel) | yes (since J4c) |

None of the fourteen has a state today, so no custom value takes `hover`; the engines handle a state the same way as a breakpoint (the inline test registries cover `hover` and `md:hover`). The text size template is an arbitrary property, as the project's Tailwind 4 rule requires (`text-[…]` would read as a colour).

## 4. Registry and engines

- **`custom`** (`RegistryBuilder::GROUP_DEFAULTS` gives `null`; every group source spells it out, after `aliases`). `Registry::readCustom()` checks the keys, the kind (`Registry::CUSTOM_KINDS`), the template (one whitespace-free token, `{v}` once), that the group's `match` accepts the template filled with a value of the kind, and that the group is no range group. It is exported in `schemas/controls.json` (`groups.<g>.custom`), so it is part of `Registry::hash()`.
- **PHP API** (`celo4ever\fieldslibrary\controls\Registry`):
  - `CUSTOM_KINDS` (kind → `{unit, signed}`) and `CUSTOM_PLACEHOLDER` (`{v}`);
  - `customKind(group): ?string`;
  - `customValue(group, value): ?string`, the canonical custom value `value` stands for, or null (no custom kind, wrong syntax, or a value of the group);
  - `isCustomValue(group, value): bool`, true for a canonical custom value, the form a style map stores;
  - `static customPattern(kind): string` and `static canonicalCustom(kind, value): ?string`;
  - `resolveValue()` returns the canonical form of a custom value, and `classFor()` fills the template with it.
- **TS API** (`resources/editor/src/core/normalize.ts`): `CUSTOM_KINDS`, `CUSTOM_PLACEHOLDER`, `customPattern(kind)`, `canonicalCustom(kind, value)`, `customValue(group, value)`, `isCustomValue(group, value)`; `resolveValueKey()` and `classFor()` as in PHP. `GroupDef.custom` is `CustomDef | null` (`{kind, class}`), optional so a registry from before I3b still reads.
- **Normalizer** (PHP and TS): a custom value is resolved like an alias, so it is stored in canonical form under every key the group allows (`base`, breakpoints, states, `bp:state`).
- **Compiler** (PHP and TS): unchanged; it compiles the canonical value through `classFor()`, prefixed like any value (`md:w-[547px]`), and skips a custom appearance value when a ref resolves.
- **Parser:** a custom value cannot be pre-expanded, so `readCustom()` reads each token, the first time it is seen, against the template of every group taking custom values under each of its style-map keys; a token the template gives back for a canonical custom value that is no value key becomes a single-token candidate, ranked after the group's own values. `w-[547px] md:w-[320px]` → `imageWidth: {base: 547px, md: 320px}`; `w-[547.0px]`, `w-[50%]`, `gap-[13px]` stay in `extra`; a second value for a taken slot goes to `extra` as before.
- **Fixture** (`FixtureGenerator`, `tests/fixtures/compile-vocabulary.json`): per group taking custom values, its kind's value at base, at `md` when responsive, at each state and `bp:state` when it has them, a spelling that compiles as its canonical form, a value key spelled otherwise; normalize cases for the canonical form, a zero, the value key, and the two malformed-value errors; one error case for an exact value on a group taking none. 5104 compile and 93 normalize cases in all; PHP and TS both pass every one.
- **Settings schema** (`SchemaExporter`): `value-<group>` of a group taking custom values is `anyOf` the value enum and the kind's pattern, with `x-fl-custom: <kind>`.

## 5. Display

`display.groups.<group>.custom` is derived by `DisplayBuilder` from the group's kind (`DisplayBuilder::CUSTOM_INPUTS`), never authored, and `Registry::readDisplay()` requires exactly that value on exactly the groups taking custom values. It stays out of `Registry::hash()` like the rest of `display`.

| Kind | `display.groups.<g>.custom` |
|---|---|
| length | `{kind: length, unit: px, step: 1, min: 0}` |
| ratio | `{kind: ratio, unit: '', step: 0.05, min: 0}` |
| em | `{kind: em, unit: em, step: 0.01}` (no min: a tracking may be negative) |

## 6. Editor

**`CustomValueInput`** (`resources/editor/src/widgets/CustomValueInput.vue`):
- a compact number input followed by the unit (`547` `px`; a ratio has none), named "<group label>: exact size in px", "exact ratio" or "exact spacing in em";
- it shows the scope's own value when that is a custom value (accent border), an inherited custom value as a dimmed placeholder (dashed border), and "Exact" otherwise;
- typing never writes through: Enter or blur commits the canonical value through `change`, the widget's own change path, so the panel turns it into one `setStyle` command, with undo; the draft then shows the canonical number (`547.50` → `547.5`);
- a number equal to the value already set emits nothing; a number that names a value key emits that value, which the widget's buttons or select then show;
- emptying the input clears a custom value set at the scope, and does nothing otherwise;
- a number outside the kind (a negative length, an unreadable entry) is marked invalid and emits nothing; blur or Escape restores the shown value;
- while focused, a store update does not replace the draft (Q14);
- disabled with its widget and in read-only mode; it renders nothing for a group without custom values.

**Where it shows:**

| Widget | Place |
|---|---|
| `SizedWidget` | next to the Fixed select (a Fixed part shows for the input even with no fixed sizes) |
| `PillsWidget` | after the last pill |
| `SegmentedWidget` | after the strip and the scale select (line height, letter spacing, a radius on its own) |
| `TextSizeList` | a last "Exact" row under the sizes |
| `SelectWidget` | after the select, whose empty option shows while a custom value is set |
| `CornerRadius` | next to the one-value select, and under each corner's select in the independent view; it writes like the select (one value clears the corners; splitting copies an exact radius to every corner) |

**Elsewhere:** `useWidgetGroup()` gives `takesCustom`, and `useChoice()` gives `custom` and no longer counts a custom value as unknown, so the "Stored value … is not offered here" note stays for values that are really unknown (`50rem`). The property label and its values popover show a custom value as its text (`547.5px`), and "Copy class" gives its class (`prefixedClass()` → `w-[547.5px]`).

## 7. `stretch` (I3c)

- `alignItems`: `['value' => 'stretch', 'class' => 'items-stretch']`; `alignSelf`: `['value' => 'stretch', 'class' => 'self-stretch']`, both last, so the existing values keep their order and position.
- Display: label "Stretch", icon `align-stretch` (four full-width lines, drawn like `align-left|center|right`).
- The groups' `match` already accepted the classes, so the parser and the Advanced box read them as these groups' values.

## 8. Verified

- `php scripts/build-controls.php` (twice, identical): `schemas/controls.json` hash `873355a930bf2160a5747c4e9466a33f66e3e703` (was `0bb092d1…`), 87 groups, 2598 values; `tests/fixtures/compile-vocabulary.json` 5104 compile and 93 normalize cases (53 errors).
- `schemas/manifests.json` regenerated without Craft (`ManifestExporter::json(ManifestExporter::library($root))`): only `registryHash` changed.
- The editor fixtures (`build-editor-fixtures-canonical.php`, `build-editor-fixtures-node-classes.php`) regenerate unchanged: no shipped preset uses a custom value or `stretch`.
- Pest on the host: 1439 passed (1374 before). New cases: registry validation, canonical form, lookups and enumerated-wins (`RegistryBuilderTest`), normalize (`NormalizerTest`), compile with every prefix, refs and the fixture generator (`CompilerTest`), parse (`ParserTest`: every custom group under every style key round-trips), display (`DisplayTest`), the group list and `stretch` (`RegistryDataTest`), the settings schema (`SchemaExporterTest`). The pinned hash (`DisplayTest`), the group key list and the align icons were updated on purpose.
- Vitest in DDEV: 6872 passed (6704 before), with the regenerated conformance fixture; new `tests/core/custom.test.ts` (canonical form, lookups, `md:hover` compile, prefixed class), `tests/widgets/customValue.test.ts` (the input and every widget that holds it, the corner widget) and a PanelPane block (one command with undo at the row scope, the label and copied class, a ratio and an em on a heading, the corner widget, read-only). `npm run typecheck` is clean; `npm run build:editor` rebuilt `src/assetbundles/editor/`.
- Tailwind 4.3.0 (the site's): `w-[547px]`, `md:w-[547.5px]`, `lg:max-h-[640px]`, `[font-size:21px]`, `md:[font-size:547px]`, `leading-[1.1]`, `tracking-[-0.02em]`, `rounded-tl-[3px]`, `self-stretch` and `md:items-stretch` each compile to the expected declaration (`line-height: 1.1`, `letter-spacing: -0.02em`, …).

## 9. Open

- Translate (the importer, `src/figma/`) does not emit custom values yet; it can now, as the last step of its precedence.
- `PLAN.md` still lists the `stretch` value as open for I3.
- Spacing, gaps and colours take no exact value; the open vocabulary of I3a (every spacing step, every brand stop) covers them for now.
