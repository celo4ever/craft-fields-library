# Front-end runtime hooks

The menus, accordions, carousels and tabs of the library's components work through `data-fl-*` attributes in their markup. When you change or extend a component's markup, those attributes are what keep it working, so you need to know every one the plugin's front-end JavaScript looks for.

Fields Library ships a small runtime, loaded once from `src/js/app.js`, that drives the interactive parts of its components. Those are the nav's dropdowns and mobile menu, FAQ accordions, carousels, tabs, video players, Pricing's billing switch, the pause control of the blocks and the animations that move on their own, a form's submit button lined up with its field, a hover text swap, sticky elements, countdowns, tables of contents, popups, the motions that wait until they're in view, the Brand's scroll indicator, scroll speed and current menu link, the Sections that take over from the colours of the one before, the cursor label over a carousel, the pictures that cover a tall box, and smooth-scrolling links. It finds everything it needs to do through `data-fl-*` attributes on the rendered HTML, and it never reads a class name to decide what to do. If you wrap, eject or fork a component's template, keep these attributes and the states they start in. If you write a component of your own and want the same behaviour, add them the same way.

The runtime adds no classes of its own. Everything it changes is an attribute, such as `aria-*`, `hidden`, `data-active` or `data-fl-open`, so every look, an open or a closed one included, stays in your preset's values.

## Nav

The nav's runtime only marks state. What each state looks like is the preset's: its elements' values in the editor's **Open**, **Closed**, **Appearing**, **Scrolled** and **Hidden on scroll** tabs.

- **`data-fl-nav`** sits on the nav's root, and on an imported header's. The runtime marks it **`data-fl-scrolled`** once the page has scrolled past its **`data-fl-nav-scrolled-after`**, the preset's **Scrolled after**, and **`data-fl-scroll-hidden`** while the page scrolls down past its **`data-fl-nav-hide-after`**, the preset's **Hide on scroll after**. Without a whole number in either, they're 20px and 80px. The root's own look reads the mark (`data-fl-scrolled:`), and so does the look of an element inside it (`in-data-fl-scrolled:`), the **Scrolled** tab's **Its header**. A nav whose preset makes it sticky or fixed is measured, and the page gets that much `scroll-padding-top`, so a jump to a section's anchor stops below the bar instead of under it. The page also gets `--fl-header-offset`, the same height but none while the bar hides on scroll, which a sticky element's **Below the header** top reads. Both keep in step when the bar changes size.
- **`data-fl-dropdown="hover"` or `"click"`** sits on each dropdown item. **`data-fl-dropdown-toggle`** sits on the element that opens it, a `<button>` with `aria-expanded`, and **`data-fl-dropdown-panel`** on the panel, which the runtime marks **`data-fl-open`** while it is open. In hover mode the panel also opens on keyboard focus. In both modes, `Escape` and a click outside close it. The **`data-fl-chevron`** inside the toggle turns by its own Open look.
- **`data-fl-toggle`** sits on the hamburger button, which names the mobile menu through `aria-controls`. A click marks the menu `data-fl-open` and the button `aria-expanded="true"`. Escape closes the open menu or sub-list that holds the focus, the innermost first, and gives the focus back to its button; with the focus elsewhere, it closes every open one. The keyboard moving the focus out of an open menu or sub-list, to an element outside it and its button, closes it too, so it never stays open behind the focus. A link in it to a Section of the page closes it, written as an anchor, such as `#pricing`, or as the page's own address with one, such as `/#pricing` on the home page, the way a header on every page writes it. The page scrolls once the menu has closed, so the Section stops below the closed bar. A click or a tap elsewhere, and a popup opened from it, leave it open. A toggle's target is therefore a panel: a disclosure that sits in the page's flow and should stay open as the focus moves on needs a script of your own, or the FAQ's hook below. The hamburger's three bars carry **`data-fl-bar="1"|"2"|"3"`**, and their cross is their Open look.
- **`data-fl-toggle`** also sits on a mobile dropdown's own button, inside the mobile menu, and opens its sub-list the same way. It renders only where the nav preset's **Dropdowns on phones** is **Expand**. With **Flatten**, a dropdown is a plain link in the phone menu, or its links when it has none, and carries no hook.

A dropdown panel, a mobile menu or a mobile sub-list renders closed, without `data-fl-open`, and its preset's Closed look hides it. The runtime reads each element's starting state from what the template rendered, and it never assumes one.

## FAQs

- **`data-fl-faq-toggle`** sits on the question `<button>`, with `aria-expanded` and `aria-controls` pointing at the answer panel. The panel needs a matching `id` and `role="region"`, and it renders closed, with `aria-hidden="true"`.

Opening a FAQ sets the button's `aria-expanded="true"`, the panel's `aria-hidden="false"` and marks it `data-fl-open`. Closing reverses it. How the panel opens and closes, and how the icon turns its plus into a minus, are your preset's: the panel's **Closed** look and the icon's **Open** look, with their transitions. Each FAQ item opens and closes independently.

## Carousel and hero carousel

- **`data-fl-carousel="wrapAround autoPlay"`** sits on the carousel's root and lists only the behaviours that are on, any subset in that order. The hero carousel variant always adds the token `fill`.
- **`data-fl-carousel-viewport`** and **`data-fl-carousel-track`** mark the root's viewport and, inside it, the track whose children are the slides.
- **`data-fl-carousel-src`** and **`data-fl-carousel-srcset`** hold the `src` and `srcset` of each slide's image after the first, on the site, so the hidden slides download nothing with the page. The runtime gives them back as the carousel is about to show each slide: the slides in view at once, once the carousel is within half a screen of the window, and the slides beside them once those have loaded. If you print a slide's image yourself, print the first as usual and the others with these two attributes in place of `src` and `srcset`.
- **`data-fl-carousel-control`** sits on each control the template renders before the viewport. The controls are `rotation` (with autoPlay), `prev` and `next` (where the preset shows its Arrows), and `dots` (where it shows its Dots, one button per slide). They render hidden, and the runtime shows them. Their look is the preset's, set on the elements **Rotation control**, **Arrows**, **Dots** and **Dot**, whose **Current slide** look is the current slide's dot.

The runtime starts one [Embla Carousel](https://www.embla-carousel.com/) per root, with the named options. Embla is MIT-licensed, and your site's `src/js/app.js` file passes it to the runtime together with its Autoplay plugin, with `init(document, { EmblaCarousel, Autoplay })`. Both come from the npm packages `embla-carousel` and `embla-carousel-autoplay`. The `fields-library/install/frontend` command puts both in a new site's `package.json` file, or prints the `npm install` command to run when your site already has one. The carousels follow the WAI-ARIA carousel pattern:

- **A carousel with autoPlay moves every 3 seconds.** It pauses while the pointer is over it. It stops when keyboard focus enters it, or when a visitor drags it or presses an arrow or a dot, and its first control starts and stops it (WCAG 2.2.2). It doesn't start for a visitor who asks for reduced motion, nor at a width where the preset hides that control.
- **Screen readers hear a region of slides,** each named "2 of 5", and the slide that comes into view, except while the carousel moves by itself.
- **Each dot has a target of 24 pixels** (WCAG 2.5.8), though it still shows as a small dot.

## Tabs

The library's Tabs component uses these hooks, and so does any component imported from a Figma design with an "Active" property, such as a set of steps.

- **`data-fl-tabs`** sits on a group's root and groups everything inside it. Groups can nest.
- **`data-fl-tab="<key>"`** sits on each trigger, which is a button, or the item itself when there is no separate panel. The key must be unique within its group.
- **`data-fl-tab-panel="<key>"`** sits on each panel and matches a trigger's key. A key can have more than one panel.
- **`data-fl-tab-header="<key>"`** goes on a button inside a heading that sits over a panel, not inside the panel itself. Where only headers render and no tab list does, the whole group becomes an accordion with one panel always open, so the same markup works both ways.
- **`data-fl-tabs-default="<key>"`** (optional, on the root) picks the key shown at the start when no trigger is marked `data-active` in the markup. Without it, the first trigger starts active.
- **`data-fl-tabs-activate="hover"`** (optional, on the root) also activates a tab when the pointer hovers its trigger, besides clicking it.

The runtime fills in missing `id`s, wires up `role="tab"` / `role="tabpanel"` / `role="region"` as the WAI-ARIA tabs and accordion patterns call for, and handles the arrow keys, `Home`, `End` and clicks. The active trigger and panel carry `data-active`. Style the active look with the `data-active:`, `has-data-active:` or `group-data-active/<name>:` variants in your preset, rather than with a runtime-added class. A panel that should fade in on activation needs `motion-safe:starting:opacity-0` in its classes, so a visitor who asks for reduced motion sees it appear at once.

## Video

A block's video plays in one of two ways, chosen in its **Plays as** field. A player loads nothing until a visitor presses play, and a silent loop plays by itself once a visitor scrolls near it. A YouTube or Vimeo link always plays as a player.

- **`data-fl-video="player"`** or **`"loop"`** sits on the `<video>`. A player renders with `controls` and `preload="none"`, so without the runtime it's still a working native player. A loop renders `muted loop playsinline preload="none"` with its file in **`data-fl-video-src`**, so nothing of it downloads with the page. The runtime loads it and plays it as it comes within half a screen of the viewport, and pauses it out of view. A loop also renders `tabindex="-1"`: a video without its native controls is no stop for the Tab key, which Firefox would otherwise make of it, and its pause button is its control. A video with its native controls always is one.
- **`poster`** is on a loop or a player only in the page's first block, so the first screen shows it at once. Elsewhere the runtime picks the poster from **`data-fl-video-poster`** (its sizes, like a `srcset`) as the video nears the viewport: the smallest one sharp at the box's size on that screen, counting how much a video that covers its box is cropped (**`data-fl-video-ratio`**). Where the first block's poster stays on screen, because the loop is paused or the browser won't play it, the runtime swaps in that sharper one once it has loaded.
- **`data-fl-video-sources`** sits on a player or a loop whose video has [renditions](videos.md) beside it. It holds a JSON list of the video and each rendition, each with its address, its type with its exact codecs, its size, its bitrate and its frame rate. The runtime plays the narrowest of them that's sharp at the size the video is drawn on that screen, in AV1 where the device decodes it in hardware and in H.264 elsewhere. A player keeps its own file in `src`, so it still plays without the runtime, and takes the chosen file the first time it comes near the viewport, so a player in a tab or a popup that opens later chooses for the size it has once it shows.
- **`data-fl-video="embed"`** sits on the box of a YouTube or Vimeo link, with **`data-fl-video-src`** (the provider's player address, in its privacy mode) and **`data-fl-video-title`** (the frame's title). The box shows the poster, and nothing from the provider loads until a visitor plays it.
- **`data-fl-video-play`** sits on the play button, a `<button>` whose `aria-controls` names the video or the box. While it shows, the runtime takes the player's native controls away and gives the video `tabindex="-1"`, unless your markup gives it one, so the Tab key goes to the button. When it's pressed, it hides, the video plays with its controls and takes the focus, and an embed gets its `<iframe>`. The runtime then takes back the `tabindex` it gave, so the Tab key reaches the video's controls again.
- **`data-fl-video-pause`** sits on a loop's pause button, named «Pause background video» on a block's background video and «Pause video» elsewhere, which renders `hidden` with `aria-pressed="false"`. The runtime shows it, and pressing it pauses or plays the loop again. For a visitor who asks for reduced motion, the loop starts paused and shows only its poster until it's played. A loop with no poster shows its first frame, and Firefox and Safari download its file to show it.
- **`data-fl-video-layer`** sits on a player that fills its block behind the design's own layers. When it plays, the runtime hides those layers so nothing covers it.

## Pricing

Where a Pricing preset shows its billing switch, a visitor can show every plan's yearly price instead of its monthly one.

- **`data-fl-pricing`** sits on the block's root.
- **`data-fl-pricing-switch`** sits on the switch, a group named "Billing period". It renders `hidden`, so a page without the runtime shows no button that does nothing. The runtime shows it.
- **`data-fl-pricing-period="monthly"`** and **`"yearly"`** sit on its two buttons. The pressed one carries `aria-pressed="true"` and `data-active`. On the site, the monthly one starts pressed.
- **`data-fl-pricing-price="monthly"`** and **`"yearly"`** sit on each price row of a plan with a yearly price, and the row of the period not pressed renders `hidden`. A plan without a yearly price has one row and no hook.

A press, by click, Enter or Space, shows its prices in that block only. The switch adds no class, so style the pressed button with the `data-active:` variant.

## Moving blocks

Brands › Scroll and the Testimonials scroll and vertical columns move on their own, and each has a pause control, so a visitor can stop them (WCAG 2.2.2).

- **`data-fl-marquee`** sits on the block's root. The runtime sets it to `playing` or `paused`.
- **`data-fl-marquee-track`** sits on each element that moves, and its `animate-*` class comes from the preset.
- **`data-fl-marquee-control`** sits on the pause control, a button named "Pause animation" with `aria-pressed`. It renders `hidden`, and the runtime shows it.

The runtime starts the strip, so without it the strip stands still. It also stops while the pointer is over it, or focus is inside it on anything but the control. If an `item` block of yours wraps a logo in a link, the strip stops while that link has focus. For a visitor who asks for reduced motion, the control starts pressed and the strip stands still until they press play.

> [!NOTE]
> A preset can hide the pause control. The strip then keeps moving and stops only under the pointer, so a visitor with a keyboard or a phone has no way to stop it, which WCAG 2.2.2 asks for. The plugin's presets show it.

## Animations

A block's **Animation**, a scene pasted into one of its image slots, moves on its own, so it has a pause control too.

- **`data-fl-animation`** sits on the scene's box, which holds the scene in a shadow root of its own. The runtime sets it to `playing` or `paused`.
- **`data-fl-animation-control`** sits on the pause control beside it, a button named "Pause animation" with `aria-pressed`. It renders `hidden`, and the runtime shows it, pressed for a visitor who asks for reduced motion.

Without the runtime the scene still plays, except for a visitor who asks for reduced motion. Running `init` again keeps the visitor's choice.

## A submit button beside its field

When a form's submit ends its last row, as in a one-line newsletter, the forms adapter puts **`data-fl-form-inline`** on the button's wrapper. The runtime measures how far the field's input sits below the top of the row and pads the wrapper by that much (`--fl-form-inline-offset`), so the button lines up with the input under any Brand. It measures again when the row changes size, as when an error shows, so the button stays put. A preset that aligns those buttons otherwise keeps its own alignment, and without the runtime the form keeps the forms plugin's layout.

## Hover text swap

No markup of your own is needed. The hover animation **Text swap** compiles to the class `fx-text-swap` and the classes that slide its layers. The runtime wraps that element's content in those two layers and measures how far they travel, the element's height, as the pointer or the keyboard focus enters. The Brand's **Counter (roll)**, under **Navigation and link hover** or **Button hover**, gives the links or buttons it moves the same class, and the Brand's CSS slides their layers.

## Sticky elements

- **`data-fl-sticky`** sits on any element whose preset makes it sticky, at any screen size. The plugin writes it; a template doesn't.
- The runtime marks it **`data-fl-stuck`** while it sticks: from the moment the page scrolls it to its top (or bottom) inset until it leaves that line. A header at the very top of the page is not stuck until the page scrolls. Its **Stuck** look, and the **Inside a stuck element** look of what it holds, style that mark.

## Countdowns

- **`data-fl-countdown`** sits on a Countdown block, with **`data-fl-countdown-end`**, the moment it ends as an ISO time in UTC. Each unit's number carries **`data-fl-countdown-unit`** (`days`, `hours`, `minutes` or `seconds`), inside a `role="timer"` group.
- The runtime writes the time left every second, and marks the block **`data-fl-ended`** at zero. A block whose end had passed when the page rendered comes marked already. Its **Ended** look, and the **Inside an ended countdown** look of what it holds, style that mark: by default the units go and the block's message shows.
- **`data-fl-countdown-control`** sits on its pause control, a toggle named "Pause countdown" with `aria-pressed`. It renders hidden, the runtime shows it, and pressing it stops the countdown until it is pressed again.
- Where the preset shows no days unit, at one width or at all of them, the hours count every hour left, such as 79 for 3 days and 7 hours. When the days unit is hidden at every width, the server writes the hours that way too.

## Tables of contents

- **`data-fl-toc`** sits on a Table of contents block's navigation, and **`data-fl-toc-link`** on each of its links, whose `href` is a Section's anchor.
- The runtime marks the link to the Section in view **`aria-current="true"`** as the page scrolls; its **Current** look styles it.
- A click on its link scrolls the Section to just below the header, and below the index's own sticky bar when it sits in a Section on **Sticky bar**.

## Popups

- **`data-fl-popup`** sits on a popup's `<dialog>`, a section on a Popup preset, whose id is its anchor. Its preset's options are its `data-fl-popup-opens`, `-delay`, `-depth`, `-shows` and `-days`.
- A link to its anchor or the page's address opens it as a modal, and so do its preset's triggers, as often as its frequency allows. The runtime marks it and its panel **`data-fl-open`** while open, which its **Closed** and **Appearing** looks read.
- Its Close button (**`data-fl-popup-close`**), a click outside its panel and Escape close it, and the focus goes back to the link. The page behind keeps still while it's open.

## Motion

- **`data-fl-motion`** sits on an element whose preset plays its motion **When in view**. The plugin writes it; a template doesn't.
- The runtime marks the page **`data-fl-motion-ready`** and holds each such element at the start of its motion until it first scrolls into view, then marks it **`data-fl-in-view`** and it plays. Without the runtime, every motion plays as the page loads.
- A motion that plays on load, or on hover, needs no mark: its class plays it, and only for a visitor who hasn't asked for reduced motion.
- A motion that plays **With the scroll** needs no mark either: its class has the scroll drive it, with or without the runtime.

## The Brand's motion system

The [motion system](../brand/motion.md#the-site-s-motion-system) on the Brand's Motion tab moves the elements a preset gives a part, and the links and buttons a style dresses, as [Motion](../presets/motion.md#a-part-in-the-brand-s-motion-system) explains. Its looks are the Brand's CSS, and the runtime adds three things to it.

- **`data-fl-scroll-progress`** sits on the scroll indicator the Brand's **Scroll indicator** draws. The plugin writes it after the page's header, the library's nav or an imported header, hidden from assistive technology; a template doesn't. The runtime writes how far the page has scrolled on it as **`--fl-scroll-progress`**, from `0` at the top to `1` at the bottom, as the page loads and as it scrolls, at most once a frame. The percentage's text carries **`data-fl-scroll-percent`** and reads `00%` to `100%`. From a tablet's width up, the **Side rail** stands in for the browser's scrollbar, unless **Hide the browser's scrollbar** is off. A click on it scrolls the page to that point, and a drag scrolls along; while it is held it carries **`data-fl-dragging`**. Without the runtime the indicator stays at its start, and a side rail that hides the browser's scrollbar scrolls nothing.
- The Brand's **Scroll speed**, **Gentle smoothing** or **With inertia**, writes **`--fl-sys-pace`** on the page's root, and the runtime then glides the page as a mouse wheel or a trackpad scrolls it. It needs no markup. Touch, the keyboard, a pinch, a sideways scroll, an element under the pointer that can still scroll, an open dialog and a page a popup holds still are left to the browser, and so is everything for a visitor who asks for reduced motion. Any other scroll ends the glide where the page stands, so the keyboard and finding a word in the page work as without it. A link to a Section of the page glides there at the same speed, unless **Links to a Section glide** is off, which lands it at once.
- **`data-fl-current`** sits on a menu link whose preset gives it the part **Menu link**, while the Brand's **Navigation and link hover** is **Underline**, **Centred line**, **Active dot** or **Solid block**, which draw the current link. The plugin writes it; a template doesn't. The runtime marks the link to the page itself **`aria-current="page"`** as the page loads, unless your markup gives it an `aria-current` already, and, of a nav's links to Sections of the page, such as `#pricing` or `/#pricing` on the home page, the one to the Section in view **`aria-current="true"`**, as it marks a table of contents' link. The header is the same on every page, so the plugin never writes the mark itself: a cached header would name the wrong page.

## Color from the Section before

- **`data-fl-before`** sits on the root of a Section whose preset turns on **Color from the Section before**. It holds the Background tone of the Section before it (`page`, `tinted`, `dark` or `brand`), or `none` when there is no colour to hand on: when either Section paints a picture, a video or a gradient, or for a popup. The page's first Section takes none. The plugin writes it; a template doesn't.
- With a tone, the root's `style` carries **`--fl-before-bg`**, the background of the Section before, and **`--fl-hand-switch`**, the point of the change at which its texts switch, each also as `-sm`, `-md`, `-lg` or `-xl` where it changes.
- The runtime marks the root **`data-fl-hand="before"`** while its top is below the middle of the screen and **`"own"`** once it's above. The stylesheet changes the colours between the two over the Brand's **Page** duration. Without the runtime no Section carries the mark, and each shows its own colours.

## Cursor label

- **`data-fl-cursor`** sits on a carousel's viewport or a card's link whose preset gives it a **Cursor label**, with the label's name, `drag` or `view`. The plugin writes it; a template doesn't.
- **`data-fl-cursor-layer`** sits on the page's label, a Section on a Cursor label preset in Library · Popups, and **`data-fl-cursor-label`** on its label, which carries each label's translated text as `data-fl-cursor-text-drag` and `data-fl-cursor-text-view`.
- **`data-fl-card-link`** sits on a card's link as a whole: an empty link over an Entries card, named by the card's title.
- While a mouse is over the viewport or the card's link, and not over a text, a form field or a control in it, the runtime writes the pointer's place as **`--fl-cursor-x`** and **`--fl-cursor-y`** on the layer, at most once a frame, sets the label's text, and marks the layer and its label **`data-fl-open`**, which the label's **Closed** look reads. It shows nothing for a touch or a pen, on a device without a fine pointer that hovers, or for a visitor who asks for reduced motion, and never changes the system's pointer.

## Pictures that cover a tall box

No markup of your own is needed for a library component. A picture that covers a box whose height its preset doesn't state, such as a Section's background image behind its text, carries **`data-fl-cover-ratio`**, its file's width over its height. Its `sizes` reckons the box from the screen's height, and a Section with a lot of text is taller than the screen on a phone. Once the page is laid out, and again whenever the box grows, the runtime measures the width the picture is drawn at. Where that is wider than its `sizes` gives, it sets `sizes` to that width, so the browser loads a file sharp enough for it. A picture whose `sizes` already covers its drawing is left alone, so it loads what it did. Without the runtime, `sizes` stays as the page gave it. In a template of your own, pass `fl.imageSizes()`'s `cover` as this attribute ([Twig reference](twig.md#fl-imagesizes-c-nodeid-asset-dims)).

## Smooth scroll

No markup of your own is needed here either. Every link on the page whose `href` is a same-page fragment, such as `#section`, or the page's own address with one, such as `/#section` on the home page, takes the page to the matching element, if one exists: gliding at the Brand's **Scroll speed** while it's **Gentle smoothing** or **With inertia**, else in the browser's smooth scroll, and at once when the Brand's **Links to a Section glide** is off. Anything else is left to the browser, and so is a click on such an address that opens it in a new tab or window: with Ctrl, Cmd, Shift or Alt held, with the middle button, or on a link with a `target`. Under a sticky nav, the jump stops below the bar. For a visitor who asks for reduced motion, the jump is instant, even where your CSS sets `scroll-behavior: smooth`. As the browser's own jump does, the address takes the fragment and the target takes the focus, so the next Tab continues from it; after a click with a mouse, a pen or a finger, it shows no focus ring. A click another script has already handled, such as a table of contents link, is left alone.

## Start the runtime

Your site's `src/js/app.js` file starts the runtime once the page has loaded, and hands it Embla Carousel:

```js
import '../css/app.css';
import EmblaCarousel from 'embla-carousel';
import Autoplay from 'embla-carousel-autoplay';
import { init } from '../../vendor/celo4ever/craft-fields-library/resources/runtime/index.js';

init(document, { EmblaCarousel, Autoplay });
```

The `fields-library/install/frontend` command writes this file with the right path to the plugin. Three more things are useful to know:

- **It starts once your stylesheets apply.** Your layout may print the script before its CSS, as Vite's Craft plugin does, and Safari then sometimes runs the script first. The runtime waits for a stylesheet still loading, so nothing it builds or measures plays a transition from an unstyled start. The page isn't painted before a stylesheet in its `<head>` anyway, as the installation links yours, so this delays nothing a visitor sees. A stylesheet loaded without holding the first paint, such as Vite's Craft plugin's `media="print"` default, isn't waited for.
- **Calling `init` again is safe.** If your own script inserts Fields Library markup after the page loaded, call `init(element)` with the new element, and its carousels, tabs, navs, pricing switches, moving blocks, animations, videos, sticky elements, countdowns, tables of contents, popups, motions, hand-off Sections, the cursor label, covering pictures and inline submit buttons start. What already started isn't started twice.
- **Smooth scrolling can be turned off.** If your site scrolls same-page links with a script of its own, start the runtime with `init(document, { …, smoothScroll: false })`, and those links are left to the browser. A link followed from the open phone menu still closes the menu, and the runtime scrolls once it has closed.

In the preset editor's preview, every change you make re-renders the block, which swaps its markup for new markup. The runtime starts on the new markup by itself. A script of your own, such as a component's counter or map, hears about it through the `fl:render` event, which bubbles up from each new block. Listen for it on the document, and start your script on `event.target` too. [A component of your own](../extending/own-component.md) shows how. The event never fires on the site, where markup isn't swapped.
