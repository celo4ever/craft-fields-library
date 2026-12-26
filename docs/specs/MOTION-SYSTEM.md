# The motion system

The Brand's **motion system** is nine site-wide choices — the rhythm, how the menu and the links answer the pointer, how
the buttons do, how the headline enters, the scroll indicator, the scroll speed, how a list answers the pointer, how blocks appear on scroll and how one
page gives way to the next — made on the Brand page's Motion tab, which shows each choice playing on a mock of the site
before it is saved. What is chosen there is what the site does: the Brand writes the CSS, the presets declare which of
their nodes play which part (a **role**), and the runtime adds what CSS cannot do alone.

It translates a motion configurator's prototype (its step «Movimiento e interacciones»): its eight groups, their options,
the rhythm table and the preview's camera; the Button hover is the library's own ninth. Where the prototype's preview and its exported CSS disagreed, the preview's
numbers are kept (§9).

With every choice on **Auto**, the site is exactly what it was before: no role class has a rule and no runtime piece
starts. A site that upgrades changes only when someone picks.

## 1. The choices

`motionSystem` in the Brand model: nine keys, each `auto` by default and stored only when it is something else.

| Key | Options (id) | Auto |
|---|---|---|
| `rhythm` | `soft`, `quiet`, `lively`, `crisp` | the site's Timing tokens (§2.2) |
| `navHover` | `underline`, `centerline`, `opacity`, `dot`, `invert`, `roll` | the nav preset's and the Link styles' own hover: no rule |
| `buttonHover` | `lift`, `fill`, `invert`, `roll`, `arrow` | the Button styles' own hover: no rule |
| `titleEntrance` | `chars`, `words`, `rise`, `clip`, `fade` | no entrance |
| `scrollIndicator` | `none`, `hairline`, `bar`, `rail`, `percent` | none |
| `scrollPace` | `instant`, `smooth`, `inertia` | native (`instant`); Auto never picks inertia |
| `listHover` | `dim`, `tint`, `slide`, `none` | none |
| `scrollReveal` | `zoom`, `rise`, `fade`, `scrub`, `none` | none |
| `viewTransition` | `fade`, `slide`, `curtain`, `instant` | the Brand's `pageTransition`: on = `fade`, off = `instant` |

`pageTransition` (a bool since 1.3.0) stays readable in Brand files `fields-library-brand@2`. A stored `viewTransition`
wins over it, and saving a `viewTransition` writes `pageTransition` to match (`fade|slide|curtain` = true, `instant` =
false), so an older reader of the file still gets a crossfade or none.

## 2. The values

`motionValues` in the Brand model: every number and colour the system's CSS uses, each editable on the Motion tab
(P15). A value is stored only when it differs from what the rhythm gives.

### 2.1 Names, units and validity

`BrandMotionSystem::VALUES` lists each value's kind, range and variable; the validator refuses a value outside it at
`motionValues.<key>`. A **kind** says how it is written: `ms`, `px`, `em`, `vh` a number with that unit; `factor` and
`int` a bare number; `curve` a CSS easing (`BrandTiming::valid()`: a keyword or a `cubic-bezier()` with x in 0–1);
`pair` two whole px lengths (`3px 6px`); `colour` a colour pick; `font` `mono` or a Brand font.

| Group | Values (default or source) |
|---|---|
| Rhythm (§2.2) | `ease`, `curtainEase`; `navMs`, `enterMs`, `leaveMs`, `frameMs` (0–5000); `charDelayMs` (0–200), `wordDelayMs` (0–400); `charOffset` (em, 0–2); `frameScale` (1–1.5); `dimOpacity` (0–1); `progressPx` (1–12), `slidePx` (0–40), `scrollShiftPx` (0–80) |
| Navigation | `lineThickness` 2px, `centerLineThickness` 1.5px, `lineOffset` 2px, `dotSize` 4px, `dotOffset` 5px, `blockPadding` `3px 6px`, `invertMs` 160 |
| Buttons | `liftPx` 2px (0–12), `arrowPx` 4px (0–24) |
| Headline | `wordOffset` 0.32em, `riseOffset` 16px, `fadeOffset` 4px, `clipOffset` 10px |
| Indicator | `hairlineOpacity` 0.5, `railWidth` 3px, `railHeight` 82px, `railInset` 10px, `railRadius` 0px (0–12), `railScrollbar` 1 (a switch: 1 on, 0 off), `percentInset` 12px, `percentSize` 12px, `percentPadding` `2px 5px`, `percentOpacity` 0.85, `percentFont` mono, `indicatorLayer` 60 (its z-index) |
| Reveal | `scrubScale` 0.64, `scrubOpacity` 0.68, `scrubFrom` 4vh, `scrubTo` 76vh |
| Pages | `viewOffset` 14px |
| Scroll | `paceSmooth` 0.16, `paceInertia` 0.075 (the glide's step), `linkGlide` 1 (a switch: a link to a Section glides there; 0 lands it at once) |
| Colours | `ink` `ink-strong`, `paper` `white`, `surface` `ink-surface`, `tint` `ink-accent`, `rule` `ink-muted/25` |

Each is written as `--fl-sys-<name>` (`--fl-sys-nav`, `--fl-sys-dim`, `--fl-sys-line`…; the list is
`BrandMotionSystem::variables()`, which no other Brand token may write, with `--fl-sys-pace` and the rules' own
`--fl-sys-from` and `--fl-sys-i`).

A **colour pick** is a colour the Brand draws (a stop such as `neutral-900`, a named colour, `white` or `black`) or an
ink token (`ink-strong`, `ink`, …, `ink-surface`, `ink-surface-accent`), with an optional `/<alpha>` of 1–99, as a
Background tone's ink is written. It compiles to the colour's variable, in a `color-mix()` with transparent at its
alpha, and is set on the role classes themselves, so an ink token follows the Background tone each node sits on. A pick
the Brand no longer draws falls back to its default.

### 2.2 What each rhythm gives

The rhythm table is the prototype's, whole: its five fields that its preview never read (leave, letter delay, letter
offset, image scale, dimming) are the source here. Progress, slide and shift, which the prototype computed, are its
values at each rhythm's own quick preset; a word's step is its preview's 2.4 letters'.

| Value | `soft` | `quiet` | `lively` | `crisp` | Auto |
|---|---|---|---|---|---|
| `ease` | `cubic-bezier(0.215, 0.61, 0.355, 1)` | `cubic-bezier(0.25, 0.46, 0.45, 0.94)` | `cubic-bezier(0.16, 1, 0.3, 1)` | `cubic-bezier(0.4, 0, 0.2, 1)` | Timing `easeOut` |
| `curtainEase` | `cubic-bezier(0.5, 0, 0, 1)` | `cubic-bezier(0.4, 0, 0.2, 1)` | `cubic-bezier(0.22, 1, 0.36, 1)` | `cubic-bezier(0.4, 0, 0.2, 1)` | Timing `easeInOut` |
| `navMs` | 600 | 380 | 320 | 180 | Timing `fast` |
| `enterMs` | 600 | 420 | 480 | 240 | Timing `slow` |
| `leaveMs` | 300 | 220 | 200 | 140 | `round(slow / 2)` |
| `frameMs` | 1500 | 900 | 850 | 500 | `min(slow × 2, 5000)` |
| `charDelayMs` | 25 | 16 | 20 | 10 | `round(stagger × 0.4)` |
| `wordDelayMs` | 60 | 38 | 48 | 24 | `round(letter × 2.4)` |
| `charOffset` | 0.4 | 0.2 | 0.45 | 0.25 | soft's |
| `frameScale` | 1.04 | 1.02 | 1.05 | 1.02 | soft's |
| `dimOpacity` | 0.5 | 0.42 | 0.48 | 0.35 | soft's |
| `progressPx` | 3 | 3 | 3 | 3 | 3 |
| `slidePx` | 9 | 9 | 9 | 9 | 9 |
| `scrollShiftPx` | 22 | 20 | 21 | 21 | soft's |

Auto's leave is about half the entrance and its reveal about twice it, as across the prototype's four rhythms; its
letter step is two fifths of the list stagger (24ms at the library's 60, soft's 25). With the library's Timing Auto
gives ease `cubic-bezier(0.22, 1, 0.36, 1)`, curtain `cubic-bezier(0.65, 0, 0.35, 1)`, nav 120, enter 450, leave 225,
frame 900, letter 24, word 58, and it follows the Timing card as it changes.

`BrandMotionSystem::values($model)` returns every value in force: the rhythm's (or Auto's) and `FIXED`, then the set
ones over them. Editing a value on the Motion tab sets it; the rhythm's readout then says «Custom». Picking a rhythm
again clears the set rhythm values (not the others).

## 3. Storage and files

- Project Config `fieldsLibrary.brand.motionSystem` (only the keys not `auto`) and `fieldsLibrary.brand.motionValues`
  (only the values that differ). No migration and no schema bump: both are absent on every site until someone picks.
- `BrandValidator::motionSystem()` refuses an unknown key or option, and `motionValues()` an unknown key or a value
  outside §2.1, each with its path (`motionSystem.navHover`, `motionValues.dimOpacity`).
- `BrandFile` carries both whole; `changes()` reports «Motion system: <key> <from> → <to>» and «Motion values: <n>
  changed».
- `BrandMotionReport` (`fields-library-brand-motion@1`) adds `system` (the nine effective choices) and `systemValues`
  (§2.1's keys); it removes nothing.

## 4. Roles

A preset says which of its nodes play which part of the system, with two groups in the Motion section of
`src/controls/groups/effects.php`:

| Group | Values → class | Meaning |
|---|---|---|
| `entranceRole` | `headline` → `fl-role-headline`, `media` → `fl-role-media`, `block` → `fl-role-block` | the node enters as the headline, as a picture, as a block |
| `hoverRole` | `item` → `fl-role-item`, `nav-link` → `fl-role-nav-link` | the node answers the pointer as a list item, as a menu link |

Neither is responsive or takes a state. `NodeClasses::role($node)` returns `{entrance, hover}` (each a value or null).

**Shipped presets** set them, each where its manifest has the node:

| Role | Nodes |
|---|---|
| `headline` | `heading.title` of Hero and Hero carousel |
| `media` | `image` of Hero, Content, Feature, Entries and CTA; Entries' `featuredImage`; `media` of Tabs and Timeline |
| `block` | each Section's heading wrapper, `heading` (Brands, Carousel, Columns, Countdown, Entries, FAQs, Feature, Form, Pricing, Section, Tabs, Testimonials, Timeline, TOC); the CTA's `card`; Timeline's `card` |
| `item` | Entries' and Feature's `item`, Pricing's `card` and `featuredCard`, Timeline's `event`, TOC's `item` |
| `nav-link` | the nav's desktop links: `link`, `dropdown`, `dropdownHeaderLink` |

Not given one: a carousel's slides (Carousel, Hero carousel, Testimonials' cards), which enter sideways under the
carousel's own motion; logos, icons and avatars, which are not pictures; the rich text's and the buttons' repeated
nodes, which the manifest marks `item` but are not a list's items; the mobile menu's links, which its own motion opens.
A site's own presets and imports take roles in the preset editor, or a site migration. On a node with a role, a choice
other than Auto wins over the preset's own utilities on the properties it styles (§5): the role is the opt-in, and a
preset that wants its own look on a node leaves its role empty.

**Links and buttons a style dresses** need no role of their own: `NodeClasses::role()` derives one. A node with no
`hoverRole` that a Link style dresses plays `link` (`fl-role-link`), and one a Button style dresses `button`
(`fl-role-button`): its effective style (`StyleRefs::effectiveRef()`, the Button style's default for a button that names
none). A style preset drawn alone, in the CP's preview, plays none. The precedence:

1. the node's own `hoverRole` (a menu link stays `nav-link`, whatever style dresses it);
2. the style's own hover animation, `linkHoverEffect` or `hoverEffect` on its root (or on the node): an animation, or
   **None** (`still` → `fx-still`, a marker with no rule; not `none`, the value P7 retired, which an import of an older
   preset still rewrites to no transition), keeps the style's own and gives no role;
3. the Brand: `navHover` for a link, `buttonHover` for a button; on Auto the class has no rule.

The Figma importer writes no hover animation, so an import follows the Brand until its style is given one. No plugin
migration: the role is read from the presets at render, so a site that upgrades changes only when its Brand picks, or
already picks a `navHover`: that choice moves its Link styles' links from 1.18.0 on.

**The page's first block** (`RenderEngine::withoutEntrances()`) keeps `headline` — its entrance is CSS that plays at first
paint and its LCP is measured (§10) — and drops `media` and `block`, so the first picture is never held back.

**The server's part** for a node with a role, when the Brand's choice needs it:
- `headline` with `titleEntrance` `chars` or `words`: `fl.inline($html, c, node)` splits the text (§6); with any
  entrance, outside the first block, `fl.attrs()` writes `data-fl-motion` (§5).
- `media` or `block` with `scrollReveal` other than `none`/Auto: `fl.attrs()` writes `data-fl-motion` (the When in view
  hook, HOOKS.md §19), so `motion.js` marks it `data-fl-in-view` and writes its index among the parts entering with it,
  in the page's order (`--fl-motion-index`); `scrub` writes no hook (a view timeline drives it).
- `nav-link` or `link` with `navHover` `roll`, and `button` with `buttonHover` `roll`: `fl.attrs()` adds `fx-text-swap`,
  the marker for which `fx.js` already builds its two text layers (HOOKS.md's text-swap); the system's CSS styles them,
  not the hover effect's classes. `link` and `button` also write their class.
- A menu link (`nav-link` alone) to the page being viewed takes `aria-current="page"` from the runtime (§7.4), for `dot`, `underline`,
  `centerline` and `invert`, which draw on `[aria-current]` as on `:hover`. Not from the server: a site may cache its
  header once for every page, and a mark written into it would name the wrong page.

## 5. The CSS

`BrandMotionSystem::css($model, $drawn, $fonts)` is written in the site's `_fl-brand.css` after the motions
(`BrandCss::build()`; never in `rootCss()`, which styles pages that are no site page). It is empty while every choice is
Auto. Otherwise:
1. in no layer, so on a node a preset gives a role the site-wide choice wins over the preset's own utilities (the
   utilities layer) on the properties it styles, as a Brand choice must show on the site: a `:root` rule with every value's variable but the colours; a rule setting the colours on the role classes;
   each chosen option's **still** rules (a look, which holds under reduced motion); then its **moving** rules
   (transitions, animations, the holds before an entrance, the pace) inside `@media (prefers-reduced-motion:
   no-preference)`;
2. then the view transition's moving rules in their own such query (the page's, no node's).

A visitor who asks for reduced motion so gets every element in its final place with nothing moving, and native
scrolling. The CSS of every option is `tests/fixtures/brand/motion-system-css.json`, which `MotionSystemTest` writes
and the Motion tab's twin (`resources/editor/src/brand/motionSystem.ts`) matches byte for byte.

| Choice | Option | Still | Moving |
|---|---|---|---|
| `navHover` | | every rule on `:is(.fl-role-nav-link, .fl-role-link)`: the menu's links and the links a Link style dresses | |
| | `underline`, `centerline` | an `::after` line (`--fl-sys-line` or `-line-center`, `--fl-sys-line-offset` below), `scaleX(0)` from the left or the centre, `scaleX(1)` on hover, focus and `aria-current`; the link role's `text-decoration-line: none` on those same states only, so a Link style's text underline gives way to the line while it shows and still marks the link at rest (WCAG 1.4.1) | its transform at `--fl-sys-nav` |
| | `opacity` | the other links of the same `[data-fl-nav]` at `--fl-sys-dim` while one is hovered; a link outside a menu dims itself | opacity and color at `--fl-sys-nav` (color, so a preset's own hover colour still eases) |
| | `dot` | an `::after` dot (`--fl-sys-dot`, `--fl-sys-dot-offset` below, `tint`), `scale(0 → 1)` | its transform |
| | `invert` | `--fl-sys-block-padding` on a menu link (`.fl-role-nav-link`) alone, so a link elsewhere keeps its place and the block draws around its text; `ink` background and `paper` text on hover, focus and `aria-current` | both at `--fl-sys-invert`, linear |
| | `roll` | the text-swap layers fx.js builds for `.fx-text-swap` (§4): the copy below, both rise the link's own height (`--fl-fx-travel`, fx.js) on hover and focus, the layers keeping the link's gap to its icon | their transform |
| `buttonHover` | | every rule on `.fl-role-button`, a button a Button style dresses; its transition at `--fl-sys-nav` on `--fl-sys-ease`, over transform, translate, scale and the colours: never box-shadow, so a style's focus band shows at once | |
| | every option | `BUTTON_OWN_MOVE`: `translate: none` on the button and its `svg` on hover and focus, so a style's own move (its Move X or Y in any state, hover and pressed included, which Tailwind writes as `translate`) gives way to the Brand's, which moves by `transform`; the button then stays under a pointer that comes slowly from below | |
| | `lift` | `translateY(-var(--fl-sys-lift))` on hover and focus; while hovered, a `::after` `--fl-sys-lift` tall below the button (`position: relative`), so the pointer the button rises from still holds it | its transform |
| | `fill` | an `::before` in `ink` behind the label (`isolation: isolate`, `overflow: hidden`), `scaleX(0 → 1)` from the left, the label in `paper` | its transform, the label's color |
| | `invert` | `ink` background and border, `paper` text on hover and focus | the three colours at `--fl-sys-invert`, linear; transform, translate and scale at `--fl-sys-nav` on `--fl-sys-ease`, so a style's press keeps its ease |
| | `roll` | as the links' roll, the in layer centred over the button's padding | their transform |
| | `arrow` | its `svg` (the style's icon) at `translateX(var(--fl-sys-arrow))` | its transform |
| `titleEntrance` | `chars`, `words` | the split (§6): letters and words inline blocks, a word never broken, the copy visually hidden | each letter (word) rises from `--fl-sys-char-offset` (`--fl-sys-word-offset`) and fades in at `--fl-sys-enter`, `--fl-sys-i` steps of `--fl-sys-char-delay` (`--fl-sys-word-delay`) |
| | `rise`, `fade`, `clip` | — | the headline rises from `--fl-sys-rise` or `--fl-sys-fade` and fades in, or is uncovered from below (`clip-path`) from `--fl-sys-clip` on the curtain curve |
| `scrollIndicator` | `hairline`, `bar` | a fixed line at the top, 1px (`ink` at `--fl-sys-hairline-opacity`) or `--fl-sys-progress` (`tint`), filled to `--fl-scroll-progress` | — |
| | `rail` | a fixed rail on the right (`--fl-sys-rail-*`, `rule` track, `ink` fill), hidden below `md`; its track rounded by `--fl-sys-rail-radius`, and its fill by the same radius over a vertical one divided by the progress (`max(var(--fl-scroll-progress, 0), 0.01)`), since the fill grows by `scaleY` and its corners must reach the screen as the track's; no `overflow` on the rail, which would clip `RAIL_SCROLLBAR`'s hit area; while `railScrollbar` is on, `RAIL_SCROLLBAR` from `md` up: the root's scrollbar hidden where a rail is on the page (`:root:has(.fl-sys-progress)`, `scrollbar-width: none` and `::-webkit-scrollbar` for a Safari without it), and the rail taking the pointer (`grab`, `touch-action: none`) across a hit area at least 24px wide, WCAG 2.2's target size | — |
| | `percent` | a fixed label at the bottom right (`--fl-sys-percent-*`) | — |
| `scrollPace` | `smooth`, `inertia` | — | `:root { --fl-sys-pace }`, which pace.js reads (§7.3); `scroll-behavior` is left as it is, since the runtime's anchor scroll is already smooth and a CSS one would fight the glide |
| `listHover` | `dim` | the other items of the same list at `--fl-sys-dim` while one is hovered | opacity at `--fl-sys-nav` |
| | | Dimming (navHover `opacity`) and the three list looks sit in `@media (hover: hover)`, as the library's Another item hovered does: on a touch screen a tap leaves no list dimmed. The stage plays them on any device (`demoCss()`), and reads the rail's width queries as at a desktop's width (`(width < 48rem)` → `not all`, `(width >= 48rem)` → `all`): its frame is at most 620px wide, and it shows the desktop site. | |
| | `tint` | the hovered item on `surface` | its background |
| | `slide` | the hovered item shifted `--fl-sys-slide` | its transform |
| `scrollReveal` | `zoom` | — | pictures held at opacity 0 until in view, then an animation in from opacity 0 and `--fl-sys-frame-scale` at `--fl-sys-frame`, filled backwards only: an animation, not a transition, so the node keeps its own transitions, and once it ends the preset's look is back; delayed `min(--fl-motion-index × step, --fl-stagger-span)`, the step the node's Stagger (`--fl-motion-step`) else the Brand's `--fl-stagger`, so the nodes one report brings into view under one parent enter one after another (HOOKS.md §19) |
| | `rise`, `fade` | — | pictures and blocks held at opacity 0 until in view, then the same animation from opacity 0 (risen `--fl-sys-shift`), with the same delay |
| | `scrub` | — | pictures scale from `--fl-sys-scrub-scale` and fade from `--fl-sys-scrub-opacity` with a view timeline, `cover --fl-sys-scrub-from` to `cover --fl-sys-scrub-to`; without view timelines they show at rest |
| `viewTransition` | `fade`, `slide`, `curtain` | — | `@view-transition { navigation: auto }`, also inline first in the head (`BrandMotionSystem::optIn()`, printed by `fl.brandFonts()`: Chromium aborts the arriving page's transition when the stylesheet holding the opt-in comes after its first style pass); the old page leaves at `--fl-sys-leave` (fading, or rising `--fl-sys-view-offset`) and the new one enters at `--fl-sys-enter`; the curtain uncovers the new page from below on the curtain curve |

The holds wait for `:root[data-fl-motion-ready]` and a node's `data-fl-motion` (HOOKS.md §19), so a page whose runtime
never runs shows everything. A headline outside the page's first block waits until it is seen, its animation paused
until `data-fl-in-view`; in the first block it carries no hook and plays at first paint. `none` (indicator, list,
reveal), `instant` (pace, page change) and Auto write nothing. With `viewTransition` set, `BrandCss::PAGE_TRANSITION`
is not written (one rule set, never two).

## 6. The split headline

`FlHelper::inlineIn($html, ?NodeClasses $c, ?string $node)` prints an inline text as `fl.inline()` does (whose signature
stays, the public surface's), and when `$c->role($node)['entrance'] === 'headline'` and the Brand's `titleEntrance` is
`chars` or `words`, writes it twice (`render\HeadlineSplit`):
```html
<span class="fl-sys-split" aria-hidden="true"><span class="fl-sys-w"><span class="fl-sys-c" style="--fl-sys-i:0">M</span>…</span> …</span><span class="fl-sys-sr">Move unhurried</span>
```
- Text nodes only are split; an element inside (a Brand mark's `<span>`, `<em>`, `<br>`) keeps its place, its own
  letters split inside it. The index runs across the whole headline, spaces not counted (the prototype's).
- `words` writes the `.fl-sys-w` spans with `--fl-sys-i` and no `.fl-sys-c`.
- `.fl-sys-sr` (plugin `resources/css/motion.css`) is the visually hidden copy assistive technology reads; the split is
  hidden from it, so the heading's accessible name is the phrase.
- The heading fragment prints its title and subtitle through it, and so does an import's template from now on
  (`PackageBuilder::print()`); `resources/editor/src/brand/split.ts` writes the same markup for the Motion tab's mock
  (`tests/fixtures/brand/headline-split.json`).

## 7. The runtime

### 7.1 The indicator
`RenderEngine::renderGlobal()` appends, after the first global of the request that is a header (it holds `data-fl-nav`,
as the library's nav and an imported header do), when `scrollIndicator` is `hairline`, `bar`, `rail` or `percent`:
```html
<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-fill"></span></div>
```
(`percent`: `<span class="fl-sys-progress-text" data-fl-scroll-percent>00%</span>` in place of the fill).

### 7.2 `progress.js` (HOOKS.md §25)
For each `[data-fl-scroll-progress]`: on scroll and resize (passive, one write per frame) it sets
`--fl-scroll-progress` (0–1, the page's scroll over its scrollable height) on the element, and the percent text
(`00%`–`100%`, two digits). It is a measurement (`NoRuntimeLooksTest` MECHANISMS). A primary press on an indicator
scrolls the page at once (`pace.js`'s `jump()`) to the share of its height under the pointer, the inverse of the
measure, and a drag follows while the pointer is captured, `data-fl-dragging` on it meanwhile: the single-pointer
alternative WCAG 2.2 asks of a drag. Only the rail standing in for the scrollbar takes the pointer (§5); every other
indicator lets it through.

### 7.3 `pace.js` (HOOKS.md §26)
It reads `--fl-sys-pace` on `<html>`: the Brand writes it, inside the motion query, only for `smooth` (the value
`paceSmooth`) and `inertia` (`paceInertia`), so a site whose layout changes nothing gets it, and a visitor who asks for
reduced motion never has it. It re-reads it when that preference changes.
- Each frame `current += (target − current) × pace`, stopping under 0.6px.
- Only a wheel with a fine pointer (`(pointer: fine)`), never touch, keys or a pinch (`ctrlKey`), and never when the
  wheel's target or an ancestor can still scroll that way, a dialog is open or the page is scroll-locked.
- Off under `prefers-reduced-motion: reduce`, watched live.
- Any scroll it did not make (find-in-page, the keyboard, a script) ends the glide and re-reads the position.
- A link to a Section (HOOKS.md §5, the phone menu's and a table of contents' too) glides to where `block: 'start'`
  stops it (`glideTo()`) while a pace is in force; with `--fl-sys-link-glide: 0`, or under reduced motion, it lands at
  once; with no pace, it takes the browser's smooth scroll. A Brand with every choice on Auto writes no variable, and
  its links glide as the browser does.

### 7.4 The menu's current page and Section
`toc.js`'s current-Section observer moves to `resources/runtime/current-section.js`, which both use. `fl.attrs()` marks
a `.fl-role-nav-link` `data-fl-current` while `navHover` draws a current link (underline, centerline, dot, invert). For
such a link whose link is `#<id>` or `<this page>#<id>`, it sets `aria-current="true"` on the link to the Section
in view and removes it from the others. A `.fl-role-nav-link` whose link is this page itself (same origin and path, no
fragment) takes `aria-current="page"` once, at start; one that already carries `aria-current` keeps it.

## 8. The Motion tab

`MotionTab.vue` leaves `SINGLE_TABS` and takes two columns, as the prototype's step.

**Left, `MotionSystem.vue`:** an eyebrow «Motion», the title «Motion and interactions», the lead «Choosing each
behaviour brings the camera to that exact piece and plays a live demo.»; then nine groups, each a label, a readout
(«Auto: <resolved>» or the option's label) and a `role="radiogroup"` of `role="radio"` chips, «Auto» first, every chip a
tab stop, `aria-checked` in step; a hovered chip takes the surface background unless it is the checked one, which keeps its ink. Hovering or focusing a group highlights it (surface background, 2px ink bar on its
left) and aims the camera; clicking a chip sets it, aims and plays the zone's demo (the rhythm replays the headline once
and aims at the overview).

**Each group's values** sit under its chips (`MotionFields.vue`): those the chosen option draws with, the variables its
rules name (`optionValues()` in `motionSystem.ts`, so a new rule brings its field with it), and its switches
(`railScrollbar` with the rail; `linkGlide` with every pace, Auto included). The rhythm, ease and the hover and entrance
times, which every option shares (`SHARED_VALUES`), show under the Rhythm alone, with the Brand's **Timing tokens**
folded below them (which the rhythm follows on Auto). A value another chosen group's block shows too says «Also used by
<group>»; a value the validator refused stays shown in its group's block whatever option is chosen. Each block offers its
values back («Use the defaults», the Rhythm's «Use the rhythm's»). A change plays the group's demo once its burst of
changes is over, 350ms after the last (`REPLAY_MS`), so typing a number does not restart it on every key. A curve field
(`ease`, `curtainEase`, the tokens `easeOut` and `easeInOut`) has four named curves over it (`CURVE_PRESETS`), a
radio group checked while the value is one of them, spaces aside: Ease out `cubic-bezier(0.22, 1, 0.36, 1)`, Ease in-out
`cubic-bezier(0.65, 0, 0.35, 1)`, Expressive `cubic-bezier(0.16, 1, 0.3, 1)`, Overshoot `cubic-bezier(0.34, 1.56, 0.64,
1)`. Last, folded, **Preset motions**: the library's motions, the Brand's own and Paste CSS.

**Right, `MotionStage.vue`:** the prototype's stage: a dotted studio background, a bar with «Focus» and the zone's name,
«Overview» (`aria-pressed`; «Back to focus») and «Replay»; a miniature browser (chrome with the site's host, viewport
`min(560px, 100vh − 196px)`, at least 360px) in an iframe holding the mock: a sticky nav (the site's name and its
header's first four link labels, the first current), the headline (the Home's first, or the site's name), a picture,
the hero's actions (a button with its arrow, `fl-role-button`, and a link, `fl-role-link`, each with its text-swap
layers while its hover rolls), the ratio bar, three figures, a showcase picture, three rows, three cards, a quote and a footer. The iframe gets the
draft's `motionSystemCss()` and the Brand's fonts and colours (`liveFrame.ts`), and its nodes carry the role classes and
hooks the site's would. Overlays: the indicator, the viewfinder (four 9px corners, 1.5px, 0.55 opacity). A bottom strip
lists the resolved choices and the colour picks a chosen option draws with (`motionColourUses()`), wrapping.

- **The camera** (`zone`: overview, nav, button, title, progress, scroll, rows, frame, viewport): parts not in focus go to
  opacity 0.22 over 320ms; the viewfinder moves to the part (6px around it) over 420ms; the viewport scrolls to it. No
  zoom (the prototype's camera never zoomed).
- **Demos** (timings the prototype's): headline — the split replayed (remove, reflow, replay after 30ms); nav — the
  second link hovered, then the third, then the hero's link, `step = clamp(navMs + 260, 380, 720)`, cleared at
  `3·step + 120`; button — the hero's button for a step; rows — rows 1,
  2, 3 at `step = clamp(navMs + 280, 420, 780)`; progress — the indicator's `--fl-scroll-progress` sweeps 1250ms (0.02 → 1 at 75% → 0.68, the rail from 0.04), a
  number the mock registers (`@property`) so the fill's scale and the rail's scale-corrected corners follow it, and then
  follows the scroll again (the prototype's bar stopped); scroll — glide to 56% of the mock and back at 1450 / 1050 /
  680ms by pace; reveal — the picture and the three figures held and released after 60ms, the figures with their index 0–2; scrub — the showcase scrolled from 92% to 24% of the
  viewport; transition — a same-document view transition in the iframe to a «<site> · New view» view and back, with the
  rules of §5. The mock runs no runtime, so the camera sets a rolling node's travel (`--fl-fx-travel`, its height) as
  fx.js does on the site: when a pointer or a focus enters it, and before a demo hovers it by `DEMO_HOVER`.
- **Texts:** `GET api/brand/motion-sample` → `{name, host, links[4], headline}`: the site's name and host, the header's
  first four link labels and the Home's first headline (plain text), each with a fallback («Home», «Work», «Approach»,
  «Contact»).
- **Store:** `setMotionChoice(key, option)`, `setMotionValue(key, value)`, `resetMotionValues(keys)`, each through
  `edit()`; components never write the draft.
- **Labels:** §11.

## 9. Where the prototype disagreed with itself

| Item | Preview | Export | Kept |
|---|---|---|---|
| Letter offset | fixed 0.45em | the rhythm's | the rhythm's (the table is the source) |
| Word delay | letter delay × 2.4 | × 2.2 | × 2.4 |
| Underline, dot offset | 2px, 5px | 4px, 8px | 2px, 5px |
| Invert | 3px 6px, 160ms linear | 4px 8px, min(nav, 160) | 3px 6px, 160ms (both values) |
| Roll | a 1.3em track, nav time | 1.25em, at least 260ms | the link's own height, nav time (the text-swap layers) |
| List and reveal times | the full time | capped 380/280/260, 820/750 | the full time |
| Scrub | 0.64 → 1, 0.68 → 1, 96% → 24% of the view | 0.68, 0.72, entry 0% – cover 48% | the preview's |
| Hairline | opacity 0.5 | 0.35 | 0.5 |
| Rail | 3 × 82px | computed from progress | 3 × 82px |
| Percent | 10px type, 12px inset | 12px, 20px | 12px type (10px is below a legible size on a site), 12px inset |
| Page change | a veil over an unchanged page | the new page enters | the new page enters (a real transition), the preview demoing it |

## 10. Checks

- Pest: `tests/Brand/MotionSystemTest.php` (values per rhythm and Auto, validation, storage only when set, the CSS of every
  key × option against the fixture, `pageTransition` kept in step), `tests/Render/MotionRolesTest.php` (role classes,
  hooks, the split markup and its accessible copy, the first block keeping headline and dropping media and block, the
  indicator after the header, a menu link's `data-fl-current`, the link and button roles a style gives and what overrides
  them), `tests/Brand/BrandMotionReportTest.php` (the new keys).
- Vitest: the parity of `motionSystemCss()` and `split.ts` with the fixtures; the store actions; the Motion tab (chips,
  readouts, focus, the values under each choice, every value reachable from some block, the replay after a burst, the
  curve chips; the mock's button and link).
- Runtime: `tests/runtime/progress.test.js`, `pace.test.js`, `current-section.test.js`; `progress.js` in
  `NoRuntimeLooksTest`'s MECHANISMS.
- Browser: `S-motion-system` — every option of a fixture Brand renders and plays in Chromium and WebKit; reduced motion
  leaves every element still and in place; with inertia an anchor lands, the keyboard scrolls and a found word is
  reached.
- With every choice on Auto, `_fl-brand.css` and every page are what they were (goldens unchanged but the role classes).

## 11. Labels

| Prototype | Motion tab |
|---|---|
| Ritmo y curva base | Rhythm and base curve |
| Pausado y suave (esta web) · Silencioso y mínimo · Vivo y rítmico · Mecánico y seco | Unhurried and soft · Quiet and minimal · Lively and rhythmic · Mechanical and dry |
| Hover en navegación | Navigation and link hover |
| Subrayado · Línea centrada · Tenuidad · Punto activo · Bloque seco · Contador (roll) | Underline · Centred line · Dimming · Active dot · Solid block · Counter (roll) |
| (the library's own) | Button hover: Lift · Fill · Invert · Counter (roll) · Arrow nudge |
| Entrada de titular | Headline entrance |
| Letra a letra · Por palabras · Bloque limpio · Máscara / cortina · Fundido seco | Letter by letter · Word by word · Clean block · Mask / curtain · Plain fade |
| Indicador de scroll | Scroll indicator |
| Ninguno · Línea 1px · Barra · Raíl lateral · Porcentaje | None · 1px line · Bar · Side rail · Percentage |
| Velocidad del scroll | Scroll speed |
| Nativo · Suave leve · Con inercia | Native · Gentle smoothing · With inertia |
| Interacción en listas | List interaction |
| Atenuar resto · Tinte suave · Desplazamiento · Estático | Dim the rest · Soft tint · Shift · Static |
| Aparición al hacer scroll | Reveal on scroll |
| Zoom sutil · Subida suave · Solo opacidad · Escala al scroll · Sin animación | Subtle zoom · Soft rise · Opacity only · Scale on scroll · No animation |
| Transición entre vistas | Transition between views |
| Crossfade · Deslizamiento · Cortina · Instantáneo | Crossfade · Slide · Curtain · Instant |
| Auto: … | Auto: … (behaviours: «As today»; rhythm: «Your timing») |
| Enfoque · Vista general · Volver al foco · Reproducir | Focus · Overview · Back to focus · Replay |
