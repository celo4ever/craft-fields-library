# Changing an import later

A design keeps changing after its first import, and so do the needs of the site. Each case below is a request to Claude Code, which follows the plugin's skills. The commands it runs come under each request, for when you work by hand or want to see what it did. Each case also says what a new import keeps and what it replaces, so nothing you changed by hand gets lost by surprise.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`.

## Import a changed design

Ask Claude Code:

```prompt
The Home · Hero design changed in Figma. Import it again.
```

It runs the commands below, which you can also run yourself.

When the designer changes a component in Figma, run the same command you imported it with:

```bash
php craft fields-library/figma/import "<figma url>" --handle=<handle> --name="<Display name>"
```

The importer reads the design again and rebuilds the package from scratch. What happens next depends on what changed, and the end of its output tells you which case you're in:

- **The fields changed**, for example because the design gained a text property or a list. The build writes a new migration and prints the install steps. Run them as for the first import, which [Importing by hand](by-hand.md#install-it) describes. The new migration replaces the import's old one, because an import keeps exactly one migration, and Build lists the old one as `removed`. Commit both changes together.
- **Only the look changed**, for example a colour, a spacing or a layout on phones. The fields are the same, so there's no migration. The output says `no migration` and, under `next:`, gives you this command:

  ```bash
  php craft fields-library/presets/install
  ```

  It updates the import's stored presets with the new design. Then run `npm run build`, so the site's CSS has any new class; while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs, it does that for you.
- **Nothing changed.** Every file is `unchanged`, and the output ends with `nothing to install`:

  ```text
  Writing /var/www/html/fields-library/components/home-hero
    unchanged component.php
    unchanged templates/default.twig
    unchanged presets/default.json
    unchanged samples/productDemo.png
    unchanged content-model.json
    unchanged figma.lock.json
    the content model and the sample images are unchanged: no migration (migrations/m261111_001936_fl_import_home_hero.php installs them)
    nothing to install
  ```

If the plan finds a problem this time, nothing is rebuilt, exactly as on the first import, and the package you already have stays as it was.

### What a new import keeps

- **The content stays.** Entries keep what editors wrote, because the fields keep their handles and uids from one import to the next.
- **A renamed style option keeps its preset.** If you rename an option of the component's `Style` property in Figma, its preset keeps its place and takes the new name, so what uses it keeps it. A name you gave the preset in the Control Panel stays.
- **A preset someone edited stays as they left it.** The `presets/install` command updates only the presets nobody has changed since they were installed. If you edited an import's preset in the editor, the new design doesn't reach it, so your edit is never overwritten. The grid marks such a preset **Modified**, and the command lists it as skipped:

  ```text
  skip      home-hero          default                      26b7a719-2cb5-44b6-bbe2-c32fe23c4bae  (modified since it was installed)
  ```

- **A part a new import adds reaches a preset you edited.** If the design gains a layer, a badge or a video's pause button, say, or a newer version of the importer draws a part under one of its elements, such as the pause button of a frame's background video, the build lists it as a new part. Then `presets/install` gives that part its look from the new design in each preset you edited before the import, and leaves everything you set as it was. A part you've already styled, or that you left without a look after it came, stays as you have it:

  ```text
  complete  home-hero          default                      26b7a719-2cb5-44b6-bbe2-c32fe23c4bae  (new since it was saved: badge)
  ```

  A preset you made in the Control Panel, by duplicating one, has no design of its own to take the part from, so the command only lists it as `incomplete`, with the parts it lacks. Open it in the editor and give them a look.

- **Your corrections stay.** The `overrides.json` file, described below, is applied again on every import.
- **The review starts again.** Any rebuild that changes what your site gets is a new build to check, so it returns to **To check** on the review board. That's a changed design, and also an override, a new name, a form placed or a newer importer. A rebuild that changes nothing your site gets keeps its verdict.

If you'd rather have the new design than an edit you made to a preset, import the component's own preset file over it.

> [!WARNING]
> Importing the preset file replaces your edit. If you want to keep a copy, duplicate the preset first.

Back up the database, then import the file:

```bash
php craft db/backup
php craft fields-library/presets/import fields-library/components/<handle>/presets/<preset>.json
```

The preset then matches the design again, and later imports update it as usual.

### Give older button and link styles the keyboard focus

An import gives the button and link styles that the `figma/styles` command makes the library's keyboard looks: the Brand's focus ring, the two-tone ring over a photo or a video, the hover's look while the keyboard focus is on them, and a button's press. Styles imported before 1.11.0 have none of these, and styles imported by 1.11.0 or 1.12.0 lack the two-tone ring. Importing their file again updates only the styles you haven't edited, so your edited button and link styles keep their looks and stay without a ring. The `figma/keyboard-looks` command adds only what each style lacks, and keeps every value you set.

Ask Claude Code:

```prompt
Give our imported button and link styles the keyboard focus they lack.
```

It runs the commands below, which you can also run yourself. First see the focus ring and the other looks each style would gain:

```bash
php craft fields-library/figma/keyboard-looks --dry-run
```

It lists each style, then one line for each look it would take, such as `+ button  outlineColor  focus  ink-accent`, or `+ button  outlineColor  mediaFocus  black` for the two-tone ring over a picture. A look you gave a style is never replaced: a style with its own focus colour keeps it, one whose box shadow is its focus ring takes no outline and no two-tone ring, and one with a look of its own under **Over an image** keeps it. Your own styles and the library's are left as they are. If you want what it lists, back up the database and run it without the option:

```bash
php craft db/backup
php craft fields-library/figma/keyboard-looks
```

It changes the presets as the editor does, so run it where admin changes are allowed, such as your local site, then deploy its Project Config. If you run it again, it adds nothing.

### Give older video controls the media ring

An import gives the pause and play buttons of a video, and a play button drawn over it, the media ring: a black outline with a white band against it, which shows on any frame of the video. Imports made by an earlier version gave them the Brand's ring, which can match the picture under it, or no ring at all. The same `figma/keyboard-looks` command replaces that ring, or gives the media ring where there is none, and changes nothing else.

Ask Claude Code:

```prompt
Give the video controls of our imported components the media ring.
```

It runs the commands below, which you can also run yourself. First see what would change:

```bash
php craft fields-library/figma/keyboard-looks --dry-run
```

After the button and link styles, it lists each imported component with a video, then a line for each ring it would replace, such as `~ video.video.pause  replaces the Brand's ring solid medium out-medium ink-accent`, and a line with `+` for each value of the media ring it would give a control that has no ring. A line with `~` that `moves the media ring inside its box` is a play button drawn over a video whose box cuts a ring drawn outside it, where `presets/keyboard-looks` of 1.12.0 drew it: the import draws its ring inside, and the command moves it there. The command can't tell that ring from one you set there yourself, so if you did, leave the run out or set your ring again after it. A line with `=` is a control whose ring you changed: it keeps your ring. Nothing else of the preset changes, and a preset you never edited stays as imported, so importing its design again still updates it.

A component built before 1.12.0 may not say which of its controls sit on a video, or its presets may give them no ring at all. The command then lists it as `left as it is` and gives the two commands that rebuild it from what it imported, without reading Figma again:

```bash
php craft fields-library/figma/plan <handle>
php craft fields-library/figma/build <handle>
```

Install what the build lists, as in [Import a changed design](#import-a-changed-design). That alone gives the media ring to the presets you never edited. Then run `figma/keyboard-looks` again for the ones you edited, and `presets/keyboard-looks` for the presets you made of the component, which `figma/keyboard-looks` leaves as they are. When the dry run lists what you want, back up the database and run it without the option:

```bash
php craft db/backup
php craft fields-library/figma/keyboard-looks
```

A button or a link on a photo or a video gets the media ring the same way, from this version on: the import marks the frame that draws the photo, where a button's style draws its **Focus** › **Over an image** look. An import built before doesn't, so build it again with the two commands above and install what the build lists. Only its `component.php` changes for a button. Then run `figma/keyboard-looks` for the presets you edited, as above, which gives a link there the media ring.

A video in a frame's own background plays as a silent loop behind the frame's content from this version on, with a pause button that has the media ring, at the frame's bottom-right corner, or its bottom-left where the frame holds a picture of its own. An import built before plays it as a player under the content, with no pause button. Build it again with the two commands above and install what the build lists. Its `component.php`, its template and its presets change, and nothing changes on a page whose background is an image. From 1.14.2 on, the install gives the pause button its look in a preset you edited too, as a [new part](#what-a-new-import-keeps). An import you rebuilt with 1.14.0 or 1.14.1 already has the pause button, so a preset you had edited by then shows it with no look of its own: give it one in the editor, on the frame's **Pause control** (under the frame, or under its parent when the frame is laid under the content after it), or install the new preset and make your edits again.

A frame's background video and its pause button are hidden from this version on in a version where the content drawn over the frame hides it whole, such as a footer's opaque panel that fills it on phones. An import built before shows the pause button there, over that content. Build it again with the two commands above and install what the build lists. Only its presets change. The install skips a preset you edited: in the editor, set **Visible on** on the frame's **Background image** and on its **Pause control** to hide them in those versions, or install the new preset and make your edits again. The **Pause control** is under the frame, or under its parent when the frame is laid under the content after it.

### Let the commands draw each ring on its side

The import draws a control's focus ring inside where the edge of a box that clips would cut a ring drawn outside it, and since 1.13.0 the component says on which side each ring is drawn. A component you imported before 1.13.0 doesn't say it, so `presets/keyboard-looks` draws a ring it adds there outside, where the box cuts it, and doesn't list the component. Rebuild each such component before you run the keyboard-looks commands:

```bash
php craft fields-library/figma/plan <handle>
php craft fields-library/figma/build <handle>
```

The rebuild reads what the component imported, not Figma, and changes only its `component.php`.

### Read the content model's diff first

Before you run `craft up` for a new migration, look at what changed in the fields:

```bash
git diff fields-library/components/<handle>/content-model.json
```

> [!NOTE]
> When a field's or a list's uid changes, Craft treats it as a new field, so what editors wrote would stay behind in the old one. When they have written in it, the plan and the build stop instead, write nothing and name the pages that hold it. `craft up` refuses the same change on every environment.

This happens when the designer renames a property or the frame that holds a list, because the uid comes from the name. If you see it and didn't expect it, ask the designer to keep the old name, or give the field its old `handle` back through an override, described next. A field's uid comes from its handle, so the old handle keeps the old field.

## Correct one import

Ask Claude Code:

```prompt
In the Home · Hero import, label the Paragraph field "Intro".
```

It runs the commands below, which you can also run yourself.

Sometimes one import needs a correction that doesn't belong in Figma, such as a field label that reads better for editors, a handle your templates already use, or another kind of field. You make it in the `overrides.json` file, in the component's folder, next to the files the importer writes. For example, this override changes the label of the Hero's `paragraph` field:

```json
{
    "schema": "figma-overrides@1",
    "model": {
        "props": {
            "paragraph": {"label": "Intro text"}
        }
    }
}
```

Then run the `figma/plan` command to see the correction, and the `figma/build` command to apply it, or import again. With this override, the Hero's plan shows the new label on its `paragraph` element:

```text
        paragraph <p> text → longText field “Intro text” (paragraph)
```

A label is part of the fields, so the build writes a new migration, which replaces the import's old one. To see that before anything is written, run the `figma/build` command with the `--dry-run` option. It prints:

```text
Would write /var/www/html/fields-library/components/home-hero
  changed component.php
  unchanged templates/default.twig
  unchanged presets/default.json
  unchanged samples/productDemo.png
  changed content-model.json
  unchanged figma.lock.json
  would write migrations/m261111_002410_fl_import_home_hero.php
  would remove migrations/m261111_001936_fl_import_home_hero.php
  dry run: nothing written
```

Install it as usual. The importer applies the correction on every import from now on, so it survives the designer's next change.

An override can change:

- under `model.props`, keyed by the element's id, a field's `handle`, its `label`, and its `kind`, which is `text`, `longText`, `richText`, `inlineText`, `link`, `image` or `switch`;
- under `interpret.nodes`, keyed by the Figma layer's id, an element's `id`, its `label`, its `role`, which is `container`, `text`, `button`, `image`, `icon`, `shape` or `drop` to leave the layer out, and its `tag`. The role `container` also answers `interpret.button.unmapped` for an instance of a team library's set you can't edit, whose description you can't add `CMS: container` to.

The `figma/plan <handle>` command prints each element's id, and the `figma/explain <handle> <element>` command prints its Figma layer id.

Use an override for what's specific to your site. A fix the design itself needs, such as a missing heading mark or a layer outside its parent, belongs in Figma, so every site that imports the design gets it. If the same correction would help every import, it's something the importer should do, so tell the plugin's makers.

> [!WARNING]
> The next import rewrites the package's other files, so an edit you make to them by hand is lost.

## Add a form inside an import

Ask Claude Code:

```prompt
Put the newsletter form at the end of the Home · Footer import.
```

It runs the commands below, which you can also run yourself.

A form isn't part of a design, so an import never has one. To put a newsletter form in an imported footer, or a contact form in an imported section, you mark its place after the import:

```bash
php craft fields-library/figma/form <handle> <element> --place=end
```

The `<element>` argument is the element the form goes in. It has to be one that holds others, outside every list. If you want to list the ones that can take it, run the command without an element. The `--place` option puts the form at its `start` or its `end`. The command writes the place into the `overrides.json` file and rebuilds the import, adding a **Form** field to it. Then back up the database, run `craft up`, and pick the form in the component's **Form** field, in the entry or the global set.

You can also do the same in the preset editor, without the console. Select the element, and click **At the start** or **At the end** in its **Form** section. [Formie](../integrations/formie.md#add-a-form-to-an-imported-component) walks through both.

The form isn't part of what the designer drew in Figma, so it doesn't change the import's fingerprint, and the automatic checks hide it while they measure. It does change the component's files, so the import returns to **To check** for a new look. The `--remove` option takes it out again. [Formie](../integrations/formie.md) explains how forms look and work on the site.

## Rename an import

Ask Claude Code:

```prompt
Rename the Home · Hero import to "Home · Banner".
```

It runs the commands below, which you can also run yourself.

The name editors see is the value of the `--name` option you import with. To rename an import, import it again with the new name, then back up the database and run `craft up`. Only the names change, and the fields, the presets and the content keep their uids.

Giving every import of a design system the same prefix, such as `--name="Acme · Hero"`, groups them under **Acme** in a section's **Modules**, its design system's menu.

## Make it your own

Ask Claude Code:

```prompt
Detach the Home · Hero import: I'll edit it in code from now on.
```

It runs the commands below, which you can also run yourself.

When you'd rather edit a component's template or manifest in code than keep it in sync with Figma, detach it:

```bash
php craft fields-library/figma/detach <handle>
```

It asks you to confirm, then deletes the package's `figma.lock.json` and `overrides.json` files. The headers of its files say where it came from, and so does the `figma.origin.json` file, so **Fields Library › Presets** still lists it under **Imported**, marked **Detached**. From then on the importer doesn't rebuild it, and its files are yours to edit, like a component you wrote yourself. Its entry type, fields, presets and migration stay as they are, so nothing changes for editors. If the import was approved, its link in Figma to the review page is removed too.

> [!WARNING]
> Detaching can't be undone, so the importer never rebuilds the component from Figma again.

The command refuses while the import's Brand isn't the active one, so load that Brand first. It also refuses while its `figma.lock.json` can't be read, because that's where it learns which Figma file to record.

[Customising a component in code](../extending/customising.md) covers the lighter ways to change a component's markup first.

## Delete a preset of an import

A component whose Figma set has a `Style` property imports one preset per option. To delete one you don't want, open the file's page in **Fields Library › Imports**, open the component's **…** menu and choose **Delete “<preset>”…**, or use **Delete…** on the preset in the component's grid. The dialog lists what uses the preset first, and a preset still in use can't be deleted, as with any preset (see [The presets grid](../presets/grid.md)).

The preset leaves the import for good: the import's `overrides.json` records it, and the import is built again without it, so importing the design again doesn't bring it back. To get it back, delete its entry from `overrides.json` (under `interpret` › `presets`) and import again.

- **The default preset can't be deleted:** it is the import itself, so remove the import instead.
- **It's an admin's action in development,** since it writes the import's files: a production site, whose files come from git, refuses it.
- **It's refused while the import can't be built again,** for example while its Figma file's Brand isn't the active one. The dialog says why, and nothing changes.

## Remove an import

In **Fields Library › Imports**, open the file's page: each component's **…** menu has **Remove import…**, and **Remove imports…** at the top removes every component imported from that file. The dialog says what goes, and Craft asks for your password before anything is removed. While content or another preset uses one of them, nothing is removed, and the dialog lists what uses each one, with links. Once a file has no component imported, the page offers **Remove from Imports** (below).

Or ask Claude Code:

```prompt
Remove the Home · Hero import.
```

It runs the commands below, which you can also run yourself.

In development, remove an import you no longer need:

```bash
php craft fields-library/figma/remove <handle>
```

It asks you to confirm, then checks the content first.

> [!WARNING]
> Removing an import deletes its entry type, and every block of that type goes with it.

So while a page, a draft or a global set still holds one of its blocks, the command stops and removes nothing. It doesn't matter which preset the block picked, or whether it picked one at all. It prints:

```text
  STOP: the component home-hero is still in the content: 1 entry value. Remove that content, or move it to another component, first. Nothing was removed.
```

Remove those blocks, or move their content to another component, and run it again. When the import is a global, delete its global set in **Settings › Globals**, as the message reminds you. Old revisions don't count. It also stops, naming the preset, while another preset still points at one of the import's presets. Point that preset somewhere else first.

The check sees only the site it runs on. When you deploy the removal, `craft up` checks each other environment the same way: while its content holds one of the import's blocks, it refuses to delete the entry type, changes nothing and names the pages, such as `error: Fields Library: content is stored in entries of the entry type fl_home_hero_module this change deletes (Home). Nothing was changed. …`. Remove those blocks there, then run `craft up` again.

When the component has sample images, the removal also writes a migration, `m…_fl_remove_<handle>.php` with the handle's hyphens as underscores, that deletes them on every other environment. Commit it with the rest, and `craft up` runs it where you deploy.

Once nothing holds it, it removes the presets, the sample images, the entry type and its fields, then the component's folder and its migration, listing each step:

```text
  deleted the preset home-hero/default
  removed the presets
  deleted the sample image home-hero-productDemo.png
  removed the sample images
  removed fl_home_hero_module from fl_modules_engine
  deleted the entry type fl_home_hero_module
  deleted the field fl_home_hero_dropdown
  removed the content model
  forgot its review on the line (0 problems, 1 event)
  wrote migrations/m261127_033142_fl_remove_home_hero.php: it deletes the sample images on every other environment, so commit it with the removal
  deleted migrations/m261127_031312_fl_import_home_hero.php
  deleted /var/www/html/fields-library/components/home-hero
```

If Craft refuses a step, it stops there and says what it removed and what it didn't, so you can run it again.

A few things outlive the import on purpose:

- **Its classes stay in the site's CSS** until the next build. Run `npm run build`, which regenerates the list of classes the site's presets use, to drop them.
- **Its component set stays in Figma**, and you can import it again later, starting its review afresh at **To check**. Its review on the review line goes with the import, unless another import of yours comes from the same set.
- **Its working folder stays** in `storage/fields-library/figma/<handle>/`. Delete it if you don't plan to import the component again.

### Remove a Figma file from Imports

Ask Claude Code:

```prompt
Take the Figma file we no longer import from off Imports.
```

It runs the commands below, which you can also run yourself.

Once none of a file's components is imported, the file can still show in **Fields Library › Imports**, for the sets of it the review board holds, such as one a designer marked Ready for dev. To take it off, open the file there and click **Remove from Imports**, then **Remove**.

> [!WARNING]
> Removing a file from Imports deletes its items from the review board, with their problems and history. The Figma file isn't touched, nor are its comments or the review links in it.

Only an admin can remove a file, and it's refused while a package of your site still imports from the file, or while a package's `figma.lock.json` can't be read. From the console, the `figma/forget` command does the same, and its `--dry-run` option shows first what would go:

```bash
php craft fields-library/figma/forget <fileKey> --dry-run   # what would go
php craft fields-library/figma/forget <fileKey>
```

It refuses while a component is still imported from the file, so remove those first. If the file had webhooks pointing at your site, delete them too, because they would keep calling your site, which now ignores them. The `figma/webhooks` command deletes them with its `--remove` option:

```bash
php craft fields-library/figma/webhooks <fileKey> --remove
```

## Work with a second design system

Ask Claude Code:

```prompt
Import from this second design system, with its own Brand: <figma link>
```

It runs the commands below, which you can also run yourself.

Your site has one Brand, and the importer reads one Figma file's foundations at a time. To import from the file of another design system, give each system its own Brand file, and load the one you're working on:

1. **Save the current Brand** to a file, and commit it with the site:

   ```bash
   php craft fields-library/brand/save fields-library/brands/<system>.json
   ```

2. **Make the new system's Brand.** Start it from the plugin's default Brand, so it holds none of the first system's tokens, because loading a file keeps the tokens the Brand already has. These commands save the default Brand to a file and load it:

   ```bash
   php craft fields-library/brand/save fields-library/brands/default.json --defaults
   php craft fields-library/brand/load fields-library/brands/default.json
   ```

   The load warns that the first system's presets use tokens this Brand lacks, so they show **Brand not active** until you load their Brand again. Export the new system's foundations to a file of their own, back up the database, and load them with the `figma/foundations` command, `php craft fields-library/figma/foundations --file=<that file>`. Check its colours and fonts on the **Brand** page, then save it with the `brand/save` command, `brand/save fields-library/brands/<new system>.json`.
3. **Import its button and link sets with its name**, so their presets are its own and don't replace the first system's:

   ```bash
   php craft fields-library/figma/styles <set> --system="<its name>"
   ```

   Its presets are then called **<its name> · Button · Primary** and so on. Without the `--system` option, the `figma/styles` command refuses a set whose presets another file's styles already map, because it would replace that system's buttons.
4. **Import its components** as usual.
5. **Switch back** to a system whenever you work on it:

   ```bash
   php craft fields-library/brand/load fields-library/brands/<system>.json --dry-run
   php craft fields-library/brand/load fields-library/brands/<system>.json
   npm run build
   ```

While one system's Brand is active, the other system's imports show **Brand not active** in the Control Panel. They render without the colours, type, spacing and radii the active Brand lacks, and the `css/export`, `presets/install` and `components/validate` commands report them without failing. If you want to measure one of them with the `figma-verify` tool, pass its Brand file with the `--brand` option, `--brand=fields-library/brands/<system>.json`. [Brand files](../brand/files.md) explains saving and loading a Brand.
