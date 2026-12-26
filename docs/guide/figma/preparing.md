# Preparing a Figma file

A Figma file imports cleanly when it declares everything the site needs. It says which texts are content, which values come from the Brand, what repeats, and what changes on phones. When a design leaves one of these unsaid, the importer reports it and builds nothing, so it pays to build the file this way from the start. The method is written for designers and the developers who work with them, and each rule comes with the reason it exists.

## Ask Claude Code to prepare it

You don't have to apply this method by hand. Claude Code's `figma-prepare` skill works in the Figma file through Figma's MCP server. It merges near-identical components, adds the properties, binds raw colours, spacing and type to variables and text styles, designs missing Mobile, Tablet or Laptop versions, makes Desktop fluid, and checks every version across its range. Ask it:

```prompt
Prepare this Figma file for the importer: <figma link>
```

It follows strict rules, because it changes design files:

- **It works in six pages of its own,** the same in every file. It renames the original page `<Context> / Archive` and never touches it again, and builds the prepared components on new pages beside it.
- **It writes only to a file you've allowed,** such as a copy of the design. In your real project file, it lists the changes it means to make and asks you to confirm them first.
- **It confirms the scope first.** When what you asked for and what the file holds don't match, such as a section you named that isn't there, it stops and asks instead of inventing it.
- **It keeps the design's intent.** What looks like a mistake is reported, not changed, and copy, placeholders and typos are left to the designer.
- **It proves its work with pixel comparisons,** not a glance. They show that Desktop renders as it did before, and that each version holds across its widths.
- **It ends with four lists:** what changed, what isn't met and why, the decisions it leaves to you, and its notes to the designer, where the design's motion or type differs from the plugin's defaults.

The rest of this page is the method it follows, so a designer can apply it too, and anyone can see why each rule exists.

## The principle

Everything the site needs is declared with features Figma already has. They're component properties, variants, variables, text styles, instances and auto layout. The importer checks those declarations and translates them as they are. It never guesses from a layer's name, shape or position, so anything a design leaves undeclared is reported, and not built.

That's why a design can look perfect in Figma and still not import. A text typed straight into a layer looks the same as one connected to a property, but only the connected one tells the importer "editors change this". Preparing a file is mostly about making those intentions explicit.

When something is missing, the importer's message names the layer, the rule it breaks and the step of this page that fixes it:

```text
C3 · S5: “Heading” has no text property: create one (e.g. “Heading”) and connect it.
```

`C3` is the rule and `S5` is the step below that fixes it. [Steps and their names](#steps-and-their-names) lists every step with its name. [When an import stops](messages.md) explains every message.

## Versions and widths

Each section is one component set, with a variant property `Breakpoint` whose options are its versions. Each version is designed at one width but serves a range of widths:

| Version | Designed at | Serves |
|---|---|---|
| Mobile (required) | 390 px | 360–767 px, and up to 1023 px when there's no Tablet |
| Tablet (optional) | 768 px | 768–1023 px |
| Laptop (optional) | 1024 px | 1024–1279 px, and Desktop then serves from 1280 px |
| Desktop (required) | 1440 px | From 1024 px, or from 1280 px when there's a Laptop |

So a version isn't a picture at one width. It has to hold across its whole range. Mobile has to work from 360 px, and Desktop from 1024 px. Add a Tablet only where Mobile looks weak at 1023 px, and a Laptop only where Desktop can't hold at 1024 px without changing its 1440 px design. If your versions have other names, a developer maps them for the importer once.

**Every version has the same layers.** On the site, a component is a single piece of HTML. CSS can restyle that HTML for each screen size, but it can't move an element into a different parent. So if Mobile puts a button inside a card and Desktop puts it below the card, no single HTML tree can render both. Between versions you can change:

- the auto layout's direction, gap, padding, alignment, sizing and wrap;
- sizes, fills and the text style;
- visibility, by hiding a layer a version doesn't show, never deleting it.

You can't rename a layer, move it into another parent, add or delete it in one version only, or turn an instance into a frame. The importer matches the versions layer by layer, and each of those changes breaks the match.

## The file

Organise the file into these pages, in this order, where `<Context>` is the project's short name, such as `Web`:

- `<Context> / Archive`, the original, renamed and never touched again;
- `<Context> / Foundations`;
- `<Context> / Base`;
- `<Context> / Items`;
- `<Context> / Sections`;
- `<Context> / QA`.

Add a `<Context> / Pages` page only when the file truly composes several full-page layouts. The sections you import live in `<Context> / Sections`. Each one is imported together with the components it uses, so the base components and items it relies on must be in the same file.

## Foundations

The site's Brand holds the file's variables and text styles under their own names, so they need no mapping. That only works if every value in the design is bound to one. Set them up once per brand:

- **Colours** are colour variables, in a collection `Color`. Bind every fill, stroke and text colour to one, and every visible stop of a gradient. A stop at 0 opacity needs none. A shadow's colour can stay unbound. Figma would give a bound shadow the variable's opacity, so a translucent shadow keeps its own colour.
- **Spacing** is number variables in a collection `Spacing`, on the 4 px grid, such as `space/16`. Bind every padding and gap. A 0 needs none. If you need a step that's missing, create it rather than rounding to a neighbour, because the importer doesn't round either. Don't name one with a bare number (`24`), `px`, `auto`, `section`, `26px` or `base`. The controls already use those names for values of their own, so they're refused when the file is loaded.
- **The content width** is one number variable, `content-width`, in `Spacing` and scoped to Width and height. It's usually 1280, unless your brand has another, and it sets how wide a section's content can grow. The importer copies it to the Brand's **Content width**, so imported sections stop exactly where the library's blocks stop.
- **Radius** is number variables in a collection `Radius`, scoped to Corner radius alone, so the importer can tell them from spacing. Bind every rounded corner.
- **Type** comes from text styles, and every text uses one. Bind each style's size to a variable of a `Font Size` collection with Desktop, Tablet and Mobile modes, and set each version's mode on its variant (`Font Size: Mobile`). That's how one style gets a size per version. Headings usually step down on smaller screens, and body text keeps its size. A line height or letter spacing that changes between versions is a variable of the same collection, `Line Height/<style>` or `Letter Spacing/<style>`.
- **Letter case** belongs to the text style. Setting it on a single text detaches that text from its style.
- **Text marks** are words in a text that get a look of their own, such as an accent colour, a gradient or a lighter weight. Each is a style named `Marks/<name>`, a paint style for its colour or gradient (its colours bound to the colour variables) and, when its font changes, a text style of the same name. Apply it to those words. The Brand gets one mark per name, and editors give it to other words with the **Styles** menu. An underlined link inside a text keeps its line the same way: a text style `Marks/Link` with Underline, in the text's font.
- **Background tones** are a collection `Ground`. Its modes are your Brand's tones, `Page`, `Tinted`, `Dark` and `Brand`, and its colour variables are the inks a tone gives texts and icons, named after them: `ink-strong`, `ink`, `ink-body`, `ink-soft`, `ink-muted`, `ink-accent`, `ink-accent-strong`, `ink-surface` and `ink-surface-accent`. A frame that paints its own fill, such as a dark band or a navy bar, sets its `Ground` mode to its tone in every version, and its texts and icons bind to the inks, so they take that tone's colours in Figma as they do on the site. The site gives the frame that tone, and the keyboard focus ring inside it the tone's accent, which stays visible on the fill. Claude Code builds the collection from your Brand. Don't switch the `Color` collection's mode for a dark band: the site reads only its default mode.

For a new file, these names translate most directly:

| In Figma | Names |
|---|---|
| Colours | `primary/50` … `primary/900`, `secondary/…`, `neutral/…`, `white`, `black` |
| Spacing | `xs`, `sm`, `md`, `lg`, `xl`, `2xl`, and `space/<px>` |
| Content width | `content-width` |
| Radius | `none`, `sm`, `md`, `lg`, `full`, or `radius/<px>` |
| Text styles | `display`, `h1`, `h2`, `h3`, `body-lg`, `body-md`, `body-sm`, `caption` |
| Background tones | a collection `Ground`: modes `Page`, `Tinted`, `Dark`, `Brand`; colours `ink-strong` … `ink-surface-accent` |

Claude Code then exports the foundations and loads them into the Brand, a step [Set up once](setup.md#for-each-figma-file) describes.

## Base components: buttons, links and icons

Buttons and links get their look from style presets that every component shares, so they're built once, as base components, before any section uses them.

- **Button and Text link** are each a component set with a `Style` property, with one option per look (Primary, Secondary, Outline…), and a `State` property (Default, Hover). The set's description holds the line `CMS: button` or `CMS: link`. Only instances of a set that says so become buttons or links. A card that happens to be called "CTA" is a card, and its set says so with the line `CMS: container`. A set with a name like a button's and no such line stops the import.
- **The label** is a text layer named `Label`, connected to the text property `Label`. Padding, gap and radius come from variables, and the label from a text style.
- **A link's underline** is a rectangle named `Underline`, right under `Label` in the link's vertical auto layout, with no padding. It fills the width, its height is the line's thickness, and its fill is a colour variable. The gap between them is the line's offset. A style without a line hides `Underline`. Don't use a text decoration. The site renders the line as a border, and a decoration would leave its position to the font.
- **An icon in a button** is an instance of an icon component, before or after `Label`. To move it on hover, give the icon set a hover variant with the same layers moved, use that variant in the button's `State=Hover`, and connect the two with a Smart animate prototype. The site then moves the icon by the same distance.
- **A button instance keeps its component's look.** In a section, change only its label, its size and its place. Any other look, such as a smaller button, is another option of the set, like `Size=Small`, because the site has no way to store a one-off look on one button.
- **Icons** are components, or sets of them, whose description holds the line `CMS: icon`. Draw them with vectors only, in one colour bound to a colour variable, at the size they're used. The site renders an icon in one colour, its element's. An icon from a team library is drawn from one of its instances in your file, so keep one visible, drawn as the library draws it. A loose drawing of vectors in a section, not an instance of an icon component, isn't imported.

## Repeated items

Cards, steps, testimonials and other repeated items are one component, or one component set, per kind of item, such as `Card / Service`. The item's content goes in its properties. Never make one component per item's content. Editors add the items, so the design only needs to show what one item looks like. Give the item `Breakpoint` variants if it changes on phones, and a `State=Hover` variant if each card reacts on its own, with the prototype `While hovering → Change to` it.

## Sections, step by step

Build each section in this order. The importer's messages call step 5 `S5`, and so on. Create the properties (step 5) before you duplicate the variants (steps 8 to 10), so the duplicates keep their connections.

1. **The set.** Create the component set `<Section name>` with `Breakpoint=Desktop`, 1440 px wide. A header or footer that every page shows says so in its description, with the line `CMS: global`, and marks its landmark in its name, such as `Navigation / Header #nav` or `Footer #footer`. Any other section's name has no mark. A header that sits over the page's first section, such as a transparent bar over a hero, also adds the line `CMS: overlay`, and draws any space above its bar as its own top padding.
2. **Structure.** Give it a root with vertical auto layout, Fill width and padding from `Spacing`. The root is 1440 px wide and holds the section's background and its top and bottom padding. Inside it, a `Container` holds the content. It's Fill width and centred, with its maximum width bound to `content-width` and the page margin as its side padding. A section with no background can cap its root instead. Then come frames that each exist for a reason, such as `Heading`, `Content`, `Media` or `Cards`, and then the content layers.
   - Every frame with children uses auto layout, so the site knows how it lays out.
   - No groups, and no frame that only wraps a single text.
   - Every layer sits inside its parent's padding.
   - The root's top padding is the space above the section, and its bottom padding is the space under its content. Pages stack sections with no gap between them, so this is where the rhythm of a page lives.
3. **Fluid sizes.** Texts Fill width and Hug height, and frames Fill or Hug. Use a fixed width only where something truly is fixed, such as an icon. Columns share their row as Fill, with no maximum width. Resize the variant to 1024 px, check that it still holds, then set it back.
4. **Names.** Name content layers after their function, and uniquely, such as `Title`, `Description`, `Image`, `Background` or `Primary button`. The names become field names, so editors read them. A text with bold, a link or a text mark stays one layer. Mark each heading's level in its name, in every version, such as `Title #h2`, or `Title #h3` for a card's title. A page has one H1, usually the hero's title.
5. **Properties.** Create one text property per text, named like its layer, and connect it. Create a boolean property on the visibility of an optional element, such as `Show button`. An image is a layer with an image fill, and has no property, because Figma has none for images. A picture or a video drawn as a stand-in, such as a gradient box with a play button, isn't one. Give the layer an image fill, its poster or a sample, so it becomes a field an editor can fill. A video is a layer with an image or video fill too. When a visitor should play it, give its play button the prototype **On click → Play video** on that layer. Figma accepts it only from a button outside the video's layer, so put the two in one frame, with the video as an absolute layer under the button. For a video that plays by itself, mark the layer `#video`, such as `Media #video`. Editors then upload the video, its poster and its captions, or paste a YouTube or Vimeo link instead, and choose how it plays.
6. **Instances.** Buttons are instances of your Button set and icons are instances of your icon components. A list is two or more instances of its item component inside a frame named after the list, such as `Cards`, with real sample content. A group that links somewhere as a whole, such as a logo linking to the home page or a card, is a frame with the prototype **On click → Open link**.
7. **Out of the flow.** A background or a decoration is a child set to Absolute position, with stretch constraints. A text that scales with the width goes alone in a frame that fills the content, without padding and with its aspect ratio locked, with Scale constraints inside it.
8. **Hover** (optional). Duplicate Desktop and set `State=Hover`. Change only colours or opacity, show a hidden layer, or swap a button to another `Style`. Don't change the layout, and don't add a hover on Mobile. Give Desktop the prototype `While hovering → Change to` the Hover variant, with the animation the hover should have, because the site takes its timing from there. Don't draw a Focus variant: the import gives every component the library's keyboard focus ([What a design becomes](translation.md#keyboard-focus-comes-from-the-library)).
9. **Mobile.** Duplicate Desktop and set `Breakpoint=Mobile`, 390 px wide. Change the direction, gaps, padding, text styles and visibility, and switch the inner instances to their Mobile variant. Don't rename, regroup, delete or add layers. Check that every text is still connected to its property, and that the version holds from 360 to 767 px.
10. **Tablet** (only if Mobile doesn't hold up to 1023 px). Duplicate the closest version and set `Breakpoint=Tablet`, 768 px wide.
11. **A menu on phones** (only if the bar's links don't fit at 390 px).
    1. Add the property `Menu` with the options `Closed`, then `Open`, and an icon set `Icon / Menu` with the bars and the close icon.
    2. In the phone version, hide the links and show the menu icon. Add `Menu panel`, hidden, as the bar's last layer, holding the same links and button as instances named as they are in the bar, such as a frame `Links` like the bar's. The panel shows the bar's own content only through those names. Make each link an instance of the Text link set, all on one `Style`. A menu of loose texts stops the plan with `contract.list`, because the importer can't tell a link from a label. Give each link its whole row, so a tap beside the text still opens it: set `Links` and each link to Fill width, give each link a Fixed height, its line plus the gap (44 px for a 24 px line and a 20 px gap), and set the gap between links to 0. Each row then holds the old gap around its text, half above and half below. To keep the texts in place, take half the gap off the padding above the first link and below the last.
    3. Duplicate the phone version as `Menu=Open`, show the panel there and swap the icon to the close.
    4. Give each icon an `On click → Change to` prototype to the other variant.
    5. Grow the set's frame around the open panel, because Figma shows nothing outside a set.
12. **A header that scrolls** (only if the header changes as the page scrolls, such as a transparent bar over a hero that turns solid).
    1. Add the property `Scroll` with the options `Top`, then `Scrolled`.
    2. Duplicate each version's `Top` variant (with the menu `Closed`) as `Scroll=Scrolled`, and change only the header itself there: its fill or its shadow. Don't add, remove or rename layers.
       A header laid over the first section (`CMS: overlay`) may also drop the space above its bar there, as a smaller top padding: the site moves the header up by that space once the page scrolls. Change no other padding.
    3. To hide the header while the page scrolls down, add the line `CMS: hide-on-scroll` to the set's description.
    4. Grow the set's frame around the new variants.

**Tabs.** A section with an `Active` property becomes tabs. Each option is a tab, and its variants change only which panel shows and how the selected tab looks. Each trigger's prototype changes the set to its own tab's variant. With `Mouse enter`, a tab opens on hover, and with `On click`, it opens on a click.

**Other variants.** Any other variant property, such as `Style` or `Theme`, gives one preset per option, named after the option. Name each option after the look it gives, with a usual name when one fits: Transparent or Solid, Light, Dark or Brand, Default or Featured, Compact or Spacious, Left, Centered or Right. You can rename an option later: its preset keeps its place and takes the new name. A variant that changes only content isn't a variant, so put the content in properties.

## What the site can't render

- **Masks.** Crop with a frame that clips its content (Clip content, with the crop's corner radius), or bake the result into an image.
- **A paint over an image.** Put it on a layer of its own above the image, not as a second fill of the image's layer.
- **Blend modes, diamond gradients, and radial gradients turned inside their layer.** These are rendered plainly or left out, so use them only where the plain look is acceptable.
- **Different overrides per list item**, such as one card with other borders. Every item of a list shares one template.

## Check early, then mark it ready

Don't design every section before trying one. As soon as the first section has a Desktop and a Mobile version, ask Claude Code to import it. A design with problems builds nothing. Instead, the importer writes the `prepare.md` file, a checklist of the steps still missing, grouped by step. Work through it by hand, or paste it into Figma's AI. Fixing the method on one section is much cheaper than fixing it on twenty.

When a section is done, mark its set **Ready for dev** in Figma's Dev Mode. The set must sit on its page or directly in a Figma Section, never inside a frame, because Figma can't mark a set inside a frame. Mark it again after fixing what a review comment asks. [Review an import](reviewing.md#send-problems-to-figma) explains how a review's comments reach Figma.

Compose pages from instances of the sections, a Desktop page and a Mobile page, with the real content as property overrides and no detached instance. Pages aren't imported. They're for reviewing how the sections work together.

## An existing design

A design that wasn't built this way can almost always be prepared without changing how it looks:

1. List the components, and sort them into base components, repeated items and sections. Components that differ only in content become one component with properties.
2. Create the foundations, then bind the existing raw values to them.
3. Take each component through the steps above without changing how Desktop looks. A Mobile drawn separately, or captured from a website, shows the intent. Rebuild it from Desktop with step 9, then archive the old one.
4. Keep the intent. What looks like a mistake is noted for the designer, not changed. Content, placeholders and typos are the designer's. So are a prototype's timing and a text style that differ from the plugin's defaults: the design keeps them, with a note.

These are the problems to look for most often:

- Mobile versions drawn apart from Desktop, or near-identical sets;
- unnamed variant properties, such as `Property 1`;
- groups, and frames that only wrap one text;
- content typed into instances instead of properties;
- raw colours and spacing, not bound to variables;
- a page margin outside the component;
- fixed widths and heights that break at 1024 px;
- tabs drawn as separate components, and hovers made with overrides.

The `figma-prepare` skill does this work with Claude Code, and [What Claude Code can and can't do](claude-code.md) lists the rules it follows.

## Steps and their names

The `prepare.md` file and the importer's messages name these steps:

| Step | Name | Step | Name |
|---|---|---|---|
| F0 | The file | S5 | Properties |
| F1 | Foundations | S6 | Instances: buttons and lists |
| F2 | Base components | S7 | Layers out of the flow |
| F3 | Repeated items | S8 | Hover |
| S1 | The component set | S9 | Mobile and the other versions |
| S2 | Structure | S10 | Tablet |
| S3 | Fluid sizes | S11 | A menu on phones |
| S4 | Layer names | S12 | A header that scrolls |
| | | F5, F6 | Check early, Pages |
