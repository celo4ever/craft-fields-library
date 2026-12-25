# Hover

A hover look is how an element changes while the visitor's pointer is over it, and it doesn't have to be over the element itself. For example, an image can zoom when the pointer is anywhere on its card, or an arrow can move when it's anywhere on the block.

## The Hover tab

Select an element and switch the panel from **Base** to **Hover**. The Hover tab shows only the settings that can change on hover, and the preview shows the element hovered, so you see the result as you set it. These settings can change:

- colours: background, text, border, outline, underline, and an icon's fill and stroke;
- stroke, shadow, opacity, blur and background blur;
- scale, rotation, slant and movement;
- the motion it plays, which [Motion](motion.md) describes.

Set a value here as you would on **Base**. It applies while the pointer is over the element, at the breakpoints where you set it. **Scale** also takes an exact percentage, such as 101.8 % for a slight zoom between its steps.

The first hover value you set also adds a transition, so the change animates instead of jumping. The transition is **Only what changes**: it animates only the properties the element's states change, such as its colour or its scale. It runs at **Brand fast** with **Brand ease out**, the Brand's [Timing](../brand/motion.md#timing), in the Motion tab's **Timing tokens**. Other states start other timings: a change of state, such as an active tab or an open panel, takes **Brand base**, and something that appears takes **Brand slow**. Change it in the **Transition** section, with **Transition**, **Duration**, **Easing** and **Delay**. **Easing** also has **Overshoot**, which runs a little past the end and back. On a panel, it lets what the panel holds settle into place as it opens: give the panel a **Move Y** in its **Closed** tab and **Overshoot** as its **Easing**, and a plain curve in the **Closed** tab's own **Easing**, so it closes without a bounce. A height that grows with **Rows**, as a FAQ's answer opens, stops at its content, so it never overshoots. An element whose states change nothing has nothing to animate, so it takes no transition, and its **Duration**, **Easing** and **Delay** wait until a state look gives it a change. A focus ring is the exception: it appears at once, as [Keyboard focus](#keyboard-focus) explains. A visitor who asks their system for reduced motion sees every change at once: the transition runs only for the others.

A button or a link has three more tabs, **Focus**, **Disabled** and **Pressed**, for its look while it has the keyboard focus, is turned off or is being pressed. Every button and link of a block, such as a tab of the Tabs block or a table of contents link, has **Focus** and **Pressed** too. A box that holds a button or a link has the **Focus** tab too, for its look while that button or link has the focus. Scale, rotation and movement change there too, so a button can shrink a little while it's pressed. A form's fields have states of their own too. A tab of the Tabs block has **Active**, its look while its panel shows, and so do the buttons of the Pricing block's billing switch, while their prices show. A carousel's dot has **Current slide**, its look while its slide is in view.

Other elements have a tab for each look the page's script gives them: **Open** on a FAQ's question or the nav's menu button, **Paused** on a pause control, **Scrolled** and **Hidden on scroll** on the nav, **Scrolled** also on the elements inside it, **Ended** on a countdown and **Current** on a table of contents link. Each tab shows only on the elements that take it, and [The runtime](../reference/runtime.md) describes what sets each look.

A block that can show a background video (Content, CTA, Hero and the Section, a popup included) has **With a background video** on the element the video fills: the block's root, a CTA's **Card**, a popup's **Panel**. It applies whenever the block has a background video, playing or paused, and only **Bottom padding** takes it. The video's pause control sits at the block's bottom right, so a preset whose picture or text reaches that corner adds **Bottom padding** there, and the control never covers it: the shipped presets that need it keep 60 px. If your preset draws a divider at the block's bottom, also raise the background video's pause control above it with its **Bottom** under **Position**, so the control sits over the video it controls. **Slant band** and **Wave band** put it 52 px up, 76 px from md.

## What the hover follows

**Activates on**, at the top of the Hover tab, says where the pointer has to be for the element to change:

| Choice | The element changes when the pointer is over… | Offered on |
|---|---|---|
| **This element** | the element itself | every element |
| **The item** | the card or list item it sits in | elements inside a card or a list item |
| **The component** | the whole block | elements of a module or a global, below its root |

So a card's image can zoom when the visitor points anywhere on the card, or a Hero's arrow can move when the visitor points anywhere on the Hero. When you switch the choice, the element's hover values move with it, so you don't have to set them again. The **i** button next to **Activates on** shows what each choice does.

![The Hover tab of the Hero's title: Activates on, with This element and The component](../images/hover-activates-on.png)

## Buttons on a hovered card

A button or a link takes its whole look from its style preset, as [Style presets](style-presets.md) explains, so you don't recolour it on a card's hover. You swap its style instead. Under **The item** or **The component**, **Style preset while hovered** gives it another style while its card or block is hovered. For example, a dark button can turn light when the visitor points at its card. **Keep its own style** leaves it as it is.

## Dim the other items

An item of a list, such as an Entries card, a feature or a pricing plan, has an **Another item hovered** tab: its look while the visitor points at another item of the same list. Set **Opacity** there, such as 60 %, and when the visitor points at one card the others fade, while the card under the pointer keeps its own look. Pointing at the block's heading, or at the gap between the items, fades none. The tab is on the elements a block marks as its items: the items of Entries, Features and a table of contents, Pricing's plans, Timeline's events and a block's buttons, and in an import, a card with a hover of its own. Its first value adds a transition, as a hover's does.

The items must be the list's own children, side by side in the same element, as every library block and import writes them. In a template of your own that wraps each item in another element, the wrapper is what sits side by side, so mark the wrapper `item` in the component's manifest instead, as [A component of your own](../extending/own-component.md) marks its store. In Pricing, the featured plan is an element of its own, **Featured plan**: give it the same value as **Plan**, since an item fades only while the pointer is on an item with the same value. Like every hover, the look applies only on a device with a pointer: a tap on a phone fades nothing.

## Keyboard focus

A visitor who moves through the page with the Tab key sees the **Focus** look of the element they reach, so give each hover look its focus look:

- **Focus** › **This element** styles a button or a link while it has the keyboard focus. Every element a visitor can focus has **Outline style**, **Outline width**, **Outline offset** and **Outline color** to draw a focus ring, and **Outline offset** puts the ring inside the box or outside it with a gap. Unlike a shadow, an outline stays visible in a system's high-contrast mode. A ring follows its element's corners, so an element that fills a rounded box, with no padding between them, takes the box's **Border radius**: otherwise its ring draws square corners past the box's rounded ones.
- **Focus** › **Over an image** styles a button or a link while it has the keyboard focus over a photo or a video: inside a block with a background image or video, inside an element whose preset gives it a background image, or over a hero carousel's slides. It wins over **This element** there. Everything inside such an element counts as over the picture, including a card that paints its own colour in front of it. It holds the ring's settings: **Outline style**, **Outline width**, **Outline offset**, **Outline color** and **Shadow**. A picture drawn as an image of its own, such as a Content block's image, doesn't count: a button beside or over it shows its **This element** ring.
- **Focus** › **The item** styles an element while its card, or anything in the card, has the keyboard focus, as **Hover** › **The item** does for the pointer. A button there takes **Style preset while focused**.
- **Focus** › **Something inside** styles a box while a button or link inside it has the keyboard focus. Give it the box's own hover look, so a visitor on the keyboard sees what one with a pointer sees: a FAQ's question box, for example, takes its hover background while its question has the focus.
- In a button or link style, **Focus** › **The button** (or **The link**) moves or colours the style's icon while the button has the keyboard focus, as **Hover** › **The button** does.
- In a form, **Focus** › **Its control** styles an option while its checkbox or radio has the keyboard focus, or a link in its text does ([Formie](../integrations/formie.md#focus-errors-and-disabled)).

A hover animation plays on the keyboard focus too.

The shipped presets do this already: every button, link, tab, field, control and form option draws a 2 px ring in the ground's accent ink, 2 px outside it, or just inside it where an edge would clip it (in a row that scrolls sideways, in a popup and in the comparison table's scroll area), and takes its hover look on the focus. The ring appears at once, at its full size and in its colour: an outline's width and offset change at once in every state, and its colour fades only between two looks that aren't focus looks, such as an element's base and hover. A new preset starts with that ring on every element a visitor can focus. A new button or link style starts with it under **This element** only: give it the two-tone ring under **Over an image**, as below, or run `presets/keyboard-looks`, which adds it. A button style also shrinks to 97 % while pressed.

A control that sits over a photo, a video or an animation draws a ring in two tones instead: a black outline with a white band against it. No single colour shows on every pixel of a photo, but one of two tones that far apart always does. That ring is on a carousel's arrows, dots and pause button, a video's pause button, a background video's pause button, an animation's pause button and the pause button of a scrolling logo strip, whose logos pass under it. The shipped button and link styles draw it under **Focus** › **Over an image**, so a button over a hero's photo or a section's background video shows it, and the same button on a plain ground shows the accent ring. In a high-contrast mode the system drops the white band and keeps the outline. To draw it on a control of your own, under **Focus** › **This element** (or **Over an image**, for a style that also sits on plain grounds) set **Outline style** Solid, **Outline width** 2px, **Outline offset** Outside 2px, **Outline color** black from **Fixed colours** and a **Shadow** of `0px_0px_0px_2px_#ffffff`. Where a box around the control would cut a ring drawn outside it, set **Outline offset** Inside 2px and a **Shadow** of `inset_0px_0px_0px_4px_#ffffff` instead.

### Give your own presets the keyboard looks

Presets that you made, and shipped presets that you edited, keep what you saved when you update the plugin. To give them the looks a shipped preset has now, run the `presets/keyboard-looks` command:

```bash
php craft fields-library/presets/keyboard-looks --dry-run
php craft fields-library/presets/keyboard-looks
```

The command adds only the looks a preset lacks and keeps every value you set. An element that draws a focus ring of its own keeps that ring, and the dry run lists it with `=`. A button or link style of yours takes the two-tone ring under **Focus** › **Over an image**, unless it draws a ring of its own or already has a look there. The command replaces only the rings the plugin itself wrote, each only when every value is still as the plugin wrote it:

- **The old box-shadow ring**, which versions before 1.10.0 wrote on carousel controls and pause buttons: a **Shadow** of `0px_0px_0px_2px_#1199ff`, `0px_0px_0px_3px_#1199ff` or `0px_0px_0px_5px_#1199ff` with **Outline style** None, both under Focus. It becomes the ring the element draws now.
- **The Brand's ring on a control over a photo, a video or an animation**, which the plugin wrote there before: 1.10.0 to 1.11.0 on most such controls, and up to 1.12.0 on the pause button of a scrolling Brands strip: under Focus, **Outline style** Solid, **Outline width** 2px, **Outline offset** Outside 2px (or Inside 2px) and **Outline color** Accent, with no **Shadow**. It becomes the two-tone ring.

The dry run lists each ring it would replace with `~` and its old values. Run the dry run first and read those lines, because running the command is your consent to them. A ring that differs in any value is yours, and the command keeps it. The command leaves the shipped presets you haven't changed to `presets/install`, and your imports to `figma/keyboard-looks`. It also leaves the presets of a component you imported from Figma before 1.12.0 that has a video, because that component doesn't say which of its controls sit on the video, or its presets give them no ring. It lists them with the commands that rebuild the component first, as [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring) describes. A preset you made of an imported component keeps the media ring it has, on whichever side: if the box around a control cuts it, set it inside as above.

A component you imported from Figma before 1.13.0 doesn't say on which side its focus rings are drawn. The import draws a ring inside where the edge of a box that clips would cut it, and the command reads that side from the component. Rebuild each such component before you run the command, with `php craft fields-library/figma/plan <handle>` and `php craft fields-library/figma/build <handle>`; the rebuild changes only its `component.php`. Without it, the command draws a ring it adds outside, where the box cuts it, and it doesn't list the component.

## Hover animations

**Hover animation** adds an effect that no single property can make:

- **Animation**, for an element: **Fill slide**, **Icon slide** or **Text swap**.
- **Link animation**, for a link: **Underline slide**, **Underline rise**, **Icon slide** or **Text swap**.

Both also offer **None**, no animation. In a Button style or a Link style, the animation also decides whether the Brand's motion system moves the style's buttons and links. Left unset, every button the style dresses plays the Brand's [**Button hover**](../brand/motion.md#the-site-s-motion-system), and every link its **Navigation and link hover**, once the Brand picks one. An animation of the style's own, or **None**, keeps the style's look and ignores the Brand's choice.

Once you choose one, its parts appear under it, each starting at the animation's own value:

- **Fill colour**, for a fill slide.
- **Grows from**, the side a fill or an underline grows from.
- **Icon distance**, how far an icon slide moves the icon.
- **Gap in the layers**, the space between the label and its icon in a text swap.
- **Animation duration** and **Animation easing**, for every animation.

The **Background** section of the Hover tab can also swap the element's background image. Animations and the hover background image belong to the element itself, so they're only offered under **This element**.
