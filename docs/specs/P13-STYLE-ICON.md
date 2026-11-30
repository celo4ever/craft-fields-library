# P13: a button or link style's icon is an element

Owner decision (2026-10-26): in Figma a button's icon is a layer of the button's auto layout, beside its label, usually an SVG, aligned by the flex row; the importer and the preset editor must treat it the same way. Until then the icon was an option of the style (a drawing, its side and its spacing): the editor showed only the button and a select in the panel, and an icon's own movement on the button's hover (Area's «Learn More ↗») could not be expressed.

## 1. The rules

- **The element.** button-style and link-style have a child node «Icon» (`icon`) under their root (`button`, `link`). It renders as the `<svg>` of its drawing, after the label, in the root's row; its classes are its own (size, colour, place in the row, moves, transition, visibility). It is hidden in a new style (manifest `hidden`), and a style without an icon hides it: the eye of the tree row, or Visible on, shows or hides it.
- **The drawing** stays the option «Icon» (`icon`), now owned by the «Icon» node (P8), so the panel offers it while the icon is selected: one of the library's (`StyleIcons::NAMES`, each at 1em in `currentColor`) or a drawing kept in the preset (`custom: 'svg'`, sanitized by `StyleIcons::custom()`, at its own size), the Figma importer's. Its value `none` left: hiding the element is «no icon».
- **The row.** The space between label and icon is the root's `gap` (the auto layout's). The button fragment always draws its root as an inline flex row, which its manifest declares (`'display' => 'inline'`), so the panel shows the gap there; a link becomes a row when its style sets Display to Inline flex, as in CSS. The icon's place before or after the label is its `order` (first).
- **The button's hover.** The style hover (`Registry::STYLE_HOVER`, `styleHover`, prefix `group-hover/style:`) applies to a style's element below its root while the pointer is on the button or link the style dresses, which then takes `system.styleGroup` (`group/style`): for a node with a styleRef, when a node of its effective ref's preset uses it; for a style's own root, when a node of its settings does (`NodeClasses::usesStyleHover()`, `styleRefs.ts` `usesStyleHover()`). A named group of its own, so a module's component hover (`group/fl`) or a card's item hover (`group/item`) around the button never sets it off. Only a styles component may use it (`Registry::STYLE_HOVER_CATEGORIES`, the validators' `state_not_allowed`). In the editor it is the Hover tab's «Activates on: This element | The button» (the label names the style's root: «The link»), offered on a style's element below its root; the preview forces the hover on the root.
- **Exact moves.** Move X and Move Y take an exact offset in px either way (custom kind `offset`, `translate-x-[-6.99px]`), as a Figma icon moves by its own distance.

## 2. The importer

`figma/styles` (CONTRACTS §10) gives the «Icon» element what the button set declares: its drawing (the icon component's SVG at the instance's size) as the option, Translate's own style for the instance (size, colour, alignment), `order: first` before the label, the root's gap; and, when the set's hover is a Smart animate whose hover variant's icon instance holds the same layers moved by one distance (Figma interpolates same-named layers), that distance as `translateX`/`translateY` under the style hover, timed as the button's transition. A set without an icon hides it. Area's «Button linkout»: a 7 × 20 arrow 2 px after «Learn More», which rises 6.99 px and moves 1 px right in 894 ms.

## 3. The upgrade (plugin schema 2.8.0)

`StyleIconUpgrade`, last in `SettingsUpgrades`, applied by `m261026_001000_fl_style_icon` through `ConfigRewrite` and by import (warning `style_icon_upgraded`): a style with the drawing `none` hides its «Icon» and takes the new default drawing; one with an icon shows it, `order: first` when it was on the left; its `iconGap` becomes its gap (`none`, `small`, `medium`, `large` as `0`, `1`, `2`, `3`; an exact one as it is), the old default (0.5em) the gap `2`, unless the root sets one. The registry lost `iconGap`, the manifests `iconPosition`. A style with no icon renders byte for byte as before; the shipped presets were upgraded the same way. `ConfigRewrite` now keeps a preset that already did not validate (another design system's, whose Brand is not active) and that the upgrade adds no error to, upgraded, instead of blocking every rewrite: 32 stored styles, 10 of them Ilumnia's under Area's Brand. Rollback: the DDEV snapshot `pre-style-icon`.

## 4. Pieces

| Piece | Change |
|---|---|
| Registry | state `styleHover`, system `styleGroup`, on every group that takes the component hover; custom kind `offset` on translateX/translateY; `iconGap` removed; the Icon section's glyph |
| Manifests | button-style and link-style: the «Icon» node (`tag` svg, `profile` tag:span, hidden), the option `icon` owned by it, the root's `gap`; the button root's `display` |
| Manifest loader | node key `display` (a containerDisplay value the template always draws the node with) |
| Render | `StyleRefs::child()`, `nodes()`, `optionDefaults()`; `NodeClasses::styleIcon()` and the style group; `fl.styleIcon()` decorates the drawing's `<svg>` (the editor's hooks for a style's own icon); `_label.twig` draws it after the label |
| Upgrade | `StyleIconUpgrade`, the 2.8.0 migration, the import warning, `ConfigRewrite::keptBroken()` |
| Editor | `STYLE_HOVER`, `allowsStyleHover()`, `offersState()`, `triggerLabel()` («The {root}»), the forced hover on the root, the help scene, the style group in `compileNodeClasses()`, visibleWhen's declared display, the listing's `element` variants (`ComponentDefinition::rendersElement()`), the exact move input |
| Importer | `StylePresetBuilder::icon()`, `moved()`, `asStyleHover()`; `figma/styles` passes every node's groups |
| Tests | Pest (render, manifests, upgrade, styles, registry pins), Vitest (states, labels, style group, visibleWhen, listing), the read-only e2e `G-style-icon.spec.ts` |
