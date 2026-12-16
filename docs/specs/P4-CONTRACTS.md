# P4 · Contracts (editor v2)

Normative for every P4 agent. Sources:
- `docs/internal/records/P4-EDITOR-INVENTORY.md` (**EI**): the v1 editor, E1–E114, the parity checklist §3 (E- and N-rows) and the quirks Q1–Q37.
- `docs/internal/records/P4-FOUNDATIONS-INVENTORY.md` (**FI**): what P1–P3 built and the gap list §2 (API1–9, REG1–9, MAN1–5, TS1–5, PV1–9, CP1–4, TL1–4, BR1–4).
- P1/P2/P3-CONTRACTS, still in force.

Owner decisions (2026-10-15) are marked **[owner]**; the rest are orchestrator decisions.

## 0. Decisions

### 0.1 Owner decisions
1. **Brand → Project Config [owner].** Brand is edited on a new Vue page and stored in Project Config, so it travels between environments and is read-only in production. Its CSS is generated at build time, and the colour scale gains the missing 300 stop (REG9, BR2). See §8.
2. **Advanced extra classes [owner].** Every node has an "Advanced" box that edits `node.extra`, with autocomplete and validation. Colour widgets offer the brand palette only. There is no custom hex or `var()` picker: anything outside the palette is typed in the Advanced box. (EI E27, E44, E46.)
3. **Base first, synced preview [owner].** The editor opens on **Base (all sizes)**, with tabs for the 5 registry breakpoints. The preview width follows the active tab, at the breakpoint's real width scaled to fit, and has zoom and scroll. This fixes EI Q15, Q16 and Q17.
4. **Delete is blocked while a preset is in use [owner].** Deleting a preset that content (PresetField values in entries, drafts and globals) or another preset (a `ref` or `refs`) still uses is refused, and the editor lists the users so they can be changed first.

### 0.2 Orchestrator decisions (answers to EI §5 and FI §5)
| # | Question | Decision |
|---|---|---|
| 1 | Instant style changes | **Hybrid.** A style-only command patches the node's `class` in the frame: the static tokens plus the TS-compiled classes. A debounced server render reconciles 250 ms after the last change and is the source of truth. Anything structural always takes the server path (§4.4). |
| 2 | Dormant groups with a value | Shown only when the node holds a value: in an "Inactive" section, read-only, with a Clear action. Otherwise hidden (EI E23). **2.3.0 note:** no group has been dormant since P11, and the flag is gone; the Inactive section holds the values a style preset replaces (E53) and those the node does not offer. |
| 3 | Review flag | Applies to every preset. A DB-only table, `fieldslibrary_preset_reviews`, because it is environment-local workflow state and must work in read-only production. Statuses `open` and `resolved`, with a note, a user and dates. The 9 `fieldslibrary_figma_import` rows migrate through `legacyUid`. |
| 4 | Permissions | Keep the single `accessPlugin-fields-library` (Craft Solo cannot test more). `canEdit` = `allowAdminChanges`. |
| 5 | Editor build | A Vite library build, one entry per CP page, into `src/assetbundles/editor/`. It is **committed** and served by an AssetBundle. No HMR: development uses `vite build --watch`. |
| 6 | Playwright | Runs on the host with nvm Node 20, in `tests/e2e/`, which has its own package.json and gitignored node_modules. CP login through a `craft users/impersonate` URL (Solo has one user). |
| 7 | Per-variant repeat and placeholders | `editor.variants.<variant>.repeat` and `.placeholders`, merged over the component-level `editor` (MAN1). |
| 8 | `visibleWhen` with responsive values | Evaluated at the active breakpoint tab, with the mobile-first cascade (the nearest set value at or below the tab). The base tab reads base only. |
| 9 | Nested components (testimonials → card) | Pick only: the `refs.card` picker, plus a link that opens the card preset in its own editor. |
| 10 | v2 CP URLs and v1 pages | §7.1. The v2 editor route is added in wave 1, next to the v1 routes. The orchestrator removes the v1 editor routes in wave 3, once D's v2 index exists, because the v1 editor stopped affecting the site at the cutover (EI Q1). The v1 Brand route is switched at the same time, to E's Brand v2. The v1 PHP code is deleted in P5. |
| 11 | Sample assets | Shipping sample images with the plugin is P5. P4 keeps this site's uids. An asset prop with no sample or placeholder previews a neutral plugin placeholder image (MAN5). **P5 note:** the owner ships no sample images (answer Q9), and MAN5 is implemented (P5 wave 1, K2); see below the table. |
| 12 | Sidebar auto-collapse (E4, Q32) | **DROP**: it changed a CP-wide preference. |
| 13 | Border controls in the Button section (E21) | Expressed as data: a section override per profile in the registry (`sectionOverrides`), proposed by B and applied by S. |
| 14 | Zoom | 25–200%, plus fit. The canvas scrolls; Ctrl+wheel and pinch zoom. Zoom and viewport never touch the store (Q15b). |
| 15 | Read-only UI | The editor stays visible, with every control disabled, a Craft-style notice, and save and CRUD hidden. The review flag still works (it is DB-only). |
| 16 | Nav preview states | Toggles in the preview toolbar, from the manifest `editor.previewStates`. |
| 17 | Listing (E87, E90, E92) | The index groups components by manifest `category`, with manifest labels. hero-carousel and testimonials-card are their own components. |
| 18 | Entry preset picker (E94, Q28) | KEEP: PresetField gets the thumbnail picker back (D). |
| 19 | Language | English labels from manifests and the registry, through `Craft::t('fields-library', …)`. No Spanish literals (Q22). |
| 20 | `hasCpSettings` | false (Q30). Since 2026-11-14 true: see the note below. |

**Note on decision 20 (2026-11-14, owner).** The plugin has a settings page: Craft's own (`settings/plugins/fields-library`, «Settings» in the subnav for an admin), whose two dropdowns choose the header and footer every page shows (`Settings::$globals`, stored in Project Config, `src/templates/_settings.twig`). `config/fields-library.php` still wins for any setting it sets, and the page is then locked. D4 below no longer holds.

**The plugin's own pictures (2026-11-22, owner).** A photographic image's placeholder declares one of the plugin's pictures, `['picture' => n]` (`AssetView::picture()`: nine landscapes as data-URI SVGs, 1200 × 800, 1 to 5 by day, 6 to 9 at dusk for light text over the image). They replaced the previews' picsum.photos and placehold.co images, so a preview needs no other host and shows no grey frame where content would be a photo. A preset's sample asset still wins, and no shipped preset names one, so every site previews the same pictures. An icon declares one of the plugin's own line icons instead, `['glyph' => name]` (`AssetView::glyph()`, inline in currentColor, so it takes its element's text colour): Columns' and Features' four items. In a list, an item's picture or glyph stands in only until the preset picks a sample, which comes first. A logo or an avatar keeps the neutral placeholder below.

**P5 note on decision 11 (MAN5, P5 wave 1, K2).** The neutral placeholder is `AssetView::neutral()`: a grey 1200 × 800 picture, as a data-URI SVG rendered through `<img>` and never inlined. `PropResolver` uses it in **preview mode only**, in two cases:
- an `asset` prop that declares a sample, when neither the sample asset (none picked, or a uid the site does not have) nor a placeholder resolves;
- an empty `assets` list that declares a sample, filled to the requested count.

An asset prop without a declared sample still previews nothing, and site output never changes. Tests: `tests/Render/NeutralPlaceholderTest.php`.

**A placeholder may name a sample** (2026-10-25). An `asset` placeholder `{sample: <name>}`, one of the component's declared samples, previews that sample's asset, else the prop's own sample, else `AssetView::neutral()`. The Figma importer writes it in a list's item objects, so each item previews the image its own Figma layer shows (docs/figma/CONTRACTS.md §6); `figma/demo` gives the item that sample's uploaded asset.

### 0.3 Parity checklist
EI §3 is **the** parity checklist, with the decisions above applied:
- E4 is DROP.
- The (Q) marks on E21, E27, E44, E46, E64, E65, E87, E90, E92, E94, E96–E110 and E101 are resolved by §0.1 and §0.2.

The owner confirms the checklist before wave 1. The verifier checks every row at the end (§10).

## 1. Waves, owners, paths

| Wave | Agent | Scope | Paths (exclusive) |
|---|---|---|---|
| 0 | orchestrator | Tooling installs (TL1–2), editor Vite config, AssetBundle, Playwright skeleton (TL3–4), this contract | plugin `package.json`, `vite.editor.config.ts`, `vitest.config.ts`, `tsconfig*.json`, `src/assetbundles/EditorAsset.php`, `tests/e2e/**` (skeleton) |
| 1 | **S** (server) | §2, §3 server parts, §4.2 hooks, §7 host page and routes | `src/controllers/ApiController.php`, `src/controllers/EditorController.php` (new), `src/controllers/PreviewController.php`, `src/twig/**`, `src/render/**`, `src/manifest/**`, `src/controls/**`, `src/templates/editor/**` (new), `src/templates/preview/**`, `schemas/**`, `src/components/*/component.php` (labels and editor data only), `src/components/nav/templates/_mobile.twig` (PV3 only), `tests/Api/**`, `tests/Render/**`, `tests/Manifest/**`, `tests/Controls/**` |
| 1 | **K** (client core) | §5 store, commands, API client, protocol types, shell app | `resources/editor/src/{types,store,commands,api,protocol,shell}/**`, `resources/editor/src/core/**` (TS1–5 additions), `resources/editor/src/pages/editor/**`, `resources/editor/tests/{store,commands,api,protocol,shell,core}/**` |
| 2 | **A** | §6.2 widgets | `resources/editor/src/widgets/**`, `resources/editor/tests/widgets/**` |
| 2 | **B** | §6.1 tree and panels | `resources/editor/src/{tree,panels}/**`, `resources/editor/tests/{tree,panels}/**` |
| 2 | **C** | §4 preview: frame, bridge, viewport, zoom, outlines, source view | `resources/editor/src/preview/**`, `resources/editor/src/frame/**` (the in-frame bridge), `resources/editor/tests/{preview,frame}/**` |
| 2 | **D** | §7.2–7.5 presets index, CRUD, read-only, review, usage, PresetField picker | `resources/editor/src/{presets,picker}/**`, `resources/editor/src/pages/{index,picker}/**`, `src/controllers/PresetsCpController.php` (new), `src/services/Reviews.php`, `src/services/Usage.php` (new), `src/fields/PresetField.php` (input HTML only), `src/templates/presets/**`, `src/templates/_components/fieldtypes/PresetField/**`, `tests/Presets/Cp/**`, `resources/editor/tests/{presets,picker}/**` |
| 2 | **E** | §8 Brand v2 | `src/brand/**` (new), `src/controllers/BrandController.php` (v2, new file or replacement: E decides and documents), `resources/editor/src/brand/**`, `resources/editor/src/pages/brand/**`, `src/templates/brand/**`, `tests/Brand/**`, `resources/editor/tests/brand/**` |
| 3 | orchestrator | Integration: route switch, migrations (reviews table, brand), `BaseFields.php`, site files (`_layout.twig` fonts, `package.json` build), build and commit `dist` | shared files |
| 3 | verifier | §10 | read-only |

**Rules for every agent:**
- Read `CLAUDE.md`, this contract, EI and FI first.
- **Comments:** Pre/Post contracts on every PHP method and TSDoc `@pre`/`@post` on every exported TS function and Vue composable. Rationale only, no narrative.
- **Changes outside your paths:** shared files (`BaseFields.php`, `composer.json`, `package.json`, configs, site files), migrations, installs and DB writes belong to the orchestrator. If you need one, write the exact snippet under "orchestrator requests" in your report.
- **Agent C** requests the server pieces it needs (PV2, PV3, PV4, API7) through S in wave 1; they are listed in §4.
- **Wave-2 agents** build on K's store and commands and never mutate store state directly: every change is a command (§5.3).
- **UI:** Vue 3 `<script setup lang="ts">` single-file components with scoped styles. Use Craft CP CSS variables where they exist. The editor is light only (owner decision 2026-10-15, E7): no dark variant. No UI library.
- **Accessibility:**
  - ARIA per widget pattern: `aria-pressed` on toggle buttons, a tree role with `aria-level` and arrow keys;
  - labels on every input;
  - visible focus (Q33).
- **Checks**, in your report with real output:
  - PHP: `php -l` and Pest (`./vendor/bin/pest`, host PHP 8.3).
  - Frontend: `ddev exec --dir /var/www/html/plugins/fields-library npx vitest run`, `npx vue-tsc --noEmit -p tsconfig.editor.json` and `npm run build:editor`.
  - Run `ddev mutagen sync` from the site root after host edits.

## 2. Server API additions (S)

All routes sit under the existing `fields-library/api` prefix (P2 §8.7) and use the P2 envelope `{ok, data, errors[], warnings[]}` with snake_case codes. Writes refuse with 403 `read_only` when `allowAdminChanges` is false. The exceptions are review (DB-only, §7.4) and the import line's writes (DB-only, LINE below).

| Gap | Route | Contract |
|---|---|---|
| API1 | `GET api/editor/bootstrap?component=<c>[&preset=<uid>]` | `{registry, display, manifest, presets: [meta…], preset?: full, brand: {vars: {"--fl-primary-500": "#…"}, fonts}, canEdit, urls: {api, preview, cp, assetsModal}, csrfTokenName, csrfToken, version, forms?}`; `forms`, the forms plugin's forms as `[{handle, name}]`, only for a component with a form sample (2026-11-02). The CP editor page inlines the same object as `data-boot` JSON, so the first paint makes no request. |
| API6 | `POST api/presets/<uid>` and `…/delete` | They accept `expectedVersion`: the preset's `dateUpdated` ISO string, as returned in every preset payload. If it doesn't match: 409 `version_conflict`, with the current preset in `data`. **P5 note:** the version is now an opaque payload hash; see below the table. |
| API7 | `POST preview?format=json` | Returns `{ok, data: {html, notes[]}}`: `html` is the component markup only (no shell). Errors come back as an envelope, never as an HTML page. The existing HTML responses stay for `GET preview/<uid>` and the iframe's first load. |
| API5 (D) | `GET api/presets/<uid>/usage` | `{content: [{elementId, siteId, title, cpEditUrl, type: entry\|draft\|revision\|global, field}], presets: [{uid, component, handle, via: ref\|refs}]}`. Delete calls it and refuses with 409 `in_use` when any non-revision user exists [owner §0.1.4]. **P5 note:** preset users now also carry `via: default`; see below the table. |
| API2 (D) | `GET api/reviews`, `POST api/presets/<uid>/review` | §7.4. |
| API3 (D, picker by A) | Craft's own element-selector modal (`Craft.createElementSelectorModal('craft\\elements\\Asset', …)`), plus `GET api/assets/<uid>` → `{uid, url, thumbUrl, title, kind, width, height}` for rendering stored uids. |
| API4 (E) | `GET/POST api/brand`, `GET api/brand/file`, `POST api/brand/load` `{file, dryRun?, expectedVersion?}` | §8; the Brand file, P4-BRAND §9. |
| API-form | `POST api/imports/<component>/form` with `{node, place}` or `{remove: true}` | An imported component's form placed, moved or taken out, as `figma/form` (`figma\Rebuild::placeForm()`, `FormPlacementApi`): `{form, migration, files, removed, apply}`. A write (`ApiEnvelope::WRITE_ACTIONS`: 403 `read_only` where admin changes are off), an admin's only (403 `forbidden`), 404 for no import, 400 `form_node` (with `data.places`) or `form_place`, 409 when the import cannot be planned or built, then nothing changed (2026-11-02). The editor page's boot carries `formPlacement` `{form, places, migrationsUrl}` for the panel's «Form» section. |
| LINE (2.3.0) | `GET api/line/files`, `GET api/line/files/<fileKey>`, `POST api/line/files/<fileKey>/sync`, `GET api/line/items/<fileKey>/<node>[?component=]`, `POST …/verdict` `{verdict: ok\|review, note?}`, `POST …/problems` `{message, target, node?, breakpoint?}`, `POST …/problems/<id>/move` `{target}`, `POST …/problems/<id>/close` `{status: resolved\|dismissed}`, `POST …/deliver` `{channel, resend?}` | The import line (docs/figma/ASSEMBLY-LINE.md §7, `line\LineApi`): the board by Figma file, an item's view (`<node>` in Figma's URL form, `2087-4348`; `component` names the import of a node two packages import), and a person's actions, each answering `{result, view}`. An item's view lists the site's channels `{key, takes, resends}` (`resends`: the sent problems a resend of the Figma channel posts again, null for a channel that does not resend); `deliver` with `resend: true` posts them again in a new comment. A sync's answer has `sync.comments` `{read, resolved, gone, error}` (`figma\sync\CommentReadback`, ASSEMBLY-LINE §10.11). Allowed while read-only; each write records the CP user. Refusals: 400 for a bad body, 404 `not_found` (file, item, problem, channel), 409 `unresolved_problems` (Ok while a problem is open or sent, its data the problems) and `not_imported`, 502 `figma_refused` (Figma refused the file or the comment: a 403 names the scope), 503 `figma_unavailable` (no token, or a request that failed) and `line_unavailable` (the tables missing). Pinned in `tests/golden/api/line.*`. |
| MAN4 | console `fields-library/manifests/export` | Writes `schemas/manifests.json`, all manifests in the shape the bootstrap returns. Used by Vitest and Playwright fixtures, and checked in CI like `schemas/controls.json`. |

**P5 note on API5 (P5 wave 2, K2b).** A preset user's `via` is now `ref`, `refs` or `default`.
- **`default`** marks a preset with a `defaultStyle` node that falls back to the component's default preset: the node's stored ref does not resolve, so `StyleRefs::effectiveRef()` gives that default.
- **Delete.** Deleting a preset that other presets fall back to as their default style is therefore refused with 409 `in_use`, and the users are listed. The console `fields-library/presets/delete` applies the same rule: it lists the users and exits 65 (`DATAERR`).
- **Clearing `isDefault`.** Clearing `isDefault` on a default that presets fall back to is refused the same way: 409 `in_use` on `POST api/presets/<uid>`, the grid's default toggle, and an `invalid` import entry. Making another preset the default stays allowed and moves the users.

**2.3.0 note on API5 (code review B2 and B22, owner decision 2026-10-22).** The default has content users too, and the guards live in the preset domain.
- **Content that relies on the default.** A PresetField whose value names no preset of its component renders the component's default (`RenderEngine::resolvePreset()` gives null): no key (Craft stores an empty field as none), JSON null, `''`, a row id, any other value that is no uid, or a uid of no preset of the component. When the preset is its component's default (`Presets::defaultFor()`), each such placement, in an element whose field layout holds the field (`elements.fieldLayoutId`) and that is neither trashed nor under a trashed owner, is a content user with `via: default`, typed by its owner chain like the others (entry, draft, global; nested Matrix entries name the page that owns them). Revisions are left out: restored, they follow whichever preset is then the default.
- **Content items** are `{elementId, siteId, title, cpEditUrl, type, field, fieldName, rootId}`, `fieldName` being the field's label in its layout, plus `via: default` for the ones that rely on the default; the ones that chose the preset come first.
- **Delete.** Refused with 409 `in_use` while such a user exists, like any other non-revision user; the console lists it as `(relies on the default)` and exits 65.
- **Clearing `isDefault`.** Refused with 409 `in_use` (API update, grid toggle, editor save, `invalid` import entry) while content or presets rely on the default; the refusal's data is `{content, presets}` of those users. Making another preset the default stays allowed and moves them.
- **Where the rule lives.** `PresetManager::delete()` (and `deleteRefusal()`, which answers without writing) and `save()` refuse on the usage port `presets\UsageSource` (`services\Usage` implements it over Craft's content), with a `WriteResult` that carries the usage. The API maps it to 409 with the usage as data, the console to exit 65 with the list, and `figma/remove` (`PackageInstaller::removePresets()`) to a STOP line before deleting any preset. The Project Config handler (`Presets::handleDeleted()`, through `PresetManager::removeConfig()`) removes the preset's review row, so every deletion path does.

**P5 note on API6 (D6, P5 wave 1, K2).** A preset's version is an **opaque payload hash**, no longer `dateUpdated`, which has one-second resolution.
- **What it is.** `PresetVersion::of()` is the sha1 of the canonical JSON of what is stored for the preset: `Preset::CONFIG_KEYS`, with the scalars typed as they read back and the settings pruned as `SettingsHasher::prune()` prunes them. So the version survives a Project Config round trip and changes with every write that changes the stored preset.
- **Where it travels.** Every preset payload carries it as `version`. Clients treat it as opaque and send it back unchanged as `expectedVersion`.
- **Errors.** A value that is not a non-empty string answers 400 `invalid_type`. A stale one answers 409 `version_conflict`, with the current payload (and its version) in `data`.

API8 (class-string parse) and API9 (export, reset) are optional. S implements API8 only if time allows.

## 3. Registry and manifest additions (S)

### 3.1 Registry display metadata (REG1–5, REG9)
- A new top-level `display` object in `schemas/controls.json` and `api/controls`. It is **excluded from `Registry::hash()`**, so stored presets are not restamped. Shape:
  - `display.breakpoints.<key>`: `{minWidth, previewWidth}`. base is `{0, 390}`, sm `{640, 640}`, md `{768, 768}`, lg `{1024, 1280}`, xl `{1280, 1440}` (REG4).
  - `display.values.<group>.<valueKey>`: `{label?, icon?, swatch?, px?, provenance?}`.
    - `swatch` is a CSS colour, or a `var(--fl-…)` the editor resolves through the bootstrap `brand.vars` (REG1).
    - `icon` is a name from the editor's icon set (A owns the set; S writes the names).
    - `px` is for spacing, size and border values.
    - `provenance` is `token|section|scale|literal` (REG3).
  - `display.groups.<group>`: `{widget, label, help?}`. `widget` is one of `colorDots|alignButtons|textSizeList|focalGrid|toggle|sized|segmented|pills|boxModel|select`, which replaces v1's JS tables (`ALIGN_ICONS`, `FOCAL_GRID`, `VARIANT_PREVIEWS`, `STATIC_VALUE_COLORS`).
  - `display.sectionOverrides`: `[{profile, group, section}]` (§0.2.13).
  - **P5 note (D5, P5 wave 1, K2).** `display` gained two keys, both authored in `src/controls/display/` and both outside `Registry::hash()`. The editor reads them instead of hard-coded constants.
    - `display.groups.<group>.clearsDependents` (bool, in `groups.php`). Clearing the group at a breakpoint also clears there every group whose `visibleWhen` tests it on the node itself (§5.3). Today only `containerDisplay` sets it.
    - `display.bgSlots.<slot>`: `{section}` (in `bgSlots.php`). It names the panel section where each node background slot's asset picker renders: `image` in `background`, `hover` in `hover`.
  - **I3b note (`docs/figma/I3B-EXACT-VALUES.md`).** `display.groups.<group>.custom`: `{kind, unit, step, min?}` on exactly the groups whose registry definition has `custom`, derived from the kind (`DisplayBuilder::CUSTOM_INPUTS`), never authored. The editor's `CustomValueInput` reads it: `unit` is shown and appended to the number, `step` moves the arrows, `min` is the lowest number.
- **The 300 stop (REG9).** `primary-300` and `neutral-300` stay in the registry, and Brand v2 generates the 300 stop (§8.3), so the two shipped presets that use it render.

### 3.2 Manifests
- **MAN1.** `editor.variants.<variant>.{repeat, placeholders}` merged over the component level, in `ManifestLoader` and `PropResolver::previewValue()`. Apply the P2 §10.6 values: feature list repeat 6, entries featured repeat 3.
- **MAN2.** Labels for the 43 props with `label: null` (fragment props get `Heading title`, `Heading subtitle`, and so on).
- **MAN3.** `editor.previewStates` keeps its keys; add a `label` to each.
- **Nav `end` CTA (P2 §10.6).** The tree filters per node `viewport`, never by pruning a subtree. B adds a Vitest case.

## 4. Preview protocol (S server parts, C client parts)

### 4.1 Frame
- **Loading.** The frame is a same-origin iframe. Its first load is `GET preview/<uid>?editor=1&repeat=…&states=…`, or `POST preview` for an unsaved new preset, through a form posted into the iframe.
- **The shell** (`frame.twig`, from P3 §5.1) loads the site CSS, the pinned Tailwind browser build from the editor bundle (`PreviewController::TAILWIND_BROWSER`, at `package.json`'s `@tailwindcss/browser`), the runtime JS, the brand CSS and fonts, plus a bridge script built by C, served from `dist`, and loaded only when `editor=1`.
- **Updates.** Later updates never reload the iframe. The parent fetches `POST preview?format=json` (API7) and sends the HTML to the bridge, which swaps the component root, keeps the scroll position, and re-runs the runtime `init(root)` (PV6).
- **Errors** show inside the editor and never inside the iframe (Q29).

### 4.2 Hooks
These are rendered in **preview mode only**. The site render must stay byte-identical, and the verifier re-runs P3 parity.
- `data-fl-node="<id>"` (exists).
- `data-fl-static="<tokens>"` on every element `fl.attrs` renders: the static tokens the template passed, so that the class equals the static tokens plus the compiled ones (PV2).
- `data-fl-component="<c>"` and `data-fl-preset="<uid>"` on the root of every rendered component, including nested renders such as the testimonials card, so hooks are scoped (PV4).
- `data-fl-server` on nodes whose markup depends on their own classes (footer `footerHr`, the entries button `w-full` rule), and on any element whose classes `fl.attrs` was told to drop. A style change on such a node always takes the server path (PV5).
- **PV3.** `fl.attrs(c, id, {without: 'hidden'})` drops compiled tokens. The nav `_mobile.twig` uses it, and its manual filter goes away (P3 §10).
- **Footer social icon.** Its image carries `data-fl-node="socialIcon"`, so the icon is patched like any other node.

### 4.3 Messages
Messages use `postMessage` with `{v: 1, type, …}`. Each side checks `event.source` and that `event.origin` equals the CP origin (Q34).

| Direction | Type | Payload |
|---|---|---|
| frame → parent | `ready` | `{height}` |
| frame → parent | `select` | `{nodeId, component, presetUid}`: a click on a hooked element |
| frame → parent | `hover` | `{nodeId \| null}` |
| frame → parent | `height` | `{height}` |
| frame → parent | `error` | `{message}` |
| parent → frame | `replace` | `{html}` |
| parent → frame | `patch` | `{nodes: {<nodeId>: "<compiled classes>"}}`. The bridge sets `class` = `data-fl-static` + compiled on every element with that node id in the top-level component only. |
| parent → frame | `outline` | `{nodeId \| null, mode: 'select' \| 'hover'}` |
| parent → frame | `annotations` | `{on}`: outlines and labels for every hooked node (E69) |
| parent → frame | `spacing` | `{nodeId \| null}`: the margin and padding overlay (E70) |
| parent → frame | `states` | `{states: string[]}`: pins `data-fl-pinned` the way the server does (HOOKS §1.5) |
| parent → frame | `force` | `{nodeId \| null, kind: hover \| focus \| focusWithin \| disabled}`: optional (PV8; replaced `forceHover` with the form states, docs/integrations/FORMS-PRESET-LOOK.md §5) |

### 4.4 Which path a command takes
- **Client patch, then server reconcile:** `setStyle`, `clearStyle` and `setExtra` on nodes without `data-fl-server`.
- **Server render, debounced 250 ms:** toggles, options, `ref`, `refs`, `bg`, samples, variant, repeat, previewStates, and any style change on a `data-fl-server` node. An earlier stale response is dropped by a request sequence number.
- **Reconcile check.** After a server render, the patched classes and the rendered classes must match for every node. A mismatch is logged in dev builds; the verifier tests it (FI risk 1).

### 4.5 Viewport
- The width is `display.breakpoints[tab].previewWidth`, scaled to fit the pane at the chosen zoom, on a scrollable canvas.
- The breakpoint tab, the preview width, the tree viewport filter and the nav frame always change together, because one store field drives all four (Q8).
- **Source view (E73):** the production markup of the last server render with every `data-fl-*` editor hook stripped, Prism-highlighted, and always in sync (Q18).

## 5. Client core (K)

### 5.1 Layout
`resources/editor/src/`, plus the existing `core/compile.ts`, `core/normalize.ts` and `core/types.ts`.
- `types/`: TS types for registry, display, manifest, preset, settings, envelope, batch report and protocol (TS1).
- `api/`: a typed client.
  - Every function returns `Result<T> = {ok: true, data, warnings} | {ok: false, status, errors, warnings, data?}`.
  - It sends the CSRF token and `expectedVersion`.
  - It never throws on HTTP errors.
- `store/`: Pinia stores.
  - `useEditorStore`: `preset` (meta, plus the canonical `settings`), `saved` (the last saved settings and version), `selection` (nodeId), `history`, `status` (saving, errors, warnings, conflict).
  - `useViewStore`: breakpoint tab, state (`base`/`hover`), zoom, previewStates, repeat, panes, annotations. **It never sets dirty.**
  - `useBootStore`: registry, display, manifest, brand, canEdit, urls.
- `commands/`: §5.3.
- `core/` additions:
  - TS2: `canonicalize(settings)`, mirroring P2 §7.1 for the dirty check;
  - TS3: `effectiveRef(node, settings, presets)`;
  - TS4: `visibleWhen(rule, settings, nodeId, breakpoint)` (§0.2.8);
  - TS5: `extraConflicts(tokens, node)`, which returns the extra tokens a structured group already covers.
- `protocol/`: message types and a typed `FrameChannel` (parent side) used by C.
- `shell/`: the editor page app.
  - Three panes (tree, panel, preview) with collapse and expand (E1, E5).
  - The header: name and handle, variant (read-only), save, undo/redo, the dirty marker, a Craft-style read-only notice (D supplies the component), and a link to the presets index.
  - Error and warning lists (N11, N17), the saved toast (E84), and the 409 conflict dialog (reload or overwrite).
  - Panes are slots that A, B, C and D fill.
- `pages/editor/main.ts`: mounts the shell from `data-boot`.

### 5.2 Dirty and save
- **Dirty** = `canonicalize(settings) !== canonicalize(saved.settings)`, or the meta (name, handle, isDefault) differs.
- **Save:** `POST api/presets/<uid>` with `expectedVersion`.
  - On success, `saved` = the response and dirty clears.
  - Errors map to node, group and breakpoint through their `path` (N11).
- `beforeunload` warns only while dirty (Q7). Cmd/Ctrl+S saves (E80). There is no session flash (Q24).

### 5.3 Commands and undo (N1)
- A command is `{key, label, apply(draft: Settings): void}`, run through the store's `execute(cmd)`. `execute` holds snapshot-based history: it records the settings before and after, using structural sharing, and keeps a maximum of 200 entries.
- **Coalescing:** the same `key` within 500 ms (a slider drag, typing in Advanced) merges into one history entry.
- **Shortcuts:** undo is Cmd/Ctrl+Z, redo is Cmd/Ctrl+Shift+Z or Ctrl+Y. Neither fires while focus is in a text input, except for that input's own native undo.
- **Commands K ships** (wave-2 agents add none without asking, and request them instead):
  - `setStyle(node, group, scope, valueKey)`, where scope is `{bp, state}`;
  - `clearStyle(node, group, scope)`;
  - `clearWithDependentsAt(node, group, bp, name?)`: clears `group` and every group whose `visibleWhen` tests it on the node itself, at that breakpoint only, as one command (Q12). The panel uses it to clear a group whose `display.groups.<g>.clearsDependents` is true. `name` labels the history entry (`Clear <name> (<bp>)`).
    - **P5 note (D5, P5 wave 1, K2).** It replaces `clearDisplayAt(node, bp)`, which hard-coded `containerDisplay`.
  - `setExtra(node, tokens)`;
  - `setRef(node, uid|null)`;
  - `setBg(node, slot, uid|null)`;
  - `setToggle(key, bool)`;
  - `setOption(key, value)`;
  - `setSample(key, uid|null)`;
  - `setRefs(key, uid|null)`;
  - `setMeta(field, value)`, where field is name, handle or isDefault.
- **Asset picks** are ordinary commands: undoable, and saved with Save (Q6).

## 6. Wave-2 UI contracts

### 6.1 Tree and panels (B)
- **Tree:** the tree comes from manifest `nodes(variant)`, with labels and tags (E9).
  - Value dot: E10. Selection and hover go through the protocol (E11, E12).
  - Keyboard: arrow keys, Home/End, Enter, and Left/Right to collapse or expand (E14, Q33).
  - Breadcrumb: E16.
  - Gated nodes are dimmed, never hidden, and their toggle is reachable from the panel (E13, Q4). Since P8 there are no gates: a node hidden at the previewed breakpoint (its own visibility or an ancestor's) is dimmed with a closed eye, every row has an eye, and the panel offers to show it there or to select the hidden ancestor (`docs/specs/P8-VISIBILITY.md`).
  - Viewport filtering is per node (§3.2).
- **Panels:**
  - Sections and order come from the registry `sections` plus `display.sectionOverrides`; the groups shown are the node's `allowedGroups` (E18, E19).
  - Each group renders through A's widget for `display.groups.<g>.widget`, with breakpoint and state chips (E26). There is a hover state switcher for groups that have `states` (N9).
  - Visibility rules: `visibleWhen` (TS4, §0.2.8). Appearance groups are hidden when a ref applies (E53).
  - A value with no control (replaced by the style preset, or not offered on the node) is listed under Inactive (§0.2.2).
  - Toggles and options render in their manifest `section`, in manifest order (E50, E51, Q20, Q21). Since P8 only on the nodes they belong to (`node`), and refs likewise.
  - `ref` uses the style picker (A's widget, E52). `refs.card` uses the picker plus an edit link (§0.2.9). `bg` and asset samples use the asset picker (E57); a form sample is a select of the bootstrap's `forms`, «First form» by default (docs/integrations/FORMS-PRESET-LOOK.md §10).
  - The Advanced box shows `extra` with autocomplete from registry classes and brand tokens, and flags the tokens that `extraConflicts` reports (E44, E46, N15).
- **Empty states:** E24.

### 6.2 Widgets (A)
- **One Vue component per `display.groups.*.widget` kind.**
  - Each takes `{group, value: valueKey|null, scope, disabled}` and emits `change(valueKey|null)`. Widgets never touch the store; B wires them to commands.
  - **Colours:** `colorDots` swatches come from `display` plus `brand.vars`; the palette only [owner §0.1.2] (E27).
  - **Box model:** `boxModel` reads registry `boxModel {domain, slot}` (E35).
  - **Preview cascade:** each widget shows the mobile-first cascaded value when the current breakpoint has none, as a dimmed "inherited from <bp>" (E40).
  - **Previews:** pills, weight and variant previews use live brand colours (E34). textSizeList uses `px` and brand tokens (REG5).
  - **Input:** text and number inputs keep local state and commit on blur, Enter or a valid value, so focus is never lost (Q14).
- **Pickers:**
  - the style picker (ref), with thumbnails from `GET preview/<uid>?thumb=1`, "No style", and an edit link (E52);
  - the asset picker, wrapping Craft's element-selector modal and showing the thumbnail from `api/assets/<uid>`.
- **Icon set:** A owns it, as inline SVG components. S references the icons by name in `display`.

### 6.3 Preview (C)
- Covers §4 client side:
  - the frame component and the in-frame bridge (`src/frame/`, built as its own entry `frame/main.ts`);
  - viewport, zoom, pan and scroll (E64–E66);
  - auto height (E67);
  - repeat (E68, N13);
  - previewStates toggles (E56, N14);
  - annotations and the spacing overlay (E69, E70);
  - selection from the preview (E71);
  - the source view (E73) and "open in new window" (E74).
- Absent nodes (gated off, no asset) can be selected from the tree only. Their outline request is a no-op (PV7).

## 7. CP host, presets, read-only, review (S for the page shell, D for the rest)

### 7.1 CP routes (from wave 1)
| URL | Page | Owner |
|---|---|---|
| `fields-library`, `fields-library/presets` | Presets index: the library's components (every component not imported from Figma) by `category`, preset counts, review badge (E86, E87) | D |
| `fields-library/presets/<component>` | A library component's preset grid with thumbnails (E88–E92); create, duplicate, delete, import, default, review. For an imported component, a redirect to its grid under its Figma file, the query kept | D |
| `fields-library/imports` | Imports index: the Figma files components were imported from, then the files only the import line holds, as a table with the count of each station and «Check Figma» | D |
| `fields-library/imports/<fileKey>` | One Figma file's items: its components as cards by `category`, each with its station, and the component sets the import line holds that are not imported yet; a station filter kept in `?station=`; 404 for a file no component comes from and the line holds nothing of | D |
| `fields-library/imports/<fileKey>/<component>` | An imported component's preset grid, the same grid in the Imports context, with its station on the line; 404 when the component does not come from that file | D |
| `fields-library/imports/<fileKey>/<component>/review` | The review page of an import on the line (docs/figma/ASSEMBLY-LINE.md §7); 404 when the component does not come from that file | line |
| `fields-library/imports/<fileKey>/<node>/review` | The review page of a component set the line holds and no package imports yet, `<node>` its Figma node in Figma's URL form (`2087-4348` for `2087:4348`); a redirect to `<component>/review` once a package imports the node; 404 when the line holds nothing of it | line |
| `fields-library/presets/<component>/<uid>` | A library component's preset in the editor (shell from K). For an imported component, a redirect to its editor under its Figma file, the query kept | S (controller and template), K (app) |
| `fields-library/imports/<fileKey>/<component>/<uid>` | An imported component's preset in the same editor, in the Imports context; 404 when the component does not come from that file | S, K |
| `fields-library/presets/<component>/new?variant=<v>[&from=<uid>]` | Create, then redirect to the editor. For an imported component, a GET redirects to its create form under its Figma file, the query kept; a POST is taken where it lands | D |
| `fields-library/imports/<fileKey>/<component>/new?variant=<v>[&from=<uid>]` | An imported component's create form, in the Imports context; it posts there and redirects to the new preset's editor under the file; 404 when the component does not come from that file | D |
| `fields-library/brand` | Brand v2 (wave 3 switch) | E |

The v1 routes (`fields-library` index, `fields-library/module/*`, `edit`, `save`, `preview`, `preview-live`, `mark-for-review`, Brand) are removed by the orchestrator in wave 3, when D's index and E's Brand page replace them. Each wave-1 and wave-2 controller exposes `cpUrlRules()`, and the orchestrator merges it into `BaseFields`. Crumbs point at the component listing (Q31).

**Presets and Imports (2.3.0).** The CP separates the library from the components imported from Figma, so testing many designs never fills the presets pages:
- **Subnav** (`BaseFields::subnav()`, `getCpNavItem()`): Presets (`fields-library/presets`), Imports (`fields-library/imports`) and Brand (`fields-library/brand`). Each listing page sets Craft's `selectedSubnavItem` to its section (the boot's `section`), and the Brand page to `brand`. Craft selects a subnav item only on a URL under the item's own (`subItem.url in craft.app.request.fullPath`, `_layouts/components/global-sidebar.twig`), which is why an imported component's grid lives under `fields-library/imports/`.
- **What an import is** (`figma\build\ImportCatalog`): a site package (outside the plugin's `src/components/`) whose `figma.lock.json` is a readable `figma-lock@1` of its own handle, with a Figma file key (letters and digits), a file name and a node. A package without a lock is no import: a detached one, whose `figma.origin.json` reads (`ImportCatalog::originOf()`, its warnings apart from the locks', `originWarnings()`), is listed under «Imported», and any other is a component of the site's own, «Custom»; a lock that is there but cannot be read makes no import either, and is logged as a warning (`Craft::warning`), never an error. An import is keyed by its file: its name and `lastModified` are those of its most recently changed component in Figma; the imports are sorted by name, then file key.
- **Presets** pages: the sidebar (`<nav aria-label="Presets">`) lists All components, then each component in its block, the boot's `group` (2026-11-19, the owner): the library's components by category; «Custom», the site packages marked own (a fork, wrap or eject of a library component stays in its category); «Imported», what came from Figma, an import or a detached one (`ImportCatalog::originOf()`), by Figma file name and name, a detached one noted «Detached» and an import linking to its grid under `imports/`. The index cards follow the same blocks, «Imported» a block per Figma file, «Imported · <file name>» (2026-11-23, the roadmap's recommended option), and the open-reviews filter and list cover every card. A single-variant grid puts the presets an import made from a Figma file (map.json, `Mapping::presetFiles()`, `source` import) after the rest, a group per file «Imported · <file name>» (the boot's `styleOrigins`), and a file's Imports page lists them under «Styles» (`styles`, `StyleRow`). The Brand heading left the sidebar for the subnav.
- **Imports** pages: the sidebar (`<nav aria-label="Imports">`), as Craft's sources, lists All imports, then a «Figma files» heading and one item per file, its component count muted and its open-review badge as the presets sidebar shows it. All imports is Craft's `data fullwidth` table, most recently changed first, with a visually hidden caption: File (the file page), Components (the count, and «6 modules · 2 globals» muted), Changed in Figma (the newest `lastModified`, in the browser's language and time zone) and Figma (Open in Figma, `https://www.figma.com/design/<fileKey>`). With no import it says how to import one (`figma/pull`, `plan`, `build`, then `up`). A file's page shows its name, Open in Figma and «N components · changed in Figma <date>», then its components as the index's cards (`ComponentCard`, `ComponentGroups`), each with a «Figma node» link (`?node-id=<id, : as ->`), then their open reviews.
- **An imported component's pages** live under its file (`PresetsCpController::componentPath()`: `imports/<fileKey>/<component>`, then `/new` and `/<uid>`), so Craft's subnav selects Imports on each; their `presets/` URLs redirect there with the query kept (`sectionRedirect()`; a POST is never redirected), and a fileKey the component does not come from is a 404. One builder gives every Imports page its crumbs, its ancestors (`importCrumbs()`): Fields Library, Imports past the index, the file below its page, the component below its grid.
  - **The grid**: crumbs Fields Library › Imports › <file name>, the Imports sidebar with its file selected (`aria-current="true"`; the file's own page is `page`), and «Imported from <file name> · Figma node» under the grid's title. Its cards, the redirect after a create, a blocked delete's users and the open reviews link each preset under its own component's section (the listing state's `imports`, by handle).
  - **The editor** (no sidebar): crumbs Fields Library › Imports › <file name> › <component name>, the Imports subnav item. Its page boot adds `urls.imports` and `importedFrom` (handle → file key of every imported component, `EditorController::pageBoot()`); the API bootstrap (`GET api/editor/bootstrap`, API1) has neither and is unchanged, and the editor reads it as every component a library one. The back link goes to the grid and every preset link (a style picker's Edit, a nested preset's link) to that preset's own section (`store/boot.ts`, `presets/imports.ts`, `?p=` safe).
  - **The create form**: the same crumbs and subnav item; it posts to its own URL, Cancel returns to the grid, and a create redirects to the new preset's editor under the file.
  - **The preset picker** of a PresetField opens an imported preset's editor under its file (`PresetField::editorBase()`).
  - A library component's grid, editor and create form are unchanged.
- **External links** open Figma in a new tab (`target="_blank" rel="noopener"`) and say so in visually hidden text.
- **Boot** (`PresetsCpController::boot()`, fields added, none changed): `page` also takes `imports` and `import`; `section` (`presets` or `imports`); `import` (the file of the import page, or of the component page's import, else null); `imports` (`[{fileKey, name, lastModified, components: [{handle, nodeId, category}], openReviews}]`); `urls.imports`; and per component `import` (its file key, or null) and `preview` (`{uid, variant}` of its default preset, else its first by sortOrder, else null: the index card's miniature of a custom or imported component, 2026-11-21). An unknown file boots the imports index.
- **The import line's pages** (docs/figma/ASSEMBLY-LINE.md §7, §9.13–§9.24; `line\LineApi`, `resources/editor/src/line/`):
  - **Boot** (fields added): every page of the Imports section has `line: {files}`, the line's board by Figma file (`LineApi::files()`: `{fileKey, name, imported, counts, items: [{fileKey, nodeId, name, handle, imported, station, openProblems, figmaStatus, figmaSyncedAt, review, commands}]}`), null on the Presets pages; the review page has `page: review`, its `component` the item's handle (null for a set not imported), its `import` the item's file and `review`, the item's view (`LineApi::view()`). The import page also takes a file only the line holds.
  - **The imports table** adds the column Stations: one chip per station that holds an item of the file, in line order, its count and label in the diagram's colour (`--fl-ed-station-*`); and «Check Figma» under Open in Figma, which syncs the file (`POST api/line/files/<fileKey>/sync`), aria-busy and aria-disabled while it runs so the focus stays, then says in the status region what it read and the warnings of the sets on the line. A file only the line holds comes after the imports, named «Figma file <key>», with «N component sets on the line». The sidebar lists those files too.
  - **A file's page** adds «Check Figma»; the station filter, a radio group (`fieldset` «Station»: All and each station, with its count), kept in `?station=` with `history.replaceState`; on each component's card (`ComponentCard`'s `badge` slot, through `ComponentGroups`) its station, its problems to fix and a Review link; and «Not imported yet», a card per set the line holds that no package imports (its review page, its station, its Figma status, its Figma node and the commands that import it, with Copy commands).
  - **The grid** of an imported component adds its station, its problems to fix and «Review this import».
  - **The review page**: the item's name (the component's, else the Figma set's), station, Figma node, sync; Open in Figma, Presets and Open in the editor (the default preset); the verdict (Ok disabled with its reason while a problem is open or sent or the set is not imported; Needs changes; a note for both), or, for a set not imported, the commands that import it; the problems by target (In Figma, In the preset editor, In the importer), those to fix by id with their code, severity, status, message and fix, place (element, breakpoint, source), Figma layer and editor links (`?node=<id>&breakpoint=<bp>`) and their actions (Fixed in + Move, Resolve, Dismiss), the closed ones in a collapsed list; Add a problem (what is wrong, fixed in, element, breakpoint); Hand over (Copy report, and Send to Figma (n) when the site has the Figma channel); the history, newest first. Every action answers the item's view; the status region says what was done; the focus stays on the control that acted, or moves to the next one when the action removed or disabled it. The line's actions are DB-only, so they are there while read-only.
  - **The editor** opens with `?node=<id>` selected through its selection, both side panes shown, and at `&breakpoint=<bp>` when the link gives one (a problem's breakpoint); an unknown element or breakpoint is ignored with a notice (`ViewNotice`).
  - **The editor's Review tab** (ASSEMBLY-LINE §9.27): an imported preset's panel is a tab list, Design | Review (n to fix); the page boot's `line` `{fileKey, nodeId, handle, review}` names its item, read on mount (`GET api/line/items/…`). Review holds the station, the count to fix and Full review (the review page); the selected element's problems (Move, Resolve, Dismiss); Report a problem on the selected element at the previewed breakpoint (`POST …/problems` `{message, target, node, breakpoint}`), the breakpoint tabs marked where the element has problems to fix; and the other elements with problems to fix, each selecting its element at its first problem's breakpoint. The tree marks each element's count to fix. The header has no preset Review for an import unless one is open.

### 7.2 Create, duplicate, delete, import (N2–N5)
- **Create** builds the variant's canonical empty settings, or the settings of `from`.
- **Name and handle:** the handle is a kebab slug, unique per component (P2 §8.1), and the UI validates it (E3).
- **Delete:** §0.1.4, through API5.
- **Import:** a dry run shows the batch report, then the user applies it (P2 §8.5 warnings).
- **isDefault** keeps one default per component (E60).
- Every write is hidden when `canEdit` is false.

### 7.3 Read-only (N6)
- `canEdit` = `allowAdminChanges`.
- When false:
  - the index and the editor show a Craft-style notice;
  - every control is disabled, and save and CRUD are hidden;
  - deep links still open, read-only;
  - the API already refuses (403).

### 7.4 Review (N7, E112)
- **Table:** `fieldslibrary_preset_reviews`, with `id`, `presetUid` (indexed), `status` (`open`/`resolved`), `note` (text), `userId`, `dateCreated`, `dateUpdated` and `uid`. The orchestrator writes the migration from D's spec and migrates the 9 figma_import rows through `legacyUid`.
- **API:**
  - `POST api/presets/<uid>/review` with `{status, note}`. It works when `canEdit` is false, because review is DB-only.
  - `GET api/reviews?status=open`.
- **UI:** a mark or resolve button in the editor header, the open-review badge in the index, and a filter.

### 7.5 PresetField picker (E94)
- **Picker:** the PresetField input becomes a thumbnail combobox with search, built as a separate entry `pages/picker`.
- **Value:** it keeps the field's stored value (the uid).
- **Fallback:** the plain `<select>` stays in the markup as a no-JS fallback.

## 8. Brand v2 (E)

1. **Map v1 first.** Read v1 Brand: the tables, Project Config `fieldsLibrary.presets.brand.{uid}` and `fieldsLibrary.brandColors.{uid}`, `BrandCssGenerator`, `getBrand()` and `CraftTokenSets`. Document the shape in `docs/specs/P4-BRAND.md` before writing code.
2. **Storage.** Project Config is the source of truth.
   - If the existing v1 Project Config paths already hold every Brand value, keep them and stop reading the tables.
   - Otherwise define `fieldsLibrary.brand` (v2) and a migration that copies v1 data. The orchestrator runs it.
   - The v1 tables stay until P5.
   - Writes go through a `Brand` service, refused when `allowAdminChanges` is false.
3. **Colour scale.**
   - The stops are 50, 100, 200, **300**, 400, 500, 600, 700, 800 and 900, plus any stop v1 already generates.
   - They are generated for every scale a token set exposes, so every `--fl-*` colour the registry offers exists (REG9). `CraftTokenSets` reads v2 Brand.
4. **CSS.**
   - `fields-library/brand/export` writes `src/css/_fl-brand.css` from Project Config, deterministically.
   - The site build runs it before `css/export`; the orchestrator changes `package.json`.
   - In dev, a Brand save also writes the file, so the Vite dev server picks it up.
   - The Project Config handlers regenerate the file on apply, as v1 does.
5. **Fonts.** A Twig helper `fl.brandFonts()` outputs the font `<link>` tags, replacing `craft.fieldsLibrary.getBrand()`. The orchestrator edits `_layout.twig`; `frame.twig` uses it too (BR4).
6. **UI.** A Vue page with the v1 behaviours E96–E110 (KEEP) and these fixes:
   - Recalculate marks the page dirty (Q25);
   - dirty is cleared only on success;
   - the preview mirrors the active scales (Q27);
   - read-only is respected.

   Unsaved `--fl-*` values preview live in the page (PV9).
7. **API.** `GET/POST api/brand` uses the P2 envelope and validates fonts, colours and scales.

## 9. Testing
- **Vitest + @vue/test-utils + happy-dom:** every store, command, core function, widget and panel, plus the protocol (with a fake frame).
- **Typecheck:** `vue-tsc --noEmit` passes.
- **Pest:** every new PHP route, service and template change.
  - The P3 parity runs (`parity` and `parity --from=engine`) still PASS: the preview hooks must not leak into site mode.
- **Playwright** (`tests/e2e`, host, Node 20, against `https://fields-library.ddev.site`):
  - Per component, open the editor for one preset per variant, then: change a style (instant patch, then reconcile), toggle a gate, undo and redo, change the breakpoint tab and the preview width, save, reload and check it persisted.
  - Plus: create, duplicate and delete (blocked when in use); read-only mode, using a config override in the test environment only; review; Brand save and CSS output.
  - Every test that writes the DB first takes `ddev snapshot --name e2e-pre` and restores it afterwards. The orchestrator owns the restore script.

### 9.1 Commands (wave 0 setup)
- **Vitest:** `ddev exec --dir /var/www/html/plugins/fields-library npx vitest run`. DOM and Vue tests start with `// @vitest-environment happy-dom`.
- **Typecheck:** `ddev exec --dir /var/www/html/plugins/fields-library npm run typecheck` (vue-tsc, `tsconfig.editor.json`).
- **Editor build:** `ddev exec --dir /var/www/html/plugins/fields-library npm run build:editor`. Output goes to `src/assetbundles/editor/`, and only the entries that exist are built. Pages load their entry with `EditorAsset::registerEntry($view, '<entry>')`.
- **Playwright** (host):
  ```
  cd tests/e2e && source ~/.nvm/nvm.sh && nvm use 20 && npx playwright test
  ```
  Global setup logs in through `ddev craft users/impersonate admin`. DB snapshot and restore: `tests/e2e/scripts/db.sh snapshot|restore` (orchestrator); restore also writes Project Config's files and the site's Brand stylesheet back from the restored database (`project-config/write`, then `brand/export`), since a write spec rewrites them.
- **Pinned toolchain:** vue 3.5.43, pinia 4.0.3, @vitejs/plugin-vue 6.0.9, vue-tsc 3.3.11, @vue/test-utils 2.5.1, vite 7.3.7, vitest 3.2.7, @playwright/test 1.63.0. Vitest's remaining dev-only advisories (tinypool, @vitest/mocker) need Vitest 4, which is a P5 item.

## 10. Verification (verifier, wave 3)
1. **Parity checklist:** every EI §3 row (E and N) is checked live, with its result (PASS, FAIL, N/A) and evidence. The owner confirms the result table.
2. **Quirks:** every EI §4 quirk Q1–Q37 is shown fixed or not applicable.
3. **Tests:** Vitest, vue-tsc, Pest, P3 parity, Playwright, `css/verify` and `npm run build` all pass.
4. **Read-only:** no write path exists when `allowAdminChanges` is false. Checked through the API and the UI.

## 11. P4 gate result and carry-overs (verifier, 2026-10-15)

**Result.** All 131 parity rows (E1–E114, N1–N17) PASS. Of the 38 quirks, 37 are fixed or N/A; Q26 (build-time brand CSS) is the owner's decision.

**Fixes made after the gate:**
- **D1:** the v1 `MainController` is retired, and every action answers 404.
- **D2:** the save-error list no longer shrinks.
- **D3:** Clear on an inactive group is one undo entry (`clearGroup`).
- **D4:** the plugin settings page answers 404 (until 2026-11-14: decision 20's note).
- **D7:** the history getters have contracts.
- **D8:** the preview frames have a focus ring.
- **D9:** the variant count is corrected to 31.

**Live checks:**
- **Read-only** (`CRAFT_ALLOW_ADMIN_CHANGES=false`):
  - update, duplicate, delete, create, import and brand answer 403 `read_only`;
  - validate, the import dry run and review pass the gate;
  - the v1 save answers 404;
  - the editor, index and Brand UI are read-only.
- **Write specs:** V-write-editor (all 31 variants) plus D-write and E-write all pass, run around `db.sh snapshot/restore`.

**Owner feedback (2026-10-15).** The editor, index, Brand page and entry picker are light only; the dark variant is removed (E7).

**To P5:**
- **D5:** derive from data the panel and frame constants that are still hard-coded: `containerDisplay`, the bg section ids, and the nav state names shared with `resources/runtime/nav.js`. **Closed in P5 wave 1 (K2).**
- **D6:** a finer `version` for optimistic concurrency, such as a payload hash, because one-second resolution can let a stale tab through. **Closed in P5 wave 1 (K2):** a payload sha1.
- **Default style preset:** deleting the default style preset of a component is not blocked, although `defaultStyle` nodes use it implicitly (D's open question 4). **Closed in P5 wave 2 (K2b):** those nodes now count as users (`via: default`, see the P5 note on API5 in §2), so the delete is refused, from the API and from the console.
- **Vitest 4:** upgrade it to clear the dev-only tinypool and @vitest/mocker advisories. **Closed in P5 wave 1 (K2):** 4.1.11, `npm audit` 0.
