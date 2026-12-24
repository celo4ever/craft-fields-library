# Motion (plan and record, 2026-11-26)

## Why

The owner asked (2026-11-26) for motions like those of a study artifact: entrances (fade, rise, pop, a typing reveal),
loops (pulse, float, wiggle, shake), staggered by an item's place, with a pause control and reduced motion respected;
or ones Claude Design generates. The plugin had a few fixed animations (the marquee strips, spin, pulse) and the
Appearing look (`@starting-style`), but no motion a designer chooses for any element.

The owner's standing word (2026-11-26) was to take the recommended option at every choice and not stop until done, so
this plan was not waited on; each choice is recorded here.

## Design

**The Brand holds the motions, as it holds the text styles and marks** (the Brand is the single axis of the styles).
- **`brand\BrandMotions`:** a motion is `{slug, name, keyframes, duration (ms), easing, iterations}`.
  - **The library's motions** (`BrandMotions::LIBRARY`): every Brand keeps them, editable but never removed, so a
    preset that names one always draws:
    - entrances: Fade in, Rise, Drop, Slide in from the left, Slide in from the right, Pop, Zoom out, Blur in, Reveal
      upward, Typing;
    - attention: Wiggle, Shake, Bounce;
    - loops: Pulse, Float, Spin, Blink.
  - **A site's own motions** are added on the Brand page, by hand or pasted from CSS (Claude Design's `@keyframes`),
    and travel in Brand files.
- **Keyframes are parsed and written back, never copied** (`BrandMotions::parse()`):
  - keyframe selectors `from`, `to` or a percentage;
  - declarations of an allowed property (opacity, transform, translate, scale, rotate, filter, clip-path,
    background-position, letter-spacing, color, background-color, box-shadow);
  - values of plain CSS tokens, the Brand's colour variables included, and no `url()`, `@`, quotes or braces.

  A pasted motion cannot break out of its block or fetch anything.
- **`_fl-brand.css`** gets, for each motion:
  - its `@keyframes fl-motion-<slug>`;
  - a utility `fl-motion-<slug>` that plays it under `prefers-reduced-motion: no-preference` only, its duration,
    easing, delay and iterations read from variables a preset sets, with the motion's own as defaults.

**A preset gives any element a motion** (registry groups, section «Motion», on every node):

| Group | Values |
|---|---|
| **Motion** | none, or a Brand motion; takes the Hover, item hover and component hover states |
| **Plays** | when it loads (unset), or **When in view** |
| **Duration** | 150 to 3000 ms |
| **Delay** | 0 to 1500 ms |
| **Easing** | Linear, Ease out, Ease in and out, Spring, Overshoot |
| **Repeats** | 1, 2, 3 times, or Forever |
| **Stagger** | 50 to 300 ms per item, from the item's place among its siblings |

**The runtime** (`motion.js`, `HOOKS.md` §19):
- an element whose preset plays it **When in view** carries `data-fl-motion` (from `fl.attrs`, as a sticky element
  carries `data-fl-sticky`);
- the runtime marks the page `data-fl-motion-ready` and each such element `data-fl-in-view` once it scrolls into view;
- `resources/css/motion.css` holds such an element paused at its first keyframe until then, and gives a staggered
  item its place in the list, which the runtime replaces, for one played When in view, by its place among the items of
  its list entering in the same observer report (`--fl-motion-index`, B5b); one the stylesheet started before the runtime ran (a deferred module on a slow network) is taken back
  to its start when the runtime first finds it out of view (R12);
- without the runtime, every motion plays on load.

**WCAG.**
- Reduced motion turns every motion off.
- The library's loops repeat a finite number of times within five seconds.
- **Forever** carries the editor's note that WCAG 2.2.2 asks for a way to pause motion that runs over five seconds
  beside other content, so it belongs on a Hover look or in a block with a pause control.

**The editor:**
- the Motion section;
- a **Play** button that plays the selected element's motion again in the preview;
- the Brand page's **Motion** tab:
  - each motion with a live specimen;
  - its name, timing and keyframes;
  - add, and paste CSS.

## Slices

1. `BrandMotions` (library, parse, config, CSS), the Brand model, validator, file and CSS.
2. The registry groups, the section, the token set, the display metadata, both compilers.
3. `fl.attrs`' `data-fl-motion`, `motion.js`, `motion.css`, `HOOKS.md` §19.
4. The editor's Motion section and Play.
5. The Brand page's Motion tab and paste.
6. Records: the guide, the changelog, the roadmap; the browser spec S-motion.

## Record (2026-11-26)

Built as designed, with three additions the work found:

- **The page's first content block plays no motion that starts without the pointer** (the roadmap's `motion-groups` rule of 2026-10-29: never the first section or the LCP element, enforced by the renderer). On the site, `RenderEngine::nodeClasses()` drops a node's Motion at the breakpoints, and its Plays, while a block of `renderBlocks()` takes the page's first image place (`blocksDepth > 0`, `imagePlace === IMAGES_FIRST`, as the LCP image priority does); its state values (hover, the item's, the component's, stuck…) stay. A component rendered alone, the safelist (`css/export`, which compiles every preset outside a page: S-motion found its entrances missing before `blocksDepth` was part of the rule) and the preview keep every motion.
- **The timing variables do not inherit.** `--fl-motion-duration`, `-delay`, `-ease`, `-iterations`, `-step` and `-index` are registered `@property … { syntax: '*'; inherits: false }` (`resources/css/motion.css`), so a card's stagger or duration never reaches a motion inside it, and with no initial value an unset one leaves each motion's own default (S-motion's hover test).
- **A hover motion on an element with an entrance replays the entrance when the pointer leaves** (CSS restarts an animation whose name changes). The guide gives the hover motion to an element inside, through The item.

**The Brand page's Motion tab** (`MotionTab.vue`, `MotionRow.vue`, a chunk of its own): the library's motions, then the Brand's own; each row's specimen plays with the Web Animations API from the parsed keyframes, so nothing typed reaches the page's style sheet; keyframes the TS twin of the parser refuses (`brand/motions.ts`, held to PHP's by `twins.test.ts`) stay in the box with the reason; **Paste CSS** reads `@keyframes` rules and the `animation` naming each (`motionsFromCss()`). `rootCss()` writes the motions in TS as PHP does.

**The panel:** the Motion group is a select (seventeen motions and the Brand's own); **Play the motion** sends the frame `replay`, which cancels and plays every animation of the node's elements (`frame/motion.ts`).

**Budgets.** The preview frame grew 14.9 → 15.2 KB gzipped (the runtime's motion module and the replay), over its 15; raised by the owner's rule (+10 %, rounded up) to 17, for the owner to confirm. The Brand page 82.8 → 84.1 KB (limit 88), the editor 135.7 → 135.9 (limit 149).

**Evidence.** Pest (`BrandMotionsTest`, `MotionTest`, the Brand fixtures and CSS, the registry pins), Vitest (`motion.test.js`, the Brand page's Motion tab and the twins, the panel's Play, the protocol), phpstan, the typecheck, and the browser spec `S-motion` on `/fixture-motions` (on load, held below the fold then staggered 0 / 0.1 / 0.2 s, an item title's hover motion without the item's delay, none under reduced motion).

**Not built:** Figma Motion (`motion-figma`, after its beta); scroll-linked motions (CSS `view()` timelines); a motion per breakpoint in the Brand (a preset sets one per breakpoint instead).

## Scrolling strips (2026-11-27)

The owner asked whether the Brands strip's movement was hardcoded and whether the preset editor could show its configuration. It was half and half:
- **What the preset chose:** Effects › Animation picked one of seven marquees by internal name (`logos`, `logos-right`, `testimonials`, `testimonials-reverse`, `scroll-up-1` to `-3`).
- **What the stylesheet fixed:** `resources/css/animations.css` fixed their speed (25, 30, 24, 32 and 28 s), direction (a second set of keyframes), easing and repeats.

Plugin schema 2.25.0 makes the speed and the way preset values:
- **Two loops:** `marquee-x` (Scroll sideways) and `marquee-y` (Scroll up), `animate-marquee-x|y`, linear and endless. That is what a marquee is, since an easing or a last loop jumps at the seam.
- **Speed and way:** the existing P15 groups **Loop duration** (`animationDuration`: pills from 10 to 60 s, and exact seconds, the new custom kind `s`) and **Direction** (`animationDirection`). They show only while the element plays a loop (`visibleWhen`). Tailwind emits their longhands after the `animate-*` shorthand, so they win.
- **The upgrade:** `presets/MarqueeLoopUpgrade` (in `SettingsUpgrades::apply()`, so every rewrite and import applies it) gives each retired value its loop with the duration and direction it drew with. `m261127_002900_fl_marquee_loops` rewrites the stored presets, so every strip moves as before. The shipped Brands and Testimonials presets carry the values.
- **The stylesheet** keeps the two keyframes and the marquee's play-state rules only.

A marquee did not become a Brand motion: the page's first block drops a motion that starts on its own (the LCP rule), and a marquee needs its doubled list and the runtime's pause control (HOOKS.md §14).


## Timing (B5a, 2026-12-14)

The motion standard's §3 tokens become the Brand's, so a site changes how fast it moves in one place.

- **The tokens:** `brand\BrandTiming`, a model's `timing` {fast, base, slow, stagger, staggerSpan in ms; easeOut, easeInOut a CSS easing}, written on `:root` as `--fl-duration-fast|base|slow`, `--fl-ease-out`, `--fl-ease-in-out`, `--fl-stagger` and `--fl-stagger-span` (`BrandCss`, the `timing` section). B5a kept the earlier numbers (200, 200, 600, Tailwind's default curve, 60, 400), so it changed nothing a visitor sees; B5b moves them to the standard's (below). Project Config keeps only the tokens a site changed (`BrandTiming::changed()`). The editor's Motion tab opens with the Timing card (`TimingCard.vue`).
- **Values that name them:** `transitionDuration` fast, base and slow (`motion-safe:duration-[var(--fl-duration-*)]`), `transitionEase` and `motionEase` brand-out and brand-in-out, and a Brand motion's duration (`fast|base|slow`) and easing (`brand-out|brand-in-out`: `ease-out` is already a CSS keyword a motion takes). Stagger gains 60 and 80 ms, the standard's range.
- **Transition `auto`, «Only what changes»:** its class holds `Registry::ANIMATED`, which the compilers (`Compiler::animated()`, `compile.ts`) replace with the properties the node's state values change: each stateful group declares them (`animates`, P1-CONTRACTS amendment 15), states that apply at once (`Registry::AT_ONCE_STATES`: a place in a list, a loop, an error) count none, and a style ref and the `stateRefs` presets count with the node. `containerDisplay` animates `display` and `overlay` (discrete), so a node a state hides stays shown until its fade has run, as before; `gridRows` animates only as a disclosure opens and closes, the standard's one layout exception. A node whose `auto` resolves to no property takes no timing either (`Compiler::TIMING_GROUPS`, `changesOnly()`, 1.10.1): a duration alone would transition every property, since transition-property's initial value is `all`; a state look added later brings its timing back.
- **A focus ring shows at once, at its full size and in its colour** (1.10.1): `outlineWidth` and `outlineInset` animate nothing, as a border's width does, and `outlineColor` animates only in the states the keyboard focus doesn't set (its `animatesIn`: its states but `Registry::FOCUS_STATES`), so it fades between two looks such as a hover's and never from the text colour a ring set only under the focus starts from. A registry test holds every state whose prefix names `focus` to that list. `boxShadow` takes the same `animatesIn` since 1.12.0: a box shadow under the focus is the media ring's white band (`Registry::MEDIA_RING`), so it shows at once there too, and a hover shadow's keyboard twin still fades through its hover.
- **The timing a state starts:** the first state value the editor sets, and every state the importer translates without a prototype, starts `auto` with the state's role (`Registry::STATE_TIMING`, `defaultTransition()`): a hover, focus or press at fast with brand-out; a change of state at base with brand-in-out; a header's scroll looks at base with brand-out (the standard's Header row); an appearing element at slow with brand-out. A prototype's own duration and curve are kept, with `auto`.
- **The report:** `fields-library/brand/motion` prints `brand\BrandMotionReport` (format `fields-library-brand-motion@1`, kebab token names, keys only added), for a script that checks a site's motion; `tests/golden/brand-motion.json` pins the default Brand's.
- **Measured:** `tests/golden/v2` and the editor's parity fixtures unchanged; S-motion's `/fixture-motions` hover (the fixture preset `feature/fixture-transitions`) runs `background-color` and `color` at `--fl-duration-fast` and nothing under reduced motion; E-write-brand saves a token and finds it in `_fl-brand.css`.

## Page transitions (#369 1A, 2026-12-17)

The owner chose, from the premium catalogue's demo, a crossfade between the site's pages (the motion standard's §10: a crossfade at `page` with ease-out, a progressive enhancement).

- **The token:** `BrandTiming` gains `page`, 300 ms (the standard's §3), `--fl-duration-page`, on the Timing card. B5a had left it out, since nothing played between pages.
- **The switch:** the model's `pageTransition`, off by default (`BrandModel::defaults()`), stored only when on; until 1.16.0 the Motion tab's **Page transitions** card; since then the motion system's **Transition between views** writes it, kept in step with its choice (MOTION-SYSTEM.md §1). The standard turns them on for a project only once the motion gate has measured its phone's first paint with them, so the plugin turns them on for no site.
- **The CSS:** with the switch on, `BrandCss::build()` (the site's `_fl-brand.css`) ends with `BrandCss::PAGE_TRANSITION`: `@view-transition { navigation: auto }` and the root's crossfade at `--fl-duration-page` with `--fl-ease-out`, both inside `@media (prefers-reduced-motion: no-preference)`, so a visitor who asks for reduced motion gets no transition (the standard's §5). `rootCss()` never writes it: the docs previews and Verify are no site pages.
- **The preview frame opts out:** `preview/frame.twig` loads the site's CSS, so it sets `@view-transition { navigation: none }` after it. The editor navigates some frames in place: the Brand's contrast check walks one measuring frame through every preset (`brand/contrast.ts`), and the Brand page's component preview loads the next preset in its own. A crossfade would hold each load by the page's duration. A frame the editor replaces with a new iframe never fades, since its first page follows `about:blank`, which never opts in.
- **The report:** `fields-library/brand/motion` adds `timing.page`, `pageTransitions` ({on, duration, easing}) and `reducedMotion.pageTransitions: none` (format @1, keys added), so a script can tell whether a site turned them on.
- **Browsers** (MDN browser-compat-data 8.1.14, 2026-12-17): cross-document View Transitions in Chrome and Edge 126, Safari 18.2, Firefox 162; any other navigates as before.

**Not built:** the demo's two other variants, a rise and a picture shared between a card and its page (no `view-transition-name`, no per-page or per-preset choice); any script (`startViewTransition`, `pageswap`, `pagereveal`); a transition in the control panel.

## With the scroll (#369 2A, 2026-12-17)

The owner chose, from the premium catalogue's demo, a parallax at 10 % played with the scroll (the motion standard's §9: 5 to 15 % of the element's height, pictures and decoration only). It is the base every scroll-linked effect builds on.

- **Plays «With the scroll»:** `motionTrigger` gains `scroll`, class `fl-scroll-linked`, outside the motions' `fl-motion-<slug>` names, so no Brand motion's name is reserved for it (`BrandNames::RESERVED_MOTIONS` is unchanged, and a Brand that stores its own `on-scroll` keeps it). `resources/css/motion.css` gives it, under `@supports (animation-timeline: view())` and outside any layer (so it wins over the motion utility's `animation` shorthand, as When in view's rule does), `animation-timeline: view()`, `animation-range: cover 0% cover 100%`, linear (the standard's §3 scrub), delay 0, one iteration and fill-mode both. `view()` keeps its inset `auto`, the scroll container's scroll padding: `nav.js` sets the root's `scroll-padding-top` to a sticky header's height, so the travel crosses the part of the screen under the header and is centred there, as S-motion reads in three engines; a header that hides on scrolling down keeps that padding, so the end of the travel is held for the stretch behind it. A browser without scroll-driven animations gets `animation-name: none`, so the element stands still instead of playing on a clock. Reduced motion needs nothing more: the motion's utility plays only under no-preference. No runtime and no hook.
- **The boxes around it clip with Clip:** `view()` follows the element's nearest scroll container, and Overflow Hidden, Auto and Scroll each make one (CSS Overflow 3), even with nothing to scroll; Clip does not. A parallax inside a Hidden box would follow that box, which never scrolls, and stand at a fixed point of its travel. The guide's recipe sets every box around the picture to Clip (Content › Card's Grid, shipped Hidden, included), and the Plays help says so; no shipped preset changes, since Clip makes no formatting context of its own where Hidden did. The editor warns (the owner, 2026-12-17): while the selected node plays a motion With the scroll, its Motion section names the nearest box of the component around it that is a scroll container at a width where it does, from its Overflow, Overflow X or Overflow Y, or from its own classes, with **Select it** (`panels/scrollBox.ts`, `PanelPane`). The page's Section and a site's own templates are outside the component, so only the guide covers them.
- **The clock hides:** Duration, Delay, Easing, Repeats and Stagger show only while Plays is unset or When in view (`$motionClocked`).
- **Measured where the scroll leaves it:** the tools that settle a render before they measure it (`settleIn()`, `resources/figma/fidelity.js`: the Brand page's contrast checks, the review page's «Check automatically», `figma-verify`) wait only for an animation the document's clock runs, so a motion With the scroll, which ends only when the page scrolls past its element, is read where the frame's scroll leaves it (#465).
- **The library's parallax motions:** Parallax 5%, 10% and 15% (`parallax-5|10|15`, class `scroll` in `BrandMotions::CLASSES`, so `fields-library/brand/motion` reports them, at their nominal clock of slow and linear). Each translates its element from −N/2 % to +N/2 % of its height at a scale of 1 + N/100 (`BrandMotions::PARALLAX`), the smallest that keeps the travel hidden inside a frame that clips; the guide asks for that frame, with Overflow **Clip**. A Brand that stored its own motion under one of these slugs keeps its keyframes and name, read as an edit of the library's.
- **Sharp at 2x:** `SlotWidths::scale()` multiplies an image's bound by the scale of a parallax its node, or a node around it, plays With the scroll, as it does a hover zoom, so its `sizes` and its widest width ask for the pixels it draws. It holds only while the Brand keeps the motion's library keyframes (`BrandMotions::parallaxScale()`).
- **The first block stays still** (the owner, 2026-12-17): `RenderEngine::withoutEntrances()` drops a motion With the scroll as it drops every motion that starts without the pointer, so the hero never moves, and its image's `sizes` are not widened.
- **Browsers** (MDN browser-compat-data 8.1.14, 2026-12-17): scroll-driven animations in Chrome and Edge 115, Safari 26, Firefox 159.

**Not built:** the demo's two other variants (a picture revealed or zoomed out with the scroll, range values); a range of the preset's own; any runtime; a clipping frame set by itself; a check that a parallax sits on a picture, not text (the guide, and the standard's count of one standout motion per Section, which a site's motion check reads from the report).

## Color from the Section before (#369 3A, 2026-12-17)

The owner chose, from the premium catalogue's demo, a Section that takes over in the colours of the Section before it and changes to its own as it enters.
- **The approved first design was a blend scrubbed with the scroll.** On the default Brand it left the body text under 4.5:1 for about 45 % of the travel between a light and a dark Section (`HandOff::leastContrast()`): a background passing through mid-tones has no ink that reads on it.
- **The owner then chose a timed change at a line:** the colours change over the Brand's `page` duration when the Section's top crosses the middle of the screen, so the contrast dips for a fraction of a second and never on a still screen.

**The control:** `handOff` («Color from the Section before», class `fl-hand-off`) in the Motion section.
- The Section's root (`+handOff` on the `section` node) is the only node that takes it.
- It is not responsive, since one Section hands off or not.
- `withoutEntrances()` drops it from the page's first block, which has nothing before it.

**The band, read by the renderer:** CSS cannot read another element's colours, so `RenderEngine` carries each page block's band to the next, as `HandOff::band()` reads it.
- A band is the root's Background tone (`ground`, page when unset) and its background colour at the base state, per breakpoint, only where it changes.
- **What hands nothing (null):** a block whose root paints a background image or whose content paints a picture or a video, and a background no colour names (a gradient, which `bgColor` takes as a custom value).
- `renderBlocks()` records the band of each outermost block that is no layer as its `context()` runs. A block no component draws, such as a partial's, records none.
- A block drawn alone hands off from the page (`HandOff::PAGE`).
- **The editor's draft render** (`renderStageBlock()`) reads the band of the block before the stage in the page `PageContext` resolves, with the draft where that block is on the edited preset.

**The attributes,** written by `fl.attrs()` on a root whose `handOff` is on (`HandOff::attributes()`):
- `data-fl-before` is the tone before, or `none` unless both bands are solid colours (a popup's own band is none);
- `--fl-before-bg[-bp]` is the background before;
- `--fl-hand-switch[-bp]` is the switch point.

**The switch point:**
- **Mixing:** `HandOff::switchAt()` mixes the two backgrounds as the transition does, at 101 steps, each premultiplied by its alpha and drawn on white (the page the library's page inks are designed on).
  - Between legacy colours (the Brand's hex colours, `white`, `black`, `transparent`) it mixes in gamma-encoded sRGB.
  - When either band is at an alpha it mixes in Oklab, because that band is a `color-mix()` (Tailwind's class and `--fl-before-bg` alike), and CSS Color 4 interpolates colours that are not all legacy in Oklab. White at 75 % into the dark Section is lighter midway in Oklab, so its body text reads 2.32:1 at worst, where an sRGB mix would say 2.50.
  - Chromium 159 and WebKit 27.2 mix such a band in Oklab. Firefox 159 mixes it in sRGB, its `color-mix()` computing to `color(srgb …)`, so there it reads as the sRGB mix does. With the switch derived on Oklab, white at 75 % into the dark Section reads its title at 2.84:1 at worst in Firefox, under 3:1 for 7 ms, against 3.06 in the other two. At rest every engine shows the same colours.
- **Reading:** at each step it reads every text ink's WCAG contrast over its need: 3:1 for `ink-strong` and `ink`, a title's; 4.5:1 for the others.
- **Choosing:** it takes the point whose worst moment is the best (prefix and suffix minima), the one nearer the middle on a tie, and 0.5 where a colour is none the Brand draws. The band at the switch carries both tones' inks: the Section's own take over there on the way down, and the inks before come back there on the way up.
- `HandOff::leastContrast()` gives each ink's least contrast over the change at a point, which is the contrast report's prediction.

**The runtime** (`hand-off.js`, `HOOKS.md` §22):
- **The observer:** one IntersectionObserver whose root reaches far above the viewport and ends at its middle (rootMargin `100000px 0px -50% 0px`, threshold 0). It marks each Section `data-fl-hand="own"` while its top is above the middle and `before` below.
- **The first report** marks `own` every Section whose top is above the viewport's bottom, so nothing on screen changes as the page loads.
- **The jump:** a jump to an anchor that passes a whole Section still reports it.
- **The line:** the middle of the viewport, the owner's words, with no header counted. An observer's margin cannot follow the sticky header's scroll padding without being rebuilt as it resizes.
- **The «When in view» observer is one-shot,** so it is not reused.

**The CSS** (`motion.css`, `grounds.css`):
- **The before state:** `.fl-hand-off[data-fl-hand="before"]`, unlayered so it wins over the preset's utilities, takes `background-color: var(--fl-hand-bg)` (the band before at the width, through the `@variant` fallback chain) and the nine ink tokens of the tone before (`--fl-before-ink-*`, from `[data-fl-before=<tone>]`).
- **The timing,** under `prefers-reduced-motion: no-preference`: the background changes over `--fl-duration-page`, linear, so time and colour share one fraction, and the inks switch after `--fl-duration-page × --fl-hand-switch` with a 0 s duration. The way back takes `× (1 − switch)`, the same point of the blend.
- **The registration:** the nine ink tokens are registered `<color>` (`@property`, inherits) so a transition can time them. Without the registration (Firefox before 128) they switch as the background starts.
- **Reduced motion:** no transition, so the change at the line is instant.
- **Browsers:** IntersectionObserver everywhere; `@property` in Chrome and Edge 85, Safari 16.4, Firefox 128.

**Not built:**
- the demo's scrubbed blend (the finding above);
- a line or a duration of the preset's own;
- a hand-off from a picture, a video or a gradient;
- a colour an inner element paints;
- the next Section's draft colours in the editor: a draft render redraws the stage and its mirrors, so the Section after the edited one shows the colours before the edit until the page reloads;
- a page of another colour: the switch is derived with transparent and alpha bands drawn on white, since the Brand has no page colour (the site's body paints it).

## The cursor label (#369 4A, 2026-12-17)

The owner chose, from the premium catalogue's demo, «Solo una etiqueta»: a label by the pointer over what a mouse can act on, and nothing anywhere else (the motion standard's §6 and §9: only under `(hover: hover) and (pointer: fine)`, never over a text or a form, the system cursor never hidden, only over cards, galleries and media).

**Where it is true:** a label says what a click or a drag does there.
- A carousel's viewport, where a drag anywhere moves the slides: «Drag», on the Carousel and the Hero carousel.
- A card's link as a whole, where a click anywhere opens the card: «View», on an Entries card (#447, 2026-12-18, `CARD-LINK.md`). Until then no library card was a link as a whole, so «View» would have promised a click that did nothing.
- A video starts only from its play control, a button, and no image opens anything.

**The label's look is one layer's:** the Section's `cursor` variant («Cursor label», a layer as the popup is), placed once in Library · Popups and drawn by `fl.sitePopups()` (`renderLayers()`).
- **Nodes:** `cursor`, the root (fixed at the top left, letting every click through, `aria-hidden`), and `cursorLabel`, the pill. The root offers only its place and stacking, since the stylesheet moves it.
- **The shipped preset** «Cursor label» is the primary button's pair: white on `primary-500`, full corners, the button's type (the Brand's Body, `body-md`, at `text-sm`, semibold, so it draws in the Brand's family whatever the site's body rule), 12 px right of and below the pointer (its margin), fading at `fast` with its Closed look.
- One look for the whole site, outside every card and carousel, so nothing clips it and no transformed ancestor moves it.

**The hook:** `cursorLabel` («Cursor label», classes `fl-cursor-drag` and `fl-cursor-view`, markers) in the Motion section.
- Only the profiles `carousel:viewport` and `card:link` offer it. Each offers both names, since a group has one list of values; its help says where each is true. It is not responsive.
- `fl.attrs()` writes `data-fl-cursor="drag"` or `"view"` (`NodeClasses::cursorLabel()`).

**The words are the plugin's:** a fixed choice, not text in a preset (the owner, 2026-12-17). The layer's template translates each label (`'Drag'|t('fields-library')`, `'View'|t('fields-library')`) into `data-fl-cursor-text-drag` and `data-fl-cursor-text-view`, so a site's own `translations/<language>/fields-library.php` reaches them and the runtime holds no words.

**The runtime** (`resources/runtime/cursor.js`, HOOKS.md §23):
- One set of listeners on the document: `pointermove`, `pointerout` leaving the page, `scroll`, and the two media queries' changes, bound only in a browser with the `translate` property. A pointer that is no mouse closes the label.
- It writes at most once a frame: `--fl-cursor-x/y` on the layer, the label's text, and `data-fl-open` on the layer and its label.
- **It stays away from** a text, a form field or a control inside the hook: `p`, `h1`–`h6`, `li`, `blockquote`, `figcaption`, `label`, `input`, `select`, `textarea`, `button`, `a`, an editable element. The hook itself is never quiet: a card's link as a whole is the `a` whose click the label names.
- A scroll reads again what lies under a still pointer (`elementFromPoint()`), so a carousel scrolled away closes it.
- **The layer opens where the pointer is:** it is placed while closed, its style read, then opened, so the follow transition, which runs only while open, never slides it in from where it last was.

**The follow** (`resources/css/motion.css`): `translate` from the two variables, over the Brand's `fast` duration and `ease-out` while open.

**Reduced motion:** the runtime never opens it, and the follow stops should the preference change while it shows.

**Browsers** (MDN browser-compat-data 8.1.14, 2026-12-17): the `translate` property, the latest of what it needs (Pointer Events, the `hover` and `pointer` media features, a media query's `change` event), in Chrome and Edge 104, Safari 14.1, Firefox 72. An older browser shows no label: the runtime binds nothing there, which also keeps it from Safari before 14, whose media queries have no `addEventListener`.

**Budget:** the preview frame, which bundles the runtime, grew 18.55 → 19.13 KB gzipped, over its 19; raised by the owner's rule (+10 %, rounded up) to 22 KB, which the owner approved on 2026-12-17 (PERFORMANCE.md).

**Not built:**
- a label over a card or a picture (above);
- the demo's dot that grows and ring (4B, 4C);
- a cursor in place of the system one;
- a look per block (the site has one cursor look);
- touch.

## The standard's numbers (B5b, 2026-12-15)

- **The defaults** are the standard's: fast 120 ms, base 220 ms, slow 450 ms, ease out `cubic-bezier(0.22, 1, 0.36, 1)`, ease in-out `cubic-bezier(0.65, 0, 0.35, 1)`, stagger 60 ms, span 400 ms. A site that set a token keeps it.
- **The library's motions** name the tokens: the entrances slow with brand-out, the attention motions slow with brand-in-out, Pop slow with its overshoot curve (an attention motion chosen on purpose); the loops keep their cycles (each `totalMs` within 5 s) on brand-in-out, Spin at linear (the standard's even turn) and Typing its steps. A site that edited a motion keeps its own values. No library motion names a CSS keyword curve.
- **The batch stagger:** the delay is `calc(delay + min(index × step, --fl-stagger-span))`; `motion.js` gives an item played When in view its index among its list's items entering in the same observer report, the one custom property it writes for a motion (`NoRuntimeLooksTest`'s mechanisms); the stylesheet's `:nth-child` place stays for a motion played on load and for a page without the runtime. Stagger gains **Brand** (`fl-motion-stagger-brand`, `--fl-motion-step: var(--fl-stagger)`).
- **A closing transition:** `transitionDuration` and `transitionEase` take the Closed state, so a popup opens at base and closes at fast (`not-data-fl-open:motion-safe:duration-[var(--fl-duration-fast)]`).
- **The 135 shipped transitioning nodes** take `auto` with their role's token and curve, by the standard's state rows (`tests/Presets/Support/surface-contract.php`, `FL_SC_TIMING`): a hover, focus or press fast with brand-out; a card's picture base with brand-out; a disclosure (the FAQ's answer, a chevron, the menu button's bars) base with brand-in-out; a tab's indicator and the billing switch base with brand-in-out; a tab panel's fade base with brand-out; a popup base with brand-out, closing fast; the header's hide, menu panel and the sticky bar's shadow base with brand-out. A form's fields transition nothing of their own; an error shows at once. The manifests' initial transitions follow the same rows.
