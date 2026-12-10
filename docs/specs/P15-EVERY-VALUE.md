# P15: every value a component renders is editable

**Status:** in progress, from 2026-11-24. Owner's priority: maximum.

## The rule

> «Todo debe estar en el editor de preset, y si falta alguna configuración hay que añadirla… sin ninguna excepción.»
> (owner, 2026-11-24)

- Every element a component renders is a node the preset editor selects, and every CSS value it renders is a control
  value of that node's preset.
- A template writes the element tree, the content and the hooks the runtime needs, and nothing that looks.
- The runtime sets state attributes (`data-fl-open`, `aria-pressed`…), and presets style those states.
- A property the registry lacks is added to it, in both compilers and in the editor.

**Why:** the product is sold as "lay it out in the editor". A look hidden in a template, a script or a stylesheet is
one the buyer can't change, so the product would be half of what is sold.

**What it reverses:**
- **R2** (`P1-RESIDUE-DECISIONS.md`), which kept position, insets, `isolate` and `pointer-events` out of presets and
  in the templates.
- **The 2026-11-15 rule** that templates hard-code structural positioning.

**The one thing that stays in the runtime** is a measurement, never a choice:
- Embla's drag position (`translate3d` on the track while it moves);
- the measured nav height that keeps anchor jumps below a sticky nav (`scroll-padding-top` on `<html>`);
- Formie's inline-submit offset (`--fl-form-inline-offset`), measured from the field beside it.

`tests/Looks/NoRuntimeLooksTest.php` allows only these three, and the `inlineStyle()` helper they write through.

## What was found (the audits of 2026-11-24)

| Area | Found | Phase |
|---|---|---|
| Component templates, 35 variants in 47 files | 250 class tokens, 50 elements with no node, 3 inline styles | 3 |
| Fragments, 12 files | 115 class tokens, 21 elements with no node | 3 |
| Runtime JS | 6 fixed looks, 30 state toggles written as classes or inline styles | 2 |
| Plugin stylesheets | the ground tones' ink mapping, the `fl-rich-text` look (14 rules), the marquee durations | 1, 4 |
| Registry bundles | hover animations' internals, `buttonVariant`, `buttonSize`, two gradients, `sharedBorders` | 1 |
| PHP | `shrink-0` on style icons, `block size-full` on network icons, the background bundle as a static class, Formie's theme mapping | 4 |
| Shipped presets | 27 free `extra` tokens | 4 |
| Figma importer | position, insets, `overflow-y-clip`, background layers, icon sizes, stroke widths and flips as template literals; 29 cases in the installed imports | 5 |
| Site | `<body class="text-gray-900">`, the link field's class setting | 6 |

Two guards hold the inventory as a ratchet: `tests/Looks/NoTemplateLooksTest.php` (210 looks in 48 template files) and
`tests/Looks/NoRuntimeLooksTest.php` (26 writes). Each freezes what remains in `tests/fixtures/p15/`, fails on a new
one, and fails when a fixed one is left in the file (`FL_UPDATE_P15_INVENTORY=1` rewrites it). Phases 2 and 3 empty
them, so the suite stays green while the work moves.

**The registry lacked:**
- position, insets, `overflow-y` and `clip`, isolation, pointer-events, CSS `visibility`, user-select, touch-action;
- flex-basis, place-*, grid rows, spans and auto-flow, `size-*`;
- skew and transform-origin, animation;
- SVG fill, stroke and stroke-width;
- italic, truncate and line-clamp, list-style, table layout and border-collapse;
- an `sr-only` value, `contents` and the other display values, `cursor: grab`;
- per-breakpoint translate.

zIndex was offered on `nav` alone.

## Phases

| Phase | What | Proof |
|---|---|---|
| 0 | this record, the look oracle (`tests/e2e/scripts/style-snapshot.mjs`), the two guards as ratchets, R2's manifest ban removed | a saved baseline of every shipped preset and the fixture's pages |
| 1 | the registry gets every missing property; bundles become explicit values | the vocabulary, the exports, the editor |
| 2 | states the runtime sets (`open`, `scrolled`, `hiddenOnScroll`, `pressed`, `stopped`); the runtime writes attributes only | the runtime guard, the browser suite |
| 3 | every template element a node, every literal a preset value; `TemplateLiteralsUpgrade` (schema 2.19.0) | the template guard, the oracle identical |
| 4 | ground tones and Formie's theme as values, Rich text as a style component, the PHP literals, the presets' `extra` tokens | the oracle identical |
| 5 | the importer writes node values, not literals; the installed imports rebuilt | the importer's goldens and bench |
| 6 | the link field's class setting off, the site layout's body colour, the written rules | the records |

## The oracle

`tests/e2e/scripts/style-snapshot.mjs` records, for every shipped preset (`docs/preview/<component>/<preset>`) and the fixture
site's pages, at 375, 768 and 1280 px, with reduced motion:
- every element's box and about 120 computed properties at rest;
- the same with `:hover` forced on each element that carries a hover class or a group marker;
- after opening the phone menu, the first dropdown and the first FAQ.

The baseline was taken on `main` before phase 0's code, in `storage/style-baseline/` of fields-library-web. Every phase
compares against it, and a phase is done when the comparison prints `IDENTICAL`.

## Phase 1: the registry (2026-11-24)

The registry went from 107 groups to 156:

| Where | New groups or values |
|---|---|
| A new domain, `position` (section **Position**) | `position` (static, relative, absolute, fixed, sticky), the insets as a box-model domain (`insetAll`, `insetX`, `insetY`, `top`, `right`, `bottom`, `left`: the spacing scale and tokens, auto, full, fractions, half and full the other way, an exact move either way), `isolation` |
| Layout | `overflowY`; `clip` and `scroll` on the three overflow groups; `size`; `contain`; `tableLayout`; `borderCollapse`; `zIndex` in **Position**, from −10 to 50 and auto |
| Flex and grid | `flexBasis`, `placeItems`, `placeContent`, `justifyItems`, `placeSelf`, `justifySelf`, `gridRows`, `gridFlow`, `colSpan`, `colStart`, `rowSpan`, `rowStart`; Grow's auto and fixed; Shrink's shrink; display's inline, inline-grid, contents, flow-root, table, table-row, table-cell and list-item |
| Typography | `fontStyle`, `textOverflow`, `lineClamp`, `wordBreak`, `textBalance`, `listStyleType`, `listStylePosition`, `verticalAlign`; the pre values of whitespace |
| Transform and effects | per-breakpoint Move X and Y; `skewX`, `skewY`, `transformOrigin`; `animation`, `animationDuration`, `animationDirection`; an SVG's `svgFill`, `svgStroke`, `svgStrokeWidth` |
| Visibility and interactions | `cssVisibility` (visible, invisible keeping its space, screen readers only); `pointerEvents`, `userSelect`, `touchAction`; the cursor's auto, text, move, grab and grabbing |
| Border | `outlineStyle`, in the form states too |
| Image | the focal position's four corners, per breakpoint |

**Who gets them:**
- The placement, overflow, visibility, interaction, size, list, table, animation and SVG groups are universal: every node takes them.
- The others join the profiles of a companion: the grid's own groups where `gridCols` is, an item's place where `flexGrow` is, the text's where `textSize` is, the slant and origin where `rotate` is, the outline style where `outlineWidth` is.
- The grid and flex child groups show only under a grid or flex parent, as their companions do.

**Names the Brand can't take any more:** a colour named `none`, and a spacing token named `full`, `fit`, `min` or `max`, since a control now offers each as a value of its own.

**Nothing renders differently.** A group a preset doesn't set compiles to nothing, so every stored preset keeps its classes: the render goldens (`tests/Render/GoldenTest.php`, every shipped preset in site and preview mode) are byte for byte the same. The oracle runs again once phase 2 changes a render.

**The registry is cached across requests.** With 156 groups, building the registry took about 70 ms of every CP and preview request in DDEV, against 55 ms before. The editor was ready about 200 ms later under load (1083–1125 ms on main, 1308–1325 ms on phase 1, the fixture's library editor). `controls\RegistryCache` keeps the built registry in Craft's data cache. Its key changes with every source file under `src/controls` (path, size, modification time) and with the Brand's token sets and labels. Read back, it costs about 3 ms. With it, the preview's server time is 98 ms against 124 ms on main, and the editor is ready in 506–509 ms against 518–526 ms (median of five loads on a quiet host).

## Phase 2: runtime states (2026-11-24)

**States the runtime marks and presets style.** The registry has eight runtime states. A node takes one only where its
manifest's `editor.states` names it (`ComponentDefinition::takesRuntimeState()`). They apply to every group that takes
the hover, and to display, CSS visibility, grid rows and pointer events.

| Tab | State | Variant | Mark |
|---|---|---|---|
| Open | `expanded` (This element), `inExpanded` (Its toggle) | `aria-expanded:`, `in-aria-expanded:` | a disclosure's `aria-expanded` |
| Closed | `closed` | `not-data-fl-open:` | a panel's `data-fl-open`, absent |
| Appearing | `starting` | `motion-safe:starting:` | none: `@starting-style`, with motion only |
| Paused | `paused` (This element), `inPaused` (Its control) | `data-fl-paused:`, `in-data-fl-paused:` | a control whose motion the visitor paused |
| Scrolled | `scrolled` | `data-fl-scrolled:` | a nav past 20 px |
| Hidden on scroll | `scrollHidden` | `data-fl-scroll-hidden:` | a nav while the page scrolls down past 80 px |

**Decisions:**
- **A panel's own look is its open one, and Closed hides it.** The editor edits what a visitor opens, and the panel's
  flex and grid controls stay shown at Base. The other way round (Base closed, an Open look that shows it) would hide
  them, since their rule reads the display at Base.
- **Fading is the preset's.** A panel fades in by its Appearing opacity, and out by its Closed opacity with **Hide
  after: Transition** (`transitionBehavior`, `motion-safe:transition-discrete`), which keeps it on screen until its own
  transition has run. Under reduced motion neither runs, as the runtime's fade did not. The runtime's timed fade and its
  inline opacity are gone.
- **The editor forces a runtime state by its real mark.** The frame sets `aria-expanded`, removes `data-fl-open` or sets
  `data-fl-scrolled` on the selection, or on the toggle or control around it. It puts every mark back after
  (`frame/bridge.ts` `RUNTIME_MARKS`). The appearing look is shown through a `starting` variant the frame adds.
- **The nav's toggles and option that chose a look are values** (`RetiredChoicesUpgrade`, applied on every rewrite and
  import, since only a pre-2.19.0 preset holds one):
  - Sticky nav is the root's position (sticky, top 0, stack order 50).
  - Hide on scroll down and Background on scroll are the root's Hidden on scroll and Scrolled looks, with its transform
    transition of 300 ms.
  - Open animation's Fade + Slide is the panel's Closed move.

  The runtime marks every nav, and one that sets no scroll look stays as it is. The scroll padding counts a nav whose
  computed position is sticky or fixed.
- **Every element the nav draws is a node** (32 in all):
  - the list items;
  - the dropdown's item, header, header link, chevron-only toggle and chevron;
  - the CTA's wrappers;
  - the mobile bar;
  - the menu button and its three bars;
  - the mobile dropdown's chevron and list;
  - the logo link.

  `TemplateLooksUpgrade` (2.19.0, migration-only) fills each stored preset with what the templates drew. It also moves
  the bars' look, which the `mobileToggle` node gave all three, onto the three bars; `mobileToggle` is the button now.
  Two collisions the baseline showed go the template's way: the sticky z-50 over a preset's z-20, and the transform
  transition over its `all`.
- **An imported menu** gets its Closed look (display none), its stack order 50 and its fade as values from Translate
  (`menuPanel()`). Build writes its open mark only.

**Not met yet:** the nav's scroll thresholds (80 px, 20 px) are still runtime constants. The plan had them as nav
options; they are behaviour rather than a look, and wait for the owner (decision in the closing list).

## Phase 3: templates carry no look (2026-11-24)

**Calls to action.** The templates passed `inline-flex items-center` to the button fragment of twelve CTAs. Each is its
node's values now:

- Content, CTA, Hero, Hero carousel, Columns, Tabs and Features: `containerDisplay` and `alignItems`, the grid's button
  and the list's link;
- Entries: the link buttons, and the section CTA;
- Pricing: the plans' buttons, which also take `justifyContent`, now one of their controls.

A style preset passes all its groups to the buttons that reference it, not only its appearance ones. So the row is each
button's own value, not its style's, which would change the buttons drawn without it (the nav's CTA among them).

**Entries' stretch rule.** A card's button was `self-stretch` when its classes held `w-full`, else `self-start`. It is
the button's own `alignSelf` now: the upgrade derives it from the node's base `buttonWidth`, and a new preset starts at
the start. A preset that widens a button later sets its alignment too.

**The button style's specimen.** A style has no markup of its own on the site. Its CP specimen draws as the site's
buttons are, an inline flex row centred, by a rule of the preview frame's with no specificity, so any value of the
style overrides it. The site's docs preview (`templates/_docs/preview.twig`) needs the same rule.

**Upgrade by variant.** `TemplateLooksUpgrade::LOOKS` is keyed by component, then variant (`*` for every variant). A
node only one variant has, such as Features' list link, is written there alone.

**Every element a template drew is a node.** Each component's looks are its nodes' values (`TemplateLooksUpgrade` writes
them into a stored preset of 2.18.0, as the shipped files hold them):

| Component | New nodes | Values that were the template's |
|---|---|---|
| Entries | the card's body, the date | a card is a column that clips; its body fills it; Portfolio lays its meta and title over the image |
| Footer | the phone and email links, the social labels and own icons | the image panel's cover, the address's upright text, a label for screen readers only |
| Tabs | the header's label | the tabs' and headers' pointer, the icon's size, the panel's fade in |
| Pricing | the table's head, body and caption, the screen-reader texts | the scroll area, the collapsed borders, the cells' top alignment, the icons' display and size |
| Features | the item's text, the check's icon | the image column's clip |
| Testimonials card | the star, the quote mark and its icon, the author | the stars' row, the quote's size, fill and opacity |
| Brands, Testimonials | the strip around the marquee | the clips, the rows' and grid's positioning |
| Carousel, Hero carousel | the slider, the viewport, the track, the hero's slides layer and slide frame | the layers, the drag cursor, the track's row and touch gestures |
| Form, footer with form | the sample drawing | its fill |

**The controls are elements.** The marquee's and the carousel's controls take their place, their layer, their focus
ring and their icons as values, the icons showing by **Paused** (`data-fl-paused`, which the runtime now sets on every
pause control: the marquee's, the video's and the carousel's rotation, whose `data-fl-stopped` it replaces). A fragment
declares the runtime states of its nodes (`Fragment::expand()`'s `states`), so every component that uses it takes
them. The carousel's two arrows were one node, `controls.arrow`; each sits at its own side, so each is a node,
`controls.prev` and `controls.next`. `CarouselControlsUpgrade`, which every rewrite and import applies, gives the shared
node's settings to both. Each dot's 24 px target is a node, `controls.dotButton`; the current slide's look applies
inside the button the runtime marks (`in-aria-[current=true]:`), so the button needs no group class.

**Pressed.** A new state, `active:` («Pressed»), on buttons, links and a carousel's viewport (`carousel:viewport`): the
carousel controls fade while pressed, and the viewport's cursor grabs. The editor forces it as it forces Disabled.

**An image slot that takes a video.** The image fragment's `video` parameter (Hero, Content, CTA, Features' showcase,
Tabs' media) makes the node the video's box, with the video, its pause control and the control's two icons as nodes
(`<node>.video`, `.video.pause`, `.video.pauseIcon`, `.video.resumeIcon`). The box takes `relative` only: phase 4's
oracle found that a hidden overflow is not harmless on an image (below). The video takes the image's fit and position.

**Left for phases 4 and 5:** the fragments' `class` parameters, which only imports still pass; the backgrounds
(`p.background.*`, `bg.classes()`, the hero's root class); and a video with no node of its own (a block's background, an
import's slot layer), which keeps the fragment's fixed classes until those get nodes.

## Phase 4: stylesheets, PHP and the presets' free classes (2026-11-24 to 25)

**What the oracle found in phase 3.** The comparison of phase 3 with `main` gave 105 differences, every one in a
hover record:
- **69 were hover targets only `main` had:**
  - the carousel dots' `group/dot`, a marker no node read;
  - the nav dropdown items' `group`.

  Their forced hover drew nothing. Main's own hover records of those elements compare equal to its rest records under
  the oracle's visual compare, which reports a colour planted in one of them.
- **36 were real, the Tabs image at 768 and 1280 px:** 576 px wide on `main`, 544 px on phase 3.
  - The image slot's box had taken `overflow-hidden` for its video.
  - On an `<img>` in a flex row, a hidden overflow makes the automatic minimum width 0, so the image shrank with the
    text beside it.
  - `overflow: clip` would have kept the image but changed an inline SVG, whose browser default is a hidden overflow.

  So the box takes no overflow at all. Its video clips its own picture at the box's corners with the box's radius:
  `rounded-[inherit]`, a new radius value, **As its parent**.

**The shipped presets' free tokens are values** (`FreeTokensUpgrade`, applied on every rewrite and import): each
`extra` token a shipped preset held is the value of a group, new ones included (the numbers' figures, the underline
offset, a list item's First item and Last item looks). The Entries and Features items are marked items, and
Testimonials' card slot is a node.

**A block's own background is its node's.** It binds to its node through `fl.attrs` (its `--fl-bg` and the system
binding). Its cover and the stacking context a video plays in are the node's values. The system bundle is the binding
alone; a preset's own background image covers its node by its values. Where the node draws the image once over its
box, its background layer draws it as an `<img>` instead, whose fit, position and corners are the node's background
values compiled from the registry (`NodeClasses::bgLayer()`, `PERFORMANCE.md` §4).

**A style's icon keeps its size** by its own Flex shrink, and a network's icon takes the social image node's classes
(`fl.svg` draws inline markup too).

**A block's own background video.** It is nodes of Content, CTA, Hero and Section (`BackgroundVideoFragment`,
`bgVideo`): the layer, its pause control and the control's two icons. The video fragment keeps its fixed classes only
for a video with no node of its own, which only imports have (phase 5).

**Bundles are values.** `BundlesUpgrade` runs on every rewrite and import, and an import says so (`bundles_expanded`):
- a button's **Variant** becomes the colours and border it drew, and its **Size** the paddings;
- the two named gradients become their exact gradients.

A linear gradient may now run to a side or a corner and interpolate in oklab, as Tailwind's do.
`tests/Presets/BundlesUpgradeTest.php` compiles every variant and size back to the classes the bundle drew.
`sharedBorders` waits for phase 5: the importer writes it.

**A hover animation's parts are controls.** Six groups in the Hover tab, shown with the animation that draws with
them:
- **Fill colour**;
- **Grows from**;
- **Icon distance**;
- **Gap in the layers**;
- **Animation duration**;
- **Animation easing**.

Each sets a CSS variable that its animation's classes read, with the value it drew before as the fallback. No preset
uses an animation today. In Chromium, each animation without parameters computes what it did at rest and on hover,
and with parameters each one reaches its property (the icon moves 12 px for a distance of 3).

**The Background tones are the Brand's** (`brand\BrandGrounds`, Colours › **Background tones**):
- The model holds each ink's colour on each tone: a Brand colour, white or black, at an alpha below full.
  - A Brand stores only the inks it changed, so an unchanged Brand writes nothing new to Project Config.
  - A colour in a group that is off is kept, as a gradient's end is.
- The CSS writes `--fl-ground-<tone>-<ink>`, and `resources/css/grounds.css` now only says which variable each ink token
  reads.
- The default Brand writes the colours the stylesheet set until 2.19.0 (`tests/Brand/GroundsCssTest.php`).
- The Brand page's TS twin draws a change live, and a renamed colour carries its tones.
- The editor's ink swatches show the page tone's colours.

**Rich text is a style component** (`rich-text-style`, preset **Article**), with eleven nodes:
- its paragraphs and headings h2 to h4;
- its lists, numbered lists and their items, and a list inside an item, of either kind;
- its quotes and its links.

`fl.richText(value, c)` gives each element of the text its node's classes, and in the preview the editor's hooks.
The editor selects and edits those elements as any other. The plan had descendant classes compiled in both compilers;
classes on the elements need no new compiler mechanism and no special case in the editor's live patch.

The starter's post template renders its body in the default style
(`fl.renderPreset('rich-text-style', null, {source: entry})`), and `resources/css/rich-text.css` is gone.
- A list's and a quote's indent are the stylesheet's 1.5 em and 1 em: a new group, **Indent** (`ps-[…]`, in em, so it
  follows the text's size), which phase 5's imported lists take too.
- The underline offset takes an exact value in em, 0.2em.

**The form theme is the preset's.** The form fragment's wrapper takes twelve groups in a **Form theme** section:
- accent, accent on hover and button text;
- field edge and focus ring;
- headings, text and muted text;
- links and links on hover;
- corners and text style.

Each sets a neutral `--fl-form-*` variable. Formie's adapter reads it before the Brand value it used, so a form with no
theme draws as before. Core names no forms plugin. Formie's own palettes still follow the Brand's primary and neutral
scales.

**Verification.**
- **The oracle**, phase 4 against `main`: 58 differences.
  - 57 are hover targets only `main` has, which draw nothing, as in phase 3.
  - One is new: `rich-text-style`, the new component.
  - Tabs, the Sections (their bands and tones) and `/fixture-kit` are identical.
- **The fixture site** at phase 4: `presets/install --dry-run` reports 93 presets unchanged, and `css/verify` finds no
  class missing.
- **The read-only browser suite in Chromium:** 303 passed. The 5 failures were pins of the old trees: the Hero's 12
  elements (20 now, its background video's and its image's video included), the nav CTA's depth, the container's
  centred text (a Text align value now, no free class), the dropdown's `opacity-100` class (its Closed look now) and
  the 20 components (21 with Rich text). The specs follow the new trees.

## Phase 5: the importer writes values, not literals (2026-11-25)

**Imports' looks are their nodes' values.** Build wrote an import's placement, mirrors, clip, list markers, icon
drawings, video controls and background layers into its template as classes. Translate writes them as values now
(`docs/internal/figma/PLAN.md` §47, `docs/figma/CONTRACTS.md` §4), and Build writes no class:
- **Placement** (`figma\translate\Placement`): a node's position, its insets in px or in % of the parent, its centring
  moves, its isolation and a covering image's size, each breakpoint's whole; the mirrors as **Scale X** and **Scale Y**
  **Mirrored**; the root's clip below, a page block's only.
- **The elements Build writes for a node** are nodes of their own: a rich text's lists, an icon's drawings (per version,
  under a look, or a menu toggle's Open drawing), a video slot's video and controls, and a box's background image. An
  imported image takes the image fragment's video nodes.

**The fragments take no class.** The button, link, links, image and video fragments lost their `class` parameters: no
library template passed one since phase 3, and the importer passes none now. Every element of the video fragment is a
node:
- a loop needs its pause control's node (WCAG 2.2.2): a slot without one plays its video as a player, with the
  browser's controls;
- an embed's poster, play control and icon are nodes, and the provider's player waits in a `<template>` as its node, which
  the runtime copies when a visitor plays it (no inline style).

**The registry grew where the importer needed it:**
- an exact place either way, in px or in %, for every inset (the custom kind `place`), and the editor's exact-value
  input chooses its unit;
- a list's **Indent** (in em), the **Container type**, **Scale X** and **Scale Y**, and the state **Playing as a loop**
  on the pointer events;
- **Row spacing** beside Stack spacing, each with a 1 px overlap. Shared borders, a choice that drew both axes, is a
  bundle `BundlesUpgrade` expands into them.

**The inventories are empty.** No template or fragment writes a class (`tests/fixtures/p15/template-looks.json`), and the
runtime writes no look (`runtime-looks.json`).

**Verification.**
- Pest (3,552), phpstan, Vitest (24,228) and the typecheck pass; the editor bundle is rebuilt.
- Every render golden changed by its attributes' order alone: the image fragment writes its node's class first.
- Every importer golden was rewritten: the styles gain the parts and the placement values, the templates lose their
  classes.
- **The bench** meets every fixture's targets, each number the baseline's within 0.03 % of pixels, once Verify measured
  the parts too: it hid every element of no structure node, the parts included (`hideAdded()` keeps `<node>.<part>`
  now), and opened a phone menu as the old runtime did (it sets `data-fl-open` now).

## Phase 6: the site, its content and the rule written down (2026-11-25)

**A link field offers no class.** An entry chooses presets, never a look: fields-library-web's
`m261125_000001_fl_link_no_class` took «Class» out of `fl_link`'s advanced fields, the install bundle carries it, and
`render\views\LinkView` renders no class a link stored before.

**The running text's ink is the Brand's.** The site layout's `<body>` lost `text-gray-900`, a class the site's
Tailwind never compiled, so the page's text was the browser's black. `app.css`'s `body` rule, the site's and the
starter's, gives it `--fl-ink-body`. The post template renders its body in the default Rich text style, as the starter
does.

**fields-library-web took 2.19.0** (snapshot `pre-template-looks`): the migration upgraded 88 stored presets, `presets/install`
added the Rich text style's Article, and `css/verify` and `project-config/diff` are clean.

**The Home's six imports were planned and built again** from their workspace snapshots (`figma/plan`, then
`figma/build`: Build reads the plan's artifacts, so a build alone writes a new template over an old plan). Each package
is byte-identical to its golden. Two presets, unedited, took their new values through `presets/install`. Four the site
had edited would have been skipped and kept no placement, so each took its new preset with the site's edits on top: the
edits are the stored preset's differences from the package preset it was installed from (seven values, five of them a
text style), applied to the new package preset and imported by uid (`presets/import`).

**The oracle**, fields-library-web's Home and guide pages against `main`:
- the guide's sidebar lists the new page Rich text, which moves the items below it;
- the Home's boxes inherit the Brand's ink instead of black, painted only by the Pricing's checkmarks: their preset gave
  them no colour, and Figma declares `neutral/600` for them, which they take now (owner decision);
- the menu toggle's `group` was a hover target that drew nothing, as in phases 3 and 4;
- the toggle's drawings and the FAQ answer's grid row are elements of their own; every box and computed style else is
  `main`'s.

**The rule is written down:** the project's and the owner's CLAUDE.md, the plugin's `CONTEXT.md`, R2 marked superseded
in `P1-RESIDUE-DECISIONS.md`, and the changelog.

**The browser suite** (the E2E fixture site reset from clean and seeded at plugin `ab38b742`, site `4d663c8`): the
read-only suite in Chromium, 308 passed, the accessibility (`H-a11y-*`) and performance (`P-performance`) specs
included.
In Firefox and WebKit (the release run), 606 passed and 8 skipped. Two WebKit keyboard specs of `H-a11y-cp` fail, again
when run alone: the Rename dialog lets the third Tab leave it, and the editor's zoom select shows no focus. P15 changed
neither the dialog nor the preview's toolbar, and no WebKit run of these specs after their last change (2026-11-20) is
recorded, so they are not attributed yet (roadmap `p15-release-checks`).

**Not run:** the upgrade replay of a 2.18.0 dump, since none exists (`docs/internal/records/UPGRADES.md` keeps dumps of published
versions, and the plugin is unpublished); fields-library-web's own upgrade from 2.18.0, with its content, stands for it above.

## Follow-ups: the owner's decisions (2026-11-25)

**The answers.** The owner accepted the defaults of decisions 3 to 7, 9, 11 and 12 (Entries' stretch rule, the
carousel's two arrows, the background containers' position and isolation, a network icon on the social image node, the
Pressed, First item and Last item states, no quick picks for button variants and sizes, rich text by element classes,
the Pricing checkmarks in Figma's `neutral/600`), and decision 10 (Formie's palettes on the Brand's scales) for now. 8
needs nothing: nothing is imported while the plugin is developed. 1, 2 and 13 asked for work:

**The nav's scroll distances are nav options** (1): **Scrolled after** (0, 20, 50, 100 or 200 px; 20 by default) and
**Hide on scroll after** (80, 160, 320 or 640 px; 80 by default), on the nav's root. The template writes them as
`data-fl-nav-scrolled-after` and `data-fl-nav-hide-after`, and the runtime reads each nav's once, the old constants its
fallbacks (`resources/runtime/HOOKS.md` §1.1). The shipped nav presets hold the defaults, so every nav marks as before.

**`transitionMs` is gone** (2): since phase 2 nothing called it but its own test.

**No preset depends on the site's body rule** (13, plugin schema 2.20.0). With the site's `body` rule neutralised,
53 of the 79 shipped presets drew some text otherwise: buttons, links, the nav's links, the footer's description and
social label, the Rich text's paragraphs and Pricing's caption took their font family, letter spacing and sometimes
line height from it, and three texts their colour.
- **`RunningTextUpgrade`** gives each such text the Brand's running-text style, `textStyle: body-md`, where neither it
  nor a node around it sets one. That is what it inherited; its own size and weight still win, so it draws as it did.
  The three colours take the ink their siblings use: the titles of Columns › Feature row and Content's presets `ink`,
  Pricing › Comparison's caption `ink-soft`.
- It runs once, in `m261125_002300_fl_running_text` (`docs/internal/patterns/UPGRADE-PATTERNS.md` §10). The shipped presets and the
  manifests' initial values take the same values. The heading fragment takes a part's initial values (`initial`),
  which Content's title uses.
- The module buttons and Features' grid link take their look from the button and link styles, so those two styles
  cover them. Two buttons that draw their own look (Entries' section CTA, Features' list link) take it too: the guard
  found them.
- **The guard** is the read-only spec `S-presets-own-type`: every shipped preset's guide preview draws its texts the
  same with the site's body rule neutralised. A unit test holds each listed text's surrounding nodes to its manifest,
  and every listed component's initial settings to the upgrade.
- The site keeps its `body` rule as the base for what no preset styles: a developer's own templates and other plugins'
  output.

**Verification.** Pest, phpstan, Vitest and the typecheck pass. Every changed render golden differs only by
`fl-text-body-md`, the two inks and the nav's two attributes. The fixture site was installed at 2.19.0 and upgraded to
2.20.0 (29 presets upgraded, each still equal to its shipped file). `S-presets-own-type` passes on it.
The read-only suite in Chromium passes (309, `S-presets-own-type` among them). fields-library-web took 2.20.0 (snapshot
`pre-running-text`): 31 presets upgraded, none of the Home's imports; `css/verify` and `project-config/diff` are clean,
and the Home's oracle is identical to phase 6's.
