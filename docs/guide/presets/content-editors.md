# For content editors

If you write a site's pages, you build each one by stacking blocks, write what each block says, and pick how each one looks from a list of ready-made looks. You never set a colour or a font yourself, because those are decided once, so every page stays consistent.

## Build a page from sections

Open the page in **Entries**. Its **Sections** field contains the page, from top to bottom, each section a card named by what it holds: its heading's title, or else its first block, such as **Hero** or **FAQs**, with its preset below. Click a card to edit its section in a panel beside the page.

1. Under **Sections**, click **New section** to add a section, a band of the page.
2. In the section's **Content** tab, write its heading if it has one. A heading has a **Chip**, a short label above the title with an optional **Icon**, then a **Title**, a **Subtitle** and a **Description**, and it shows only the parts you fill in. **Background** puts an image or a video behind the whole section.
3. In its **Modules** tab, click **New entry** and choose a block, such as **Hero**, **Features**, **CTA**, **FAQs** or **Tabs**. Once your site has blocks of its own or Figma imports, the button is one menu per group instead: **Library** for the library's blocks, and the others beside it.
4. Fill in the block's fields. Its **Content** tab starts with its **Preset** and its heading, then what the block holds. A block with an image beside its text, or a background, keeps them in its **Media** tab. A video picked there plays by itself, muted and looping, with a small pause button in its corner. A visitor who asks for reduced motion sees it paused until they press play. If a video has renditions beside it in its folder, files named after it such as `reel.h264-1440.mp4`, replace them whenever you replace the video, since visitors' browsers play those ([Replace a video](../reference/videos.md#replace-a-video)). A list's button names what it adds, such as **New link**, **New column** or **New question**.
5. For a new section, click **Create entry**, which closes its panel. Then click **Save**. **Preview** shows the page before you save it.

Drag a section's card, or a block inside a section, by its handle to move it, and use its **…** menu to duplicate or delete it.

A title or a subtitle can give some of its words a look of their own, such as a colour or a gradient. Select the words and choose a mark from the **Styles** menu of the text's toolbar. The marks are the Brand's, so they look the same on every page. The menu appears once the Brand has marks, and [Text marks](../brand/typography.md#text-marks) shows how to add them.

![A Hero block in the Home entry: its Preset, Default · Split, then the Chip's Text and Icon, and the Title and Subtitle with their toolbar](../images/content-editors-block.png)

## Upload images large enough

Upload each image at least twice as wide as it shows on a large screen: 2880 px for one that spans the page, 1440 px for one that fills half of it. Retina screens have two or three pixels for each one a page measures, so a smaller image looks soft there. You don't make the smaller sizes: the site makes them from your image and gives each screen the one it needs. Craft never enlarges an image, so the largest size it delivers is the one you uploaded.

A block's background image fills the block and crops what doesn't fit. Behind a lot of text a block can be taller than the screen, and its image is then drawn wider than the screen, with its sides cropped. The site measures that width and loads a size wide enough for it, so upload such an image 3840 px wide, the widest size the site makes.

## Add a page

The site's other pages, such as About, Services or Contact, live in **Entries › Pages**, and are built like the home page:

1. Click **New entry** at the top of **Entries › Pages**, give the page a **Title**, and add its sections and blocks.
2. To put a page under another, such as Team under About, choose its **Parent**. Its address follows, as in `/about/team`.
3. Link to it from the menu in **Globals › Library · Header**, or the header your site shows, with a link to the page as an **Entry**.

## Publish posts

Posts live in **Entries › Posts**. A post has a **Title**, an **Image**, an **Excerpt**, which lists show under its title, a **Category**, and its **Body**, where you write the post itself, with headings, lists, quotes and links.

To list the posts on a page of their own, such as Blog:

1. Make the page in **Entries › Pages**, and add a section with an **Entries** block.
2. In the block's **Content** tab, choose **Posts** as the **Source section** and how many posts it shows in **Limit**.

The page shows the latest posts, the newest first. To choose the posts yourself, turn on **Manual selection** and pick them in **Entries**, in the order they show. A block that shows only the latest few, such as one on the home page, can link to the Blog page with its **Link under the list**.

## Choose how a block looks

Every section and every block has a **Preset** field. Click it to see the presets of that block, each with a thumbnail, and pick one:

![The Preset field open: Default · Split, then Split, Centered and Full Screen, with thumbnails](../images/content-editors-picker.png)

- A new block reads **Default · <name>**, which means it uses the block's default preset, marked **Default** in the list, until you pick another. A **Card preset** left empty uses the card its block's preset names, so it reads **From the preset**.
- **Search presets** narrows a long list.
- **Edit preset**, next to the field, opens the chosen preset in its editor on this entry's page, if you're allowed to change presets. See [Edit a preset in context](templates.md#edit-a-preset-in-context).

The preset sets the whole look, from the layout to the colours, type and spacing. The fields only hold the content, so the same text can be shown as a split Hero today and a centered one tomorrow, without retyping anything.

## A page that follows a template

A page can follow a page template, which your developer or admin chooses. Its **Template** field, under the page's title, then reads "Linked to" and the template's name.

On such a page you write the content, such as texts, images and links. The look comes from the template:

- each Section and block shows its preset as "From the template", and you can't pick another;
- you can't add, move, delete or duplicate a Section or a block.

When the template gains a Section or a block, it appears on your page empty, in its place, ready for you to fill in. While you have a draft of the page, the template's Sections and blocks can't change, so save or discard your draft when you're done. A draft made before such a change can't be saved, and its message says to discard it and edit the page again.

If a page needs a different structure, ask someone who can link pages to detach it from its template. [Linked pages](linked-pages.md) explains what a linked page can and can't do.

## Set the title's level

The **Title tag** field sets the HTML level of the block's title, from **H1** to **H6**, or **From the preset**. Search engines and screen readers use it to understand how the page is organised, and it doesn't change the look.

Give the page one H1, usually in its first block, then H2 for each section's title and H3 inside them.

## Link to a section

A menu link or a button can jump to a section of a page, such as its contact form:

1. In the section's **Content** tab, write a word in **Anchor**, such as `contact`. Use lowercase letters, numbers and hyphens, starting with a letter, such as `our-team` or `faq`. Each section of a page needs its own anchor, so saving refuses one another section of the page already uses.
2. In the link, choose the page as an **Entry** and write `#contact` in its **URL Suffix**. You can also write a URL, such as `#contact` on the same page, `/#contact` on the home page, or `/about#contact` on another page. A link to `#top` goes back to the top of any page.

A click on the link scrolls to the section, below the menu bar when the menu stays at the top.

## Add a popup

A popup is a section that opens over the page:

1. Add a section and choose one of its popup presets, **Popup: Centered**, **Popup: Side panel** or **Popup: Full screen**.
2. Write a word in its **Anchor**, such as `newsletter`, and fill its heading and blocks as in any section.
3. Link to it. A button or a text link to `#newsletter` opens it, and so does the page's address with that anchor, such as `/offers#newsletter`.

Its preset can also open it on its own: after a delay, once the visitor has scrolled part of the page, or when the pointer leaves the page. A Table of contents leaves popups out.

For a popup on every page, add the section to **Library · Popups** in **Globals**. Every page holds those popups while **Site-wide popups** is on in **Fields Library › Settings**. A link to a site-wide popup's anchor opens it on any page. Changes to them go live as soon as you save, because globals have no drafts.

> [!NOTE]
> A popup that shows **Once per session** or **Once every few days** keeps a note of its showings in the visitor's browser, under `fl-popup:` and its anchor, in session or local storage. The note holds no personal data. List it in your site's cookie or consent notice if your rules ask you to.

## Add an animation

An animation is a small moving scene that shows how something works, such as a palette whose items light up one by one. It takes the place of a block's image, in a Hero, a Content block, a CTA, the showcase of Features, a Features card, a tab or a timeline event. It draws at the size the block's preset gives that image. So in a Features card, choose the **Illustrated Cards** preset, whose picture spans the card, because the other card presets show an icon-sized image.

1. Ask Claude Design for the scene as a standalone snippet:

   ```prompt
   Give me this illustration as a standalone snippet for a web page: its HTML or inline SVG, and its CSS in a <style>. Animate it with CSS @keyframes, not SVG animations or JavaScript. Put its colours in CSS variables on :root. Use no images, fonts, links or files from outside; an SVG may reference only its own ids, and draws each shape itself, without use or marker. Keep it under 60 KB. <the illustration you want>
   ```

2. In the block's **Animation** field, paste the whole snippet, its HTML and its `<style>` in one piece. The preview below the box shows the scene as the page will draw it.
3. Under **Colours**, each colour of the scene is listed with its value. Choose a Brand colour for it, so the scene follows the Brand, or leave **Keep its colour**.
4. In **Description**, write what the scene shows, for screen readers. Leave it empty when the text beside it says it already.

Only what draws is kept: elements, text, inline SVG with its clip paths, masks and gradients, and the CSS they use, so you can paste a scene with its page's whole style sheet and the rules of other scenes are left out. Scripts, images, forms, fonts, SVG animations and anything the scene would load from outside are left out too, and under the preview the field says in a sentence each what it left out and why. A scene keeps up to 64 KB once cleaned. Over that, the field says how big it is. The scene draws inside its own box, so its CSS styles nothing else on the page and the page's styles leave it alone.

Each scene has a pause control in its corner, as WCAG 2.2.2 asks. A visitor who asks their device for less motion sees it still until they press play. The block's preset decides where the scene goes and how big it is, as it does for the image.

The preset also decides when the scene plays. In the preset editor, select the scene's **Animation** element and set **Animation plays**, under **Motion**:

- left unset, the scene always plays;
- **On hover**, it plays while the pointer is on it;
- **On its item's hover**, it plays while the pointer or the keyboard focus is on its card, such as a Features card.

A scene that waits for the pointer stands still on its first frame until then, with no pause button. On phones and tablets, and for a visitor who asks for less motion, it plays as when the setting is unset, with its pause button.

## Fill in the header and footer

The nav and the footer aren't part of any one page, because every page shows them. You'll find them in **Globals**:

- **Library · Header**: the menu's links, its button, and its preset. How a dropdown shows in the phone menu, opening its links or becoming a link, is its preset's **Dropdowns on phones**.
- **Library · Footer**: a short description, columns of links, legal links, and its preset; for the presets that show them, an image, and a form with its title and text.
- **Library · Company**: your logo, name, phone, email and address, your **Favicon** (the icon a browser shows in its tab), and your social links. The footer's contact, in the presets that show one, shows the phone, the email and the address. Until you add a logo, the header's link to the home page shows your name, or the site's name from **Settings › Sites** while the name is empty.

Your social links are in **Library · Company**, on its **Socials** tab. For each one, choose its **Network**, such as Facebook, Instagram, LinkedIn, X, YouTube or TikTok, and paste its **Link**. The footer shows the network's icon, in the colours of its preset. For a network the list doesn't have, choose **Other — upload its icon** and upload it in **Own icon**.

A header or footer imported from Figma is listed after them, under its design system's name, such as **Home · Nav**. The note at the top of each one says how the site chooses the header and footer it shows.
