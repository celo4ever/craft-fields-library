# P2 · Contracts: component manifests, preset storage, legacy mapping

This document is normative. Implementers build against it, and changes go through the orchestrator. P2 is **additive**: the site keeps running on v1 until the P3 cutover, and no v1 file or path is edited unless this document says so.

**Inputs:**
- `docs/specs/P1-CONTRACTS.md`, for the registry, style values and compiler;
- `docs/internal/records/P2-COMPONENTS-INVENTORY.md`, for the v1 facts per component;
- `tests/fixtures/v1-node-scopes.json`, which maps each v1 class column to its node and scope;
- `tests/fixtures/v1-structural-moves.json`.

## 0. Components, variants and ownership

There are 20 components, with kebab-case handles and their variants (the Form module joined on 2026-10-30, Tabs on 2026-11-03 and Pricing on 2026-11-19, with no v1 counterpart):

| Component | Variants | v1 type handles → variant |
|---|---|---|
| hero | default | hero |
| hero-carousel | default | hero_carousel |
| cta | from inventory | cta |
| columns | from inventory | columns |
| content | standard, card | content_standard, content_card |
| entries | cards, portfolio, featured | entries_* |
| feature | grid, list, split | feature_* |
| carousel | default | carousel |
| faqs | columns, two-columns | faqs_* |
| brands | scroll, row, grid | brands_* |
| testimonials | grid, scroll, vertical | testimonials_layout + subtypes |
| testimonials-card | dark, light, gradient | testimonials_card_* |
| section | default | section |
| nav | from inventory | nav |
| footer | from inventory | footer |
| button-style | default | button_style |
| link-style | default | link_style |
| form | default | — |
| tabs | default | — |
| pricing | cards, table | — |

"From inventory" means a v1 `layout` column with several values that need different node sets. In that case each value is a variant. Otherwise the component has a single `default` variant.

**Brand** is not a component. It stays as it is in v1 until P4.

| Owner | Paths |
|---|---|
| Orchestrator | this doc; `BaseFields.php` (service registration, routes, PC handlers); `composer.json`; site files |
| M · manifest engine + Hero | `src/manifest/**`, `src/services/Components.php`, `src/components/hero/**`, `tests/Manifest/**` |
| Component agents (wave 2) | `src/components/<their handles>/**`, `tests/Manifest/Components/<Handle>Test.php` |
| E · presets storage + API | `src/records/PresetRecord.php`, `src/services/Presets.php`, `src/presets/**`, `src/controllers/ApiController.php`, `src/console/controllers/PresetsController.php`, `src/migrations/m261014_*`, `src/helpers/StableUid.php` (adding a method only), `tests/Presets/**` |
| F · converter (wave 3) | `src/conversion/**`, `src/console/controllers/ConvertController.php`, `src/components/*/presets/*.json` (generated), `docs/internal/records/P2-CONVERSION-REPORT.md` (generated), `tests/Conversion/**` |

Every agent follows the P1 rules:
- touch only your own paths;
- no git commits;
- no installs;
- DB writes only through the orchestrator;
- Pre/Post comments on every method, and no narrative comments;
- run `ddev mutagen sync` before running anything in DDEV;
- host PHP 8.3 runs Pest; Node only runs inside DDEV.

## 1. Manifest: `src/components/<handle>/component.php`

The manifest returns a **data-only** PHP array: scalars and arrays, with no closures or calls. Fragments are expanded by the loader.

```php
return [
    'handle' => 'hero',
    'name' => 'Hero',
    'description' => 'The opening block of a page: …', // optional, one sentence: what it shows (the user guide's catalogue)
    'category' => 'modules',                 // modules | sections | globals | styles
    'icon' => 'hero',                        // names the skeleton the presets index draws (resources/editor/src/presets/skeletons.ts); one it does not know draws its category's
    'cpIcon' => 'image',                     // optional: the Craft icon the CP's presets sidebar lists it with (a name of Craft's solid set); without one, its category's (ComponentDefinition::CATEGORY_ICONS)
    'settingsVersion' => 1,
    'craft' => [
        'entryType' => 'fl_hero_module',     // Matrix entry type rendered by this component, or null (globals/styles)
        'engine' => 'modules',               // 'modules' (fl_modules_engine) | 'sections' (fl_sections_engine) | null
        'presetField' => 'fl_hero_dropdown', // the content field that picks the preset, or null
        'global' => null,                    // for nav/footer: '<globalSetHandle>.<fieldHandle>' that picks the preset
    ],
    'props' => [ /* §1.2 */ ],
    // P8 (docs/specs/P8-VISIBILITY.md): a toggle, option or ref belongs to the nodes 'node' names (default: the
    // variant roots), the toggle section defaults to 'default', and no toggle shows or hides a node.
    'toggles' => [ 'sticky' => ['label' => 'Sticky nav', 'default' => false, 'section' => 'interactions', 'node' => 'nav'] ],
    'options' => [ 'openMode' => ['label' => 'Open mode', 'values' => [['value' => 'hover', 'label' => 'Hover'], ...], 'default' => 'hover', 'section' => 'default', 'node' => ['dropdown', 'dropdownPanel']] ],
    'refs' => [ 'card' => ['label' => 'Card style', 'component' => 'testimonials-card', 'overridableBy' => 'card', 'node' => null] ],
    'samples' => [ 'visual' => ['label' => 'Visual'] ],   // preview-only assets (v1 placeholder asset pickers);
                                                           // 'kind' => 'form': the form a form prop previews
    'variants' => [
        // blocks: the Twig blocks its template defines, which a site template extending it through _fl-original
        // overrides (P3-CONTRACTS §1); public API, optional, [] by default
        'default' => ['label' => 'Hero', 'nodes' => [ /* §1.1 */ ], 'blocks' => ['before', 'after']],
        // layer: drawn on a layer above the page, out of its flow (the Section's popup); the CP lists it apart from its
        // component, with its own grid (?variant=), and may give it its own skeleton (icon) and Craft icon (cpIcon)
        // 'popup' => ['label' => 'Popup', 'layer' => true, 'icon' => 'popup', 'cpIcon' => 'window-maximize', 'nodes' => [ … ]],
    ],
    'editor' => ['previewStates' => [], 'repeat' => null], // repeat: ['prop' => 'items', 'default' => 4, 'min' => 1, 'max' => 8]
];
```

### 1.1 Nodes
```php
['id' => 'content', 'label' => 'Container', 'tag' => 'div',
 'profile' => null,            // default 'tag:<tag>'; or 'button' | 'link' | any registry profile
 'controls' => null,           // null = profile as-is; ['+cursor', '-hoverEffect'] = adjust; ['a','b'] (no +/-) = explicit list
 'hidden' => false,            // P8: a new preset starts with the node hidden (the 'gate' key is gone: a node shows or hides through its own visibility group)
 'initial' => null,            // 2.6.0: ['style' => [...], 'extra' => '...'], the values a new preset starts with on the node (docs/specs/TEMPLATE-VALUES.md)
 'background' => false,        // true = node accepts bg.image / bg.hover
 'styleRef' => null,           // ['button-style', 'link-style'] = node may reference a style preset (node.ref)
 'defaultStyle' => false,      // true = with no ref, the default button-style applies
 'sample' => null,             // sample name rendered in this node in the CP preview
 'viewport' => null,           // 'mobile' | 'desktop' = editor tree filtering (Nav)
 'children' => []]
// fragment use:
['use' => 'heading', 'id' => 'heading', /* fragment params */]
```

**Node ids:**
- They are unique within a variant and match `^[a-z][a-zA-Z0-9]*(\.[a-z][a-zA-Z0-9]*)*$`.
- Fragment children are namespaced as `<useId>.<childId>`, for example `heading.title`. The fragment's wrapper node, if any, uses `<useId>` itself.
- Keep v1 node ids where they make sense. The legacy map (§4) bridges any renames.

**Allowed groups of a node:**
- The base is its profile, or the explicit list.
- `+`/`-` adjustments are applied in order.
- The result is intersected with the registry.
- A group marked `?` (`'?textStyle'`, `'+?textStyle'`) exists only in some registries, as the Figma text styles exist only while the Brand has Figma foundations (J3). Where the registry lacks it, it is left out instead of failing as an unknown group (J8 S5).
- **Curated v1 lists** become explicit `controls` lists: ButtonStyle, LinkStyle, the Footer social icon, the Nav toggle, and the Nav extras such as dropdown-panel `+boxShadow +zIndex`.
- **Known P1 gaps to cover here:**
  - nav mobile-menu needs `+borderSide` (since 2.5.0 the tag:div profile's top border width draws it);
  - button-style needs paddingX/paddingY, either through `controls` or a new buttonSize value.

  A new buttonSize value is a registry change: request it from the orchestrator, don't edit `src/controls`.

### 1.2 Props: the content contract, used in P3 for rendering and in the CP preview

```php
'heading' => ['use' => 'heading', 'source' => 'fl_titles'],                                  // fragment-provided prop shape
'buttons' => ['type' => 'links', 'source' => 'fl_titles.fl_link_collection', 'placeholder' => [['label' => 'Primary'], ...]],
'visual' => ['type' => 'asset', 'source' => 'fl_image_video', 'sample' => 'visual'],
'items' => ['type' => 'entries', 'source' => 'fl_entries_source', 'resolver' => 'entries'],    // named resolver implemented in P3
```

- **Types:** `text`, `richText`, `link`, `links`, `asset`, `assets`, `entries`, `blocks`, `contentBackground`, `color`, `custom`, `form`, `embed`, `pages`, `address`.
  - `address` (plugin schema 2.17.0): a Craft Addresses field's first address, as the lines Craft's address formatter gives it (`SiteReader::address()`, in the site's language); its placeholder is the lines. The footer's contact draws it, each line escaped.
  - `contentBackground` (since 2.17.0): the asset of `fl_background_content`, shown as soon as one is picked; the «Use as background» switch went.
  - `form` (added with the Form module, 2026-10-30): a form of the site's forms plugin, stored by its handle (`fields\FormField`) and rendered through the plugin's adapter (`forms\FormProvider`) as a `FormView`. The preview shows the form its form sample names, else the plugin's first form, and `FormView::sample()`, a neutral form drawing, without a forms plugin or a form (docs/internal/integrations/FORMS-PLUGINS.md §18.5).
- **Sample kinds** (2026-11-02, docs/integrations/FORMS-PRESET-LOOK.md §10): a sample is an asset (`kind` absent or `asset`), which an asset or background prop previews, or a form (`kind: 'form'`), which only a form prop previews and only a form prop may name (`invalid_value` otherwise). A preset stores an asset sample's uid and a form sample's form handle (`FormProvider::HANDLE_PATTERN`).
- **Sources:** `source` is a dot path from the block entry. Use `@global:<set>.<field>` for globals, or null.
- **The nodes that draw a prop** (`node`, 2026-11-23, optional): one node id or a list, on a top-level prop only (a
  list's sub-props are read with their list; a fragment's prop on a sub-prop drops it), each a node of some variant
  (`unknown_node`), or, for a fragment's prop, a node in its use's namespace, which the use may leave out of every
  variant. Unlike a toggle's, option's or ref's `node`, which defaults to the variant roots, a prop's defaults to
  null: read always.
  - **On the site** a prop whose nodes none show is not read and takes the view an empty field gives. A node shows
    unless it, or a node around it, is hidden on every breakpoint (`NodeClasses::shown()`); a hidden node whose own
    free classes (`extra`) could show it again, or whose style does not compile, counts as shown.
  - **Read anyway:** in preview, since the editor shows a hidden node again at once; where the site overrides the
    component's template (a wrap, an eject or a hand-made file under `templates/_fl/`), whose markup the manifest no
    longer describes; and for a caller that passes `'shown' => null` (a migration reading content as data).
  - **What to name:** the innermost nodes that hold every output depending on the prop, a wrapper that renders only
    with it included (the footer's image on `imagePanel`; a carousel's slides on its cells, dots, arrows and rotation
    control, which the runtime enables by the count). Leave it out where the prop shapes markup outside any node a
    preset can hide: a background on the root, a count that sets a layout, a copy drawn outside the node's parent.
    Text props cost no read and are not declared.
  - **The guard,** `tests/Render/DeclaredPropNodesTest.php`, holds every library declaration to it on every shipped
    preset and each variant's new preset, with every toggle on and with each value of each option. For every way to
    hide a prop's nodes (each itself or by a node around it), for a variant with none of them, and for every
    declared prop at once, the markup that shows (the elements a preset hides on every breakpoint left out,
    whitespace collapsed) is the same with the props' preview content as with an empty field.
- **Placeholders:** every prop has a `placeholder`, a `sample`, or both. Placeholders come from v1 `getPreviewPlaceholders()`. An image's placeholder is a URL on the site, `['picture' => n, 'alt' => …]`, one of the plugin's own pictures (`AssetView::picture()`, 2026-11-22), or `['glyph' => name]`, one of its own line icons (`AssetView::glyph()`: bolt, shield, chart, chat, link, clock, drawn inline in currentColor): a photographic image declares a picture and an icon a glyph, never an image on another host; a list item's picture or glyph stands in only until the preset picks a sample (an item's other own values still win over the sample); a logo or an avatar declares none and previews the neutral frame. A shipped preset names no asset as a preview sample (`settings.samples` empty): a site's asset uid names nothing on another site, so the preset would preview differently from site to site; a site picks its own samples in the preset editor.

### 1.3 Fragments: PHP classes in `src/manifest/fragments/` implementing `Fragment`

```php
interface Fragment {
    public static function name(): string;                                   // 'heading'
    public static function params(): array;                                  // defaults, e.g. ['wrapper'=>true,'titleTag'=>'h2','chip'=>true,'subtitle'=>true,'description'=>true]
    public static function expand(string $id, array $params): array;         // ['nodes'=>[...], 'toggles'=>[...], 'props'=>[...], 'serverNodes'?=>[...]] with ids namespaced under $id
}
```

A fragment's optional `serverNodes` lists nodes whose markup depends on their own compiled classes. The loader adds them to the manifest's `editor.serverNodes`, after the manifest's own. Its optional `previewStates` join the manifest's `editor.previewStates` the same way.

A node may be marked `field` (a form field, like `item` for a card), so the parts inside it may use the field states. A node its template or runtime puts in the tab order by a `tabindex` (a tab panel, a scroll area) is marked `focusable`, so it takes the Focus look and the focus ring's groups as a button or a link does; `tests/Render/FocusAndPressTest.php` refuses a render whose element with a tabindex of 0 or more belongs to a node that takes no focus. A node marked `media` draws a picture under what it holds whatever its settings (a hero carousel's section, under which its slides pass): `fl.attrs` gives it `data-fl-media`, as it gives an element whose block background is an image or a video or whose preset's background image resolves, and the controls inside take their Focus over an image look (`mediaFocus`, resources/runtime/HOOKS.md §21). A preview state may name `states`, the edit states whose editing turns it on, as `reveals` names the nodes whose selection does.

| Fragment | What it covers |
|---|---|
| heading | wrapper, chip (holding its icon, `<id>.chipIcon`, since 2.17.0, which a new preset starts at 3.5 × 3.5), title, subtitle, description |
| button | an `a` node, profile `button`, styleRef `['button-style','link-style']` |
| image | an `img` node, profile `tag:img`, with a sample |
| links | a list wrapper plus an item link, profile `link` |
| form | a form's wrapper plus one element per form part (`forms\FormProvider::PARTS`: the buttons ending the last row and those below it apart), each a server node with a `form:*` profile, the submit a button style (docs/integrations/FORMS-PRESET-LOOK.md §2, §12); its `sample` param names the component's form sample |

M builds these four and can add others if Hero needs them. Wave-2 agents may ask M or the orchestrator for more.

### 1.4 Loader and validation (M)

- **`ManifestLoader`** (pure PHP, no Craft):
  - `load(string $dir, Registry $registry): ComponentDefinition` reads `component.php`, expands fragments, normalizes defaults, validates, and computes each node's allowed groups.
  - Errors carry the path, for example `variants.default.nodes[2].controls`.
- **`ComponentDefinition`:** `handle()`, `variant(string)`, `variants()`, `node(variant, id)`, `allowedGroups(variant, id)`, `toggles()`, `options()`, `refs()`, `samples()`, `props()`, `toArray()` (normalized JSON-able form).
- **`SettingsValidator::validate(ComponentDefinition $c, string $variant, array $settings, Registry $r): ValidationResult`** with `ok()`, `errors()` as `[{path, code, message}]`, and `normalized()`.
  - Unknown node, toggle, option, ref or sample: error.
  - Every `nodes.<id>.style` is normalized with the P1 `Normalizer`, and its groups must be in `allowedGroups`.
  - `bg` is only allowed on nodes with `background: true`, and `ref` only on nodes with `styleRef`.
  - Missing toggles take their default.
- **`services/Components.php`** (Craft component, registered by the orchestrator) adds discovery to the loader:
  - globs `src/components/*/component.php`, then the site's packages (`componentsPath` in `config/fields-library.php`, `@root/fields-library/components/*` by default), then `EVENT_REGISTER_COMPONENTS`;
  - per-request cache.
- **The source that wins a handle wins all of it** (2026-11-04, roadmap `extend-f0`): the later directory's manifest (`ComponentLibrary`), its templates (the `_fl` root tries the latest source first, `render\TemplateRoots`) and its shipped presets (`Presets::shipped()` reads each handle's winning directory). A site file under `templates/_fl/` still wins over every source.
- **A manifest that does not load leaves its component out, not the site:** rendering and the PresetField's component list read `ComponentLibrary::loadable()`, which skips it, keeps it in `failures()` and logs it once; `all()` stays strict for the exporters, the validators and the tests.

### 1.5 A site's component package (2026-11-04, roadmap `extend-f2`)

A component of the site's own and an import share one package shape, in the site's components folder (`componentsPath`): `component.php` (§1), `templates/<variant>.twig`, `presets/*.json` (`ShippedPresets`: the handle is the file name, the uid `StableUid::forComponentPreset()` unless the file gives one) and `content-model.json`. An import adds `figma.lock.json`, which `figma/build` writes; a developer's package has none. `src/packages/` (no Figma code) installs, checks and removes both.

- **The content model** (`content-model.json`, `packages\PackageModel`) declares the Craft objects the block needs, all made of the kit's bundled fields, so the package installs on any Fields Library site:
  - `schema` is `content-model@1`; an import's is `figma-content-model@1`, with the same shape, and both read;
  - `engine` is `modules`, `sections` or `globals`;
  - for `modules` or `sections`, `entryType` `{handle, name}`; for `globals`, `globalSet` `{handle, name}`;
  - `presetField` `{handle, name}`;
  - `fields`: one spec per field of the block's layout, in order, `{kit, field, handle, label}`, where `kit` is one of `PackageModel::KIT` (`text`, `longText`, `richText`, `inlineText`, `link`, `image`, `switch`, `headingTag`, `form`, and a video slot's `poster`, `captions`, `videoMode` and `videoLink`) and `field` its bundled field (`fl_simpleLabel`, …), or `list` with `field` the handle of a list's Matrix;
  - `lists` (optional): one per list, `{prop, field {handle, name}, entryType {handle, name}, fields}`; a list inside a list comes first, and every list is placed by one spec of kind `list`;
  - `group` (optional): the group of the engine's «New» menu; without it an import takes its design system's (`ContentModelApplier::groupFor()`), and `components/create` writes `Custom`.
- **Uids are optional.** `PackageModel::complete()` derives each one a file leaves out from the package handle and the object's place (`entryType`, `presetField`, `layout:<handle>`, `list:<prop>`, `list:<prop>:entryType`, `list:<prop>:layout:<handle>`), the keys the importer's Build uses, so applying the same file again addresses the same objects. An object is the package's only by its uid: a handle another object holds stops the install (`ContentModelApplier::conflicts()`).
- **The binding.** The manifest's `craft` names the content model's objects: `entryType`, `presetField` and `engine`, or for a global `global` = `<globalSet>.<presetField>`. Every prop's `source` starts with a field of its layout; a list's sub-prop reads the item layout of its nearest list.
- **One migration per package** (`packages\MigrationWriter`): `m<yymmdd>_<hhmmss>_fl_component_<snake handle>` for a developer's package, `…_fl_import_…` for an import. It installs the package (`PackageInstaller::install()`: the content model, the sample images `samples/<key>.<ext>`, the presets) and its docblock names the hash of the content model and the sample images it installs; a new content model gets a new migration and the package's older ones go.
- **Commands.** `fields-library/components/create <handle> [--name] [--engine=modules|sections]` writes a starting package (`packages\Scaffold`: a title, a text and a button; the entry type the handle in camelCase, the PresetField that and `Preset`) and its migration. `components/validate <handle>` checks the package (`packages\PackageValidator`: the manifest, the content model and its binding, the templates, the presets, a preview render of each) and the site (the kit fields, the handles, a migration for the current content model), each problem `[code] <file>: <place>: message`. `components/migration <handle>` writes the migration of the current content model. `components/remove <handle>` takes the package out of Craft, refusing while one of its presets is in use, then deletes its migrations and folder. An import is `figma/*`'s: `migration` and `remove` refuse it.

### 1.6 Customising a component in code (2026-11-04, roadmap `extend-f3`)

A ladder, from the lightest level to the heaviest. Each level keeps fewer of the plugin's updates, and a copy keeps the original it was made from:

1. **Preset.** The look, in the CP editor.
2. **Wrap.** `components/wrap <c> [<v>]` writes `templates/_fl/<c>/templates/<v>.twig`. It extends `_fl-original/<c>/templates/<v>.twig` and fills the variant's declared blocks (P3-CONTRACTS §1), each holding `{{ parent() }}`, so it renders as the original until edited.
3. **Eject.** `components/eject <c> [<v>]` copies the template of the source that wins the handle (the plugin's, or an import's) to that same site path, under a one-line Twig header that says where it came from. It refuses a component of the site's own or a fork: their templates are the site's to edit.
4. **Fork.** `components/fork <c>` copies the winning folder of a component the site does not own (manifest, templates, presets with their uids) into the site's components folder, where it wins the handle (§1.4). The content and the stored presets keep working: the same handle, Craft objects and preset uids. A fork has no `content-model.json`, because its Craft objects are the component's it replaced, so `components/validate` checks the objects its manifest binds, and `components/migration` and `components/remove` refuse it. Going back to the library's is deleting the fork's folder.
5. **Detach** (an import's level 4). `figma/detach <h>` makes an import the site's own:
   - it removes the set's review link from Figma;
   - it rewrites the headers Build wrote (`figma\build\Detach`);
   - it records where the import came from in `figma.origin.json` (`figma-origin@1`, `Detach::origin()`: the Figma
     file and node, and the day), which `ImportCatalog::originOf()` reads, so the CP lists it under «Imported»,
     marked detached, and `components/check` marks it `detached` instead of `own`;
   - it deletes `figma.lock.json` and `overrides.json`.

   It refuses while the import's Brand is not active, since its presets would not validate. The importer leaves a package with no lock alone (`Rebuild::ownProblem()`: `figma/build` and `figma/form` refuse it), and its import migration keeps installing it.

**Prop nodes** (§1.2). A wrapped, ejected or overridden variant renders with every prop read, since the site's file may
draw a prop outside the nodes the plugin's manifest names. A fork copies the manifest with its props' `node`: a fork
that moves a prop's markup updates the prop's `node`, or removes it.

**The originals** (`customise\Originals`). They live in `fields-library/originals/<c>/`, beside the components folder. The folder holds each file eject or fork copied, as it was, at its path in the component's folder, and `original.json`: `{schema: fields-library-original@1, component, kind: eject|fork, variants (an eject's, accumulated), from, pluginVersion, schemaVersion, copiedAt}`. The folder is no template root and no Tailwind source.

**The customisations** (`customise\Customisations`, read over the site by `CraftCustomisations`). A component's marks are:
- `own`: a site package no other source has;
- `fork`: a site package that replaced another source's component;
- `ejected`, `wrapped` and `override`: a variant's site template with an eject record, one that extends its `_fl-original`, and one with neither.

A site copy of a shared fragment (`_fl/_fragments`) is an override too. The findings are:
- `changed`: an original that moved on since its copy, with the two files to `diff -u`;
- `problem`:
  - a wrap filling an undeclared block;
  - an ejected copy missing elements of its original (`fl.attrs(c, '<id>')`, a fragment's `id:`);
  - a template with no record;
  - an ejected copy that is gone;
  - a fork with no record.

`components/check [<c>]` prints them and exits DATAERR when there is any. The CP shows the marks:
- on the presets index cards and the preset grid (`customisation`: `{marks, variants, originalChanged}`);
- in the editor's notice (`customNotice`, `Customisations::notice()`) when a site template or a fork renders the edited preset.

**Upgrades.** A settings upgrade (`ConfigRewrite`) keeps an unmodified preset unmodified only for the plugin's own components, whose shipped files are upgraded with it. A site package's upgraded preset keeps its shippedHash, so `presets/install` never writes the package's older file back over it.

## 2. Preset settings JSON (stored in Project Config and cached in the DB)

```json
{
  "nodes":   { "<nodeId>": { "style": { "<group>": <value> }, "extra": "", "ref": null, "stateRefs": { "<container state key>": "<uid>" }, "bg": { "image": null, "hover": null }, "tag": "<h1…h6 | p>" } },
  "toggles": { "<name>": true },
  "options": { "<name>": "<value>" },
  "refs":    { "<name>": "<presetUid>" },
  "samples": { "<name>": "<assetUid | form handle>" }
}
```

- The lists of this shape (the sections, the node fields, the background slots), each in canonical order, are `manifest\SettingsForm`'s; the editor's copies are pinned to them by its parity fixture `canonical-presets.json`.
- A node object with nothing set is omitted. Its fields follow the order above.
- Within a node, `extra: ""`, `ref: null`, `bg` with both values null, a `stateRefs` key with no uid (P10) and a `tag` that is empty or the manifest's own (P12: the manifest's tag is no choice) are omitted.
- Keys follow manifest order; style groups and their keys registry order (P1 §3), and so do `stateRefs` keys. This canonical form is what is stored.
- `SettingsValidator` refuses settings that break the shape, and its output is the canonical form a write stores. `presets\SettingsCanonicalizer` brings what storage hands back (YAML that Craft ksorts and strips of empty maps) into the same form without refusing anything, so a Project Config handler never throws; on settings that validate, both give the same result.

## 3. Storage and Project Config (E)

**Table `fieldslibrary_presets`** (migration `m261014_000193_fl_v2_presets_table`, additive):

| Column | Type / notes |
|---|---|
| id | primary key |
| uid | unique |
| component | indexed |
| variant | |
| handle | unique per component (enforced by the service, see §8.1), `^[a-z][a-z0-9-]*$` |
| name | |
| settingsVersion | int |
| settings | JSON |
| source | `default` / `user` / `import` / `converted` |
| shippedHash | nullable |
| legacyUid | nullable; the v1 preset uid, dropped in P5 (P5: kept, see the P5 note below) |
| isDefault | bool, at most one per component (§6.3) |
| sortOrder | |
| dateCreated, dateUpdated | |

**Project Config** path `fieldsLibrary.componentPresets.<component>.<uid>` holds `{handle, name, variant, settingsVersion, settings, sortOrder, source, shippedHash, legacyUid}`.
- The v1 path `fieldsLibrary.presets.*` is untouched until P3.
- The handler pattern is `fieldsLibrary.componentPresets.{uid}.{uid}`; Craft's `{uid}` token matches the kebab-case handle too.

**P5 note (2026-10-16).** The owner rule of 2026-10-15 keeps everything the AI and Figma workflows use, so P5 dropped neither of the following (owner answer Q7; `P5-INVENTORY.md` §0.2.1, rows D6 and D8):
- **`legacyUid` stays**, in the table, in Project Config and in the shipped preset files. It is the only link from a `fieldslibrary_figma_import` row (a v1 uid) to its v2 preset; `m261015_000199_fl_preset_reviews` joined on it to copy the Figma rows into the reviews table.
- **The v1 path `fieldsLibrary.presets.<v1 key>.<uid>` and its listeners stay** (65 entries on the reference site). v2 never reads them, and on a site without the v1 tables `PresetConfigSync` skips them (`P5-INSTALL.md` §7, request 3). `fieldsLibrary.presets.brand` is also Brand v2's storage (`P4-BRAND.md` §2).

**P6 note (2026-10-16).** The owner's P6 decision removed both: `m261016_000200_fl_purge_v1` drops the `legacyUid` column and every `fieldsLibrary.componentPresets.*.*.legacyUid`, the shipped preset files no longer carry it, and the v1 paths `fieldsLibrary.presets.*` and their listeners are gone (`P6-PURGE.md`). The Brand moved to `fieldsLibrary.brand` (`P4-BRAND.md` §2).

**UIDs** must match `StringHelper::UUID_PATTERN` (version nibble 4), so that Craft writes one YAML file per preset.
- `StableUid::forComponentPreset(string $component, string $key): string` produces a deterministic UUID with nibble 4 and variant 8–b.
  - Shipped defaults use key = preset handle.
  - Converted presets use key = `'v1:' . <v1 uid>`.
- The existing `StableUid::forPreset()` is untouched.

**`services/Presets` write path:** `save()` calls `validate`, then `ProjectConfig::set`, then the handler `handleChanged()`. The handler upserts the DB row and is the only DB writer. `delete()` works the same way.

**Read-only mode.** When `allowAdminChanges` is false:
- `canEdit()` is false;
- CP and API writes return 403 with a reason;
- console writes refuse.

**`install()`** installs the shipped defaults from `src/components/*/presets/*.json`, idempotently by uid:
- missing: add it with `source=default` and `shippedHash`;
- present and unmodified (current hash == shippedHash): update it;
- present and modified: skip it and report. For an import's preset, the parts its rebuilds added since it was saved still reach it: each node of the lock's `since` above its `settingsVersion` that its settings lack takes its file's values, and nothing else changes (`presets\ImportNewParts`, the item `complete`; docs/figma/CONTRACTS.md, «The migration»).

**API** (`ApiController`, CP JSON, permission `accessPlugin-fields-library`; its `cpUrlRules()` static returns the route array that the orchestrator merges):

| Method and route | Purpose |
|---|---|
| `GET api/components` | list components |
| `GET api/components/<c>` | the normalized manifest |
| `GET api/components/<c>/schema` | JSON Schema 2020-12 of that component's settings, per variant |
| `GET api/controls` | the registry with `CraftTokenSets` |
| `GET api/presets?component=` | list presets |
| `POST api/presets/validate` | validate settings |
| `POST api/presets` | create |
| `POST api/presets/<uid>` | update |
| `POST api/presets/<uid>/duplicate` | duplicate |
| `POST api/presets/<uid>/delete` | delete |
| `POST api/presets/import?dryRun=1` | import |

- **Every response:** `{ok, data?, errors?: [{path, code, message}], warnings?}`.
- **Console twins:** `fields-library/presets/list|validate <file>|import <file> [--dry-run]|install|delete <uid>`.

## 4. Legacy map: `src/components/<handle>/legacy.php` (deleted in P5)

**P5 note (2026-10-16).** Not deleted. The owner kept the converter (answer Q2) until the skills are ported to the v2 API (P5-A, deferred), because it is the only path from skill output (v1 rows) to v2 preset files. So the following stay, with their tests `tests/Conversion/**` and `tests/Manifest/LegacyMapTest.php`:
- the 17 `legacy.php` files and `src/manifest/LegacyMap.php`;
- `src/conversion/**`;
- `fields-library/convert/run` and `fields-library/v2-audit/export-v1`.

`P5-INVENTORY.md` rows R8–R10 have the details.

**P6 note (2026-10-16).** Deleted in P6: the 17 `legacy.php` files, `src/manifest/LegacyMap.php`, `src/conversion/**`, `fields-library/convert/run`, `fields-library/v2-audit/export-v1` and their tests. The rest of this section is history.

The converter uses it to turn v1 rows into v2 presets. **Every column of every v1 table** the component covers must be mapped. If it isn't, the converter fails.

```php
return [
    'tables' => ['fieldslibrary_hero'],
    'variant' => ['column' => null, 'map' => ['hero' => 'default']],      // v1 type handle (from getEditHandleForRecord) -> v2 variant
    'nodes' => ['image' => 'image', 'title' => 'heading.title'],          // v1 tree node id -> v2 node id (identity entries may be omitted)
    'columns' => [
        'name' => ['meta' => 'name'],
        'fieldId' => ['ignore' => 'v1 sidebar registry FK'],
        'layout' => ['ignore' => 'variant discriminator'],
        'show_buttons' => ['toggle' => 'buttons'],
        'buttons_style' => ['ref' => 'button'],                           // 'button:N'/'link:N' -> node ref uid (style preset)
        'card_id' => ['refs' => 'card'],
        'dropdown_animation' => ['option' => 'dropdownAnimation'],
        'visualAssetId' => ['sample' => 'visual'],
        'divContentBgAssetId' => ['bg' => ['node' => 'content', 'slot' => 'image']],
        'divContentBgHoverAssetId' => ['bg' => ['node' => 'content', 'slot' => 'hover']],
        'image_effects' => ['node' => 'image'],                          // class column the v1 scopes don't cover
        // all other class columns: resolved through v1-node-scopes.json (column -> v1 node) and then 'nodes'
    ],
    'drop' => [ ['node' => 'mobileCta', 'tokens' => ['justify-center'], 'reason' => 'dead: v1 renders justify-start (P1 residue)'] ],
];
```

**Structural tokens** (`Parser::isStructural`) are dropped from settings by the converter and written to the conversion report per node. P3 templates hard-code the consistent ones. The inconsistent ones are an owner decision in P3.

## 5. Verification per agent

- **Pest:** `php -l` on all files and a Pest test per component (wave 2). The tests check:
  - the manifest loads;
  - every node's allowed groups are non-empty;
  - legacy.php maps every v1 column of its tables. This uses `tests/fixtures/v1-node-scopes.json` plus the column list the inventory gives;
  - every v1 node id in the scopes for that table maps to an existing v2 node;
  - placeholders exist for every prop.
- **Shared test (M):** `tests/Manifest/AllComponentsTest.php` iterates over all discovered components, so wave-2 work is covered automatically.

## 6. Decisions taken after the inventory (normative)

1. **Variants.**
   - **nav** has three variants, `start`, `center` and `end`, because its node hierarchy differs per layout.
   - **footer** is a single `default` variant: both v1 layouts render identical markup.
   - **cta**, **columns** and **carousel** are single `default` variants. Carousel's `layout` column is a leftover label, so its legacy map ignores it.
   - **testimonials:** the v1 handles are `testimonials_layout_grid`, `testimonials_layout_scroll` and `testimonials_layout_vertical`.
2. **`section.spacing_y`** becomes the manifest option `spacing` on section (`none|compact|default|wide`). It is used only for grouping in the CP listing and has no render effect.
   Retired in plugin schema 2.22.0 (owner, 2026-11-26): an option that draws nothing read in the editor as a setting
   that did. The CP listing groups Section presets by the space above their root draws (its base Top padding: None,
   Compact `lg`, Default `section`, Wide `2xl`, else «Other space above»), and `RetiredChoicesUpgrade` drops the option
   from every stored and imported preset (`m261126_002500_fl_section_spacing`).
3. **`button_style.is_default` / `link_style.is_default`** become a preset-level flag `isDefault` (bool) on every preset.
   - It is part of the PC payload and has a column on `fieldslibrary_presets`.
   - `Presets::save()` keeps at most one default per component by writing the affected PC entries in the same request.
   - Nodes with `defaultStyle: true` resolve the default preset of their `styleRef` component when they have no `ref`.
4. **v1 production bugs found by the inventory** are fixed in the P3 templates, not copied:
   - the Feature Split image (`entry.featureShowcase` doesn't exist);
   - the testimonial company (`fl_testimonial_company` vs `fl_company`);
   - the undefined CTA variables in the entries section;
   - the non-unique nav mobile dropdown ids;
   - `_image.twig` dropping the class on SVG.

   Manifest props must point at the real fields.
5. **Testimonials entry type.** It references two field UIDs that are missing from project config. Leave them out of props and record them for P3.

## 7. Engine choices accepted after M (normative)

1. **Canonical settings** always contain all five sections. Missing options take their default, like toggles. Whitespace in `extra` is collapsed.
2. **Uid shape.** Uids for ref, bg, refs and asset samples must have the RFC 4122 shape, without a version check, because v1 uids include v5; a form sample holds a form handle (letters, digits, `_` and `-`, starting with a letter). The API warns when a referenced preset belongs to a component that isn't allowed.
3. **Unknown groups.** A group name in `controls` that isn't in the registry is a load error (`unknown_group`).
4. **Duplicate handles.** If a handle appears in several sources (plugin, then site, then event), the later source wins.
5. **Legacy map.**
   - Meta targets are `name`, `legacyUid` (from v1 `uid`), `handle`, `sortOrder` and `isDefault`.
   - An explicit `columns` entry overrides the node scopes.
   - `LegacyMap::check()` reports `narrowed_groups` when a v2 node allows fewer groups than v1 did. Any intentional narrowing needs orchestrator approval.
6. **Service naming.** The service methods are `validateSettings` and `canonicalizeSettings`, because `validate()` collides with yii Model. Access the service through `BaseFields::getInstance()->get('components')`.
7. **Hero root tag.** It stays `section`, as in the v1 tree. The P3 template decides the actual element.
8. **CTA heading.** It uses the heading fragment's `sources: ['description' => 'fl_simple_rich_text']`.
9. **Wave-2 test template.** `tests/Manifest/Components/HeroTest.php`, together with the helpers in `tests/Manifest/support.php`.

## 8. Storage choices accepted after E (normative)

1. **Handle uniqueness.** The `(component, handle)` index is not unique. Project Config applies incoming changes in no guaranteed order, so two presets swapping handles would break a unique index between the two handler calls. `services/Presets` enforces uniqueness on save.
2. **Error codes** in API and console responses are snake_case, like the manifest validator's.
3. **canEdit.** The API never reports edit rights. The CP page that hosts the editor passes `canEdit` to it (P4).
4. **Orphan rows.** `delete()` also removes a DB row that has no Project Config entry, directly, because no handler would ever fire for it.
5. **Warnings (P2 verifier fix).** Every warning is `{path, code, message}`, like errors, and never blocks a write or changes `ok`, the status or the exit code. Codes: `ref_wrong_component` and `dangling_ref` (§7.2, checked against stored presets plus the presets of the same import or install batch, so forward refs inside a batch don't warn), `default_replaced`, `default_exists`, `still_referenced`, `settings_version_restamped`, `component_unavailable`. Batch reports carry them per item and in the envelope with item-prefixed paths (`presets[0].settings.refs.card`). **2.3.0 note:** `still_referenced` is gone, since a preset another preset references cannot be deleted (P4-CONTRACTS §2, the 2.3.0 note on API5). Import and validate warn once per settings upgrade a payload takes (`SettingsUpgrades`, in its order): `hover_model_upgraded`, `visibility_upgraded`, `border_sides_upgraded` (`subtitle_dropped` until 2.17.0, when Content drew its subtitle again).
6. **Settings column.** The DB stores empty sections and node maps as JSON objects (`{}`), never `[]`. Rows written before this fix keep `[]` until their handler rewrites them; reads decode both the same way.
7. **Wiring.** `BaseFields::config()` registers `components` and `presets` (`Presets::SERVICE_ID`). The handlers sit on `Presets::HANDLER_PATH` inside `onInit`, and the `ApiController::cpUrlRules()` routes are merged into `EVENT_REGISTER_CP_URL_RULES`. The table migration ran on 2026-10-14, after the `v2-p2-pre-presets-table` snapshot.

## 9. Converter output (normative for F)

1. **Shipped files, not direct writes.** The converter writes one `src/components/<component>/presets/<handle>.json` per v1 preset row, in the `ShippedPresets` format with `uid` and `legacyUid`. The orchestrator then runs `presets/install`, so Project Config and the DB are written by the same path as any shipped default (`source=default`, `shippedHash`). The converter never writes the DB or Project Config.
2. **Uids.** `uid = StableUid::forComponentPreset(<component>, 'v1:' . <v1 uid>)` and `legacyUid` = the v1 uid, both stored in the file. This site and a fresh install get the same uids, and the P3 cutover maps content refs from int id to v1 uid to v2 uid.
3. **Meta.** The handle is the kebab slug of the v1 name, de-duplicated per component in v1 id order. sortOrder comes from the v1 row, isDefault from `is_default`, and the variant from the legacy variant map.
4. **Re-runnable.** A generated file (one with `legacyUid`) whose v1 row is gone is deleted. Hand-written files are never touched.
5. **Not converted, by design:** `fieldslibrary_brand`, `fieldslibrary_brand_color`, `fieldslibrary_fields` and `fieldslibrary_figma_import`.
6. **Partial runs.** `--component=<h>` writes or deletes only that component's files and leaves the report untouched. A row that fails keeps its previously generated file.
7. **Structural tokens inside a registry value** stay in the style (hoverEffect `fill-slide` includes `relative overflow-hidden isolate`). Only structural tokens that would land in `extra` are dropped.
8. **sortOrder** is the row's position in v1 id order, since no v1 table has a sortOrder column. Only `button_style` has `is_default`.

## 10. Decisions after wave 2 (normative)

1. **Chips are `span`.** Every production template renders the heading chip as a span, so the heading fragment's default `chipTag` stays `span` everywhere, and profile `tag:span` gains `flexGrow`, the one item group v1 left out of it.
2. **Heading background.** The heading fragment takes `background` (bool, wrapper only). FAQs sets it, because production renders the `div_titles` background pair.
3. **Converter rules** (in addition to §9):
   - Legacy `drop` tokens are removed from a node's input before the Parser runs.
   - A null v1 option or toggle value takes the manifest default.
   - A column whose target node is absent from the row's variant is dropped and reported as `borrowed-scope`, never a failure. This covers the 22 borrowed-scope cells the P1 verifier found, and nav `logo_group` outside `start`.
   - A v1 type or layout value missing from the legacy variant map fails that preset. Nav `layout = 'custom'` is left unmapped; no row uses it.
   - **Dead own column (P2 verifier).** v1's `resolveElementClasses(style, ownColumn, useDefault)` discards the node's own class column whenever a style preset applies: an explicit `button:N`/`link:N` ref, or, at call sites with `useDefault`, the default button style. Only the placement columns (width, margin, align) are appended. So on a node with `styleRef` that converts with a `ref`, or with no ref but `defaultStyle: true` while a default button-style exists, the tokens of the v1 node's own `field` column are dropped and reported as `dead-own-column`. The fieldMap (placement) columns stay. The token invariant counts them like legacy drops.
4. **Accepted wave-2 choices:**
   - Variant maps are keyed by v1 type handle. Each base type maps to its production fallback (`content`→card, `entries`→cards, `feature`→grid, `faqs`→columns, `brands`→scroll, `testimonials_layout`→grid, `testimonials_card`→dark).
   - Node tags follow the v1 tree (§7.7); P3 templates pick the rendered element.
   - testimonials-card is category `styles`.
   - The feature list link has `defaultStyle: false`, as v1 rendered it.
   - Props with source null (style labels, footer copyright and newsletter texts) only feed the preview.
   - The `overridableBy` prop (testimonials `card`) uses `''` as its placeholder, meaning "no override".
5. **Carried to P3:**
   - **Per-item props.** Columns, FAQs and testimonials-card declare `items.<field>` sub-props; entries, feature and nav give `items` one object placeholder. P3 fixes one convention before writing templates.
   - **Fields to attach** to existing layouts (reused, not new): `fl_image_video` on `fl_features_module` (feature split showcase) and `fl_link` on `fl_entries_module` (entries section CTA).
   - **Testimonials** entry type: two missing field UIDs, `e4e6e53f-c316-422f-97af-b00bf14923f9` and `7895d254-c92c-4919-a103-80c1a1e7a7ef`.
   - The heading fragment has no `descriptionTag`; content standard renders the description in a `div`.
6. **Carried to P4 (editor):**
   - **Per-variant values.** `editor.repeat` and placeholders are per component, so feature list (repeat 6) and entries featured (repeat 3) use the default variant's values until the editor supports per-variant overrides.
   - **Nav `end`.** The `cta` sits in the desktop `links` subtree without its own viewport. Hiding whole subtrees by viewport must not hide it.
