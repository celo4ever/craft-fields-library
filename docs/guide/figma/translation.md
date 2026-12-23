# What a design becomes

Each thing a designer declares in Figma has one translation on the site, so you can tell what a design becomes before you import it. Each translation comes with the reason it works the way it does. A real import, the hero of this website's home page, shows all of them at work in one component.

## A real example: the home page's Hero

The Hero at the top of this website's home page was imported from Figma. In Figma it's a component set called **Hero**, with a `Breakpoint` property that has two options, `Desktop` and `Mobile`. Its two text layers are connected to two text properties, **Heading** and **Paragraph**. This is its Desktop version, layer by layer:

```text
Hero  ·  Breakpoint=Desktop                     vertical auto layout
└─ Container                                    vertical auto layout, maximum width bound to content-width
   ├─ Content
   │  ├─ Heading #h1                            text, connected to the property "Heading"; its last word uses Marks/Accent gradient
   │  ├─ Paragraph                              text, connected to the property "Paragraph"
   │  └─ Links                                  horizontal auto layout
   │     ├─ Primary CTA                         an instance of Button, Style=Filled
   │     └─ Secondary link                      an instance of Text link, Style=Explore
   └─ Demo panel
      ├─ Product demo                           a frame with an image fill
      └─ Below image
         └─ Closer look                         an instance of Text link, Style=Subtle
```

The Mobile version has exactly the same layers in the same parents. What changes is the layout. **Links** stacks its two buttons vertically instead of side by side, and the paddings, gaps and type sizes are smaller.

The importer made a module called **Home · Hero** from it. Editors see these fields:

| Field | Comes from |
|---|---|
| **Title tag** | The heading's `#h1` mark, so the block can change its main heading's tag |
| **Heading** | The text property "Heading", as an inline text, because its sample marks a word |
| **Paragraph** | The text property "Paragraph" |
| **Primary CTA** | The button "Primary CTA", as a link with its label |
| **Secondary link** | The link "Secondary link" |
| **Product demo background** | The image fill of "Product demo". The design's picture came along as its sample. |
| **Closer look** | The link "Closer look" |

Its preset styles every element at two breakpoints. Mobile's values are at **Base**, the smallest, and Desktop's at **lg**, from 1024 px up. For example:

- **Links** is a column at Base and a row from **lg** up, because Mobile stacks it and Desktop lays it out horizontally.
- **Heading** uses the Brand's `display` text style. Its size is the style's Mobile size at Base and its Desktop size from **lg**.
- **Primary CTA** uses the button style preset **Button · Filled**, made from the `Style=Filled` option of the file's Button set. Its colours, padding and hover belong to that style, not to the Hero.
- **Container** stops at the Brand's **Content width**, because its maximum width is bound to the file's `content-width` variable.

Two details of the design show up too. Its heading's layer is named `Heading #h1`, so the site renders it as the page's main heading, an `<h1>`. And the heading's last word, "possibility.", uses the Figma style `Marks/Accent gradient`. The Brand has the same mark, so the importer wraps that word in it, and the word keeps its gradient on the site. The heading becomes an inline text field, where editors can mark words the same way. [Importing by hand](by-hand.md#read-the-plan) shows the plan where both appear.

The sections below explain each of these translations.

## Versions become breakpoints

A component set with a `Breakpoint` property gives one version per option. Each version is designed at one width but serves a whole range of screen widths:

| Version | Designed at | Becomes | Serves |
|---|---|---|---|
| Mobile (required) | 390 px | **Base** | Every width up to the next version, which is 360 to 767 px, or up to 1023 px when there's no Tablet |
| Tablet | 768 px | **md** | 768 to 1023 px |
| Laptop | 1024 px | **lg** | 1024 to 1279 px |
| Desktop (required) | 1440 px | **lg**, or **xl** when there's a Laptop | From 1024 px, or from 1280 px when there's a Laptop |
| Wide | | **xl** | From 1280 px |

A value in the preset applies from its breakpoint up, until a larger breakpoint sets another. So Mobile's values become the defaults, and each larger version only adds what it changes. Between the design widths the component stays fluid, the way auto layout is fluid in Figma, so a version has to hold across its whole range, not just at its own width.

All the versions become one HTML tree. CSS can restyle an element for each screen size. It can change a row into a column, change a size or a colour, hide the element or reorder it. What it can't do is move an element into another parent. That's why the importer requires the same layers in every version. A layer that one version doesn't show is hidden there in Figma, and it's hidden at that breakpoint on the site.

If your file names its versions differently, such as `Handheld`, you map the names once. [Importing by hand](by-hand.md#version-names) shows how.

## Properties become fields

The fields editors fill in come from the component set's properties, never from the layers alone. A text that isn't connected to a property would be one the designer forgot, and the importer can't know whether it's content or a fixed label, so it stops and asks for the connection.

- **A text property** becomes a text field, labelled with the property's name. The importer picks the kind of field from the design's sample text:
  - a heading of up to 100 characters, or a one-line text of up to 40 characters, such as a label or a price, becomes a short text field;
  - any other plain text becomes a long text field, because an editor will write more than the sample;
  - a heading or a single paragraph with bold or italic runs, a link inside it or marked words becomes an inline text field, which keeps them and holds no paragraphs;
  - a text with several paragraphs, or a bulleted or numbered list, becomes a rich text field;
  - a text that's a link as a whole becomes a link field.
- **A boolean property connected to a layer's visibility**, such as `Show button`, becomes a switch. Editors turn it on or off per block, and the element shows or hides with it. A layer the design shows switched off is still imported whole, hidden until an editor turns it on.
- **A layer with an image fill** becomes an image field, named after the layer. Figma has no image property, so the fill itself is the declaration. The field takes an image or a video, and the design's picture becomes its sample in the editor's preview. A frame whose fill is an image keeps it as its background, as the Hero's "Product demo" does. A video there plays as a silent loop behind the frame's content, with a pause button at the frame's bottom-right corner, as a block's background video does, or at its bottom-left where the frame holds a picture or a video of its own, whose pause button has the bottom-right. A frame laid under the content that follows it, covering its parent, has its button in that parent, after the content, so nothing covers it. In a version where that content hides the frame whole, the video and its button are hidden: an opaque layer with square corners laid over it, or the only layer in the flow over it (the frame's own, or its parent's), which has no padding, stretched across and filling it.
- **A layer with an image fill that plays as a video** becomes a video slot. The design declares it in one of two ways. A play button whose prototype is **On click › Play video** on that layer makes it a player, which waits for a visitor to press the button. The button has to sit beside the video's layer, not inside it, because Figma plays a video only from outside it. Or the mark `#video` in the layer's name (`Media #video`) makes it a silent loop that plays by itself. Besides the image field, which takes the video, the slot gets four fields named after it:
  - a poster;
  - captions, a WebVTT file;
  - **Plays as**, where each block can choose a player or a loop;
  - a link, for a YouTube or Vimeo video instead of a file.
- **Two layers connected to the same property** share one field, and both show what an editor writes in it.

Each field's handle is its label in camel case, so **Primary CTA** becomes `primaryCta`. A few names Craft reserves are renamed, so a property called **Title** gets the handle `headline`, and **Link** gets `linkField`.

An import adds very few fields to Craft. Its texts, links, images and switches reuse the plugin's own fields under new names, so the import adds only its **Preset** field and one field for each list.

## Variables and text styles become the Brand

The Brand holds the Figma file's foundations under their own names, so a variable translates by name, with no mapping to maintain:

- **A colour bound to a variable**, such as `primary/500` or `navy/bg`, becomes the Brand colour of the same name, either a stop of a Brand colour group or a colour of its own. Change it in the Brand, and every import that uses it follows, and so do the library's blocks.
- **A padding or gap bound to a spacing variable**, such as `space/24` or `lg`, becomes the Brand's spacing of the same name, and **a corner bound to a radius variable**, such as `radius/10`, the Brand's radius of that name. Change it in the Brand, and every import that uses it follows. In three cases the import keeps the length Figma shows instead, each with a note in the plan:
  - a padding under a border drawn inside the box, which is the variable less the border;
  - a corner bound to a spacing variable rather than a radius one;
  - a corner larger than half its box, which Figma shows at the half.
- **A text style**, such as `h2`, becomes the Brand's text style of the same name, with its font, weight, line height, letter spacing and case. Its size can change per version, through the file's `Font Size` variable modes.
- **The `content-width` variable** becomes the Brand's **Content width**. A frame whose maximum width is bound to it stops where the library's blocks stop, and follows the Brand if you change it later.

A value that isn't bound to a variable has no Brand value to become, so the importer reports it and builds nothing. That's the case for a colour, a padding, a gap or a radius typed in by hand, and for a text without a text style. It never rounds a value to the nearest token, because a near match is still the wrong colour. What the foundations don't cover, such as sizes, opacity, blur and the length of an animation, is translated to its exact value.

[Set up once](setup.md#for-each-figma-file) explains how a file's foundations are loaded into the Brand.

## Text marks become the Brand's marks

A designer gives some words of a text their own look, such as an accent colour or a gradient, with a Figma style named `Marks/<name>`. That's a colour style for a colour or a gradient, and a text style for a font or a weight. The file's foundations bring each mark into the Brand, and the import wraps the marked words in that mark, so they look the same on the site and editors can apply the same marks to other words.

Words styled apart with no `Marks/` style stop the plan with `contract.text_run`, because the importer can't tell which look they should keep. A mark the Brand doesn't have yet stops it with `contract.text_mark`, and the fix is to export the foundations again. [Text marks](../brand/typography.md#text-marks) shows how marks work on the site.

## Buttons and links become style presets

A button inside a component is an instance of the file's Button set, and a link is an instance of its Text link set. Each set says what it is in its description, with the line `CMS: button` or `CMS: link`. Before any component that uses them is imported, the sets themselves are imported, and each `Style` option becomes a button or link style preset, such as **Button · Filled**.

In the component, each instance becomes a link field, with its label and its URL, and its element uses the style preset of the instance's `Style`. So the button's colours, padding, radius, icon and hover come from one shared style. Change **Button · Filled** in the editor, and every Filled button of every import changes with it.

That's also why an instance must keep its set's look. In a component, you can change a button's label, its size in its row and its place. A different look, such as a smaller button, is another option of the set, for example `Size=Small`. Anything else would be a look no style preset has.

An instance of a set that isn't declared a button or a link isn't a button, whatever its name. A set whose name reads like one but isn't, such as a card called "CTA card", says so with the line `CMS: container`, so it stays a card, built from its own layers. Without any of those lines, the import stops until the set says which it is.

## A frame that opens a link becomes one link

Some links are a group of layers rather than a button: a logo made of a mark and a name that links to the home page, or a card that links to its article. Give that frame the prototype **On click → Open link**, with the URL it should open. The import draws the frame as one link around everything inside it, and gives the component a link field of its own, named after the frame, such as **Brand link**. In a list of cards, each card gets its own link field, and each starts with the URL its own prototype opens.

The URL in Figma is only the preview: an editor sets the real one in the entry. While the field is empty, the frame shows as it is, without a link.

A link can't hold another link or a button, so a frame with the prototype must not hold a button, a linked text or a video's play button, and the component's own root can't have it either. For a text, use a hyperlink instead (select the text, then **Link**). A button with an **Open link** prototype stays the button it is, and its URL becomes the button's preview.

## Repeated instances become lists

When a frame holds two or more instances of one component side by side, such as three cards in a `Cards` frame, they become a list. The list is a field named after the frame, and each item gets the fields of the item component's own properties. Editors add items with the list's **New …** button, named after the item component, such as **New card**, then remove and reorder them, and the template renders each one the same way.

Because every item shares one template, every item shares one look. Cards on different options of their set, such as one on `Style=Default` and one on `Style=Featured`, can't be one list, so the importer stops and asks you to choose. You can either give the items one style, or make each card a fixed element of its own, an instance of a component of its own.

Frames that only look alike, such as `Card 1` and `Card 2` drawn as plain frames, aren't a list. They need to be instances of one component first.

Buttons repeat the same way, by their style. Two **Button · Filled** instances side by side become a list of buttons. A Filled and an Outline button side by side stay two separate buttons.

## Icons are rendered inline

An icon is an instance of a component whose description has the line `CMS: icon`. It's part of the design rather than content, so it gets no field. The site renders its SVG directly in the template, at the instance's size and in the element's colour, which comes from the colour variable of the icon's vectors. To let editors show or hide an icon, connect its visibility to a boolean property.

An icon has to be drawn in one colour, because the site renders it in its element's single colour. An icon with several colours would lose all but one, so draw it in one colour, or use an image instead.

## Headings and landmarks get their tag from the layer name

Figma has no HTML tags, so a heading declares its level in its layer name, such as `Title #h2`, or `Card title #h3` in a card. The mark is the same in every version, and it isn't part of the name editors see. An unmarked text is a paragraph. A page should have one H1, usually the hero's title, then H2 for sections and H3 inside them.

The tag only tells search engines and screen readers how the page is organised. It never changes the look. Each preset can choose another tag, and a block with a heading gets a **Title tag** field so editors can change it per page.

A module's root is always a `<div>`, because the section around it is the page's `<section>`. A global marks its landmark in its set's name instead, such as `Navigation / Header #nav` or `Footer #footer`.

## Auto layout becomes the layout

Auto layout translates directly to flexbox, with its direction, gap, padding, alignment, wrap, and each child's Fill, Hug or Fixed sizing. A few other Figma features have a direct CSS equivalent too, and translate the same way:

- a layer set to **Absolute position**, such as a background or a badge, is positioned over the flow;
- a **grid** auto layout becomes a CSS grid with the same columns;
- a **minimum or maximum width**, a **locked aspect ratio** and **Clip content** keep their meaning;
- a frame that **scrolls sideways** in the prototype scrolls sideways on the site;
- a **stroke** takes no room, as in Figma;
- a **text's box** keeps its behaviour, so a fixed box keeps its height and vertical alignment, and an auto-width text never wraps.

Sizes, positions, opacity and blur are copied at their exact values. Nothing is rounded to make it fit a scale.

## Hover becomes the hover look

A `State=Hover` variant declares how the component looks under the pointer. The importer reads the differences between the Default and Hover variants, and times them with the prototype that links them, `While hovering → Change to`, using its duration and easing.

- On the component's own set, the hover is the whole component's, so anything inside it can change when the pointer is anywhere over it.
- On an item's component set, such as a card, the hover is that card's own, so each card reacts on its own.
- On a button or a link, the hover belongs to its style preset.

A hover can change colours and opacity, show a layer, or swap a button to another `Style`, and the import then uses that style's preset while hovered. A hover doesn't change the layout, and it doesn't exist on Mobile, where there's no pointer.

## Keyboard focus comes from the library

A design doesn't draw how a component looks when a visitor reaches it with the keyboard, so the import gives it the look the library's own presets have. It's the one look an import takes that isn't in Figma.

- What the pointer changes, the keyboard changes too. A card that changes on hover changes the same way while a link inside it has focus, and a button that swaps to another style on the card's hover swaps then too. The component's own hover, which reacts to the pointer anywhere over the component, has no keyboard look.
- Links, frames that open a link, the menu button, tabs and scroll areas show the Brand's focus ring. Inside a scroll area, or on an element that reaches the edge of a frame that clips its content, the ring is drawn on the inside, where the clip doesn't cut it. An element that fills a rounded frame and draws nothing of its own takes the frame's corners, so its ring follows them. One with a fill, a border or a shadow keeps its own corners: give it the frame's radius in Figma if its ring should follow them. A button shows its style preset's ring.
- The pause and play buttons of a video, and a play button drawn over it, show the media ring instead: a black outline with a white band against it. One colour can match a frame of the video, but one of these two tones always shows. Drawn on the inside or the outside as the Brand's ring would be, it gets no `contract.ground` warning, because it shows on any colour. A play button that a button style dresses shows its style's ring.
- A link or a frame that opens a link, sitting on a photo or a video, shows the media ring too. A translucent layer between them, such as an overlay, still counts as on the photo. A button keeps its style's ring, which it draws as the media ring on a photo: the import marks the frame that draws the photo, so its buttons use their style's **Focus** › **Over an image** look. It marks it only when every button inside sits on the photo in every version. A button on a solid panel over the photo keeps its style's ring, and the panel's `Ground` mode sets its colour.
- The button and link styles `figma/styles` makes get the ring too, and the two-tone ring under **Focus** › **Over an image** for a button or link over a photo or a video, as the library's styles have them. A button style also shrinks slightly while pressed.
- The ring is your Brand's accent ink of the background tone it sits in. A frame whose `Ground` mode declares its tone gives the ring inside it that tone's accent ([Preparing](preparing.md#foundations)). When a frame paints a colour on which the ring of its tone would be hard to see, under 3:1, the plan warns `contract.ground` and names the tones whose ring would show ([Messages](messages.md)).

Each value the import adds is a decision of the plan with its rule, `keyboard.twin` or `keyboard.ring`, so you can see why it's there, and you change it in the preset editor like any other value. Don't draw a Focus variant in Figma: the import doesn't read it.

## An `Active` property becomes tabs

A component set with an `Active` property becomes tabs. Each option is a tab, and its variants differ only in which panel shows and how the selected tab looks. The tabs become one list, so editors add tabs as items. The prototype on each tab's trigger says how a tab opens. With `Mouse enter`, it opens on hover, and with `On click`, on a click. A click and the keyboard always work, whatever the prototype says.

## A `Menu` property becomes a menu on phones

A bar whose links don't fit on a phone, such as a header, declares a menu with a `Menu` property, with the options `Closed` and `Open`. In the phone version the links hide and a menu icon shows. The `Open` variant shows one more layer, `Menu panel`, with the same links. The importer makes the icon a real menu button that opens and closes the panel, fades the panel as the icon's prototype says, and keeps one set of fields for the links in the bar and in the panel.

## A `Scroll` property becomes a header that scrolls

A header, a global with the line `CMS: global`, that changes as the page scrolls declares it with a `Scroll` property, with the options `Top` and `Scrolled`. Each version's `Scrolled` variant has the same layers as its `Top` one and draws the header as it looks once the page has scrolled, such as a solid bar under a transparent header over a hero. The importer keeps the header at the top of the page and gives it that look once the page has scrolled past **Scrolled after**, 20 px by default. With the line `CMS: hide-on-scroll` in its description, it also slides out of view while the page scrolls down past **Hide on scroll after**, 80 px by default, and comes back as the page scrolls up. Both distances are options of each preset, under **Interactions** in the preset editor.

Every imported header has those options, even when its design declares no `Scroll` property: a nav is a nav, wherever it comes from. Its presets then start with no Scrolled or Hidden on scroll look, and you give it one in the preset editor, as [Make a nav stick, change and hide](../presets/editor.md#make-a-nav-stick-change-and-hide) shows.

## `CMS: overlay` lays a header over the first section

A header that sits on top of the page's first section, such as a transparent bar over a dark hero, adds the line `CMS: overlay` to its set's description, next to `CMS: global`. The import takes the header out of the page's flow: it lies at the top of the page, across its width and above it, and the first section starts under it. If the header also has a `Scroll` property, it stays at the top as the page scrolls.

When only one style of the header lies over the page, such as an **On hero** style for the home page next to a **Bar** style for the other pages, put the line in the description of one of that style's variants instead. The other styles stay in the flow.

The header's top edge is the page's top edge. If the design shows a gap between the top of the page and the bar, draw it as the header's top padding. The first section leaves room for the header in its own design, with its own top padding.

## Other variant properties become presets

Any other variant property, such as `Theme` with `Light` and `Dark`, gives one preset per option, each named after its option. Editors then pick the look per block. A variant that changes only content isn't a variant. Its content belongs in properties.

## Headers and footers become globals

A component set that every page shows says so in its description, with the line `CMS: global`. It becomes a global set instead of a block. Editors fill it in under **Globals**, and the site shows it once you choose it as the header or the footer in **Fields Library › Settings**. Its root renders as the landmark its name marks, which is `#nav`, `#footer`, or `#header` for a whole header your layout doesn't wrap.

## What isn't in Figma

A form isn't part of a design. To put a newsletter form inside an imported footer, you place it after the import. [Changing an import later](updating.md#add-a-form-inside-an-import) has the steps.
