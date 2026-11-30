# Pricing

Plans with their prices and features, as cards or as a comparison table, one of them featured; a monthly and yearly switch if the preset shows it.

It's a module, so editors add it inside a section, in the section's **Modules**. The library ships it with 4 presets.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### Featured

Featured is the default preset. A new Pricing block uses it until an editor picks another, and its **Preset** field reads **Default · Featured**.

<!-- fl:preview pricing/featured -->

### Detailed

<!-- fl:preview pricing/detailed -->

### Monthly and yearly

<!-- fl:preview pricing/monthly-yearly -->

### Comparison

<!-- fl:preview pricing/comparison -->

## Fields

| Field | Tab | What it holds |
| --- | --- | --- |
| Preset | Content | One of the presets above. |
| Chip › Text | Content | A plain text. |
| Chip › Icon | Content | An image. An SVG icon takes the chip's text colour. |
| Title | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Subtitle | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Description | Content | A formatted text. |
| Plans | Content | A list of Plan items, each with Name (a plain text, required), Badge (a plain text), Featured (a switch, on or off), Description (a plain text), Price (a plain text), Period (a plain text), Yearly price (a plain text), Yearly period (a plain text), Features (a list of Feature items, each with Feature (a plain text, required), Value (a plain text), Not included (a switch, on or off), Group (a plain text)), Button (a link). One entry per plan, in the order they show. |
| Title tag | Content | One of From the preset, H1, H2, H3, H4, H5 or H6. The title's level in the page outline: one H1 per page, H2 for sections, H3 inside them. It does not change the look. |
| Monthly label | Switch | A plain text. Shown where the preset shows the monthly and yearly switch. Leave it empty for Monthly. |
| Yearly label | Switch | A plain text. Leave it empty for Yearly. |
| Yearly note | Switch | A plain text. A short note beside the switch, such as Two months free. |

## Use it on a page

1. Open the page in **Entries** and, under **Sections**, add a section or open one.
2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **Pricing**.
3. Fill in its fields, and choose its look in **Preset**.

## Change how it looks

To change a look, open **Fields Library › Presets › Pricing** and edit one of its presets, or duplicate one to make a look of your own. Every block that uses a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.
