# Popups (record, 2026-11-26)

Phase 6 of the Divi sprint (popups, sticky on any element, shape dividers, countdown, timeline and table of contents,
built for v1 after `docs/internal/roadmap/DIVI-STUDY-2026-11.md`), its last.

## Why

Divi has no popup component: it builds popups from fixed sections and its Interactions, with no focus trap, Escape or
reduced motion documented.

The owner decided where they live (2026-11-25):
- **on a page:** a Section variant «Popup», holding any modules;
- **site-wide:** a choice in Fields Library › Settings, like the header and footer.

Ours is the component the study's rule asks for: the behaviour ships with it, a native `<dialog>`.

## One popup: the Section's popup variant

Both a page's popup and a site-wide one are the Section's second variant, `popup`. So a designer styles a popup once,
and one template, one set of presets and one runtime serve both.

The sprint plan named a «Popup» global component for the site-wide case. The plan's review showed it would hold nothing
to style: a root of `display: contents`, a blank preview, and a new manifest key for its Settings slot. So site-wide
popups are Sections stored in a global set, with a Settings switch.

**Nodes:**
- `popup` (`<dialog>`, profile `tag:div`): the full-screen layer, its background the overlay;
  - `panel`: the box, which takes the block's Background;
    - `close`: «Close», first in the panel, so `showModal()` focuses it;
      - `closeIcon`: an `×` filled with its colour;
    - `bgVideo`: the background-video fragment, as in the default variant;
    - `heading`: the heading fragment;
    - `modules`.

**Id and name.** Its id is the Section's Anchor, else `fl-section-<blockId>-popup`. Its name (`aria-label`) is its
title's words (`fl.plain()`), else «Popup».

**The layer's values.** The layer sets everything it needs itself, in its `initial` values and in each preset: position
fixed, insets 0, full width and height, no max width or height, scrolling inside, stack order 50, the overlay colour
and the text ink. A new preset, or a site's own, then works, and the browser's modal styles never show, even in the
engines that drop them while it closes. Its display is flex while open and none while closed.

**Its looks.** Closed and Appearing on the layer and the panel (`editor.states`). Both carry `data-fl-open` while open,
so the panel's Closed look applies only when it is closed. The presets time the layer with Transition: default (which
covers `display` and `overlay`) and Hide after: discrete, and the panel no longer than the layer.

**A layer, declared.** The variant declares `layer: true`, a new manifest variant key (`ComponentDefinition::isLayer()`).
- **The image order.** `RenderEngine::isLayer($block)` repeats `renderBlock()`'s preset and variant choice. A layer
  takes no place in the page's image order, and its images are lazy, so a popup placed first on a page never takes the
  first block's priority.
- **The Table of contents.** The `sections` resolver takes an `isLayer` closure from `Renderer::build()` and leaves
  popups out: they are out of the page's flow.
- **Never a default.** `PresetManager` refuses a layer preset as its component's default (`layer_default`): every
  Section without a preset would turn into a hidden popup.

**The preview.** The template renders the dialog `open`, not modal, which would cover the editor's outlines. Both nodes
are marked `data-fl-open` and pinned (`data-fl-pinned="popup"`), so the runtime leaves it alone. Forcing Closed removes
the mark. The frame's outlines follow a scroll inside the layer (a capture `scroll` listener on the document).

**The Section grid** groups a non-default variant's presets apart, «Popup».

## Options

The options are owned by the `popup` node, in a panel section «Popup». As every option, they are component-wide, so
each stored Section preset holds their defaults.

| Option | Values |
|---|---|
| **Opens** | From a link only (default), After a delay, At a scroll depth, When leaving the page |
| **Delay** | 3, 5 (default), 10, 20, 30 s |
| **Scroll depth** | 25, 50 (default), 75 % |
| **Shows** | Every page view (default), Once per session, Once every few days |
| **Days between** | 1, 7 (default), 30, 90 |

The existing `spacing` option named its node, `section`, so it stayed off the popup; plugin schema 2.22.0 retired it
(`P2-CONTRACTS.md` §6.2).

## The presets

- **Popup: Centered** (`popup-centered`): a card at the screen's centre, rising a little as it appears.
- **Popup: Side panel** (`popup-side`): full height on the right, sliding in from the edge.
- **Popup: Full screen** (`popup-full`): the whole screen, its content at the Brand's content width.

The three open from a link only and show on every view. The layout contract checks their heading's content width.

Since 2026-11-26 the popups are listed apart from the Section (the owner: hard to find inside it). The manifest's layer
variant declares its own skeleton and Craft icon (`icon: popup`, `cpIcon: window-maximize`), and the CP lists it as an
entry after Section, in the sidebar and on the index, with a grid of its own (`presets/section?variant=popup`,
`PresetsCpController::boot()`'s `layers` and `variant`) that **New preset** creates in.

## The runtime

`resources/runtime/popup.js`, `HOOKS.md` §18.

- **Opening by a link.** A click on a link whose fragment is a popup's id opens it, and is prevented. The smooth scroll
  now leaves a prevented click alone, and the Table of contents no longer stops its clicks, so the nav still closes
  its open dropdowns on such a click.
- **Opening by address.** A popup opens when it is set up while the address names it, and on `hashchange`.
- **Closing:**
  - its Close button;
  - a click on the layer outside its panel, when the press began there too;
  - Escape.

  The dialog's `close` event takes both marks off and gives the focus back to what opened it, which the runtime keeps:
  WebKit does not focus a clicked link.
- **Automatic triggers.** The delay, the scroll depth or the exit edge. Each fires once per page, never over another
  open popup, only when its frequency allows, and never on a page Craft renders for a preview
  (`x-craft-live-preview`, `x-craft-preview`).
- **Frequency.** `sessionStorage` or `localStorage` under `fl-popup:<id>`, a timestamp for days. Only an automatic
  opening counts. Refused storage lets it show once per page. The guide names the key for consent tools.
- **`resources/css/popup.css`**, among the sources `css/export` writes, holds the CSS the runtime relies on (`HOOKS.md`
  §7):
  - the page kept still while a popup is open as a modal (`overflow: hidden`, `scrollbar-gutter: stable`);
  - the browser's backdrop tint cleared, so the overlay is the preset's.

## Site-wide popups

- **The global set «Library · Popups»** (`fl_popups`): its note first, then the page's own Sections field,
  `fl_sections_engine`. It is created by the site migration `m261126_000004_fl_popups`, the install bundle carries it,
  and it has no field of its own.
- **`Settings::$sitePopups`** (on by default), a switch on the settings page. `config/fields-library.php` locks each
  page setting it sets on its own: Craft stores only the posted settings, and every one when none is posted, so the
  save is refused only when the file sets both.
- **`fl.sitePopups()`** renders the set's popups (`RenderEngine::renderSitePopups()`, `renderLayers()`), and leaves out
  a Section on another preset with a devMode note.
- **The layouts.** Both print `{% if sitePopups ?? true %}{{ fl.sitePopups() }}{% endif %}` after the footer, so a page
  template can leave them out. `install/frontend` checks the line.

## Not built

- Divi's Interactions, A/B testing, analytics events, and entrance animations beyond Closed and Appearing.
- Display conditions per page for site-wide popups: a page popup is a Section of that page.
- Non-modal popups, inactivity triggers, and a popup made by a Figma import (packages carry kit fields only).

## Verification

- **Pest:**
  - `tests/Manifest/Components/SectionTest.php`: the popup variant's nodes, starting values, options and layer flag;
  - `tests/Render/Components/SectionTest.php`: the closed dialog, its id, name, hooks and Close first, and the preview
    open and pinned;
  - `tests/Render/LayersTest.php`: `isLayer()`, `renderLayers()`, `fl.sitePopups()`;
  - `ImagesTest`: a popup first on a page leaves the first image to the next block;
  - `SectionsResolverTest`: popups left out;
  - `DefaultPresetTest`: `layer_default`;
  - `SettingsTest`, `FrontendStarterTest`, `ContentModelTest` (four global sets);
  - the goldens of the three presets, every other golden unchanged;
  - 3672 in all.
- **phpstan:** no errors.
- **Vitest:** `tests/runtime/popup.test.js`, plus the listing, grid and bridge tests; 31 978 in all.
- **fields-library-web:**
  - after `craft up` (snapshot `pre-popups`) and `presets/install` (three added, the new options' defaults written into
    the stored Section presets), the Home holds no dialog and its seven Sections;
  - `css/verify` reports 0 missing, and `project-config/diff` is clean.
- **The fixture site:** reset from clean and seeded, `/fixture-popup` added to `H-a11y-site` with a popup open.
  - `/fixture-popup` holds links, in a sentence, to a Centered popup and to the site-wide one;
  - one page per automatic trigger, each on a fixture preset;
  - a site-wide popup in «Library · Popups».
- **Browser:** `tests/e2e/specs/S-popup.spec.ts`, 165 of 165 in Chromium, Firefox and WebKit over five runs, at 1280
  and 375 px:
  - a link opens it as a modal, with focus on Close and the page kept still;
  - Escape, Close and a click outside close it, the focus back on the link;
  - the address opens it;
  - the delay once per session, the scroll depth and the exit edge;
  - the site-wide popup.

  It found two bugs, both fixed:
  - the runtime marked the popup after `showModal()`, so the hidden dialog left no control to focus;
  - WebKit does not focus a clicked link, so the focus went back to the page.
- **Read-only Chromium suite:** 344 passed and 3 failed, each then fixed and passing:
  - `D-presets` now expects the popup group;
  - the fixture's two popup links, alone in paragraphs, were under WCAG 2.5.8's target size, and now sit in a sentence;
  - `P-performance`: `/fixture-kit`'s queries went from 158 to 163 for the site-wide popup every fixture page holds, and
    its budget was raised under the owner's word to take the recommended option.
- **`H-write-a11y-presets`:** every shipped preset, the three popups included, under the default Brand, between the
  fixture's snapshot and restore: 2 of 2.
- **Review:** screenshots of the three presets open at 1280 and 375 px.
