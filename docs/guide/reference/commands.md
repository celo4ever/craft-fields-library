# Console commands

Fields Library's console commands set a site up, create and check components of your own, move presets and Brands between sites, check your videos' renditions, and run the Figma importer step by step. Some of them repeat what the Control Panel does, which helps in a deployment script. Others, such as setting up a site, only exist here. They all live under `fields-library/`. `php craft help` lists them with Craft's own, and `php craft help fields-library/presets` shows one group's commands and options.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`.

## Set up a site

### `install`

The `install` command sets a site up for Fields Library. It enables the CKEditor plugin when the project has it, and adds the `localAssets` filesystem and the `global` volume the plugin needs. Then it adds the bundled content model (fields, entry types and global sets), the Home, Pages and Posts sections, and the shipped presets:

```bash
php craft fields-library/install
```

It never removes or changes what the site already has, so you can run it again at any time, and it adds only what's missing. If you want to see what it would do first, add the `--dry-run` option, which prints the same plan and writes nothing. If you'd rather start without the shipped presets, pass `--presets=0`.

### `install/plan`

The `install/plan` command prints the same report as `install --dry-run`, and writes nothing:

```bash
php craft fields-library/install/plan
```

### `install/ckeditor`

A site that started without CKEditor stores the plugin's rich text and inline text fields as plain text. Once you install CKEditor, the `install/ckeditor` command writes the content migration that turns those fields into CKEditor fields, each stored text becoming its paragraphs in HTML, so pages look the same:

```bash
php craft fields-library/install/ckeditor
php craft up
```

Run `php craft up` after it on every environment, because there it converts that environment's own content.

### `install/frontend`

The `install/frontend` command writes the files a new site's front end needs, copied from the plugin's starter files wherever the site doesn't have them yet. Those files are `package.json`, `vite.config.js` and `config/vite.php`, `src/css/app.css` and `src/js/app.js`, and the `_layout`, `_page` and `_post` templates. In a DDEV project it also writes `.ddev/config.vite.yaml`, which starts Vite's dev server with the project:

```bash
php craft fields-library/install/frontend
```

It never overwrites a file the site has. Instead, it lists what the plugin still needs from that file, with the line to add or the command to run. If you only want the report, add the `--dry-run` option.

## Your own components

A component of your own is one your project defines, rather than one the plugin ships or an import from Figma. It's a package in your project's components folder. These commands create, check and remove one, and others let you customise a library component or an import in code instead of only through its presets. [A component of your own](../extending/own-component.md) walks through one from start to finish.

### `components/create`

The `components/create` command writes a starting package, with a title, a text and a button, and the migration that installs it. Give it the handle, and the name editors see in the **New** menu:

```bash
php craft fields-library/components/create store-list --name="Store list"
```

Without the `--name` option, the name comes from the handle's words. By default the component is a module, which goes inside a Section block. If it should be a section of the page instead, pass `--engine=sections`.

### `components/validate`

The `components/validate` command checks a component's package against its contracts and against the site. It prints each problem with its code, the file it's in and where in the file:

```bash
php craft fields-library/components/validate store-list
```

### `components/migration`

The `components/migration` command writes the migration for a component's current content model, which is its fields, its entry type and its presets, from its `content-model.json` file:

```bash
php craft fields-library/components/migration store-list
```

Run it after you change the component's fields. Then back up the database and run `php craft up`.

### `components/remove`

The `components/remove` command removes a component from Craft and deletes its migrations and its folder:

```bash
php craft fields-library/components/remove store-list
```

It refuses while the content still holds one of the component's blocks, or while another preset points at one of its presets.

When the component has sample images, it also writes a migration, `m…_fl_remove_<handle>.php` with the handle's hyphens as underscores, that deletes them on every other environment. Commit it with the removal. Deploying the removal, with `craft up`, removes the component's entry type on that environment too, and is refused while its content there still holds one of the component's blocks.

> [!WARNING]
> The component's folder and migrations are deleted for good. Commit the folder first if you might want it back.

### `components/wrap`

The `components/wrap` command writes a site template that extends a component's original template and fills in the blocks its variant declares: `before`, `after`, and `item` for a list. It's the lightest way to customise a library component or an import, because the original's later updates still reach you:

```bash
php craft fields-library/components/wrap hero
```

A component with several variants needs the variant after its handle, and the `eject` command takes it the same way.

### `components/eject`

The `components/eject` command copies a variant's template into the site's own templates, with a header that says where it came from, so you can edit it directly:

```bash
php craft fields-library/components/eject hero
```

### `components/fork`

The `components/fork` command copies a whole component into the site's components folder, keeping its handle, its content and its stored presets. From then on, it behaves like a component of your own:

```bash
php craft fields-library/components/fork hero
```

### `components/check`

The `components/check` command lists every component you've customised and what changed since:

```bash
php craft fields-library/components/check
```

It reports the originals that `eject` and `fork` copied and that have changed in the plugin since, the wraps that fill a block the original doesn't declare, the copies that lost elements the original gained, and the site templates with no record of the original they replace. To check one component, add its handle.

### `components/upgrade`

When the plugin changes its preset format, the stored presets are upgraded with it, but the preset files of your site's packages, your own components and your imports, aren't. The `components/upgrade` command gives those files the same upgrades:

```bash
php craft fields-library/components/upgrade
```

It prints each file it upgrades, and each old value your Brand has no token for. It needs the `allowAdminChanges` setting on. Commit the files, then run `npm run build`. To upgrade one package, add its handle, and if you only want the report, add the `--dry-run` option.

## Presets

Writes go through the same rules as the Control Panel. They land in Project Config, so they're refused while the `allowAdminChanges` setting is off, as in production. Listing, checking and exporting write nothing, so they work there too.

### `presets/list`

The `presets/list` command lists every stored preset:

```bash
php craft fields-library/presets/list
```

To list one component's presets, pass its handle with the `--component` option. If you want the API's JSON envelope instead of plain text, add the `--json` option.

### `presets/validate`

The `presets/validate` command checks a file of presets without importing it, and prints what's wrong with it:

```bash
php craft fields-library/presets/validate presets.json
```

Add the `--json` option for the result as JSON, for a script.

### `presets/import`

The `presets/import` command imports presets from a file. A preset with the uid, or the component and handle, of one you already have updates it, and any other preset is added:

```bash
php craft fields-library/presets/import presets.json
```

The `--dry-run` option shows what it would add and update without writing anything, and `--json` prints the result as JSON.

A file the `figma/styles` command wrote keeps your changes: importing it again updates only the button and link styles you haven't changed in the editor since their import, and skips the others with the warning `edited_kept`. Add `--overwrite` to replace them with the file's anyway.

A preset exported from an older version is upgraded to today's on the way in, and a warning names each upgrade, such as `variant_folded` when its variant became another one. A file the `presets/export` command wrote says the plugin version it came from, so the upgrades that version predates are applied too. A file from a newer version than yours is refused with `newer_schema`, and you update Fields Library before you import it. If you want to see what it would do without writing, add the `--dry-run` option.

### `presets/export`

The `presets/export` command writes presets to a file that another site imports, with every preset they use, such as the button styles a Hero points to. If you want one component's presets, pass its handle with the `--component` option:

```bash
php craft fields-library/presets/export storage/presets-hero.json --component=hero
```

It prints the file it wrote and how many presets of each component it holds:

```text
Wrote storage/presets-hero.json
  hero               3 preset(s)
  link-style         1 preset(s)
```

If you want a single preset, pass its uid with the `--uid` option. Without either option, the file holds every preset of the site. The file never makes a preset the other site's default, and the command warns about each preset whose background image or preview sample is an asset of this site, which the other site doesn't have.

### `presets/install`

The `presets/install` command installs every component's preset files that are missing: the plugin's, your own components' and your imports'. It updates the ones nobody has changed, whose stored hash still matches the file's, and skips the ones you've modified. A modified one whose settings are already what the new version ships is adopted instead: it stays as it is and is recorded as unchanged, so later updates reach it again. A modified preset of an import whose new build added a part takes that part's look from its file and keeps everything else (`complete`); one you duplicated in the Control Panel has no file to take it from and is only listed (`incomplete`, [Import a changed design](../figma/updating.md#what-a-new-import-keeps)). Its log names each preset it skips, adopts or completes, with its reason. Run it after a plugin update:

```bash
php craft fields-library/presets/install
```

The `--dry-run` option lists what it would do without writing anything, and `--json` prints it as JSON. An import whose Brand isn't the active one lists its presets as `inactive`, and they wait until its Brand is loaded.

### `presets/keyboard-looks`

The `presets/keyboard-looks` command gives the presets you made, and the shipped presets you edited, the keyboard looks the shipped presets have: the focus ring, the two-tone ring a button or link style draws over a photo or a video, the hover's look while an element has the keyboard focus, and a button's press. It adds only what a preset lacks and keeps every value you set:

```bash
php craft fields-library/presets/keyboard-looks
```

The `--dry-run` option lists each preset and the looks it would take, without writing anything. A line with `=` is an element that keeps a focus ring of its own. A line with `~` is a ring the plugin itself wrote, which the command replaces: the old `#1199ff` box-shadow ring, or the Brand's ring the plugin wrote on a control over a photo, a video or an animation (1.10.0 to 1.11.0 on most such controls, up to 1.12.0 on the pause button of a scrolling Brands strip), which takes the two-tone ring. Those are the only values the command overwrites, so read those lines before you run it. The command leaves your imports, and the shipped presets you haven't changed, as they are. It also leaves the presets of a component you imported from Figma before 1.12.0 that has a video, and lists the commands that rebuild the component first. Rebuild a component you imported from Figma before 1.13.0 before you run it, so the rings it adds sit on the side the import draws them ([Let the commands draw each ring on its side](../figma/updating.md#let-the-commands-draw-each-ring-on-its-side)). See [Give your own presets the keyboard looks](../presets/hover.md#give-your-own-presets-the-keyboard-looks).

### `presets/reindex`

The `presets/reindex` command rebuilds the `fieldslibrary_preset_refs` index table from `elements_sites`, which backs preset usage checks without scanning JSON content tables:

```bash
php craft fields-library/presets/reindex
```

### `presets/delete`

The `presets/delete` command deletes one preset by its uid:

```bash
php craft fields-library/presets/delete <uid>
```

It refuses while content, another preset or a page template still uses the preset, and lists what does.

## Page templates

A page template is a page made of Sections and their blocks, each on a preset, so you can see presets together ([Page templates](../presets/templates.md)). These commands work with templates beside the Control Panel's **Templates** page. Writes land in Project Config, so they're refused while the `allowAdminChanges` setting is off. Listing, checking and exporting write nothing.

### `templates/list`

The `templates/list` command lists every template, with how many Sections and blocks it holds:

```bash
php craft fields-library/templates/list
```

### `templates/export`

The `templates/export` command writes templates to a file that another site imports, with every preset they use:

```bash
php craft fields-library/templates/export storage/templates.json
```

If you want a single template, pass its uid with the `--uid` option.

### `templates/validate`

The `templates/validate` command checks a template file without importing it, and prints what it would add and update:

```bash
php craft fields-library/templates/validate storage/templates.json
```

### `templates/import`

The `templates/import` command imports a template file. It checks every template first, so a file with a template that doesn't hold up imports nothing. Then it imports the file's presets, then its templates, each keeping its uid:

```bash
php craft fields-library/templates/import storage/templates.json
```

An imported template that pages follow passes its changes on to them, as a save does. If it would remove a Section or block that holds content on one of those pages, that template isn't imported.

The `--dry-run` option shows what it would do without writing anything.

### `templates/delete`

The `templates/delete` command deletes one template by its uid:

```bash
php craft fields-library/templates/delete <uid>
```

It refuses a template that pages follow, and names it:

```text
error [in_use] uid: Pages follow this template (test): detach them before deleting it.
```

> [!WARNING]
> A deleted template is gone from Project Config, and every environment that applies the change loses it too.

## The Brand

[Brand files](../brand/files.md) explains when to save and load a Brand.

### `brand/export`

The `brand/export` command writes `_fl-brand.css` from the Brand stored in Project Config, and the same Brand always writes the same bytes. Your site's build runs it before `css/export`:

```bash
php craft fields-library/brand/export
```

To write the file somewhere else, pass the `--out` option, and if you only want the report, add the `--dry-run` option.

### `brand/save`

The `brand/save` command saves the whole Brand, its Figma foundations included, to a file you can set aside and load back later:

```bash
php craft fields-library/brand/save fields-library/brands/studio.json
```

If you want the Brand a new site starts with instead of yours, add the `--defaults` option.

### `brand/load`

The `brand/load` command loads a Brand file. It replaces the current Brand in Project Config and exports its CSS, so run `npm run build` afterwards:

```bash
php craft fields-library/brand/load fields-library/brands/studio.json
```

If you want to see what loading the file would change first, add the `--dry-run` option.

> [!WARNING]
> Loading a file replaces your Brand as a whole. Save the current one with `brand/save` first if you might want it back.

### `brand/motion`

The `brand/motion` command prints your Brand's motion as JSON, for a script that checks your site's motion. It only reads, so you can run it in any environment:

```bash
php craft fields-library/brand/motion
```

It prints:

- `timing`: each timing token from the Motion tab's **Timing tokens**, with its value, its CSS variable and whether your Brand sets it (`set`) or keeps the library's. The tokens are `fast`, `base`, `slow`, `page`, `ease-out`, `ease-in-out`, `stagger` and `stagger-span`.
- `staggerSteps`: the steps a preset's Stagger can take, in milliseconds.
- `motions`: every motion of the Motion tab. Each one has:
  - its kind: `entrance`, `attention`, `loop`, `stepped`, `scroll` for the three parallax motions, or `own` for one you added;
  - whether it is the library's as shipped (`library`), one you changed (`changed`) or your own (`own`);
  - its duration and its easing. Where one follows a timing token, `token` names it;
  - how many times it repeats, and how long it runs in all (`totalMs`, which is `null` for one that repeats forever).
- `pageTransitions`: whether pages cross into each other (`on`): the motion system's **Transition between views** on Crossfade, Slide or Curtain, or on Auto for a Brand whose earlier **Page transitions** switch was on; and the duration and curve of the crossfade Auto keeps, the **Page** duration and the **Ease out** curve, each with its `token`. A transition you choose on the motion system runs at its own values, in `systemValues`.
- `system`: each choice of the motion system, `auto` or the option chosen, such as `"titleEntrance": "words"`, and `viewTransitionInForce`, the transition between pages in force: `fade`, `slide`, `curtain` or `instant`, with Auto read as the earlier switch's crossfade or none.
- `systemValues`: every value of the motion system in force, the rhythm's with the ones you changed over them, such as `enterMs`, `leaveMs` and `ease`, which a transition between pages runs at.
- `reducedMotion`: what each moving part does for a visitor who asks for reduced motion.

The `format` line says which version of this output you have, `fields-library-brand-motion@1`. Later versions of the plugin may add keys, but they never rename or remove one, so a script should ignore keys it doesn't know.

### `brand/grounds`

The `brand/grounds` command prints, as JSON, the colour each ink takes on each of your Brand's Background tones: `page`, `tinted`, `dark` and `brand`, each with `ink-strong`, `ink`, `ink-body`, `ink-soft`, `ink-muted`, `ink-accent`, `ink-accent-strong`, `ink-surface` and `ink-surface-accent`. A colour is `#rrggbb`, or `#rrggbbaa` when the ink is translucent. It only reads:

```bash
php craft fields-library/brand/grounds
```

Claude Code's `figma-prepare` copies these colours into a Figma file's `Ground` collection, so designers see each tone's inks as the site draws them ([Preparing](../figma/preparing.md#foundations)). The site reads a frame's tone from its `Ground` mode, never these colours, so run it again after you change the Brand's tones to bring the file up to date.

## Import from Figma

These commands run the importer step by step, which is what Claude Code does for you when you [import a component with it](../figma/importing.md). [How importing works](../figma/overview.md) explains what each step makes, and [When an import stops](../figma/messages.md) what each message means.

Most of them work on a workspace at `storage/fields-library/figma/<handle>/`. These write to your project:

- `build`, `import`, `remove`, `detach` and `form`;
- `styles`, which writes its presets file and `map.json`;
- `foundations`, which writes the Brand;
- `demo`, which writes content.

### `figma/doctor`

The `figma/doctor` command checks what your project lacks to import, and exits with an error if anything is missing:

```bash
php craft fields-library/figma/doctor
```

If you also want it to check a file's design, and your Brand against that file, pass the file's URL.

### `figma/pull`

The `figma/pull` command reads a Figma component set into the workspace: its layers, its properties and a picture of each version. Pass the set's URL, or its file key and node id:

```bash
php craft fields-library/figma/pull "<figma url>" --handle=home-hero
```

The `--handle` option sets the component's handle. Without it, the handle is the Figma component's own name after its last `/`, in kebab-case.

### `figma/plan`

The `figma/plan` command reads the pulled set and prints the component tree it would build, with every issue found:

```bash
php craft fields-library/figma/plan home-hero
```

The `--name` option sets the component's display name. If you want to plan with another Brand file without changing the site's Brand, pass it with the `--brand` option.

### `figma/prepare`

The `figma/prepare` command plans the component as `figma/plan` does, then writes `prepare.md` in the workspace. That file is the preparation the design still needs, as a checklist, with every issue under the step that fixes it:

```bash
php craft fields-library/figma/prepare home-hero
```

It prints how many items the checklist holds, and in which steps. It takes the same `--name` and `--brand` options as `figma/plan`.

### `figma/explain`

The `figma/explain` command follows one Figma node through every step's output, so you can see how it was read, translated and modelled:

```bash
php craft fields-library/figma/explain home-hero <node>
```

### `figma/styles`

The `figma/styles` command reads a button or link set and writes one Button style or Link style preset per style of the set to `fields-library/figma/styles/<handle>.json`. It also maps the set's instances to those presets in `fields-library/figma/map.json`:

```bash
php craft fields-library/figma/styles button
```

The `--dry-run` option prints the presets and the map entries without writing them.

The `presets/import` command then installs the presets, as the command's last line says. If a second Figma file's buttons shouldn't collide with the first's, name its design system with the `--system` option, for example "Area · Button · Primary". If the style component can't be inferred from the set, name it with the `--component` option.

### `figma/keyboard-looks`

The `figma/keyboard-looks` command gives each button and link style that the `figma/styles` command imported the keyboard looks it lacks: the Brand's focus ring, the two-tone ring over a photo or a video, its hover's look while it has the keyboard focus, and a button's press. It finds those styles in `fields-library/figma/map.json`. It adds only what a style lacks and keeps every value you set, so a style you edited keeps your edits:

```bash
php craft fields-library/figma/keyboard-looks
```

Then it gives the pause and play buttons of each imported component's video, and a play button drawn over it, the media ring in place of the Brand's ring an earlier import gave them, or where it gave them none, on the side the import draws it, and changes nothing else. A media ring on the other side moves: 1.12.0 drew it outside a play button whose box cuts it there. A ring you changed stays, and a component built before the importer gave its controls that ring is listed with the commands that rebuild it. It leaves the presets you made of an imported component to `presets/keyboard-looks`: after a rebuild, run that command too.

The `--dry-run` option lists each style and the looks it would take, then each component and the rings it would replace, move or give, without writing anything. It leaves the styles and presets you made or duplicated in the editor, and the library's own, as they are. See [Give older button and link styles the keyboard focus](../figma/updating.md#give-older-button-and-link-styles-the-keyboard-focus) and [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).

### `figma/foundations`

The `figma/foundations` command reads a Figma file's exported colour, spacing and radius variables and its text styles, and writes them onto the Brand under their own names, with the Brand's CSS:

```bash
php craft fields-library/figma/foundations
```

By default it reads `fields-library/figma/foundations.json`. To read another export, such as a second design system's, pass it with the `--file` option. If you only want to see what the export holds, add the `--dry-run` option.

The `--take`, `--keep` and `--drop` options choose for the rows that differ, as the Brand page's **Figma** tab does. Each takes a key, a part of one such as `color`, or `all`. If you want the comparison as JSON, add the `--json` option.

### `figma/build`

The `figma/build` command writes the component's package into your project, at `fields-library/components/<handle>/`, and the migration that installs it. The package holds its manifest, template, presets, content model and sample images:

```bash
php craft fields-library/figma/build home-hero
```

If you want to see what it would write first, add the `--dry-run` option.

### `figma/demo`

The `figma/demo` command puts one or more installed imports on a page with their own Figma content, so you can see them on the site without writing content by hand. The `--page` option is required, and it names a single section:

```bash
php craft fields-library/figma/demo home-hero,home-entries --page=homie
```

A global's content goes into its global set instead. Its images are the design's own, as Figma gives them, taken from the import's last pull. If that pull isn't on your machine, or you pulled the design again without building it, the command says so and uses the import's preview images, 1440 px wide; pull and build the import again to get the originals. Running it again puts each image in place of the one it uploaded before. If you want to see what it would do first, add the `--dry-run` option.

> [!WARNING]
> The page's sections are replaced, one per import. Back up the database first.

### `figma/form`

After a component is built, the `figma/form` command marks where a form goes inside it. The element you name is the one in the component's tree that holds the form:

```bash
php craft fields-library/figma/form home-footer <element> --place=end
```

If you leave `<element>` out, the command lists the elements that can hold a form. The `--place` option puts the form at the `start` or the `end` of that element's children, and `end` is the default. To take the form back out, pass the `--remove` option. The command gives the component a Form field and writes the migration that adds it, and a later re-import keeps the placement.

### `figma/render`

The `figma/render` command renders the planned package without installing it, under the Brand at its Figma file's values. It's the same render that `vendor/bin/figma-verify` measures against Figma:

```bash
php craft fields-library/figma/render home-hero
```

When the component has an image, a video that plays as a loop or a frame with a background image, it renders it a second time with a video in each, so `figma-verify` can check the focus ring of their pause buttons.

For a button or link set, it renders each style preset `figma/styles` would build, one per style. The `--component` and `--system` options work as they do for `figma/styles`, and the `--brand` option renders under another Brand file.

### `figma/list`

The `figma/list` command lists every imported component:

```bash
php craft fields-library/figma/list
```

### `figma/remove`

The `figma/remove` command uninstalls an import, after you confirm. It first checks that the content holds none of the import's blocks and that no other preset points at its presets. Then it removes its presets, sample images, entry type and fields from Craft, and deletes its package and its migration:

```bash
php craft fields-library/figma/remove home-hero
```

Its review on the import line goes with it, unless another import of the same Figma component set still shares that review. When the import has sample images, it also writes a migration that deletes them on every other environment, as `components/remove` does. Commit it with the removal.

> [!WARNING]
> The import's package is deleted for good. To keep the component and stop importing it, use `figma/detach` instead.

### `figma/forget`

The `figma/forget` command takes a Figma file that no component is imported from any more off the import line, with its items, their problems and their history, so **Imports** stops listing it:

```bash
php craft fields-library/figma/forget <fileKey>
```

It refuses while a component still comes from the file. If you want to see what would go first, add the `--dry-run` option. The Control Panel's **Remove from Imports**, on the file's page, does the same.

> [!WARNING]
> The file's review history is deleted for good.

### `figma/import`

The `figma/import` command runs pull, plan and build in one go. It stops at the plan's errors and writes `prepare.md`:

```bash
php craft fields-library/figma/import "<figma url>" --handle=home-hero --install
```

The `--handle` and `--name` options work as they do for `figma/pull` and `figma/plan`. With the `--install` option, it also runs the install steps: a database backup, `php craft up`, `presets/install` when the build added or changed a preset, the Project Config check and the CSS export. The site's front-end build is left to you.

### `figma/detach`

The `figma/detach` command makes an import the site's own, after you confirm. It deletes the package's `figma.lock.json` and `overrides.json` files, so the importer stops rebuilding it from Figma, and you can edit its template and fields directly, like any component of your own:

```bash
php craft fields-library/figma/detach home-pricing
```

It records the Figma file the import came from in `figma.origin.json`, so **Fields Library › Presets** lists it under **Imported**, marked **Detached**. Its entry type, fields, presets and migration stay. It refuses when the lock can't be read, since that's where the Figma file comes from. It also refuses while the import's Brand isn't the active one, because its presets use that Brand's tokens. Load that Brand first. [Changing an import later](../figma/updating.md#make-it-your-own) explains when to detach one.

Some of these commands also take the `--workspace`, `--map` and `--presets` options. They exist for the plugin's own fidelity bench, which plans and renders frozen copies of Figma files, and you don't need them for your imports.

### `figma/preflight`

The `figma/preflight` command exposes the design contract and evaluates a pulled component against it before building:

```bash
php craft fields-library/figma/preflight --json
php craft fields-library/figma/preflight home-hero --json
```

Without a handle, it reports the contract's severities, rules, issue codes, breakpoint width ranges, recommended style names, preparation steps, and supported importer capabilities. With a handle, it plans the component and reports its severity counts (`error`, `warning`, `info`), content-model conflicts, remaining preparation steps, and normalized issues; it exits with an error status when the plan has errors or conflicts.

## The import review line

A team reviewing imports works through a board of stations: In design, Ready to import, To check, Review and Ok. The board is kept in the database, so it works even where admin changes are off. [Review an import](../figma/reviewing.md) explains each station.

### `figma/sync`

The `figma/sync` command reads each Figma component set's Dev Mode status, for one file or for every file your imports come from. It says whether each import's design has changed in Figma since it was imported:

```bash
php craft fields-library/figma/sync
```

To sync one file, add its file key.

### `figma/check`

The `figma/check` command records an import's automatic problems: the plan's warnings and errors, and what a measured render finds against the Figma versions:

```bash
php craft fields-library/figma/check home-hero
```

A later check keeps the problems it still finds, resolves the ones it no longer finds, and adds any new ones. A measured problem is resolved only by a check that measures the same thing: `figma/check` measures the built package, and **Check automatically** on the review page measures the stored presets, so neither resolves what the other found. A problem a person added or resolved is never touched.

### `figma/status`

The `figma/status` command prints the board, with every item from one Figma file, or from every file, at its station. Pass a file key to show one file:

```bash
php craft fields-library/figma/status
```

### `figma/review`

The `figma/review` command shows one item's review:

```bash
php craft fields-library/figma/review home-hero
```

Its options change the review:

- `--ok` approves the current import, and it's refused while a problem is open or sent. `--changes`, with an optional `--note="…"`, asks for changes instead.
- `--problem="…" --target=figma|preset|importer`, with an optional `--node=<id>`, adds a problem. `--resolve=<id>`, `--dismiss=<id>` and `--move=<id> --target=…` act on an existing one.
- `--report` prints the open problems as Markdown, for example to hand to an AI assistant, and `--send=report` does the same.
- `--send=figma` posts the problems whose target is Figma as one comment pinned on the Figma component set. With `--resend`, it posts the problems already sent again, in a new comment.

### `figma/webhooks`

The `figma/webhooks` command manages the Figma webhooks that tell the review line when a file changes. Without an option, it lists them with their last delivery:

```bash
php craft fields-library/figma/webhooks
```

Pass a file key to act on one file's webhooks only. To point them at your site, creating any that are missing, pass your site's https address with the `--url` option. The `--pause` option pauses them, and the `--remove` option deletes them.

## CSS and manifests

### `css/export`

The `css/export` command writes three files into `src/css/`:

```bash
php craft fields-library/css/export
```

- `_fl-safelist.txt` is the Tailwind safelist. It holds every class every stored preset uses, so Tailwind never strips one.
- `_fl-layers.css` is the cascade layer order. It puts a forms plugin's own styles below your presets' classes.
- `_fl-sources.css` tells Tailwind where to find the plugin's templates, runtime and CSS, wherever Composer put the plugin, and the templates of your own components and imports.

To write somewhere else, pass the `--out` option, and if you only want the report, add the `--dry-run` option.

### `css/verify`

The `css/verify` command checks the built CSS, so run it after a build:

```bash
php craft fields-library/css/verify
```

It checks that every safelisted class, every static class in the plugin's templates and every class the front-end runtime adds or removes has a rule in the CSS. It also checks that every `url()` in it points to a remote address, an image or a font, and that the forms plugin's layers come before Tailwind's. It exits with an error and lists what fails. To check another file, pass it with the `--css` option.

### `manifests/export`

The `manifests/export` command writes the manifest of every component the plugin ships, in the shape the Control Panel's API returns it, to the plugin's `schemas/manifests.json` file:

```bash
php craft fields-library/manifests/export
```

Your project's own components and imports are never in it, so it's only useful when you work on the plugin itself. To write somewhere else, pass the `--out` option.

## Media

### `media/check`

The `media/check` command checks the renditions of every video against the contract of [Videos sharp on every screen](videos.md), so that each screen can play the size and codec it needs:

```bash
php craft fields-library/media/check
```

It lists each video that has renditions, with them below it, then every problem it finds. A problem names the file, its code and what's wrong, such as a rendition whose name says AV1 and whose video track is H.264, a file whose header comes after its media, or a rendition with no video beside it. It exits with an error when it finds one. To check one volume only, pass its handle with the `--volume` option.

## Claude Code tools

### `skills/install`

The `skills/install` command copies the plugin's Claude Code skills into your project's `.claude/skills` folder, where Claude Code finds them for every developer who has them committed:

```bash
php craft fields-library/skills/install
```

Running it again after a plugin update brings each skill up to date: a file your project never changed takes the plugin's new copy, and a file your project changed is kept. If you want to see what it would do first, add the `--dry-run` option, which also lists the files your project changed.

> [!WARNING]
> The `--force` option replaces the files your project changed with the plugin's, so those changes are lost.

### `mcp`

The `mcp` command starts the CMS connector, a local MCP server that Claude Code runs over the standard input and output, with no network access and no credentials. It lets Claude Code read the import review line and fix presets. It runs until the client closes it, so you never run it by hand. A project's `.mcp.json` file tells Claude Code to start it. [What Claude Code can and can't do](../figma/claude-code.md) explains what it can reach.
