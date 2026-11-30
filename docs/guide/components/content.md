# Content

A text with a title and buttons beside an image or video.

It's a module, so editors add it inside a section, in the section's **Modules**. The library ships it with 4 presets.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### Image Left

Image Left is the default preset. A new Content block uses it until an editor picks another, and its **Preset** field reads **Default · Image Left**.

<!-- fl:preview content/image-left -->

### Image Right

<!-- fl:preview content/image-right -->

### Stacked

<!-- fl:preview content/stacked -->

### Card

<!-- fl:preview content/card -->

## Fields

| Field | Tab | What it holds |
| --- | --- | --- |
| Preset | Content | One of the presets above. |
| Chip › Text | Content | A plain text. |
| Chip › Icon | Content | An image. An SVG icon takes the chip's text colour. |
| Title | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Subtitle | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Description | Content | A formatted text. |
| Buttons | Content | A list of Link items, each with Link (a link). |
| Title tag | Content | One of From the preset, H1, H2, H3, H4, H5 or H6. The title's level in the page outline: one H1 per page, H2 for sections, H3 inside them. It does not change the look. |
| Image or video | Media | An image or video. Shown beside the text in presets with an image. |
| Animation | Media | HTML and CSS. An animated scene pasted from Claude Design or another tool, shown instead of the image in the presets that show one. |
| Background | Media | An image or video. Fills the whole block behind its content. Leave it empty to use the preset's background. |

## Use it on a page

1. Open the page in **Entries** and, under **Sections**, add a section or open one.
2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **Content**.
3. Fill in its fields, and choose its look in **Preset**.

## Change how it looks

To change a look, open **Fields Library › Presets › Content** and edit one of its presets, or duplicate one to make a look of your own. Every block that uses a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.
