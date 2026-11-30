# Timeline

Events along a line, each with when it happened, a title, a text, an image and a button; on one side, alternating or compact.

It's a module, so editors add it inside a section, in the section's **Modules**. The library ships it with 3 presets.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### One side

One side is the default preset. A new Timeline block uses it until an editor picks another, and its **Preset** field reads **Default · One side**.

<!-- fl:preview timeline/one-side -->

### Alternating

<!-- fl:preview timeline/alternating -->

### Compact

<!-- fl:preview timeline/compact -->

## Fields

| Field | Tab | What it holds |
| --- | --- | --- |
| Preset | Content | One of the presets above. |
| Chip › Text | Content | A plain text. |
| Chip › Icon | Content | An image. An SVG icon takes the chip's text colour. |
| Title | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Subtitle | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Description | Content | A formatted text. |
| Events | Content | A list of Event items, each with When (a plain text, required), Title (a plain text), Text (a formatted text), Image (an image or video), Animation (HTML and CSS), Button (a link). One entry per event, in the order they show. |
| Title tag | Content | One of From the preset, H1, H2, H3, H4, H5 or H6. The title's level in the page outline: one H1 per page, H2 for sections, H3 inside them. It does not change the look. |

## Use it on a page

1. Open the page in **Entries** and, under **Sections**, add a section or open one.
2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **Timeline**.
3. Fill in its fields, and choose its look in **Preset**.

## Change how it looks

To change a look, open **Fields Library › Presets › Timeline** and edit one of its presets, or duplicate one to make a look of your own. Every block that uses a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.
