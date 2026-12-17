# J3: the Brand mirrors the Figma foundations

> **Superseded in part by the unified Brand's phase 6 (docs/specs/BRAND-TOKENS.md §8, 2026-11-21).** A padding, gap or corner bound to a spacing or radius variable is now the Brand's token of that variable, not its exact value (§6 below): a Brand edit moves the import. CONTRACTS §4 is current.

Owner decision (2026-10-20): the Brand mirrors the Figma text styles 1:1, with a size per breakpoint. Claude extended the principle to colours and spacing: every variable and style keeps the designer's name. This document is the design of D11's J3 (PLAN §27).

## 1. Source: `figma-foundations@1`

The REST variables API needs Enterprise's `file_variables:read` (it answered 403 on the owner's Pro plan), and `/styles` lists only published library styles. So the foundations come through the Figma MCP's Plugin API. The `figma-prepare` skill exports them (`exportFoundations` in its `snippets.js`), and Claude writes the result to the site's `fields-library/figma/foundations.json`, committed next to `map.json`:

```
{schema: 'figma-foundations@1', fingerprint?, source {fileKey, fileName, exportedAt, via},
 collections [{id, name, defaultModeId, modes [{id, name}]}],
 variables [{id, name, type: COLOR|FLOAT|STRING|BOOLEAN, collection, scopes?, values {<modeId>: '#rrggbb' | number | {alias}}}],
 textStyles [{key, name, family, style, size, sizeVariable (variable id) | null, lineHeightVariable? | null, letterSpacingVariable? | null, lineHeight {unit, value}, letterSpacing {unit, value}, textCase?, textDecoration?}],
 paintStyles? [{key, name, paints [{type, opacity, variable? | null, handles? [[x, y] × 3], stops? [{position, opacity, variable | null}]}]}]}
```

- **`fingerprint`** (2026-11-17) is the export's own, taken in Figma by `exportFoundations` (`foundationsFingerprint`) over its four sections' content, and recomputed by `figma/foundations` (`src/brand/FoundationsFingerprint.php`, the same text character for character): a file whose content differs is refused, since Claude Code writes it by hand from what `use_figma` returned. A file without one (written by hand, or exported before) is read with a note.

Variable ids are the ones REST puts in a node's `boundVariables`. A text style is joined to REST by its name (REST's `styles` map names it).
- **`scopes`** are where Figma lets a designer bind a variable. They tell a radius from a spacing variable (§2).
- **`lineHeightVariable`, `letterSpacingVariable`** (2026-10-26) are the variables a style binds its line height and letter spacing to, when they vary per version (DESIGN-CONTRACT C4). Figma gives a bound one in px, in every mode, and reports the style's own value in px at the default mode. An older export has neither key: no binding.
- **`paintStyles`** (2026-11-11) are the paint styles named `Marks/<name>`, a text mark's colour or gradient (docs/figma/TEXT-MARKS.md). A solid's colour variable, or a gradient's stops' variables and its three handles in the normalized box, as REST reports a fill's (the inverse of its `gradientTransform` applied to its start, end and width points). A text style named `Marks/<name>` is a mark's font, with its `textDecoration`. An export without the key has no marks.
- **`textCase`** (2026-10-21) is the style's case: `ORIGINAL`, `UPPER`, `LOWER`, `TITLE`, `SMALL_CAPS` or `SMALL_CAPS_FORCED`. Setting a case on a styled text detaches its style in Figma, so an uppercase text in a declared file always comes from an uppercase style. An export without the key (before 2026-10-21) reads as `ORIGINAL`.

## 2. The Brand's `figma` section

`fieldsLibrary.brand.figma`, written only by `fields-library/figma/foundations` (§5). The Brand page shows it and never edits it: a save carries it over unchanged.

```
figma: {
  source {fileKey, fileName, exportedAt},
  typeCollection, defaultMode               the type collection's id and its default mode's id
  modes {<mode id>: {name, breakpoint}}      its modes: Mobile base, Tablet md, Desktop lg
  colors {<slug>: {name, id, hex, sortOrder}}
  sizes {<slug>: {name, id, values {<breakpoint>: px}, sortOrder}}   the type collection's FLOAT variables, but a style's line height or letter spacing
  spacing {<slug>: {name, id, px, sortOrder}}                       single-mode FLOAT variables (gap, padding)
  radii {<slug>: {name, id, px, sortOrder}}?                        single-mode FLOAT variables scoped to CORNER_RADIUS alone
  contentWidth {name, id, px}?                                       the single-mode FLOAT variable named content-width
  textStyles {<slug>: {name, family, weight, italic, lineHeight, letterSpacing, size (a sizes slug) | null, lineHeightUnit?, case?,
              lineHeights? {<breakpoint>: ratio}, letterSpacings? {<breakpoint>: em}, sortOrder}}
  marks {<slug>: {name, fill? ({color, opacity?} | {gradient {angle, stops [{color | null, opacity, position}]}}),
         text? {family, weight, italic, letterSpacing, size | null, case?, decoration?}, sortOrder}}?
  ground {collection, modes {<mode id>: tone}, inks {<ink>: {name, id, hex, sortOrder}}}?   the collection named Ground (C22)
}
```

- **The ground** (2026-12-16, DESIGN-CONTRACT C22, roadmap #408). The variable collection named `Ground` (in any case) is the section's `ground`, not colours of the Brand:
  - **its modes** are the Background tones, each mode's name one of `Page`, `Tinted`, `Dark`, `Brand` (in any case);
  - **its colour variables** are the inks, each named after one (`ink-accent`, «Ink accent»), its `hex` its value in the collection's default mode;
  - **errors:** a second collection named so, a mode that names no tone, a variable that names no ink or is no colour, or one without a colour value. A file without the collection keeps its section.

- **Text marks** (2026-11-11, docs/figma/TEXT-MARKS.md). A paint style and a text style named `Marks/<name>` make one mark, its slug the name's after `Marks/`:
  - **its fill** comes from the paint style: one solid colour, or one linear gradient whose direction is read in a square box, each colour a colour of the section; a stop at 0 opacity is transparent;
  - **its font** comes from the text style: family, weight, italic, letter spacing, size, case and decoration, but no line height, since a mark lies within a line;
  - **a Marks text style is no text style of the section.**
  - **Errors:** another paint, an unbound colour, or two names with one slug. A file without marks keeps its section.

- **A line height or letter spacing per mode** (2026-10-26). A style that binds its line height or letter spacing to a variable of the type collection gets `lineHeights` or `letterSpacings`: each mode's px over the style's size in the same mode, a ratio and an em (Area's Heading 1: 54 / 48.6 / 47.5 px over 60 / 54 / 50 px, 0.9 / 0.9 / 0.95). Such a variable is no size. A variable of another collection, a mode without its value, or a style that binds no size is an error. Written only when bound, so a file without them keeps its section.

- **Spacing or radius** (2026-10-21). A single-mode FLOAT variable whose `scopes` are `CORNER_RADIUS` alone is a radius (the copy's «Radius» collection: `radius/8`, `radius/full` at 9999). Any other, `GAP` (Ilumnia's `space/*`), `ALL_SCOPES` or an export without scopes, is spacing. `radii` is written only when there is one.
- **The content width** (2026-11-11, DESIGN-CONTRACT C8, §7). The single-mode FLOAT variable whose slug is `content-width` («content-width», «Content width») is the section's `contentWidth`, not a spacing variable: the maximum width of the frame that holds a section's content. Two are an error, and so is one of 0 or less. A file without one keeps the section it had.
- **A text style's case** is `uppercase`, `lowercase`, `capitalize`, `small-caps` or `all-small-caps`, from its `textCase`; `ORIGINAL` writes no `case`. So a file without radii or cases keeps the section, and the Project Config, it had before they existed.

- **Slugs** come from the Figma names: `black/black-1` gives `black-black-1`, and `Typography/Headings/Heading 1` gives `heading-1`. A text style drops the first path segment when every style shares it ("Typography").
- **Units.** `lineHeight` is a unitless ratio (110 % → 1.1; a pixel value is divided by the style's Desktop size). `lineHeightUnit` keeps the unit Figma declares, `percent` or `px` (2026-10-28), since Figma lays the two out differently: a percent line height at the pixel nearest the size times the percentage (Ilumnia's Lead, 171.43 % of 16 px, 27.43 px in the API, sets its lines 27 px apart), a pixel one as declared (Area's 47.5 px). So a percent style's utility writes `line-height: round(<ratio>em, 1px)`, at the element's own size, and a pixel one its ratio; a section written before it has no unit and keeps its ratio. Across the 22 bench fixtures, the 558 texts with a fractional percent line height fit the rounded one, the 4 multi-line pixel ones the exact one. `letterSpacing` is in em (−2.2 % → −0.022em).
- **The 8 type slots, the palettes and the extras stay.** The library's presets use them, and nothing of theirs changes.

## 3. CSS (`_fl-brand.css`)

- `--fl-c-<slug>: <hex>` for each colour.
- `--fl-text-<size>-<breakpoint>: <px>` for each size and breakpoint, for example `--fl-text-heading-h1-base: 36px`.
- `--fl-leading-<style>-<breakpoint>: <ratio>` and `--fl-tracking-<style>-<breakpoint>: <em>em` for a style's per-mode line heights and letter spacings.
- **One Tailwind utility per text style**, after `:root`:

  ```css
  @utility ts-heading-1 { font-family: 'Manrope', sans-serif; font-weight: 700; line-height: round(1.1em, 1px); letter-spacing: 0em; }
  ```

  It carries everything but the size. The importer sets the size per breakpoint from the version's Font Size mode, so a component without a Tablet keeps its Mobile size up to 1023, exactly as Figma draws it. A global responsive variable could not do that.
- **One class per text mark**, after the utilities: `.fl-mark-<slug> {…}`, the class an editor's marked words take.
  - **A gradient** is the background clipped to the glyphs (`background-clip: text`, the glyphs transparent).
  - **A colour** is `color`, through `color-mix` at an opacity under 1.
  - **Its font** is as a utility's, with its size per breakpoint through `@variant`.
- **A style's case** is in its utility: `text-transform: uppercase` (`lowercase`, `capitalize`), or `font-variant-caps: small-caps` (`all-small-caps`). The importer adds no case of its own to a styled text.
- **The Google families the text styles use** (Manrope, Inter) are requested with their weights, next to the Brand's own fonts.

## 4. Registry tokens

`CraftTokenSets` adds the Brand's figma tokens to the sets the groups expand:
- the colour sets (`textColors`, `bgColors`, and through them the border, decoration and gradient groups) get `c-<slug>`, so the class is `text-[var(--fl-c-<slug>)]`;
- `text` (the fontSize group) gets `<size>-<breakpoint>`, so the class is `[font-size:var(--fl-text-heading-h1-base)]`;
- `leading` and `tracking` (the lineHeight and letterSpacing groups) get `<style>-<breakpoint>` for a style that varies them per mode, so the classes are `[line-height:var(--fl-leading-heading-1-base)]` and `[letter-spacing:var(--fl-tracking-display-base)]`. They follow the style's utility in the built CSS (Tailwind orders by property, `font-family` first), so they win over its single value;
- a new typography group, `textStyle`, takes `textStyles` (`ts-<slug>`); it is responsive.

`TokenSets::defaults()` has empty figma sets, so the committed `schemas/controls.json` and every stored preset stay as they are.

## 5. `fields-library/figma/foundations [--dry-run]`

1. Reads `fields-library/figma/foundations.json`.
2. Builds the `figma` section (§2).
3. Validates it: unique slugs, known modes, sizes for every breakpoint, hex colours.
4. Prints a summary.
5. Without `--dry-run`, writes the Brand (Project Config, so only while admin changes are allowed; take a snapshot first) and exports the CSS. A `contentWidth` is the Brand's «Content width» too (`layout.sectionMax`, `Brand::saveFigma()`), so the library's blocks and the imports stop at the design's width; the summary says how it changes (`1280px → 1200px`), with `--dry-run` too. The Brand page keeps it editable, and a later run sets it back to the file's.

## 6. Translate (J4) reads it

Colours and text styles since J4a (CONTRACTS §4, Declarations); spacing comes with J4b.

- A fill or stroke bound to a colour variable gets `c-<slug>`.
- A text with a text style gets `ts-<slug>`. At each breakpoint it also gets the size of that style's size variable, in the version's Font Size mode.
- A padding or gap bound to a spacing variable gets its exact value: the registry step that measures it exactly, else an exact length (D6; CONTRACTS §4, never a Brand spacing token).
- A maximum width bound to the content width gets `maxWidth` `section`, the Brand's content width (2026-11-11, CONTRACTS §4).
- A corner radius bound to a radius variable (or to a spacing one) gets its exact value too (CONTRACTS §4).
- A value without a variable is a contract error (C4), never a nearest token.
- A frame's explicit mode of the Ground collection gets `ground`, its tone, and a layer bound to a Ground ink gets the ink token (C22, CONTRACTS §4 «The ground»).
