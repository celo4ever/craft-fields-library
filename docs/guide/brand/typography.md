# Typography and fonts

The Brand holds your site's fonts and the sizes of its text, from the largest heading down to captions. Presets don't pick a font or a size of their own. Instead, they pick a text style from the Brand, such as **Heading 2** or **Body**, so changing the type scale changes every block at once.

## Fonts

In the Brand's **Typography** tab, **Principal font** is the font of your site. **Use secondary font** adds a second one, such as a serif for headings.

When your Brand was loaded from a Figma file whose text styles use other families, **Other fonts** lists them under their own names, each with its own **Load from**. The text styles and marks that name one of them are rendered with it.

For each font, **Load from** says where it comes from:

| Load from | What you give |
|---|---|
| **Google Fonts** | a **Family**: Inter, Geist, DM Sans, Playfair Display, Cal Sans, Source Serif 4, or **Custom…** for any other Google font |
| **Custom link** | the **Font family name** and the **Stylesheet URL** of a font service |
| **Upload file** | the **Font family name** and the **Font file** |

The site loads a Google font in the weights 400 to 700, and in any other weight a text style or a text mark uses, such as a light 200 for a large heading.

<img src="../images/brand-typography.png" width="662" alt="The Typography tab, with the principal font from Google Fonts, the type scale with Heading 2 open, and the Text marks card">

## No jump when the font loads

While a web font loads, the browser shows a system font in its place. Usually that makes the text reflow when the real font arrives, and the page jumps. Fields Library avoids it by sizing the system font to your font's measurements, so the text keeps its place and nothing on the page moves. It needs no setting, because a Google font's measurements are already known, and a linked or uploaded font is measured when you save.

## The type scale

**Type scale** sets each text style the presets use. Every Brand has the library's eight, and a Brand loaded from a Figma file has the file's text styles too, under their Figma names:

| Style | Used for |
|---|---|
| **Display** | the largest titles, such as a Hero's |
| **Heading 1**, **Heading 2**, **Heading 3** | headings |
| **Body large**, **Body**, **Body small** | running text, large to small |
| **Caption** | small notes and labels |

Each style is a row that shows its name in its own type, with its size, line height and letter spacing. Click a row to open its fields:

- **Font** (one of the Brand's fonts), **Weight**, **Case** and **Italic**;
- **Size (px)**, **Line height** and **Letter spacing** (in em, such as `-0.02`, which tightens it).

Rows open independently. When a save is refused because of a style's value, that style's row opens by itself. **Apply to all styles**, under the list, sets one letter spacing on every style at once. Its field shows the spacing the styles share, or **Mixed** when they differ, as the default Brand's do.

**Editing at**, above the list, chooses the screen width whose size, line height and letter spacing the rows show and you edit. The widths are **Base**, **SM**, **MD**, **LG** and **XL**. If you leave a value empty above **Base**, it's inherited from the next smaller width. The field shows the inherited value in grey, with a note such as **Inherits 32 from Base**. A style loaded from Figma keeps the file's line height unit, which its fields explain under the line height.

In a preset, a text that uses a style gets every value of it. For example, a title set to **Heading 2** is rendered with Heading 2's size, weight, line height, font and letter spacing. In the preset editor, each style under **Text style** shows the weight and line height it brings. **Text size**, **Line height** and **Letter spacing** set an exception, which is either a style's value at one breakpoint or an exact value.

A preset can still set a weight, a line height or a letter spacing of its own on a text. That value wins over the style's, so that text keeps it when the type scale changes. The presets the plugin ships set their own only where their design differs from the style, such as the lighter titles of the Hero presets.

**Typography audit**, at the end of the tab, points out anything worth a second look, such as running text smaller than 16 px.

To see the change on the site, save, then build the site's CSS with `npm run build`, or reload the page while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs.

## Text marks

A text mark gives a few words of a title a look of their own, such as one word in your accent colour. **Text marks**, below the type scale, lists them. To create one, click **+ Add mark**, give it a **Name**, then choose what it changes:

| Setting | What it does |
|---|---|
| **Colour** | a shade of one of your colours, or **Brand gradient** while the gradient is on |
| **Weight** | how bold the words are, such as 600 |
| **Font** | one of the Brand's fonts |
| **Italic**, **Decoration**, **Case** | italic words, an underline or a line-through, uppercase and the like |

Anything you leave as **The text's** keeps the title's own look. The sample beside the name, "Some marked words in a title", shows how the mark looks, and the line under the name shows its class.

Editors use marks in a heading's title and subtitle and in rich text. They select the words, open **Styles** in the toolbar and pick the mark. The words keep the mark's class, such as `fl-mark-highlight`, and the class stays when you rename the mark.

> [!WARNING]
> If you remove a mark that content still uses, the words marked with it lose its look until someone changes them. They keep the class, and the Brand is still saved, with a warning.

The **Styles** menu is CKEditor's. On a site without [CKEditor for Craft](https://plugins.craftcms.com/ckeditor), titles and rich texts are plain text, and the **Text marks** card says so. Once you install it, the `php craft fields-library/install/ckeditor` command gives those fields CKEditor and the menu.

When the Brand was loaded from a Figma file, **From Figma** lists that file's marks too, from its styles named `Marks/…`. You edit them here like your own, and the next load of the file asks whether to keep your change. They can't be removed here, because the file owns them. A mark's **Colour** can also be one of your named colours, white or black.

To see a new mark on the site, save, then build the site's CSS with `npm run build`, or reload the page while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs.
