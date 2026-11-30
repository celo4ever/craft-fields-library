---
name: fields-library-component
description: Make or change a page block of the site's own in a Craft CMS site that uses the Fields Library plugin, either a component with presets the CP editor styles (components/create, validate, migration) or a plain Craft block rendered by its partial template; or customise a library component or an import in code (components/wrap, eject, fork, check, figma/detach). Use when the user asks for a new section, module or block the library does not have (a calculator, a stats row, an embed, a store list), asks to change the markup of a library component or an import and keep that version, or asks to change, check, install or remove a component of the site's own, in any project that uses the plugin.
---

# A component of the site's own

Fields Library renders every page block from a component: a package of files that declares its content, its elements and their looks. The library ships its own components and the Figma importer makes others. A site's own component is a third kind: a package in the site's components folder (`componentsPath` in `config/fields-library.php`, `fields-library/components/<handle>/` by default), made with `components/create`. Once installed, it works like a library component: editors pick it in the pages' «New» menu, its looks are presets the CP editor styles, and it follows the Brand.

The normative contract is the plugin's `docs/specs/P2-CONTRACTS.md` (§1 the manifest, §1.5 the package and its content model, §2 the preset settings). Read §1.5 before you change a content model. The references below hold what you need for each file:

| File | Read it for |
|---|---|
| `references/content-model.md` | `content-model.json`: the block's Craft fields, lists, uids and the «New» group |
| `references/manifest.md` | `component.php`: props, the node tree, items, the heading, the editor's repeat |
| `references/template.md` | `templates/<variant>.twig`: the context, `fl.attrs`, `c.tag`, `c.visible`, fragments, lists |
| `references/presets.md` | `presets/*.json`: style groups and their values, breakpoints, states |
| `references/customise.md` | changing a library component or an import in code: wrap, eject, fork, detach, check |

Commands below are written for `ddev craft`; in another setup, run `php craft` the way the project does.

## First, choose the kind

If the block exists already (a library component or an import) and only its markup needs a change, do not make a new one: customise it, from the lightest level up (`references/customise.md`).

- **A Craft block** is enough for something one-off with its own markup and no looks to edit: an embed, a bespoke form, a widget. Add an entry type to the pages' Matrix field (`fl_modules_engine` for a module inside a Section block, `fl_sections_engine` for a section of its own) through a migration, in the «New» group `Custom`, and write `templates/_partials/entry/<entryTypeHandle>.twig`. The plugin renders a block no component claims through that partial, and renders nothing without one. There are no presets or editor for it.
- **A component** is for a block that is reused and whose look people tune in the CP: it has presets, the editor, the Brand, the «Title tag» field. The rest of this skill is about components.

**Structure mode or code.** A component made only of content elements (boxes, titles, texts, long and rich texts, inline texts, images or videos, links or buttons, and lists of them, no list inside a list) can be built in the CP instead, in the preset editor's Structure mode (the plugin's `docs/specs/STRUCTURE-MODE.md`, the user guide's «Build a component in the editor»). Suggest it to the person when the block fits, because they build and change it without files; you only run `craft up` after a backup once they apply. A component Structure mode made carries `structure.json`: never edit its `component.php`, template or `content-model.json` by hand, because its next Apply writes them again from `structure.json` and `components/validate` reports the drift (`structure.drift`). When it needs more than Structure mode offers (logic, another field, a list in a list), it becomes a component written in code: that is a new component of this skill, not an edit of the structure package.

## Hard rules

- **Field and entry type changes go through the package's migration**, never through `config/project` YAML by hand and never through the CP's field settings: `content-model.json` declares them and `components/migration` writes the migration that applies them.
- **Back the database up before `craft up`** (`ddev snapshot`, or the project's own backup).
- **Use only the kit's fields** (`references/content-model.md`), so the package installs on any Fields Library site. A one-off need for another kind of field is a Craft block.
- **Stored presets belong to the CP.** `presets/*.json` are the package's shipped presets; once installed, people edit them in the editor, and `presets/install` updates only the ones nobody changed.
- **Never edit an import's files** (a package with `figma.lock.json`): they are the Figma importer's (the `figma-import` skill). `components/migration` and `components/remove` refuse an import.
- **Name a component by its job, in kebab case** (`key-figures`, `store-list`). A handle another component has is refused: the library's, an import's or another package's.

## Workflow

1. **Create it.** `ddev craft fields-library/components/create <handle> --name="<Name>" [--engine=modules|sections]`. `modules` (the default) is a module inside a Section block, which gives it the page's spacing and an optional section title; `sections` is a section of the page, for a block that needs the full width. This writes a starting package (a title, a text and a button), with its entry type in the «New» group `Custom`, and its migration.
2. **Shape the content** in `content-model.json`: the fields an editor fills, and a list for repeated items (`references/content-model.md`).
3. **Declare it** in `component.php`: one prop per field, with its source and a placeholder the editor previews; the node tree of the elements the editor selects and styles (`references/manifest.md`).
4. **Write the template**, `templates/default.twig`: every element through `fl.attrs(c, '<id>')`, each part guarded by `c.visible()` and its content (`references/template.md`).
5. **Give it looks** in `presets/*.json`: one file per preset, the first `isDefault` (`references/presets.md`).
6. **Check it** with `ddev craft fields-library/components/validate <handle>` until it prints `<handle>: valid.` Every problem is `[code] <file>: <place>: message`; fix the file and place it names. It renders every preset as the editor previews it, so a template error shows here.
7. **Write the migration** whenever `content-model.json` changed: `ddev craft fields-library/components/migration <handle>` (validate says `site.migration` until you do). The package keeps one migration, for its current content model.
8. **Install it:** back the database up, `ddev craft up`, then `ddev craft fields-library/css/export` and the site's CSS build (`ddev npm run build`), and `ddev craft fields-library/css/verify`, which must report 0 missing. A preset added after the install comes in with `ddev craft fields-library/presets/install`.
9. **See it:** open its presets in the CP (Fields Library → Presets, under «Custom», marked «Own»), and add a block to a page from a section's «Modules» → `Custom`. Check the page at a phone and a desktop width: no horizontal scroll, no console error.

To take it out: `ddev craft fields-library/components/remove <handle>` (a backup first). It refuses while a block or a preset uses one of its presets, then removes the presets, the Craft objects, the migrations and the folder. With sample images, it first writes a removal migration (`m…_fl_remove_<handle_snake>.php`) that deletes them on every other environment: commit it with the removal.

## What the checks do not catch

- **Contrast.** Text colours must reach WCAG AA on their background under the site's Brand; the Brand page's «Contrast» card measures every preset.
- **Meaning.** A heading is the block's main heading only through the manifest's `heading` and its «Title tag»; a list of items that are links or cards keeps its reading order in the template.
- **Content that is long or missing.** Try the block with a long title, no text and one item, in the editor's preview and on a page.
