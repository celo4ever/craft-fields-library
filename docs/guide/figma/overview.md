# How importing works

Fields Library turns a component you design in Figma into a block of your Craft site, with its own fields, template and presets. Claude Code does the work. It prepares the Figma file, runs the importer, measures the result against the design and installs it. You give it the design, decide what the design doesn't say, and approve the result. It helps to know how the three parts fit together, because an import stops and waits for you whenever the design leaves something unsaid.

## You, Claude Code and the plugin

| Who | What they do |
|---|---|
| **You** | Set the project up once. Give Claude Code a component's Figma link. Answer its questions about a design fix or a choice, and the permission prompts your settings call for. Review the import and give it the **Ok**. Write the real content. |
| **Claude Code** | Follows the plugin's skills. The `figma-prepare` skill makes a Figma file follow the importer's rules and exports its foundations. The `figma-import` skill checks the project, imports, measures, installs and puts the import on the review line. With the CMS connector, Claude Code fixes what a review finds. |
| **The plugin** | Provides the importer, which reads Figma and builds the component, and the review line, which tracks every import until a person approves it. It also provides the editor and the Control Panel pages where you look at the import. |

The diagram follows one import from the request to the page:

```text
You                     Claude Code                          The plugin
───                     ───────────                          ──────────
the component's link ─▶ checks the project
                        imports the component ─────────────▶ reads Figma, checks the rules, builds it
a design fix, a choice ◀ stops when the design doesn't say
                        measures it against Figma ─────────▶ renders it in a browser
a permission prompt    ◀ installs it ───────────────────────▶ adds the entry type, its fields and presets
                        reports what it did                  the import waits at To check
the review and the Ok ─────────────────────────────────────▶ the import is Ok
the page's content ────────────────────────────────────────▶ a block on a page
```

[Set up once](setup.md) prepares the project and connects a Figma file. [Import a component](importing.md) is the request itself, step by step. [Review an import](reviewing.md) is your part at the end.

## Declarations, not guesses

Most design-to-code tools try to work out what a design means. They see a large bold text and decide it's a heading, or a row of similar boxes and decide it's a list. That works while a design looks like what the tool expects. When it doesn't, you end up hunting down and fixing its guesses.

The importer works the other way round. The designer declares what each part of the design is, using features Figma already has, and the importer translates each declaration as it is:

| What the site needs | What the designer uses in Figma |
|---|---|
| A field an editor fills in | A component property connected to a layer |
| A different layout on phones | One variant per version, such as Mobile, Desktop and, if needed, Tablet |
| The Brand's colours, spacing and type | Variables and text styles |
| A list of items, like cards | Several instances of one component |
| A button or a link | An instance of the file's Button or Text link set |
| A layout that adapts | Auto layout |

When something isn't declared, the importer doesn't fill the gap. For example, a colour typed in by hand, instead of bound to a colour variable, isn't rounded to the nearest Brand colour. The importer stops, names the layer, and tells you how to fix it. That's stricter than a tool that guesses, but it pays off twice. The same design always imports the same way, and nothing on your site rests on a guess you'd have to discover later.

The importer never fixes a design either. If a look isn't in the design, such as a button that disappears on a dark background on hover, the importer doesn't invent one. That look is fixed in Figma, or by hand in the preset editor. The importer never changes your Figma file. Preparing a design is the designer's work, or Claude Code's with the `figma-prepare` skill in a file you've allowed.

[What a design becomes](translation.md) goes through each of these translations in detail, with a real import as the example.

## What you get

An import is a component of your site in its own right. It isn't squeezed into the closest library component. It has its own elements, its own fields and its own presets, all taken from the design. Once it's installed, it works like any component of the library:

- editors add it to a page as a block and fill in its fields;
- you style its presets in the preset editor, if you want to change anything;
- it's listed in **Fields Library › Imports**, under the Figma file it came from, and in **Fields Library › Presets**, under **Imported**.

A header or a footer can import too. Its designer marks it as a global in Figma, and it becomes a global set instead of a block, which every page shows once you choose it in **Fields Library › Settings**.

## The importer's six steps

The importer is a chain of six small steps. Each one reads the file the step before it wrote, and writes its own into the import's working folder, `storage/fields-library/figma/<handle>/`. That's what makes an import easy to inspect. When an element comes out wrong, you can open each step's file and see where it went wrong, and the `figma/explain` command follows one element through all of them for you.

| Step | What it does | What it writes |
|---|---|---|
| **Extract** | Reads the component set from Figma, with its layers and properties, the variables they're bound to, a picture of each version, its image fills and its icons. | `snapshot.json`, `images/`, `fills/`, `icons/` |
| **Interpret** | Checks the design against the rules, lines its versions up into one tree of elements, and gives each element a role, such as container, text, image, button or icon, and finds its lists. | `structure.json` |
| **Translate** | Turns each element's look, in every version and state, into preset values. | `styles.json` |
| **Model** | Decides the fields, one for each text property, image, switch and list. | `content.json` |
| **Build** | Writes the component into your project, with the migration that installs it. | `fields-library/components/<handle>/`, a migration in `migrations/` |
| **Verify** | Renders the component in a browser and measures it against the Figma pictures. | `verify/` |

Claude Code runs Extract through Build in one command, then Verify on its own, from your machine, since it needs a browser. [Importing by hand](by-hand.md) shows each step's command.

The working folder is rebuilt on every run and never committed. What you commit is the component and its migration.

## What an import is made of

Build writes the component into `fields-library/components/<handle>/`, where `<handle>` is the name you give the import. It's an ordinary component package, the same kind of folder as a component you'd write yourself:

| File | What it holds |
|---|---|
| `component.php` | The manifest, which lists the component's elements, its fields, and the entry type it uses in Craft |
| `templates/<variant>.twig` | The component's HTML. One template serves every screen size. |
| `presets/*.json` | Its presets, which hold the look of each element at each breakpoint |
| `content-model.json` | The fields and the entry type its migration creates |
| `samples/` | The design's images, used as sample content in the editor's preview |
| `figma.lock.json` | Where it came from: the Figma file and version, the Figma layer behind each element, and the parts the importer adds under them |

> [!WARNING]
> The importer rewrites all of these files each time you import the component again, so an edit you make to them by hand is lost.

To correct one import, add an `overrides.json` file to the folder. To take a component over and edit it yourself, detach it from the importer. [Changing an import later](updating.md) explains both.

The lock also keeps a fingerprint of the component set as it was imported. When the designer changes the set in Figma, its fingerprint changes too, and the review board shows that the import no longer matches its design.

## One design system at a time

Your site has one Brand, and the importer reads one Figma file's foundations at a time. If you import from a second design system, its components need their own Brand. Save the current Brand to a file, build the new file's Brand, and load whichever one you're working on. While one Brand is active, the imports of the other system show **Brand not active**. They render with the active Brand's values for the names they use, and lose the colours, text styles, spacing and corner radii it doesn't have. [Changing an import later](updating.md#work-with-a-second-design-system) has the steps.

## Limits

Some things a designer can draw in Figma have no equivalent the site can render, so it's worth knowing them before you design:

- **A Mobile version is required.** A component with only a desktop version isn't built, because the site needs to know what phones get.
- **Masks aren't rendered.** Crop with a frame that clips its content instead, or bake the result into an image.
- **A few effects are rendered plainly**, with a warning. They're blend modes, wrapped lines spread across a frame's height, and a grid child aligned to the end of its cell.
- **Diamond gradients, and radial gradients turned inside their layer, are left out**, with a warning, because CSS can't render them.
- **A switch shows or hides its element at every screen size.** To hide an element on one screen size only, hide a frame around it in that version.

[When an import stops](messages.md) lists every message the importer gives, with what it means and where it's fixed.
