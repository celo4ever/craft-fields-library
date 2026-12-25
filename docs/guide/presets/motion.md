# Motion

A motion makes an element move on its own. A title fades in as the page opens, cards rise one after another as the visitor scrolls to them, or an arrow wiggles while its card is hovered. You give an element its motion in the preset, so every block on that preset moves the same way, and the motions themselves belong to the Brand, so the whole site shares one set.

## Give an element a motion

Select the element in the preset editor and open the **Motion** section of the panel. For example, to make a Features block's cards rise into view one after another:

1. Select the card element, **Item**.
2. In **Motion**, choose **Rise**.
3. In **Plays**, choose **When in view**.
4. In **Stagger**, choose **Brand**.
5. Click **Play the motion** to see it again in the preview.

Each card now waits at the start of its motion until it scrolls into view, and then rises one stagger step after the card before it: 60 ms, unless you change **Stagger step** in the Brand's [Timing](../brand/motion.md#timing).

The **Motion** list offers the Brand's motions:

| Kind | Motions |
|---|---|
| Entrances | Fade in, Rise, Drop, Slide in from the left, Slide in from the right, Pop, Zoom out, Blur in, Reveal upward, Typing |
| Attention | Wiggle, Shake, Bounce |
| Loops | Pulse, Float, Spin, Blink |
| With the scroll | Parallax 5%, Parallax 10%, Parallax 15% |

A motion you add to the Brand appears in the list too, as [Brand motions](../brand/motion.md) explains.

## When and how it plays

A motion plays as the page loads, unless **Plays** is **When in view** or **With the scroll**. When in view, it waits until the element first scrolls into view, which suits an element far down the page, because a motion that plays on load has already finished by the time the visitor gets there.

**Plays: With the scroll** has the scroll drive the motion instead of a clock. It moves as the element crosses the screen, and goes back as the visitor scrolls up. That's what a [parallax](#parallax) needs.

Each motion has its own duration, easing and number of runs. You change them for one element with these settings, which show once the element plays a motion on load or in view:

- **Duration** sets how long one run lasts, from 150 to 3000 ms, or any duration in **Exact**.
- **Delay** sets how long the motion waits before it starts, from 0 to 1500 ms, or any delay in **Exact**.
- **Easing** sets how it speeds up and slows down: **Linear**, **Ease out**, **Ease in and out**, **Spring**, **Overshoot**, or the Brand's **Brand ease out** and **Brand ease in and out**, from the Brand's [Timing](../brand/motion.md#timing).
- **Repeats** sets how many times it runs: **Once**, **Twice**, **3 times** or **Forever**.
- **Stagger** delays each item of a list after the one before it: **Brand** follows the Brand's stagger step, or choose 50 to 300 ms. The items that come into view together count from the first of them, wherever the list was scrolled to; an item played as the page loads counts from its place in the list. No item waits longer than the Brand's stagger span, so the rest of a long list starts together.

These settings belong to the element alone. A card's stagger doesn't delay a motion inside the card, so its title can wiggle on hover without waiting for the card's turn.

## Parallax

A parallax moves a picture inside its frame, more slowly than the page, as the visitor scrolls past it. For example, to give a Content block's picture one, on its **Card** preset:

1. Select the card, **Grid**, and in **Layout**, set **Overflow** to **Clip**. The preset has **Hidden** there.
2. Select the picture's frame, **Aspect**, and set its **Overflow** to **Clip** too, so the frame clips the picture.
3. Select the picture, **Image**.
4. In **Motion**, choose **Parallax 10%**.
5. In **Plays**, choose **With the scroll**.

The boxes around the picture clip with **Clip**, never **Hidden**, **Auto** or **Scroll**. Each of those makes its box something the browser can scroll, even when nothing in it overflows, and the picture would then follow that box, which never moves, instead of the page. When a box of the block does, the picture's **Motion** section says so and names the box; **Select it** takes you there. The same goes for the Section the block sits in and for the boxes of your own templates around it, which the block's editor cannot see.

As the frame crosses the screen, from the bottom edge to the top one (the bottom of the header, on a site whose header stays on screen), the picture moves 10% of its height within it. It's drawn 10% larger so the frame never shows its edge, and the site asks for a correspondingly larger image file so it stays sharp, as long as the motion keeps the library's keyframes: if you change them in the Brand, the site asks for no larger file and the picture may load soft. **Parallax 5%** and **Parallax 15%** move it less or more.

- **Where:** pictures and decoration only, never text. Give a Section one parallax at most: it is the Section's one standout motion.
- **Browsers:** Chrome and Edge 115, Safari 26 and Firefox 159 follow the scroll. In an older browser, the picture stands still, whole in its frame.
- **The first Section** plays none, as [below](#the-first-section) explains.

## Color from the Section before

A Section can take over from the Section before it in that Section's colours, and change to its own as the visitor scrolls into it. For example, to have a Section on the **Wave band** preset, dark, take over from the light Section above it:

1. Edit the **Wave band** preset and select the Section itself, **Section**.
2. In **Motion**, turn on **Color from the Section before**.

The dark Section now shows the light Section's background and text colours until its top crosses the middle of the screen. Then its background changes to its own over 300 ms, the Brand's **Page** duration in its [Timing](../brand/motion.md#timing), and its texts switch to theirs at the moment both read best on the changing background. Scrolling back up changes it back.

- **What it reads:** each Section's own **Background color** and **Background tone**, set on the Section itself. A colour an element inside the Section paints isn't handed on.
- **A white page:** the switch is derived on a white page, so a Section with no background colour or a translucent one is read as drawn on white.
- **What shows its own colours at once:**
  - a Section whose own background is a picture, a video or a gradient;
  - a Section after one of those, or after a block that isn't a Section;
  - the page's first Section, as [below](#the-first-section) explains;
  - a popup;
  - any Section in a browser without JavaScript.
- **Reduced motion:** a visitor who asks for reduced motion sees the colours change at once as the Section's top crosses the middle.
- **Dividers:** a divider keeps its own colour while the Section's colours change, so it shows against the colours before. Leave out the divider between two Sections that hand off.
- **One standout motion:** the change of colour is the Section's standout motion. Give the Section's other elements only quiet motions.
- **Browsers:** in Chrome and Edge 85, Safari 16.4 and Firefox 128, the texts switch at the moment both read best. In an older browser, they switch as the background starts to change.

## A cursor label

A cursor label is a small label that follows the mouse pointer: «Drag» over a carousel, so a visitor sees they can drag the slides, and «View» over a card linked as a whole, so they see a click opens it. Two steps turn it on:

1. **Place the label once.** In **Library · Popups**, add a Section and choose the **Cursor label** preset. That Section draws the label on every page that holds the site-wide popups: while **Site-wide popups** is on in **Fields Library › Settings**, as it is by default, and on a page whose template doesn't set `sitePopups` to `false`. It draws in its preset's look: white on your Brand's primary colour, round, 12 px from the pointer. Edit that preset to change it.
2. **Give a carousel or a card the label.** In the preset editor, open a **Carousel** or **Hero carousel** preset, select its **Viewport**, and in **Motion**, set **Cursor label** to **Drag**. On a Hero carousel preset you made or edited before 1.13.0, also select its **Overlay** and set **Interactions › Pointer events** to **None**: the Overlay lies over the slides, and while it takes the pointer, neither a drag nor the label reaches the carousel. For a card, open an **Entries** preset whose cards are [linked as a whole](editor.md#link-a-card-as-a-whole), select its **Card link**, and set **Cursor label** to **View**.

The label shows only for a mouse or a trackpad, never on a touch screen, and never for a visitor who asks for reduced motion. Over a carousel it stays away from the slides' texts, buttons and links and from the arrows and dots; over a card it shows anywhere on it, since a click anywhere opens it. The system's own pointer stays.

- **Its words:** «Drag» and «View» are the plugin's. To show them in another language, translate them in your site's `translations/<language>/fields-library.php`, as `'Drag' => 'Arrastrar'` and `'View' => 'Ver'`.
- **Where:** **Drag** on a carousel's viewport, where a drag anywhere moves the slides, and **View** on a card's link as a whole, where a click anywhere opens the card. Give a Section one at most: it is the Section's one standout motion.
- **Browsers:** Chrome and Edge 104, Safari 14.1 and Firefox 72. An older browser shows no label.

## Motion on hover

The **Motion** setting also takes a hover value. In the Hover tab, under **Activates on**, choose **The item** and give the card's title **Wiggle**. The title then wiggles while the visitor's pointer is anywhere on its card, as [Hover](hover.md) explains for other hover values.

Give a hover motion to an element inside the one that has the entrance, as this example does. An element that has both runs its hover motion in place of its entrance, so when the pointer leaves, the entrance plays again.

## A part in the Brand's motion system

The Brand's [motion system](../brand/motion.md#the-site-s-motion-system) sets how the whole site moves: how the headline enters, how pictures and blocks appear as the visitor scrolls, how a list's cards, the header's links and the site's buttons and links answer the pointer. It moves the elements a preset gives a part, and the buttons and links a style dresses. Select the element and open **Motion**:

- **Enters as**: **Headline**, **Picture** or **Block**. A headline plays the Brand's **Headline entrance**, and a picture or a block its **Reveal on scroll**. Pictures and blocks that come into view together appear one after another, a step apart: the element's **Stagger**, else the Brand's.
- **Answers the pointer as**: **List item** or **Menu link**. A list item answers as the Brand's **List interaction** says, and a menu link as its **Navigation and link hover**.

A button or a link a Button style or a Link style dresses needs no part: it answers as the Brand's **Button hover** or **Navigation and link hover** says, unless its style has a [hover animation](hover.md#hover-animations) of its own, or **None**. A part you give it wins: a link given **Menu link** answers as a menu link.

Once the Brand picks an option other than **Auto**, that option wins on every element with the part, over the preset's own look on the same properties. A menu link on **Solid block** takes the Brand's background and text colour on hover, even if its preset gives it another hover colour. To keep the preset's own look on an element, leave its part empty. While the choice is **Auto**, the preset's look stays as it is.

The library's presets give their elements their parts:

| Part | Elements |
|---|---|
| Headline | the **Title** of Hero and Hero carousel |
| Picture | the **Image** of Hero, Content, Features, Entries, Tabs, Timeline and CTA, and Entries' **Featured image** |
| Block | the **Heading** of the Section and of Brands, Carousel, Columns, Countdown, Entries, FAQs, Features, Form, Pricing, Tabs, Testimonials, Timeline and Table of contents, the CTA's **Card** and Timeline's **Card**; the **Heading** of Hero, Hero carousel, CTA and Content takes none |
| List item | the **Item** of Entries, Features and Table of contents, Pricing's **Plan** and **Featured plan**, and Timeline's **Event** |
| Menu link | the nav's **Link**, **Dropdown trigger** and **Dropdown header link** |

A carousel's slides take no part, since its own motion moves them, and neither do logos, icons and avatars, nor the phone menu's links, which open with the menu. Give the parts to your own presets and to an import's the same way. Give an element an entrance or **List item**, not both: the two move the same properties, so on one element they get in each other's way.

With every choice of the motion system on **Auto**, a part does nothing, so a preset you give one looks as before until the Brand picks.

## The first Section

On the site, the page's first Section plays no motion that starts on its own or follows the scroll, only its hover motions and the Brand's **Headline entrance**, and it takes no [colour from the Section before](#color-from-the-section-before), since none is before it. The first Section is what a visitor sees as the page opens, and an element that fades or rises in is drawn late, so the page would look slower to its visitors and to search engines, which time how soon its largest element shows. So give entrances to the Sections further down, where they play as the visitor scrolls to them. The preset editor's preview still plays them, so you can see the motion you set. The headline is the exception: its entrance is the Brand's CSS alone, which plays from the first paint without waiting for any script.

## Scrolling strips

Brands › **Scroll** and the Testimonials **Scroll** and **Vertical columns** presets keep a strip moving, which is a different thing from a motion. Select the moving element, such as Brands' **Brands track**, and open **Effects**:

- **Animation**: **Scroll sideways** or **Scroll up**. The strip's items are listed twice, so the loop runs without a seam.
- **Loop duration**: how long one loop takes. A longer duration is slower. Type an exact number of seconds in **Exact**, such as 24.
- **Direction**: **Reverse** runs sideways strips to the right and upward ones down.

A strip has a pause control, and it stops under the pointer, with focus inside it, and for a visitor who asks for reduced motion.

## Motion and accessibility

A visitor whose system asks for reduced motion sees no motion at all. Elements that would have waited to play When in view show at once, so nothing stays hidden, a parallax picture stands still, a Section whose colours come from the Section before changes them at once, and no cursor label shows. The Brand's motion system shows every element in its final place, and the mouse wheel scrolls as the browser does.

The library's loops stop within five seconds. **Repeats: Forever** keeps an element moving, and WCAG asks for a way to pause anything that moves for more than five seconds beside other content. So keep **Forever** for a hover look, which stops when the pointer leaves, or for a block with its own pause control.
