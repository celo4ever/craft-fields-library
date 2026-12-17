# Importing by hand

When you [import a component with Claude Code](importing.md), it runs the importer's commands for you, in order. Here they are with what each one prints, so you can work without Claude Code, or read what it did and why. One step always goes through Claude Code and Figma's MCP server, exporting the file's foundations, because Figma's REST API shares a file's variables only on its Enterprise plan. Every output here is real, and it comes from importing the Hero of this website's home page into a fresh site.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`, and `npm` as `ddev npm`. Run `vendor/bin/figma-verify` on your own machine, from the project's root.

## Connect the Figma file first

A component in Figma doesn't hold its own colours and type. Its fills point to colour variables, its paddings to spacing variables, and its texts to text styles, all defined once for the whole file. The importer translates those references by name, so a fill bound to `primary/500` becomes the Brand colour `primary/500`. For that to work, the Brand has to hold the file's variables and text styles under the same names first. Until it does, the importer has nothing to translate a reference into, and it stops with the error `contract.foundations`.

Buttons and links work the same way. A button inside a component is an instance of the file's Button set, and its look belongs to that set, not to the component. So the Button and Text link sets are imported first, as style presets, and every button in every later import points to one of them.

## Load the file's foundations into the Brand

### Export them from Figma

Figma's REST API shares a file's variables only on its Enterprise plan, so the foundations are exported from inside Figma instead, into one file in your project, `fields-library/figma/foundations.json`. Commit it with the site. The `figma-prepare` skill does this with Claude Code, through Figma's MCP server, so ask Claude Code to export the file's foundations. [What Claude Code can and can't do](claude-code.md) describes the skill.

The export holds the file's colour variables, its spacing and radius variables, the `content-width` variable, its text styles, its text marks (the styles named `Marks/<name>`), and the modes of its `Font Size` collection that give each text style its size per version. [Preparing a Figma file](preparing.md#foundations) describes what the file needs to declare.

### Load them into the Brand

On the **Brand** page, open the **Figma** tab. It shows the file your Brand was loaded from, the export in `fields-library/figma/foundations.json`, and what a load would change, one row per token. Each row shows the file's value, the Brand's, what happened (new in Figma, changed in Figma, changed in the Brand, changed in both, removed in Figma) and your choice, **Take Figma**, **Keep Brand** or **Remove**. Each row starts at its usual choice, and a row changed in both waits for yours. **Take all from Figma** and **Keep all** choose for every row. **Load into the Brand** writes them. It waits while the page has unsaved changes, and asks first when the export is another Figma file than your Brand's.

From the console, first look at what loading would change with the `--dry-run` option of the `figma/foundations` command, which writes nothing:

```bash
php craft fields-library/figma/foundations --dry-run
```

It reads the export and compares it with the Brand, one row per token, whether a colour, a font, each field of a text style, a spacing or radius value, a text mark or the content width. The run below is from a new site, whose Brand is still the plugin's default, with an export of 12 November of the file this website is designed in. The file has grown since, and the [tutorial](../tutorials/figma-import.md)'s later export holds 141 variables. With most rows left out and a long one shortened, it printed:

```text
  read: 4 collections, 92 variables, 17 text styles, 4 paint styles
  fingerprint: none in the file (written by hand, or exported before the fingerprint); its content's is d452a850
  Fields Library — Editor style guide (<fileKey>), exported 2026-11-12T12:01:11.262Z; modes: Desktop → lg, Mobile → base
  157 row(s), 28 the same, 129 differ
    font:principal                     figma        take: Figma DM Sans · Brand Inter
    color:primary-500                  figma        take: Figma #3154e9 · Brand #5558e6
    color:neutral-500                  figma        take: Figma #6d706b · Brand #64748b
    color:navy-bg                      new          take: Figma #10162b · Brand —
    textStyle:h1.font                  figma        take: Figma DM Sans · Brand Inter
    textStyle:h1.weight                figma        take: Figma 400 · Brand 700
    textStyle:h1.sizes                 figma        take: Figma {"base":32,"lg":49.128} · Brand {"base":48}
    textStyle:body-md.sizes            figma        take: Figma {"base":13,"lg":13} · Brand {"base":16}
    textStyle:logo                     new          take: Figma {"name":"logo","font":"DM Sans","weight":700,…} · Brand —
    spacing:space-24                   new          take: Figma 24px · Brand —
    radius:md                          figma        take: Figma 8px · Brand 0px
    mark:accent                        new          take: Figma {"name":"Accent","color":"primary-500"} · Brand —
  dry run: nothing written
```

The first two lines say what the file holds and whether it's the export Figma gave. An export made today carries a fingerprint, and the command refuses a file whose content doesn't match it, such as one with a value mistyped, so you export it again. This older export has none, and is read with a note. The `modes` part shows which breakpoint each mode of the `Font Size` collection becomes, so you can check that the file's type sizes land on the right screens.

Each row names the token, says how it differs and what loading does with it, and gives its value in Figma and in the Brand:

| How it differs | What it means | What loading does |
|---|---|---|
| `new` | Only the file has it, such as the colour `navy/bg` | takes Figma's |
| `figma` | Figma changed it since the last load. On a first load, it's a name the Brand already has, such as `primary-500` or Heading 1 | takes Figma's |
| `brand` | You changed it in the Brand since the last load | keeps the Brand's |
| `both` | Both changed it, or the file names a token you made in the Brand with another value | waits for your choice |
| `removed` | The file no longer has it | keeps it, as a token of the Brand's own |

The rows that are the same aren't listed. A file that breaks a rule stops here and writes nothing, and the command gives the reason. It stops for any of these:

- two variables that end up with the same name;
- a colour named like one of the editor's own (`ink-…`, `transparent`);
- a text style named like a Tailwind size (`text-sm`);
- a spacing named like one of the controls' own values (`24`, `px`, `auto`, `section`, `26px`, `base`);
- a radius `none` that isn't 0.

A colour with transparency is left out, with a note, because the Brand's colours are opaque.

When the table looks right, back up the database, run the command for real, and build the site:

```bash
php craft db/backup
php craft fields-library/figma/foundations
npm run build
```

This writes the rows into the Brand and regenerates its CSS, and the build puts them into your site's stylesheet. Here's what changes:

- **The file's tokens become the Brand's.** A colour named like a stop of a Brand colour group, such as `primary/500`, becomes that stop, and any other colour becomes a colour of its own under its Figma name, such as **navy / bg**. The text styles, spacing and radius values join the Brand under their Figma names, and the family of the file's body text becomes the Brand's principal font.
- **You can change them in the Brand.** The **Brand** page lists the file's colours, text styles, spacing and radius values and its marks with the Brand's own, each with its badge, and you edit them there like any other. The next load shows your change as `brand` and keeps it.
- **The editor names the file's colours.** In the preset editor, a colour list names the design's own colours as Figma does, such as **Dividers / Divider 1**: a scale's stops in its strip, any other colour under **Single colours**.
- **The file's text marks join the Brand's.** Editors find them in the **Styles** menu of a title or a rich text, and imports keep the words the design marks. The Brand page lists them under **From Figma**, where you can edit them. A Figma mark whose class one of the Brand's own marks already uses waits for your choice, like any `both` row.
- **The Content width becomes the file's.** The Brand's **Content width** is set to the value of the file's `content-width` variable, so the library's blocks and the imports stop at the same width.
- **The library's blocks follow the Brand too.** They render with the Brand's text styles, colours and fonts, so after this load they use the file's. On this website, that's DM Sans, Figma's type sizes and its primary blue. Look at a page with library blocks, and at a post, before you deploy.

Names are turned into Brand names by a simple rule. A colour's path, such as `black/black-1`, becomes `black-black-1`. A text style takes the last part of its path, so `Typography/Headings/Heading 1` becomes `heading-1`. When two text styles end the same way, the parts of the path every style shares are dropped instead, so `Typography/Desktop/Body` and `Typography/Mobile/Body` become `desktop-body` and `mobile-body`.

When the designer changes the foundations later, export them again and open the **Figma** tab, or run the `figma/foundations` command with `--dry-run` again. The table then lists only what changed since the last load. A `both` row stops the load until you choose for it, by its key or by a part of it, such as `color` or `textStyle:h1`. For example, this takes Figma's `h1` text style and keeps the Brand's `primary-500`:

```bash
php craft fields-library/figma/foundations --take=textStyle:h1 --keep=color:primary-500
```

The `--take` option takes Figma's value, `--keep` keeps the Brand's, and `--drop` removes a token the file no longer has. The value `all` names every row the choice applies to. Removing a token that presets still use is refused. Each import follows the Brand, so it picks up the new values after your next `npm run build`.

## Import the Button and Text link sets

The file's Button set and Text link set each say what they are in their description, with the line `CMS: button` or `CMS: link`. Import each set as style presets, one set at a time:

```bash
php craft fields-library/figma/pull "<set url>" --handle=<set>
php craft fields-library/figma/styles <set>
vendor/bin/figma-verify <set>        # on your machine: each preset against its variant
php craft db/backup
php craft fields-library/presets/import fields-library/figma/styles/<set>.json
npm run build
```

- **`figma/pull`** reads the set from Figma into its working folder. The URL is the set's own, so select the component set in Figma and copy its link. `<set>` is a short name you choose, such as `button`.
- **`figma/styles`** makes one style preset for each option of the set's `Style` property, named after the set and the option. A preset holds the button's padding, radius, colours, text style and hover, its icon if it has one, and the icon's move on hover. It writes the presets to `fields-library/figma/styles/<set>.json` and records, in `fields-library/figma/map.json`, which preset each option maps to.
- **`presets/import`** installs those presets, and the build adds their classes to your site's CSS. Imported again after a change in Figma, it keeps a style you changed in the editor (its warning `edited_kept`), unless you add `--overwrite`. It writes the list of classes your presets use before Vite runs, so it picks up the new ones.

For this website's Button set, which has two styles, the `figma/pull` command printed:

```text
button: Button (COMPONENT_SET) from Fields Library — Editor style guide
  variant 87:2 Style=Filled
  variant 87:6 Style=Outline
  workspace /var/www/html/storage/fields-library/figma/button
  next: php craft fields-library/figma/styles button
```

Then the `figma/styles` command printed:

```text
  button-filled  “Button · Filled”  50ed1eb0-3701-41eb-9cba-d553f693ca9b
  button-outline  “Button · Outline”  965eedfd-3555-4fa1-bd40-e6558eeab167
  issues: {"info":1}
    info styles.group.dropped Button · Outline: the button-style node takes no minHeight, so it is left out.
  fields-library/figma/styles/button.json
  map.json: 2 entries
  next: vendor/bin/figma-verify button, then take a snapshot and php craft fields-library/presets/import fields-library/figma/styles/button.json
```

The first two lines are the presets, each with its handle, its name and its uid. The uid is derived from the preset's handle, so importing the set again updates the same presets instead of adding new ones. The `pull` command suggests `figma/styles` because the set's description says `CMS: button`. For a component set, it suggests `figma/plan`. The `info` issues are notes, not problems. They list settings Figma has that a style preset has no place for, such as the Outline's fixed height here, which its padding draws instead.

The `figma/styles` command checks the set's anatomy first, and writes nothing until it's right. The label must be a text layer named `Label`. A link's underline must be a rectangle named `Underline` right under the label, never a text decoration. If the set breaks one of these rules, the error says which layer to fix in Figma. If you want to see what it would write without writing it, add the `--dry-run` option.

### Check each preset

Before you import a set's presets, measure them against Figma with the `figma-verify` tool, from the project's root on your machine:

```bash
vendor/bin/figma-verify button
```

It prints each preset's result, then a summary:

```text
  ok   button-filled                height 52 → 52, width 191.27 → 126.52
         width 191.27 → 126.52, fixed in Figma: its host sets it
  ok   button-outline               height 52 → 52, width 191.27 → 126.52
         width 191.27 → 126.52, fixed in Figma: its host sets it
Button: 2/2 style presets hold against their Figma variants (1 px, looks ΔE ≤ 2)
```

It renders each preset on its own with its variant's label, and checks it within 1 px. It always checks the height, and the width only when the Figma variant fits its label. A style has no width of its own, so a variant with a fixed width gets it from the component it's used in, and the check reports it without failing. It also compares the background, when Figma paints a solid one, and the label's colour and size. A preset that's off reads `off`, with Figma's value and the render's. For example, this file's Outline once rendered 54 px tall against its variant's 52, because its frame had **Include strokes in layout** on with a fixed height, so Figma squeezed the label and the page didn't. Turning that option off in Figma, where the stroke is decoration, made it hold. A difference here would show up in every button that uses the preset, so this is the moment to catch it.

Then open **Fields Library › Presets › Button style** or **Link style**, where the set's presets come after the library's under **Imported · <file name>**, to see each one as a specimen, and its hover look, which the measure doesn't cover.

### What `map.json` holds

The `map.json` file is shared by every import of your site, and you commit it with the site. After the `figma/styles` command runs, it has one entry per style, keyed by the Figma file, the set and the option:

```json
{
    "components": {
        "<fileKey>/Button|Style=Filled": {
            "component": "button-style",
            "name": "Button · Filled",
            "node": "<the set's node id>",
            "preset": "50ed1eb0-3701-41eb-9cba-d553f693ca9b",
            "status": "proposed"
        }
    },
    "schema": "figma-map@1"
}
```

When the importer meets a Button instance with `Style=Filled` in a component, this entry tells it which preset that button uses. If a component uses a style that isn't in `map.json`, because its set was never imported or the designer added an option since, the import stops with `contract.button`. Import the set again with `figma/styles` and the new option gets its entry.

## Version names

The importer knows the version names `Mobile` or `Phone`, `Tablet` or `iPad`, `Laptop`, `Desktop`, and `Wide` or `Large`. If your file uses other names, map them once in `map.json`, next to `components`:

```json
"versions": {"Handheld": "base", "Notebook": "lg"}
```

The values are the editor's breakpoints, `base`, `sm`, `md`, `lg` and `xl`. [Screen sizes](../presets/editor.md#screen-sizes) lists the width each one applies from.

If you work with a second design system, it needs its own Brand and its own style presets, and [Changing an import later](updating.md#work-with-a-second-design-system) has the steps.

## Check the project for one component

Once the foundations and the styles are in, ask the importer whether the project is ready for a component. When the Brand foundations and the button and link styles read `ok`, the file is connected. You do that once per file, and the next component you import from it starts here. To get the component set's URL, select the set in Figma and copy its link. Then give it to the `figma/doctor` command:

```bash
php craft fields-library/figma/doctor "<figma url>"
```

It prints one line per check:

```text
  ok      Figma token: FIGMA_TOKEN opens Fields Library — Editor style guide (<fileKey>).
  ok      Brand foundations: The Brand's foundations are of Fields Library — Editor style guide (<fileKey>).
  ok      Button and link styles: The button and link styles of Fields Library — Editor style guide (<fileKey>) are imported.
  ok      Admin changes: Admin changes are allowed: an install can write Project Config.
  ok      Folders: The components and migrations folders can be written.
  ok      Import line: The import line is installed (the CP review of each import).
  ok      Site CSS: The site's CSS is generated and built.
  ok      Verify: Node v26.12.1, the site's Tailwind and Playwright can render and measure for Verify.
Ready to import.
  next: php craft fields-library/figma/import <fileKey>/92:30 --handle=<handle>
```

Each check reads `ok`, `missing` or `warning`. A `missing` line comes with the commands that fix it, so work down the list until nothing is missing. Once everything is ready, the doctor prints the import command for this component.

## Import it

Import the component with the `figma/import` command, giving it the set's URL, a handle and a name:

```bash
php craft fields-library/figma/import "<figma url>" --handle=home-hero --name="Home · Hero"
```

- **`--handle`** names the component in your project, and its folder is `fields-library/components/<handle>/`. Without it, the handle is the component set's name after its last `/`, in kebab case. A handle the library already uses, such as `hero` or `pricing`, is refused, so a set named like a library component needs its own, such as `--handle=acme-pricing`. So is a handle another of your imports uses for a different Figma set, so one import never replaces another.
- **`--name`** is the name editors see in the Control Panel, and it defaults to the set's name too. Give every import of one design system the same prefix, such as `Acme · Hero`, so a section's **Modules** groups them under an **Acme** menu.

The command reads the component from Figma, plans it and builds it in one go, and prints each step:

```text
home-hero: Hero (COMPONENT_SET) from Fields Library — Editor style guide
  variant 92:9 Breakpoint=Desktop
  variant 143:115 Breakpoint=Mobile
  workspace /var/www/html/storage/fields-library/figma/home-hero
  planned: no error
Writing /var/www/html/fields-library/components/home-hero
  new component.php
  new templates/default.twig
  new presets/default.json
  new samples/productDemo.png
  new content-model.json
  new figma.lock.json
  new migrations/m261116_092716_fl_import_home_hero.php
  next, to install it:
    php craft db/backup
    php craft up
    php craft project-config/diff
    php craft fields-library/css/export
    npm run build   # the site's front-end build
    php craft fields-library/css/verify
```

Read it from the top. The first lines are Extract's. They show the component set it read, the two variants it found, one per version, and the working folder it read them into. `planned: no error` means the design meets every rule, so Build went ahead. It then lists each file it wrote into the component's folder, and the migration that installs it. Last come the install steps. Installing is a separate step on purpose, so that you read the plan and measure the component first.

The doctor's own suggestion, `<fileKey>/92:30`, is a short form of the same URL, and the `figma/import` command takes either.

If the design breaks a rule, the import stops after the plan. It prints the errors, builds nothing, and writes the checklist `prepare.md`, which [When the plan finds problems](#when-the-plan-finds-problems) describes.

## Read the plan

The `figma/import` command stops after a short summary of the plan. To see the whole plan, run the `figma/plan` command on its own. It only reads the working folder, so you can run it as often as you like:

```bash
php craft fields-library/figma/plan home-hero
```

It prints the element tree and the plan's issues:

```text
home-hero (Home · Hero): 12 nodes, 6 props
  section <div> container
    container <div> container
      content <div> container
        heading <h1> text → inlineText field “Heading” (heading)
        paragraph <p> text → longText field “Paragraph” (paragraph)
        links <div> container
          primaryCta <a> button → link field “Primary CTA” (primaryCta)
          secondaryLink <a> button → link field “Secondary link” (secondaryLink)
      demoPanel <div> container
        productDemo <div> container → image field “Product demo background” (productDemoBackground)
        belowImage <div> container
          closerLook <a> button → link field “Closer look” (closerLook)
  issues: {"info":3}
  next: php craft fields-library/figma/build home-hero --dry-run
```

The tree is the component's HTML, one line per element, and it's where you check that the importer understood the design. Each line reads:

```text
heading <h1> text → inlineText field “Heading” (heading)
│       │    │      │                │         └ the field's handle
│       │    │      │                └ the field's label, as editors see it
│       │    │      └ the kind of field it becomes, if it's content
│       │    └ its role: container, text, button, image, icon or shape
│       └ its HTML tag
└ the element's id, which the preset editor and the other commands use
```

Here's what to look for:

- **Every text, image and button you expect to edit has a field**, with a label an editor will understand. The Hero's six fields are all there.
- **Headings have a heading tag.** The Hero's `heading` is an `<h1>` because its Figma layer is named `Heading #h1`. An unmarked text is a `<p>`. If one should be a heading, add the mark to its layer in every version and import again.
- **Lists show as `× <n> → list`**, with their items' fields under them. The Hero has none.
- **Every text keeps its look.** The Hero's heading is an inline text field because one word of it, "possibility.", uses the Figma style `Marks/Accent gradient`, so the site renders that word with the Brand's mark of the same name. A word styled apart with no `Marks/` style would stop the plan instead, with `contract.text_run`.
- **Every warning makes sense to you.** The Hero has none.

The plan only counts its `info` messages. They're notes, such as a list it found, and never need a fix. Each step's file in the working folder holds them in full. [When an import stops](messages.md) explains every message.

## Follow one element through every step

When an element comes out wrong, the `figma/explain` command shows how each step decided it. It shows the Figma layer behind it, what Interpret read, each style value Translate gave it at each breakpoint and why, and the field Model made. To explain the Hero's primary button, run:

```bash
php craft fields-library/figma/explain home-hero primaryCta
```

It prints:

```text
primaryCta: “Primary CTA” <a> button, Figma layer {"base":"143:120","lg":"92:14"}
  interpret  size {"px":342,"sizing":"fill"} × {"px":52,"sizing":"hug"}
  translate  [base] imageWidth = full  (sizing.fill_cross; figma "fill", measure 1, delta 0)
  translate  [lg] flexShrink = shrink-0  (sizing.no_shrink; figma "fixed", measure null, delta null)
  translate  [lg] imageWidth = 191.27px  (sizing.fixed.exact; figma 191.27, measure 191.27, delta 0)
  translate  ref = 50ed1eb0-3701-41eb-9cba-d553f693ca9b  (map.component; figma "Button|Style=Filled", measure "Button · Filled", delta null)
  model      link prop, field instance “Primary CTA” (primaryCta) of fl_link
  issues: {"info":1}
```

Each `translate` line is one decision. It gives the breakpoint, the setting and its value, then in brackets the rule that decided it, what Figma declared, and how far the value is from it (`delta 0` is an exact match). So you can read that the button fills its column on phones (`imageWidth = full` at `base`), keeps a fixed width of 191.27 px from `lg` up, and uses the style preset **Button · Filled** because its Figma instance is `Style=Filled`. Its look beyond that, its colours and padding and hover, belongs to the style preset, so it isn't here.

The element ids are the plan's, so `figma/explain home-hero heading` explains the heading.

## When the plan finds problems

A design that breaks a rule doesn't build, and the plan tells you exactly why. For example, this is the plan of an earlier version of the home page's Pricing section, before its design was fixed:

```text
home-pricing (Home · Pricing): 14 nodes, 3 props
  section <div> container
    heading <div> container
      heading2 <p> text → text field “Heading” (heading)
      subtitle <p> text → longText field “Subtitle” (subtitle)
    cards <div> container
      pricingCard <div> container × 2 → list “Cards” (Matrix fl_home_pricing_cards, one entry per item)
        title <p> text → text field “Title” (headline) in each “Cards” item
        description <p> text → longText field “Description” (description) in each “Cards” item
        features <div> container
          feature <div> container × 4 → list “Features” (Matrix fl_home_pricing_features, one entry per item)
            check <div> container
              checkmark <span> icon
            label <p> text → text field “Label” (label) in each “Features” item
        button <a> button → link field “Button” (button) in each “Cards” item
  issues: {"error":1,"info":8,"warning":1}
    warning contract.content_width C8 · S2: The content of “Pricing” grows with the screen: no frame of it has its maximum width bound to the foundations' “content-width”, so on a screen wider than the content width it keeps growing where the CMS's blocks stop.
    error contract.list [pricingCard] C6 · S6: the 2 items “Pricing card” of “Cards” are on different styles (Pricing card|Style=Default, Pricing card|Style=Featured): a list's items share one style, so every item would take the first one's look.
```

The tree shows what the importer understood, with two lists, the cards and the features inside each card. The **Title** field's handle is `headline`, because Craft reserves `title`. Then come the messages:

- **The error** is on the `pricingCard` list. Its two cards are instances of one component on different `Style` options, Default and Featured. A list has one template, so the second card would lose its own look. Rather than build that, the importer stops. `C6 · S6` points to the rule and to the step of [Preparing a Figma file](preparing.md#sections-step-by-step) that fixes it.
- **The warning** says the section's content has no maximum width bound to `content-width`, so it would keep growing on wide screens. A warning doesn't stop the build, but it's worth fixing.

Instead of the component, the importer writes a checklist for the designer, `prepare.md`, in the working folder. You can also write it at any time with the `figma/prepare <handle>` command. For this design it reads:

```markdown
## S2 · Structure

- [ ] Check: put the content of “Pricing” in a frame (Container) that fills the section, centred, with its maximum width bound to the variable “content-width” and the page margin as its side padding; the root keeps its background and its top and bottom padding.

## S6 · Instances: buttons and lists

- [ ] On “Pricing card”: give the items of “Cards” the same style options; or, if each is a fixed element with its own look, make each an instance of a component of its own, not of one set's variants.
```

The steps are in the order of the method, and an item marked **Check** is a warning that the import doesn't need. The designer can work through the list by hand or paste it into Figma's AI. Once the design is fixed, run the same `figma/import` command again. [When an import stops](messages.md) explains every message you can meet.

## Measure it

A plan that reads well can still render something slightly off, so before installing anything you measure the result. The `figma-verify` tool renders the component exactly as the site would, without installing it, and measures it in a real browser against the pictures Figma made of each version.

It needs Playwright, the browser automation library, in your project:

```bash
npm install --save-dev @playwright/test
npx playwright install chromium
```

In a DDEV project, add the package with `ddev npm install --save-dev @playwright/test`, so the container keeps its own builds of the site's native modules, and run `npx playwright install chromium` on your machine.

> [!WARNING]
> Installing the package from your machine instead swaps those modules for your machine's, and the site's CSS stops compiling inside DDEV until you run `ddev npm install` again.

Then run the `figma-verify` tool from the project's root on your machine:

```bash
vendor/bin/figma-verify home-hero
```

It prints a summary, then each version's boxes:

```text
home-hero: verify/render.html for base 390 px, lg 1068 px (151 candidates → /var/www/html/storage/fields-library/figma/home-hero/verify/render.css)
  next on the host: vendor/bin/figma-verify home-hero
home-hero: 24/24 node boxes within 4 px over base, lg; 0.68 % of pixels differ on average; looks: 72/72 checks hold; focus: 30/30 checks hold; contrast: 6/6 rings hold
range: 4/4 widths between the versions lay out as their design width (360, 1023, 1024, 1920)

base at 390 px: 12/12 nodes, 1.04 % pixels
  node              figma                 render                off
  section           0,0 390×619           0,0 390×619           0 px
  container         0,32 390×531          0,32 390×531          0 px
  content           24,32 342×260         24,32 342×260         0 px
  heading           24,32 342×80          24,32 342×80          0 px
  paragraph         24,132 342×54         24,132 342×54         0 px
  links             24,206 342×86         24,206 342×86         0 px
  primaryCta        24,206 342×52         24,206 342×52         0 px
  secondaryLink     24,274 146×18         24,274 145×18         0.73 px
  demoPanel         24,324 342×239        24,324 342×239        0 px
  productDemo       40,340 310×177        40,340 310×177        0 px
  belowImage        40,517 310×30         40,517 310×30         0 px
  closerLook        40,529 129×18         40,529 128×18         0.83 px
  …/storage/fields-library/figma/home-hero/verify/diff-base.png
  looks: 36/36 checks hold
  focus: 15/15 checks hold on 3 elements
  contrast: 3/3 rings hold 3:1 on 90 % of each side

lg at 1068 px: 12/12 nodes, 0.32 % pixels
  …
```

It measures four things, at each version's own width, here 390 px for Mobile and 1068 px for this design's Desktop:

- **Boxes.** Every element's position and size, in the render and in Figma, side by side. An element passes when it's within 4 px of the design. The offset is measured from what places the element, so one that only moved because a sibling grew isn't counted against it. The sibling is.
- **Pixels.** The share of pixels that differ between the render and Figma's picture. A small share like this one usually comes from the way a browser and Figma each render text, not from the layout, so the boxes are the number to trust.
- **Looks.** Each text's colour, size, weight, line height and letter spacing, each background, and any element the CSS hides by mistake, compared with what Figma declares.
- **Focus rings.** Verify moves the keyboard focus through the import, as the Tab key does, and checks each element it reaches against your Brand's focus ring: its style, width, offset and colour, its corners where it fills a rounded box, and that nothing cuts it off, a box that clips what it holds or the side of the screen. A control over a video is checked against the media ring instead, the black outline with its white band. A Figma design draws no keyboard focus, so a ring that's off is the import's or its style preset's, never the design's. Verify also photographs each element focused and at rest, and checks that its ring can be seen on what it sits on: it must read 3:1 along 90 % of each side, against the colour under it or beside it. The `contrast` line counts the rings that do, and one that doesn't is a `focus.contrast` problem, whose fix depends on what the ring sits on ([When an import stops](messages.md#problems-from-measuring)). Here the Hero's three links each pass their five checks, and their three rings can be seen.

The `range` line is the check between the design widths. Figma only shows each version at one width, so Verify also renders the component at the ends of each version's range. Here those are 360, 1023, 1024 and 1920 px, and 767 and 768 px as well for a component with a Tablet. At those widths it fails a page that scrolls sideways, an element that leaves its parent, elements that run into each other, and an element Figma sets to fill its column that no longer fills it.

For each version it also saves a picture in the working folder, `verify/diff-<breakpoint>.png`, where each Figma box is outlined in blue, each rendered box in orange, and the pixels that differ are shown in red. When an element is off, start there. The `verify/fidelity.json` file holds every number, and the `figma/check` command turns what's off into problems on the review board.

Most problems Verify finds are fixed in Figma, such as a fixed width left in a version, a padding that reserves space, or a scaled text without its frame. Read the message, fix the design, and import again.

A few options change how it measures:

- **`--brand=<Brand file>`** measures an import of a design system whose Brand isn't the active one, so it renders with its own colours and type.
- **`--engine=firefox`** or **`--engine=webkit`** measures in another browser. Boxes are held to the same 4 px there, and the pixels are only reported, because every browser renders text its own way.

Verify loads the Brand's Google fonts over the network. When a font doesn't load, it measures nothing, because its text would draw in a fallback font and look like a layout problem. It names the font and its URL, and exits with code 69. It stops the same way when the render's page doesn't load within 30 seconds, since the page waits for its fonts and stylesheets and a request that stalls on the network holds it. The last measurement stays as it was. Check your connection, then run it again.

## Install it

So far the import has only written files into your project. Installing it runs the migration it wrote, which adds the component to Craft, with its entry type, its fields, its presets and its sample images. Run the steps the import printed:

```bash
php craft db/backup
php craft up
php craft project-config/diff
php craft fields-library/css/export
npm run build
php craft fields-library/css/verify
```

The `craft up` command applies the import's migration and says what it added:

```text
*** applying m261116_092716_fl_import_home_hero
    > saved the field fl_home_hero_dropdown
    > saved the entry type fl_home_hero_module
    > added fl_home_hero_module to fl_modules_engine, in the group «Home»
    > saved the sample image home-hero-productDemo.png
    > presets: {"add":1}
*** applied m261116_092716_fl_import_home_hero (time: 0.426s)
```

That's the component's **Preset** field, its entry type, added to the page's modules under the group **Home** that its name's prefix gave it, its sample image, and its one preset. Its other fields aren't listed because they're the plugin's own fields, reused under new names.

Then check the rest:

- The `project-config/diff` command must report `No pending project config YAML changes`.
- The `css/export` command and the build put the component's classes into your site's CSS, and the `css/verify` command must find nothing missing.

If you want `figma/import` to run the first four of these steps for you, add its `--install` option. When the build added or changed a preset, it also runs `presets/install` after `up`. You still run the build and `css/verify` yourself.

Finally, commit the component's folder, the migration and `config/project/`, and deploy them as usual, as [Deploying](../getting-started/deploying.md) describes. Other environments install the import when they run `craft up`, so you never import from Figma on production.

## Use it on a page

- **Fields Library › Imports** lists the import under its Figma file. Its name and thumbnail open its default preset in the editor, and its number of presets leads to all of them. **Fields Library › Presets** lists it too, under **Imported**, after the library's components and your own.
- On a page, add it to a section's modules. It's in its design system's menu, such as **Home**, or in **Imports** when its name has no prefix.
- A header or footer imports as a global set, listed in **Globals** after the library's under its design system's name. That's the import's name, such as `Home · Nav`, or `Figma · Header` when its name has no prefix. A note at its top says it was imported. Fill it in under **Globals**, and make it your site's header or footer in **Fields Library › Settings**, which [Configuration](../reference/configuration.md) describes. A page template can still show it on one page only. Its migration creates the global's fields but not its content, so it shows nothing until someone fills it in.
- Every new import starts on the review board at **To check**, waiting for a person, and [Review an import](reviewing.md) explains the review.

[Changing an import later](updating.md) covers a design that changes, and how to correct or remove an import.

## Review from the console

Every review action has a command too:

```bash
php craft fields-library/figma/status [<fileKey>]                     # the board, by station
php craft fields-library/figma/sync [<fileKey>]                       # Check Figma
php craft fields-library/figma/check <handle>                         # the automatic problems, after figma-verify
php craft fields-library/figma/review <handle>                        # the item: station, verdict, problems, history
php craft fields-library/figma/review <handle> --problem="…" --target=figma [--node=<element>]
php craft fields-library/figma/review <handle> --resolve=<id>         # also --dismiss=<id>, --move=<id> --target=preset
php craft fields-library/figma/review <handle> --ok                   # or --changes --note="…"
php craft fields-library/figma/review <handle> --send=figma           # add --resend to post the sent ones again
php craft fields-library/figma/review <handle> --report               # the report, as Markdown
```

The `figma/check` command does from the console what **Check automatically** does in the Control Panel, from the plan and the report `figma-verify` wrote. The home page's Hero plans with no warning and measures within its design, so it printed:

```text
home-hero: 0 problem(s) to fix; this check added 0, found 0 again, reopened 0 and resolved 0.
  station: To check
  verify report: read.
  next: php craft fields-library/figma/review home-hero --report, the problems for Claude Code; a person then gives the verdict (--ok, --changes).
```

A reviewer who wants more room above the Hero's buttons on phones adds a problem by hand, to be fixed in the preset editor, on the element `links`:

```bash
php craft fields-library/figma/review home-hero --problem="Give the buttons more room above them on phones." --target=preset --node=links
```

It prints:

```text
home-hero: problem #1 added, target preset.
  station: To check
```

The `figma/review home-hero` command then shows the item, with the problem and the history:

```text
home-hero (“Hero”): Figma <fileKey>/92:30, imported
  station: To check
  verdict: none
  problems: 1 open, 0 sent, 0 resolved, 0 dismissed
    #1 open → preset  manual [links]: Give the buttons more room above them on phones.
  history:
    2026-11-16T17:30:38+00:00 checked {"kept":0,"added":0,"sources":["contract","interpret","translate","model","fidelity","range"],"reopened":0,"resolved":0,"importHash":"192bb33d:0062b7069ad45a5db29b5221e06d3ff01079ac5f"}
    2026-11-16T17:30:59+00:00 problem {"action":"added","target":"preset","problem":1}
  act: --ok | --changes [--note=…] | --problem="…" --target=figma|preset|importer [--node=…] | --resolve=<id> | --dismiss=<id> | --move=<id> --target=… | --report | --send=figma [--resend]
```

The `figma/status` command shows the board:

```text
Fields Library — Editor style guide (<fileKey>)
  In design 0 · Ready to import 0 · To check 1 · Review 0 · Ok 0
  To check:
    home-hero  “Hero”, node 92:30, 1 problem(s) to fix
```

## One step at a time

The `figma/import` command runs these commands for you. If you want to stop and read each result, run them one at a time:

| Command | What it does |
|---|---|
| `figma/pull "<url>" --handle=<handle>` | Reads the component set from Figma into its working folder, with a picture of each version. |
| `figma/plan <handle>` | Interprets, translates and models it, and prints the element tree, the fields and every message. |
| `figma/explain <handle> <element>` | Follows one element through every step. |
| `figma/prepare <handle>` | Writes `prepare.md`, the checklist of what the design still lacks. |
| `figma/build <handle> --dry-run` | Lists what a build would write. Without `--dry-run`, writes it. |
