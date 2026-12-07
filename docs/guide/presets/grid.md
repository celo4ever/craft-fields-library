# The presets grid

Each component's presets live in a grid of thumbnails, and that's where you manage them. It's also where you choose a component's default, the preset a block uses when nobody picks one, so a new block always looks finished.

## Find a component's presets

Go to **Fields Library › Presets**. The sidebar lists every component in blocks, each with its icon:

- the library's own, under **Modules**, **Sections**, **Globals** and **Styles**;
- **Custom**: the components your site made itself, in code or in the editor's Structure mode;
- **Imported**: the components imported from Figma, ordered by Figma file and then by name. One you detached from its import is marked **Detached**.

To fold a block away, click the arrow beside its heading. The sidebar remembers which blocks you folded, and the component you're on stays in view.

**Popup** has an entry of its own under **Sections**, right after **Section**. A popup is a Section drawn over the page, so its presets are the Section's, but you look for them apart: the Popup grid lists only them, and **New preset** there makes a popup.

For an admin in development, **New component…** at the top of the index starts a component of your own in Structure mode, as [Build a component in the editor](../extending/structure-mode.md) shows.

**All components** shows the same blocks as cards, the imported components in a block per Figma file, **Imported · <file name>**, each card with a sketch of what the block looks like. Popup has a card of its own too. Your own components and the imported ones show a miniature of their default preset instead. Type in **Search components** to find one by name, and click a card to open its presets. An imported component opens in **Imports**, under its Figma file.

Open a component to see its presets as a grid of thumbnails:

![The Hero's presets, each with a thumbnail, and the actions menu of Centered open](../images/presets-grid.png)

- **Search presets** finds a preset by its name or handle.
- The filter next to it shows **All presets**, **Open reviews**, **Resolved reviews** or **Never reviewed**.
- Badges mark the **Default** preset, any preset you've changed since it was installed (**Modified**), and any preset marked for review.
- A badge also says where each preset is used: the pages and global sets that show it, by name when there are one or two, such as **Home**, or how many, such as **4 places**. Hover it to read them all. A preset that only other presets use, such as a button or link style, names those presets the same way, such as **Split** or **6 presets**. A preset with no such badge is used nowhere, so you can change it, or delete it, without touching a page.

Style components, such as Button style, Link style and Testimonials card, are listed in rows rather than thumbnails. The buttons and links an import brought from a Figma file come after the library's, under **Imported · <file name>**.

Section presets are in two groups. **Default** holds the Sections on the page's own background: **None**, **Space above**, **Space above wide** and **Sticky bar**. **Band** holds the Sections with a background of their own, a Background tone or a colour, such as **Wave band** and **Slant band**, which end in a shape at their bottom edge. A Section preset you make lands in the group its background says.

## Create a preset

1. Click **New preset**.
2. Under **Start from**, choose **Empty settings of a variant**, or **A copy of an existing preset** to start from a look you already have.
3. Pick the **Variant**, the structure the preset lays out, such as the Footer's **Without form** and **With form**. You can't change it later, because the variant decides which elements the preset has.
4. Give it a **Name**. The **Handle** follows it, and can contain lower-case letters, digits and hyphens.
5. Click **Create and edit**. The editor opens on the new preset.

![The New Hero preset dialog: Start from, Variant, Name and Handle](../images/presets-new.png)

## A card's actions

Each card's **…** menu has these actions:

| Action | What it does |
|---|---|
| **Edit** | Opens the preset in the editor. |
| **Rename…** | Changes its name, handle and sort order. |
| **Duplicate…** | Makes a copy with a new name and handle. |
| **New preset from this…** | Opens **New preset** with this one as the copy to start from. |
| **Make default** | Makes it the component's default (see below). On the default preset it reads **Remove as default**, and a popup's presets don't have it, because a popup is never a default. |
| **Mark for review…** | Leaves a note that the preset needs a look. |
| **Export** | Downloads it, with the presets it uses, as a file another site imports. |
| **Delete…** | Deletes it, if nothing uses it. |

## The default preset

Every component has one default preset. A block whose **Preset** is left empty uses it, and the field says so, reading **Default · <name>**. So a new block always looks finished, even before an editor picks a look.

To change it, choose **Make default** on another preset, and the blocks that used the old default follow the new one. You can't take the default away while blocks rely on it, because they'd lose the look they show. Make another preset the default instead.

## Reviews

A review is a note on a preset that says it needs another look, for you or for a colleague. **Mark for review…** opens the note. Write what needs a look and click **Mark for review**. The preset then shows a **Review** badge, and both the filter and the editor's **Review** button find it. When it's fixed, open the note again and click **Resolve**.

Reviews are stored in the database, not in Project Config, so they also work in production, where presets are read-only.

## Delete a preset

A preset that's still in use can't be deleted, because whatever uses it would lose its look. **Delete…** lists what uses it:

- blocks that chose it;
- blocks whose **Preset** reads **Default · …**, when it is the default;
- other presets, such as a Hero whose button points to this button style.

Change those to another preset first, and then delete it.

A preset of a component imported from Figma is deleted from its import too, so importing the design again doesn't bring it back. See [Delete a preset of an import](../figma/updating.md#delete-a-preset-of-an-import).

> [!WARNING]
> A deleted preset is removed from every environment the next time Project Config is applied there, and it can't be undone.

## Export presets

To take presets to another site, export them to a file and import that file there. **Export**, above the grid, downloads every preset of the component, and **Export** in a card's **…** menu downloads that one preset. Both work in production too, because an export writes nothing.

The file also holds every preset they use, such as the button styles a Hero points to, so the presets arrive whole. It records the plugin version that made it, so another site brings an older file up to date as it imports it.

Importing the file never changes which preset is a component's default on the other site. A preset the other site doesn't have arrives as an ordinary one, and you make it the default there with **Make default**. A button with no style of its own takes the other site's default button style, as every such button there does.

> [!NOTE]
> Presets name your Brand's colours, text styles and spacing. If the other site's Brand lacks one of them, the import refuses the file and names the value, so load your Brand file there first, as [Brand files](../brand/files.md) describes. A background image or a preview sample is an asset of this site, which the other site doesn't have, so the export names each preset that uses one.

## Import presets

**Import…** takes presets as JSON, which you paste or load from a file. Click **Check** to see what the import would do, then **Import**. A preset in the file with the same uid as one you already have, or the same component and handle, updates it instead of adding a new one.

From the console, the `presets/validate` command checks a file, and the `presets/import` command imports it:

```bash
php craft fields-library/presets/validate presets.json
php craft fields-library/presets/import presets.json
```

> [!NOTE]
> Where the `allowAdminChanges` setting is off, as in production, the grid is read-only. You can open presets to look at them, mark them for review and export them, but not change them.
