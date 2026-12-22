# Deploying

Presets and the Brand travel from development to production the same way your fields and sections already do. They're files in your project, so you review and commit a change like code, and production, where admin changes are off, keeps them read-only.

## Where presets live

Presets, page templates and the Brand are stored in Craft's [Project Config](https://craftcms.com/docs/5.x/system/project-config.html), under `config/project/fieldsLibrary/`. So a change to a preset is a change to a YAML file, which you review in a diff and commit like any other code.

## Deploy a change

1. In development, design your presets and Brand.
2. Build the site's CSS with `npm run build`. Besides the built files, the build writes four files into `src/css/`, named `_fl-brand.css`, `_fl-safelist.txt`, `_fl-layers.css` and `_fl-sources.css`. They hold the Brand's values and the classes your presets use.
3. Commit `config/project/` and those four files. A site with components of its own or imports also commits `fields-library/` and the migrations in `migrations/` that install them.
4. On the server, back up the database, apply the changes and build again:

```bash
php craft db/backup
php craft up
npm run build
```

The `db/backup` command saves the database to `storage/backups/`, so you can go back to it if the deploy goes wrong. The `craft up` command runs pending migrations, the plugin's included, and applies Project Config, so the server ends up with exactly the presets and Brand you committed.

If your host builds the site in a step of its own, before the database can be reached, run `npm run build:deploy` there instead of `npm run build`. It builds from the four files you committed.

A component of your own or an import that lost an element, or a list, keeps the content production holds in it. Development only checks its own content, so `craft up` checks production's as it applies the change. When an element taken off holds content there, `craft up` stops before it changes anything and names the pages:

```text
error: Fields Library: content is stored in what this change takes off a layout (About us). Nothing was changed. Hide those elements in a preset instead, or move the content first, then apply again.
```

Move or remove that content on production, or deploy a version that keeps the element and hides it in a preset, then run `craft up` again.

A package's migration writes nothing to Project Config on production, because Project Config is read-only there. It checks instead that the committed `config/project/` holds the package's fields and entry types. When one is missing, because `config/project/` wasn't deployed with the package, it stops:

```text
STOP: config/project lacks the entry type news (uid …). Deploy config/project from the environment that built this package, then run php craft up again.
```

A deploy that changes a page template passes the change on to the pages that follow it on the server, as a save does in development. A Section or block the template gains appears on those pages empty, and one it removes goes. If a page there holds content in a Section or block the deploy removes, or follows a template the deploy deletes, `craft up` stops before it changes anything:

```text
error: Pages hold content in the Sections or blocks this change removes: Fixture: Linked (Section 2). Remove that content, or detach those pages, first.
```

Remove that content or detach those pages on the server, then run `craft up` again. [Linked pages](../presets/linked-pages.md) explains what a template change does to a page.

A page the deploy changes may have a draft on the server, made before the change. `craft up` names each one, so its editor checks it before applying it:

```text
Fields Library: «About» follows the template «Landing», which changed: its draft «Draft 1» by Ana was made before the change, so check it before applying it.
```

When the draft is applied, Craft brings the page's new Sections and blocks into it, so the page still has the template's structure.

## If a deploy goes wrong

The plugin's migrations bring your stored presets, Brand and page templates up to the version you deploy, and they don't run backwards. So to undo a deploy, go back to the backup you took before it, together with the code it matches:

1. Deploy the previous commit again, with its `composer.lock`, `config/project/`, `fields-library/` and `migrations/`, and run `composer install`.
2. Restore the backup:

   ```bash
   php craft db/restore storage/backups/<the backup>.sql
   ```

3. Run `php craft up`, which then finds nothing to apply, and `npm run build`.

Build last. The build writes the four files in `src/css/` from the database, so they match your commit only once the database does.

## Production is read-only

Turn off the `allowAdminChanges` setting in production, as Craft recommends. The preset editor and the Brand page then open read-only, and every change is refused. That's deliberate, because a preset changed on production would be overwritten by the next deploy. So you design in development, commit, and deploy.

> [!NOTE]
> Marking a preset for review still works in production, because the review flag is stored in the database, not in Project Config.

## After updating the plugin

An update can bring new presets, improve the ones the plugin ships, and change how presets are stored.

Before you update, check that Project Config has nothing pending: `php craft project-config/diff` must report no changes. If it lists some, bring them in first: `php craft up` applies the changes in your files, and `php craft project-config/write` saves to the files the changes made in the database. An update that raises the plugin's schema version, as 1.14.0 does, can't apply Project Config files written for the version before it, so a change left pending stops `craft up` halfway.

Set the plugin's licence key as an environment variable too. In **Settings › Plugins**, type a variable such as `$FIELDS_LIBRARY_LICENSE_KEY` in Fields Library's licence key field, and define it in `.env`, empty if you have no key yet. Craft saves the field as you type.
- **Why it matters:** `craft up` first asks Craft's licensing service about your licences. A site that has never done so, such as one installed from the command line whose Control Panel nobody has opened, gets its key then. Craft stores that key in Project Config, which leaves a change pending in the middle of the update.
- **With the variable defined,** Craft writes the key into `.env` instead. It also keeps the key out of your repository.

If `craft up` still stops with this message, a change was pending:

```
Your project config files were created for different versions of Craft and/or plugins than what’s currently installed.

Fields Library is installed with schema version of 2.28.0 while 2.27.0 was expected.
```

Craft's advice to run `composer install` doesn't help here. When the pending change is the licence key Craft just fetched, save the database's Project Config to the files, then run the update again:

```bash
php craft project-config/write
php craft up
```

The `project-config/write` command replaces the files with what the database holds. If your files held changes the database didn't, it drops them, which is why the diff comes before the update.

In development, apply the update first, then add its presets:

```bash
php craft up
php craft fields-library/presets/install
npm run build
```

The `craft up` command runs the plugin's migrations, which bring your stored presets up to the new version and, when an update needs it, the preset files of your own components and imports in `fields-library/components/` too. The `presets/install` command then adds the new presets and updates the shipped ones you haven't changed. A shipped preset you edited is never overwritten, so your work is safe. When an update improves the keyboard looks, the `presets/keyboard-looks` command gives them to your own presets and the ones you edited, and the `figma/keyboard-looks` command to what you imported from Figma, each adding only what they lack (see [Give your own presets the keyboard looks](../presets/hover.md#give-your-own-presets-the-keyboard-looks) and [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring)).

A fix to a shipped preset reaches only the shipped presets you haven't changed. A preset you made from one, or one you edited, keeps its own values, so set the fix there by hand. Each version's entry in the [Changelog](../reference/changelog.md) names the fixes to set by hand. For 1.13.0:

- On a Content, CTA, Hero or Section preset of your own that can show a background video, select the element the video fills (the block's root, a CTA's **Card**, a popup's **Panel**), open **With a background video** and give it a **Bottom padding** of 15 (60 px). Where the preset draws a divider at the bottom, also raise the background video's pause control above it with its **Bottom** under **Position**.
- On a Carousel preset of your own whose dots sit below the slides, give its **Carousel** element a **Bottom padding** of 9 (36 px).
- On a Hero carousel preset of your own, set the **Overlay**'s **Interactions › Pointer events** to **None**.

For 1.12.0, whose carousel dots let a click through to what lies under them: in a Hero carousel preset you made from **Full screen**, the row covers the rotation control. Select the preset's **Dots** in the editor and set **Interactions › Pointer events** to **None**, then its **Dot target** to **Auto**.

If your site translates the plugin's texts, add «Pause background video», «Drag» and «View» to its `translations/<language>/fields-library.php`.

An update can also need a line your templates don't have yet, such as the favicon's in the layout. To list what's missing without changing anything, run the `install/frontend` command with the `--dry-run` option:

```bash
php craft fields-library/install/frontend --dry-run
```

Commit `config/project/`, `fields-library/`, `migrations/` and the four files in `src/css/`, and deploy as above.
