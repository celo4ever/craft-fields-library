# Entries

The latest entries of a section, such as blog posts, each with its image, date and title.

It's a module, so editors add it inside a section, in the section's **Modules**. The library ships it with 3 presets.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### Blog Cards

Blog Cards is the default preset. A new Entries block uses it until an editor picks another, and its **Preset** field reads **Default · Blog Cards**.

<!-- fl:preview entries/blog-cards -->

### Portfolio Grid

<!-- fl:preview entries/portfolio-grid -->

### Featured + Grid

<!-- fl:preview entries/featured-grid -->

## Fields

| Field | Tab | What it holds |
| --- | --- | --- |
| Preset | Content | One of the presets above. |
| Chip › Text | Content | A plain text. |
| Chip › Icon | Content | An image. An SVG icon takes the chip's text colour. |
| Title | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Subtitle | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Description | Content | A formatted text. |
| Manual selection | Content | A switch, on or off. Off: the latest entries from the source section, up to the limit. On: only the entries you pick below. |
| Source section | Content | The section whose entries it lists. The section the latest entries come from. |
| Limit | Content | One of 3, 6, 9 or 12. How many of the latest entries to show. |
| Entries | Content | Entries you choose. With Manual selection on: the entries to show, in this order. |
| Link under the list | Content | A link. For example, **All posts**. The preset shows it as a link or a button. |
| Title tag | Content | One of From the preset, H1, H2, H3, H4, H5 or H6. The title's level in the page outline: one H1 per page, H2 for sections, H3 inside them. It does not change the look. |

## Use it on a page

1. Open the page in **Entries** and, under **Sections**, add a section or open one.
2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **Entries**.
3. Fill in its fields, and choose its look in **Preset**.

## Change how it looks

To change a look, open **Fields Library › Presets › Entries** and edit one of its presets, or duplicate one to make a look of your own. Every block that uses a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.
