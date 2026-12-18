# The carousels on Embla Carousel (record, 2026-11-12)

## Why

The library's Carousel and Hero carousel ran on Flickity 3. Its licence, in the file itself, is «GPLv3 for open source use or Flickity Commercial License for commercial use»: every commercial site using the plugin's carousels would have had to buy a licence from Metafizzy, and a proprietary plugin cannot ship Flickity inside it. Before publishing, the owner chose to replace it with a permissive library (2026-11-12).

## The choice

The requirements: a permissive licence, read in the repository; plain server-rendered markup with no framework; loop, autoplay every 3 s, arrows, dots, centred slides of different widths, and a mode that fills the parent's height; and the WAI-ARIA carousel pattern (WCAG 2.2.2's pause, 2.5.8's targets).

| Library | Licence | Size (min+gzip) | Why not / why |
|---|---|---|---|
| **Embla Carousel 8.6** + Autoplay | MIT (both `package.json`s) | about 9 kB | **Chosen.** Maintained; the markup and the controls are ours; centre, loop, variable widths and a fill height from CSS. Its accessibility plugin exists only in v9 release candidates, so the runtime does that part. |
| Splide 4 | MIT | 15.8 kB | The most complete accessibility, but no release since November 2022 and no commit since July 2024. |
| Swiper 14 | MIT (paid extras apart) | about 20 kB + modules | Twice the size; no pause control, no pause on focus, no reduced motion. |
| A carousel of our own on scroll-snap | — | — | A true loop needs cloned slides and a scroll jump that iOS undoes during a touch scroll (WebKit bug 310358). |
| Glide, Keen, Blaze, Flicking, tiny-slider, Siema | MIT | — | No variable widths (Glide), no autoplay or accessibility (Keen, Blaze, Flicking), or unmaintained (tiny-slider, Siema). |

Embla 9 and its accessibility plugin wait for a stable release: a commercial product ships no release candidate.

## What changed

- **The library comes from the site, as before.** `src/js/app.js` passes `init(document, { EmblaCarousel, Autoplay })` from `embla-carousel` and `embla-carousel-autoplay`; the runtime imports no package, since its published copy in the CP preview is unbundled modules.
  - The runtime keeps the library for the document, so a later `init` without it uses it: the preview frame's own `init(document)`, and the editor's after each server render.
  - The starter (`resources/starter/`) and `install/frontend`'s checks (`FrontendStarter::REQUIRED`) install and ask for those two packages and those lines.
- **The structure is the templates'.** `carousel` and `hero-carousel` render the root (`role="region"`, `aria-roledescription`, a label), its controls, the viewport and the track, and each slide as a group named «n of N».
  - The controls are a fragment of their own, `_fragments/carousel-controls.twig`: the rotation control (with autoPlay), first in the tab sequence; the arrows; and one dot per slide. They render `hidden`, and the runtime shows them.
  - They draw as Flickity's did: white round arrows of 44 px, dots of 10 px at 25 % and 100 %. Each dot now has a 24 px target, and the controls have a stacking layer of their own (`z-10`; the hero's `z-20`), since they come before the track the library moves.
  - Every class was a template literal. There is no stylesheet of Flickity's or of ours. Since schema 2.12.0 the look is the preset's (below).
- **The behaviour is the runtime's** (`resources/runtime/carousel.js`, HOOKS.md §3).
  - **Options:** `loop` for wrapAround, `align: 'center'` and `containScroll: false`, so the first and last slides centre as before.
  - **Rotation (WCAG 2.2.2), as the WAI-ARIA pattern asks:**
    - it pauses while the pointer is over the carousel;
    - it stops for good when focus enters (but on the rotation control), or on a drag, an arrow or a dot;
    - the rotation control's label names what pressing it does;
    - it does not start under reduced motion, where the arrows and the dots also jump instead of gliding;
    - the slides' `aria-live` is `off` while they rotate.
  - **After a resize:** the library re-initialises its Autoplay stopped, so the runtime applies its state again.
  - **`destroyCarousels(root)`** stops the carousels under root; the editor's bridge calls it before a server render replaces the markup.
- **The CP preview loads no Flickity.** `PreviewController` and `frame.twig` lost its CDN script and stylesheet: the frame's carousels run on the library the site's build passed the runtime.
- **The frame's bundle budget:** the frame entry, which bundles the runtime, measured 11.58 KB gzipped (10.96 before); its limit follows the rule over the new measure, +10 %: 11 → 13 (`tests/perf/budgets.json`, `carousel`).

## Results

- **Before and after, on the guide's preview pages** (`/docs/preview/carousel/*` and `/docs/preview/hero-carousel/*`, which render each shipped preset with the site's build), at 390 and 1280 px:
  - every carousel root and every arrow has the same box;
  - each dot has the same centre, its target 24 px instead of 10;
  - Hero slide and Cinematic are identical (2 levels at most per channel);
  - Standard and Film strip differ by slide edges up to 1 px, since Flickity placed slides in percentages and Embla in pixels.
  - Minimal and Full screen gain their rotation control. Full screen also shows its dots, which Flickity drew 25 px below a hero that fills the screen, out of sight.
- **Behaviour, on the same pages, in Chromium, Firefox and WebKit:** 33 of 33 checks each.
  - **Movement:** arrows, dots, a loop past the first slide, a drag, a move every 3 s.
  - **Rotation:** hover pauses it and leaving resumes it; the rotation control stops and starts it and says so; it starts nothing under reduced motion.
  - **Keyboard:** the first Tab stop is the rotation control, which focusing does not stop. WebKit, like Safari, focuses buttons with Option+Tab.
  - **Accessibility:** axe finds no WCAG 2.2 AA violation on any of the six pages.
  - **Network:** no request to a CDN.
  - **Found and fixed here:** a resize stopped the rotation silently, since Embla re-initialises its Autoplay stopped. WebKit showed it on load.
- **The CP editor**, nothing saved:
  - the Standard and Minimal frames run their carousel;
  - Dots turned off re-renders through the server, and the bridge stops the old carousel and starts the new one, with no duplicate controls; the new one moves on Next;
  - Undo brings the dots back, and Minimal rotates in the frame;
  - no carousel script comes from a CDN, and the page has no error.
  - V-parity's «runtime carousels … work in the frame» could not run here: the presets' sample images come from picsum.photos, unreachable from this host, so the editor page never fires `load`. The check above serves those images locally.
- **fields-library-web's home**, which has no carousel and loads the new build: pixel-identical at 390 and 1280 px.
- **Tests:**
  - Vitest 10,996: the runtime's carousel tests, rewritten on an Embla stand-in, fail without the focus and re-init fixes and pass with them; the bridge's server render stops and starts a carousel.
  - Pest 2,771, with the twelve carousel and hero-carousel render goldens rewritten (nothing else moved) and the templates' tests holding the structure, the names and the controls per toggle.
  - phpstan, typecheck and `css/verify` are clean.

## The controls as elements a preset styles (2026-11-12, plugin schema 2.12.0)

### Why

The owner asked for the controls' look to be a preset's, as every other element's is: a design system's carousel has its own arrows and dots. The toggles «Page dots» and «Prev/Next buttons» also showed or hid elements, which P8 left to each element's visibility.

### What changed

- **The `carouselControls` fragment** (`manifest\fragments\CarouselControlsFragment`), which both manifests use as `controls`, declares four elements:

  | Element | Node | Profile | What a preset gives it |
  |---|---|---|---|
  | Rotation control | `controls.rotation` | `button`, its groups narrowed | colours, size, shape, border, shadow, opacity, scale, transition, hover |
  | Arrows (both) | `controls.arrow` (two nodes since 2.19.0: `controls.prev` and `controls.next`, each at its side, docs/specs/P15-EVERY-VALUE.md) | the same | the same |
  | Dots (their row) | `controls.dots` | `tag:div`, the gaps only | the gap between the dots |
  | Dot | `controls.dot` | `carousel:dot` (new) | colour, opacity, size, shape, border, shadow, scale, transition, and the current slide's look |

  Each starts as the carousels looked, the values a new preset takes: white at 75 % on hover white, the Brand's `neutral-900` icon, 44 px, round; dots of 10 px in `neutral-900` at 25 %, 100 % on the current slide.
  The row of dots spans the carousel's width on the controls' layer: in the hero's layout it lay over the rotation control's centre and the slide beneath it, and took their clicks. Since 1.12.0 it lets a click through (Pointer events none) and each dot's target takes one (auto); a dot stays a button the keyboard reaches. `S-carousel-controls.spec.ts` clicks each control every shipped preset of both carousels shows, at 390 and 1280 px.
- **The registry:**
  - the state **`currentSlide`** («Current slide», `group-aria-[current=true]/dot:`; `in-aria-[current=true]:` since 2.19.0, so the dot's button needs no group class), on the dot only (`Registry::CONTROL_STATES`, as a form's error look is on a form control only);
  - on the groups the dot paints with (bgColor, opacity, borderColor, boxShadow, scale);
  - the value `white/75` of bgColor, a white the picture shows through.

  The editor's panel shows a «Current slide» tab on the dot. Its values apply «while its slide is the one in view», and the preview needs nothing forced, since the runtime marks the first dot current.
- **The template keeps what is structure or accessibility:** where each control sits, its layer, its focus ring, its pressed and disabled looks, and each dot's 24 px target. The dot's focus ring moved from the mark to its target, since a preset may fade the mark (2 px around the 24 px target).
  - Since 1.12.0 every control over the picture (the rotation control, the arrows, each dot's target) draws the media ring, `Registry::MEDIA_RING`: a black outline with a white band against it, of which one tone holds 4.59:1 or more on any pixel of a photo (WCAG technique C40), where the Brand's accent alone can match the picture. A high-contrast mode drops the band and keeps the outline.
- **The row of dots stays inside the carousel's block** (2026-12-18). Below the slides, the row hangs from the stage, its containing block (`top-full`, 8 px down), and a Section that follows the block paints and takes clicks above anything past the block's box: each Section closes its own stacking context (`isolate`), and the row's layer counts only inside it. So the nodes between the stage and the carousel's root make room for the row, its target and its ring (8 + 24 + 4 = 36 px):
  - Standard, and a new carousel preset, by the Carousel's (`wrapper`) Bottom padding 9. The stage, not the Carousel, places the controls, so the room moves neither the row nor the arrows' centre;
  - Film strip by its root's section spacing, `py-[var(--fl-section-py)]`, which holds while a Brand's section spacing is at least 36 px;
  - Minimal, Hero slide and the Hero carousel's Cinematic draw no row, and the Hero carousel's Full screen and a new Hero carousel lay theirs inside the slides (`bottom-6`).

  The room holds one row: at 390 px with 24 px of side padding a row holds 13 dots, and a 14th wraps the row 26 px lower, which a preset for more slides gives more Bottom padding. `CarouselDotsRoomTest` reads every shipped carousel and a new one from its classes: the containing block from the nodes that position or transform, and the room from the bottom padding above it.
- **The toggles «Page dots» and «Prev/Next buttons» are gone:** the arrows and the dots render where their elements are visible, so a preset may show its arrows on a desktop only. «Wrap around» and «Auto play» stay toggles, behaviours. The hook lost `dots` and `arrows`, which the runtime never read.
- **Rotation follows its control (WCAG 2.2.2):** the carousel rotates only while its rotation control renders, so a preset that hides it at a width stops the rotation there (`checkVisibility()`, again on each re-initialisation, which a resize is). `isRendered()` moved to `dom.js`, shared with the tabs runtime.
- **Stored presets** (migration `m261112_001500_fl_carousel_controls`, schema 2.12.0, `presets\CarouselControlsUpgrade`, last in `SettingsUpgrades`):
  - each control takes the values of its old look (frozen in the upgrade);
  - a toggle that was off becomes its element hidden on every breakpoint, which renders the same HTML;
  - the two toggles are dropped.

  Import and validate apply it too (warning `carousel_controls_upgraded`). Its `safeDown()` refuses; the rollback is the snapshot `pre-carousel-controls`.

### Results

- **fields-library-web's six stored carousel presets** were upgraded by the migration «still unmodified», and `presets/install` then found them equal to the shipped ones (`unchanged: 74`). `project-config/diff` is clean, and `css/verify` finds every class.
- **The guide's preview pages,** before and after, at 390 and 1280 px:
  - every carousel root and every control has the same box;
  - the only change is the grey, `#333` → the Brand's `neutral-900` (`#2d343f` in the default Brand, the same luminance), at most 12 levels of 255 in a channel, with no pixel past 32.
  - The 33 behaviour checks pass in Chromium, Firefox and WebKit, axe included.
- **The CP editor**, nothing saved (10 of 10):
  - the tree lists the four elements;
  - a background colour on Arrows paints both arrows at once and stays after the server render;
  - Arrows hidden on phones are gone at `base` and shown at `lg` (`max-sm:hidden!`);
  - the Dot's «Current slide» colour paints the current dot only;
  - Minimal's rotation control hidden on phones stops the rotation at `base`, and it still rotates at `lg`.
- **The read-only CP specs on fields-library-web, Chromium:** 116 of 140 pass. Each of the other 24 was read, and none touches the carousels; they need what fields-library-web no longer holds:
  - 19 need the Figma imports removed on 2026-11-06 (`F-imports`, `C-preview-tabs`, `C-preview`'s imported menu, `A-widgets`' Area strokes and colours, `H-a11y-cp`'s Imports pages);
  - 2 need content that uses the presets (`D-presets`);
  - 1 meets the site's own Figma colours, `c-primary-300` beside `primary-300` (`V-parity` E46);
  - 1 needs picsum.photos (`V-parity` E77);
  - 1 is the Brand page's contrast card on a loaded host.

  The suite's reference run is the E2E fixture site's, which this work leaves untouched.
- **Tests:**
  - Pest: the upgrade (it fails when a toggle stops turning into a hidden element), the dot's state refused elsewhere, the controls' classes over the template's, the twelve goldens.
  - Vitest: the runtime's rotation is gated on its control, and fails without the rule.
  - The registry, the editor fixtures and the API pins are regenerated.

## Open

- **Embla 9's accessibility plugin,** once stable, may take over what the runtime does by hand.
- **The fixture site's specs** (`S-site`, `H-a11y-site`, `V-parity`) follow the new hooks but were not run, since `fields-library-e2e` is not touched here.
