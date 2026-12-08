# Page templates (spec)

Status: **approved by the owner** (2026-11-29, with the decisions of §7). Normative: changes go here first, then into
code. Each phase gets its own approved plan before code. Both parts ship in v1.

## 1. The problem

The preset editor shows one block alone. How blocks sit together on a page (the space between Sections, where a
band's background starts, the rhythm of the whole page) shows only on the page itself, once someone has filled it in
the entry editor.

On 2026-11-29 the landing's tabs ran into the Figma band below them (0 px), because that band's Section was on
«None». Fixing it meant finding which preset the entry had chosen, changing it, and reloading the page to look. The
owner asked for templates where presets are put together and seen whole, and for pages that are either tied to a
template (the editor cannot change its presets) or free.

Two needs, which can ship apart:

- **A. See presets together while designing them.** A template is a page made of Sections and blocks, each on a
  preset, viewed whole, and each preset edited with the rest of the page around it.
- **B. Decide, per page, who chooses its presets.** A page tied to a template takes the template's structure and
  presets, and its editor writes content only. A free page is today's page.

## 2. How others do it

| Product | The stored composition | Given to a page | Locked for editors | When the composition changes |
|---|---|---|---|---|
| WordPress | Patterns (synced or not) and template parts [W1–W4] | Inserted. An unsynced pattern is a copy; a synced pattern stays linked | `templateLock: "contentOnly"` since 6.1. In 7.0 unsynced patterns and template parts open content-only by default [W2, W4] | A synced pattern changes everywhere. Overrides (6.6) keep each instance's own content [W3] |
| Divi 5 | Theme Builder templates; Divi Library layouts, sections and modules [D1, D2] | Assigned by conditions (pages, post types, categories…), or a Library layout inserted as a copy | A global element stays in sync. Selective Sync picks which settings sync [D2] | Assigned templates change everywhere they apply |
| Elementor | Template library; Theme Builder single templates [E1, E2] | Inserted (a copy), or applied by display conditions | Pro's role manager lets a role edit existing content only, not styling or layout [E3] | Theme Builder templates change everywhere they apply |
| Webflow | Page templates with page slots [F1] | A static page made from the template | In Edit mode a person changes content, never design. Designers set each element's editing permissions [F1, F2] | Pages follow their template; editors add components only inside slots |
| Craft CMS | None in core. Plugins such as Content Templates offer starting content per entry type [C1] | Chosen when a new entry is made (a copy) | No | No link: a copy |

Three patterns recur:

1. **A copy to start from** (Elementor's insert, Craft's Content Templates, WordPress's unsynced patterns).
2. **A linked composition with content slots** (WordPress's synced patterns with overrides, Divi's Theme Builder,
   Webflow's page slots).
3. **A content-only lock**, set on the composition (WordPress, Webflow) or on a role (Elementor Pro).

The owner's request is pattern 2 with the lock of pattern 3, and a free page beside it. Pattern 1 comes with it for
free: «New page from template».

## 3. What Fields Library already has

These are code facts, checked on 2026-11-29 against plugin `a0f9e0bb`.

- **The renderer draws Sections and their blocks from any object graph, not only from entries.** A page renders
  through `fl.renderBlocks()` → `RenderEngine::renderBlocks()` → `renderBlock()` → `renderPreset(…, mode site)`
  (`src/render/RenderEngine.php:141–247`). `SiteReader` reads arrays and objects alike (`src/render/SiteReader.php:154`),
  so the tests render Sections with modules from fakes.
  - **Compositions are already built this way.** `figma\build\DemoContent` builds a page's Matrix values from each
    component's placeholders (`section()`, `module()`). This site's landing migration and the E2E seed compose pages
    the same way.
- **The editor's preview frame renders one component per request** (`PreviewController`, POST `preview`, GET
  `preview/<uid>`).
  - A Section preset previews an empty modules box: its placeholder is a string, not a list
    (`tests/golden/v2/section/vertical-default.preview.html:21`).
  - A render nested in another (today only Testimonials' card) is marked foreign: «Edit it in its own editor».
  - Nothing is drawn around the edited block.
- **Presets live in Project Config** (`fieldsLibrary.componentPresets`). They have a handler, a cache table, an
  opaque version (`PresetVersion`, which the Brand reuses) and a read-only mode outside dev.
- **The delete guard knows two kinds of preset user:** content and presets (`services\Usage`, `presets\UsageSource`).
  A template would be the third.
- **A PresetField stores a preset uid.**
  - No field is locked anywhere: every edit condition is null.
  - The plugin listens to no element save.
  - Craft's static (disabled) input is honoured by the picker (`picker/PresetPicker.vue:27`).
- **A CP page of its own** follows the Brand page's pattern: a controller, a twig page, a Vue entry in
  `vite.editor.config.ts`, and a subnav item.

## 4. Proposal

### 4.1 A template (Project Config)

`fieldsLibrary.templates.<uid>`: `{handle, name, sortOrder, sections}`, one map from which Craft writes
`config/project/fieldsLibrary/templates/<handle>--<uid>.yaml` per template (`templates\Template`).

- **`handle`** follows a preset handle's rules (`presets\PresetHandle`) and is unique among templates. **`name`** is
  required. **`sortOrder`** orders the list.
- **`sections`** is a list. Each Section is `{id, preset, modules}`, where `preset` is the uid of a `section` preset
  of any variant, a popup layer included.
- **`modules`** is a list. Each block is `{id, component, preset}`:
  - `component` is a component the modules engine renders (its manifest's `craft.engine` is `modules`: the library's
    modules, the site's own and imported ones);
  - `preset` is the uid of a preset of that component.
- **The ids are slots:** uuids, each once in the template (a missing one is given). A linked page's Sections and
  blocks name the slot they fill (§4.6).
- **No content:** a page's anchors, headings and texts are its own (§4.6). A template is presets only.

`templates\TemplateValidator` holds these rules, with the preset domain's error codes at field paths
(`sections.1.modules.0.preset`). `templates\TemplateManager` writes them: read straight from Project Config, as the
Brand is (no cache table), each template with an opaque version, the sha1 of its canonical payload, that a write sends
back as `expectedVersion` (409 `version_conflict` when stale). Writes refuse while admin changes are off.

A template references presets by uid only. So the delete guard gains its third kind of user: a preset that a template
uses is refused deletion, and the refusal names the template. Templates travel with the site in git, and a template
export carries the presets it uses, as a preset export does.

### 4.2 Seeing a template

The page is drawn as a page draws it.

- **The Sections:** `templates\TemplatePage` builds them as in-memory blocks: typed and bound as the Section's manifest
  says (`craft.entryType`, `craft.presetField`, the modules prop's source). The renderer reads them in site mode
  (`render\SiteReader` reads plain objects). So their spacing, background and dividers are the real ones, and their
  heading, with no text, is left out as on a page.
- **The blocks:** each is a `render\views\PreviewBlock` (component, preset), which `RenderEngine::renderBlocks()` draws
  from its preset's placeholders and samples in preview mode, with the preview's hooks.
- **The frame:** `PreviewController` puts them in the preview frame (`preview/frame.twig`: the site's CSS and runtime,
  the Brand CSS and fonts), between the site's header and footer (`BaseFields::siteGlobals()`, `renderGlobal()`).
  - `GET fields-library/templates/<uid>/preview` draws a stored template (the list's miniatures).
  - `POST fields-library/templates/preview` draws a draft, its Sections and blocks alone checked
    (`TemplateManager::validateSections()`), so a draft not yet named still previews. A 400 envelope carries their
    errors.

### 4.3 Composing a template in the CP

A **Templates** page sits in the subnav, between Presets and Imports (`controllers\TemplatesController`, the editor entry
`templates`, its budget 58 KB gzipped).

- **The list** (`fields-library/templates`): each template a card with its page's miniature (`PresetThumb` over its
  preview), its name and how many Sections and blocks it holds, opening its page; **New template**; **Delete**, confirmed
  in a dialog and sent at the template's version.
- **A template's page** (`fields-library/templates/new`, `fields-library/templates/<uid>`):
  - its name, and its handle, which follows the name until it is edited;
  - its outline: each Section with its Section preset, and its blocks, each with its component's sketch, name and
    preset (`SelectMenu`);
  - **Add a Section** (on the Section's default preset) and **Add a block** (a dialog of the modules, each with its
    sketch; the block starts on its component's default preset);
  - **↑**, **↓** and **✕** on each row, and Alt+↑/↓ and Delete on its tools; a moved row keeps the focus.
- **Undo, redo and save:** the draft's own history (100 steps, `templates/store.ts`), with the editor's shortcuts.
  - **Save** sends the draft at the stored version; a 409 says it changed elsewhere.
  - A new template's page moves to its own address once saved.
  - Leaving with unsaved changes asks first.
- **The preview** is an iframe whose document is the draft's page, drawn again 300 ms after the last change, its scroll
  kept. **Desktop**, **Tablet** and **Phone** show it at 1280, 768 and 390 px, scaled to the column.
- **Read-only:** Craft's read-only notice shows, every control is disabled, and nothing is sent.

### 4.4 Editing a preset in context

The preset editor opens with a page around the edited block: a template, or a real page (§4.5). This is the view that
catches a 0 px case as it is made.

- **The address** is the editor's own with the page and the slot edited in it:
  `presets/<component>/<uid>?context=template:<uid>&slot=<slot id>` or `?context=entry:<id>&slot=<block id>`. The
  server resolves it (`templates\PageContext`): the page must exist, the person must be allowed to view it, and the slot
  must hold the edited preset. Otherwise the editor opens on the preset alone and says why (`contextNotice`). An
  imported component's redirect keeps the query.
- **The frame** shows the whole page: the site's header, the page's Sections and the footer. The site's popups are left
  out, as on a template's page. It holds three kinds of blocks (`render\EditStage`, `RenderEngine::renderBlocks()`):
  - **The stage**, the edited block, carries the editor's hooks and draws the draft as the editor changes it.
  - **Mirrors**, the page's other blocks on the same preset, draw the draft after each server render, since a preset
    used twice changes in both. They carry no hooks.
  - **Every other block** draws as stored, without hooks, and is named for a click by its component, preset and slot.
- **The bridge** works on the stage alone. A swap replaces the stage and its mirrors and leaves the rest of the page
  as it is. The preview states and tabs apply inside the stage. The page scrolls inside the frame, which keeps the
  canvas height, and it opens scrolled to the stage, below the site's header.
- **Another block clicked** brings a notice, «<Component · preset> is another preset. Edit it here», which opens that
  preset on the same page at that block's slot.
- **Where it opens from:**
  - a template's row, **Edit preset**, once the template is saved;
  - the editor's **View in context**: the templates and pages that use the preset, each once, at its first slot;
  - an entry's preset picker, **Edit preset**: the saved preset on the block's canonical page, when the page has a URL;
  - another block clicked in the view.
- **The panel, tree and commands** are the editor's own: nothing new to learn.
- **Cost:** the page renders once, when the editor loads. A change renders only the stage and its mirrors
  (`POST preview?format=json` with `context` and `slot`, which answers `{html, notes, mirrors}`). **Open in a new
  window** draws the whole page with the draft.

### 4.5 A real page in the same view

The view in §4.4 takes a page as its source as well as a template: the Home with its own content.

- **Use:** a person opens a page from the editor's **View in context** or from a block's preset picker in the entry
  editor, clicks any block, and edits its preset with the page around it.
- **The source** is the page's canonical entry in the current site. Its blocks draw in site mode with their own content.
  The stage draws in site mode too, with the editor's hooks (the render option `hooks`), so its real content and site
  behaviour stay. A draft's changes show once the entry is saved.
- **Cost:** no stored object; the same machinery.
- **Why:** it fixes a page where it is, and it shows real text lengths, which placeholders do not.

### 4.6 Linking a page (phase B)

A page gets a field **Template** (`fl_page_template`, `fields\TemplateField`): a template's uid, or nothing for a free
page. The plugin migration of schema 2.27.0 puts it after the page entry type's title (`install\PageTemplateUpgrade`),
and the install bundle carries it.

- **A linked page's Sections and blocks fill the template's slots in order.** Each names the slot it fills in its own
  preset field, which holds `template:<template uid>:<slot id>` instead of a preset uid (`templates\TemplateSlots`).
  - **Why there:** the value travels with the block through drafts, revisions and copies, as every field value does,
    and no new field goes on the library's and the packages' entry types.
  - **The renderer** draws a slot value as its slot's preset (`RenderEngine::blockPreset()`), with no query, and a slot
    that is gone as the component's default. A linked block's other preset fields (Testimonials' card) are ignored, so
    the preset's own refs apply.
  - **The usage** reads a slot value as the preset it draws (`Usage`), so «where used», the delete guard, the default
    guard and **View in context** count linked pages.
  - **The entry editor** shows each preset field read-only, «From the template <name>: <preset>», with **Edit preset** on
    the block's page. It posts nothing, and the editor writes content.
- **The lock** (decision 2). A block's slot value and the page's Template change only through the page actions below,
  or Craft's own copies (`templates\LinkLock`, in the fields' `beforeElementSave()`), whatever a request sends.
  - Craft refuses deleting, duplicating and copying a linked page's block (`Elements::EVENT_AUTHORIZE_*`), and adding
    one.
  - The reorder action refuses with the reason.
  - The page's editor hides the Sections' and modules' **New** buttons and drag handles. Craft cannot hide them per page,
    so the server refuses what they do anyway.
  - A canonical linked page that no longer fills its template is not saved, and neither is a draft applied to it
    (`templates\LinkCheck` on the entry's before-save).
- **The page actions** (`services\PageLinks`, `controllers\PageLinksController`) need the permission «Link pages to
  templates» (decision 5), which admins hold. Each runs in one transaction, and refuses while the page has a draft.
  - **New page from template** (the template's page) makes a disabled page in a section of pages, titled after the
    template, with an empty Section and block per slot, and opens it.
  - **Link** (the Template field) makes a free page follow a template of the same shape: as many Sections, each with its
    slot's blocks on their components, in order.
  - **Make a template from this page** saves a free page's Sections and presets as a new template, then links the page. Its disabled Sections and blocks (disabled, or disabled on its site) stay out of the template, and a page that has some stays free with a warning, since a linked page holds its template's slots hidden ones included (owner, 2026-12-04).
    This is how an existing page, such as the Home, comes to follow a template.
  - **Detach** gives each block its slot's preset at that moment and empties the Template field, so the page looks the
    same and is free. A free copy of a page is that page duplicated, then detached.
- **A template change on linked pages** (B2):
  - a preset changed changes on every linked page, which is the point;
  - a slot added appears on every linked page, empty and in its place; a slot moved moves; an empty slot removed goes
    (its block trashed). `templates\TemplateDiff` says what a new version asks, and `services\PageLinks::follow()` does
    it in one transaction per page, saving the page so it has a revision;
  - a slot that changes what it is (a block moved to another Section, on another component, or an id turned from a
    Section into a block) counts as removed and added, since its block cannot keep its content across the change;
  - **it runs from a Project Config handler** on `fieldsLibrary.templates`, so a CP save and a `project-config/apply` in
    another environment both reach the pages. The handler reads the new version from the event and checks every removed
    slot on every page before writing: content in one throws `OperationAbortedException` naming the places, so an
    apply stops before it changes a page;
  - **a CP save refuses** a change its pages cannot take, with the reason (`TemplateManager::save()`, through its port):
    content in a slot that goes (a value that holds something and differs from its type's default), or a draft of a
    linked page or of one of its Sections or blocks, which would go stale;
  - a draft in another environment that predates the change is refused on apply by B1's guard, and says to discard it;
  - deleting a template that pages follow stays refused;
  - the template's page names the pages that follow it.

## 5. Phases

Each phase leaves the product working and gets its own approved plan.

| Phase | What ships | Size |
|---|---|---|
| A1 | Templates in Project Config: model, validation, the usage guard, API and console (list, validate, export, import) | S–M |
| A2 | The Templates page: the list, composing a template, the whole page previewed | M–L |
| A3 | The preset editor in context, from a template (and from a page, if decision 4 says so) | M |
| B1 | Linking: the field, rendering from the template, the read-only PresetFields, the save guard, new page from template, detach | L |
| B2 | Template changes on linked pages: added and moved slots followed, removals guarded | M–L |

## 6. Risks

- **Preview cost:** a whole page per change would be slow. Only the edited block re-renders (§4.4).
- **Placeholders are not real content:** lengths and images differ. §4.5 shows a page's own content.
- **B touches every page's save path and stored content.** It needs the upgrade replay, the performance budget
  (eager loading of the template), and a plugin migration that adds the field on every site. Free stays the default,
  so nothing changes for a site that never links a page.
- **Popups, globals and the site's own blocks:**
  - a template's Section may be a popup layer, drawn as on a page;
  - globals stay the site's (Fields Library › Settings);
  - a block whose entry type no component renders draws through its partial, which the template can only hold if
    the partial reads nothing but the block. Templates offer the library's and the site's components only.

## 7. The owner's decisions (2026-11-29)

1. **Scope against the release: A and B before v1.** The five phases of §5 count toward 1.0.
2. **What the editor of a linked page may do: content only.** They write texts, images and links. They never add,
   move or remove Sections or blocks, nor change a preset. Detach (decision 5) frees the page.
3. **What a template shows:** its presets' placeholders, and a linked page's own content on request.
4. **Real pages in the context view (§4.5): yes.** A page opens with its own content, and its blocks' presets are
   edited with the page around them.
5. **Who links and detaches a page: a permission,** «Link pages to templates», which admins hold by default.

## Records

### A1 · Templates in Project Config (2026-11-29)

- **Shipped:**
  - the model, its rules and its writes (`src/templates/`, §4.1);
  - the delete guard's third kind of user (`services\Usage::templateUsers()`, `blocking()`, `inUseMessage()`, the
    grid's `places()`, the client's delete dialog and usage list);
  - the template file and its import (`TemplateExport`, `TemplateManager::import()`);
  - the API (`api/templates`) and the console (`templates/*`);
  - plugin schema 2.26.0, so a site whose Project Config holds templates needs this plugin before it applies them.
- **The import order:** an import checks every template against the file's presets and the stored ones before it
  writes anything, then imports the presets, then the templates. A file that brings no presets (its templates use the
  site's own) skips the preset import, which refuses an empty list (found by the live check).
- **Verified:**
  - Pest 4036 and phpstan level 8;
  - Vitest 32 677, typecheck and the editor bundle;
  - the API pins changed only by an empty `templates` and the schema.
- **On fields-library-web:**
  - a «Landing» template of the Home's presets imported (dry run, then for real), listed, and written to
    `config/project/fieldsLibrary/templates/landing--<uid>.yaml`;
  - `presets/delete` of Feature tabs refused, naming the template and its path;
  - exported (1 template, 7 presets, the Light button its hero references included) and re-imported dry
    (update: 8);
  - `project-config/diff` clean, then the test template deleted.

### A2 · The Templates page (2026-11-29)

- **Shipped:** the whole-page preview (`PreviewBlock`, `TemplatePage`, the two preview routes, §4.2); the CP pages and
  their boot data; the subnav item; the Vue entry `templates` (`resources/editor/src/templates/`: the draft's pure
  edits, its store, the list, the template's page, the block dialog, the preview); the fixture's template; the specs.
- **Found and fixed along the way:**
  - the draft preview first validated the name and handle too, so a draft not yet named, or named like another
    template, could not preview; it now checks the Sections alone;
  - after a save, every template's page rewrote its address; only a new one does now.
- **Verified:**
  - Pest 4042 and phpstan level 8;
  - Vitest 32 698, with 20 new cases for the draft's edits, the store and the pages;
  - typecheck, and the bundle within its budgets (`templates` 52.4 KB of 58).
- **On the fixture:**
  - S-templates (the list's miniature; the preview's nav, two Sections and footer; a draft edit previewing again;
    undo; the phone width);
  - the Templates pages in H-a11y-cp (axe on the list, the page with its preview, and the block dialog; the outline
    by keyboard) and in V-readonly-ui;
  - S-write-templates between `db.sh snapshot` and `restore` (create, save, reload, delete);
  - the whole read-only suite, 385 of 386: F-imports still listed the subnav without Templates, and passes once updated
    (14 of 14).
- **On fields-library-web:**
  - the «Landing» template of the Home's presets listed with its miniature;
  - its page previewing the Home's header, four Sections and footer at 1280 and 390 px;
  - a Section added (preview asked again) and undone, with no console error;
  - renamed and saved from its page, read back after a reload, then deleted.

### A3 · The preset editor in context (2026-11-29)

- **Shipped:**
  - the renderer's stage (`render\EditStage`, `RenderEngine::useStage()`, `renderStageBlock()`, `blockIdentity()`) and
    the render option `hooks` (`NodeClasses::hooks()`);
  - `templates\PageContext`, which resolves a context and lists a preset's pages;
  - the context page and draft render (`PreviewController`), `GET api/presets/<uid>/contexts`, and the context in the
    editor's boot;
  - the bridge scoped to the stage and its message `contextSelect`;
  - the editor's context bar, the other-block notice and **View in context**;
  - **Edit preset** on a template's rows, and the entry picker's link in context;
  - the specs (§4.4, §4.5 as built).
- **Found and fixed along the way:**
  - the first scroll put the stage's top at the top of the view, hiding the edge it shares with the block above, where a
    gap shows. It now keeps 64 px above the stage, and follows the stage on a resize until the person moves the page;
  - **View in context** wrapped onto two lines: its trigger kept the icon button's grid;
  - the entry picker offered the context for a disabled block, which the page does not draw. It now offers it only
    for a block the page draws;
  - the editor's header loaded the contexts in every editor test, so the save shortcut's test counts the POST alone.
- **Verified:**
  - Pest 4055 and phpstan level 8; the render goldens unchanged, so the site and the previews without a stage draw as
    before;
  - Vitest 32 712, with new cases for the stage in the bridge (swap, mirrors, click, hover, states, scroll), the
    protocol, the sync, the pane, the header menu, the picker and a template's rows;
  - typecheck, and the bundle within its budgets: `editor` 146.4 KB of 149 (144.4 before), `frame` 16.6 of 17 (16.2
    before), `picker` 34.7 of 41, `templates` 52.6 of 58.
- **On the fixture:**
  - C-context, 5 of 5 (the template's page around its Hero, an edit live, another block opened on the same page,
    **View in context** to a real page, a stale address);
  - the context view in H-a11y-cp (axe on the view, the notice and the open menu; Escape back on the trigger);
  - the whole read-only suite, 394 of 394, and C-preview, C-preview-tabs and C-context again after the last fixes,
    18 of 18.
- **On fields-library-web:**
  - the Home's Feature tabs opened through **View in context** → «Page: Home»: the whole Home around the Tabs block,
    no hook outside it, the Figma band below it;
  - an alignment changed live and undone, nothing saved, no console error;
  - the Home entry's preset picker links in context for the blocks it draws (`entry:5790`, its block's id), each
    opening in context, and alone for a disabled Section and its Hero.
- **Not built in A3:**
  - content edited in the view (the entry editor stays the place for content);
  - a draft as context (only the canonical page);
  - the site's popups in the page (a popup is edited from its own Section's preset);
  - Structure mode drafts in context (they preview the component alone).

### B1 · Linking a page (2026-11-29)

- **Shipped (§4.6 as built):**
  - the slot value in a block's own preset field (`templates\TemplateSlots`), read by the renderer, the usage and the
    preset field;
  - the page's Template field and the plugin's first content-model migration (schema 2.27.0, the install bundle
    regenerated from the reference site);
  - the lock (`templates\LinkLock`, `templates\LinkCheck`, Craft's authorizations, the reorder action, the hidden New
    buttons and drag handles, the template's own guard);
  - the permission «Link pages to templates» and its four actions (`services\PageLinks`).
- **Decided along the way:**
  - the slot lives in the preset field, not in a new field on every block type, so drafts, revisions and copies carry
    it and no package changes;
  - Craft cannot hide a Matrix's New button or Move per page, so a scoped style hides them and the server refuses what
    they do;
  - a page action refuses while the page has a draft, so no draft goes stale behind it;
  - New page from template stays offered where admin changes are off, since a page is content.
- **Found and fixed along the way:**
  - the links in the Template field and the read-only preset told themselves apart by colour alone (axe
    `link-in-text-block`); they are underlined;
  - the fixture seed, run again on a seeded site, wrote its facts file over and lost the animation block's id; it
    merges now.
- **Verified:**
  - Pest 4075 and phpstan level 8; the render goldens unchanged;
  - Vitest 32 713, typecheck, and the bundle within its budgets;
  - the migration on the fixture and on fields-library-web (`project-config/diff` clean), and `build-content-model.php --check`.
- **On the fixture:**
  - S-page-links, 5 of 5 (the linked page's locked editor, a tampered reorder refused with 403, a Section's preset
    read-only, the site drawing the template's presets, a free page's actions);
  - S-write-page-links, 3 of 3, between `db.sh snapshot` and `restore`;
  - the Template field and the read-only preset in H-a11y-cp;
  - the whole read-only suite, 399 of 400, then V-readonly-ui, which still expected every control of a template's page
    disabled, passes once it allows New page from template (4 of 4).
- **On fields-library-web,** between `ddev snapshot --name pre-page-links-check` and its restore:
  - a template of the Home's presets made through the API, and a page from it published;
  - Detach, Link and Make a template from this page on it, its rendered body identical at each step;
  - the Home itself refused every action, rightly: it holds a provisional draft (`Draft 1`, admin's, since 2026-11-11).
    Linking the Home waits for that draft to be saved or discarded, the owner's call.
- **Not built in B1:**
  - template slot changes reaching linked pages (B2);
  - remapping a page whose structure differs from a template's.

### B2 · A template change on linked pages (2026-11-29)

- **Shipped (§4.6 as built):**
  - `templates\TemplateDiff`, pure: the removed slots, the new shape, and whether the pages change at all;
  - `services\PageLinks::follow()`, from a Project Config handler on `fieldsLibrary.templates`: the empty blocks of
    removed slots trashed, the missing ones created, the order set with Craft's own reorder, the page saved;
  - the CP save's refusal through `TemplateManager`'s port, and the apply's `OperationAbortedException`, both before
    anything is written;
  - the template's page naming its linked pages.
- **Decided along the way:**
  - a block holds content when a value holds something (`PageLinks::isBlank()`: not null, false, a blank string or an
    array of such at any depth) and differs from a new block of its type. A saved content block keeps its empty fields
    as a nested structure where a new block holds null, so the first comparison read every saved block as content;
  - a draft of a linked page's Section or block counts like the page's own. Opening a Section in the entry editor's
    slideout makes one, and it would go stale.
- **Found and fixed along the way:**
  - a Section's modules show in Craft's blocks view, on the slideout's «Modules» tab, which B1's scoped style did not
    reach: their New buttons and Move handles showed (the server already refused what they do). The style now takes
    each view's own children, so a block's own lists keep theirs;
  - S-write-page-links still expected a slot change refused; it checks the preset change alone, and the slot changes
    are S-write-template-changes'.
- **Verified:**
  - Pest 4080 and phpstan level 8;
  - Vitest 32 714, typecheck, and the bundle within its budgets.
- **On the fixture:**
  - S-write-template-changes, 3 of 3, and S-write-page-links, 3 of 3, between `db.sh snapshot` and `restore`. The page's
    blocks are read from the context page around its Hero (§4.4), which makes no draft;
  - the content refusal on Craft's own data: Section 2's Anchor written by console, then removing Section 2 answered
    `in_use`, «Pages hold content in the Sections or blocks this change removes: Fixture: Linked (Section 2)». A script
    of a nested edit in the entry editor did not save on a free page either, so it stays out of the spec;
  - the whole read-only suite, 392 of 400; the eight are V-parity's first editor loads, timed out under load, and
    V-parity alone passes, 36 of 36.
- **On fields-library-web,** between `ddev snapshot --name pre-template-changes-check` and its restore:
  - a template of two Sections made through the API, and a page from it published;
  - a Section added to the template appeared on the page, empty and last; the Sections moved, and the page took the new
    order; the template's page read «Followed by 1 page: Changes check»; the page answered 200, with no script error.
- **Found and fixed after the push** (the guide's live check of a deploy, the same day):
  - `craft up` reached no linked page. Craft applies a deploy path by path (`…sections.1.modules.0`), and gathers
    nested changes into one event only for a handler of that event's kind at a containing path. The handler listened
    for updates at the map's root, so a nested removal or addition passed it by, and once the removal had marked the
    root as processed, the update after it was skipped too. The CP's save wrote the whole map at once, which is why
    every spec passed;
  - the handler now listens for adds, updates and removes at `fieldsLibrary.templates.{uid}`, as presets do at
    `{uid}.{uid}`. `TemplateManager` writes and removes each template at its own path, and a removed template that
    pages follow stops the apply;
  - `tests/e2e/scripts/template-apply-check.sh` holds it on the fixture, between `db.sh snapshot` and `restore`. It runs
    `craft up` against a copy of `config/` with admin changes off, and passes all six checks: a removed Section holding
    content stops the apply («Fixture: Linked (Section 2)») and the page is unchanged; an empty slot removed leaves the
    page; a removed template pages follow stops the apply. After a stopped apply, the stored config still equals the
    site's files, and the deploy's change is still pending;
  - S-write-template-changes and S-write-page-links still pass, 6 of 6, and Pest 4081.
- **The QA round** (2026-11-30, `docs/internal/roadmap/QA-2026-11-30.md`), from an independent review:
  - a removed slot's content is read on every site's copy of its block before the block is trashed (`hasContent()`),
    since trashing it trashes every site's, and compared strictly (`meaningful()`): a 0 or a switch turned off is
    content;
  - every page of a template follows it in one transaction, and in an apply the first template handled checks every
    template the deploy changes (`refusalFor()` over the incoming config) before a page changes. The script's fourth
    case, two templates in one deploy with the second refused, failed on the code before, the first template's page
    rebuilt, and passes now: 11 of 11;
  - a template's uid is validated as a uuid, its Project Config key; the template's page counts every page that follows
    it.
- **Not built in B2:**
  - moving a block with its content to another Section: it counts as removed and added, and is refused while it holds
    content;
  - bringing another environment's drafts in line. Since the QA round's decision 1 (2026-11-30), a deploy names the
    drafts of the pages it changed (`reportStaleDrafts()`). The deploy check's case 5 shows that applying such a
    draft keeps the page as the template has it: Craft brings the page's new block into the draft. The earlier
    premise, that a stale draft is refused, does not hold there;
  - a queue job for very many linked pages: the follow-up runs in the request or the apply.

## Sources

- [W1] WordPress, Block Locking API: https://developer.wordpress.org/block-editor/reference-guides/block-api/block-locking/
- [W2] WordPress, Content only editing and other locking updates (6.1): https://make.wordpress.org/core/2022/10/11/content-locking-features-and-updates/
- [W3] WordPress, An introduction to overrides in synced patterns (6.6): https://developer.wordpress.org/news/2024/06/an-introduction-to-overrides-in-synced-patterns/
- [W4] WordPress, Pattern editing in WordPress 7.0: https://make.wordpress.org/core/2026/03/15/pattern-editing-in-wordpress-7-0/
- [D1] Divi 5, Building templates with the Theme Builder: https://help.elegantthemes.com/en/articles/10586867-building-templates-for-your-website-with-theme-builder-in-divi-5
- [D2] Divi docs (community mirror), Global elements and Selective Sync: https://16wells.github.io/divi-docs/builder/global-elements
- [E1] Elementor, Add a template to your page: https://elementor.com/help/adding-templates
- [E2] Elementor, Theme Builder templates: https://elementor.com/help/design-your-theme/templates/
- [E3] Elementor role manager «edit existing content only» (as described in a WordPress support thread): https://wordpress.org/support/?p=18922492
- [F1] Webflow, Page building: https://help.webflow.com/hc/en-us/articles/33961210206483
- [F2] Webflow, Edit mode: https://help.webflow.com/lesson/edit-mode
- [C1] Craft CMS, Content Templates plugin: https://plugins.craftcms.com/content-templates
