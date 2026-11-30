# Contrast check

A new colour can make a text hard to read somewhere you weren't looking, such as light grey on a pale card three pages down. The contrast check finds those texts for you, across every preset, before you save the colours.

## Check every preset

At the bottom of the Brand's **Colours** tab, the **Contrast** card measures the text of every preset with the colours on the page, saved or not, against the WCAG AA levels:

- 4.5:1 for running text
- 3:1 for large text

Click **Check every preset**. While it runs, the button counts the presets it has checked (**Checking 12 of 90…**), and then the card says what it found:

![The Contrast card, saying every preset meets WCAG AA and the texts over an image are left to check by eye](../images/brand-contrast.png)

The **Component preview** on the right also checks the preset it shows, as you change the colours.

## Fix a text that falls short

The card lists each preset that has a text below the line. For each text, it gives:

- its contrast and the contrast it needs, such as `3.90:1, needs 4.5:1`;
- its text and background colours;
- **Edit**, which opens the preset with that element selected.

To fix it, darken or lighten one of the two colours on the Brand page, or give that element another shade in the preset.

## What it can't measure

A text over an image or a gradient has no single background colour to measure, so the check counts those texts and leaves them to you. Look at them in the preview. Text marks aren't measured either, because the presets are checked with sample text, so look at marked words on the site.

The check is advice, and it never stops you saving. Presets of an import whose Brand isn't the active one are left out, because they're rendered without their own colours.
