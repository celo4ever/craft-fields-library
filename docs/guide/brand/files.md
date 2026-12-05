# Brand files

A Brand file is your whole Brand in one JSON file. Save one before you try a different look, so you can come back to it. Load it on another site to give that site the same Brand. To move a whole design, load the Brand file there first and then import your presets, as [Export presets](../presets/grid.md#export-presets) describes. If you import from more than one Figma file, keep one Brand file per design system.

## Export

To download the whole Brand, click **Export** on the Brand page. The JSON file is named after your site and the day, and it holds the colours and their stops, the single colours, the gradient, the Background tones, the fonts, the type scale, the text marks, the spacing, the radius, the motions and the layout, and the Figma file the Brand was loaded from. Export works in production too.

## Import

> [!WARNING]
> Loading a file replaces the site's Brand as a whole and discards any unsaved changes on the page. Click **Export** first if you might want the current Brand back.

1. Click **Import…** and choose a Brand file.
2. Read the list of what loading it changes, one line per part of the Brand, such as `Colours changed: Primary (primary)`, `Text styles: Heading 1, Body` or `Spacing`.
3. Click **Load Brand**.
4. To see the new Brand on the site, build its CSS with `npm run build`, or reload the page while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs.

![Loading a Brand file, with the list of what it changes and the Load Brand button](../images/brand-files-import.png)

## Save and load from the console

The `brand/save` and `brand/load` commands do the same from the console. To save the Brand to a file, see what loading that file would change, load it and build the site's CSS, run:

```bash
php craft fields-library/brand/save brand.json
php craft fields-library/brand/load brand.json --dry-run
php craft fields-library/brand/load brand.json
npm run build
```

- The `brand/save` command writes the Brand to a file. If you want the Brand a new site starts with instead, add the `--defaults` option.
- The `brand/load` command loads the file. With the `--dry-run` option, it lists what loading would change and writes nothing.

## What a file keeps

A Brand file holds the whole Brand, including the Figma file it was loaded from, which the next load compares with. Its scales, single colours, text marks and motions keep their identity, so presets that use those colours or motions, and words marked with those marks, look the same after a load. If loading a file would take away a colour that presets use, the preview warns you first.
