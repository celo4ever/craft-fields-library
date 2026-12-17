# P4 · Brand v2 (agent E)

Normative for Brand in P4. Sources: P4-CONTRACTS §8, EI E96–E111 and Q25–Q27, FI §1.8, BR1–BR4, REG9, PV9.
Read on 2026-10-15, plugin branch `v2` at `aaa84cd`. Measured values come from read-only `ddev mysql` queries and
`config/project/` on that date.

## 1. The v1 Brand

### 1.1 Tables
| Table | Shape | Rows |
|---|---|---|
| `fieldslibrary_brand` | 38 columns: `id`, `uid`, `dateCreated`, `dateUpdated`; colours `color_primary`, `color_primary_role`, `use_secondary_accent`, `color_secondary`, `color_secondary_role`, `color_neutral`; gradient `gradient_enabled`, `gradient_from`, `gradient_to` (role tokens `primary`/`secondary`); fonts `font_{principal,secondary}`, `font_*_tracking`, `font_*_source` (`google`/`link`/`upload`), `font_*_url`, `font{Principal,Secondary}AssetId`, `use_secondary_font`; `type_roles` (JSON text, 8 slots `{slot, size, weight, lineHeight, family: principal\|secundaria}`); `spacing_{base,xs,sm,md,lg,xl,2xl}`; `layout_section_{py,px}`; `radius_{sm,md,lg,full}` | 1 (uid `92c1fac0-…`) |
| `fieldslibrary_brand_color` | `id`, `name`, `slug` (unique), `hex`, `sort_order`, dates, `uid` | 0 |

### 1.2 Project Config
- **`fieldsLibrary.presets.brand.<uid>`**: every brand column except `id`, `uid`, `dateCreated` and `dateUpdated`; the two font asset columns hold the asset **uid** (`PresetConfigSync::toConfigData()`). The key comes from `BrandModuleType::getProjectConfigKey()`.
- **`fieldsLibrary.brandColors.<uid>`**: `{name, hex, slug, sort_order}`, one entry per extra colour.
- **Handlers** (`BaseFields.php:211-263`):
  - `registerProjectConfigListeners()` syncs `presets.brand.{uid}` into `fieldslibrary_brand` through `PresetConfigSync::apply()/remove()` (asset uid → id);
  - `registerBrandListeners()` syncs `brandColors.{uid}` into `fieldslibrary_brand_color`, then, on add, update or remove of either path, reads the brand **row** and calls `BrandCssGenerator::generate()`.
- **Writers:** v1 `MainController::actionSave('brand')` saves the row, then sets the brand path, then `saveExtraColors()` sets or removes colour paths (no read-only check, FI §1.8); migration `m260905_000162` captured the existing row; the seeder inserts the row directly, without Project Config (`SeederActionsController::seedBrand()`, uid `StableUid::forPreset('brand', 'default')`).
- **Measured:** the one Project Config entry equals the table row field by field; there are no colour rows and no colour entries.

### 1.3 CSS
`helpers/BrandCssGenerator::generate($row)` writes `@root/src/css/_fl-brand.css`:
1. a header comment **with a timestamp** (so the file is not deterministic);
2. `@font-face` for each role whose source is `upload` (asset URL, format from the extension, weights `100 900`, `font-display: swap`);
3. `:root {` with, in order: colour scales (primary, secondary only when `use_secondary_accent`, neutral, extras by `sort_order, id`), `--fl-gradient` (only when enabled and both roles active, as `var(--fl-<role>-500)`), `--fl-font-<role>` and `-tracking` (secondary only when `use_secondary_font`), the type scale (`--fl-text-<slot>`, `-weight`, `-leading`, `-family`), spacing, layout (`--fl-section-py/px`), radius.

`helpers/ColorScaleGenerator` makes **7 stops**: 50/100/200/400 tints (0.95/0.88/0.75/0.35), 500 the base, 600/800 shades (0.15/0.40). The registry offers `primary-300` and `neutral-300` (`TokenSets::defaults()`), which therefore resolve to nothing (REG9). The site imports the file in `src/css/app.css:2`, so production needs a build after a change (Q26).

### 1.4 Readers
| Reader | Reads | Used for |
|---|---|---|
| `FieldsLibraryVariable::getBrand()` | the row plus `extraColors` | `templates/_layout.twig:22` and `preview/frame.twig:22`, font `<link>` tags |
| `controls/CraftTokenSets::current()` | colour slugs from `fieldslibrary_brand_color` | the registry: `{slug}-50`, `{slug}-500` text colours, `{slug}-500` background (changes `Registry::hash()`) |
| `render/editor/BrandVars::current()` | `_fl-brand.css` (parsed) and the row (fonts) | the editor bootstrap `brand.vars` and `brand.fonts` |
| `MainController::brandColorVars()/brandTokens()` | the row | v1 editor swatches and autocomplete |
| `PreviewController::brandCss()` | `_fl-brand.css` | inlined in the preview frame |

### 1.5 The v1 page
`templates/brand-edit.twig` (1786 lines), route `fields-library/brand/edit` → `MainController::actionEditBrand()` (404 without a row), saved as a v1 form post to `module/brand/<id>/save`. Behaviours E96–E110: tabs Colours / Typography / Spacing with per-tab preview cards; primary accent (colour, 7-chip scale, role); secondary accent behind a lightswitch; neutral; extra colours (add "Color N" grey, remove, name required); gradient (from/to among the active accents, preview bar); colour audit; fonts (Google list of 6 + Custom, link, upload, letter spacing); 8-slot type scale (weights 300–700 plus an unknown stored weight); typography audit; base unit with Recalculate (×1/2/4/8/16/32, unit kept), scale with proportional bars, section padding, radius, spacing audit; live preview (scale bars, CSS snippets, specimen, ruler); dirty indicator with `beforeunload`. Defects: Q25 (Recalculate is not dirty; dirty cleared on the Save click), Q27 (secondary scale previewed while off), no read-only mode, no Cmd/Ctrl+S, Spanish `secundaria` in the UI.

## 2. Decision: keep the v1 Project Config paths

The rule of P4-CONTRACTS §8.2 applies: **the v1 Project Config paths already hold every Brand value** (§1.2, measured). So:
- **Storage** stays `fieldsLibrary.presets.brand.<uid>` (one entry) plus `fieldsLibrary.brandColors.<uid>`, in the v1 shape. **No migration** is needed; `m261015_000200_fl_brand_v2` is not written.
- **Reads** come from Project Config only. Nothing in v2 reads `fieldslibrary_brand` or `fieldslibrary_brand_color` any more; the v1 handlers keep syncing those tables (untouched) until P5 deletes them.
- **Which entry:** the single entry under `presets.brand`; if several exist, the lowest uid. With none (a fresh install where the seeder inserted the row without Project Config), the service returns the **seeder defaults**, which is what that row holds, and the first save writes the entry under `StableUid::forPreset('brand', 'default')`, the seeded row's uid.
- **P5 note:** when P5 removes the v1 preset paths, it must keep `fieldsLibrary.presets.brand` and `fieldsLibrary.brandColors` (or move them in one migration), and drop the v1 table handlers.
- **P5 note (2026-10-16): what P5 did.** P5 removed no v1 preset path, so the note above did not apply.
  - **Kept.** Under the owner rule (answer Q7), `fieldslibrary_brand`, `fieldslibrary_brand_color` and their table handlers stay, because the AI workflows use them (`P5-INVENTORY.md` D2): the seeder (`seedBrand()`), `audit-actions/save-integrity` and the Ilumnia migration `m261012_000171`. The storage above is unchanged.
  - **Fresh install.** A fresh install is v2 only (answer Q8), so it has neither table. `PresetConfigSync::apply()` and `remove()` then return early, and a Brand save still writes Project Config and the CSS (`P5-INSTALL.md` §7, request 3, applied in wave 1).
  - **Defaults.** Such a site has no seeder row either. Until the first save, the Brand is `BrandModel::seederEntry()`.
- **P6 note (2026-10-16).** P6 moved the Brand to `fieldsLibrary.brand`, one map that includes the extra colours, with its own Project Config handler (`Brand::registerConfigHandlers()`), and dropped `fieldslibrary_brand`, `fieldslibrary_brand_color`, `fieldsLibrary.presets.brand` and `fieldsLibrary.brandColors` (`m261016_000200_fl_purge_v1`, `P6-PURGE.md`). With nothing stored, the Brand is `BrandModel::defaults()`. The storage described above is history.

## 3. The v2 model (API shape)

The service maps the v1 shape to this model and back; the API, the CSS and the page only see the model.

```json
{
  "uid": "92c1fac0-365f-4c91-ac16-7eb25d5f64a6",
  "colors": {
    "primary":   {"hex": "#4000ff", "role": "Acento estructurals"},
    "secondary": {"enabled": true, "hex": "#000000", "role": "Acento cálido — materiales"},
    "neutral":   {"hex": "#8a8478"},
    "extra":     [{"uid": "…", "name": "Sand", "slug": "sand", "hex": "#d8c3a5"}]
  },
  "gradient": {"enabled": false, "from": "primary", "to": "primary"},
  "fonts": {
    "principal": {"family": "Manrope", "source": "link", "url": "https://fonts.googleapis.com/css2?…", "assetUid": null, "tracking": "-0.01em",
                  "fallback": {"local": "Arial", "sizeAdjust": 103.19, "ascent": 103.31, "descent": 29.07, "lineGap": 0}},
    "secondary": {"enabled": false, "family": "Playfair Display", "source": "google", "url": "", "assetUid": null, "tracking": "0em", "fallback": null}
  },
  "typeScale": [{"slot": "display", "size": 105, "weight": 500, "lineHeight": 1.1, "family": "secondary"}, "… 8 slots in fixed order"],
  "spacing": {"base": "4px", "xs": "4px", "sm": "8px", "md": "16px", "lg": "32px", "xl": "80px", "2xl": "160px"},
  "layout": {"sectionPy": "120px", "sectionPx": "24px", "sectionMax": "1280px"},
  "radius": {"sm": "0px", "md": "0px", "lg": "0px", "full": "9999px"},
  "marks": [{"uid": "…", "name": "Highlight", "slug": "highlight", "color": "primary-600", "weight": 600, "italic": false, "font": null, "decoration": null, "case": null}],
  "timing": {"fast": 120, "base": 220, "slow": 450, "page": 300, "easeOut": "cubic-bezier(0.22, 1, 0.36, 1)", "easeInOut": "cubic-bezier(0.65, 0, 0.35, 1)", "stagger": 60, "staggerSpan": 400},
  "pageTransition": false
}
```

- `typeScale[].family` is `principal|secondary`; the stored v1 value `secundaria` maps to `secondary` and back (no Spanish in the UI, Q22).
- `colors.extra[].slug` is assigned by the server: kept for an existing uid (it is baked into preset classes), made unique for a new row (`slugify(name)`, then `-2`, `-3`…; never `primary`, `secondary`, `neutral`). The client sends `uid: null` for a new colour.
- Font input may carry `assetId` (what Craft's element selector returns); the server turns it into `assetUid`.

### 3.1 Validation (POST, errors block the save)
| Field | Rule | Code |
|---|---|---|
| colour hex (primary, secondary, neutral, extra) | `#rrggbb` or `rrggbb`, stored lowercase with `#` | `invalid_value` |
| roles, extra names, family names, URLs | strings ≤ 255 (the v1 columns) | `invalid_value` |
| extra name | required | `required` |
| gradient from/to | `primary` or `secondary` | `invalid_value` |
| font source | `google`, `link`, `upload` | `invalid_value` |
| font family | required for the principal font and for an enabled secondary font; letters, digits, space, `.`, `_`, `-` (it is written inside CSS quotes and URLs) | `required`, `invalid_value` |
| link URL | required for `link`; `http(s)://` with no quotes, spaces or `<>` | `required`, `invalid_value` |
| asset | a uid (or an `assetId` that resolves) | `invalid_value` |
| tracking | empty, `normal`, `0`, or a number with `em`, `rem` or `px` | `invalid_value` |
| typeScale | exactly the 8 slots; size 1–400; weight 100–900 in steps of 100; line height 0.5–4; family `principal`/`secondary` | `invalid_value` |
| spacing, layout, radius | required; `0` or a number with `px`, `rem`, `em` or `%` (the v1 audit's CSS length); the layout's `sectionMax` (the content width, 2026-11-10) above 0 | `required`, `invalid_value` |
| timing (B5a, `docs/specs/MOTION.md` › Timing) | an object; each duration (`fast`, `base`, `slow`, `page`, `stagger`, `staggerSpan`) a whole number of ms, 0–5000; each curve (`easeOut`, `easeInOut`) `linear`, `ease`, `ease-in`, `ease-out`, `ease-in-out` or a `cubic-bezier()` whose x values lie in 0–1; a token left out takes its default. Project Config stores only the tokens that differ from the defaults | `invalid_type`, `invalid_value` |
| pageTransition (#369 1A, `docs/specs/MOTION.md` › Page transitions) | `true` or `false`; none posted is `false`. Project Config stores it only when `true` | `invalid_type` |

The design audits (colour, typography, spacing, E103/E106/E107) stay **advisory** and run in the page (TS twin of the v1 rules, same messages).

**Contrast (2026-10-29, `A11Y.md` §4).** Also advisory: the texts the draft would put below WCAG AA, measured with axe-core's `color-contrast` rule on the presets rendered with the draft. The Colours tab checks every preset whose Brand is active on demand, and the component preview measures the shown preset after every change.

**Warnings (never block):** `extra_color_in_use` when any of a removed extra colour's ten stops (`{slug}-50` to `{slug}-900`) is still used by a v2 preset (FI risk 7: those presets stop validating), `font_file_missing` for an upload font without a file.

### 3.2 Version
`version` = sha1 of the canonical stored model. `POST` accepts `expectedVersion`; a mismatch answers 409 `version_conflict` with the current data, writing nothing.

## 4. Colour scale (REG9, BR2)
Stops 50, 100, 200, **300**, 400, 500, 600, **700**, 800, **900**: the 7 v1 stops keep their exact values; 300 is a 0.55 tint, 700 a 0.275 shade, 900 a 0.55 shade. They are generated for every active scale: primary, secondary (only while enabled, as in v1; Q27), neutral and every extra colour. So every `--fl-*` colour token the registry offers exists, including `primary-300` and `neutral-300`; `secondary-*` tokens resolve only while the secondary accent is on, as in v1. PHP `brand\ColorScale` and TS `brand/scale.ts` are twins, tested against the same expected values.

## 5. CSS (`brand\BrandCss`)
Same structure and order as v1 §1.3, with the 10 stops, built from the model and written by:
- **`craft fields-library/brand/export [--out=<path>] [--dry-run]`**, from Project Config, deterministic (the header has no timestamp; the same config gives the same bytes). The site build runs it before `css/export` (orchestrator, `package.json`).
- **A save** through the service (any environment that allows admin changes, i.e. dev), so Vite picks it up.
- **The Project Config handlers** on apply (snippet in the report), as v1 does.
- v1 `BrandCssGenerator::generate()` delegates to the export, and `ColorScaleGenerator::generate()` to `ColorScale`, so the v1 page and handlers write the same file until wave 3.

Since plugin schema 2.13.0 (2026-11-13) each slot also writes `--fl-text-<slot>-tracking`, its font's letter spacing (`normal` when the font has none), and the type scale reaches the presets: a Brand text size compiles to `fl-text-<slot>`, a utility of the plugin's `resources/css/type-scale.css` (imported through `_fl-sources.css`) that applies the slot's size, weight, line height, family and letter spacing; a weight, line height or letter spacing the element sets itself wins through Tailwind's `--tw-*` variables, as Tailwind's own `text-*` does, and a Figma text style (`ts-*`, which sets no size) sorts after it. Figma sizes stay sizes only (`figmaText`, `[font-size:var(--fl-text-<token>)]`). The headings' defaults became 700 and 1.25, the bold and tight the shipped titles set themselves until then; `m261113_001600_fl_type_scale` gives a stored heading still at the old 600 and 1.1 the new values, and the shipped presets dropped each weight and line height equal to their style's. The letter spacing is the slot's font's in the slot's own size, where every text used to inherit the body's in px (owner, 2026-11-13). A Figma text style (`ts-*`) and the Figma per-mode line heights and letter spacings (`leading-(--fl-leading-…)`, `tracking-(--fl-tracking-…)`) set the same variables, the family through `--fl-text-family`, so they win at every breakpoint too; `type-scale.css` registers the four variables as not inherited. A Figma size named as a slot (`body-md`) leaves the Brand styles and stays a size. A form's text parts keep the forms plugin's line height: Formie's adapter marks them `fl-plugin-leading`, whose line height reverts to Formie's layer (`docs/integrations/FORMS-PRESET-LOOK.md` §3).

Against today's file the export only **adds** lines (`-300`, `-700`, `-900` per scale) and drops the timestamp. One v1 quirk is not kept: v1 wrote the `@font-face` of an uploaded secondary font even while the secondary font was off; v2 writes it only for active fonts, as it does for the font tags.

## 6. Fonts (BR4)
**Fallbacks (2026-10-29).** Every Brand font has a fallback: a system font sized to its metrics with `size-adjust` and the `ascent-override`, `descent-override` and `line-gap-override` descriptors. A text drawn before the font arrives (`display=swap`) takes the room the font will, so nothing moves when it swaps in. It is the method web.dev recommends ("Improved font fallbacks"), as `next/font` and Fontaine apply it.

- **The system font.** Arial, or Times New Roman for a serif and Courier New for a monospace family.
- **The formula** (`FontFallback::forMetrics()`). `size-adjust` is the ratio of the two fonts' average widths per em, weighted by how often each character occurs in latin text. Each override is the font's metric over its em once adjusted.
- **Where the metrics come from:**
  - **A Google family, and every Figma text style's family:** `src/brand/font-metrics.json`, the metrics of 1,969 families from `@capsizecss/metrics`, the data `next/font` and Fontaine use. `scripts/build-font-metrics.mjs` writes it, and with `--check` the CI checks it.
  - **A link or upload font:** the Brand page measures it when it saves (`brand/fontMetrics.ts`). It loads the font, reads the ascent and descent the browser lays lines out with, and the average width with Capsize's weights, and stores the result as the role's `fallback`. A browser exposes no line gap, so it is 0. A font that does not load within 3 s goes without, and a measured value out of range is dropped, never refused (`FontFallback::normalize()`).
- **What the CSS holds.** `BrandCss::build()` writes one `@font-face` fallback per family the Brand uses, after the uploaded fonts' faces. Every font stack, in `BrandCss`, its TS twin and the Figma text style utilities, is `'<family>', '<family> Fallback', sans-serif`; a browser skips the fallback face where the Brand has none.
- **The evidence.** `/area` at 1280 px: CLS 0.143 to 0.177 before, 0 after, the pages pixel-identical once the fonts have loaded. A linked Lobster, measured on save, lands within 5 points of Capsize's values (`E-write-brand`).

`fl.brandFonts()` returns the font `<link>` tags `_layout.twig` prints today: one `<link rel="stylesheet">` per `link`-source role, then, when any role uses Google, two preconnects and one combined Google Fonts css2 request (`wght@400;500;600;700`), then one request per family that a text style or a mark draws at another weight, those weights alone (`BrandFonts::extraWeights()`, 2026-12-04: a 200 lead drew at 400): Google refuses a whole request that asks a family for a weight it lacks, so that one may fail alone. Upload fonts need no tag (their `@font-face` is in the CSS). `frame.twig` uses it; the orchestrator swaps the `getBrand()` block of `_layout.twig` for `{{ fl.brandFonts() }}`. `BrandVars::current()` reads the same model (`vars`: the `:root` map; `fonts`: role, family, source, href).

**Optical size (2026-11-10).** A Google family with an optical size axis (`opsz`) is requested with its whole range at each weight, `family=DM+Sans:opsz,wght@9..40,400;9..40,500;…`, from `src/brand/font-axes.json`. That file holds the 28 such families Figma draws at their automatic optical size; Inter is left out, as Figma draws its own build static (Ilumnia's Intro holds a line fewer with the axis). `scripts/build-font-axes.mjs` writes it from Google's own metadata, refreshed on purpose and not checked in CI, since Google's list grows. `BrandFonts::googleFamily()` and its TS twin `googleFamily()` (`brand/css.ts`) build it.

- **Why:** Figma draws a variable font at its automatic optical size, and so does a browser that has the axis (`font-optical-sizing: auto`). Without the axis, Google serves the static instance at the axis's default (opsz 14), so a heading set in DM Sans runs wider than Figma draws it.
- **The evidence:** fields-library-web's Closing CTA, 49 px DM Sans in a 676 px box. Its second line is 744 px wide with the static instance, so it breaks into 3 lines, and 658 px with the axis, so it holds 2, as in Figma.

## 7. API and page
| Route | Action | Notes |
|---|---|---|
| `GET fields-library/api/brand` | `brand/get` | `{brand, version, canEdit, assets, marks}`; `assets` maps font asset uids to `{uid, title, filename, url}`; `marks` maps each text mark of the Figma foundations to `{name, css}`, a specimen's inline CSS with hex colours (docs/figma/TEXT-MARKS.md), which the Typography tab shows read-only |
| `POST fields-library/api/brand` | `brand/save` | body `{brand, expectedVersion?}`; same data as GET; 400 errors with paths `brand.…`; 403 `read_only`; 409 `version_conflict` |
| `GET fields-library/api/brand/file` | `brand/file` | the stored Brand as a Brand file (§9); allowed while read-only |
| `POST fields-library/api/brand/load` | `brand/load` | body `{file, dryRun?, expectedVersion?}`; `{changes, dryRun, …}` + the GET data; refused as a save is, and with `file.…` errors for a file that is no Brand file (§9) |
| `GET fields-library/brand-v2` | `brand/index` | the Vue page, until wave 3 switches `fields-library/brand` (and `fields-library/brand/edit`) to it |

`BrandController::cpUrlRules(bool $switched = false)` returns the rules; `true` gives the wave-3 set. Access needs `accessPlugin-fields-library`; writes need `allowAdminChanges`.

The page (`resources/editor/src/pages/brand`, `src/brand/**`) keeps E96–E110 with these changes: dirty = the draft differs from the last saved model (so Recalculate marks dirty, Q25), cleared only by a successful save; the preview lists only the active scales (Q27); read-only disables every control and hides Save; Cmd/Ctrl+S saves; a component preview frame (any preset) shows the unsaved `--fl-*` values and fonts live (PV9).

## 8. Files
| Concern | File |
|---|---|
| Model, mapping to the v1 shape | `src/brand/BrandModel.php` |
| Service (read, validate, write, export) | `src/brand/Brand.php`, `BrandValidator.php`, `BrandAssets.php`, `CraftBrandAssets.php` |
| Scale, CSS, fonts | `src/brand/ColorScale.php`, `BrandCss.php`, `BrandFonts.php` |
| CP page and API | `src/controllers/BrandController.php`, `src/templates/brand/index.twig` |
| Export | `src/console/controllers/BrandController.php` (`fields-library/brand/export`, `brand/save`, `brand/load`) |
| Brand file | `src/brand/BrandFile.php`, `Brand::file()`, `Brand::loadFile()`, `resources/editor/src/brand/components/BrandFiles.vue` |
| Readers switched to v2 | `src/controls/CraftTokenSets.php`, `src/render/editor/BrandVars.php`, `src/twig/FlHelper.php` (`brandFonts()`), `src/templates/preview/frame.twig` |
| v1 entry points delegating to v2 | `src/helpers/BrandCssGenerator.php` (`generate()`), `src/helpers/ColorScaleGenerator.php` |
| Page | `resources/editor/src/pages/brand/**`, `resources/editor/src/brand/**` |
| Tests | `tests/Brand/**` (with the shared fixtures), `resources/editor/tests/brand/**`, `tests/e2e/specs/E-brand.spec.ts`, `E-write-brand.spec.ts` |

## 9. Brand files (2026-10-23)

A Brand can be set aside in a file and loaded back, to move it between sites or to try another one. A test
campaign uses it: each design system it imports brings its own Brand, since the importer reads one Figma file's
foundations at a time (D11, `contract.foundations`).

- **The file** (`brand\BrandFile`, schema `fields-library-brand@1`): `{schema, savedAt, site, brand}`. `brand` is the
  whole Brand as Project Config stores it at `fieldsLibrary.brand` (`BrandModel::toConfig()`), its Figma foundations
  included, so a load gives back exactly the Brand that was saved.
- **Saving:** `craft fields-library/brand/save <file>`, the page's «Export» (a download named
  `brand-<site>-<date>.json`), or `GET api/brand/file`. Saving works while read-only.
- **Loading:** `craft fields-library/brand/load <file> [--dry-run]`, the page's «Import…» (it previews first, then
  «Load Brand»), or `POST api/brand/load`.
  - The file's Brand is validated as a save is, and further, since a file comes from outside and its names and
    values are written into the brand CSS (2026-10-27, SECURITY-REVIEW-2026-10.md F4):
    - **A kept extra colour's slug** must be kebab-case, not reserved and not another colour's (`colors.extra.<i>.slug`).
    - **Its Figma foundations** must be what an export of them gives (`FigmaFoundations::check()`, at `brand.figma`):
      - kebab slugs, unique per kind;
      - `#rrggbb(aa)` colours;
      - breakpoints `base`, `md`, `lg` or `xl`;
      - families of letters, digits, spaces, dots, underscores and hyphens;
      - each style's size naming a size;
      - an alphanumeric file key.

      `figma/foundations` checks an export the same way.
    - **A refused file writes nothing,** on a dry run too.
    - **The writer refuses too:** `BrandCss::build()` writes no section title, declaration or text style that could leave its place in the CSS (it throws), and the preview frame writes every `</` of the brand CSS as `<\/`.
  - The answer lists what it changes, part by part (`BrandFile::changes()`): colours (an extra one with its CSS
    name), gradient, fonts, type scale, spacing, layout, radius and the Figma foundations' file.
  - Without a dry run, it is written to Project Config in one write and the brand CSS is exported. The site's CSS
    build (`ddev npm run build`) then compiles it.
  - The file's extra colours keep their uids and slugs, which presets' tokens name, so a Brand brought back
    renders its presets as before.
- **Warnings:** a removed extra colour that presets use (`extra_color_in_use`), and Figma foundations tokens that
  presets use and the loaded Brand lacks (`figma_tokens_in_use`).
- **An import whose Brand is not active.** Its component's Figma file is not the one the Brand's foundations are of
  (`ImportCatalog::brandInactive()`: the lock's file against `brand.figma.source.fileKey`). It renders without its
  colours and texts: each node holding another Brand's token compiles to no classes, as the renderer does for an
  unknown value.
  - `css/export` reports it («Brand not active») instead of failing, so the build goes on.
  - Its manifest still loads under a Brand without Figma foundations, which has no `textStyle` group: the importer
    names that group optional (`+?textStyle`), as the library's style manifests do (`?textStyle`). Until 2026-10-29
    it named it required, and `css/export` and the Brand page failed on `area-nav` under the default Brand.
  - `presets/install` (and an import's migration, which installs its package's presets) reports its presets
    `inactive`, with the reason, instead of `invalid`: they wait for their Brand, nothing is written for them and the
    command does not fail (`PresetManager::install()`'s `$inactive`). Loading the Brand and installing again updates
    them.
  - The Imports table and the file's page mark it, with the way back (the Brand page).
  - Its preset editor opens with a notice. A save is refused, as for any value the registry does not have.
  - Loading the Brand of its file brings it back.
- **A preset built on a saved Brand** (`brand\SavedBrands`, 2026-10-23; one rule since 2026-12-16, roadmap #381).
  - **The rule.** A preset that is no import's but whose every failing value is a token of a Brand saved in
    `fields-library/brands/`, loaded from another Figma file than the active Brand's, waits for that Brand too.
    Examples: the style presets made from a design system's button and link sets, a detached import, or a package of
    the site's own built on that Brand.
    - A value no saved Brand has, and any other failure, stays an error.
    - The lock still defines an import, and a detached package still validates against the active Brand: it waits
      only for what a saved Brand holds.
  - **One rule, one place.** `SavedBrands::waiting()` asks the import's lock first, whatever failed, then the saved
    Brands' tokens; `Presets::brandWaiting()` wires it.
  - **Every place that meets a preset's failures asks it:**
    - `css/export` and the Brand page, on the stored presets' compile errors (`SafelistBuilder::build()`);
    - `presets/install`, and an import's migration, on the shipped files' validation errors
      (`PresetManager::install()`): each value the registry lacks comes from `ValidationOutcome::unknownValues()`,
      by error path, so the errors keep their `{path, code, message}` shape;
    - `components/validate`, which notes a waiting preset instead of counting it as a problem
      (`PackageValidator::waiting()`);
    - the preset editor's notice (`SafelistBuilder::waiting()`).
  - **Not this rule:** `figma/detach` asks whether the import's own Brand is active, a precondition of detaching from
    the lock's file, and keeps `ImportCatalog::brandInactive()`.

## 10. Text marks of the Brand's own (2026-11-12)

A text mark gives some words of a title the Brand's look (docs/figma/TEXT-MARKS.md): the editor selects them in an
inline text or a rich text and picks the mark from CKEditor's «Styles» menu, which wraps them in
`<span class="fl-mark-<slug>">`. A Brand mirroring a Figma file has the marks its foundations declare
(`figma.marks`, read-only here); a site without Figma defines its own on the Typography tab (`lib-text-marks`).

- **Model** (`brand\BrandMarks`): `marks: [{uid, name, slug, color, weight, italic, font, decoration, case}]`, stored
  at `fieldsLibrary.brand.marks` keyed by uid with `sortOrder` and only what a mark sets. `color` is null, `gradient`
  (the Brand's gradient) or `<scale>-<stop>`; `font` a font role; `decoration` and `case` as a Figma mark's. Unset
  (italic false) leaves that property as the text has it.
- **Validation** (errors at `marks.<i>.<field>`): a name; a colour stop of an active scale, or the gradient while it is
  drawn; weight 100–900 in steps of 100; an active font role; a known decoration and case; at least one property
  (`required` at `marks.<i>`). The slug is assigned as an extra colour's: kept for a stored uid, so a renamed mark
  keeps the class content holds; unique for a new one among every mark, the Figma foundations' included.
- **CSS:** `brand/export` writes one rule per mark after the Figma text styles, through the Brand's variables
  (`var(--fl-<scale>-<stop>)`, `var(--fl-gradient)` clipped to the text, `var(--fl-font-<role>)`), then the Figma
  marks. The CP's CKEditor fields draw them with hex colours and the fonts' families (`BrandMarks::editorCss()`).
- **Every mark** (`TextMarks::all()`): the Brand's own, then the Figma foundations'. The «Styles» menu, the inline
  text's purifier (`Attr.AllowedClasses`) and the CKEditor CSS read it.
- **Warnings and refusals:** removing a mark whose class a live element's content holds warns (`text_mark_in_use`,
  with the count) and saves; `figma/foundations` refuses foundations a mark of which has one of the Brand's marks'
  classes (`mark_conflict`), writing nothing.
- **Brand files** carry the marks with their uids and slugs, and `changes()` names the marks a file adds, removes and
  changes.
- **The page:** the Typography tab's «Text marks» card edits each mark, with a live specimen computed by the TS twin
  (`brand/css.ts` `markSpecimen()`, `brandMarksCss()`, held to `tests/Brand/fixtures/brand-marks.css`), and lists the
  Figma marks read-only under «From Figma».
- **Not measured:** the contrast check renders presets with sample text, so no marked word is measured, as no
  gradient is.
