# The editor

The preset editor is where a preset gets its look. You select an element, such as a title or a button, set its layout, spacing, colours and type for each screen size, and watch every change in a live preview. Every block that uses the preset follows it, so what you set here reaches every page that shows that look.

A component of your own can also be built in the editor, element by element, in its Structure mode, as [Build a component in the editor](../extending/structure-mode.md) explains.

## The three panes

Open a preset from its grid, and the editor shows three panes:

- **Elements**, on the left: the preset's elements as a tree, such as Section, Container, Title and Button. Select one to style it.
- The **preview**, in the middle: the preset with sample content, at the width of the screen size you are editing. **View in context** shows it on a template or a page that uses it instead: see [Edit a preset in context](templates.md#edit-a-preset-in-context).
- The **settings panel**, on the right: everything you can set on the selected element.

![The editor with the Hero's title selected: the element tree, the preview and the settings panel](../images/editor-overview.png)

## Screen sizes

The tabs at the top of the panel are the breakpoints:

| Tab | Screen | Applies from |
|---|---|---|
| **Base** | Mobile | every width |
| **sm** | Large mobile | 640 px |
| **md** | Tablet | 768 px |
| **lg** | Desktop | 1024 px |
| **xl** | Wide desktop | 1280 px |

A value applies from its breakpoint up, until a larger breakpoint sets another. So start with the mobile look on **Base**, then change only what differs on larger screens. For example, a row of cards can be a single column on **Base** and three columns from **lg**, and everything else about the cards stays as you set it on **Base**. A dot on a tab means it has values.

Each property's label tells you where its value comes from:

- **Tinted with the accent colour:** set on this breakpoint.
- **Amber:** inherited from a smaller breakpoint.

Click the label to see the value at every breakpoint, reset it, or copy its class.

## The settings panel

The panel groups the settings into sections, and shows only the ones that make sense for the selected element. For example, a text gets **Typography**, an image gets **Image**, and a button gets **Button**.

To find a setting without knowing its section, type its name in **Search properties**, under the element's name. Type `padding` and only the padding shows. Type `colour` or `color` and you get every colour the element takes, from its text to its border, each in its section and already open. Two words narrow it down: `border color`. The search stays as you select other elements, so you can compare one setting across them. **Escape** clears it and gives the panel back as it was. When the element's style preset sets what you looked for, as a button's background, the panel says so.

- **Typography**: text style, text size, weight, italic, colour, alignment, line height, letter spacing and case, then **Underline**, **Text flow** (wrapping, line balance, truncation, the number of lines shown and word breaks) and, on a list, **Lists**. The shipped presets set **Line balance** to **Balance** on every heading, so a title's lines come out of even length.
- **Spacing**: padding and margin.
- **Flex / Grid** and **Layout**: how an element lays out its children (flex or grid, its columns, rows, flow and alignment), its width, height and size, and how its overflow scrolls or clips.
- **Position**: how an element is placed, static, relative, absolute, fixed or sticky, its insets from each side, its stack order and whether it isolates what's inside it.
- **Flex child**: how an element grows, shrinks, starts, aligns and orders itself inside a row or a grid, and how many columns or rows it spans.
- **Background**, **Border**, **Effects** and **Transform**: colours, images, borders, radius, outline, stroke, shadow, blur, the blur and saturation behind a glass background, an SVG drawing's fill and stroke, an animation's loop, scale, rotation, slant and movement.
- **Visibility**: on which screen sizes the element shows, its opacity, whether it's invisible but keeps its space, or shows to screen readers only.
- **Interactions**: the cursor and whether the pointer goes through the element; text selection and touch gestures under **More**.
- **Motion**: the motion the element plays, when it plays and for how long; its part in the Brand's motion system, **Enters as** and **Answers the pointer as**; on a Section, **Color from the Section before**; on a carousel's viewport, **Cursor label**. [Motion](motion.md) explains them.
- **Advanced**: extra classes.
- **Preview content**: the sample content of the preview.

A setting shows only where it applies. A list's marker shows on a list and an SVG's fill on a drawing. A motion's timing shows once the element plays a motion on load or in view, and a popup's delay once it opens after one. A setting the element already holds always shows, so you can change or reset it.

A section's settings for developers, such as **Will change**, **Containment** or a grid's **Place items**, sit under **More** at its end. **More** opens by itself while one of them holds a value.

<img src="../images/editor-typography.png" width="340" alt="The Typography section of the title on Desktop: its Text style, Heading 1 at 48px, then Text size, Fluid size, Weight, Italic, Text color, Alignment and Vertical alignment, and Line height, Letter spacing and Letter case, each unset size and spacing naming what Heading 1 gives">

Colours, fonts, sizes and spacing offer your Brand's values first, so a preset keeps following the Brand when it changes. A list of sizes puts them under **Brand spacing** or **Brand radius**, before the rest of the scale under **Scale**, each with its size in px. **Text style** applies one of the Brand's text styles, with its size, weight, line height, letter spacing and font. Its list shows the style the element uses, at its size on the breakpoint you're previewing, and **Show all** opens the others. With no style, it shows only **Show all**.

If the element sets a size, weight, line height or letter spacing itself, it keeps its own value. **Text size**, **Weight**, **Line height** and **Letter spacing** set those exceptions. Until you set one, its label names what the text style gives, such as **Heading 1 · 48px**. **Text size** lists the Brand's sizes under each text style by breakpoint, such as Heading 1 on Desktop, and takes an exact size in **Exact**. A list of more than ten values opens with a search box: type part of a style's name or a size to narrow it. **Line height** and **Letter spacing** list the text styles' values the same way in **Text styles**, each with its value, such as 1.08 or -0.02em.

Each colour property shows its colour's swatch and name, and opens a list in four groups:

- **Follows the background**: Text strong, Text, Text body and the others, which keep reading well inside a dark band. [Texts that follow the background](#texts-that-follow-the-background) explains them.
- Each of your Brand's scales, as a strip of its ten shades. A scale you've switched off in the Brand isn't offered.
- **Single colours**, such as a Figma file's **navy / bg**.
- **Fixed colours**, such as white, black and a translucent white for text over a photo, which stay the same whatever the Brand.

Type part of a colour's name or its hex in the list's search box to narrow it.

## Texts that follow the background

A dark title that reads well on a white page disappears inside a dark band. So that one block reads on both, some colours follow the background they sit on instead of naming a fixed shade. For example, a title set to **Text strong** is your Brand's neutral 900 on the page, and white inside an element whose **Background tone** is **Dark** or **Brand**.

The colours that follow the background are **Text strong**, **Text**, **Text body**, **Text soft**, **Text muted**, **Accent** and **Accent strong**, and the backgrounds **Surface** and **Surface accent**. On the page they're your Brand's neutral and primary shades. Inside an element whose **Background tone** is **Dark** or **Brand** they turn light, and **Tinted** darkens them a little on a light grey, so a text stays readable on each. **Page** brings them back, for a card that paints its own light background inside a dark band. The colour each one takes on each tone is your Brand's: [Background tones](../brand/colours.md#background-tones) sets them.

A background can take the text colours too, for a mark that sits straight on the background, such as a carousel's dots. The shipped presets use them for every text and mark that sits on the page, so a block stays readable inside the Section's **Band** presets. Choose a colour of the palette instead when a text must keep one colour on every background. **Background tone** is in the **Background** section of any box.

**Image size**, **Image position** and **Image repeat** lay out a gradient background as they lay out an image. An exact **Image size** in px, such as 20, repeats the background in squares of that size, so one small gradient draws a texture, such as a grid of dots or lines. It sizes every layer of the element's background, so give a texture an element of its own, laid over the box.

## Keep an element in view

Any element can stay in view while the page scrolls. Under **Position**, choose **Sticky** and give it a **Top** inset, such as 0. To stop it under a sticky header instead of behind it, choose **Below the header** as its top. It then rises with the header when the header hides on scroll.

While it sticks it can look different, such as a shadow or another background. Select it and open the **Stuck** tab. The values you set there apply while it sticks. An element inside it gets the same tab, set to **Its sticky container**, for its own look while its container sticks. The preview shows the stuck look while the tab is open.

## Make a nav stick, change and hide

A nav, the library's or an imported header, can stay at the top of the page, change once the page has scrolled and slide away while the page scrolls down. Select its root, the first element in the tree:

1. Under **Position**, choose **Sticky**, with a **Top** of 0 and a **Stack order** such as 50, so it stays above the page.
2. Open the **Scrolled** tab and set how it looks once the page has scrolled, such as a solid **Background** or a **Shadow** under **Effects**. An element inside the nav gets the same tab, set to **Its header**, for its own look once the page has scrolled, such as a bar inside it that turns solid or links that change colour.
3. Open the **Hidden on scroll** tab and, under **Transform**, set **Move Y** to **−100%**. In the same tab, under **Transition**, choose **Only what changes** with the **Brand base** duration, so it slides instead of jumping.
4. Under **Interactions**, **Scrolled after** and **Hide on scroll after** set how far the page scrolls before each look starts, 20 px and 80 px by default.

The preview shows each look while its tab is open.

## Add a shape divider

A Section can end in a wave, a slant, a curve or another of twelve shapes instead of a straight edge. Select **Divider top** or **Divider bottom** in the tree and, under **Visibility**, turn on every chip of **Visible on**. It starts as a white wave. Under **Shape**, pick the shape, and in **Repeat** how many times it repeats across. Then set its colour under **Background**, usually the colour of the section next to it, and its height under **Layout**.

To flip a shape, use **Mirror sideways** or **Mirror upside down** under **Transform**. To draw it in front of the Section's content instead of behind it, set its **Stack order** to 10 under **Position**. The **Wave band** and **Slant band** presets show their bottom divider.

## Keep a table of contents in view

A **Table of contents** lists the page's Sections that have an **Anchor**, so give each Section you want in it an anchor and a title. To keep it in view as the page scrolls, add a Section on the **Sticky bar** preset at the top of the page and put the table of contents in it, on its **Bar** preset. The bar then stays under the header, with a shadow while it sticks, and the link to the part you are reading is marked.

## Set when a popup opens

A popup preset's layer, **Popup**, also sets when the popup opens besides a link to its anchor, in its **Popup** section:

- **Opens**: **From a link only**, **After a delay**, **At a scroll depth** or **When leaving the page**, with its **Delay** or **Scroll depth**.
- **Shows**, how often it opens on its own: **Every page view**, **Once per session** or **Once every few days**, with its **Days between**.

A link always opens it. How it looks as it opens and closes is set in the **Appearing** and **Closed** tabs of its layer and its panel. Its background is the overlay behind the panel.

## Alternate a list's items

A list's items can alternate, such as a timeline's events left and right of its line. Select the item and open its **Even item** tab. The values you set there apply to the second, fourth and every even item. An element inside an item gets the same tab, set to **Its item**, for its own look inside an even item, such as a marker on the other side. The preview shows them on its second item.

## Link a card as a whole

An **Entries** card can be one link to its entry, so a click anywhere on it, its picture, its title or the space between, opens the entry. **Portfolio Grid** ships so. On **Blog Cards** and **Featured + Grid**, select the card's **Card link** in the tree (the featured card's is **Featured card link**) and, under **Visibility**, turn on every chip of **Visible on**.

- **One link per card:** a screen reader names it by the card's title, and Tab stops on it once. The card's own button, «Read more», goes to the same page: hide it to leave one link per card, or keep it.
- **Its focus ring** is drawn just inside the card's edge, black with a white band, so it shows on the picture and on the card's colour alike. The card's **Focus** › **The item** looks show while the keyboard is on it, as its hover looks do for the mouse ([Keyboard focus](hover.md#keyboard-focus)).
- **Something that keeps its own click** above the link needs **Position** › Relative and a **Stack order** above it.
- **It draws only over a placed card:** the card's **Position** is Relative (not Static) and the link's Absolute, as the presets ship. Otherwise the card draws without it.
- A mouse can't select a linked card's texts, since the link lies over them.

## Hide an element

Some elements only make sense on some screens, such as a long subtitle you'd rather not show on phones. Under **Visibility**, **Visible on** has one chip per breakpoint, and a click on a chip hides or shows the element on that screen size alone. The eye on each row of the tree does the same, for the breakpoint you're previewing.

A hidden element stays in the tree, dimmed, so you can still find it. When you select it, the panel says it's hidden and offers **Show it here**. If it's inside a hidden parent, **Select it** takes you to that parent instead.

## Change a text's HTML tag

A heading or a paragraph can take another tag in **HTML tag**, from **Heading 1 (H1)** to **Heading 6 (H6)**, or **Paragraph (P)**. The tag tells search engines and screen readers how the page is organised, and it doesn't change the look. Content editors can also set a block's main title tag per page, with its **Title tag** field.

## Extra classes

**Advanced** takes Tailwind classes the controls above don't offer. Prefix a class for a breakpoint, such as `md:`. If a class repeats something a control already sets, the box tells you, so you can use the control instead.

## Preview content

**Preview content** chooses the sample images and texts that the preview and the grid's thumbnails show. They never reach the site.

## The preview's tools

Above the preview:

- **Fit** zooms the preview to fit the pane, and the zoom buttons and the hand tool move around it.
- **Outlines** shows each element's box, and **Spacing** shows its padding and margins.
- **`</>`** shows the preset's HTML.
- The last button opens the preview in a new window.

## Save a preset

Click **Save**, or press ⌘S (Ctrl+S). **Undo** and **Redo** (⌘Z and ⇧⌘Z) step through every change since the editor opened. **Details** changes the preset's name and handle, and can make it the component's default.

Once you save, every block that uses the preset follows it.

> [!NOTE]
> A change that only uses classes your site's CSS already has shows on the site at once. A value no preset used before shows after your next `npm run build`, because the build adds its class to the CSS. While the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs, it does that for you: save, and the page reloads with the new value.
