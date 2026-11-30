# Build a home page

In this tutorial you'll build a small studio's home page on a fresh install, using only the presets the library ships. You'll add a hero, what the studio does, a call to action, the nav, the footer and the studio's own colour. It takes about twenty minutes and no code, and by the end you'll have used everything an editor uses day to day.

![The finished home page: the nav with the logo, the hero, three numbered services, a call to action and the footer](../images/tutorial-home-final.png)

## Before you start

Install Fields Library and build your site, as in [Installation](../getting-started/installation.md). Have a photo for the hero, your logo and the texts at hand. This tutorial builds the home page of Northwind Studio, a small web studio.

## 1. Add the hero

1. In the Control Panel, go to **Entries** and open **Home**.
2. Under **Sections**, click **New section**. A section is a band of the page, and it opens in a panel beside the page.
3. In the section's **Modules** tab, click **New entry** and choose **Hero**.
4. Fill in the Hero's **Content** tab:
   - **Title**: `Calm, useful websites for small teams`
   - **Subtitle**: `Northwind is a two-person studio in Bristol.`
   - **Description**: `We plan, design and build websites that are easy to run and quick to load.`
5. Under **Buttons**, click **New link**. Set the link's type to **URL**, enter `https://example.com/contact`, and write **Label** `Book a call`.
6. Open **Preset** and choose **Split**, which puts the text beside the image.

   ![The Hero's preset field open: Default · Split, then Split, Centered and Full Screen, with thumbnails](../images/content-editors-picker.png)

7. In the Hero's **Media** tab, under **Image or video**, click **Upload a file** and choose your photo.
8. Click **Create entry**, which closes the section's panel, then **Save**.

![The Hero in the Home entry: Split chosen, then its chip, title, subtitle and description](../images/tutorial-home-hero.png)

Open your site, and the hero is on the page.

![The hero on the site: the title and texts on the left, the photo on the right](../images/tutorial-home-front-hero.png)

## 2. Show what the studio does

1. Back in **Home**, under **Sections**, click **New section** to add a second section.
2. In its **Content** tab, write the **Title** `What we do`.
3. In its **Modules** tab, click **New entry** and choose **Features**.
4. Open the Features block's **Preset** and choose **Numbered List**.
5. Under **Features**, click **New feature** three times, and give each feature a **Title** and a **Description**:
   - `Plan`: `We start with what your visitors need, and write the pages before we draw them.`
   - `Design`: `Every page is built from blocks you can reuse, in your colours and fonts.`
   - `Build`: `Fast, accessible pages in Craft CMS, ready for your team to edit.`
6. Click **Create entry**, then **Save**.

![The Features block with Numbered List chosen and its first feature, Plan](../images/tutorial-home-features.png)

## 3. Ask for the next step

1. Add a third section, and in its **Modules** tab add a **CTA**.
2. Write its **Title**, `Have a project in mind?`, and its **Description**, `Tell us about it. We reply within two working days.`
3. Under **Buttons**, add a link to `https://example.com/contact` with the **Label** `Book a call`.
4. Leave its **Preset** as it comes, **Default · Text Center**, because the CTA's default preset fits well here.
5. Click **Create entry**, then **Save**.

![The site so far: What we do, with three numbered services, and the call to action](../images/tutorial-home-sections.png)

## 4. Add the nav and the footer

The nav and the footer show on every page, so their content lives in **Globals**.

1. In **Globals › Library · Company**, upload your logo under **Logo**. In the **Info** tab, write your **Name**. Click **Save**.
2. In **Globals › Library · Header**, under **Menu**, click **New menu item** and choose **Link**. Set its type to **URL**, enter the address of your Work page, and write the **Label** `Work`. Add `Services` and `Contact` the same way.
3. Still in **Library · Header**, set the **Button** to your contact page with the **Label** `Book a call`. Click **Save**.

   ![The Header global: the menu's links, then the button](../images/tutorial-home-header.png)

4. In **Globals › Library · Footer**, write the **Description**, `Websites for small teams, from Bristol.` Click **Save**.

## 5. Make it yours

1. Go to **Fields Library › Brand**.
2. In **Primary accent**, change the **Colour** to `0f766e`, a deep green.

   ![The Brand's primary accent set to 0f766e, with its ten shades](../images/tutorial-home-brand.png)

3. Click **Save**.
4. Build the site's CSS, so the site gets the new colour:

   ```bash
   npm run build
   ```

Open your site. The buttons and links follow the new colour, and every block you add from now on will too, because every preset takes its colours from the Brand.

## What you used

- *Sections* and *modules*, the blocks of a page, which [For content editors](../presets/content-editors.md) explains.
- *Presets*, chosen per block, and the default a new block uses, which [The presets grid](../presets/grid.md) explains.
- *Globals*, for what every page shows.
- *The Brand*, which every preset follows, as [Colours](../brand/colours.md) explains.

To change how a preset looks rather than which one a block uses, open it in [the editor](../presets/editor.md).
