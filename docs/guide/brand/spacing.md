# Spacing and radius

Spacing is what makes a site feel calm or crowded, and it works best as a small set of steps used everywhere. The Brand holds that scale, the space around sections, the width content stops at, and how round corners are. Presets use these values rather than their own, so the whole site keeps one rhythm.

## The spacing scale

In the Brand's **Spacing** tab, **Base unit** is the smallest step, `4px` on a new site. The scale grows from it:

| Step | Base unit × | On a new site |
|---|---|---|
| xs | 1 | 4px |
| sm | 2 | 8px |
| md | 4 | 16px |
| lg | 8 | 32px |
| xl | 16 | 64px |
| 2xl | 32 | 128px |

To rebuild the scale from a new base unit, change it and click **Recalculate from base**. You can also set a step under **Scale** by hand. Presets space their elements with these steps, so a larger base unit gives the whole site more room.

When the Brand comes from a Figma file, the file's own spacing is also listed in the scale, under its names (`space-24` for `space/24`) and marked with a **Figma** badge. An imported block whose padding or gap is bound to one of them in Figma uses it. So if you change `space-24` here, every import that uses it changes too, and a change to `lg` reaches the library's blocks and the imports alike.

![The Spacing tab, with the base unit, the scale and the border radius as tables, and the layout's section padding and content width](../images/brand-spacing.png)

## Sections

Under **Layout**, these values set the space around sections and the width of their content:

- **Section padding-y** is the space above a section on the **Space above** preset, and above and below the background of a band, such as **Wave band**. **Space above wide** uses the scale's `2xl` instead, and **None** adds no space.
- **Section padding-x** is the space between a block's content and the edge of the screen. It's the same in every block and in the nav and the footer, so their content starts at the same place.
- **Content width** is the widest a block's content grows, and it's 1280 px by default. On a wider screen the content stays centred, so it lines up from the nav down to the footer. When your Figma file declares a `content-width` variable, the `figma/foundations` command sets this value from it, and imported sections stop at it too. [Importing by hand](../figma/by-hand.md#load-the-file-s-foundations-into-the-brand) shows how to load a Figma file's foundations into the Brand.

## Corners

**Border radius** sets the corners presets use. They're **SM**, **MD** and **LG**, and **Full** for a pill or a circle. By default they're 4, 8 and 12 px. Fields take **MD**, and cards, panels and pictures take **LG**, so changing those two rounds or squares every preset at once.

A Figma file's own radii are listed here too (`radius-10` for `radius/10`), and the imported corners bound to them follow them. A radius named `xl`, `2xl` or `3xl` replaces the controls' fixed radius of that name, so a preset that chose **XL** is rendered with the Brand's.

Every value is `0` or a number with `px`, `rem`, `em` or `%`. **Spacing audit**, at the bottom, checks that the scale grows step by step and that every value is valid.

To see the change on the site, save, then build the site's CSS with `npm run build`, or reload the page while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs.
