# Tabs

The library's Tabs module, its runtime and its preview in the editor, built on 2026-11-03 from the owner's decision
`tabs-model` (2026-11-02, delegated; sketch: artifact «Pestañas con campos fijos»): **fixed fields per tab**, the model
the Figma imports already have (`docs/figma/J6-TABS.md`). Roadmap tasks `tabs-editor`, `tabs-component`, `tabs-entry`
and `tabs-motion` (`docs/internal/roadmap/PLAN-2026-11.md` §4); `tabs-import` is a task of its own.

## 1. The model

- **A tab is one entry with fixed fields:** its label, a title, a text, an image or video and a button. The person who
  edits fills content only; the look is the preset's. Blocks inside a tab (builders' «any block in a panel») would come
  later as a component of its own, a tabbed Section, without changing this one.
- **Content model** (site migration `m261103_000001_fl_tabs_module`, carried by the install bundle):
  - `fl_tabs_module` «Tabs Module», in `fl_modules_engine`: tab Content (`fl_tabs_dropdown`, `fl_heading_tag`, `fl_tabs`)
    and tab Heading (`fl_section_titles`), as FAQs have them;
  - `fl_tabs`, a Matrix in cards («New tab»), one entry per tab in page order;
  - `fl_tab` «Tab»: instances of the generic fields, as an import's: `fl_simpleLabel` as `label` («Tab label»,
    required) and as `headline` («Title»), `fl_simple_rich_text` («Text»), `fl_image_video` («Image») and `fl_link`
    («Button»). Its cards show the tab's label (`uiLabelFormat '{label}'`).
- **No toggle, no option.** One variant, `default`. Tabs above, beside or as pills are the presets' layout and colours;
  how the tab list behaves on phones is too:

| Preset | Desktop | Phones |
|---|---|---|
| Underline (default) | tabs above, the active one underlined in primary | the list scrolls sideways (`flexWrap` nowrap, `overflowX` auto) |
| Pills | centred pills, the active one filled | the pills wrap |
| Side | the list in a column beside the panel (`aria-orientation="vertical"`) | the list above, scrolling |
| Accordion on phones | as Underline | an accordion: the list hidden below md, the headers shown there |

  The image on the left, on the right or none is the panel's `order` and the image's visibility.

## 2. The runtime (`resources/runtime/tabs.js`, `HOOKS.md` §9)

- **The accordion is a mode, read from what renders.** A key may have a header (`data-fl-tab-header`: a button in a
  heading over its panel). While a trigger renders the group is tabs; while only headers render it is an accordion (the
  WAI-ARIA accordion pattern: `aria-expanded`, the panel a `region` labelled by its header). One panel is always open,
  as APG allows (`aria-disabled="true"` on the open header), so both modes share the shown key and a width change keeps
  it. A preset makes the accordion with two nodes' visibility per breakpoint (P8); the template guards the headers only.
- **A `ResizeObserver` per group** wires it again when its tab list changes size: a breakpoint that switches the mode
  or turns the list into a column, or the CSS arriving after the script.
- **`aria-orientation="vertical"`** while the list lays out as a column.
- **A panel's tab stop follows the APG rule** (J6 §4.2, closed): `tabindex="0"` when its first content (an element
  that takes focus, else text or media) takes no focus; none in accordion mode; one the markup sets is kept.
- **Reduced motion:** a panel fades in with `motion-safe:starting:opacity-0`, the library template's and the
  importer's (`PackageBuilder`), so a visitor who asks for reduced motion sees it at once. `ilumnia-steps` was rebuilt.

## 3. The editor's preview (library and imports alike)

- **The tab a person opens in the frame stays open** across the server render each edit causes (`frame/tabs.ts`
  `shownTabs`/`restoreTabs`, around `bridge.ts` `replace`).
- **Selecting an element only a closed panel holds opens that panel** (J6 T8, from the markup, with no preview state in
  the manifest): `revealNode` on the `outline` select message. An element of a list panel is in the open panel too, so
  the tab stays.
- **The Active tab forces nothing** (`forceTarget`): the open tab carries the active look. It forced the hover before,
  which showed the wrong look. Its note reads «… while this element / its tab is open; … Click a tab in the preview to
  open it.»

## 4. Found on the way

- **An imported menu never previewed open.** The frame told a menu from a sub-list by the nav's bars, so the Area
  nav's `menuOpen` panel, pinned open by the server, was closed again (seen live: `hidden`, unpinned). `data-fl-pinned`
  now names the state that pinned it (`dropdownOpen`, `mobileMenuOpen`, `mobileDropdownOpen`, an import's `menuOpen`),
  and the frame unpins an element only when that state goes off (`frame/states.ts`; nav templates; `PackageBuilder`;
  `area-nav` rebuilt).

## 5. Evidence

- Runtime: `tests/runtime/tabs.test.js` (accordion, mode switch, orientation, the tab stop, the editor helpers).
- Editor: `frame/bridge.test.ts` (the tab kept, the panel revealed, the imported menu), `preview/sync.test.ts`
  (`forceTarget`), `panels/PanelPane.test.ts` (the Active note).
- PHP: `tests/Manifest/Components/TabsTest.php`, `tests/Render/Components/TabsTest.php`, the render goldens of the four
  presets, `ContentModelTest`.
- Browser: `S-tabs` (both patterns, keys, orientation, the width change, the fade), `C-preview-tabs` (the kept tab,
  the Active look, the accordion preview; Ilumnia Steps too), `C-preview` (the imported menu), `S-site` and
  `H-a11y-site` (every tab group, by its tab or its header), `H-write-a11y-presets` (the four presets).
- `/fl-showcase` held one Section block per preset (`storage/spike/tabs/showcase-add.php`, database content) until
  fields-library-web dropped its demo pages (2026-11-06); the E2E fixture site's home page holds the same pattern now
  (`tests/e2e/scripts/seed-fixture-content.php`), which `S-tabs`, `S-site` and `H-a11y-site` read instead.

## 6. Not covered

- `tabs-import`: a second tabs design in the kit as a fixture, and the contract reviewed (an accordion version on
  Mobile).
- An accordion that closes every panel, activation on hover in the library (an import takes it from its prototype),
  a link to one tab from the URL, and tabs that turn by themselves.
- An import whose Brand is not the active one previews without its colours and refuses a save, so its looks are edited
  under its own Brand.
