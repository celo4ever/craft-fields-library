# Build a component in the editor

In Structure mode you build a component of your own in the preset editor, element by element, without writing its files. You add titles, texts, images, buttons and lists from a palette and watch them in the preview. When you apply the changes, the plugin writes the component's package and the migration that installs it, and you style it in Look mode like any other component.

Structure mode suits a block made of content, such as a row of news cards or a team list. A block that needs logic of its own, such as a price calculator or an embed, is written in code instead, as [A component of your own](own-component.md) shows.

> [!NOTE]
> Structure mode is a development tool. It shows only to an admin, while Craft's devMode is on and the `allowAdminChanges` setting allows changes, so a production site never offers it. The commands below are written for `php craft`. In a DDEV project, run them as `ddev craft`.

This page builds a news block, News cards. It has a title, a text, an image, a button, and a list of articles, each with a title and a summary.

## 1. Create the component

1. In **Fields Library › Presets**, choose **New component…**.
2. Type the name, News cards. The handle follows it (`news-cards`). The handle names the component's folder and its entry type, so it can't change later.
3. Choose **A module, placed inside a page's Sections**, or **A section, placed straight on a page**.
4. Choose **Create and edit**. Craft asks for your password if you haven't entered it lately, because the plugin is about to write files into your site.

The editor opens on the new component's default preset, which holds one empty box.

## 2. Add its elements

Choose **Structure** in the editor's header. The tree on the left lists the component's elements, and the panel on the right holds the palette. Each button under **Add an element** adds an element inside the selected box, or right after the selected element when it's no box.

Each kind of element gives editors one field to fill in, and an image or video gives two, the asset and its animation:

| Element | What editors fill in |
|---|---|
| Box | Nothing. A box groups other elements, and its look is the preset's. |
| Title | A heading, whose words can take the Brand's text marks. |
| Text | One line of plain text. |
| Long text | A paragraph of plain text. |
| Rich text | Formatted text, with headings, lists and links. |
| Inline text | A line with bold, italic, links and text marks. |
| Image or video | An asset, or, in its second field, an animation pasted from a design tool. |
| Link or button | A link, which the preset shows as a link or a button. |
| List | Items, each holding the elements you put in the list's item. |

For News cards, select the Section box and add a Title, a Text, an Image or video, a Link or button and a List. Then select the list's Item and add a Title and a Text inside it. A list's item can't hold another list.

![The editor in Structure mode, with the news block's elements in the tree, the palette and the selected list's name in the panel, and the draft in the preview](../images/structure-mode-editor.png)

Select an element to change it in the panel:

- **Name** is its field's name in the entry editor. An element you added since the last Apply takes its id from its name, so naming the list's text "Summary" makes its id `summary`, shown next to its kind. That id becomes the field's handle. An element that is already applied keeps its id when you rename it, so the content it holds stays.
- **HTML tag** sets the tag a box, a title, a text or an inline text renders with, such as `section` for a box or `h3` for a title, for search engines and screen readers.
- **Items in the preview** sets how many items a list repeats in the preview.

The buttons above the tree move, duplicate and remove the selected element, and each has a key:

| Action | Key |
|---|---|
| Move up or down | Alt and the up or down arrow (⌥ on a Mac) |
| Move into the box above | Alt and the right arrow |
| Move out of its box | Alt and the left arrow |
| Duplicate | Ctrl+D (⌘D on a Mac) |
| Remove | Delete |

The arrows alone move between rows, and these keys act on the row that has focus. Undo and redo work as they do in Look mode.

The preview shows the draft as you change it, with each new element on its starting look. While you have changes to apply, Look mode waits, because a preset is styled on the applied structure. Choosing **Look** then asks you to apply or discard them first.

## 3. Apply the changes

**Apply** writes the component's files and, when its content model changed, the migration that installs it. If you changed the preset's look too, save it first, because Apply waits for a saved preset.

![The Structure applied dialog, with the files written, the migration, and the steps that follow](../images/structure-mode-applied.png)

The dialog lists the files it wrote and the migration. To install the migration:

1. Back up the database with `php craft db/backup`. In DDEV, `ddev snapshot` also works.
2. Apply the migration in **Utilities › Migrations**, or run it from the terminal:

   ```bash
   php craft up
   ```

3. Choose **Reload the editor**, so it reads the new structure.

A change to a tag or a box writes no migration, because the fields stay the same, so reloading the editor is enough. Adding, renaming, moving or removing an element that has a field writes one.

The component lives in `fields-library/components/news-cards/`, and its migration in `migrations/`. Commit both, and run `php craft up` on every environment, as you do for any component of your own.

> [!WARNING]
> Changes you make to a structure component's files by hand are lost on its next Apply, because the plugin writes its `component.php`, template and content model from its `structure.json`. The `components/validate` command reports a file that no longer matches.

## 4. Fill it and style it

Once the migration has run, editors find News cards in a page's Sections, in the **New** menu under **Custom**, and fill it in as any other block. You give it its look in Look mode, as [The editor](../presets/editor.md) explains, and you can add more presets in its grid.

## Change it later

You change a structure component the same way: choose **Structure**, make the change, apply it and run the migration. What you can't do is lose content by accident.

- Removing an element whose field holds content is refused, and so is moving it into or out of a list or changing its kind. The dialog names each page that holds the content. To keep it, hide the element in a preset instead. Select it in Look mode and turn off every screen size in **Visible on**.
- A list you remove is deleted on each environment only while no entry holds content in it.
- The migration checks each environment again before it changes anything. Content that exists only on production stops it there, with the pages named in its output.

**Discard** brings back the structure as it was last applied.

## Structure mode or code

Structure mode builds blocks of content elements. It doesn't add logic, other kinds of field, a list inside a list, forms, carousels or tabs, which the library's own components cover.

It also changes only the components it made. A library component, an import and a component written by hand are styled in Look mode and changed in code, as [Customising a component in code](customising.md) explains.
