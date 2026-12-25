# Style presets

A site's buttons should look the same in every block, and its links too. Style presets make that happen, because a button's look is defined once, and every component that shows a button points to it.

## What a style preset is

Buttons and links appear in many components, such as a Hero, a CTA or a Nav. Their look isn't set in each of those presets, but in a *style preset* of its own:

- **Button style**: Primary, Secondary, Ghost…
- **Link style**: Primary, Secondary…
- **Testimonials card**: Light, Dark, Gradient
- **Rich text**: Article, for the paragraphs, headings, lists, quotes and links of a long text

No block points to Rich text. A template shows a long text in it, as the starter's post template does with a post's body, and [Rich text](../components/rich-text-style.md) shows how.

You'll find them under **Styles** in **Fields Library › Presets**. The buttons and links an import brought from Figma are listed after the library's, under **Imported · <file name>**, and the Figma file's page in **Imports** lists them too, under **Styles**. They open in the same editor as any preset, where the style is shown on its own on a dotted canvas. The canvas button switches the canvas between light and dark, so you can check the style on both.

Change the **Primary** button style, and every Primary button on the site changes with it.

How a style's buttons and links answer the pointer follows the Brand: its [**Button hover**](../brand/motion.md#the-site-s-motion-system) for a Button style, and its **Navigation and link hover** for a Link style, once the Brand picks one. A style with a [hover animation](hover.md#hover-animations) of its own, or **None**, keeps its own instead.

The button styles come in two sizes. **Primary**, **Secondary** and **Ghost** are the regular size, for buttons in cards, forms and most blocks. **Solid**, **Solid Dark**, **Outline** and **Outline Dark** are the large size, for a hero or a banner. A style's size is its padding, so change the padding to make a style larger or smaller.

## Choose a button's style

Select a button or a link in a preset. Its **Style preset** section shows the style it uses and the default, each with its thumbnail, and **Show all** lists the others: your site's first, then those imported from a Figma file under its name. A button that takes link styles too lists them under **Link styles**. **Edit** next to one opens that style in a new tab.

![A Hero's button selected: its style preset is Primary, which sets its colours and button look](../images/style-presets-button.png)

A button with **No style** uses the default button style, which is **Primary** on a new site. The panel says which style applies, and hides the settings that style already sets, so each one is changed in one place only.

## Style the buttons after the first

A CTA's or a Hero's buttons are a list, so they share one style. To give the ones after the first another style, select the button and open its **After the first** tab. Its **Style preset after the first** takes the style for every button after the first, so a block with one button shows the first style only. The CTA and Hero presets the library ships give them **Secondary**.

## Give a button an icon

Every button and link style has an **Icon** element, after its label. It's hidden in a new style, so show it with the eye in the tree, or with **Visible on**.

![The Primary button style with its Icon element selected, hidden on mobile](../images/style-presets-icon.png)

With the icon selected:

- **Icon** chooses its picture, such as **Arrow →**, **Arrow ↗** or **Chevron ›**, or an SVG of your own.
- **Width** and **Height** size it, and **Text color** colours it.
- **Order** puts it **First**, before the label, or **Last**.

The space between the label and the icon is the button's **Gap**. On a link style, set the link's **Display** to **Inline flex**, so the icon sits on the same line as the text.

In the icon's **Hover** tab, **Activates on** offers **The button**, so the arrow can move while the pointer is anywhere on the button, not only over the arrow.

## Testimonial cards

The Testimonials component renders each quote in a card whose look is a Testimonials card style. The Testimonials preset chooses it in its **Card style** section, and a content editor can pick another one for a single block with its **Card preset** field. The default card style is **Light**.
