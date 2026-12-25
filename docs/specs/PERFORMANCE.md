# Performance

Roadmap `hc-performance` (2026-10-29). The reference site's pages and the CP editor are measured against a budget, `tests/perf/budgets.json`, and the work that set it made the pages lighter, faster to draw and steadier. Every number here is from this site in DDEV, in dev mode, on the owner's host: production is faster, and the budget guards against regressions here.

## 1. The budget

| What | Measured by | Limit |
|---|---|---|
| A page's server time: the median of 5 warm requests, `responseStart − requestStart` | `tests/e2e/specs/P-performance.spec.ts` | measured ×1.5 (dev mode varies), never above 800 ms (web.dev's good TTFB) |
| A page's database statements: MySQL's `Questions` counter around one request, less the counter's own reads | the same | measured +10 % |
| A page's weight on load and scrolled to its end (lazy images), at 375 and 1280 px, cache off | the same | measured +10 % |
| LCP at 375 px on Lighthouse's mobile network and CPU (slow 4G: 150 ms, 1.6 Mbps; CPU ×4) | the same | 2.5 s (Core Web Vitals' good) |
| CLS at 375 px (the same emulation) and at 1280 px | the same | 0.1 (Core Web Vitals' good) |
| The editor ready (its preview frame `is-ready`) and its preview's server render, for a library preset and an imported one | the same | measured ×1.5 |
| What each CP page loads from the editor bundle: its entry, every chunk it imports and their CSS, gzipped | `resources/editor/tests/bundleBudget.test.ts` (Vitest, so the CI checks it on every push) | measured +10 % |
| Each file the editor build copies whole that a CP page loads (the preview's Tailwind compiler), gzipped | the same (`budgets.json` `fileGzipKb`) | measured +10 % |

- **Pages:** `/` on the dedicated E2E fixture site (`fields-library-e2e`, `tests/e2e/README.md`), since 2026-11-06 — fields-library-web itself carries no demo pages any more (`budgets.json`'s `e2eMigration` note). Its one page holds the menu/carousel/Tabs/forms kit the migrated specs need (`tests/e2e/scripts/seed-fixture-content.php`), not production content; §2's history below describes pages that existed on fields-library-web before that date and is kept as a record, not current state.
- **When it runs.** `P-performance` is read-only and runs in the daily Chromium pass, from inside `fields-library-e2e`'s own nested plugin checkout (`FL_E2E_BASE_URL`/`FL_E2E_SITE_ROOT` set, `tests/e2e/README.md`). It is Chromium only: Firefox and WebKit have no CDP to emulate a phone. Every run writes `perf/report.json` in its output folder (`test-results` in a daily run, a step's own folder in the release suite), each value beside its limit.
- **Changing a limit.** The limits are commitments, not a baseline: a limit changes by hand, in a commit that says why. `FL_PERF_MEASURE=1` runs the spec without its assertions, to measure from. Each change keeps its reason in `budgets.json`'s notes, the editor preview's of 2026-12-10 among them: more than half of its server render is Twig's globals, SEOmatic's and Craft's global sets', which every template render builds first, so a site with SEOmatic pays them in every preview.

## 2. Before and after

| Page | Statements | Server | Weight at 375 px | Weight at 1280 px, on load | LCP at 375 px | CLS at 375 px |
|---|---|---|---|---|---|---|
| `/` | 91 → 81 | 89 → 96 ms | 74 → 72 KB | 73 → 71 KB | 0.52 → 0.55 s | 0.483 → 0 |
| `/engine` (8 sections) | 266 → 230 | 207 → 169 ms | 331 → 201 KB | 331 → 301 KB | 2.03 → 1.45 s | 0.614 → 0.001 |
| `/fl-showcase` (32 sections) | 1,464 → 664 | 868 → 416 ms | 3,236 → 287 KB | 3,236 → 1,057 KB | 17.0 → 1.36 s | 0.774 → 0.003 |
| `/area` (9 sections) | 108 → 144 | 138 → 136 ms | 3,664 → 207 KB | 3,664 → 1,097 KB | 11.9 → 1.40 s | 1.003 → 0.003 |

- **The editor:** ready in 370 ms (a library preset) and 405 ms (an import); its preview renders on the server in 89 and 119 ms. No change was needed.
- **The editor bundle,** gzipped: the editor page 122 KB, the index 69 KB, Brand 57 KB, the picker 34 KB, the frame 9 KB.
- **The site's own CSS and JS:** 12 KB and 16 KB gzipped.
- **The pages look as they did.** `/area`, `/engine` and `/fl-showcase` at 375, 800 and 1280 px, before and after: the same height at every width (`/fl-showcase` 1 px at 375), no band shifted, and 0.003 % to 0.86 % of pixels differing, all inside photos, which are now WebP at the candidate the width needs.
- **`/area` costs 36 more statements:** one per image, to load its transforms (§4). Every other page costs fewer.

## 3. Database statements

**The finding.** A library module cost 20 to 45 statements, an import about 2. `/fl-showcase`, 32 sections of library modules, made 1,421 in a console render.

**The cause: Craft 5.11's batch read of ContentBlocks.** When an element of a query result reads a ContentBlock field, Craft reads that field for every element of the result in one statement (`fields\ContentBlock::normalizeValue()`, by owner id). It builds each block it reads that way before giving it its owner. A block's field layout is its owner's, so each block looks its owner up while it is built: six statements a block (the owner's type, an eager load of the primary owner, the owner itself). Read for one element alone, a block is built with its owner: one statement.

**The fix.** `SiteReader` reads a ContentBlock field for its element alone: it sets the element's query result aside while it reads that field, then restores it (`SiteReader::contentBlock()`). Every other field keeps Craft's lazy eager loading. On this site's pages the HTML is byte-identical, and the statements dropped: `/fl-showcase` 1,421 → 609, `/engine` 223 → 184, `/` and `/section` 48 → 37 (console renders). `/area` rose by 5: its blocks gained less from the batch, since they nest fewer ContentBlocks.

**Tried and measured, not kept.**
- **`eagerly()` on every field read.** It loads a field for all the elements of a result in one statement, but the nested elements it builds lack their owners the same way: 223 → 369 on `/engine`.
- **Giving each nested element the owner it was read from** (`setOwner()`): no change, since the elements that look up their owner are the ones Craft builds itself.

**One statement an element, not one a field (2026-10-30).** ContentBlocks nest: a section's or a module's titles hold four, chip, title, subtitle and description, and read one by one each cost its own statement, even when it was empty.
- **The finding.** Saving `/area`'s page created the blocks its sections lacked, and the page rose from 151 to 196 statements. The query log showed the blocks read one field at a time: 63 reads over 27 elements on `/area`, 103 over 50 on `/engine`.
- **The fix.** Before it reads a ContentBlock field, `SiteReader` loads the blocks of all of that element's ContentBlock fields in one query.
  - The query is built with the element as owner (`ContentBlock::find()->owner()`), so each block is built with it and none looks its owner up.
  - Each block is handed to Craft as its field's loaded value, under the key Craft's field reads (`content-block:<handle>`). A field with no block gets none, and Craft gives it as an empty block without a query.
  - Drafts, revisions, preview requests and unsaved elements keep Craft's own reading.
  - The key is not a public API, so `tests/Render/ContentBlockPreloadTest.php` pins it against the installed Craft.
- **The result.** The HTML is byte-identical, and the statements (warm requests, counted by hand) dropped:
  - `/engine` 229 → 176;
  - `/fl-showcase` 664 → 452;
  - `/area` 189 → 153;
  - `/` and `/section` stayed at 81.
- **The limits.** Queries were measured again (`P-performance`): `/` 88, `/engine` 183, `/fl-showcase` 459, `/area` 160. The limits follow the rule (+10 %): 97, 202, 505 and 176. `/` rose by SEOmatic's 7 statements a page; `/area` now reads the blocks a CP save gives every section.

**A forms plugin's form (2026-10-30).** The Form module renders a form of the site's forms plugin, and that form carries the plugin's own cost, which only the site's choice of fields changes (`docs/integrations/FORMIE-WITH-FIELDS-LIBRARY.md`).
- **Measured on `/fl-showcase`,** which gained two Form blocks with Formie's Contact form (names, email, phone, message, consent):
  - **statements:** 459 → 499, about 20 a form;
  - **weight at 375 px:** 316 → 577 KB on load. Formie's script, the modules it loads and its theme are about 78 KB (measured on `/area` the same day). Its Phone Number field adds about 207 KB of country list and number validation, loaded only where a form has that field.
- **The limits,** by the rule (+10 %): 549 statements; at 375 px 635 KB on load and 753 KB scrolled through; at 1280 px 1478 and 2049 KB.
- **LCP at 375 px** stays about 1.6 s alone, as on `/engine`. Formie's stylesheets go in the `<head>` and its script, a module, at the end. Under the read-only suite's parallel load it went over 2.5 s once in three runs (4.1 s): watched, not fixed.
- **A form inside an imported component** (`/area`'s footer with the Newsletter form, an email and Subscribe, placed with `figma/form`): measured with and without it in one sitting, 156 → 182 statements, +79 KB at every width and about +46 ms of server time. Its limits follow the rule: 201 statements; 316 and 358 KB at 375 px; 1,295 and 1,660 KB at 1280 px; and the server time takes the form's share ×1.5 (230 → 299 ms).
- **Server times that day** ran 1.5 to 2 times those measured on 2026-10-29 on every page, those without a change included (`/` 130 to 270 ms, `/engine` 250 to 390 ms, `/area` without its form 273 ms against 136), on a host with a load average near 5. They are no base for a limit, so the server-time limits stay as they were but `/area`'s form share.
- **Measured again on a calmer host (2026-11-02, load average 2 to 4, `FL_PERF_MEASURE=1`),** with the forms' presets styled (`docs/integrations/FORMS-PRESET-LOOK.md` §11): server time `/` 98 ms, `/engine` 165, `/fl-showcase` 422, `/area` 173; statements 89, 184, 499 and 191 (`/area`'s styled newsletter adds 9, its submit's button style among them); the editor ready in 406 ms (a library preset) and 448 ms (an import), its preview in 88 and 146 ms. Every value is within its limit, so the limits stay.
- **The library footer's newsletter (2026-11-02).** The Footer global picks Formie's Newsletter on the reference site, so every page with the library footer loads Formie: `/` 89 → 110 statements and 79 → 152 KB, `/engine` 184 → 205 statements and 222 → 281 KB at 375 px (332 → 381 KB at 1280); `/fl-showcase`, which already loaded Formie, 499 → 502, within its limits. The counts and weights of `/` and `/engine` follow the rule over the new measures (121 and 226 statements; 167 and 166 KB, 310 and 420 KB). Server times (`/` 110 ms, `/engine` 183), LCP (`/` 0.72 s at 375 px) and CLS (0) stay within their limits (`tests/perf/budgets.json` `footerForm`).
- **Pages without a form** pay one statement more with Formie installed (`/` 89, `/engine` 184 and `/area` 161, against 88, 183 and 160 measured the day before), and their weight is unchanged. Their limits stay as they are.

**The Tabs module (2026-11-03).** `/fl-showcase` gained one Section block per Tabs preset (`docs/specs/TABS.md`). Each block shows its open panel's photo; the closed panels' photos load lazily, when a visitor opens them. Measured with `FL_PERF_MEASURE=1`: 539 statements, at 375 px 583 KB on load and 717 KB scrolled through, at 1280 px 1339 and 2081 KB. The limits follow the rule (+10 %): 593 statements, 642 and 789 KB, 1474 and 2290 KB.
- **Not measured again: server time and LCP.** The host's load average was 7 to 8 (the editor's own windows), and every page's server time, unchanged ones included, read 50 to 65 % above its 2026-11-02 value; they are measured again on a calm host.

**The Brand's text styles (2026-11-18).** Since plugin schema 2.16.0 the Brand holds its Figma file's foundations (`BRAND-TOKENS.md`): the fixture site's Brand, loaded from Ilumnia's and Area's files, writes a utility and its constants for each of its text styles at every breakpoint and loads the fonts they use, and its library blocks draw with them.
- **Measured on `/fixture-kit`** (`FL_PERF_MEASURE=1`): 184.9 KB at 375 px and 183.7 KB at 1280 px, on load and scrolled through, about 6.9 KB over the limits of 178 and 177. Statements (135), server time (176 ms), LCP at 375 px (748 ms) and CLS (0) stay within theirs.
- **The limits,** raised by the owner by the rule (+10 %): 204 KB at 375 px and 203 KB at 1280 px (`budgets.json` `brandTokens`).

**The Imported grouping (2026-11-19).** The presets and imports pages' editor entry (`index`) lists what came from Figma apart: the index's Custom and Imported blocks, a style grid's «Imported · <file>» groups and a Figma file's Styles rows (`StyleRow`). It grew from 75.5 to 76.4 KB gzipped, over its limit of 76; the owner raised the limit by the rule (+10 %) to 84 KB (`budgets.json` `importedGroup`).

**The plugin's select (2026-11-25).** Every select of the CP's Vue pages became the plugin's own (`SelectMenu`, `P7-EDITOR-UX.md` §6f): a listbox of the editor's look with headings, a detail column and a search box. It sits in the chunk the pages share, about 3 KB gzipped on each page that loads it, measured on main and on the branch the way `bundleBudget.test.ts` counts (an entry, its CSS and the chunks it imports):
- the editor 132.5 → 135.2 KB, the Brand page 79.8 → 82.8 and the presets and imports pages (`index`) 80.8 → 84.0, over their limits of 135, 80 and 84; the preset picker 34.7 → 34.4 and the preview frame 12.5, unchanged;
- **the limits,** raised by the owner by the rule (+10 %): 149, 88 and 92 KB (`budgets.json` `selectMenu`).

**The Timeline on the kit page (2026-11-26).** `/fixture-kit` gained a Timeline block on its Alternating preset, four events (`TIMELINE.md`, S-timeline), and its database queries went from 153 to 158; the owner raised the page's budget to 158, since the page holds one more block (`budgets.json` `timeline`).

**The phone menu on the kit page (2026-12-17).** The fixture's header menu gained items, Home, «Services» with two links and Contact, so S-site can tab past the phone menu's last item (roadmap #426, `tests/e2e/scripts/seed-fixture-content.php`). Measured the same day on the same fixture, in two browser runs minutes apart, `/fixture-kit` read 166 database queries with the seed's three items and 163 with `fl_nav` emptied (between `db.sh snapshot` and `db.sh restore`); the owner raised the page's budget to 166 (`budgets.json` `phoneMenu`).

**The sticky runtime (2026-11-25).** The runtime gained `sticky.js`, which marks a sticky element while it sticks, and the nav's header offset (`STICKY.md`). The preview frame's entry, which bundles the runtime, went from 12.5 to 13.2 KB gzipped, over its limit of 13; the owner raised it by the rule (+10 %, rounded up) to 15 KB (`budgets.json` `sticky`). The site's own build carries the same code, about 0.7 KB.

**The cursor label (2026-12-17).** The runtime gained `cursor.js`, a label that follows the mouse over a carousel's viewport, saying it can be dragged (roadmap #369, `MOTION.md`). The preview frame's entry, which bundles the runtime, went from 18.55 to 19.13 KB gzipped, over its limit of 19; the owner raised it by the rule (+10 %, rounded up) to 22 KB (`budgets.json` `cursorLabel`).

**The preview's Tailwind compiler (2026-12-16).** The preset editor's preview compiles the classes of unsaved settings with Tailwind's browser build. Until 1.11.0 every preview frame loaded it from cdn.jsdelivr.net, so a preview had no preset looks offline, and each preview asked a third party for it (roadmap #382). The editor build now copies `@tailwindcss/browser`'s `dist/index.global.js`, unmodified, into the bundle as `assets/tailwindcss-browser.js` (`vite.editor.config.ts`), and the frame loads it from the control panel (`PreviewController::tailwindBrowserUrl()`). It is the file jsdelivr served, 73.9 KB gzipped, so a preview loads what it did; its limit, 82 KB by the rule, sits in `budgets.json`'s `fileGzipKb`, since the frame loads it on every preview and it is no page entry.

**The keyboard focus walk (2026-12-16).** «Check automatically» walks the keyboard focus through an import and checks each ring with the readers `figma-verify` uses (roadmap #398): `fidelity.js`'s `focusablesIn()`, `keyboardFocus()`, `ringIn()`, `cutIn()` and `compareRing()`, which the bundle left out while nothing called them. `fidelity.js` is one module the Brand page also loads, so it sits in a chunk the pages share. The presets and imports pages (`index`), where the check runs, went from 91.8 to 94.4 KB gzipped, over their limit of 92; the editor 150.3 → 152.8 and the Brand page 88.8 → 90.8, within theirs. The index's limit, raised by the rule (+10 %, rounded up) to 104 KB, waits for the owner's merge (`budgets.json` `focusWalk`).

**A prop read only where it shows (2026-11-23).** The 2.17.0 browser run measured `/fixture-kit` at 156 statements,
over its limit of 153: the footer's contact drew the Company's address since 2.17.0, and that footer hides its
contact, so the address was read and never drawn (one `SELECT`, and two `SHOW` statements in dev, without the schema
cache). The owner kept the limit and asked for the cause to go: a prop now names the nodes that draw it, and the site
does not read it while none of them shows (`P2-CONTRACTS.md` §1.2, `NodeClasses::shown()`).
- **Measured** (one warm request, counted in the general log, the same day and host): `/fixture-kit` 146 → 141 and
  no `addresses` statement; fields-library-web's Home 144 → 139; a post 65 and `/docs` 53, unchanged. `P-performance` passes
  at the limit of 153.
- **The pages look the same:** fields-library-web's Home, a post and `/docs` measure identical at 1280 and 390 px (every
  rendered element's box and computed type). The markup loses only elements a preset hides on every breakpoint, such
  as Footer › Split with image's logo `<img>`.

**What a library module still costs:** one statement per element that holds ContentBlocks (a section, its titles, its background, a module and its titles). That is its content model's cost, not the renderer's (`P5-CONTENT.md`).

**Also left:**
- **Presets:** one indexed lookup per distinct preset a page uses (`CachedPresets`), 50 on `/fl-showcase`, a few milliseconds.
- **Images:** one per image, its transform indexes (§4).

## 4. Images

The renderer delivers an image asset at the size and in the format its place in the page needs, and loads it when the page needs it. The decisions are PHP: `render/views/AssetView.php` (the widths and URLs), `render/SlotWidths.php` (the slot's `sizes`), `RenderEngine::imageLoading()` (the place) and `CraftCollaborators::imageTransforms()` (Craft's transforms). The image fragment, `_fragments/image.twig`, only prints them.

**Why.** An `<img>` printed the original file: no srcset, no lazy loading, no WebP. On the reference site's `/area` that was 3.5 MB of images, a 2.1 MB PNG hero among them, all fetched before the first paint.

**The ladder.** An image Craft transforms takes a `srcset` of Craft transforms at 480, 768, 1024, 1440, 1920, 2560, 2880 and 3840 px (`AssetView::WIDTHS`); 2880 and 3840 are a 1440 and a 1920 px slot on a 2× screen. An image takes the steps up to 0.9 of its own width, then its own width, capped at 3840 (`AssetView::widths()`): a 5000 px photo takes all eight steps; a 3200 px one takes 480 to 2880, then 3200; a 2604 px one takes 480 to 1920, then 2604; a 1300 px one takes 480, 768, 1024 and 1300; a 300 px one takes only 300.
- It is never delivered wider than it is, since Craft would upscale it.
- Its widest entry is as wide as it is, up to 3840, so no screen gets less of it than the original gave.
- A step above 0.9 of its width gives way to that width (`AssetView::NEAR`). Such a step saves less than a third of the image's weight and is resampled twice on the way to the screen, by Craft and then by the browser, where the image itself is resampled once by the browser (measured below).
- On an `<img>` whose slot has a fixed bound on every range (below), it ends at the first step at least twice the widest that slot is drawn at (`SlotWidths::DENSITY`, a 2× screen): a 192 px logo takes 480 alone, the split hero's image, 976 px at most, 480 to 2560.
- Its `src` is the widest entry not above 1024 px (`AssetView::SRC_WIDTH`). A browser that reads no srcset loads it.
- The `<img>` keeps the original's `width` and `height` where the template prints them, so its box and its ratio stay the same.

**WebP.** Each transform is WebP when Craft's image driver writes WebP (`Images::getSupportsWebP()`), else in the image's own format. A transform gives only the width, so the height keeps the image's ratio, and its quality (`AssetView::quality()`): 95 when the original is a JPEG, a photo (`QUALITY_PHOTO`), and 98 for any other image (`QUALITY`), the qualities measured below for SSIMULACRA2 85.

**Quality, measured** (2026-12-09). What each WebP quality loses was measured through Craft's own transform: `scripts/media-quality/encode.php` runs `loadImage`, `setQuality`, `scaleAndCrop` and `saveAs` as `ImageTransforms::generateTransform()` does, and its WebP at quality 82 is byte for byte the file Craft writes. `scripts/media-quality/measure.mjs` scores each file with SSIMULACRA2 against the pixels Craft delivers losslessly. A class's score is its worst image at its worst width, never an average.
- **The corpus:** 9 graphics (the Home's interface screenshots up to 3210 px, one in Display P3 and one with transparency, a code window, a gradient, a photo saved as PNG) and 5 photos (a kit's 1920 px fill and four photos of 5177 to 5920 px: foliage, a portrait, architecture, a night scene), each at every width of the ladder up to 3840 px that is not wider than itself; and a stress test, saturated text on saturated grounds, reported apart. ImageMagick 7.1.1-43, libwebp 1.5.0.
- **Craft's default, quality 82:** graphics 72.7 at worst (median 82.3), photos 71.4 (median 76.5). That is «high quality» on SSIMULACRA2's scale. Its 80 is «very high quality», not told apart from the original side by side at 1:1; its 85 «excellent quality», not told apart flipping between the two in place at 1:1; its 90 «visually lossless», not told apart in a flicker test at 1:1.
- **No lossy WebP reaches 90 for every image of a class:** graphics reach 86.5 and photos 88.1, at quality 98 with sharp YUV. Lossless WebP, which ImageMagick writes at quality 100, is the only one, at 2.87 times quality 82's weight for graphics and 6.87 for photos.
- **The lowest quality for every image, sharp YUV on, and its weight against 82:** for 85, graphics 98 (×1.85) and photos 95 (×2.20); for 80, both 88 (×1.19 and ×1.39). Without sharp YUV, 85 needs lossless for both classes, and 80 needs lossless for graphics and 95 (×2.11) for photos.
- **Sharp YUV** is libwebp's sharp RGB to YUV conversion. At quality 98 it raises the worst score by 6.9 for photos and 8.9 for graphics, and on the stress test at 82 from −38.6 to 50.6, for up to 9 % more weight per image (23 % on the stress test). Craft cannot set it: Imagine passes WebP only its quality and lossless, nothing runs between the load and the save, and `ImageTransformer::EVENT_TRANSFORM_IMAGE` arrives with the file written, so applying it takes a second encode.
- **Near-lossless WebP** cannot be reached through ImageMagick, which has no setting for it.
- **Colour profiles** stay in every WebP (Craft's `preserveImageColorProfiles`): the Display P3 screenshot's and three photos'.
- **The cost of the widest step,** 3840 px from a 5920 px photo: 465 MB of peak memory (ImageMagick allocates outside PHP's `memory_limit`), 0.65 s to encode at 82, 1 s with sharp YUV, 6 s lossless.

**Quality, applied** (owner, 2026-12-10). The threshold is 85, so a JPEG is encoded at 95 and any other image at 98, both with sharp YUV. `render/SharpYuv.php` handles `ImageTransformer::EVENT_TRANSFORM_IMAGE`. For a ladder transform (a width alone, unnamed, WebP, at one of the two qualities) of an Imagick image, it encodes Craft's transformed image, still in memory, again with `webp:use-sharp-yuv`, and puts the result in place of the file Craft wrote. That is still one lossy encode of the same pixels, at the cost of a second encode. With GD the quality applies without sharp YUV, which GD cannot write. A transform of the site's own is never touched. On the fixture site (2026-12-10), the files Craft's transformer wrote for a 1600 px JPEG at 1440 and 1600 px (quality 95) and a 1440 px PNG at 1440 px (quality 98) were byte for byte `encode.php`'s encodes at those qualities with sharp YUV, and differed from those without it. So the scores measured above are the files a site serves. A 1440 × 600 transform of the site's own was byte for byte Craft's encode without sharp YUV. A transform's quality is part of its name in Craft (`_1440xAUTO_crop_center-center_95_none`), so Craft makes every width again on its first request after the change.

**A step close to the original, measured** (2026-12-10). Five of the corpus's screenshots (1602 to 3210 px) were each resampled by Craft to 0.75, 0.8, 0.85, 0.9, 0.95 and 0.98 of their width. Chromium at DPR 2 drew each step into slots of 1, 0.95 and 0.9 times its width, and drew the original into the same slots. Each screen was scored with SSIMULACRA2 against the original resampled once in linear light with Lanczos.
- **Sharpness:** the step scored below the original at every factor, by 0 to 12 at the median. The loss did not grow as the factor neared 1, so sharpness sets no cut on its own.
- **Weight:** at quality 98 with sharp YUV, the step saves 51 % of the original's weight at 0.75, 38 % at 0.85, 30 % at 0.9, 23 % at 0.95 and 18 % at 0.98.
- **The cut:** above 0.9, a step saves less than a third and still costs a second resample, so it gives way.

**Where it sits.** `RenderEngine` knows where each image sits in the page, and every `<img>` decodes off the main thread (`decoding="async"`):

| Place | Loading |
|---|---|
| The page's first content block: the first block of the outermost `renderBlocks()`, with its Section and every module inside it | eager; its first image `fetchpriority="high"`, the page's LCP candidate, once per request |
| A global (`renderGlobal()`: nav, footer) | eager, never the priority: the logo is not the LCP |
| A single component (`renderPreset()`, a `renderBlock()` outside a page, the CP preview frame, Verify's render) | as a first block, so the preview and Verify show every image at once |
| Every later content block, and an image its design hides on some breakpoint (`NodeClasses::partlyHidden()`) | `loading="lazy"`, never the priority: a browser fetches a lazy image only where it shows, an eager one even under `display:none` |

**`sizes` is its slot's, never `auto`** (`RenderEngine::imageSizes()`, `render/SlotWidths.php`). On each breakpoint's range, `sizes` is an upper bound of the width the image is drawn at, read from the preset values of its node and of every node around it, from the component's root down, as the manifest nests them:
- a width, a size or a flex basis, in px or rem or as a fraction; a max width, the Brand's content width included when the Brand gives it in px or rem; grid columns, a column span and the gaps; a horizontal padding;
- a block fills its parent, a flex item stretches across a column, a grid item across its area; an absolute node is measured against its containing block;
- a box its column or its area does not stretch, by its auto margins or its alignment, is as wide as its content, at most that slot and its max width (below);
- an image that covers its box (`object-fit: cover`) is drawn as wide as the box's height times the file's ratio when that is wider: a height in px or rem, in vh (a media condition on the aspect ratio), from an aspect ratio, or, when nothing states it, the viewport's height, and then never less than `100vw`, the value every image had before (the footer's split image from lg: `(min-width: 64rem) and (max-aspect-ratio: 3/2) 150vh, 100vw`). Such a box may be taller than the viewport, and the runtime then raises the bound from the laid-out box (below, «A box taller than its sizes reckon»);
- a flex column's image of a fixed height keeps a natural width of at least that height times its ratio, so the flex layout never squeezes it;
- a scale, such as a hover zoom, widens it.

Where two bounds cross inside a range, the bound is the line between the larger values at the range's ends; bounds are compared from 320 px, the narrowest width WCAG's reflow asks a page to work at (1.4.10).

A srcset image takes its natural width from `sizes`, so `sizes` must also leave the layout as `100vw` left it. A box as wide as its content, centred by its auto margins or aligned in its column, is bounded by its slot: with `100vw` its images are wider than any slot, so it fills that slot; with their bounds they give its content that slot's width again, as every width below it is the whole of the box, a share of a grid's equal columns, or a length of its own. A fraction below it (a width of `1/2`, a flex basis of `1/3`) would give its content only that share, and the box would shrink to it, so those ranges stay unread. The bound takes nothing inside such a box to be wider than its slot, as a flex row's growing item does. A range it cannot bound stays `100vw`, the value every image had before:
- any other box sized by its content: an item of a row with no width or basis of its own, an inline block, an image with no width of its own and no `width` attribute, a flex basis its content sets;
- a state that changes a width, or a value these rules do not read;
- free classes, a style reference or a template the site overrides, which leave every range at `100vw`.

Below such a node, only an image of a fixed width, which nothing around it changes, still gets a bound, or one of a fixed height that contains its picture (`object-fit: contain`, a height in px or rem): its height times its file's ratio, the widest it draws the picture. That is also the natural width that keeps a box sized by its content as wide as the picture in Safari 18, which sizes such a box by the image's natural width, so `100vw` widened it to the window (the Home's code card, its Tailwind mark at 1440 px in Safari 18.6, 36 px in Chromium, which lays it out from the height). `auto` is never used: it makes the natural width the laid-out width, and a flex parent of fixed height may then shrink the image below its own height (Area's hero image at 800 px drew 409 px high instead of 453, squashed, where Figma crops it).

On a range it cannot bound, an image that covers its box still takes that box's height times its file's ratio where that is wider than `100vw`. The height is read up its containing blocks, taking no box wider than the viewport: a height of its own, a fraction of its block's, an absolute box's between its insets, or its width over its aspect ratio; else it is the viewport's. The minimal carousel's slides, 18rem high, give `(min-width: 40rem) 100vw, calc(65vw + 224px)`; an image in a column with only a minimum height, `(max-aspect-ratio: 3/2) 150vh, 100vw`.

On the shipped presets (2026-12-11):
- **The split hero's image:** `(min-width: 80rem) 411px, (min-width: 64rem) calc(33.34vw - 16px), calc(100vw - 48px)`.
- **A third of a centred section's grid** (Blog cards, the featured grid's cards): `(min-width: 80rem) 390px, (min-width: 64rem) calc(33.34vw - 37px), …`; Content › Image left's image `(min-width: 80rem) 584px, (min-width: 64rem) calc(50vw - 56px), calc(100vw - 64px)`.
- **Covering images in a centred section:** Illustrated Cards dressed at 0.8 of its height in three columns `(min-width: 80rem) 640px, …` (it was `187.5vw`), the featured grid's image `(min-width: 48rem) 960px, …`, its column 640 px high at most.
- **The centred hero's:** `(min-width: 80rem) 1232px, calc(100vw - 48px)`.
- **The film strip's slides:** a third of the strip, at least 18rem where they cover 12rem of height.
- **Fixed sizes:** the header logo `4.5rem`, a testimonial's avatar `3.75rem`, a feature's icon `3.5rem`, a logo of the Brands grid `calc(12rem - 32px)` from md.

The roots of content, CTA, entries, form, the feature cards and most carousels are centred with no width of their own (`maxWidth: section`, `centerX: auto`). In the Section's module column they are as wide as their content, at most the column and the Brand's content width, which bounds their images. A carousel's slides are a fraction of its track, so its images stay unread but for their covering heights.

**In the browser,** `S-media-density` (read-only, on the E2E fixture site) checks every `<img>` with a srcset on the fixture's pages on four screens: 390 px at 3x, 1280 and 1440 px at 2x, 1920 px at 1x. The width the browser takes from `sizes` covers the width the image is drawn at, cropping included, and the file it loads has the pixels that width needs at the screen's density up to 2x, unless the original is narrower.

**Backgrounds.** A CSS background reads no srcset, no `loading` and no `fetchpriority`: it loads the one file its URL names wherever its box is laid out. So an entry's background image (`BackgroundView`) that its node draws once over its box is an `<img>` (`NodeClasses::bgLayer()`, `_fragments/background-video.twig`):
- **Where.** The node's **Image size** is `cover` or `contain` and its repeat `no-repeat` on every breakpoint, and the node is positioned and `isolate`, the containing block and stacking context its background layer needs. That layer is the fragment's `bgVideo` node, where a background video plays, in every variant of the Section, the Hero, the CTA and Content; a node whose layer has no settings keeps its CSS background.
- **What it takes.** A srcset and the sizes of its slot, a cover or a containment of the node's box (`SlotWidths`), and its `loading` and `fetchpriority` by where it sits, as the table above decides: the page's first block's is the LCP candidate. It is decorative, `alt=""`.
- **Its look.** The node's background values become the `<img>`'s, in place of the layer's own: `object-fit` from the Image size, `object-position` from the Image position on each breakpoint (top-left, a background's own, where none is set), and its corners: the node's own (`rounded-[inherit]`), or with a border each corner's radius less the border's width on each breakpoint, since the `<img>` fills the padding box and corners as the border box's would leave the node's fill showing inside the border at each corner. They are compiled from the registry and listed in the safelist (`SafelistBuilder`), and in the editor the `<img>` takes a server render (`data-fl-server`), its values being its node's. The node writes no `--fl-bg` and no binding.

It stays the node's CSS background, the ladder's widest entry as WebP (`AssetView::backgroundUrl()`), where an `<img>` would not draw it the same: a size of `auto` or none, or a repeat, on some breakpoint; a node that is not positioned or not `isolate`; free classes or a style reference on the node or its layer; a node with a background image of its own in its preset; a border that differs by side or by state, or a corner that inherits its parent's radius, under a border; a layer hidden on some breakpoint; a template or a background fragment the site overrides. A preset's own `bg.image` and `bg.hover` (`NodeClasses::bgStyle()`) stay CSS backgrounds of one URL each, and a video background is unchanged.

On the shipped presets every such node's height is its content's, so a 3:2 image's sizes is `(max-aspect-ratio: 3/2) 150vh, 100vw`, never below `100vw` (the rule above): what it gains is the srcset on a 1x screen, the lazy load of every block below the first and the first block's priority.

**A box taller than its sizes reckon** (1.13.0, roadmap #468). A bound read from the viewport's height (a cover of a box whose height nothing states, a height in vh, a fixed box) holds only while the box is no taller than that share of the viewport. A Section of long text over a photo is taller on a phone: on the E2E fixture's `/fixture-hand-off` at 390 × 844 its box is 2059.6 px high, so its 16:9 photo is drawn 3661.5 px wide where `177.78vh` gives 1500.5 px. No `sizes` can know the height text wraps to, so the runtime reads it from the laid-out box (`resources/runtime/HOOKS.md` §24):
- **The mark.** Such an `<img>` carries `data-fl-cover-ratio`, its file's width over its height (`SlotWidths::of()`'s `cover`, set where some range's bound has a vh term).
- **The raise.** Where the box draws the picture wider than the slot its `sizes` give, the runtime sets `sizes` to that width; anywhere else it touches nothing, so an image whose bound holds loads the same bytes. A lazy image below the first block is raised before its one request; an eager one in the first block takes one more file, only where its box outgrows the bound.
- **What it changes,** on the media-quality corpus's four photos of 5177 to 5920 px at quality 95 with sharp YUV, a band 2.44 times the viewport's height (the fixture's): before it, 14 of the 16 screen-and-photo pairs at 390 px at 2x, 1280 and 1440 px at 2x and 1920 px at 1x loaded fewer pixels than the drawing needs up to 2x, all but the 16:9 photo at 390 and 1440 px, whose slot at 2x already passes 2880 px (1920 px at 1x loaded 1920 px where 3776 to 3840 were needed); at 390 px at 3x every slot passes 2880 px, so all four load the widest file and only the slot is short; with it, each pair's slot covers its drawing, so the browser selects a file with the pixels the drawing needs (measured in every engine by `S-media-density`). A band no taller than the viewport loads what it did.
- **Rejected:** a bound left open where the height is unknown (the widest file on every screen: on a band shorter than the viewport, 1920 px at 1x went from 434–979 KB to 1326–3434 KB); `sizes="auto"` (the `<img>`'s box width, not the cover's drawing, and Chromium only).

**Unchanged.** These keep their own URL and get no srcset:
- an SVG, still inline;
- a GIF, which may be animated;
- a video;
- a format Craft does not manipulate as an image (`Image::canManipulateAsImage()`);
- an asset without a width;
- a view with no Craft element: a placeholder, the neutral stand-in, Verify's sample files.

When Craft gives no URL for one of an image's widths, the whole image is delivered as it is.

**Looping videos load as they near the viewport** (1.5.0, roadmap `video-loop-load-in-view`). A loop rendered `autoplay`, and `autoplay` overrides `preload`: every loop on a page downloaded with it, seen or not, and so did each poster. A loop now carries its file as `data-fl-video-src` and `preload="none"`, and the runtime gives it its `src` and plays it as it comes within half a viewport, pausing it out of view (`resources/runtime/HOOKS.md` §10). Its poster is in the page only where its block loads eagerly, as an image's `loading` is decided above; elsewhere the runtime takes, from the poster's ladder, the narrowest candidate at least as wide as its box draws it at the screen's density up to 2, `object-fit: cover` counted. The first block's poster, its `src()`, gives way, once decoded, to the one its box needs wherever it stays on screen: under reduced motion, or where the browser does not play the loop; while the loop plays it is left, since the video soon covers it. Under reduced motion a loop shows its poster and downloads no video; with no poster it shows its first frame, its source with `preload="metadata"`, for which Firefox and WebKit download the whole file. A video's `width` and `height` are its poster's where Craft has none of its own, which it never records for an upload, so its box has its size before anything loads; a loop with no poster in a box sized by its picture takes its size as it loads, half a viewport before it shows. `preload="metadata"` would not spare it: with it, Firefox and WebKit downloaded the whole of a 1.1 MB loop and Chromium 40 % of it (2026-12-09).

**Videos: a video's renditions** (1.9.0, roadmap #316). A loop or a player played its one file on every screen, so a video made sharp for a 2x laptop downloaded whole on a phone. A video now has renditions: the files of its folder named `<name>.<av1|h264>-<width>.mp4` (`media\VideoSources`, the user guide's «Videos sharp on every screen»).
- **What the page holds.** Each file's MP4 header (`media\Mp4Head`: `ftyp`, then `moov` before `mdat`, read from at most the file's first 4 MiB) gives its exact codecs (`avcC`, `av1C`), its size (`tkhd`), its duration (`mdhd`) and its frame rate (`stts`); its bitrate is its bytes over its duration. The video and every rendition whose header comes first and holds the codec its name says are listed as `data-fl-video-sources`; with none, the video is its one file, as before. The header also gives a video its `width` and `height`, which Craft never records for an upload. It is cached in Craft's cache under the asset's uid, date and size, never expiring, and read at render time on a miss: under 1 ms a file on a local volume (the Home's eight files), so a deploy that clears the cache does not leave a page without its renditions. `media/check` validates the contract and warms the cache.
- **What the runtime chooses** (`resources/runtime/HOOKS.md` §10). Of each codec, the narrowest at least as wide as the video draws times the screen's density up to 2, cover counted, as a poster's candidate; AV1 where `navigator.mediaCapabilities.decodingInfo()` finds that file supported, smooth and power-efficient, else H.264 where the browser plays it, else AV1, else the video's own file. It is asked per file: Firefox on an M2 Mac reports AV1 at 480 × 270 power-efficient and at 960 × 540 not, decoding both in software. A loop chooses as it nears the viewport, a player at init, before anything loads (`preload="none"`). No `<source>` with a media query: it reads the viewport, not the box, and a browser takes the first `<source>` it can play, AV1 decoded in software included.
- **Measured** (2026-12-12, the E2E fixture site, an M2 Mac with no AV1 decoder, Playwright 1.64's Chromium, Firefox and WebKit). The Home's two loops and their renditions in Heroes on Split, which draw them 342 to 720 px wide: in every engine at 390 px at 3x, 768 px at 2x, 1280 px at 2x and 1920 px at 1x each loop played its H.264 1440 px rendition, and no other video file was requested. On the Home's own boxes, measured on the site (cover, at most 1435 px wide at 1920 px), the rule gives each screen the brand loop and the editor loop at 1440 and 1440 px on a phone at 3x, 2880 and 1440 at 768 px at 2x, 2880 and 2880 at 1280 px at 2x, and 1440 and 1440 at 1920 px at 1x: 4.5 MB in H.264 (2.7 MB in AV1) on a phone, where the two 2880 px files are 10.2 MB.

**What a node must meet.** An `<img>` with a srcset takes its intrinsic width from `sizes`, not from its file. An image the template prints without `width` and `height` (`dims: false`) must therefore be sized by its classes, as every shipped preset sizes it.
- A template nests its nodes as its manifest does (`ComponentDefinition::ancestorsOf()`), since `sizes` is read along that chain. `SlotWidthsTest` checks every shipped preview.
- A component's root is taken to sit in a column that stretches it, as the Section's modules do. A root centred by its auto margins is as wide as its content within that column: a fraction of it (a width or a flex basis below it) leaves its images unread.

**What Craft does.** Craft generates each width on the first request for it, unless `generateTransformsBeforePageLoad` is set. Craft would look a transform's index up once per asset and width. So the first width asked of an asset loads the indexes of all its widths in one statement (`ImageTransforms::eagerLoadTransforms()`, in `CraftCollaborators::imageTransforms()`): `/fl-showcase` 990 → 624.

**Carousels.** A carousel's or a scrolling strip's images in a lazy block stay lazy. Chrome loads the slides next to the one shown, so on slow 4G every slide that moved in had its image within 400 ms (16 of 16 on `/fl-showcase`, at 1280 and 375 px).

**A carousel's later slides load as it is about to show them** (1.8.0, roadmap `carousel-hidden-slides-eager`). In the page's first block every image loads eagerly, so a hero carousel's hidden slides downloaded with its first, the page's largest paint: fieldslibrary.com's /showcase on 1.7.0, at 390 px and 3x on slow 4G with the CPU slowed four times, started its nine slides together (4.9 MB) and painted the first at 17.6 s; with the eight others blocked, at 5.7 s (2026-12-11). `loading="lazy"` would not hold them: Chrome's lazy-load distance, 1250 to 2500 px, reaches six 390 px slides beside the one shown, and Firefox and WebKit may start a slide only once it is in view, as it moves in. So on the site each slide's image after the first carries its `srcset` and `src` as hooks, and the runtime gives them back, while the carousel is within half a viewport, to the slides shown at once and to the ones beside them once those have loaded (`resources/runtime/HOOKS.md` §3, as Flickity's `lazyLoad` and Embla's own lazy-load example do). Without the runtime's library every slide's image loads at once; without JavaScript, only the first slide's does.

## 5. The first paint

**The site's CSS blocks the first paint.** `craft.vite.script()` loaded it asynchronously by default (`media="print" onload`). A page was therefore drawn unstyled, then shifted whole when the CSS arrived: CLS 0.48 to 1.0 at 375 px on a phone's network. The site layout now passes `asyncCss` false (`templates/_layout.twig`), and CLS is 0 to 0.003.

**The Brand's fonts swap in onto a sized fallback.** They load from Google with `display=swap`, so a heading is drawn in a fallback font first.
- **Before:** on `/area` at 1280 px, the large display heading moved the hero's card 136 px when its font arrived. CLS was 0.143 to 0.177, as the font arrived sooner or later, and 0 with the fonts blocked.
- **The fix, as Google recommends:** each Brand font's fallback is a system font sized to its metrics (`P4-BRAND.md` §6). `/area`'s CLS at 1280 px is now 0, and every page is pixel-identical once its fonts have loaded.

## 6. Not covered

- **Production hosting:** a CDN, static caching and production mode.
- **WebKit:** its budgets, and its lazy-loading margins.
- **AVIF:** slower to encode than WebP.
- **The priority of a CSS background that is the LCP:** a background that stays CSS (a repeat, a size of `auto`, a preset's own image) takes no `fetchpriority`.
