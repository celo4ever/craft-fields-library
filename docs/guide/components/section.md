# Section

A band of the page that holds blocks, with an optional heading and background, and the space above it.

It's a section, a band of the page that holds its modules, so editors add it to a page's **Sections**. The library ships it with 10 presets.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### None

<!-- fl:preview section/vertical-none -->

### Space above

Space above is the default preset. A new Section block uses it until an editor picks another, and its **Preset** field reads **Default · Space above**.

<!-- fl:preview section/vertical-default -->

### Space above wide

<!-- fl:preview section/vertical-wide -->

### Wave band

<!-- fl:preview section/band-dark-wave -->

### Slant band

<!-- fl:preview section/band-slant -->

### Sticky bar

It sticks under the header as the page scrolls, with a shadow while it is stuck, and shows only its modules: it is where a [Table of contents](toc.md) on **Bar** goes. It draws nothing until a module is in it, so it has no preview here.

### Popup: Centered

It opens over the page as a popup, from a link to its section's anchor or by its own trigger: after a delay, at a scroll depth or when the visitor leaves the page. [Add a popup](../presets/content-editors.md#add-a-popup) shows how.

<!-- fl:preview section/popup-centered -->

### Popup: Side panel

It opens over the page as a popup, from a link to its section's anchor or by its own trigger: after a delay, at a scroll depth or when the visitor leaves the page. [Add a popup](../presets/content-editors.md#add-a-popup) shows how.

<!-- fl:preview section/popup-side -->

### Popup: Full screen

It opens over the page as a popup, from a link to its section's anchor or by its own trigger: after a delay, at a scroll depth or when the visitor leaves the page. [Add a popup](../presets/content-editors.md#add-a-popup) shows how.

<!-- fl:preview section/popup-full -->

### Cursor label

It opens over the page as a popup, from a link to its section's anchor or by its own trigger: after a delay, at a scroll depth or when the visitor leaves the page. [Add a popup](../presets/content-editors.md#add-a-popup) shows how.

<!-- fl:preview section/cursor-label -->

## Fields

| Field | Tab | What it holds |
| --- | --- | --- |
| Preset | Content | One of the presets above. |
| Chip › Text | Content | A plain text. |
| Chip › Icon | Content | An image. An SVG icon takes the chip's text colour. |
| Title | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Subtitle | Content | A formatted text. Shift+Enter breaks a line. **Styles** applies the Brand's text marks to selected words. |
| Description | Content | A formatted text. |
| Anchor | Content | A word a link jumps to, as #word. Lets a link jump to this section. Write a word here, such as `contact`; then, in the link, choose this page with the URL suffix `#contact`, or write the URL `/#contact`. Lowercase letters, numbers and hyphens, starting with a letter. |
| Background | Content | An image or video. Fills the whole block behind its content. Leave it empty to use the preset's background. |
| Title tag | Content | One of From the preset, H1, H2, H3, H4, H5 or H6. The title's level in the page outline: one H1 per page, H2 for sections, H3 inside them. It does not change the look. |
| Modules | Modules | The blocks [Brands](brands.md), [Columns](columns.md), [Content](content.md), [CTA](cta.md), [FAQs](faqs.md), [Features](feature.md), [Hero](hero.md), [Testimonials](testimonials.md), [Entries](entries.md), [Carousel](carousel.md), [Hero carousel](hero-carousel.md), [Form](form.md), [Tabs](tabs.md), [Pricing](pricing.md), [Timeline](timeline.md), [Countdown](countdown.md) and [Table of contents](toc.md). |

## Use it on a page

1. Open the page in **Entries** and, under **Sections**, click **New section**.
2. Write its heading in the **Content** tab if it has one, and add its blocks in **Modules**.
3. Choose its spacing and look in **Preset**.

## Change how it looks

To change a look, open **Fields Library › Presets › Section** and edit one of its presets, or duplicate one to make a look of your own. Every block that uses a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.

Its Popup presets have a grid of their own, **Popup**, listed right after Section in the sidebar.

Its Cursor label presets have a grid of their own, **Cursor label**, listed right after Section in the sidebar.
