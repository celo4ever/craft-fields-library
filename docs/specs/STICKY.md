# Sticky: the Stuck look and Below the header (2026-11-25)

Phase 1 of the Divi sprint: popups, sticky on any element, shape dividers, countdown, timeline and table of contents, built
for v1 after the Divi study (`docs/internal/roadmap/DIVI-STUDY-2026-11.md`).

## What was missing

Since P15 any element can stick: `position: sticky` and its insets are universal registry groups
(`src/controls/groups/position.php`). Against Divi's sticky options two things were missing:
- **a look while stuck**, such as a shadow or a background, on the element and on what is inside it;
- **sticking below a sticky header**, instead of behind it.

## What it does

- **The hook.** An element whose preset sets `position: sticky` at some breakpoint carries `data-fl-sticky`. `fl.attrs`
  writes it from its settings (`NodeClasses::isSticky()`, `Registry::sticks()`), on the site and in the preview; no
  template writes it.
- **The runtime** (`resources/runtime/sticky.js`, HOOKS.md §15):
  - An IntersectionObserver watches each sticky element, its area the viewport cut 1 px inside the element's computed
    top (or bottom).
  - The element carries `data-fl-stuck` while that line cuts it and the page has scrolled away from where its own place
    is that line. So a header at the top of the page is not stuck until the page scrolls.
  - The window's scroll marks again the elements that stay cut.
  - A resize, and a change of the header's offset, observe again at the new line.
- **The states** (`src/controls/states.php`): **Stuck** (`stuck`, `data-fl-stuck:`) and **Inside a stuck element**
  (`inStuck`, `in-data-fl-stuck:`). Every group that takes the nav's Scrolled look takes them: colours, borders, effects,
  flex, interaction and typography.
  - A node takes them by its settings, not its manifest (`Registry::STICKY_STATES`): Stuck where its own position is
    sticky, Inside a stuck element where a node around it is.
  - `SettingsValidator` refuses them elsewhere (`state_not_allowed`), and the editor offers them by the same rule
    (`core/runtimeStates.ts` `stickyStatesOf()`).
  - Their tab is **Stuck**, with «Activates on: This element | Its sticky container»; the preview forces
    `data-fl-stuck` on the node or on the sticky element around it.
- **Below the header.** The top inset takes **Below the header** (`top-[var(--fl-header-offset,0px)]`). The nav
  runtime keeps `--fl-header-offset` on `<html>`: the tallest sticky or fixed nav's height, and 0 while it hides on
  scroll, so a sticky sidebar rises with the header. Its height is watched on its border box, since a Scrolled look may
  change its padding, and rounded up past the sub-pixel noise a sliding transform leaves on a measure.
  - `header` is reserved from the Brand's spacing names (`BrandNames::RESERVED_SPACING`), as the inset's other own
    values are.

## Not built

- Stuck values for spacing and sizes: those groups take no runtime state, as for Scrolled.
- Divi's sticky limits beyond the native parent box.
- A stuck look on the shipped presets other than Section › Sticky bar: the sticky nav keeps its Scrolled look. Phase 5
  shipped that Section preset (`TOC.md`), which uses Stuck and Below the header to keep a Table of contents' Bar in view;
  a sidebar beside the page's content cannot stick, since a module sticks only within its own Section.

## Verification

- **Pest:**
  - `tests/Render/StickyStatesTest.php` (the states, their compile, the validator's rule, the hook on the site and in
    the preview, Below the header);
  - the registry and display pins;
  - the goldens, where Nav › Links Left gains `data-fl-sticky` and nothing else.
- **Vitest:**
  - `tests/runtime/sticky.test.js` (the line, the scroll rule, the bottom edge, not sticky at this width, re-observing);
  - `nav-sticky.test.js` (the header's offset, 0 while hidden);
  - `core/runtimeStates.test.ts`, the panel model, the state tabs and the bridge's forced marks.
- **Browser:** `tests/e2e/specs/S-sticky.spec.ts`, read-only on the fixture site, 45 of 45 in Chromium, Firefox and
  WebKit over five runs.
  - The nav is marked once the page scrolls and not at the top.
  - The offset is its height, none while it hides, and its height again when it shows.
  - The editor offers Stuck on the sticky nav and Inside a stuck element on its CTA, and forces the look; it offers
    neither on a Hero that sticks nowhere.
