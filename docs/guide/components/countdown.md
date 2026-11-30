# Countdown

The days, hours, minutes and seconds left until a moment, with a pause control, and a message once it has ended.

It's a module, so editors add it inside a section, in the section's **Modules**. The library ships it with 3 presets.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### Boxes

Boxes is the default preset. A new Countdown block uses it until an editor picks another, and its **Preset** field reads **Default · Boxes**.

It counts down on its own, with a pause control a visitor presses to stop it and to start it again.

<!-- fl:preview countdown/boxes -->

### Inline

It counts down on its own, with a pause control a visitor presses to stop it and to start it again.

<!-- fl:preview countdown/inline -->

### Banner

It counts down on its own, with a pause control a visitor presses to stop it and to start it again.

<!-- fl:preview countdown/banner -->

## Fields

| Field | Tab | What it holds |
| --- | --- | --- |
| Preset | Content | One of the presets above. |
| Chip › Text | Content | A plain text. |
| Chip › Icon | Content | An image. An SVG icon takes the chip's text colour. |
| Title | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Subtitle | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Description | Content | A formatted text. |
| Ends at | Content | A date and a time. Required. When the countdown reaches zero, in the site’s time zone. |
| Message when it ends | Content | A plain text. Shown once it has ended, where the preset shows it. It is in the page from the start, hidden until then, so leave anything secret out. |
| Button | Content | A link. |
| Title tag | Content | One of From the preset, H1, H2, H3, H4, H5 or H6. The title's level in the page outline: one H1 per page, H2 for sections, H3 inside them. It does not change the look. |

## Use it on a page

1. Open the page in **Entries** and, under **Sections**, add a section or open one.
2. In the section's **Modules** tab, click **New entry**, or **Library** on a site with blocks of its own or imports, and choose **Countdown**.
3. Fill in its fields, and choose its look in **Preset**.

## Change how it looks

To change a look, open **Fields Library › Presets › Countdown** and edit one of its presets, or duplicate one to make a look of your own. Every block that uses a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.
