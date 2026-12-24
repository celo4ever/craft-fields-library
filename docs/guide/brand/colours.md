# Colours

Your site's colours are set once, in the Brand, and every preset uses them. So when your main colour changes, you change it in one place, and every block follows, from its buttons to the tinted backgrounds behind them.

## The Brand page

Go to **Fields Library › Brand**. The page has five tabs, **Colours**, **Typography**, **Spacing**, **Motion** and **Figma**. The first three, and the Motion tab's motion system, have a live preview on the right that shows your changes before you save:

- **Component preview**, at the top, shows any preset with the colours on the page. Choose it in **Preset**.
- **Colour scales** and **Generated CSS**, below it, show what your colours become.

To keep the changes, click **Save** or press ⌘S (Ctrl+S). The **Figma** tab loads your Figma file's foundations into the Brand again. [Importing by hand](../figma/by-hand.md#load-the-file-s-foundations-into-the-brand) shows how to export them from Figma and load them.

When your Brand was loaded from a Figma file, each value is marked with a badge beside its label. **Figma** means it's as the file gave it, **Figma · edited** means you've changed it here, and **Brand** means the value is the Brand's own. A dot beside the badge marks a change you haven't saved yet. Each card's header sums up its values, such as **From Figma · 3 edited**.

![The Colours tab: the primary accent with its role and its ten stops, the neutral scale, More colours and Advanced folded with their summaries, the Colour audit and the Contrast check](../images/brand-colours.png)

## Your colours

The tab shows the two colours every Brand sets, and folds the rest away until you open it:

- **Primary accent** is your main colour, for buttons, links and highlights. Its **Role** says what it's for, such as "Primary action", which helps whoever edits presets choose well.
- **Neutral scale** gives the greys of text, borders and backgrounds. A grey with a slight tint of your accent looks more considered than a pure grey.
- **More colours** holds the colours a site adds when it needs them. Its heading sums up what's inside, such as "Secondary accent off · 0 scales, 0 single colours · Gradient off". Inside it:
  - **Use secondary accent** adds a second accent, with its own colour and role.
  - **Other colours** adds your own colours, each a scale or a single colour, as the next sections explain.
  - **Enable gradient** adds a gradient from one of your colours to another.
- **Advanced** holds the [Background tones](#background-tones), whose values already follow your primary and neutral colours.

Click a folded heading to open it. One opens by itself when a save finds an error inside it, and its heading says how many.

Type a colour as a hex value, or pick it with the swatch.

## Ten shades of each colour

Every colour becomes a scale of ten shades, or *stops*, from 50, the lightest, to 900, the darkest, and your colour is the 500. Presets use the shades, so a light background and the dark text on it come from the same colour and always go together.

The shades are CSS variables, `--fl-primary-50` to `--fl-primary-900`, and they appear in the editor's colour pickers.

Under each colour, its ten stops are buttons. Click one to change that stop alone, and the other nine stay as they are. Changing the colour itself generates all ten again.

## Scales and single colours

**Other colours**, under **More colours**, adds colours of your own in two kinds:

- A **scale** is ten shades from one colour, like the primary accent's, with the tokens `<name>-50` to `<name>-900`, such as a success green. Click **+ Add scale**.
- A **single colour** is one colour with one token, such as a Figma file's `navy/bg`. Click **+ Add single colour**.

Each single colour shows its name, its token and its colour. Its token follows its name until you save, and it stays the same after that, because presets use it. When you remove one, you're asked to confirm, and saving warns you when presets still use it.

If your Brand was loaded from a Figma file, its colours named like a stop, such as `primary/500`, are that group's stops here, and its other colours, such as `navy/bg`, are single colours. The editor's colour pickers offer them under their Figma names. [Set up once](../figma/setup.md#for-each-figma-file) shows how a Figma file's foundations are loaded into the Brand.

## Background tones

A preset can set a box's **Background tone** (Page, Tinted, Dark or Brand), such as a Section band's. The texts, accents and surfaces inside the box then follow the tone, so a dark band keeps light text without each block setting its own. **Background tones** sets the colour each of them takes on each tone:

- **Text strong**, **Text**, **Text body**, **Text soft** and **Text muted** are the texts, strongest first.
- **Accent** and **Accent strong** are the links and highlights.
- **Surface** and **Surface accent** are what a hover or a card paints on the tone.

Each one is one of your colours, white or black, at an opacity. Page is the page's own tone, outside any band. Every value starts as the library's, which keep WCAG AA on each tone, and [Contrast check](contrast.md) tells you when a change falls below it.

## See them on the site

When you save, the Brand's CSS variables are written to your site. To see them on the site, build its CSS, or reload the page while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs:

```bash
npm run build
```

Under the colours, **Colour audit** points out anything worth a second look, and **Contrast** checks that every preset's text stays readable. [Contrast check](contrast.md) explains what it measures and how to fix a text that falls short.

> [!NOTE]
> Where the `allowAdminChanges` setting is off, as in production, the Brand page is read-only. Change the Brand in development and deploy it like your presets.
