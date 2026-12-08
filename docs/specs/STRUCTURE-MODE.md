# Structure mode (spec, v1)

Status: **approved by the owner** (2026-11-26, with the four decisions of §12). Normative: changes go here first, then
into code. The review it comes from is the owner-approved artifact «Modo Estructura» (AN32afK9DefQJ4iaUXNQdn). It builds
on the Divi-builder study (artifact U8J6LVt2qydLh7xmRna8Mx, option C). The owner decided to ship it in v1.

## 1. Objective

A developer or site builder working locally makes a block of the site's own without writing its files: in the
preset editor, a **Structure** mode beside today's look editing (the **Look** mode) adds, moves and removes the
component's elements, previews them live, and on **Apply** writes the component's package and its content migration.

- **The user:** an admin of a Fields Library site, in a development environment (the plugin's user is a developer
  working locally; `feedback: practical for plugin users`).
- **The three layers stay apart:**

  | Layer | What it holds | Who edits it, where |
  |---|---|---|
  | Content | the block's texts, images and links | the entry, in any environment |
  | Look | the preset's values | the preset editor's Look mode, in dev (Project Config) |
  | Structure | the component's elements and their order | the preset editor's Structure mode, in dev (files and a migration) |

- **Success** is a component made from a blank canvas in the CP:
  - it is applied, migrated with `craft up`, filled in the entry editor and rendered on the site;
  - it is styled in Look mode like any component;
  - it is deployed by git and `craft up` with production read-only;
  - a second structure change keeps every stored preset valid and every stored content.

## 2. Scope

### 2.1 The eight rules (from the review)

1. **Inside the editor.** Structure is a mode of the preset editor (tree, preview, selection, undo), not a second
   tool.
2. **The unit is the component.** A blank canvas creates a component; no per-page or per-block structure.
3. **Explicit Apply.** Edits are a draft with a live preview; nothing is written until Apply. Apply writes the
   package and at most one migration.
4. **Removing is hiding.** An element whose field holds stored content cannot be removed: the refusal names where;
   hiding it in a preset (P8 visibility) is the lossless alternative.
5. **The palette is the kit and the library's fragments.** Nothing else can be added (§4.2).
6. **Lists from the first version.** A group of elements can repeat (a Matrix field and its item entry type).
7. **Only what Structure mode owns is edited in Structure mode.** See the correction in §2.3.
8. **Security lock.** The CP writes PHP and Twig files, so the gate and the writers are strict (§7).

### 2.2 Not built in v1

- Free drag and drop on a page, absolute positioning by dragging, on-canvas content editing, AI in the CP.
- Structure editing of library components, of imports (attached or detached) and of hand-written site packages
  (§2.3).
- Nested lists (a list inside a list's item), forms, carousels, tabs, popups, video players with controls: the
  library's own components cover them.
- A draft kept across page loads (the editor warns before leaving with unapplied changes).
- Running the migration from the CP: the person runs `craft up` after a snapshot, as with every package
  (precedent: an import's form placement, `figma/FormPlacementApi`).
- Sharing the template writer with the Figma importer (its writers stay as they are; a later refactor may share it).

### 2.3 Correction to the review's rule 7

The review said a library component would be forked and an import detached, then edited in Structure mode. The code
says otherwise: a library component's template is hand-written Twig (loops, fragments, conditions, runtime hooks), and
a detached import's template was written by the importer from Figma roles. Neither can be read back into an editable
structure without guessing, and rewriting them would destroy their hand edits.

So, the source declares and the code translates:
- A package **made by Structure mode** carries its source, `structure.json` (§4.1). Its `component.php`,
  `templates/default.twig` and `content-model.json` are generated from it and never edited by hand, the way
  `figma.lock.json` marks an import the importer owns.
- **Every other component** (the library's, imports, hand-written site packages such as `key-figures`) keeps today's
  ladder: presets in Look mode, and wrap, eject, fork or detach in code (P2-CONTRACTS §1.6). The editor shows no
  Structure mode for them.

## 3. User flow

1. **New component.** The presets index's «Custom» block gets **New component** (admin, dev): a name and an engine
   (`modules` or `sections`). It writes a package whose `structure.json` holds one root box, and its migration, then
   opens the editor in Structure mode. It is `components/create`'s job, done from the CP and from a structure.
2. **Build.** In Structure mode:
   - the right panel is the palette and the selected element's structure properties: label, tag, list size in the
     preview;
   - the tree adds an element inside or after the selection, moves it up, down, in or out, duplicates and removes it.
     Every action is keyboard-operable;
   - the preview shows the draft structure with its placeholders. Look mode still works on the draft's elements.
3. **Apply.** The header shows «Unapplied changes (n)», **Apply** and **Discard**. Apply:
   - validates;
   - refuses removals that would lose content;
   - writes the package;
   - updates the component's stored presets;
   - writes or updates the migration;
   - answers with the files and the next step: «take a snapshot, then `craft up`».
4. **Fill and use.** After `craft up`, the block type is in its engine's «New» menu (group «Custom»), its fields in
   the entry editor, and it renders on the site like any component.

## 4. Design

### 4.1 The structure document (`structure.json`, schema `fields-library-structure@1`)

The package's source of truth. It is data only, validated on every read and write.

```json
{
  "schema": "fields-library-structure@1",
  "handle": "pricing-cards",
  "name": "Pricing cards",
  "engine": "modules",
  "root": { "id": "root", "kind": "box", "tag": "div", "label": "Section", "children": [
    { "id": "title", "kind": "title", "tag": "h2", "label": "Title" },
    { "id": "plans", "kind": "list", "label": "Plans", "preview": 3, "item": { "id": "plan", "kind": "box", "tag": "div", "label": "Plan", "children": [
      { "id": "planName", "kind": "text", "tag": "p", "label": "Plan name" },
      { "id": "planButton", "kind": "button", "label": "Button" }
    ] } }
  ] },
  "retired": []
}
```

- **Ids:**
  - camelCase, the manifest's `NODE_ID` rule, unique in the document;
  - generated once from the label when the element is added, and never renamed: presets and the content model key on
    them;
  - a label edit changes the label only.
- **Limits:**
  - at most 120 elements and 8 levels;
  - labels of at most 60 characters, letters, digits, spaces and basic punctuation;
  - one level of list (no list inside a list's item);
  - the root is a box.
- **`retired`:** the lists Apply removed. Their Matrix field and item entry type are deleted by the package's
  migration once empty (§4.5). It is declared, so production removes what dev removed without deducing it.

### 4.2 The palette (what each kind generates)

| Kind | Palette name | Node | Prop and content (kit, `PackageModel::KIT`) | Template |
|---|---|---|---|---|
| `box` | Box | `div`, or `section`, `article`, `header`, `footer`, `aside` | none | the element and its children |
| `title` | Title | `h1`–`h6` or `p` | `inlineText` (`fl_inline_text`); the first title is the manifest's `heading` and the block gets «Title tag» (`headingTag`) | `fl.inline()` in `c.tag()` |
| `text` | Text | `p` or `span` | `text` (`fl_simpleLabel`) | the escaped value in `c.tag()` |
| `longText` | Long text | `p` | `longText` (`fl_excerpt`) | the escaped value |
| `richText` | Rich text | `div` | `richText` (`fl_simple_rich_text`) | `fl.richText()` |
| `inlineText` | Inline text | `p` or `span` | `inlineText` (`fl_inline_text`) | `fl.inline()` |
| `image` | Image or video | the image fragment (`use: image`, with `animation: true`) | `image` (`fl_image_video`), and `animation` (`fl_animation`) | the image fragment's include |
| `button` | Link or button | the button fragment (`use: button`) | `link` (`fl_link`) | the button fragment's include |
| `list` | List | its item (a box, `item: true`) | a Matrix field and its item entry type of the item's own content elements | `{% for item in p.<list> %}` around the item |

Each content element's placeholder is its label, a list's preview repeats `preview` items (1–8), and an image previews
the kit's sample image. The new elements' starting look is the palette's: a box lays out as a column with the Brand's
gap, a title takes `h2`'s text style and `ink`, a text `body-md` and `ink-body`, and a button the default button style.
Every value is editable in Look mode, as P15 requires.

### 4.3 The writers (pure, deterministic)

`packages\structure\` is new and pure: the same document gives the same bytes. Its parts:

- **`StructureDocument`:** reads and validates a document; its codes are listed in §4.7.
- **`ManifestWriter`:** document → manifest array → `component.php` through `figma\build\PhpArray::export()`. It writes
  data only; the header comment carries only the handle and a fixed sentence, `inert()`-filtered.
- **`TemplateWriter`:** document → `templates/default.twig`, by the rules of the importer's markup. The root is
  unguarded; every other element is guarded by `c.visible('<id>')`, and a content element also by its value; texts go
  through `c.tag()`; fragments through their includes; a list loops. It writes only ids it generated, Twig tags from
  a fixed set, and no text a person typed: labels and placeholders live in the manifest, written by `PhpArray`.
  `tests/Looks/NoTemplateLooksTest` holds its output to the same rule as every template.
- **`ContentModelWriter`:** document → `content-model.json` (`content-model@1`, `PackageModel::complete()`
  derivations): the entry type, the PresetField, a kit instance per content element, and a Matrix and item entry type
  per list.
- **`PresetWriter`:** the package's `presets/default.json` from the palette's starting looks.

The importer's `PackageBuilder` stays as it is (§2.2).

### 4.4 Preview of a draft

`POST fields-library/api/structure/preview` takes `{document, settings, states, repeat}`. `StructurePreview`:
1. validates the document;
2. writes its generated files (`StructurePackage::files()`) to a scratch folder of its own,
   `storage/runtime/fields-library/structure/<sha1 of the files>/_fl/<handle>/`, outside every package;
3. renders them with the engine that renders a package that is not installed,
   `figma\verify\PreviewRenderer::engineFor()`.

That engine is the importer's proven path, used by `figma/render`, figma-verify and «Check automatically». It serves
the site's components plus that folder, which wins its handle.

- Neither Craft nor a package is written.
- Keying the folder by the files' hash keeps PHP's opcache from serving a stale manifest.
- Draft folders older than a day are removed. Only folders named by a hash are; nothing else under the root is
  touched.

(Amended in phase 0's plan, approved 2026-11-26: the spec first planned an in-memory render through a new
`RenderEngine` entry, but the importer's path needs no engine change.)

- The editor keeps the draft document in its store. Look commands run against the draft's manifest, and history
  snapshots hold the document beside the preset, so undo and redo cover structure edits too.

### 4.5 Apply

`POST fields-library/api/structure/<component>/apply` takes `{document, expectedHash}`, behind the gate of §7, in
this order. Nothing is written before step 4:

1. Validate the document; refuse a stale `expectedHash` (the package's `structure.json` changed since the editor read
   it) with 409 `version_conflict`.
2. **Content guard.** For each content element the document drops (by id) and each list it retires, check that no
   element holds a value:
   - for a field instance, any entry, draft or global set, not a revision or trashed, whose field layout element holds
     a non-empty value;
   - for a list, any nested entry of its Matrix field owned by such an element.

   On a find, refuse with 409 `in_use` and the places (entry titles and CP links, at most 20). This is a new helper in
   `services\Usage`, built on the `craftValues()` pattern and the entries table's `fieldId` for lists.
3. Generate the files (§4.3) and validate them as a package (`PackageValidator::check()`, a preview render included).
4. Write `component.php`, `templates/default.twig`, `content-model.json`, `presets/default.json` and `structure.json`
   atomically: a temporary folder in the package's parent, then a rename. The previous files are kept until the end,
   so a failure restores them.
5. **Stored presets.** Every stored preset of the component loses the settings of dropped nodes, and gains each new
   node's starting look, through `PresetManager::save()` with its version. This is a site component's own mechanism:
   `AddedNodesUpgrade` and `RemovedNodesUpgrade` hold the plugin's components only.
6. **Migration.** `MigrationWriter::plan()` and `apply()` with the component kind: a new migration only when
   `content-model.json` changes, the package keeping one, as today. Its `safeUp()` runs
   `PackageInstaller::install()`, which now also deletes each `retired` list's Matrix field and item entry type once
   it holds no entry, and refuses otherwise.
7. Answer `{files, migration, presets, apply}`, where `apply` says «take a snapshot, then `craft up`».

A change the content model does not see (a tag, a box, the order of boxes) needs no migration: the site reads the
new files at once. Adding, removing or reordering a content element changes the entry's fields, so it writes one.

### 4.6 Editor

**The server gives the editor its rules once.** `pageBoot()` adds `structure` only when the component's package has
`structure.json`, the user is an admin, devMode is on and admin changes are allowed. It holds:
- `{document, hash}`;
- `palette` (each kind's label and tags);
- `reserved` (Craft's reserved handles) and `renames` (`Modeler::RENAMES`), for ids;
- `limits`.

The server validates everything again. The presets index's boot says `structure: true` under the same gate.

**`resources/editor/src/structure/`:**
- `document.ts`, pure operations on the document;
- the store: mode, applied, draft, selection, its own undo and redo, dirty;
- `api.ts`, through `send()`;
- `elevated.ts`, `Craft.elevatedSessionManager`;
- the tree, the panel, the header's actions and the dialogs, as one dynamic chunk, so the editor entry stays within its
  149 KB.

**Four rules keep the Look side as it is** (phase 2's plan, approved 2026-11-26):
1. **Look edits wait while structure changes are unapplied.** Switching to Look asks to apply or discard them first,
   so the Look side works on the applied manifest only. The draft preview merges each new node's starting look into
   the preset's settings on the server (`StructurePresets::upgrade()` against the applied document), so new elements
   preview as they will apply.
2. **Apply needs the preset saved.** After it, a result dialog (the files, the migration, «take a snapshot, then
   `craft up`») reloads the editor, so the boot, the manifest and the presets are fresh.
3. **New component also installs the package's default preset.** That is a Project Config write like a preset save,
   not a migration. The editor opens it at once in Structure mode, and the block type arrives with `craft up`.
4. **«Unapplied changes»** is a dirty flag, with no count.

**Modes and panes:**
- A Look | Structure switch in the header.
- In Structure mode, `resolvePanes()` shows the structure tree (WAI-ARIA tree; a toolbar with Add, Move, Indent,
  Outdent, Duplicate and Remove, each with its key) and the structure panel (the palette and the element's label, tag
  and list preview).
- The preview posts to `structure/preview` while the draft differs.
- Shortcuts follow the mode.

The editor's strings are English, as every editor string is (it has no translation layer).

### 4.7 Errors (codes, each with a sentence in the catalogue)

- **Document** (`StructureDocument::CODES`): `structure.schema`, `structure.field` (a property missing, unknown or of
  the wrong type), `structure.handle`, `structure.root`, `structure.kind`, `structure.tag`, `structure.id` (also a
  handle Craft reserves, for an element that becomes a field), `structure.duplicate_id`, `structure.label`,
  `structure.depth`, `structure.size`, `structure.nested_list`.
- **The API** (`StructureApi`, in the plugin's envelope; messages in English, as every endpoint's):
  - the gate: `forbidden` (not an admin), `dev_only` (no devMode), `elevated_session` (create and apply), and the
    API's own `read_only` and `method_not_allowed`;
  - create: `handle_taken`, `conflicts`;
  - apply: `not_found`, `not_structure`, `version_conflict`, `structure.field` (a change of handle or engine),
    `in_use` (with `data.places`), `invalid_package` (the validator's problems), `write_failed` (files written back),
    and the warning `preset_not_saved`.
- **The package validator:** `structure.drift` (a file that differs from what `structure.json` writes) and
  `structure.document`.

## 5. Commands

```bash
# plugin checks (host, from plugins/fields-library)
./vendor/bin/pest                                   # full suite; tests/Structure/* for this work
./vendor/bin/phpstan analyse --memory-limit=4G      # «[OK] No errors»
ddev exec --dir /var/www/html/plugins/fields-library npx vitest run
ddev exec --dir /var/www/html/plugins/fields-library npm run typecheck
ddev exec --dir /var/www/html/plugins/fields-library npm run build:editor    # commit src/assetbundles/editor/
FL_UPDATE_GOLDENS=1 ./vendor/bin/pest tests/Structure/WritersGoldenTest.php  # the writers' goldens

# a structure package on a site (after Apply)
ddev snapshot --name pre-<handle>-structure
ddev craft up
ddev craft fields-library/components/validate <handle>
ddev craft fields-library/css/export && ddev npm run build

# browser suite on the fixture site (write specs between db.sh snapshot and restore)
cd plugins/fields-library/tests/e2e && FL_E2E_BASE_URL=https://fields-library-e2e.ddev.site FL_E2E_SITE_ROOT=… npx playwright test specs/S-write-structure.spec.ts --project=chromium
```

`fields-library/components/validate` and `components/check` learn `structure.json`: validate checks that the generated
files equal what the document generates, and check reports a structure package as «own (structure)».

## 6. Project structure

- `src/packages/structure/`: `StructureDocument`, `ManifestWriter`, `TemplateWriter`, `ContentModelWriter`,
  `PresetWriter`, `StructureApply`, `StructurePreview`.
- `src/controllers/ApiController.php`: `structure/preview`, `structure/apply`, `structure/create`, behind
  `ApiEnvelope`'s gate and §7.
- `src/services/Usage.php`: the per-field and per-list content check.
- `src/packages/ContentModelApplier.php` and `PackageInstaller.php`: `retired` lists.
- `src/packages/Scaffold.php`: its name in a PHP comment goes through the same filter (§7).
- `resources/editor/src/structure/`: the store, commands, `StructurePanel.vue`, tree actions and the preview hook.
- Tests:
  - `tests/Structure/*` (Pest) and `tests/fixtures/structure/*` (documents and their golden packages);
  - `resources/editor/tests/structure/*` (Vitest);
  - `tests/e2e/specs/S-write-structure.spec.ts` and `S-structure.spec.ts` (read-only refusals).
- Docs: this file; the user guide's «Build a component in the CP» (`docs/guide/extending/`); CHANGELOG; the site's
  CLAUDE.md; the `fields-library-component` skill (when to use Structure mode, when code).

## 7. Security (normative)

The feature turns a CP request into PHP and Twig files. Patterns: `docs/internal/patterns/SECURITY-PATTERNS.md` §1 (generated code
embeds no outside text), §4 (ownership by uid), §5 (a file you are given is untrusted), §8 (a dev tunnel exposes one
path) and §12 (authorization belongs to the lookup).

- **Gate, on every structure endpoint:**
  - an admin with the plugin's permission;
  - `allowAdminChanges` true and Craft's `devMode` on;
  - POST with Craft's CSRF;
  - an elevated session (`requireElevatedSession()`) for Apply and New component.

  The ddev share scope already answers 404 to the CP and the API through the tunnel; a test pins that the structure
  routes are not in its allowlist.
- **Writes:**
  - only inside `siteComponentsPath/<handle>/` and the site's migrations folder;
  - the handle passes `ManifestLoader::HANDLE`, and the resolved path is checked to stay inside its root;
  - a package without `structure.json` is never written by Structure mode.
- **Code from data only:**
  - PHP through `PhpArray::export()`;
  - comments through `inert()`;
  - Twig from `TemplateWriter`'s fixed vocabulary of ids it generated;
  - nothing a person typed reaches a template or code outside a `PhpArray` string;
  - `Scaffold::manifest()`'s raw name in a comment is fixed the same way, with a test.
- **The preview** compiles only `TemplateWriter`'s output, never a template sent by the browser.
- **Before merging:** an independent security review of the diff, its findings fixed and tested.

## 8. Code style

Each PHP method carries its `// Pre:` / `// Post:` contract; each exported TypeScript function and composable its
TSDoc `@pre` / `@post`. Comments give rationale only.

```php
// Pre:  $document is a validated structure document (StructureDocument::read())
// Post: returns templates/default.twig: the root unguarded, each other element behind c.visible() (and its value for
//       a content element), a list's item inside its loop; only generated ids and the fixed tag set, so no text a
//       person typed reaches the template
public static function template(array $document): string
```

Editor changes are commands only (never a direct store mutation); Vue in `<script setup lang="ts">` with scoped styles
on the CP's variables, light only.

## 9. Testing strategy

- **Pest:**
  - `StructureDocument`: every code of §4.7, limits included;
  - the writers' goldens: about eight documents covering every kind, a list, the first title as heading, tags and
    retired lists;
  - the generated package passes `PackageValidator`, renders in preview and on the site, and its template passes
    `NoTemplateLooksTest`;
  - the content guard: field, list, drafts counted, revisions and trash ignored;
  - Apply's order, its atomic write and restore on failure, the stale hash, and stored presets kept valid;
  - `retired` lists: removed when empty, refused otherwise;
  - the gate: non-admin, read-only, devMode off, no elevated session;
  - `Scaffold`'s name filter.
- **Vitest:** structure commands (each with undo and redo), the store's change count, id generation, tree actions and
  focus, the panel, the preview switch.
- **Playwright:**
  - `S-write-structure` (between `db.sh snapshot` and `db.sh restore`): New component, add a title, a text, an image, a
    button and a list of three; preview; Apply; `craft up`; fill the entry; the site renders it; style it in Look
    mode; remove an element with content (refused), hide it instead;
  - `S-structure` (read-only): no Structure mode on a library, imported or hand-written component, or when read-only;
  - `H-a11y-cp`: the mode's states.
- **Full gates** before each merge: the full Pest suite, phpstan, Vitest, typecheck, the bundle budgets and the
  read-only Chromium suite.

## 10. Boundaries

- **Always:**
  - each slice has its own plan in plan mode, approved before code, with tests first;
  - every DB or Project Config write on fields-library-web is preceded by a `ddev snapshot`;
  - commit the editor bundle with runtime and editor changes;
  - stage explicit paths.
- **Ask first:**
  - a change to the importer's `PackageBuilder` output, which would move its goldens;
  - a change to `MigrationWriter`'s one-migration-per-package rule;
  - raising a bundle budget;
  - any new kit field.
- **Never:**
  - write a package that has no `structure.json`;
  - put text a person typed into a template or into PHP outside `PhpArray`;
  - run a migration from a web request;
  - delete stored content;
  - push without «sube».

## 11. Success criteria

1. On the fixture site, `S-write-structure` passes: a component made from a blank canvas, applied, migrated, filled,
   rendered on the site and styled in Look mode, with no hand edit of any file.
2. `components/validate <handle>` passes for every structure package the specs make, and its files equal what its
   `structure.json` generates.
3. A second Apply that adds, moves and removes elements leaves:
   - every stored preset of the component valid (`SettingsValidator`, no `unknown_node`);
   - every stored content readable;
   - at most one new migration, and none for a template-only change.
4. Removing an element or list with content is refused with its places, and nothing is written.
5. The gate refuses each missing condition of §7 with its code, as tests show.
6. The independent security review finds nothing unfixed.
7. The full gates of §9 pass; the editor entry stays within 149 KB and the CP pages meet WCAG 2.2 AA (`H-a11y-cp`).

## 12. The owner's decisions (2026-11-26)

1. **Rule 7 corrected (§2.3):** approved. Structure mode edits only the components it made; the library's, imports
   and hand-written packages keep the code ladder.
2. **New elements in every preset:** approved. An element added in Structure mode shows, with its starting look, in
   every stored preset of the component; the person hides it per preset where it does not belong.
3. **Gate:** approved. Structure mode also needs Craft's `devMode`, and an elevated session for Apply and New
   component, besides admin and `allowAdminChanges`.
4. **Migration:** approved. Apply writes the migration and the person runs `craft up` after a snapshot; Apply does
   not run it.
