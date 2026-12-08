# Table of contents (record, 2026-11-26)

Phase 5 of the Divi sprint (popups, sticky on any element, shape dividers, countdown, timeline and table of contents,
built for v1 after `docs/internal/roadmap/DIVI-STUDY-2026-11.md`).

## Why

Divi 5.6 ships a Table of Contents: the page's headings as links, the one in view marked, often kept in view as the page
scrolls. The owner chose its source (2026-11-25): **the page's Sections that have an Anchor**, rendered by the server.
The anchors existed (`fl_anchor`, a Section's id) but nothing listed them.

## A sticky bar, not a sticky sidebar

The sprint plan said a «Sticky sidebar» would use phase 1's Stuck look and «Below the header». A page here is a stack of
Sections, and a module sticks only within its own Section, so a sidebar cannot stay beside the whole page. A Section
sticks across it, since its parent is the page's main element. So a **Section › Sticky bar** preset holds the index's
**Bar** preset, sticking under the header with a shadow while it sticks.

## The content model

The site migration is `m261126_000003_fl_toc_module`, and the install bundle carries the same model. Its layout follows
the entry editor's rule: one «Content» tab.

| Entry type | Fields |
|---|---|
| `fl_toc_module` «Table of contents» | Preset (`fl_toc_dropdown`, «It lists the page's Sections that have an Anchor»), the heading (`fl_section_titles`), Title tag |

The links come from the page.

## The page's Sections

The `sections` resolver (`render\resolvers\SectionsResolver`, registered in `CraftCollaborators::listResolvers()` beside
`entries`) walks from the block to its Section and from the Section to its page (`SiteReader::attribute(…, 'owner')`:
Craft's `getOwner()`). It returns the page's `fl_sections_engine` Sections whose anchor is not blank, in their order, and
none for a block on no page.

**Each item's sub-props:**
- `anchor`, from `fl_anchor`;
- `label`, the Section heading's own title, `fl_section_titles.fl_title_field.fl_inline_text`.

**A link's label** is the title's words as plain text (`fl.plain()`, new: tags out, entities decoded, escaped on
output), so the title's own links and marks never nest in the link. A Section with no title is labelled by its anchor.

**The prop's node.** The prop declares the root (`section`), since the whole block renders only when the page has an
anchored Section (`DeclaredPropNodesTest`).

## The component

`src/components/toc/`: one variant, `default`.

- `section`
  - `heading`
  - `nav` (`<nav aria-label="On this page">`, `data-fl-toc`)
    - `list` (`ol`)
      - `item` (`li`, `item`)
        - `link` (`a`, `data-fl-toc-link`, `href="#anchor"`)

- **The link's profile** is an inline text's (`tag:span`), so it takes padding, a rule and a pill's background.
- **The preview** shows four placeholder Sections.

## The Current state

`current` («Current», `aria-[current=true]:`) joins the runtime states, on every group that takes them, on the nodes
`editor.states` names (`link`).

- **In the editor:** its tab is **Current**, and the preview forces `aria-current="true"`.
- **No weight change.** A weight does not take it: a link that turned bold would push the others along.

## The runtime

`resources/runtime/toc.js`, `HOOKS.md` §17.

- **Its line** is the header's height while it shows (the root's `scroll-padding-top`, which `nav.js` keeps at that
  height even while the header hides on scrolling down), plus the height of the sticky element holding the index while
  it sticks, plus 8 px.
- **The Section in view** is the last whose top has passed a reading line, a fifth of the viewport below the line. Its
  link takes `aria-current="true"`.
- **A click on its link** scrolls that Section to the line, smoothly unless reduced motion is asked for. It is handled
  at capture and stops there, so the page's general smooth scroll does not also run.

**Two findings from the fixture**, where the header hides on scroll:
- Scrolling down hides the header and the bar rises, so a followed Section's top lies below the exact line. The
  reading line keeps it the one marked.
- Scrolling up brings the header back and pushes the bar down. Counting the header's shown height lands the Section
  just below the bar.

## The presets

Each meets the layout contract, every text in its own type and ink.

- **Card** (the default): the list in a framed box, each link a left rule that takes the accent while current.
- **Bar:** the heading hidden; the links one row of pills, scrolling sideways on a phone, the current pill tinted.
- **Numbered:** a numbered list, its current link in the accent.
- **Section › Sticky bar:**
  - Space above: None, sticking under the header (top Below the header, stack order 20);
  - white behind it, compact padding, its heading hidden, since a bar holds its module alone;
  - a shadow on its Stuck look.

  It first took the light page surface (`ink-surface`). `H-a11y-site` found the body ink of the guide preview's
  heading at 4.47:1 on it, under AA, so it takes white, on which every ink of a Section heading meets AA.

## Not built

- An index of headings inside the page's modules: the owner chose Sections with an Anchor.
- A sticky sidebar beside the page's content.
- Nested levels.
- Updating the address bar's hash on a click, which the page's general smooth scroll does not do either.

## Verification

- **Pest:**
  - `tests/Render/SectionsResolverTest.php`: the resolver and `fl.plain()`;
  - `tests/Manifest/Components/TocTest.php`;
  - `tests/Render/Components/TocTest.php`:
    - one named navigation, an ordered list of links labelled by title or anchor;
    - nothing without anchored Sections;
    - the preview's placeholders;
  - the Current state in the pins;
  - the goldens of the four new presets; every other golden unchanged;
  - the content model counts, its test reading the resolver's items as Section blocks.
- **Vitest:** `tests/runtime/toc.test.js`:
  - the mark follows the scroll;
  - the sticky bar in the line;
  - a click scrolls to the line, and the general handler does not run;
  - reduced motion jumps.
- **fields-library-web:** after `craft up` (snapshot `pre-toc-module`) and `presets/install` (four added), the Home is identical
  but for its asset hashes; `css/verify` reports 0 missing.
- **The fixture site:** reset from clean and seeded, with `/fixture-toc`, added to `H-a11y-site`'s pages:
  - a Bar in a Section on Sticky bar;
  - four anchored Sections;
  - one without an anchor.
- **Browser:** `tests/e2e/specs/S-toc.spec.ts`, 90 of 90 in Chromium, Firefox and WebKit over five runs, at 1280 and
  375 px:
  - the four links in order, labelled by title, the Section without an anchor left out;
  - each followed Section rests just below the stuck bar, never under it, its link marked;
  - each is marked in turn as the page scrolls, and the first again at the top.
- **Read-only Chromium suite:** it found the Sticky bar contrast above, fixed. Its other failures were navigations
  that waited 30 s for the `load` event on a page already drawn, the external Google Fonts request stalling
  (`A-widgets`, `V-parity`), and one preview render alert in `V-editor-variants` (Carousel). Each passed when run
  again, and `/fixture-toc` loaded 25 times in a row with no stall.
- **Review:** screenshots of the three presets and of the sticky bar in use.
