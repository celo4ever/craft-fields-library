# Import a component from Figma

In this tutorial you'll import a real component from Figma into a new site by asking Claude Code. The component is the Hero at the top of this website's home page, designed in the plugin's own Figma file. Everything below happened in a real session on a fresh Craft site, including what the developer wrote, what Claude Code did and what it asked back.

You'll write one request, answer what Claude Code asks, and review the result. [How importing works](../figma/overview.md) explains the ideas behind each step. If you'd rather run the commands yourself, [Importing by hand](../figma/by-hand.md) shows every command Claude Code runs.

## Before you start

Set the project up once first. It needs a Figma token in `.env`, Figma's MCP server connected to Claude Code, the plugin's skills and the CMS connector, and [Set up once](../figma/setup.md) shows how to add each one. In the session below, Claude Code added Playwright to the project itself when it first needed to measure.

The Figma file has to follow the importer's rules. This one already does. For a file that doesn't yet, [Preparing a Figma file](../figma/preparing.md) shows how to prepare it.

## 1. Ask

In Figma, select the Hero's component set, copy its link, and ask Claude Code:

```prompt
Import this Figma component as "Home · Hero": <the Hero's Figma link>
```

That's the whole request. The file had never been connected to this site, so Claude Code connected it first, as its skill says, and then imported the Hero.

## 2. What Claude Code did

It followed the `figma-import` skill, and the `figma-prepare` skill for the file's foundations. It worked on a branch of its own, `import-home-hero`:

1. **Checked the project** against the file. The Brand didn't have the file's foundations yet, and none of its buttons and links were imported.
2. **Exported the file's foundations** through Figma's MCP server, reading only, and checked the export's fingerprint before loading it. It loaded them into the Brand: 141 variables in 6 collections, 17 text styles and 4 paint styles, 174 values that differed from the Brand's defaults. Four colours with transparency stayed out, because the Brand's colours are opaque, and the Hero uses none of them.
3. **Imported the Button and Text link sets** as 7 style presets, Filled and Outline, then Primary, Explore, Subtle, OnDark and Nav. It added Playwright to the project to measure each one against its variant in Figma: all 7 held, within 1 px.
4. **Imported the Hero** as `home-hero`, named "Home · Hero". Its plan had 12 elements and 6 fields, plus the **Title tag**, nothing missing from the design's contract, and three notes, such as the main button keeping Figma's exact width of 191.27 px.
5. **Measured it against Figma.** It rendered the Hero in a browser: all 24 element boxes within 4 px of the design (the largest gap 0.83 px), 72 of 72 look checks holding, and the layout clean at 360, 1023, 1024 and 1920 px.
6. **Installed it**, after a backup of the database. The migration added the entry type and its preset, Project Config stayed clean, and no class was missing from the site's CSS.
7. **Put it on the review line**, at **To check** with no problem, and committed its work on the branch, without merging it.

Claude Code asks before every command your permission settings don't allow. In this session it ran 36 console commands, and [Importing by hand](../figma/by-hand.md) has each one with its output.

## 3. What it asked back

Claude Code stopped there and listed what was yours to decide. Here are four of its five questions, shortened. The fifth said it hadn't merged the branch:

> **Verdict.** Review "Home · Hero" in Fields Library › Imports, and give Ok or Changes. Only you can.

> **Test page.** Do you want me to put the Hero on a test page with the design's texts and images? It writes content, so I'd take a snapshot first.

> **The space in the paragraph.** The design's sample text starts its second line with a space, which the page drops. It's the designer's to fix, and an editor's own text won't have it.

> **The rest of the file.** It has six more components you can ask me to import: Navigation / Header and Footer, both globals, Entries showcase, Dark teaser, Pricing and Closing CTA.

None of these is a guess it made for you. The verdict is a person's, a test page writes content, the space is the design's, and the scope of the job is yours. The developer answered in plain words:

```prompt
1. I'll review it myself. 2. Yes, put it on the Home page so I can see it. 3. Ignore the space, our real text won't have it. 4. Not now. 5. I'll merge it after my review.
```

Claude Code took a snapshot and put the Hero on the Home page with the design's own texts and image. On that page the Hero measured 1195.38 px tall at Desktop, against Figma's 1195.39, and 618.63 px at Mobile, against Figma's 618.63, with no sideways scroll and no console error at six widths.

![The Hero on the new site's home page, with the heading and its gradient word, the two links and the product image](../images/tutorial-figma-home.png)

> [!WARNING]
> A test page takes the place of what the page held. Here, the Home page's own sections went to Craft's trash, and the snapshot taken before kept them.

Then it brought two more points from the page itself. From 1280 px up, the product image is cropped more than in Figma, because the design gives it a fixed height. And the buttons and links have no hover look, because the Figma sets declare none. Both are what the design says, so it asked whether to keep them or change them, in Figma or in the preset editor.

## 4. Review it and give the Ok

Open **Fields Library › Imports**, open the Figma file, and click **Review** on the Hero's row. The preset editor opens on its **Review** tab, next to the Hero:

![The Hero's preset in the editor on its Review tab, showing To check, nothing to fix and the Ok button](../images/tutorial-figma-review-tab.png)

Look at the Hero at each breakpoint. If something's wrong, select the element, describe it under **Report a problem**, and ask Claude Code to fix it. When nothing is left to fix, click **Ok**. [Review an import](../figma/reviewing.md) explains every action.

## 5. Use it

The Hero is now an entry type of your site, in a section's **Modules** under **Home**, the design system's prefix in its name. Add it to any page and write its real content, because the test page's copy is the design's, put there for you to look at. Then merge the branch Claude Code committed to, and deploy as usual. Other environments install the Hero when they run `craft up`.

## What you did

- **One request**, with a Figma link.
- **The approvals** Claude Code asked for, for the commands that change the site.
- **The answers** to its questions, about the test page, the design and what else to import.
- **The review and the Ok.**
