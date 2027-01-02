# When an import stops

The importer explains itself in short messages, each with a code such as `contract.list`. When an import stops, or warns you about part of a design, look up its code below to see what it means and where it's fixed.

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft`.

## How to read a message

Every message has a severity, and the severity tells you what happens next:

- **An error** stops the import. The plan finds something it can't translate without guessing, so it builds nothing. Fix it, then import again.
- **A warning** doesn't stop it. The import goes ahead and renders that part as closely as it can, or leaves it out, and the warning says which. Read it and decide whether the difference matters.
- **A note**, `info` in the output, is for the record, such as a list the importer found or a value it copied exactly. It never needs a fix.

The `figma/plan` and `figma/import` commands print each error and warning in full, and count the notes. A message reads like this:

```text
error contract.list [pricingCard] C6 · S6: the 2 items “Pricing card” of “Cards” are on different styles (Pricing card|Style=Default, Pricing card|Style=Featured): a list's items share one style, so every item would take the first one's look.
```

After the severity and the code comes the element it's about, in brackets, as the plan's tree names it. A message about the design's rules then cites the rule and the step of [Preparing a Figma file](preparing.md#steps-and-their-names) that fixes it, here `C6 · S6`, and ends with what's wrong and, usually, what to do.

You'll meet the same messages in other places too:

- **`prepare.md`**, the checklist an import writes when its plan has errors, lists the design's missing steps in the method's order. An item marked **Check** is a warning.
- **The review board** turns the plan's errors and warnings, and what measuring finds, into problems when you run **Check automatically** or the `figma/check` command. Notes never become problems. Each problem leads with its code's explanation from this page, what's wrong and what to do, and keeps the message itself under **Details**. So do the report it copies and the comment it sends to Figma.
- **`figma/styles`** prints its own messages for a button or link set.
- **Check Figma** and the `figma/sync` command warn about sets they can't read.

A code's first word says which step found it:

- `contract` is the check of the design's rules.
- `interpret`, `translate` and `model` are the plan's steps.
- `styles` is the `figma/styles` command.
- `fidelity` and `range` come from measuring.
- `sync` comes from reading Figma's marks.

Most messages are fixed in Figma. Those that aren't name the place instead, which is the preset editor, your project's `map.json` or the Brand.

## Errors: what stops an import

### `contract.foundations`

The Brand wasn't loaded from this Figma file's foundations. Either it was loaded from none yet, or from another file. The importer reads every colour, spacing and text style through them, so it can't translate the component at all. It still checks the design and models its fields, so you see every other problem at the same time.

**Fix it in your project:** export the file's foundations and run the `figma/foundations` command, as [Importing by hand](by-hand.md#load-the-file-s-foundations-into-the-brand) explains. If the component belongs to another design system, load that system's Brand first.

### `contract.versions`

The component isn't a component set with versions the importer can read. It's an error when the root isn't a component set, when the set has no variants, no `Breakpoint` property, or no Mobile or no Desktop version.

It's a warning, and the import goes on, in two cases. Either a variant property or option still has the name Figma gave it, such as `Property 1`, or a version is drawn at a width outside the range it serves, such as a Mobile 800 px wide.

**Fix it in Figma:** add the `Breakpoint` property and the versions, draw each version within its widths, and name every property and option after what it chooses (steps S1, S9 and S10).

### `interpret.versions.no_mobile`

The component has no Mobile version. Either its `Breakpoint` property has no Mobile option, or it has a single version 768 px wide or more. The site needs to know what phones get, so a desktop-only component isn't built.

**Fix it in Figma:** add a Mobile version, duplicated from Desktop (step S9).

### `contract.tree`

A version's layers differ from the widest version's. A layer is missing, added, renamed, moved into another parent or of another kind. All the versions become one HTML tree, so they need the same layers. The message names the layer in both versions:

```text
C2 · S9: “Heading › Title” in Desktop is “Heading › Heading 1” in Mobile: rename it “Title” in Mobile.
```

**Fix it in Figma:** make every version the same tree, and hide in a version what it doesn't show instead of deleting it (steps S9 and S10).

### `contract.field`

A text that shows in the component isn't connected to a text property, or is connected to different properties in different versions, or to none in some of them. Without the connection, the importer can't tell content from a fixed label. It's also an error when a connection names a property the set doesn't define, or one of another type.

A property that no layer is connected to is only a warning, because it would make a field nobody fills.

For a text with no property, the message reads:

```text
C3 · S5: “Heading” has no text property: create one (e.g. “Heading”) and connect it.
```

**Fix it in Figma:** connect each text to its property in every version, and delete the properties nobody uses (steps S5 and S9).

### `contract.token`

A colour, a gradient stop, a padding, a gap or a corner radius isn't bound to a variable of the foundations, or is bound to a variable they don't hold. The importer translates a value only through its variable, and never rounds it to the nearest Brand value.

**Fix it in Figma:** bind the value to a variable of the file's foundations (step S2). If the variable is new, export the foundations again and run the `figma/foundations` command, then build the site.

### `contract.text_style`

A text doesn't use a text style of the foundations, so it has no Brand style to become.

**Fix it in Figma:** give the text one of the file's text styles. If the style is new, export the foundations again.

### `contract.text_run`

Part of a text changes its colour, gradient, weight, size or another font property, but doesn't say which text mark it is. A text keeps only bold, italic, links and text marks, so that part would lose its look. It's also an error when its paint style and its text style name two different marks.

**Fix it in Figma:** select that part and apply a style named `Marks/<name>`, either a paint style for its colour or gradient, a text style for its font, or both with the same name. Or give it the text's own style. Then export the foundations again. For an underlined link, that's a text style `Marks/Link` with Underline, in the text's font.

**An underlined link.** Figma underlines a link when you make it, but on your site a link in a text takes the text's own look, with no line, so its underline is a text mark too. To keep it, make a text style named `Marks/Link` in the text's font with **Underline**, its size bound to no variable so the link keeps the text's size, and apply it to the link. A link that also changes its colour takes a paint style `Marks/Link` as well. Or take the underline off.

### `contract.text_mark`

Part of a text uses a text mark, a `Marks/<name>` style, that the Brand doesn't have yet.

**Fix it:** export the foundations again and run `php craft fields-library/figma/foundations`, so the Brand gets the mark.

### `contract.button`

Something about a button or a link can't be translated. It's an error in four cases:

- **An instance changes its button's look**, such as its padding, minimum width, colours or alignment, beyond its label, its size in its row and its place. A button's look is its style preset's, so a one-off look has nowhere to go. Use another option of the set instead.
- **A button's style isn't in `map.json`**: its set hasn't been imported as style presets, or the designer added a `Style` option since. Import the set again with `figma/styles`, as [Importing by hand](by-hand.md#import-the-button-and-text-link-sets) shows.
- **An instance comes from another set with the same name** as the one `figma/styles` imported from the file, such as a copy of Button left on another page. The import finds a button's style by its set's name, so it would draw the instance with the imported set's style. Rename one of the two sets, or use an instance of the imported one.
- **A button or link set breaks its anatomy**, reported by `figma/styles`. The set has no text `Label`, or a link draws its line as anything but a full-width rectangle `Underline` right under the label, or underlines the label with a text decoration. Fix the set in Figma (step F2).

It's a warning when a plain frame, not an instance, is drawn like a button around one short text. That's a guess, because a badge can look the same. If it is a button, make it an instance of your Button set.

### `interpret.button.unmapped`

An instance's component set is named like a button or a link, such as `Nav link` or `Card / CTA`, but doesn't say what it is. Its description has none of `CMS: button`, `CMS: link`, `CMS: icon` or `CMS: container`, and `map.json` doesn't map it. Only the set's name counts, or the component's when it has no set, never the layer's own name, and the name only asks the question. Left unanswered, a menu's links would import as plain texts.

**Fix it in Figma:** if it's a button or a link, add `CMS: button` or `CMS: link` to its set's description and import the set with `figma/styles`, as [Importing by hand](by-hand.md#import-the-button-and-text-link-sets) shows. If it's an icon, add `CMS: icon`. If it's neither, such as a card, add the line `CMS: container`, so it imports as a container, built from its own layers, and the question doesn't come back (step F2). A set from a team library you can't edit is declared a container in the import's `overrides.json` instead, with the role `container` on that layer.

### `contract.list`

Something looks like a list but can't be one. Either two or more siblings with the same name, such as `Card 1` and `Card 2`, aren't instances of one component, or a list's items are instances of one set on different style options, as in the example above. A list has one template, so its items share one look.

**Fix it in Figma:** make the items instances of one item component, and give them one style. If the items are plain texts that are links or buttons, such as a menu's, make each one an instance of your Text link or Button set instead, all on one style, because only those become links. If each card is a fixed element with a look of its own, make each one an instance of a component of its own (step S6).

### `contract.layout`

A frame, component or instance with children has no auto layout, or a layer is a group. The site lays elements out the way auto layout does, so it needs auto layout to know how.

It's a warning in two other cases. One is a frame that only wraps one text and paints nothing, which the text can do without. The other is a frame or text with a maximum width, which leaves the layout fixed at some widths and the rest of a wide screen empty.

**Fix it in Figma:** give the frame auto layout, turn groups into frames, remove the wrapper, and let a column fill instead of capping it (steps S2 and S3).

### `contract.mask`

A layer is a mask. The site renders no masks, so it would show as a shape over the layers it masks.

**Fix it in Figma:** crop with a frame that clips its content, with the crop's corner radius, or bake the result into an image fill (step S2).

### `contract.icon`

An icon holds an image fill, which its SVG can't carry, so the build can't render it. It's a warning when an icon has more than one colour, because the site renders an icon in its element's single colour and the other colours would be lost.

**Fix it in Figma:** draw the icon in one colour with vectors only, flatten any image inside it into vectors, or use an image instead of an icon. For an icon from a team library, show one instance of it in a version, drawn as its component draws it.

**An icon from a team library.** Its component lives in the library's file, not yours, so the importer draws it from one of its instances in your file, which Figma draws only when it's visible. It's an error when every instance of it is hidden, because the build then has no drawing for it. It's a warning when no instance draws it as its component does, because it's turned, flipped or has a layer overridden in more than its colour: the site then draws every instance of it the way that one looks.

### `contract.menu`

A component with a `Menu` property doesn't declare its phone menu the way the importer reads it. That happens when any of these is true:

- the options aren't `Closed` then `Open`;
- the `Open` variant doesn't show exactly one extra layer, the panel;
- no icon opens it with an `On click → Change to` prototype;
- the toggle isn't an icon;
- a layer in the panel is named like one of the bar's but is something else.

It's a warning when a header has no `Menu` property but its phone version hides its links and shows another layer. That's a menu drawn without declaring it, which the import leaves out.

**Fix it in Figma:** declare the menu as step S11 describes.

### `contract.scroll`

A header with a `Scroll` property doesn't declare its scroll looks the way the importer reads them. That happens when any of these is true:

- the component isn't a header: its description has no `CMS: global` line;
- the options aren't `Top` then `Scrolled`;
- a version has no `Scrolled` variant;
- a `Scrolled` variant adds or lacks a layer of its `Top` variant.

Nothing of the scroll is imported until it's fixed.

**Fix it in Figma:** give every version a `Scrolled` variant with the same layers as its `Top` one, changing only how the header looks once the page has scrolled (its fill, its shadow), as step S12 describes.

### `contract.link`

A layer's **On click → Open link** prototype can't become a link where it is. That happens when any of these is true:

- the layer is the component's root: a section isn't a link;
- the frame holds a button, a linked text or a video's play button, or another frame that opens a link, since a link can't hold another;
- the frame is itself a video's play button.

No link is made until it's fixed.

**Fix it in Figma:** give the prototype to a frame inside the component that holds only texts, images and icons, or move the buttons and links out of the frame.

### `contract.overlay`

A set declares `CMS: overlay`, but it isn't a header or footer: its description has no `CMS: global` line. Only a global can lie over the page, so it stays in the page's flow.

**Fix it in Figma:** take the line `CMS: overlay` out, or add `CMS: global` if the section is the site's header.

### `contract.video`

A video sits inside an item of a list, such as a card of a row of cards. It is either a layer marked `#video` or a layer a **Play video** prototype plays, or the play button of a video outside the list sits inside an item. A video takes a poster, captions, **Plays as** and a YouTube or Vimeo link, which the block holds once and an item of a list doesn't. So no video is made: the layer comes in as an image and its play button as a drawing.

**Fix it in Figma:** move the video and its play button out of the list, beside it. For a video in each item, take the `#video` mark or the **Play video** prototype off: an image in an item takes a video too, which plays as a silent loop with its pause button.

### `model.handle.long`

A handle the import makes in Craft, such as a list's field or its item type, would be longer than the 64 characters Craft stores. The import makes it from the component's handle and the names of its list frames and item components, so a long name gives a long handle.

**Fix it in Figma:** give the list frame, its item component or the component a shorter name, or import the component under a shorter `--handle`.

### `translate.preset.handle`

An option of a variant property, such as `Theme=Dark`, becomes a preset whose handle is the option's name. Its name is so long that the handle would be over the 64 characters a preset handle takes.

**Fix it in Figma:** give the variant's options shorter names.

### `interpret.versions.none`

The component set you imported holds no component, so there is no version to read and nothing to build.

**Fix it in Figma:** add the set's variants, or point the import at a component.

### `translate.vocabulary.missing`

The site's style registry has no lengths for a setting the importer measures in. The plugin's own registry always has them, so you'd only see this on a site that replaced it. Report it to the plugin's makers.

### Errors about your site's content model

These are about your site, not the design, so they have no code. The plan prints each as `error content model: …`, and the build refuses with it and writes nothing.

- **`<what> <handle> exists and is not this package's (uid …).`** Your site already has a field, an entry type or a global set under a handle the import makes, and it isn't the import's. The message ends with the command that pulls the component again under another handle.
- **`content is stored in what this rebuild takes off the block, or moves to another kind of field (…).`** The rebuild would take a field off the block, or make it another kind of field, while the pages in the brackets hold content in it. Keep those layers in Figma and hide them in a preset instead, or move the content first.

## Warnings about the design's rules

These come from the same check as the errors above, but the import goes on. The `prepare.md` file lists them as **Check** items.

| Code | What it means | What to do in Figma |
|---|---|---|
| `contract.box` | A layer sticks out past its parent's padding while the parent neither clips nor scrolls, or an item set to Absolute position in a centred row sits off the row's centre line. The site renders Figma's boxes faithfully, so measuring can't see it. | Fit the layer within the padding, or centre it on the row's line (step S2). |
| `contract.content_width` | No frame of the widest version has its maximum width bound to `content-width`, so the content keeps growing on wide screens. Or the capped frame is placed so the content still doesn't line up, for example inside a frame with side padding. | Put the content in a centred `Container` capped at `content-width`, with the page margin as its side padding (step S2). |
| `contract.ground` | A frame paints a solid colour on which the keyboard focus ring can't be seen: the ring is the accent ink of the frame's tone, and it reads under 3:1 there. The message names the colour, the ring and the tones whose ring would read on it. Images, translucent fills and what lies under a header laid over the page are measured later, from the render. | Set the frame's «Ground» mode to the tone of its fill, such as Dark for a dark band, in every version (step S2). Its texts can then bind to the Ground inks and follow the tone. |
| `contract.hover` | A hover variant has no prototype from its Default into it, so the site doesn't know how to time the change and uses the Brand's **Fast** duration and **Ease out** curve. | Give the Default a `While hovering → Change to` prototype into its hover, with the animation it should have (step S8). |
| `contract.style_name` | A style option of the set, such as `Style=Bar`, is none of the usual names, and it becomes its preset's name in the Control Panel. This is a note: the import goes on. | Name the option after the look it gives: `Transparent` or `Solid`, `Light`, `Dark` or `Brand`, `Default` or `Featured`, `Compact` or `Spacious`, `Left`, `Centered` or `Right`. Renaming it keeps its preset, so what uses it keeps it. |
| `contract.landmark` | A header's or footer's set name marks no landmark, so its root is a `<div>`. Or a module's set name, or a layer, carries a landmark mark it can't use. | Mark a global's set name `#nav`, `#header` or `#footer`, and remove the mark elsewhere (steps S1 and S4). |
| `contract.scale` | A text that scales with its parent sits in a parent with side padding or without a locked ratio, so it drifts off the content between the design widths. | Put the text alone in a frame without padding, its ratio locked (step S7). |
| `contract.text_size` | A text style's size has no value in the `Font Size` mode of the text's version, or the text's own size differs from its style's. | Use the style's size and the version's mode, and give the size variable a value in every mode. |

## Warnings and notes from the plan

### Versions

| Code | What it means | What to do |
|---|---|---|
| `interpret.versions.ambiguous` | Two `Breakpoint` options name one breakpoint, such as Mobile and Phone, or two properties both name the versions. The first one is read. | Keep one option per breakpoint and one property for the versions. |
| `interpret.versions.unknown` | A `Breakpoint` option names no breakpoint the importer knows, so its variant is left out. | Rename the option, or map its name in `map.json` (see [Importing by hand](by-hand.md#version-names)). |
| `interpret.versions.connection` | A layer's visibility, instance swap or switch is connected differently in different versions. | Connect the layer the same way in every version. |
| `interpret.versions.role` | A layer is a different kind of layer in different versions, such as a text in one and a frame in another. It takes the widest version's kind. | Use the same kind of layer in every version. |
| `interpret.versions.text` | A text, or a button's label, has different characters, or different bold, italic or links, in different versions. The widest version's becomes the sample. | Connect the text to its property, so every version shows the same field. |
| `interpret.variants.ignored` | A note that the set has state variants other than the default and `Hover`, which nothing imports. | Nothing. |

### Layers and layout

| Code | What it means | What to do |
|---|---|---|
| `interpret.layer.collision` | A layer's name reads as another layer's rank, such as `Card#1` next to two `Card`, so it's left out. | Rename it. |
| `interpret.layer.skewed` | A layer is skewed, which the site doesn't support, so it renders unskewed. | Remove the skew, or bake it into an image. |
| `interpret.layer.unsupported` | A loose vector, line, star, polygon or boolean shape, outside an icon, which the site doesn't render. | Make it an icon component, an image, or remove it. |
| `interpret.layout.absolute` | A layer is set to Absolute position in some versions only, so it stays in the flow. | Make it absolute in every version, or in none. |
| `interpret.layer.hidden` | A note that a layer is hidden in a version with no switch to show it, so that version has no such element. | Nothing. |
| `interpret.layer.dropped` | A note that your `overrides.json` leaves the layer out. | Nothing. |
| `interpret.override.role` | Your `overrides.json` gives a layer the role `button` or `icon`, which only an instance of a component can take, so the import ignores it and reads the layer as it is. | Give the role to an instance of your button set or icon component, or take it out of `overrides.json`. |
| `interpret.image.shape` | A vector, star, polygon, line or boolean shape is filled with an image. The site shows an image in a box, so it renders rectangular, without the shape's outline. | Put the image in a rectangle or an ellipse, cropped by a frame that clips, or bake the shape into the image. |
| `interpret.layout.none` | A note that a container has no auto layout in a version. `contract.layout` asks for it. | Give it auto layout. |
| `interpret.heading.none` | A note that no text is marked as a heading, so every text is a paragraph. | Mark the heading's layer, such as `Title #h2`, if the section has one. |
| `interpret.media.undeclared` | A layer is named like an image or a video, such as `Video placeholder`, but it's a drawing, with no image or video fill, so it imports as that drawing and an editor can't put media there. | If an editor should change it, give the layer an image fill, either the poster or a sample. It then imports as a media field that takes an image or a video. If it's only a drawing, leave it. |
| `interpret.link.role` | A text, an image, an icon or a shape has an **Open link** prototype, but only a frame or a button opens a link, so it imports as it is, without the link. | For a text, add a hyperlink instead. For anything else, put it in a frame and give the frame the prototype. |
| `interpret.video.target` | A layer's **Play video** prototype points at a layer that isn't in this component or has no image or video fill, so no video is made and the control imports as a drawing. | Point the prototype at the video's layer, or give that layer an image fill, its poster. |
| `interpret.video.no_fill` | A layer is marked `#video` but has no image or video fill, so no video is made. | Give the layer an image fill (its poster) or a video fill, or take the mark out. |

### Texts

| Code | What it means | What to do |
|---|---|---|
| `interpret.text.stale` | Figma laid out a text with an old version of its style, so its box doesn't hold its lines, and the render differs from Figma's picture. | Have Figma lay the text out again, by editing it or reapplying its style, then import again. |
| `interpret.text.unsupported` | A text style sets paragraph spacing, indent, list spacing, truncation, leading trim, hanging punctuation, OpenType features or a decoration's own style, which the site has no setting for. | Make the spacing with the layout instead, such as a gap between texts, or keep the default. |

### Buttons and lists

| Code | What it means | What to do |
|---|---|---|
| `interpret.button.internals` | A button instance changes what's inside it, with a second text, its icon hidden, or another icon. | Use an option of the button set that shows it that way. |
| `interpret.button.variant_per_version` | A button is on another style in some versions, such as Small on phones. An element takes one style preset. | Keep the button on one style in every version, or make one button per version, each hidden where it doesn't show. |
| `interpret.list.item_look` | Some items of a list look different from the first, such as a colour override or a button on another style. A list renders every item with one look. | Give the items one look, or make each fixed element an instance of a component of its own. |
| `interpret.list.item_icon` | The items of a list show different icons, and no field chooses the icon, so every item renders the first one's. | Use one icon in every item, or make each item a component of its own. |
| `interpret.list.versions` | An item of a list is missing from some version. | Keep every item in every version, hidden where it doesn't show. |
| `interpret.list.found` | A note that a run of instances became a list. | Nothing. |
| `interpret.list.differs` | Instances of one component sit side by side, but one has a layer the others don't, or names it otherwise, so they don't become a list and each imports as an element of its own. The message names the layer. | Give every item the same layers, hiding in an item what it doesn't show. If each is a fixed element, make each one an instance of a component of its own. |

### Hover, tabs and menus

| Code | What it means | What to do |
|---|---|---|
| `interpret.hover.appears` | A layer only the hover shows sits inside a layer the version lacks, or only a card's hover has it, so it's left out. | Add the parent to the version, hidden. |
| `interpret.look.geometry` | A hover, a card's hover or the active tab changes a size, a position, a padding, a gap, the layout or a text. A look changes only colours, type, effects and variants. | Change only what a look can change. |
| `interpret.tabs.activation` | The tabs' triggers have no prototype, so they open on a click. | Give each trigger a `Mouse enter` or `On click → Change to` its tab's variant. |
| `interpret.tabs.panel` | A layer shows in more than one tab, so it becomes the first tab's panel. | Show each panel in one tab only. |
| `interpret.tabs.shared` | A layer every tab shows changes between tabs, so every tab shows the first tab's. | Put what changes per tab in each tab's own panel. |
| `interpret.tabs.trigger` | An instance changes variant in some tabs, but not only in its own tab's, so it isn't a trigger. | Give each trigger its selected look in its own tab only. |
| `interpret.menu.look` | The menu's `Open` variant changes the bar besides the panel and the icon. The site renders the bar as it is closed. | Change only the panel and the icon in the `Open` variant. |
| `interpret.scroll.look` | The header's `Scrolled` variant changes a layer inside it, such as a link's colour. The site changes the header itself once the page scrolls, and those layers stay as at the top. | Change only the header itself in the `Scrolled` variant: its fill or its shadow. |
| `interpret.menu.row` | A link in the phone menu is only as wide as its text, or the menu leaves a gap between two links. A tap beside the text or between two rows opens nothing. | Set the layers the message names, such as `Links` and each link, to Fill width, set the gap between links to 0, and give each link a Fixed height, its line plus the gap (44 px for a 24 px line and a 20 px gap). |
| `interpret.menu.transition` | The menu icon's prototype opens and closes the menu with different animations. The panel fades both ways with the opening's. | Give both prototype changes the same animation. |

### Fields

| Code | What it means | What to do |
|---|---|---|
| `model.field.swap` | A layer is connected to an instance-swap property, which no field can hold, so every block renders the design's instance. | Make each choice a variant, or a layer of its own shown by a switch. |
| `model.image.versions` | An image layer shows a different image in different versions, but its field holds one. | Use the same image in every version, or crop it with a clipping frame. |
| `model.list.empty` | A list's items have no text, button or image, so editors can only choose how many there are. | Give the item component its properties. |
| `model.props.none` | The component has no text, button or image, so its blocks have no content fields. | Nothing, if that's intended; otherwise connect its texts to properties. |
| `model.form.node` | The place you gave a form, with `figma/form` or the preset editor, isn't an element that holds others outside every list, so the component gets no form. | Run `figma/form` with another element, as [Changing an import later](updating.md#add-a-form-inside-an-import) describes. |
| `model.image.sample` | A note that an image field shows the design's picture as its sample. | Nothing. |

### Fills, strokes and effects

| Code | What it means | What to do |
|---|---|---|
| `translate.blend.unsupported` | A layer, fill, stroke or shadow uses a blend mode, which the site renders as normal. | Bake the blend into an image, or drop it. |
| `translate.color.mode` | Figma shows a colour other than its variable's value in the foundations, because the layer is in another mode of the colour collection, or the foundations are older than the file. The site renders the Brand's value. | Use the collection's default mode, or export the foundations again. For a dark band, set the frame's «Ground» mode and bind its texts to the Ground inks instead, which follow the tone. |
| `translate.effect.glass` | A note that a layer has Figma's Glass. The site draws its lit edge, a thin white line brightest at the top left, but not its frost or the way it bends what is behind it. | Nothing, or bake the look into an image where the frost matters. |
| `translate.effect.unsupported` | A progressive blur, which the site renders uniform, a second blur of one kind, an effect such as noise or texture, or Glass on a text. | Use one uniform blur. |
| `translate.fill.gradient` | A gradient the site can't render, such as a diamond gradient or a turned radial one, is left out. | Use a linear, radial or angular gradient. |
| `translate.fill.over_image` | A colour or gradient is painted over an image layer's image, in the same layer. | Draw the overlay as a layer of its own over the image. |
| `translate.fill.over_media` | A colour or gradient is painted over a frame's background image, in the same frame. | Draw the overlay as a layer of its own over the image. |
| `translate.fill.unsupported` | A fill the element can't take, which is a second image fill, a translucent image over another fill, or a translucent colour as an element's whole background. | Put the image in an image layer, or draw the tint as a shape. |
| `translate.ground.versions` | A frame sets its «Ground» mode in some versions only, or a different one per version. A background tone holds at every width, so the site uses the widest version's. | Set the same mode in every version. |
| `translate.image.crop` | An image fill is cropped, tiled, rotated or filtered in Figma. On the site it covers its box, centred. | Crop the image itself, or with a clipping frame, and bake filters into it. |
| `translate.stroke.dashes` | A dashed stroke becomes a dashed border, whose dashes the browser renders at its own length. | Nothing, or use a solid stroke. |
| `translate.stroke.layers` | A layer has several strokes, and an element has one border, so it uses the top one. | Keep one stroke. |
| `translate.stroke.opacity` | A stroke's colour is translucent, and borders take opaque colours. | Bind an opaque colour. |
| `translate.stroke.paint` | A stroke is painted with a gradient or an image. | Use a solid stroke. |
| `translate.stroke.text` | A text has a stroke around its letters, which the site doesn't render. | Remove the stroke. |
| `translate.shadow.text` | A text has a shadow, which would be rendered around its box, not its letters. | Remove the shadow. |
| `translate.rotate.unsupported` | A layer is turned at an angle the site doesn't render, so it renders upright. | Remove the turn, or bake it into an image or icon. |
| `translate.text.case` | A text without a text style is set in a case the site lacks, such as small capitals. | Give it a text style with that case. |
| `translate.text.token` | A text's size, line height or letter spacing at one breakpoint is a value none of the Brand's text styles has, so its text style's own value applies there. | Load the file's foundations into the Brand again, then import it again. |
| `translate.text.decoration` | A text is struck through, which the site doesn't render. | Remove the strikethrough. |
| `translate.text.fill` | A text is painted with a gradient or an image. | Bind a solid colour. |
| `translate.text.fills` | A text has several fills, and a text has one colour, so it uses the top one. | Keep one fill. |
| `translate.fill.gradient_stretched` | A note that an angular gradient sits in a box that isn't square, so its colours blend by angle. | Nothing. |
| `translate.stroke.align` | A note that a stroke is centred or outside, and the site renders it inside the box. | Nothing, or an inside stroke. |
| `translate.stroke.overlap` | A note that a stroke is wider than the padding on its side, so the content sits further in than in Figma. | Nothing, or a padding at least as wide as the stroke. |
| `translate.spacing.inset` | A note that a padding is its spacing variable less the border drawn inside the box, so it's copied as that length and doesn't follow your Brand's spacing. | Nothing, or turn on the frame's **Include stroke in layout** (Figma then lays the content out inside the border, so bind the padding to the space you want there), and the padding follows the Brand. |
| `translate.radius.spacing` | A note that a corner is bound to a spacing variable instead of a radius one, so it's copied as its length and doesn't follow your Brand's radius. | Bind the corner to a radius variable. |
| `translate.radius.clamped` | A note that a corner's radius is more than half the box, which Figma shows at the half, so it's copied as that length and doesn't follow your Brand's radius. | Nothing, or a radius at most half the box. |
| `translate.value.exact` | A note that a length matches no step of the scale, so it's copied at its exact value. | Nothing. |

### Layout values

| Code | What it means | What to do |
|---|---|---|
| `translate.gap.negative` | A negative gap other than −1 px, which the site uses for shared borders. | Use −1 px for shared borders, or a gap of 0 or more. |
| `translate.grid.align` | A grid child sits at the end of its cell, which the site places at the start. | Place it at the start or the centre. |
| `translate.grid.columns` | A grid has a number of columns the site doesn't offer, so it keeps one column. | Use a column count the editor offers. |
| `translate.grid.placement` | A grid places a child in a given cell, or spans it over several. The site places children in order, one per cell. | Let the grid place its children in order. |
| `translate.grid.tracks` | A grid's columns aren't equal, or its rows don't hug their content. | Use equal columns and rows that hug. |
| `translate.layout.align_content` | A wrapping layout spreads its lines across its height, which the site stacks at the start. | Pack the lines at the start. |
| `translate.layout.baseline` | An auto layout aligns its children by their baseline. | Align them at the start, centre or end. |
| `translate.order.many` | A version reorders more siblings than the site can order. | Reorder fewer siblings per version, or group them. |
| `translate.overflow.vertical` | A frame scrolls vertically, which the site can't set per screen size. | Scroll sideways, or not at all. |
| `translate.overflow.clipped_row` | A flex row that doesn't wrap or scroll has children wider than its inner width inside a frame with Clip content, so they are cut off. | Enable horizontal scrolling, wrap the row, or let its children fill. |
| `translate.scroll.padding` | The header's `Scrolled` variant changes its padding other than a smaller top, such as its bottom or its sides. The site only moves the header up by the space it sheds above the bar, so the rest stays as at the top. | Change only the top padding in the `Scrolled` variant, to shed the space above the bar. |
| `translate.image.stretch` | An image is stretched between insets, such as 10 px from each side of its card. An image keeps its own size between insets, so the site draws it over its parent's whole width or height, without the insets. | Make the image its frame's own image fill, the frame's background, and let the frame's padding keep the content inset. |
| `translate.place.center` | A layer with a Center constraint sits off its parent's centre in Figma. The site centres it exactly, so it renders off by the amount the message gives. | Centre the layer in its parent, or give it the constraint that keeps its place, such as Left or Right. |
| `translate.responsive.fixed_group` | A setting that can't change per screen size has different values per version, so it keeps the Mobile one. | Keep that value the same in every version. |
| `translate.responsive.no_reset` | A setting is set on a smaller screen but not on a larger one, and has no neutral value to go back to, so the larger screen keeps it. | Check the render at that size, and set the value there in the preset editor. |

### Hover and presets

| Code | What it means | What to do |
|---|---|---|
| `translate.hover.style` | A hover swaps a button to a style that isn't in `map.json`, or a button's own hover or an active tab swaps its style, where a button keeps one. | Import the style's set with `figma/styles`, or drop the swap. |
| `translate.hover.unsupported` | A hover changes a setting that can't change on hover. | Change only colours, opacity and effects on hover. |
| `translate.preset.extra` | A layer exists only in one option of another variant property, such as `Theme=Dark`, and a preset can't add an element. | Add the layer to the default variant, hidden there. |
| `translate.preset.missing` | A note that an element of the default variant is missing from another option, so that option's preset hides it. | Nothing. |

### Only with another style registry

The plugin's registry takes exact values, so these appear only on a site that replaced it. If you see one, tell the plugin's makers.

| Code | What it means |
|---|---|
| `translate.length.far` | A length has no step of the registry close enough. |
| `translate.stroke.width` | A stroke's width has no step of the registry, so it uses the nearest. |
| `translate.shadow.far` | The nearest shadow of the registry is far from Figma's. |
| `translate.shadow.unsupported` | The registry has no shadow of that kind at all. |
| `translate.shadow.color` | A note that the registry's shadows are black, and this one isn't. |
| `translate.shadow.extra` | A note that the layer has several shadows, and only the first is kept. |

## Messages about button and link sets

The `figma/styles` command gives these when it turns a Button or Text link set into style presets. Its errors are `contract.button`, above.

| Code | What it means | What to do |
|---|---|---|
| `styles.layer.dropped` | A layer of the set isn't part of a button's anatomy, which is the `Label`, a link's `Underline` and an icon, so it's left out. | Keep the set to those layers. |
| `styles.layout.unsupported` | The set aligns its content differently per version, or stacks its label and icon in a column. A button renders as one row with one alignment. | Align the content one way, in a row. |
| `styles.icon.hover` | The icon changes on hover in some other way than a Smart animate move of its layers, so it keeps its resting look. | Make the hover a Smart animate move, or set the icon's hover in the preset editor. |
| `styles.icon.missing` | The set's icon has no drawing in its working folder, because it was pulled before icons were kept, so the style hides it. | Pull the set again. |
| `styles.label.hidden` | A note that the style is an icon only, such as a GitHub link: its `Label` is hidden in Figma. The style draws the label at size 0 with no gap, so the link keeps its name for screen readers. | Nothing. |
| `styles.group.dropped` | A note that the label or the underline uses a setting a style has no place for, so it's left out. | Nothing. |
| `styles.set.duplicate` | An error: another set with the same name in this Figma file was imported already. The import keys a set's styles by its name, so this set would replace that one's styles, or drop the ones it doesn't have. | Rename one of the two sets in Figma, then pull and import it again. |

## Problems from measuring

The `figma-verify` tool writes these, and **Check automatically** or the `figma/check` command puts them on the review board. Unless the message points at the design, they're usually fixed in the import's preset, in the preset editor.

| Code | What it means |
|---|---|
| `fidelity.box.off` | An element's box is more than the tolerance away from its Figma box at a breakpoint. The message gives how far, and which side moved. |
| `fidelity.box.missing` | An element doesn't render at a breakpoint where Figma has it. |
| `fidelity.box.shown` | An element renders at a breakpoint where Figma has no layer. |
| `fidelity.visibility.off` | An element is hidden where Figma shows it, or shown where Figma hides it. |
| `fidelity.color.off` | A text's colour or a background colour differs from Figma's. |
| `fidelity.type.off` | A text's size, weight, line height or letter spacing differs from Figma's. |
| `fidelity.stroke.off` | A stroke's widths or colour differ from Figma's. |
| `fidelity.radius.off` | The corner radius differs from Figma's. |
| `fidelity.shadow.off` | The shadows differ from Figma's. |
| `range.overflow` | At a width between two versions, the page scrolls sideways. |
| `range.escape` | At a width between two versions, an element leaves its parent. |
| `range.collision` | At a width between two versions, two elements run into each other. |
| `range.detach` | At a width between two versions, an element Figma sets to fill its column no longer fills it. |
| `focus.ring.off` | An element's keyboard focus ring isn't your Brand's: its style, width, offset or colour differs, or its corners don't follow the rounded box it fills. The message names each one, with what it should be. |
| `focus.cut` | A box that clips what it holds, or the side of the screen, cuts off part of an element's keyboard focus ring. The message says by how much, and what cuts it. |
| `focus.contrast` | An element's keyboard focus ring can't be seen on what it sits on: along too much of a side, it reads under 3:1 against the colours under it and beside it. The message gives the share of each side that reads 3:1, where 90 % is needed, and names what the ring sits on. |

A `range` problem is usually the design's, such as a fixed width left in a version, or a padding that reserves space it doesn't need. Fix it in Figma and import again.

A `focus` problem is never the design's: a Figma design draws no keyboard focus, and the import gives each element your Brand's ring. An import made before it did has no ring, so import it again. A button's or a link's ring is its style preset's. Run the `figma/keyboard-looks` command, which gives the imported button and link styles the ring they lack and keeps your edits ([Give older button and link styles the keyboard focus](updating.md#give-older-button-and-link-styles-the-keyboard-focus)), or fix it in that button or link style. Any other element's ring is fixed in the import's preset. In the preset editor, open the element's **Focus** › **This element** and give it the Brand's **Outline style**, **Outline width**, **Outline offset** and **Outline color**. Move a ring that's cut off inside the box with **Outline offset**. A media ring, the black outline with its white band, moves inside with **Outline offset** Inside 2px and a **Shadow** of `inset_0px_0px_0px_4px_#ffffff`; on a play button the import draws inside, `figma/keyboard-looks` moves it for you. An element that fills a rounded box takes that box's **Border radius**. See [Keyboard focus](../presets/hover.md#keyboard-focus).

A `focus.contrast` problem comes only from the `figma-verify` tool, which photographs each ring with the element focused and at rest. **Check automatically** can't photograph its preview, so it never finds or resolves one. Its fix depends on what the ring sits on:

- **A fill.** Your Brand's ring is drawn in the accent ink of the background tone it sits on, which is the page's unless a box declares another. Give the box that paints the fill the tone of that fill: in the preset editor, its **Background** › **Background tone**, such as **Dark** for a navy band. The ring, and every ink inside the box, then take that tone's colours.
- **An image, a video or a drawing.** No single colour can be seen everywhere on a photo. Give the element a ring of two tones at least 9:1 apart, such as white around near-black, or one drawn on the element's own fill, under its **Focus** › **This element**.
- **The page.** Give the ring a colour that can be seen on the page, under the element's **Focus** › **This element**.

## Messages from Check Figma

**Check Figma** on the Imports pages, and the `figma/sync` command, read which sets are marked Ready for dev. They warn about sets they can't read:

| Code | What it means | What to do in Figma |
|---|---|---|
| `sync.set.nested` | The set sits inside a frame, where Figma can't mark it Ready for dev. | Move it onto its page, or into a Figma Section. |
| `sync.set.section_marked` | The set's Section is marked Ready for dev, but the set itself isn't. The board reads the set's own mark. | Mark the set. |
| `sync.set.unlisted` | An imported set sits deeper than a page or a Section's direct child, so its status is unknown. | Move it onto its page, or directly into a Section. |
| `sync.set.missing` | The file has no layer with the set's id any more, because it was deleted or moved to another file. | Restore the set, or remove the import. |
| `sync.set.too_large` | Figma's answer for this set and the others asked with it (eight at most) is larger than a sync reads at once (8 MiB), so their fingerprints weren't read this time and each keeps its last one. | Split the largest of these sets into smaller ones. |
| `sync.status.unknown` | Figma gives the set a Dev Mode status the board doesn't know. | Tell the plugin's makers. |

## The doctor's checks

The `figma/doctor` command checks the project rather than a design, so its lines have names instead of codes. Each one that isn't `ok` comes with the commands that fix it.

| Check | What it needs |
|---|---|
| **Figma token** | `FIGMA_TOKEN` in `.env`, and, given a URL, a token that can open that file. |
| **Brand foundations** | A Brand loaded from the file's foundations, as [Importing by hand](by-hand.md#load-the-file-s-foundations-into-the-brand) shows. |
| **Button and link styles** | The file's Button and Text link sets imported as style presets. A set styled with `figma/styles` but never imported is named, because a component that uses it draws the default style. It's a warning, since a component without buttons doesn't need them. |
| **Admin changes** | The `allowAdminChanges` setting on, as in development, because an install writes Project Config. |
| **Folders** | Somewhere to write `fields-library/components/` and `migrations/`. A new site has neither folder, and that's fine, because the importer creates them when it first writes. The doctor only reports a folder it can't write or create. |
| **Import line** | The review board's tables, which the plugin's migrations create. |
| **Site CSS** | The site's generated CSS files, written and built with `npm run build`. |
| **Verify** | Node.js 20 or later and the site's Tailwind, so `figma-verify` can render. |
