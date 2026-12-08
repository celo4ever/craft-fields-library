# The Brand as the single axis of the styles

Owner decisions of 2026-11-17. This record is the spec the phases below implement. It supersedes the two-layer design of
docs/figma/J3-FOUNDATIONS.md (the Brand's own tokens plus a read-only `figma` section): everything a Figma file's
foundations declare is poured into the Brand, and every preset, library or imported, draws with the Brand's tokens.

## 1. Objective

The owner changed the principal font's letter spacing on the Brand page and nothing moved on the Home. The Home's imports
draw with the Figma section (`ts-*` utilities with their own letter spacing, `c-*` colours), which the Brand page does
not show and a save does not touch (BrandValidator keeps the stored section). A site owner's intuition, and the product's
promise, is that the Brand is where a site's look is defined.

Decisions:

1. **One axis.** The Brand holds every token a preset can reference: colours, fonts, text styles, spacing, radius, layout
   and text marks. It is edited on the Brand page.
2. **Figma fills it.** Loading a file's foundations writes into the Brand under the file's names. A Figma name equal to a
   library name fills it.
3. **One look.** A site that loads a Figma file draws its library blocks and its posts with that file's typography and
   colours too. A site without Figma keeps the default Brand.
4. **The Brand rules after a load.** Re-loading Figma compares it with the Brand. The CP shows a table (token, Figma
   now, Brand now, status) and the user chooses each row; the console takes the same choices as flags. Nothing is
   overwritten silently.
5. **Letter spacing belongs to a text style**, as in Figma. The Brand page offers «Apply letter spacing to all styles».
6. **The importer's fidelity must not regress.** Every phase keeps `bin/figma-bench` equal or better on every row.

## 2. The model (`fieldsLibrary.brand`, `schema: 2`)

| Part | Shape |
|---|---|
| `source` | `null`, or the file the Brand was filled from: `{fileKey, fileName, exportedAt, fingerprint, loadedAt, typeCollection, defaultMode, modes}` |
| `colorGroups` | `[{slug, name, role?, enabled}]`: `primary`, `secondary` (off by default), `neutral`, and a file's own groups (`navy`) |
| `colors` | `[{slug, name, group, hex, figma?}]`: every stop explicit, named colours too (`neutral-card-start`, `accent`). Generating a scale from one colour is a page helper |
| `gradient` | `{enabled, from, to}` with colour slugs |
| `fonts` | `[{slug, family, source, url, assetUid, fallback}]`: no letter spacing; only fonts a style or a mark uses are loaded |
| `textStyles` | `[{slug, name, font, weight, italic, case?, lineHeightUnit?, sizes{bp}, lineHeights{bp}, letterSpacings{bp}, figma?}]`: `base` required, other breakpoints optional, letter spacing in em |
| `spacing`, `radius` | `[{slug, name, value, figma?}]`: open lists, the library's names always present |
| `layout` | `{sectionPy, sectionPx, sectionMax, figma?}`: `sectionMax` bound to a file's `content-width` |
| `marks` | `[{uid, slug, name, fill?, font?, weight?, italic, letterSpacing?, sizes?, case?, decoration?, figma?}]`: the Brand's and a file's marks in one list |

Lists are stored keyed by slug with a `sortOrder`, as Project Config does today.

**Provenance.** A token that came from Figma carries `figma: {id, base}`, where `base` is its value at the last load (the
values, not a hash, so the comparison can show what Figma had). Its badge is computed, never stored: «Figma» (equal to
`base`), «Figma · edited» (different), «Brand» (no binding).

**Upgrade.** `brand/BrandUpgrade.php` (pure) turns a schema-1 Brand into schema 2. A font's letter spacing moves to every
text style that used it, in em (`0` and `normal` are 0; px and rem are divided by the style's size). The migration, Brand
files `@1` and `BrandModel::fromConfig()` use it.

**Built in phase 1** (the parts later phases fill are added with them, so no field waits unused):
- A colour is `{slug, group, hex}` and a group `{slug, name, role, enabled}`; colours have no uid any more (the slug is
  what presets reference), and a name for a named colour comes with phase 2. Primary and neutral are always on.
- A font has no `enabled` flag: a list holds the fonts the Brand has. A secondary font that was off drew nothing, so the
  upgrade leaves it out and the styles that named it take the principal one, as they rendered.
- A text style's name is the controls' label (Display, Heading 1, Body large…, `BrandNames::TEXT_STYLE_NAMES`).
- The spacing `base` stays the page's unit for a new value and writes no variable.
- «Apply letter spacing to all styles» sets one value at every breakpoint of every style: the per-mode values a
  Figma file brings would otherwise keep a spacing the person asked to change everywhere.
- Each `--fl-` variable has one owner (BrandValidator::cssNames()): a token whose variable another token, the layout,
  the gradient, the Figma foundations or a reserved name (BrandNames::RESERVED_VARIABLES: white, black, transparent,
  current, the ink tokens, `--fl-text-family`) writes is refused at its slug, a colour before anything else.
- A site's body and Formie take the `body-md` style's family and letter spacing (§3). They drew the principal font
  before: a Brand whose `body-md` used the secondary font changes there. No site has one (fields-library-web, the fixture site
  and the bench's Brands draw body-md with the principal font). A site with the 2.14 starter's `app.css` keeps a
  `letter-spacing: var(--fl-font-principal-tracking)` that no longer resolves (normal); the plugin is unpublished, and
  fields-library-web and the starter are updated.
- `source` comes with phase 2's merge. Until then the Figma section stays at `figma`, unchanged (the name
  `legacyFigma` is not needed: 2.16.0 merges it and removes it).

**Built in phase 2** (plugin schema 2.16.0, `m261118_001900_fl_brand_tokens`):
- **The file as loaded is one copy, not a base per token.** `source` = `{fileKey, fileName, exportedAt, fingerprint,
  loadedAt, foundations}`, `foundations` the FigmaFoundations section as loaded. It is the merge's base, what the
  importer reads (`FoundationsMerge::baseline()`, the keyword colours and the Font Size variables included) and what a
  badge compares a token with. Translate keeps reading the shape it knew, and Project Config grows by one section, not
  by a base on every token. The `figma: {id, base}` of the table above is not built.
- **A first load on read.** `BrandModel::fromConfig()` loads a map that still holds `figma` as a first load with the
  default choices (`FoundationsMerge::firstLoad()`): the stored Brand before 2.16.0, Brand files `@1` and `@2` saved
  before it and the bench's Brands read as the migration writes them.
- **Colours**: a Figma colour `<group>-<stop>` of a Brand colour group fills that stop and turns the group on; any other
  is a named colour with Figma's name («navy / bg»). The token is the slug for both; a stop's variable is
  `--fl-<group>-<stop>`, a named colour's `--fl-c-<slug>` (`BrandModel::colorVar()`): each kind of token writes its own
  namespace, so a colour «text/paragraph» and a text style «paragraph» (Area's file has both) never write the same
  variable, as a bare `--fl-<slug>` would (`--fl-text-paragraph`). White and black at their value are the registry's keywords, and
  `--fl-white`/`--fl-black` are written as constants for custom values; at another value the load refuses («rename it
  in Figma»), as for the radius `none` at anything but 0. A colour may not be named as one of the registry's literal
  colours (`BrandNames::RESERVED_COLORS`, pinned against `controls/groups/*.php`): without the `c-` prefix the two would
  share a value key. A colour with transparency (`#rrggbbaa`) is left out with a note: the Brand's colours are
  opaque, and a design's translucent fill is a value of its own.
- **Fonts**: the family of the file's `body-md` (else the one most of its styles use) is the principal font; every other
  family is a font of its own, from Google, slug its name's. Only the fonts a style or a mark uses load
  (`BrandFonts::used()`).
- **Text styles** keep Figma's slug, take its family (as a font slug), weight, italic, case, line-height unit, sizes per
  breakpoint from its Font Size variable (every mode, repeated values kept), line heights and letter spacings per mode
  or its single value at base (Figma's AUTO line height is the unit `auto`, `normal`). The library's eight keep their
  names; a new one takes Figma's; a slug named as one of Tailwind's sizes (`BrandNames::RESERVED_TEXT_STYLES`:
  `text-sm`, `text-base`) is refused. A line height in Figma's percent unit is `round(<r>em, 1px)` in its variables,
  as `ts-*` drew it, resolved at the element's own size; the utilities stay the same for every Brand, since a page
  drawn under another Brand (the docs previews, `BrandCss::rootCss()`) changes only the variables over the site's
  compiled utilities (a rounding moved into the utility on 2026-11-18 rounded those previews by the site's Brand, and
  was taken back the same day).
  A style or mark keeps the family its rows chose when the principal font changes (`pinFonts`), and a style without a
  Font Size variable keeps the Brand's sizes.
- **The two text groups have one role each.** `textStyle` is the Brand text style (`fl-text-<slug>`). `textSize`,
  `lineHeight` and `letterSpacing` hold overrides only: a style's value at one breakpoint, `<style>--<bp>`
  (`--fl-text-<s>--<bp>`, `--fl-leading-<s>--<bp>`, `--fl-tracking-<s>--<bp>`, `TextStyles::constants()`). A slug
  never holds `--`, so the names cannot clash, and every old value (a library style in `textSize`, a Figma size
  `font-size-h1-lg`, a per-mode `display-md`) is no key any more: each upgrade recognises it by its shape and runs any
  number of times, with no settings version. The "another style's size" override of §3 is that style's value at a
  breakpoint.
- **Tailwind's order** (measured with the site's Tailwind 4.3.3): within one breakpoint `[font-size:…]`, `text-sm`,
  `leading-(…)` and `tracking-(…)` sort after `fl-text-*` and win; a higher breakpoint's `fl-text-*` sets the size
  again over a lower override, while a line height or letter spacing override, set through `--tw-leading` and
  `--tw-tracking`, holds above it. `TextTokens::convert()` follows exactly that cascade: it works out what the old values
  drew at every breakpoint, in the copy's values, and writes the fewest overrides that draw the same. The upgrade of
  stored presets and package files (`BrandTokensUpgrade`) and Translate both use it, so a re-import equals an upgraded
  preset: the 35 importer goldens' presets are `BrandTokensUpgrade` of the old ones, byte for byte.
- **Marks are one list with one shape**: `{uid, slug, name, color | fill, font, weight, italic (true, false, null),
  letterSpacing, size (a text style), case, decoration}`. A file's marks get a uid from their slug and are listed
  read-only on the Brand page («From Figma») until phase 5.
- **The importer stops matching Brand radii by value** (Vocabulary measures no `--fl-radius-*`): with a file's 4/8/12
  it would have turned exact corners into `md`, a deduction D11 refuses. No golden used it; phase 6 binds radii by
  variable.
- **Console**: `figma/foundations [--file] [--dry-run] [--take=…] [--keep=…] [--drop=…] [--json]` (`--drop`, since
  `--remove` is already another figma action's switch). `components/upgrade [<handle>] [--dry-run]` gives a site's
  package files the settings upgrades.
- **Shipped presets**: the 78 files name the text style in `textStyle` (283 nodes moved from `textSize`, the same
  class); the library goldens stay byte-identical.

**Built in phase 3** (no schema change):
- **The Brand at its file's values is computed, not stored.** `FoundationsMerge::edits()` lists:
  - the rows where the Brand differs from its source: its edits since the load, and a load's choices that kept the
    Brand's own value;
  - each colour group the file fills that the Brand turned off, whose stops then draw nothing.

  `FoundationsMerge::figmaValues()` takes each of them back to the file's value, a token the Brand dropped included,
  and turns those groups on. It keeps the source and the Brand's own tokens, and returns the Brand itself when nothing
  differs. Verify compares a render with Figma, so that Brand is the one an import is measured under.
- **Verify** (`figma/render`, so `figma-verify` and the bench) renders under `figmaValues()` of the site's Brand or
  `--brand`'s file: its registry and fonts (`PreviewRenderer`) and its CSS in `verify/brand.css`, which the compile
  always takes in place of the site's `_fl-brand.css`.
- **The CP's «Check automatically»** loads the preview frame with `?brand=figma` (`PreviewController::BRAND_FIGMA`,
  `LineApi::measure()`), for an import of the file the Brand was loaded from; another file's import is measured under
  the stored Brand.
  - The frame renders through `Renderer::engineFor()`, an engine over `Components::libraryFor()`: the same components,
    compiled over that Brand's registry, so the class of a token the Brand dropped is still written.
  - It takes that Brand's CSS and font tags; `frame.twig` gets `brandFonts` from the controller.
  - **One limit:** the frame inlines the Brand CSS as a plain style sheet, so its variables apply, but a text style's
    `@utility` comes only from the site's build. A text style the Brand dropped (a reload that kept a new style out)
    therefore draws without its utility in the CP check. `figma-verify` compiles it and measures it right. Roadmap
    `brand-check-dropped-style`.
- **Brand edits are notes.**
  - `figma/check` prints them after the verify report, one line each: token, Figma value → Brand value, a dash for a
    token the Brand dropped.
  - The review page lists them in a «Brand edits» section (the view's `brandEdits`, `LineApi::brandEditsOf()`).
  - Only an import of the file the Brand was loaded from has any: another file's import is «Brand not active».
  - The CMS connector's `get_review` is the report's Markdown, which does not list them.
- **The gate, measured on 2026-11-18:**
  - **fields-library-web, the six Home imports' `figma-verify`:** the same as phase 0. The only difference is 0.02 % of pixels
    on `home-hero` at base, within a run's ±0.03 %. Their workspaces were planned again first, because the plans from
    before phase 2 still named `c-*`.
  - **fields-library-web, `home-closing-cta` under a Brand file with `primary-500` and `h1`'s letter spacing edited:** the
    same as without the edits. Phase 2's code with that file gives 6/10 boxes and 5.82 % of pixels: the heading wraps,
    159 px tall instead of 106.
  - **The fixture site, `F-write-brand-edits.spec.ts`:** Area's `accent-accent-1` and `heading-1` edited. Area's file
    has neither `primary-500` nor `h1`. «Check automatically» on `area-comparison` finds what it found before, and the
    page and `figma/check` list both edits. Without `?brand=figma` the same check adds three `fidelity.type.off`
    problems on its Title.
  - **The bench:** equal. The three fixture Brands have no edits, so `figmaValues()` is each Brand itself.

**Built in phase 4** (fields-library-web's Brand and presets; no plugin code, no schema change):
- **The body sizes (§12.1).** fields-library-web's Brand sets Body, Body small and Caption to 16, 14 and 13 px at every
  breakpoint, over the file's 13, 12 and 10. It is a Brand edit, made as a Brand page save would make it
  (`brand/save`, the three sizes, `brand/load`). `figma/foundations` lists exactly those three rows as `brand`
  («changed in the Brand», kept), and `figma/check` lists them as Brand edits.
- **The Home keeps the look approved on 2026-11-17.** The Home refresh drew its reading text, and the nav's links, as
  Body plus the override `textSize: body-lg--base`, 16 px. With Body at 16 the override is the style itself, so those
  12 nodes, in 7 presets, drop it and follow the Brand's body size. The two texts the refresh left at a bare Body,
  13 px (the teaser's figcaption and the footer's tagline, the footer the eighth preset), take Caption, which is now
  13 px with the same line height. The other links and the buttons keep their 16 px override: the links name Body
  small, now 14 px, and the buttons the file's Body small medium, still 12 px. The edits went through
  `presets/import`, by uid.
- **What moves on fields-library-web:** a post's category and date, from 10 to 13 px. The rich text's paragraphs and Formie's
  body size follow Body, and the library blocks follow all three. No fields-library-web page shows a rich text, since its posts
  have no Body, and no fields-library-web page shows a form.
- **A rich text to look at.** The fixture site's `/fixture-post` is a post whose Body holds every element
  `rich-text.css` styles (`seed-fixture-content.php`), and H-a11y-site audits it. H-a11y-site also refuses a page that
  does not answer 200: a missing page was audited as its error page.
- **look-diff waits for every image.** A full-page capture starts the lazy images below the fold without waiting for
  them, so one run drew the Home's two product images and the next did not (742,174 pixels apart at 1024 px in the
  same state). `look-diff.mjs` now makes each `<img>` eager and waits for it, 15 s at most; an iframe's content is not
  waited for. A text can still measure 1/64 px apart between two runs of the same state, which redraws its glyphs:
  49,310 pixels at 1920 px on the Home between two runs after the change, from the logo in the nav and the footer,
  three FAQ questions and a link. Every element keeps its place to the pixel, so read a difference that small, with
  no element moved, as run noise.
- **The gate, measured on 2026-11-19:**
  - **fields-library-web look-diff**, before (captured before `settle()`, its lazy images drawn) against after:
    - the Home, 0 pixels at 390, 768, 1024, 1280 and 1920 px against one after run; the other after run gives the
      49,310 pixels of run noise at 1920 px above. Its only style differences are the font size and line height its
      containers inherit from `body` (13 → 16 px, 20 → 24 px), with which they draw no text;
    - the 6 posts differ only in the category (10 → 13 px) and the 5 px it pushes down;
    - the 156 docs previews and two of the three docs pages are identical. The third, Typography at 1920 px, differs
      by 106,481 pixels in its table's text, 1/64 px apart: the guide's shell loads no Brand CSS
      (`templates/_docs/_layout.twig`), so that is run noise too.
  - **axe** on the Home and the 6 posts at 390 and 1280 px: no finding, before or after.
  - **The fixture site under fields-library-web's Brand**, between `db.sh snapshot` and `restore`, phase 3's Brand file against
    phase 4's:
    - H-a11y-site on `/`, `/fixture-kit` and `/fixture-post`, and H-a11y-forms on the kit's newsletter and
      `/fixture-contact`: 10/10 under both;
    - the Brand page's «Contrast» card: 1 text below AA in 1 of 98 presets under both. It is Text link · OnDark, a link
      for a dark background drawn on its white specimen.
    - The newsletter's Subscribe stays centred on its field.
  - **`figma-verify` of the six Home imports:** equal to phase 0 or better. `home-nav` goes from 21/26 boxes and 28/36
    looks to 23/26 and 32/36: its links' style, Text link · Nav, now names Body without an override, which Verify
    takes back to the file's 13 px, the size the design has.
  - **The owner's review** of the look: artifact «Revisión de la fase 4».

**Built in phase 5** (no schema change; plan `tasks/brand-p5.md`, branch `brand-p5`):
- **Badges are computed, from the one copy.** `FoundationsMerge::provenance($model)` maps each token the source holds
  (`color:<slug>` per stop and named colour, `textStyle:<slug>`, `spacing`, `radius`, `layout:sectionMax`, `mark`,
  `font:principal`) to `figma` or `edited`. Its rows come from `rows($model, baseline($model))`, its edits from
  `edits()` (a stop of a group turned off counts). A token the Brand dropped or holds of its own is absent: «Brand».
  - Another font's key follows its family, which an edit moves, so only the principal font is badged.
  - `Brand::data()` sends it as `provenance`, and the page shows the stored badge beside a dot for an unsaved change
    (`store.changed()`), so there is no TS twin of the merge.
- **The «Figma» tab and its API.**
  - `FoundationsExport::state()` reads the export on disk as missing, unreadable, refused, invalid or ready. It gives a
    `stamp`: its content's fingerprint with its file and export time, which the fingerprint leaves out.
  - `Brand::figmaView()` gives `{source, export (sameFile, loaded), rows with their choices, errors, notes, unfilled,
    version}`. `loaded` compares the section with the baseline, and the fingerprint only when both have one: this
    site's source and export have none.
  - `Brand::applyFigma()` loads the choices through `applyFoundations()`:
    - 403 read-only, 400 for a body of the wrong types;
    - 409 `version_conflict` or `export_changed`, each with the fresh view;
    - 400 with a refusal;
    - else the new view and the Brand.
  - `applyFoundations()` now catches a CSS file it cannot write (`W_CSS_NOT_WRITTEN`).
  - `GET`/`POST api/brand/figma`. The console only took `FoundationsExport::PATH`.
- **The complete page.**
  - The stops of a group are edited one by one (decision 3 of §12); a group's colour still generates the ten.
  - Named colours are listed, added and removed. `Brand::save()` now warns, as `loadFile()` does, when the saved Brand
    drops tokens presets use (`W_TOKENS_IN_USE`).
  - The type scale is edited at every breakpoint (an empty value above base inherits), with italic, case, the line
    height's Figma unit shown, and every font.
  - A file's marks are edited, never removed on the page. A mark's colour may be a named colour, white or black.
  - Spacing and radius show their Figma names. Every token shows its badge.
- **The tab's place.** The tab is a lazy chunk of its own and has no preview. The page's tab is in its URL (`?tab=`),
  and the Imports page's «Brand not active» note links `?tab=figma`. The brand entry measured 72.0 KB gzipped (67.4
  before): its limit is 80 by the rule.
- **The gate.**
  - `css.ts`'s `rootCss()` equals `BrandCss::rootCss()` byte for byte for the default, site, rich and Figma Brands
    (`BrandCss::fallbacks()` passed in; only the test imports it), and `liveCss()` draws the draft's marks.
  - Pest, the provenance and API cases; Vitest, the store, the tab and the page.
  - On the fixture site: the read-only Brand specs 9/9 (E-brand, V-readonly-ui, H-a11y-cp with the Figma tab), and the
    write specs 6/6 (E-write-brand-figma: a «both» row unchosen, then Take Figma into the site's CSS; E-write-brand).
  - Live on fields-library-web, between a snapshot and its restore: the Home export reads «loaded», its rows the three phase-4
    sizes (changed in the Brand, kept by default), their badges «Figma · edited» and 98 others «Figma». A load with the
    defaults is `saved` and writes the source's fingerprint (`d452a850`) and `loadedAt`; a second is `unchanged`. A
    stop the file gave (`primary-500`), edited and saved, reads «Figma · edited» and is a row of the tab.
  - An adversarial review of the branch found nine defects, each fixed with a test that fails without it:
    - `save()`'s warning compared every token set as one, so a size cleared at a breakpoint whose line height kept the
      name `<style>--<bp>` warned nothing. The sets are now compared apart, and a preset uses a token only through a
      group that takes its set (`Brand::usesTokens()`).
    - The tab read the export once; it now reads it on every visit and on «Check again».
    - The page took edits during a load.
    - A Figma mark's italic turned off became unset instead of upright.
    - A save kept stale badges when the page was edited during it.
    - A new named colour could take a reserved slug, and a rename left the draft's references behind.
    - The live preview could not clear a mark's property.
    - A group and the principal font had no badge.
  - After the fixes: Pest 3,449, Vitest 12,335, phpstan and typecheck clean, the Brand specs 15/15 and the write specs
    6/6 on the fixture site. The full read-only suite, run before the fixes on the fixture rebuilt from clean: 290 of
    295; the five others (H-a11y-cp's editor test timed out under a load average of 11, the three it left unrun, and
    P-performance's server time) pass run alone. The bench in Chromium equals phase 2: 1,843/1,853 nodes, 5,083/5,083
    looks, every row within ±0.03 % of its pixels.

**Built in phase 6** (no schema change; branch `brand-p6` in both repositories):
- **The registry offers the Brand's lengths.** `TokenSets::fromBrand()` adds the Brand's spacing to `spacing` (but the base
  unit, which writes no variable) and its radii to `radius` (but `full`, the registry's own pill), leaving out a name the
  controls use for a value of their own (§4). `defaults()` is unchanged: the render goldens stay byte-identical.
  - **A fixed radius yields** (owner, 2026-11-21, «Manda la Marca»): border.php's `xl`, `2xl` and `3xl` declare
    `yields => radius`, and `RegistryBuilder` drops one whose name the Brand's radius set holds. A preset that chose XL
    draws the Brand's `xl`. On fields-library-web that is the library Pricing's three card presets (12 → 16 px), on no page.
  - **Removing a token.** A Figma load refuses removing a spacing or radius token presets use, as it does a colour or
    a text style, but for `xl`, `2xl` and `3xl`, which give the fixed radius back (`BrandNames::YIELDING_RADIUS`).
- **Translate writes the token where Figma binds one.**
  - **Padding and gap.** A padding or gap bound to one spacing variable is its token (`figma.spacing_token`), and a
    corner bound to a radius variable is its radius token (`figma.radius_token`). Sides and corners share a group only
    for one length and one variable. A bound variable the Brand has no token of is `contract.token` (C4 · F1).
  - **What keeps the length Figma draws**, each with its info (CONTRACTS §11, losses L-T-71…73):
    - a padding under a border CSS draws inside the box (`translate.spacing.inset`);
    - a corner bound to a spacing variable (`translate.radius.spacing`);
    - a radius larger than half its box (`translate.radius.clamped`);
    - a variable named `full` under half its box: only equal corners at the half are the pill.
  - **The Vocabulary measures the Brand's lengths but offers none by value.** It never offers a token, nor a fixed
    radius a Brand radius would redraw (D11).
- **The editor.** A token's option shows its size from the Brand's variables («lg · 32px»). Display marks a Brand spacing
  or radius beyond the library's names as the design's own (provenance `design`), so a strip keeps the library's steps
  as buttons and lists a file's lengths among the numbers, by size.
- **Evidence:**
  - **The importer goldens.** 740 spacing and 46 radius decisions became tokens, and 9 paddings under a 1 px border
    kept their length with the info; the review's fixes moved none.
  - **The bench.** In Chromium it equals phase 0: 1,843/1,853 nodes and 5,083/5,083 looks, kit-tags −0.04 and kit-text
    +0.03 points. At the close (2026-11-21), Firefox and WebKit equal phase 0 row by row, WebKit's home-footer better (2.23 → 0.75 % of its pixels); both still exit 1 against their own baselines, which predate home-nav's re-import (roadmap `bench-engine-baselines`). A Chromium run under a load average of 6 missed kit-tags once (23/38), and a calm one gave 38/38 again, as in phase 2.
  - **On fields-library-web** (snapshot `pre-brand-p6`):
    - The six Home imports, rebuilt from their workspaces, each changed only `presets/default.json`, byte-identical to
      its golden. `figma/styles` regenerated the file's button and link styles.
    - home-nav and home-closing-cta took them through `presets/install`. The four presets the owner edited in phase 4,
      and the styles, took them through a three-way merge by style group: every edited value stays, such as Button ·
      Filled's and Outline's paddingY (14 and 13 px).
    - The Home and a post draw the same at 390, 768, 1024, 1280 and 1920 px: look-diff 0 px and 0 style differences.
      Two captures of the unchanged site differ by 0.016 px of text width at 1024 and 1920, and at each width one of
      them equals the result.
    - The live gate: the Brand's `lg` at 64 px moved the Hero's top padding and gap, Entries' two gaps and the
      Teaser's gap on phones, 32 to 64 px (page height 4,775 to 5,031 px). Then the snapshot was restored.
  - **On the fixture site,** rebuilt from clean at `brand-p6`:
    - `F-write-brand-spacing`: `space-80` edited on the Brand page and built moves area-footer's content gap from 80 to
      120 px on /area, while its credits row (`space-40`) stays at 40.
    - The read-only suite passed 292 of 296: P-performance failed on /fixture-kit's server time, and its other three
      tests did not run after it.
  - **The checks.** Pest 3,456, Vitest 12,338, phpstan and typecheck clean.
- **Performance, measured A/B** (the fixture's plugin alternated between `brand-p6` and `main`, under the same load
  average of 5 to 7):
  - /fixture-kit's server time is the same (560/597 ms against 576/592; its time to first byte 340/282 against
    342/263).
  - The editor's load is 8 to 10 % slower: library preset 1,278/1,270 ms against 1,189/1,151, import 1,479/1,519
    against 1,403/1,311. The fixture's Brand holds 77 spacing and 17 radius tokens, two design systems' worth, so the
    registry inlined in the editor page grows from 3,432 to 4,775 values and from 418 to 591 kB: the spacing set is
    expanded in each of the 18 groups that take it. Its build costs 9 ms more on the server; the rest is transfer and
    parsing in the browser.
  - Both versions are over the budgets under this load, as phase 4 recorded (roadmap `perf-editor-recheck`). Sending a
    token set once instead of per group is a registry format change, left to the roadmap
    (`registry-token-sets-once`).
- **An adversarial review** of the branch found five defects, each fixed with a test that fails without it (e0f7ce4a):
  - a Brand stored before this phase with a reserved name stopped the registry;
  - removing a yielding radius was refused;
  - a `full` under half the box drew a pill;
  - a kept length could become a yielding radius;
  - the editor's strips lost their buttons past sixteen tokens.

  It also flagged two docs, P1-CONTRACTS §1.1 and §4 here. The rest it raised is a choice recorded above (the yield
  restyling XL), is pinned already (the token test reads the class form, which the compile vocabulary and the goldens
  hold) or is the measured cost.

## 3. Tokens and CSS

- **Colours**: the token is the slug, its variable `--fl-<slug>` (`c-` disappears). `--fl-white` and `--fl-black` stay
  constants for custom values.
- **Text styles**: the `textStyle` group compiles to `fl-text-<slug>`. `brand/TextStyles.php` writes each style's
  variables on `:root` (`--fl-text-<s>`, `-weight`, `-leading`, `-tracking`, `-family`, `-style`, `-case`), the values of
  other breakpoints in `@media (width >= …)` blocks (from controls/breakpoints.php), and one `@utility fl-text-<s>` with
  today's type-scale.css body. `textSize` remains for overrides only: another style's size
  (`[font-size:var(--fl-text-<style>)]`), a per-breakpoint token, an exact value. Per-mode line height and letter spacing
  keep their tokens.
- **Gone**: `ts-*`, `[font-size:var(--fl-text-font-size-…)]`, `--fl-c-*`. resources/css/type-scale.css keeps its
  `@property` rules and `.fl-plugin-leading`.
- **Two outputs**: `BrandCss::build()` (Tailwind input, `_fl-brand.css`) and `BrandCss::rootCss()` (plain CSS: `:root`,
  `@media`, `@font-face`, marks) for the docs previews (site `modules/docs/Previews.php`), the editor's variables and
  Verify.
- **Registry**: `TokenSets::fromBrand($model)` replaces `withBrandExtras()` and `withFigma()`; DisplayBuilder labels
  tokens by the Brand's names, provenance `design` for bound ones. Regenerated: schemas/controls.json,
  tests/fixtures/compile-vocabulary.json, the editor's parity fixtures.
- **Override order**: Tailwind v4 sorts utilities by their first property; an arbitrary `[font-size:…]` sorts after
  `fl-text-*` (which starts with `font-family`) and wins. A compile test pins it.
- **Site**: `src/css/app.css` (and the starter's) sets the body from the `body-md` style; `forms/FormieTheme.php` reads
  `--fl-text-body-md-family`.

## 4. The minimum contract (`brand/BrandNames.php`)

The library's presets need: colours `primary-50…900` and `neutral-50…900` (`secondary-*` optional), the 8 text styles
(`display`, `h1`, `h2`, `h3`, `body-lg`, `body-md`, `body-sm`, `caption`), spacing `base`, `xs…2xl`, radius `sm`, `md`,
`lg`, `full`, and the layout. These names cannot be deleted. A file that lacks one leaves the Brand's value;
`figma/foundations` lists «library names this file does not fill» and partial scales.

Reserved names (a registry value of the group the token feeds, `ink-*`, `gradient`): a file's `white`, `black` or radius
`none` at that keyword's exact value is the keyword; any other value is a foundations error, «rename it in Figma».

Since phase 6 the spacing and radius tokens feed the registry too, so a spacing may not be named as a spacing value the
controls offer of their own (a whole number, `px`, `section`, `auto`, `26px`: `BrandNames::reservedSpacing()`) nor a
radius `none` (`RESERVED_RADIUS`): the validator refuses them, a Figma load refuses them and a file's spacing `base` (the
base unit, which no control draws), «rename it in Figma». A Brand stored before phase 6 with such a name keeps
working: `TokenSets::fromBrand()` leaves the name out; rename it through a Brand file (`brand/save`, edit,
`brand/load`) before the next save. A radius `xl`, `2xl` or `3xl` is no reserved name: it takes the place of the
registry's fixed radius of that name (`BrandNames::YIELDING_RADIUS`), and removing it gives the fixed one back.

## 5. Loading Figma as a merge (`brand/FoundationsMerge.php`, pure)

`rows(brand, figmaNow)` gives one row per field (`<kind>:<slug>[.<field>[.<bp>]]`), `apply(brand, figmaNow, choices)`
writes the choices, `baseline(brand)` rebuilds the file's view from the bindings. The export is read with
`FigmaFoundations::fromExport()` behind `brand/FoundationsExport::read()` (the fingerprint check, shared by the console
and the CP).

| Status | Rule | Default |
|---|---|---|
| new | in Figma, not in the Brand | take Figma |
| changed in Figma | Figma ≠ base, Brand = base | take Figma |
| changed in the Brand | Figma = base, Brand ≠ base | keep the Brand |
| both | all three differ, or a token of the Brand's own (unbound) the file names at another value | must be chosen |
| removed in Figma | bound, absent from the file | keep (the token becomes the Brand's own) |
| same | | hidden |

Applying sets `base` to Figma's value on every bound token and writes `source`. Removing a token presets or content still
use is refused (`Brand::tokenUsers`, `markUsers`). A rename in Figma reads as one removed and one new row.

- **Console**: `figma/foundations [--file] [--dry-run] [--take=<keys|prefix|all>] [--keep=…] [--drop=…] [--json]`
  prints the table and the unfilled library names; an unchosen «both» row refuses (DATAERR) and writes nothing.
- **CP**: a fourth Brand page tab, «Figma»: the source, the state of `fields-library/figma/foundations.json`, the table
  with Take Figma / Keep Brand (Keep / Remove for removed rows) and Apply. `GET` and `POST api/brand/figma`; the POST
  carries `expectedVersion` and the export's fingerprint, either stale answers 409. The Imports file page links to it.

## 6. Importer, Verify and the import line

- **Translate** reads its declarations from `FoundationsMerge::baseline()`; colours are `<slug>`; a text writes
  `textStyle` only, and a per-breakpoint size, line height or letter spacing token only where a version's Font Size
  mode differs from the one the style applies there. `translate.color.mode` compares against the baseline.
- **Inactive imports**: `contract.foundations` and «Brand not active» read `Brand::sourceFileKey()`; the meaning is
  unchanged.
- **Verify renders under the Brand's Figma values** (`rootCss(baseline)`): `figma/render` writes `verify/brand.css`,
  the CP's «Check automatically» previews with `?brand=figma`. A token edited in the Brand is therefore never an import
  problem; `figma/check` and the review page list «Brand edits» (token, Figma → Brand) as notes.
- **Goldens and bench**: the importer's goldens are regenerated with a script proving the diff is the rename map only;
  `bin/figma-bench` stays equal or better on every row, in Chromium at every phase and in all three engines at the end.

## 7. Migrations

Each writes the Brand only while the files' schema is below its own (`ConfigRewrite::pending()`), refuses its
`safeDown()`, and is preceded by a snapshot.

- **2.15.0 `fl_brand_v2`** (`m261117_001800_fl_brand_v2`): the Brand moves to schema 2; the Figma section is kept
  unchanged at `figma`; presets are not touched.
- **2.16.0 `fl_brand_tokens`**: the `figma` section is merged as a first load with the default choices, every row printed; then
  `ConfigRewrite` runs `presets/BrandTokensUpgrade` (in `SettingsUpgrades`, with an `UpgradeContext` built from the
  Brand): `c-<slug>` → `<slug>`, `--fl-c-` → `--fl-` in custom values and `extra`, a library `textSize` style moves to
  `textStyle`, a `textStyle` with its own size drops the `textSize`, a style with another style's size keeps it as
  `textSize: <that style>`, per-breakpoint tokens the style already applies are dropped; anything unmapped is reported
  and the preset kept as it was. `components/upgrade [<handle>] [--dry-run]` applies `SettingsUpgrades` to a site's
  package files.
- **Brand files**: `fields-library-brand@2`; `@1` files are read through `BrandUpgrade`; the frozen
  `tests/fixtures/figma/brands/*.json` stay `@1` as reader fixtures.
- **Replay**: `bin/upgrade-replay` with the 2.14.0 dump before the phase closes.

## 8. Phases and their gates

| Phase | Scope | Gate |
|---|---|---|
| 0 | Restore point (a database backup, tag `pre-unified-brand`), baselines (bench in three engines, figma-verify of the Home's imports, look-diff), this record | backup restored into a scratch database and checked; baselines stored |
| 1 | Schema 2 (2.15.0): model, upgrade, validator, contract, `TextStyles`, `rootCss`, `TokenSets::fromBrand`, letter spacing per style and «apply to all» on the page, Brand files `@2` | goldens v2 and importer goldens byte-identical; bench equal (Chromium); look-diff: 0 pixel and 0 computed-style differences on fields-library-web and the fixture site; upgrade replay; E-brand, E-write-brand, V-readonly-ui |
| 2 | Figma poured in (2.16.0): merge, console, preset upgrade, `components/upgrade`, Translate names, inactive imports from `source` | goldens v2 identical; importer goldens differ by renames only; bench equal; fields-library-web Home 0 pixel and equal styles; posts and library blocks change as decided, recorded; a second load gives only `same` rows; one test per status |
| 3 | Verify and the line under the Brand's Figma values, Brand edits as notes | after editing `primary-500` and `h1`'s letter spacing, figma-verify and the CP check still pass and `figma/check` lists the edits; bench equal |
| 4 | The Figma look on fields-library-web: posts, rich text, Formie, library blocks; the owner's review | look-diff before/after reviewed by the owner; H-a11y-site and the contrast card with no new finding |
| 5 | The complete Brand page, the «Figma» tab and its API, the Imports link | `css.ts` equal to `rootCss()` for the default, site and fixture Brands; store tests; E-brand, E-write-brand (save, apply to all, a «both» row), V-readonly-ui, H-a11y-cp |
| 6 | Imports reference the Brand's spacing and radius tokens | goldens with spacing as tokens; bench equal; editing spacing `lg` moves an import |

Close: the bench in Chromium, Firefox and WebKit against phase 0's baselines; the read-only Playwright suite; the user
guide (docs/guide/brand/*, docs/guide/figma/*), CHANGELOG, the site's CLAUDE.md, the roadmap.

## 9. Commands

```bash
./vendor/bin/pest --parallel                 # host, plugin root
./vendor/bin/phpstan analyse                 # «[OK] No errors»
ddev exec --dir /var/www/html/plugins/fields-library npx vitest run
ddev exec --dir /var/www/html/plugins/fields-library npm run typecheck
ddev exec --dir /var/www/html/plugins/fields-library npm run build:editor
bin/figma-bench [--engine=firefox|webkit]    # host; compare with the phase 0 baselines, --save only on purpose
FL_UPDATE_GOLDENS=1 ./vendor/bin/pest tests/Render/GoldenTest.php tests/Figma/GoldenTest.php
node tests/e2e/scripts/look-diff.mjs capture|compare …    # host, Node 26
```

## 10. Boundaries

- **Always**: a branch per phase in both repositories; a snapshot before any database or Project Config write; tests
  before each commit; the phase's gate measured and shown before it closes.
- **Ask first**: any restore of a snapshot (the owner may be editing in the CP); a bench row that gets worse; a visible
  change outside phase 4.
- **Never**: hand-edit Project Config YAML or generated files; `--save` the bench to hide a regression; push without
  «sube».

## 11. Not built

Detecting a rename in Figma by id; colour modes and themes; writing Brand edits back to Figma; re-importing
automatically after a merge; a free-form gradient editor.

## 12. Open decisions (known now)

1. Phase 4: the file's `body-md` 13 px, `body-sm` 12 and `caption` 10 become the library's sizes. **Decided (owner,
   2026-11-18):** phase 4 raises them in the Brand (16/14/13), shown as «changed in the Brand» by the comparison.
   **Built** in phase 4, on fields-library-web.
2. Phase 2: the first load applies its default choices; on fields-library-web that replaces the owner's letter spacing 0 with the
   file's per-style values (set again with «apply to all») and sets radius sm/md/lg from 0 to 4/8/12. The list is shown
   to the owner before the phase closes. **Shown 2026-11-18** with the phase's close (the first-load table).
3. **Decided (owner, 2026-11-18):** until phase 5, a colour group's colour on the Brand page generates its ten stops again,
   a Figma file's designed stops included; phase 5's page edits a stop the file gave as a stop.
4. **Decided (owner, 2026-11-18):** the kit page's weight limits rise by the rule with the text styles' utilities
   (`PERFORMANCE.md`), and an inline submit lines up with its field under any Brand (roadmap `e2e-form-row-brand`).
