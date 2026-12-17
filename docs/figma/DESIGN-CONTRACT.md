# Figma design contract

**Status.** In force: decision D11 in `PLAN.md` (2026-10-19), which the importer enforces since its one path (2026-10-21, `PLAN.md` §27). A change to it bumps the designers' Figma skills (`figma-skills/`).

## 1. Principle

**Figma declares, the importer translates.** Everything a Craft component needs is declared in the Figma file with a native Figma feature:
- component properties;
- variants;
- variables;
- text styles;
- instances.

**What the importer does:**
- **Validates** the contract. Every error names the layer, the rule and the guide step that fixes it.
- **Translates** what is declared, one to one.

It does not guess what a layer is from its name, shape or position. The work of preparing a file moves to the design side, where the build method (§5), `figma/prepare` (§6) and Figma's AI help.

**The one look the importer adds: keyboard focus** (owner, 2026-12-16). A design draws no keyboard-focus look; the library adds it, as the shipped presets have it since Fields Library 1.10.0. It is the one exception to «the importer translates, it never fixes design», which holds for everything else:
- a look the pointer gives (a hover, a card's hover, a button style's) is the look the keyboard gives too, wherever the library has a keyboard state for it; the component's hover has none;
- what a visitor focuses (a link, a link box, a menu toggle, a play control, a tab, a scroll area) takes the Brand's focus ring, inside when a clip would cut it (a scroll area's, or a clipping frame's whose edge the element reaches); a button takes its style's;
- an imported button style is pressed at 97 %.

Each value the import adds is a decision of its rule in the plan (`keyboard.twin`, `keyboard.ring`, CONTRACTS.md §4), so the review shows it. Draw no Focus variant: the importer does not read one. The ring is the accent ink of the Background tone it sits in, so a frame that paints its own fill declares that tone (C22).

**Why.** Deduction works while a design looks like what the importer expects. Each design that does not adds an edge case to the code.

The case that prompted this was the Ilumnia Mobile versions. They were drawn apart from Desktop, from an HTML capture, so their layers (`Heading 1 › text`, `Paragraph`, `Container`, `Link`) matched nothing in Desktop's tree (`Heading`, `Studio tagline`).

## 2. Declared in Figma (required: an error, and no build)

| # | The component needs | Declared with | Read from (REST) | Method step (§5) |
|---|---|---|---|---|
| C1 | **Versions** | One component set with the variant property `Breakpoint`: `Mobile` (narrower than 768 px) is required, and so is `Desktop`. `Tablet` and `Wide` are optional. Other names are mapped through `map.json` `versions` (D7). Each version applies to a range of widths (§5.1). | the set's variant properties | S1, S9, S10 |
| C2 | **One tree** | Every version has the same layers, with the same names and nesting. A layer that does not show in a version is **hidden** there, never deleted. | the variants' trees | S2, S9 |
| C3 | **Content fields** | Text: each TEXT layer is connected to a TEXT component property of the set. The property name is the field's label and gives its handle. | `componentPropertyDefinitions`, `componentPropertyReferences.characters` | S4, S5 |
| | | Show/hide per entry (optional): a BOOLEAN property connected to a layer's visibility becomes a switch field. A layer it switches off in the design is still imported, whole, hidden until an entry shows it; in a list each item keeps its own state (one row with a check, the next with a cross). | `componentPropertyReferences.visible` | S5 |
| | | Images: a layer with an image fill, named after its function (`Image`, `Background`). Figma has no image property. | the image fill, the layer name | S4, S5 |
| C4 | **Tokens** | Colours (fills, strokes and text) are bound to colour variables. So is each stop of a gradient fill; a stop at 0 opacity is transparent and needs none. A shadow's colour may be bound (it then follows the Brand) or not: Figma binds an effect's colour with the variable's alpha, so a translucent shadow keeps its own colour. Padding, gap and corner radius are bound to number variables; 0 needs none. Every text uses a text style, which carries its case. The Brand mirrors the file's variables and styles (F1, §7): a file it does not mirror is not translated (`contract.foundations`). | `boundVariables`, `gradientStops[].boundVariables`, `styles.text` | F1, S2, S9 |
| C5 | **Buttons and links** | Instances of a button or link component set (F2) that says so in its description, a line `CMS: button` or `CMS: link` (a standalone component in its own), and that `figma/styles` imports, mapping its variants to style presets in `map.json` `components`. Only such an instance is a button or a link: an instance of a set neither declares is a container. A set named like a button or a link (button, btn, cta, link) that is not one says so too, a line `CMS: container` (`Card / CTA` is a card): without any of the three lines its name stops the plan. A declared set not imported yet blocks the build (`contract.button`). The instance layer's name is the link field's name. | `componentId`, the set's `description`, the instance's properties, `map.json` | F2, S6 |
| C6 | **Lists** | Repeated items are sibling instances of **one** component (or of one component set) in an auto layout. The item component's own properties are the item's fields. Buttons and links repeat as one variant: two styles side by side are two buttons. A list's items share one style: cards on different style options of their set (`Style=Default`, `Style=Featured`) are no list, and fixed elements with looks of their own are instances of components of their own. | `componentId`, its set | F3, S6 |
| C7 | **HTML tag** | Figma has no HTML tags, so a heading declares its level in its layer name: `Title #h2`, `Card title #h3` (`#h1`–`#h6`). The mark is the same in every version and is not part of the name the CMS shows. An unmarked text is a paragraph. A page has one H1 (usually the hero's title), sections H2 and what is inside them H3. The CMS lets each preset and each block change the tag; the look never changes with it. A module's root is the block's box inside the Section block's `<section>`, a `div`: its set's name takes no mark, and a layer marks no landmark (C11 does). | the layer name, the set's name | S1, S4 |
| C8 | **Layout** | Every frame with children uses auto layout; groups become frames. A layer outside the flow (a background, a badge) is an auto layout child set to *Absolute position*. A paint over an image (an overlay that fades it) is a layer of its own above the image, not a second fill of the image's layer, which the CMS draws as a media layer over the element's background. There are no masks: a crop is a frame that clips its content (Clip content, with its corner radius), or the masked result baked into an image fill. Boxes are square: a layer in the flow lies within its parent's content box (inside its padding), and an item set to Absolute position in a row that centres its items sits on the row's centre line. What lies outside its parent is a crop (the parent clips it), an overlay (Absolute position, stretched) or a break-out the design shows (a device rising out of its backdrop), never a padding or a position left over. A section's content stops at the content width (2026-11-11): the frame that holds it has its maximum width bound to the foundations' `content-width` (§7), fills its parent, centred, and carries the page margin as its side padding. It is the root when the section draws no background across the screen, else a `Container` inside the root, which keeps the background and the top and bottom padding. | `layoutMode`, `layoutPositioning`, `isMask`, `absoluteBoundingBox`, `boundVariables.maxWidth` | S2, S3, S7 |
| C11 | **Globals** | A section every page shows (the header, the footer) says so in its component set's description, a line `CMS: global`. It becomes a global set (`fl_<handle>`) holding its preset and content, which a page's layout renders with `fl.renderGlobal()`; any other section is a block of the modules engine. Its set's name marks its landmark, as a heading's layer marks its level: `Navigation / Header #nav` (the site layout wraps the nav global in the page's `<header>`), `Footer #footer`, or `#header` for a whole header the layout does not wrap. Its root renders as that element; the mark is not part of the name, the handle or any label. | the set's `description` and name | F0, S1 |

**What C2 allows to change per version:**
- auto layout direction, gap, padding, alignment, sizing and wrap;
- sizes;
- the text style;
- fills;
- visibility.

**What C2 does not allow:**
- renaming a layer;
- regrouping (moving a layer into another parent);
- adding or deleting a layer in one version only;
- turning an instance into a frame.

**Why C2.** A component renders as one HTML tree. CSS changes size, direction, order and visibility per breakpoint, but it cannot move an element into another parent. Framer and Webflow breakpoints work the same way.

**C3 and the versions.** Properties are defined on the set, and each version's layers are connected to them. Versions align by property first, then by layer path.
- **Duplicates.** A variant duplicated through the Plugin API loses its connections (found in the route B test, PLAN §25), and the interface's duplicate has not been checked. So the connections are checked in every version, after every duplicate (S9), and the validator checks them too.
- **A text with mixed styles.** Figma shares a connected text's styled runs across every layer connected to the same property, while each layer keeps its own base style. So a version's size and line height live in the base style, and the runs change only the font or the weight; a run with a size of its own would impose that size on every version. A run that changes more than bold, italic or a link is a text mark (C18).

**Optional, already supported:**
- **C9 Hover.** A `State=Hover` variant of Desktop, duplicated from Default, where only properties change (I4b, P9): the whole section's hover, timed by the Default variant's prototype `While hovering → Change to` it, as a card's is. **A card's own hover** (P10) is a `State=Hover` variant in the card's component set, the same other properties as the variant the section uses, with the prototype `While hovering → Change to` it (its animation times the hover): each card then reacts on its own, a layer it shows only on hover (a background image) stays a field of each card, and a button it swaps to another variant of its component (Dark → Light) takes that variant's style preset there. The import translates only what the hover variant declares; a look it does not declare is fixed in Figma or in the editor, never by the importer. A button's or link's own hover is its style preset's (C5), not a card hover.
- **C10 Presets.** Any other variant property (`Style`, `Theme`) gives one preset per option (I4i). Each option names its preset in the CMS, so it names the look it gives, with one of the usual names when one fits (§7). Renaming an option keeps its preset: the import's lock knows its variants, so what uses the preset keeps it. A variant that changes only content is not a variant: the content goes in properties, and its uses are instances (C6).
- **C12 Tabs** (J6, J6-TABS.md). An `Active` (or `Tab`) variant property makes a tabs component: each option is a tab, and its variants change only visibility and the selected look. **How a tab activates is the prototype:** each trigger of each variant has an interaction that changes the set to its own tab's variant (`Change to`): `Mouse enter` activates on hover, `On click` on a click (a click and the keyboard always work). The interaction's animation is the change's: its duration and easing time the active look, and a `Dissolve` or `Smart animate` fades the new panel in. A prototype on an instance in a page does not count: the set declares it. Without one the tabs activate on a click and the plan warns (`interpret.tabs.activation`).
- **C13 Scaled texts** (J4b, 2026-10-21). A text whose size follows the width (a wordmark across the section) is an *Absolute position* text with horizontal constraint `Scale`, alone in a frame that is its reference: the frame fills the content (in the flow, Fill width, no padding) with its aspect ratio locked, so the text's size, box and crop follow one width. The text then sizes in `cqw` of that frame. Scaled in a parent with side padding, or one whose height does not follow its width, it drifts off the content between the versions (Ilumnia's footer wordmark at 1024 px): the warning `contract.scale`.
- **C14 The line** (docs/figma/ASSEMBLY-LINE.md). A set to import sits on its page or directly in a Figma Section, never inside a frame, since only there can Figma mark it Ready for dev; the designer marks it Ready for dev when it is done, and again after fixing what a CMS comment on it asks. The CMS reads the mark (`figma/sync`) and never sets it.
- **C16 A menu on phones** (2026-10-25). A bar whose links do not fit a phone (a nav) declares its menu with a variant property `Menu`, options `Closed` (first) and `Open`:
  - **The Open variant** exists for the phone version only (`Breakpoint=Mobile, Menu=Open`): a duplicate of its Closed variant where one layer more shows, «Menu panel». The panel is a frame set to Absolute position below the bar (left and right constraints, Hug height), the bar's last layer so it draws over the rest, and hidden in every other variant.
  - **The toggle** is an icon instance (C15): its Closed look (the bars) has the prototype `On click → Change to` the Open variant, its Open look is another variant of the icon (the close), whose prototype changes back. The CMS draws it as a disclosure button (`aria-expanded`, `aria-controls`, the label «Menu») holding both icons, and the panel stacked above the page; the editor previews it open while the panel is selected.
  - **The animation** is the toggle's prototype: a change that dissolves (Dissolve, or Smart animate) fades the panel in as it opens, and the change back fades it out as it closes, at the opening's duration and easing (the panel's transition in its preset); an instant change shows or hides it at once. Give both changes the same animation (`interpret.menu.transition`, a warning, when they differ).
  - **Mirrors.** Inside the panel, a list or a button named like one of the bar (a list of the same item component, a button of the same set) shows the same content: the CMS keeps one field, which the bar and the menu both show. The panel's layers are named in the menu's own namespace (`menuLinks`, `menuButton`), so a menu added to an imported bar keeps its fields.
  - **What is an error** (`contract.menu`): options other than Closed then Open, an Open variant that shows no layer more than its Closed one or more than one, no layer whose click opens the menu, a toggle that is no icon, and a layer in the panel named like a list or button of the bar but of another kind.
- **C15 Icons** (2026-10-24). An icon is a component (or a set of them) whose description has the line `CMS: icon`, drawn with vectors in **one colour**, bound to a colour variable, at the size it is used. Its instances are part of the design, the same in every entry: no field; the CMS draws its SVG inline in the template, in its element's colour (the first vector's variable) and at its instance's size. To show or hide one per entry, connect its visibility to a BOOLEAN property (C3). An icon of more than one colour would lose the others (`contract.icon`, a warning): draw it in one colour, or make it an image (an image fill, C3). Its drawing is vectors only, paths and shapes (grouped and clipped at most): the CMS inlines it as it is, so an icon holding a mask, an image, a text or a blend style has no SVG it may draw and stops the build (2026-10-27). Without the line, an instance of vectors is a container whose vectors the CMS leaves out. An icon from a team library (2026-12-13) is no node of the file, so Extract draws it from a visible instance of it there: one that draws it as its component does (not turned or flipped, its layers overridden in colour only), else the least changed, which `contract.icon` (a warning) names; with every instance hidden there is no drawing (`contract.icon`, an error). A library's icon the site cannot declare takes `role: icon` in the import's `overrides.json`, which Extract draws too.
- **C17 Video** (2026-11-11, `docs/figma/MEDIA-ASSETS.md`). A video slot is a layer with an image or video fill (C3) that the design declares as a video in one of two ways. Its play control's prototype is Figma's «Play video» on it (On click → Play video): it plays as a **player**, with that control as its start, and the CMS takes away the control, and what the slot draws over the video, once it plays. Figma plays a video only from a layer outside it, so the control is never inside the video's layer: lay the two side by side in one frame, the video an absolute layer under the control (`Player` › `Video`, `Play button`). Or its name carries the mark `#video` (`Media #video`), for a video with no control: it plays as a **loop**. The fill is the poster: REST reads a video fill as its poster frame, so the editor uploads the video. Each block may change the mode («Plays as»), and adds the video's poster and captions (a WebVTT file), or, instead of a file, a YouTube or Vimeo link, which always plays as a player and loads nothing of the provider until a visitor plays it. Without a declaration the layer is an image, as before. A «Play video» that targets no media layer of the component, or a `#video` on a layer with no media fill, is a warning (`interpret.video.target`, `interpret.video.no_fill`) and makes no slot.
- **C18 Text marks** (2026-11-11, `docs/figma/TEXT-MARKS.md`). The words a text paints apart (an accent colour, a gradient, a lighter weight, another family) are a text mark: a style named `Marks/<name>` applied to them.
  - **The two styles:** a paint style for the colour or gradient (one solid, or one linear gradient, its colours bound to colour variables, C4), a text style for the font, or both with the same name.
  - **What it becomes:** the foundations bring each mark into the Brand (F1, §7), the import wraps those words in `<span class="fl-mark-<slug>">`, and an editor moves the mark to other words from the text's «Styles» menu. The text becomes an inline text (`fl_inline_text`), or a rich text when it has lists or more than one paragraph.
  - **Errors:** words that change more than bold, italic and links with no mark (`contract.text_run`; a link's underline is such a change, since a link in a text takes the text's look: a text style `Marks/Link` with Underline in the text's font draws it, F14), two styles naming two marks (`contract.text_run`), or a mark the foundations lack (`contract.text_mark`).
  - **A mark never sets a line height,** since it lies within a line.
- **C19 A header that scrolls** (2026-12-04). A header (a global, C11, with its `#nav` or `#header` mark) that stays at the top of the page and changes as the page scrolls declares it with a variant property `Scroll`, options `Top` (first) and `Scrolled`:
  - **The Scrolled variants.** Each version (each Breakpoint, at its first option of every other property: the menu Closed, C16) has a `Scroll=Scrolled` duplicate of its `Top` variant with the same layers, where only the header itself changes how it looks once the page has scrolled: its fill, its shadow (the bar turning solid under a transparent header over a hero). What it changes on the header becomes the header's Scrolled look at that version, which the site shows once the page has scrolled past «Scrolled after» (20 px by default, each preset's).
  - **Staying at the top.** A header with a `Scroll` property stays at the top of the page as the library's nav does (sticky, above the page).
  - **Shedding the space above the bar.** A Scrolled variant may draw the header with less top padding than its Top one: the space above the bar a header over the first section takes (C21). The CMS moves the header up by the difference once the page has scrolled, so the bar shows at the Scrolled variant's height. Any other padding change once scrolled is a warning (`translate.scroll.padding`) and stays as at the top.
  - **Hiding.** The line `CMS: hide-on-scroll` in the set's description also hides the header while the page scrolls down past «Hide on scroll after» (80 px by default), sliding it up, and shows it again as the page scrolls up.
  - **What is an error** (`contract.scroll`): a `Scroll` property on a set that is no global, options other than Top then Scrolled, a version with no Scrolled variant, and a Scrolled variant that adds or lacks a layer. A Scrolled variant that also changes a layer inside the header is a warning (`interpret.scroll.look`): the site changes the header itself, and those layers stay as at the top.
  - **Every imported header is a nav,** whatever its design declares (owner, 2026-12-04): a global with its `#nav` or `#header` mark always has the library nav's scroll behaviours, the options «Scrolled after» and «Hide on scroll after» and the Scrolled and Hidden on scroll looks, which the editor sets. The `Scroll` property only brings its Scrolled look, and `CMS: hide-on-scroll` its hiding, from Figma.
- **C20 A box that is a link** (2026-12-04). A group of layers that links somewhere as a whole (a logo of a mark and a name linking home, a card linking to its page) is a frame whose prototype is **On click → Open link**, its URL the link's preview: the CMS draws the frame as one link around its content, with a link field of its own («Brand link»), which each list item fills apart.
  - **A button** with that prototype stays the button it is: the URL is its preview.
  - **A text** links through its hyperlink; an image, an icon or a shape goes in a frame that carries the prototype (`interpret.link.role`, a warning).
  - **What is an error** (`contract.link`): the prototype on the component's root, or on a frame that is a play control or holds a button, a linked text, a play control or another such frame, since a link cannot hold another.
- **C21 A header over the first section** (2026-12-04). A global (C11) that lays over the top of the page's first section (a transparent header over a dark hero) declares it with the line `CMS: overlay`: in the set's description for every style, or in the description of one variant of a style for that style alone (the hero's «On hero» over the page, the «Bar» of other pages in the flow).
  - **What it becomes:** the style's root leaves the flow at the top of the page, across its width and above the page (`absolute`, top 0, z 50); with a `Scroll` property (C19) it stays there as the page scrolls (`fixed`).
  - **The space above it** is its own: draw it as the root's top padding, the distance the page shows between its top and the bar, since the header's top edge is the page's.
  - **The first section** leaves room for it in its own design (its top padding), as the page composition shows.
  - **What is an error** (`contract.overlay`): the line on a set that is no global.
- **C22 Ground** (2026-12-16, roadmap #408). A frame that paints its own fill, and holds anything a visitor focuses, declares the Brand's Background tone it reads as: its **explicit mode of the file's «Ground» variable collection**, whose modes are the tones (`Page`, `Tinted`, `Dark`, `Brand`) and whose colour variables are the inks a tone takes, named after them (`ink-strong`, `ink`, `ink-body`, `ink-soft`, `ink-muted`, `ink-accent`, `ink-accent-strong`, `ink-surface`, `ink-surface-accent`; figma-prepare's snippet builds the collection from the Brand).
  - **What it becomes:** the frame's `ground`, so the texts, icons and keyboard ring inside it take that tone's inks, as Figma's mode gives its variables; a layer bound to an ink takes the ink token, which follows the tone in force.
  - **The same in every version:** a tone holds at every width (`translate.ground.versions`, a warning, keeps the widest version's).
  - **Never deduced:** the importer reads the mode, and never picks a tone from a colour.
  - **What is a warning** (`contract.ground`, before any browser): a frame whose solid fill the keyboard ring of the tone in force reads on under 3:1 (the page's accent on a navy band). An image, a translucent fill, and the page under a header laid over it (C21) are measured from the render instead (`focus.contrast`).

## 3. Translated one to one (not deduction)

- Auto layout becomes flex: direction, gap, padding, alignment, sizing and wrap.
- Sizes, positions (C2 absolute layers) and other non-token values become exact values (D6), and so do a layer's opacity, its blurs and a prototype's duration (review A7, 2026-10-22): a registry step only when it is that value (`opacity-50`, else `opacity-[72.2%]`; `duration-300`, else `duration-[400ms]`).
- Image fills become sample images in the package (I4h).
- The layer tree becomes the template's HTML tree, and the layers' visibility per version becomes per-breakpoint visibility (P8).
- Variables and text styles become the registry tokens of the Brand's mirror of the file's foundations (J3): a colour `c-<slug>`, a text style `ts-<slug>` with its size per mode, a padding, gap or radius its exact length.
- A gradient fill becomes its exact CSS gradient at each version (2026-10-21): a linear one at the angle and stop positions Figma draws in the layer's box, a radial one as its ellipse in % of the box, an angular one as a conic turn. Each stop is its colour variable, at the stop's opacity times the fill's, or transparent.
- Styled runs and links inside a connected text make a rich text field (I4e).
- Patterns that Figma declares natively and CSS has (added 2026-10-20 while preparing Ilumnia; translated since J4b, J4B-LAYOUT.md):
  - a gap of −1 px along a line, on items with full 1 px borders: shared borders (a space of −1 px between the children, `spaceX` in a row or `spaceY` in a column: `-space-x-px` or `-space-y-px`); any other negative gap, and a negative gap between wrapped lines, is not drawn;
  - a grid layout (`GRID`, flexible columns, rows that hug): `grid-cols-n`, rows as tall as their tallest item; with a 1 px gap over a fill of the border colour, shared borders in a grid (`gap-px`);
  - min and max widths on fill items: `min-w`/`max-w`; a maximum is a last resort, for an image or a line length, and the validator warns of one on a column or a text (C8 · S3, 2026-10-21);
  - a maximum width bound to `content-width` (C8, 2026-11-11): the Brand's content width (`max-w-[var(--fl-section-max)]`), the box the library's blocks stop at too, and a root it caps centred (`mx-auto`); the Brand takes its value from the foundations (F1);
  - a locked aspect ratio on a fill layer: `aspect-[w/h]`;
  - overflow scrolling on a clipped frame (`overflowDirection`): `overflow-x-auto`;
  - a text with Scale constraints: a size relative to its parent's width, the parent being its size container (C13, the Footer wordmark);
  - a tabs component's prototype (C12): hover or click activation, and the animation of the change;
  - a video fill: a media field that takes a video, rendered as `<video>` (no sample: the editor uploads it);
  - an icon (C15): its SVG inline, in its element's colour (`currentColor`) and at its size;
  - a frame's stroke as Figma draws it, taking no room: a border whose width the padding gives back; where the padding is narrower than the stroke, or the width is no whole pixel (a 0.5 px divider), an outline inside the box (the same width on every side) or the stroke, an inset shadow per side;
  - a text's box (J8, J8-FIDELITY.md §5): a fixed box keeps its height and its vertical alignment (`min-h`, `content-center` or `content-end`), an auto-width text never wraps (`whitespace-nowrap`), and a bulleted or numbered list keeps its markers and its 1.5em indent;
  - Figma's sizing in a row: a child that hugs or keeps a fixed width never shrinks (`shrink-0`); in a column, a child that keeps a fixed height never shrinks either, and a fixed width across it stays exact. A layer wider than its column overflows as in Figma, cut only by a frame that clips.

## 4. Deductions the importer drops

The one path (2026-10-21, PLAN §27) removed them from the importer, with no fallback, except the two the table says are still there:

| Deduction | Where it was | Replaced by |
|---|---|---|
| A field from every text, named after the layer | `Modeler` | C3, the TEXT properties (done) |
| Lists from numbered layers (`Card 1`, `Card 2`) or same-shaped siblings | `Interpreter` lists | C6, instances of one component (done) |
| A frame with a fill and a text classified as a button | `Interpreter::classify` | C5, instances (done: only an instance of a button or link component is a button) |
| An instance classified as a button by its set's or component's name (button, btn, cta, link) | `Interpreter::classify`, the validator's C5 | C5, the set's `CMS: button` or `CMS: link` line and `map.json` (done 2026-10-22: only an instance they declare is a button; the name only asks, with the error `interpret.button.unmapped`, which of `CMS: button`, `CMS: link` or `CMS: container` it is, since 2026-11-15) |
| A raw colour, spacing, radius or type value rounded to the nearest token within the tolerance | `Translator` | C4, variables and text styles (done: an unbound one is an error and decides no value). What the contract does not declare (sizes, blurs, opacity, durations) is exact since review A7 (2026-10-22), and shadows since 2026-10-24: no value is rounded to a step. The tolerance stays in Verify. |
| A link's underline taken as the first shape under its label, its offset from the raw gap | `StylePresetBuilder` | F2, the link's anatomy: the rectangle «Underline», its gap by its Spacing variable (done, review A4) |
| A heading from the largest text (24 px or more) | `Interpreter::assignTags` | C7, the mark in the layer name (done, P12: an unmarked text is a paragraph, and the tag can be chosen per preset and per block) |
| A layout from the children's positions in a frame without auto layout (I4f) | `Interpreter`, `Translator` | C8, auto layout (still there; such a frame is `contract.layout`, which blocks the build) |

Not added: matching versions by content, and absorbing frames that wrap one text.

**Existing imports.** The test kit's fixtures, `services` and `hero-editorial` left the tests with the measured path; the kit is rebuilt to the contract on the prepared copy's «Kit» page. The eight prepared Ilumnia imports are the fixtures now.

## 5. The build method

The method builds a Figma file from nothing, in phases. Each step can be done by hand or given to Figma's AI as a prompt. Errors cite the rule and the step, e.g. `C3 · S5`.

**The designer's copies.** Two copies carry this method outside this document. When this document changes, both go up a version together.
- **For Figma's AI: two Figma skills** in `docs/figma/figma-skills/`.
  - **What they are.** Single Markdown files in the Agent Skills format. The owner uploads them once (Skills → Add skill → Upload), and they are then available in every file.
  - **`cms-disenar`** designs from nothing, with steps A1–A11.
  - **`cms-preparar`** prepares an existing design. Its steps are B0–B6, and it confirms the list of changes before making them.
  - **Each one stands alone**, with the context, the rules, the foundations and «Hecho cuando», because Figma invokes only one skill per prompt.
- **For people: the Figma page «Reglas de importación»** (v1.7, in the test kit `kiFQpZsn9VheEkmyVaezZV`, generated from the Figma skills so the two do not drift). It is copied into each project.
  - «Reglas · Núcleo» holds the context and the rules.
  - «Procedimiento A» and «Procedimiento B» hold the two procedures.
  - «Con la AI de Figma» explains how to use the skills, with a prompt for an AI that has none.

### 5.1 What the CMS expects

**Breakpoints and versions.** Each version is designed at one width and applies to a range (D7, Tailwind's breakpoints):

| Version | Designed at | Applies |
|---|---|---|
| Mobile (required) | 390 px | 360–767 px, and up to 1023 px when there is no Tablet |
| Tablet (optional) | 768 px | 768–1023 px |
| Laptop (optional) | 1024 px | 1024–1279 px; Desktop then applies from 1280 px |
| Desktop (required) | 1440 px | from 1024 px, or from 1280 px when there is a Laptop |

So every version is built fluid, and it must hold across its whole range: Mobile from 360 px (the narrowest common phone; below it, the layout may wrap but must not break), Desktop from 1024 px. A Laptop exists only for a section whose Desktop cannot hold at 1024 px without changing its 1440 design (Ilumnia's 08 Pricing: four cards in a row leave «Maintenance» no room at 1024).

**Type.** Each text style's size is bound to a variable of the «Font Size» collection, whose modes (Desktop, Tablet, Mobile) give the style its size per version. A version sets its mode on the variant (`Font Size: Mobile`), and its nested instances follow. Headings step down on smaller screens; body text keeps its size. A style whose line height or letter spacing changes between versions binds it to a variable of the same collection, `Line Height/<style>` or `Letter Spacing/<style>` (scope LINE_HEIGHT or LETTER_SPACING), its value per mode in px (Figma binds no percentage); one that keeps a single value keeps it on the style, in %. A text whose Desktop line breaks or lockup would break in a version takes another style in that version, never a loose size (C4).

**Space between sections.** A section carries the space above it as its top padding, and the space under its own content as its bottom padding. Pages are stacks of sections with no gap, so nothing the CMS needs lives in a page frame.

### 5.2 Phases

**F0 · The file.** Make these pages, in this order, `<Context>` the project's short name (`Web`): `<Context> / Archive` (the original, renamed and never touched again), `<Context> / Foundations`, `<Context> / Base`, `<Context> / Items`, `<Context> / Sections` and `<Context> / QA`; a `<Context> / Pages` page only when the file truly composes several full-page layouts. Only the component sets in `<Context> / Sections` are imported, together with the components they use.

**F1 · Foundations (once per brand).** Create the variables and text styles of §7. The Brand mirrors them: export them with the `figma-prepare` skill's `exportFoundations` into `fields-library/figma/foundations.json`, and run `craft fields-library/figma/foundations` (J3); the Brand's «Content width» becomes the file's `content-width`. A file the Brand does not mirror plans with the error `contract.foundations` (C4 · F1) and translates nothing.

**F2 · Base components.** These are `Button` and `Text link`:
- each is a component set with `Style` (one option per look: Primary, Secondary, Outline…) and `State` (Default, Hover), and its description declares it, a line `CMS: button` or `CMS: link` (C5);
- the label is a text layer «Label», connected to the text property `Label`;
- they use auto layout, with padding, gap and radius from variables and the label from a text style;
- **a Text link draws its line as a rectangle «Underline»** right under the «Label» in the link's vertical auto layout, with no padding: Fill width, its height the line's thickness and its fill a Color variable; the gap between them (a Spacing variable, or 0) is the line's offset. A style without a line hides the «Underline». A link has no other shape and no text decoration: the CMS draws the line as a bottom border, whose offset a text decoration would leave to the font;
- **an icon in a button or link** is an instance of an icon component (C15) in the root's auto layout, before or after the «Label»: the style's «Icon» element (docs/specs/P13-STYLE-ICON.md), its drawing the icon's, its size the instance's, its colour its vector's variable, its place in the row the layer order and the space to the label the root's gap. **To move it on hover**, the icon set has a hover variant whose layers are the rest variant's, the same names and sizes, moved (an arrow that rises), the button's `State=Hover` uses that variant, and the button's prototype into its Hover variant is a Smart animate: Figma slides same-named layers, and the CMS moves the icon by that distance on the button's hover, timed by the prototype. Any other change of the icon on hover (another drawing, a move without Smart animate) is not drawn (`styles.icon.hover`);
- `figma/styles` makes each `Style` option a style preset and maps it in `map.json` (C5); it reports what departs from this anatomy (`contract.button`, C5 · F2) and writes nothing until it is fixed. Until a set is imported, a section that uses it is the error `contract.button` and does not build.

**Icons.** One component per icon (or one set of them), its description the line `CMS: icon` (C15): its vectors in one colour, bound to a colour variable; its frame the size it is used at (14, 16, 20 px). A section uses its instances, and may recolour one through a variable override of its vectors.

**F3 · Repeated items.** One component (or set) per kind of item, such as `Card / Service`:
- the item's content is its properties;
- it gets `Breakpoint` variants if it changes on phones, and `State=Hover` if it reacts;
- there is never one component per item's content.

**F4 · Sections (the import unit).** One component set per section, built in this order:

| Step | What to do | Rules |
|---|---|---|
| S1 | Create the set `<Section name>` with `Breakpoint=Desktop`, 1440 px wide. A global (C11) says so in its description and marks its landmark in its name: `Footer #footer`, `Navigation / Header #nav`; a module's name takes no mark. A header laid over the page's first section (a transparent header over a hero) adds the line `CMS: overlay` (C21). | C1, C7, C11, C21 |
| S2 | Build the structure: a root with vertical auto layout, fill width and padding from `Spacing`; the frame that holds the content capped at the content width (C8): a `Container` that fills the root, centred, its maximum width bound to `content-width` and the page margin as its side padding (the root keeping its background and its top and bottom padding), or the root itself when the section draws no background; then blocks with a layout reason (`Heading`, `Content`, `Media`, `Cards`); then the content layers. Each frame exists for its direction, gap, alignment, fill or max width. No frame wraps a single text, and there are no groups. Every box sits square inside its parent's padding; after changing a padding or a size, re-centre what is set to Absolute position (it keeps its place). A frame that paints its own fill and holds a link or a button sets its «Ground» mode to the tone of that fill (a dark band: Dark), and its texts bind to the Ground inks. | C2, C8, C22 |
| S3 | Make the sizes fluid: texts *Fill* width and *Hug* height, frames *Fill* or *Hug*, a fixed width only where something truly is fixed (an icon, an avatar). Resize the variant to 1024 px, check that it holds, and set it back. | C8 |
| S4 | Name the content layers after their function, uniquely within the component: `Title`, `Subtitle`, `Description`, `Image`, `Background`, `Primary button`. A text with bold or a link stays one layer, with styled runs; the words it paints apart take a text mark, a `Marks/<name>` paint or text style. Mark each heading's level in its name, in every version: `Title #h2`, a card's `Title #h3`. | C3, C7, C18 |
| S5 | Create one TEXT property per text, named like its layer, and connect it. Create a BOOLEAN property, connected to visibility, for an optional element (`Show button`). An image is a layer with an image fill (*Fill*) and no property. A video is a layer with an image or video fill too (its poster): give its play control the prototype On click → Play video on it (the control outside the video's layer: Figma refuses one inside it), or mark a video with no control `#video`. | C3, C17 |
| S6 | Use instances for buttons (the base `Button` with its `Style`), for icons (an icon component, C15) and for lists: two or more instances of the item component inside a frame named after the list (`Cards`), with real sample content. A group that links as a whole (a logo, a card) is a frame with the prototype On click → Open link. | C5, C6, C15, C20 |
| S7 | A background or decoration outside the flow is a child with *Absolute position* and stretch constraints. A text that scales with the width goes alone in a reference frame (Fill width, no padding, ratio locked), with Scale constraints inside it. | C8, C13 |
| S8 | Hover, if the section reacts: duplicate Desktop and set `State=Hover`. Change only colours or opacity, show a hidden layer, or swap a button to another Style option. No layout changes, and no hover on Mobile. Give Desktop the prototype `While hovering → Change to` the Hover variant, with the animation it should have. | C9 |
| S9 | Mobile: duplicate Desktop and set `Breakpoint=Mobile` at 390 px. Change direction, gap and padding (other variables), text styles (smaller slots) and visibility (the eye). Switch the inner instances to their `Breakpoint=Mobile`. Do not rename, regroup, delete or add layers. Check the property connections, and that it holds from 360 to 767 px. | C1, C2, C3 |
| S10 | Tablet, only if Mobile does not hold up to 1023 px: duplicate the closest version and set `Breakpoint=Tablet` at 768 px. | C1 |
| S11 | A menu on phones, only if the bar's links do not fit at 390 px: add the variant property `Menu` (`Closed`, `Open`) and an icon set `Icon / Menu` (the bars, the close; `CMS: icon`). In the phone version hide the links and the button and show the menu icon; add «Menu panel» as the bar's last layer, hidden, holding the same links and button as instances named as in the bar. Duplicate the phone version as `Menu=Open`: show the panel and swap the icon to the close. Give the Closed icon `On click → Change to` the Open variant, and the Open icon the change back. Grow the set's frame around every variant and its open panel: Figma neither draws a variant outside its set nor gives its render bounds. | C16, C15, C6 |
| S12 | A header that scrolls, only if it changes as the page scrolls: add the variant property `Scroll` (`Top`, `Scrolled`). Duplicate each version's `Top` variant (at `Menu=Closed`) as `Scroll=Scrolled` and change only the header itself there: its fill, its shadow. To hide it while the page scrolls down, add the line `CMS: hide-on-scroll` to the set's description. Grow the set's frame around the new variants. | C19, C11 |

Properties (S5) come before the duplicates (S8–S10), so the duplicates inherit their connections.

**F5 · Check early.** As soon as the first section has Desktop and Mobile, import it: `pull`, then `plan`. Fix the method there, before designing the rest.

**F6 · Pages.** Compose the pages from instances of the sections: a Desktop page and a Mobile page, using the same instances with their `Breakpoint` switched. The real content goes in as property overrides, and an instance is never detached. Pages are not imported; they are for review.

### 5.3 A design that already exists

1. **Inventory.** Classify each component as base, item or section. Components that differ only in content become one component with properties (C10).
2. **Foundations.** Create F1, then bind the existing raw values to the variables and styles.
3. **Each component.** Follow F4 in order, without changing how Desktop looks. A Mobile drawn as a separate component, or captured from a web page, is a reference for its intent (sizes, air, alignments): build the Mobile again with S9, then archive the old one.
   - **Intent is kept.** Preparing a design never reinterprets it: what looks like a mistake, or is missing, is noted for the designer, not changed. (In the route B test, a sans period after a serif word looked like a leftover and was not.)
4. **The list of what is left.** `figma/prepare <handle>` writes it for one component (§6).

## 6. The validator and `prepare`

**Where it runs (J7).** `figma\validate\ContractValidator` reads the snapshot before Interpret does (CONTRACTS.md §9).
- **Its issues** come first among the structure's (`structure.json`). Each sits on the node of the layer it names, when that layer is a node.
- **Every snapshot** is validated (the one path, 2026-10-21). One of a file the Brand's foundations are not of also gets `contract.foundations` first, and is not translated (`FoundationsCheck::reads()` says which).

**What it checks:**

| Code | Rule · step | Severity | What |
|---|---|---|---|
| `contract.foundations` | C4 · F1 | error | Raised by the Pipeline, not the validator: the Brand has no Figma foundations, or another file's. Nothing of the file is translated, and nothing is built. |
| `contract.versions` | C1 · S1, S9 | error | The root is a component set (or a component) with a Breakpoint property (or Device, Viewport, Screen, as Interpret reads it; other option names through `map.json` `versions`). Its versions include a Mobile (base) and a Desktop (lg or xl). |
| `contract.versions` | C1 · S1, S9, S10 | warning | A version drawn outside the widths it holds (Mobile 360 to 767 px, Tablet 768 to 1023, Laptop 1024 to 1279, Desktop from 1024; an option of another name is not read): it shows what other screens get. A variant property or option Figma named itself (`Property 1`, `Variant2`): the versions, states and presets are read by name. |
| `contract.tree` | C2 · S9 (S10 for a Tablet) | error | Each version is compared with the widest one. A layer that is missing, added, renamed, moved into another parent or of another kind is named in both versions. |
| `contract.field` | C3 · S5, S9 | error | Every shown text of the section's own layers is connected to a TEXT property of the set, in every version, and to the same one in each. Every connection names a definition of its type. A definition no layer connects to is a warning. |
| `contract.button` | C5 · S6 | warning | A frame that is not an instance, with a fill or a stroke around one short text. A heuristic: a badge looks the same. |
| `contract.button` | C5 · S6 | error | A button or link instance (one its set's `CMS:` line or `map.json` declares) that overrides its look (padding, minimum width, colours, alignment), beyond its text, its property values, its size in its parent and its prototype (which the CMS reads from no instance: a click's URL is the link field's content, the hover the style preset's): ask for a variant of its set. |
| `contract.button` | C5 · F2 | error | Raised by Translate, not the validator (J8 S8): a button or link instance whose own variant `map.json` does not map: a declared set not imported yet, or a Style option added since. Import its set as style presets (`figma/styles`) or map it; otherwise it would render as the library's default button. |
| `contract.button` | C5 · F2 | error | Raised by `figma/styles`, not the validator (review A4, CONTRACTS.md §10): a button or link set that departs from its anatomy (F2). It has no text «Label»; or, in a link, a shape other than the «Underline» (a line under another name), a «Label» underlined as a text decoration, or an «Underline» that is not a Fill-width rectangle right under the «Label» in a vertical auto layout without padding, painted with one colour, or that shows only on hover. An unbound colour or gap is Translate's `contract.token`. |
| `contract.list` | C6 · S6 | error | Two or more consecutive siblings that look like the items of one list but are not instances of one component, or of one set; or, raised by Interpret, a list whose items are on different style options of their set, whose one template would keep only the first one's look. |
| `contract.layout` | C8 · S2 | error | A frame, component or instance with children and no auto layout, and every group. |
| `contract.layout` | C8 · S2 | warning | A frame that only holds a text and paints nothing (no shown fill, stroke or effect, no padding, clip, size limit or property connection) and is its text's box, within 1 px, in every version: a wrapper the text can stand without. In a version where the frame is larger than its text, it lays it out. |
| `contract.layout` | C8 · S3 | warning | A shown frame or text with a maximum width, but an image's, a button's or link's and the content width's: a maximum keeps a layout at some widths only and leaves the rest of a wider screen empty; columns share their row as Fill. |
| `contract.content_width` | C8 · S2 | warning | Only when the foundations declare `content-width`: no frame of the widest version has its maximum width bound to it (the content grows with the screen); the root it caps draws a background (which stops at the content width too); a frame around the one it caps pads its sides (the page margin then lies outside the content width); its parent does not centre it (it sits at one side on a wider screen). Its maximum is no C8 · S3 one. |
| `contract.box` | C8 · S2 | warning | A shown layer in the flow past its parent's content box (inside its padding), when the parent neither clips nor scrolls; or an item set to Absolute position in a row that centres its items, off the row's centre line by more than 1 px. Crops, overlays, decorations and break-outs the design shows are not reported. |
| `contract.mask` | C8 · S2 | error | A shown mask layer (`isMask`): the CMS draws no mask, so it would show as a shape over the layers it masks. Crop with a frame (Clip content, with the corner radius of the crop), or bake the masked result into an image fill. |
| `contract.menu` | C16 · S11 | warning | A global with no `Menu` property whose narrowest version hides a text or an instance its widest shows, and shows a layer its widest hides: a phone menu drawn without C16, which the import leaves out. |
| `contract.menu` | C16 · S11 | error | Raised by Interpret, not the validator: a `Menu` property whose options are not Closed then Open, an Open variant that shows no layer more than its Closed one or more than one (the panel), no layer of the Closed variant whose click changes to the Open one, a toggle that is no icon instance (C15), or a list or button in the panel named like one of the bar but of another kind. Nothing of the menu is read. |
| `contract.scroll` | C19 · S12 | error | Raised by Interpret, not the validator: a `Scroll` property on a set that is no global, options other than Top then Scrolled, a version with no Scrolled variant, or a Scrolled variant that adds or lacks a layer of its Top one. Nothing of the scroll is read. |
| `contract.link` | C20 · S6 | error | Raised by Interpret, not the validator: an On click → Open link prototype on the component's root, or on a frame that is a play control or holds a button, a linked text, a play control or another such frame. No link is made. |
| `contract.overlay` | C21 · S1 | error | Raised by Interpret, not the validator: the line `CMS: overlay` on a set that is no global. It stays in the flow. |
| `contract.ground` | C22 · S2 | warning | Raised by Translate, not the validator: a frame paints a solid colour on which the keyboard ring of the tone in force (its «Ground» mode's, else the page's) reads under 3:1. The message names the tones whose ring reads there. |
| `contract.icon` | C15 · S6 | warning | An icon instance (its component declares `CMS: icon`) whose shown vectors paint more than one colour: the CMS draws an icon in its element's one colour, so the others would be lost. Draw it in one colour, or make it an image. |
| `contract.icon` | C15 · S6 | warning | A team library's icon drawn from an instance that draws it otherwise than its component (turned, flipped, or a layer overridden in more than its colour), since no instance here draws it as the component does: every instance then draws as that one. Place one instance as the component draws it, and pull again. |
| `contract.icon` | C15 · S6 | error | A team library's icon whose every instance is hidden: Figma draws only a visible layer, and the library's component is no node of the file, so the build has no drawing for it. Show one instance in a version, and pull again. |
| `contract.icon` | C15 · S6 | error | An icon instance that holds an image fill: its drawing cannot carry an image, so the build cannot draw it. Flatten the image into vectors, or make the icon an image. A text inside it is outlined on export, and draws. |
| `contract.hover` | C9 · S8 | warning | A hover variant with no prototype from its Default into it (While hovering or Mouse enter → Change to): the section's `State=Hover`, and a card's (a set's hover variant an instance of the section uses), an icon's and a button's aside (theirs is their button's). Its timing is the prototype's, so without one the hover takes the Brand's fast duration and its ease out. |
| `contract.style_name` | C10 · S1 | info | An option of a style property (C10) that is none of the usual names (§7): it names its preset in the CMS, so a name that says the look reads clearly in the CP's list. A button's or link's options are their own style presets (C5) and are not checked. |
| `contract.landmark` | C11 · S1 | warning | A global whose set's name marks no landmark, or a mark that is none (`#h2`): its root renders as a `<div>`. |
| `contract.landmark` | C7 · S1, S4 | warning | A mark on a module's set name (its root stays a `<div>`), or a landmark marked on a layer (it renders as its role's tag). |
| `contract.text_run` | C18 · S4 | error | A shown text of the widest version (whose words are the content) whose words change their colour, gradient or font beyond bold, italic and links with no text mark (a `Marks/<name>` paint or text style), or whose paint and text styles name two marks: rich text could not keep their look. A link's underline is one, and its message names `Marks/Link` (F14). |
| `contract.text_mark` | C18 · F1 | error | Raised by Translate, not the validator: words that use a text mark the Brand's Figma foundations do not have. Export the foundations again. |

**How each rule reads the design:**
- **C2.** The children of two matching layers are matched by name (a repeated name by its rank), then by text property, then one to one by position, when what is left is as many layers of the same kinds and no text pairs with one connected to another property. A layer still unmatched is looked for anywhere in the other version: a text connected to the same property, else a layer of the same name and kind. Found, it was moved; else it is missing. The kinds are text, container (frame, group), each shape type, and an instance of one component or set, whose variant may change. Sibling order may change, since CSS orders per breakpoint.
- **C3.** A text inside an instance is filled through that component's properties, and a text inside a C6 run is left to C6, so neither is checked. A text hidden in a version needs no connection there, unless a boolean property shows it. The connections' types are text → TEXT, visibility → BOOLEAN and instance swap → INSTANCE_SWAP. A snapshot pulled before J1, with no `root.definitions`, is one error. Media is only an image or video fill: a container or shape named like media (`Interpreter::MEDIA_NAME`) that paints a solid or a gradient, with no image fill on it or below it, is a stand-in and the warning `interpret.media.undeclared` (C3 · S5, 2026-11-11): give it an image fill if an editor changes it.
- **C5.** A button or link instance is one its set's description declares (`CMS: button`, `CMS: link`, read by `CmsDeclaration` as `CMS: global` is), or one `map.json` maps (its component, or a variant of its set): `Mapping::declaresButton()`, as Interpret reads it. An instance of a set neither declares, named like a button, is the error `interpret.button.unmapped` unless its set declares `CMS: container`: add the line and import the set, declare an icon `CMS: icon`, or declare a card a container (a team library's set the site cannot edit: `role: container` in the import's `overrides.json`). The heuristic's frame has shown children that are one text, of at most 40 characters on one line, and optionally vector icons.
- **C6.** The siblings have the same name, or the same name with a trailing number (`Card 1`, `Card 2`). Each is an item: an instance, a text no property declares, an image layer, or a frame that holds one of those of its own.
  - **A text connected to its own property** is a field the design declares (the Footer's `Address line 1`, `Address line 2`).
  - **Frames that only arrange instances** are a layout (08's `Column 1`, `Column 2` of `Feature` instances).
  - **A list's items share one style** (Interpret, `Lists`). A run of one set's instances becomes one list whatever its layers' names, so its items' variants must not differ in a style property; a difference in a role property (Breakpoint, State, Active, Menu) is allowed. fields-library-web's Pricing (2026-11-09) put Basic on `Style=Default` and Premium on `Style=Featured`, and Premium imported with Basic's look.
- **C7 and C11, the root's tag.** The root's mark is read from the component set's name (`TagMark`, the one reader of the marks, which a heading's layer name uses too). Only a global may mark its root, and only with a landmark. Each finding is a warning, not an error: the root still renders, as a `<div>`, so nothing breaks, but a footer without its mark leaves the page without a footer landmark (the nav takes its `<header>` from the site layout either way), and the warning says so.
- **C15.** An icon is an instance whose component declares `CMS: icon` (its set's description, or its own), read by `CmsDeclaration` as the other `CMS:` lines are. Its colours are its shown vectors' solid fills and strokes, told apart by value: a fill bound to a variable and a stroke of the same hex are one colour. A team library's icon (its component `remote` in the snapshot) is checked against the instance Extract drew it from (the snapshot's `iconInstances`, `Extractor::drawnFrom()`).
- **C1.** A version's width is its variant root's in Figma. A Desktop drawn at 1280 px or 1068 px still holds every width from 1024, so only a width outside the range warns, not one other than 1440.
- **C9.** A hover is the variant Interpret takes for one (`State=Hover`, the section's per version; a card's in the snapshot's `itemHovers`), and its prototype is the one Interpret times it by (`Looks::prototype()`).
- **C16.** A layer is hidden in a version when it, or a layer around it, is; the instances' own layers are not read. A module's phone layout is its own: only a global's bar is a menu.
- **C18.** A range's style is read from REST's `styleOverrideTable` (`inheritFillStyleId`, `inheritTextStyleId`) and named by the snapshot's `styles`; a mark is a style whose name's first segment is `Marks` (`TextMarks`).
- **C17.** A control's «Play video» is an interaction action `UPDATE_MEDIA_RUNTIME` with `mediaAction` `PLAY` or `TOGGLE_PLAY_PAUSE`, read on any layer in any version; its `destinationId` must be a layer of the same component with an image fill, matched by its Figma id in any version. The mark is TagMark's `#video`, kept out of every name the importer derives.
- **C8.** Auto layout is HORIZONTAL, VERTICAL or GRID. A child set to Absolute position is allowed, and a frame or group of vector graphics only is an icon. A mask is any shown layer with `isMask`.

**Inside instances.** C5, C6 and C8 also look inside the instances and name the component to fix, since a section is imported together with the components it uses (F0). C5 skips an instance that holds a single text: a button or a link is drawn around its own label.

**Not checked yet:**
- **The style variants** (C10), and a hover's looks: only the versions are read, as Interpret picks them, and a hover's prototype (`contract.hover`).
- **C4 and C13 are Translate's:** `contract.token` and `contract.text_style` (errors), `contract.text_size` and `contract.scale` (warnings). CONTRACTS.md §11 lists every code with its severity.
- **C7**: a component that declares no heading plans with the info `interpret.heading.none`, not an error, since a section may hold paragraphs only (an intro).
- **`interpret.versions.no_mobile`** stays: a set without a Mobile shows it beside `contract.versions`.

**Message format.** `<rule> · <step>: <what is wrong>: <how to fix it>.`
- **Example.** `C3 · S5: “Heading” has no text property: create one (e.g. “Heading”) and connect it.`
- **C2** names the layer in each version: `C2 · S9: “Heading › Title” in Desktop is “Heading › Heading 1” in Mobile: rename it “Title” in Mobile.`
- **A C5, C6 or C8 finding** in only some versions names them (`“Media” in Desktop has no auto layout`).
- **The data.** Each issue's `data` holds `rule`, `step`, `fix` (the instruction `prepare.md` gives) and `figmaId` (the layer, in the widest version that has it). Translate's contract issues hold `rule`, `step` and `fix` too, their `fix` written for the node they are on (2026-10-22).

**`figma/build`** refuses a plan with errors, as it does now. The contract's errors are in `structure.json`, so they block a build.

**`fields-library/figma/prepare <handle>`** runs the plan as `figma/plan` does, then writes `prepare.md` in the workspace (`PrepareReport`).
- **What it lists.** The method steps the component still misses, as checkboxes grouped by step, in the method's order (F0–F3, S1–S12, F5, F6). It reads every `contract.*` issue of the plan, the validator's and Translate's, and `interpret.button.unmapped` (an instance named like a button whose set neither its description nor `map.json` declares a button, a link, an icon or `CMS: container`), a step under F2, and `interpret.media.undeclared` (a layer named like media that draws a stand-in), a check under S5.
- **The instructions.** Each issue's `fix`: the validator's names its layer; Translate's is prefixed with the nodes it is on, and given once for all of them. An issue without one gives the message after its citation.
- **Warnings.** An item marked "Check" is a warning, which the build does not need.
- **When there is nothing to do.** With nothing missing it says so and gives the next command. A file the Brand does not mirror gets the step F1: export its foundations.
- **The rest of the plan.** It closes with the count of the plan's errors and warnings outside the contract.

Examples:
- "Create the text property “Title” and connect it to the text “Heading › Title” in every version."
- "Make the 3 layers “Card 1”, “Card 2” and “Card 3” in “Cards” instances of one item component (F3), whose properties are each item's fields; or, if each is a fixed element, name it after its function."

It can be pasted into Figma's AI as is. It is a report on the plan's artifacts, not a new module.

## 7. Foundations: names that translate by name

**The rule.** The Brand mirrors the file's own variables and text styles under their Figma names (F1, J3), so any of them translates, with no `map.json` entry; a value bound to a variable the foundations lack is an error (C4). The names below are the CMS's, recommended for a new file.

| Figma | Names | Becomes |
|---|---|---|
| Colour variables (collection `Color`) | `primary/50` … `primary/900`, `secondary/50` … `secondary/900` (when the brand has a secondary), `neutral/50` … `neutral/900`, `<extra colour>/50` … `/900`, `white`, `black` | the mirror's token `c-<slug>` (`c-primary-500`) |
| Spacing variables (collection `Spacing`) | `xs`, `sm`, `md`, `lg`, `xl`, `2xl` (the Brand's rhythm), and `space/<px>` for the 4 px scale (`space/2`, `space/4` … `space/192`, multiples of 4). Not a whole number (`24`), `px`, `auto`, `section` or `26px`, values the controls offer of their own, nor `base`, the Brand's base unit: the load refuses them (rename it in Figma) | the Brand's spacing token of its name (`space-24`, `lg`), so a Brand edit of the token moves every padding and gap bound to it (2026-11-21, BRAND-TOKENS.md phase 6); a padding under a border CSS draws inside the box keeps its length less the border (`translate.spacing.inset`) |
| The content width (collection `Spacing`, scoped to Width and height) | `content-width`, one per file (1280 by default) | the Brand's «Content width», which `figma/foundations` sets from it; a maximum width bound to it is the Brand's (`maxWidth` `section`) |
| Radius variables (collection `Radius`, scoped to Corner radius) | `none` (0), `sm`, `md`, `lg`, `full` (9999), or `radius/<px>` | the Brand's radius token of its name (`lg`, `radius-10`; an `xl`, `2xl` or `3xl` takes the place of the registry's fixed radius of that name), so a Brand edit moves every corner bound to it; `none` and `full` are the registry's own; `full` from half the box's smaller side; a corner larger than half the box keeps the length Figma draws (`translate.radius.clamped`), and one bound to a spacing variable its length (`translate.radius.spacing`) |
| Text styles | `display`, `h1`, `h2`, `h3`, `body-lg`, `body-md`, `body-sm`, `caption` | the mirror's text style `ts-<slug>` (family, weight, line height, tracking and case) and its size per mode, and its line height and tracking per mode when bound; the tag comes from the layer's mark (C7), never from the style |
| Font weight inside a style | 400, 500, 600, 700 | `normal`, `medium`, `semibold`, `bold` |
| Text marks: paint and text styles (C18) | `Marks/<name>`, one name per mark (`Marks/Accent gradient`) | the Brand's text mark `.fl-mark-<slug>`: its colour or gradient and its font, which the words of a text take |
| The Background tones (C22): a collection `Ground` | modes `Page`, `Tinted`, `Dark`, `Brand`; colour variables `ink-strong`, `ink`, `ink-body`, `ink-soft`, `ink-muted`, `ink-accent`, `ink-accent-strong`, `ink-surface`, `ink-surface-accent`, each mode's value the Brand's ink on that tone (figma-prepare's snippet writes them) | a frame's explicit mode: its `ground`; a layer bound to an ink: the ink token (`textColor` `ink-accent`), which follows the tone in force. Its variables are no colours of the Brand |
| Style options (C10) | `Transparent`, `Solid` (over the page), `Light`, `Dark`, `Brand` (the surface), `Default`, `Featured` (the emphasis), `Compact`, `Spacious` (the density), `Left`, `Centered`, `Right` (the alignment); another name when none says the look (`contract.style_name`, a note) | the preset's name in the CP; its handle is kept when the option is renamed |
| Version names | `Mobile`, `Tablet`, `Desktop`, `Wide` | base, md, lg, xl (D7; others through `map.json` `versions`) |
| Component set names | `<Group> / <Name>`; a global's with its landmark mark, `#nav`, `#header` or `#footer` (C11) | the import's default name (`<Name>`) and handle (its kebab case), the mark left out; a global's root renders as its landmark, a module's as a `div` |

**Button and link components.** A button or link set declares itself in its description, a line `CMS: button` or `CMS: link`, as a global section says `CMS: global`. Each `Style` option maps to a style preset through `map.json` `components` (`figma/styles`), once per library. Only an instance of a set so declared or mapped is a button or a link (C5).

## 8. Known limits

- **A layer connected to a BOOLEAN property** shows the same in every version. To hide it at one breakpoint only, hide a frame around it in that version.
- **Figma has no image property**, so an image is identified by its image fill and named by its layer (C3).
- **What Figma draws and the registry has no group for** is drawn without it, with a warning naming it: a layer's or a paint's blend mode (`translate.blend.unsupported`, drawn as normal), wrapped lines spread across the height (`translate.layout.align_content`, stacked at the start) and a grid child at the end of its cell (`translate.grid.align`, at the start). A dashed stroke is a dashed border, but CSS draws its dashes at the browser's own length (`translate.stroke.dashes`).
- **Gradients CSS cannot draw** are left out with a warning (`translate.fill.gradient`): a diamond gradient, and a radial one whose ellipse is turned in its layer (CSS's ellipses follow the box's axes; a circle may turn). Use a linear, radial or angular gradient instead.
- **A gradient follows its layer's box in Figma.** A gradient is drawn in the layer's normalized box, so a layer that grows between the design widths stretches it. CSS keeps each version's angle in degrees, so between two design widths a diagonal gradient's tilt is the version's, not stretched. A radial gradient's ellipse is in % of the box and stretches as Figma's does.
- **An imported focus ring is square on a rounded box where its layer paints** (§1, the keyboard focus the importer adds). A layer that fills a rounded frame and draws nothing of its own (no fill, stroke, effect or image) takes the frame's corners, so its ring follows them, as a shipped preset's does. One that paints keeps its own square corners, since a radius would change what Figma draws at rest: its ring draws square corners past the frame's rounded ones, or the frame's clip cuts them, and Verify's focus check reports it. Give such a layer the frame's radius in Figma, and its ring follows it.
- **A menu's icon swaps at once** (C16). The panel fades as the toggle's prototype says, but its two icons change without the dissolve: their timing would have to be written in the template, where no preset edits it.
- **An icon's change on hover** is drawn when it is a Smart animate move of the same layers (F2): the style's «Icon» moves by that distance. Another drawing on hover, or a move without Smart animate, is not: the icon keeps its drawing at rest (`styles.icon.hover`).
