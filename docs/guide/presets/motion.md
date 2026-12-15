# Motion

A motion makes an element move on its own. A title fades in as the page opens, cards rise one after another as the visitor scrolls to them, or an arrow wiggles while its card is hovered. You give an element its motion in the preset, so every block on that preset moves the same way, and the motions themselves belong to the Brand, so the whole site shares one set.

## Give an element a motion

Select the element in the preset editor and open the **Motion** section of the panel. For example, to make a Features block's cards rise into view one after another:

1. Select the card element, **Item**.
2. In **Motion**, choose **Rise**.
3. In **Plays**, choose **When in view**.
4. In **Stagger**, choose **Brand**.
5. Click **Play the motion** to see it again in the preview.

Each card now waits at the start of its motion until it scrolls into view, and then rises one stagger step after the card before it: 60 ms, unless you change **Stagger** on the Brand's [Timing](../brand/motion.md#timing) card.

The **Motion** list offers the Brand's motions:

| Kind | Motions |
|---|---|
| Entrances | Fade in, Rise, Drop, Slide in from the left, Slide in from the right, Pop, Zoom out, Blur in, Reveal upward, Typing |
| Attention | Wiggle, Shake, Bounce |
| Loops | Pulse, Float, Spin, Blink |

A motion you add to the Brand appears in the list too, as [Brand motions](../brand/motion.md) explains.

## When and how it plays

A motion plays as the page loads, unless **Plays** is **When in view**. Then it waits until the element first scrolls into view, which suits an element far down the page, because a motion that plays on load has already finished by the time the visitor gets there.

Each motion has its own duration, easing and number of runs. You change them for one element with these settings, which show once the element plays a motion:

- **Duration** sets how long one run lasts, from 150 to 3000 ms, or any duration in **Exact**.
- **Delay** sets how long the motion waits before it starts, from 0 to 1500 ms, or any delay in **Exact**.
- **Easing** sets how it speeds up and slows down: **Linear**, **Ease out**, **Ease in and out**, **Spring**, **Overshoot**, or the Brand's **Brand ease out** and **Brand ease in and out**, from the [Timing](../brand/motion.md#timing) card.
- **Repeats** sets how many times it runs: **Once**, **Twice**, **3 times** or **Forever**.
- **Stagger** delays each item of a list after the one before it: **Brand** follows the Brand's stagger step, or choose 50 to 300 ms. The items that come into view together count from the first of them, wherever the list was scrolled to; an item played as the page loads counts from its place in the list. No item waits longer than the Brand's stagger span, so the rest of a long list starts together.

These settings belong to the element alone. A card's stagger doesn't delay a motion inside the card, so its title can wiggle on hover without waiting for the card's turn.

## Motion on hover

The **Motion** setting also takes a hover value. In the Hover tab, under **Activates on**, choose **The item** and give the card's title **Wiggle**. The title then wiggles while the visitor's pointer is anywhere on its card, as [Hover](hover.md) explains for other hover values.

Give a hover motion to an element inside the one that has the entrance, as this example does. An element that has both runs its hover motion in place of its entrance, so when the pointer leaves, the entrance plays again.

## The first Section

On the site, the page's first Section plays no motion that starts on its own, only its hover motions. The first Section is what a visitor sees as the page opens, and an element that fades or rises in is drawn late, so the page would look slower to its visitors and to search engines, which time how soon its largest element shows. So give entrances to the Sections further down, where they play as the visitor scrolls to them. The preset editor's preview still plays them, so you can see the motion you set.

## Scrolling strips

Brands › **Scroll** and the Testimonials **Scroll** and **Vertical columns** presets keep a strip moving, which is a different thing from a motion. Select the moving element, such as Brands' **Brands track**, and open **Effects**:

- **Animation**: **Scroll sideways** or **Scroll up**. The strip's items are listed twice, so the loop runs without a seam.
- **Loop duration**: how long one loop takes. A longer duration is slower. Type an exact number of seconds in **Exact**, such as 24.
- **Direction**: **Reverse** runs sideways strips to the right and upward ones down.

A strip has a pause control, and it stops under the pointer, with focus inside it, and for a visitor who asks for reduced motion.

## Motion and accessibility

A visitor whose system asks for reduced motion sees no motion at all. Elements that would have waited to play When in view show at once, so nothing stays hidden.

The library's loops stop within five seconds. **Repeats: Forever** keeps an element moving, and WCAG asks for a way to pause anything that moves for more than five seconds beside other content. So keep **Forever** for a hover look, which stops when the pointer leaves, or for a block with its own pause control.
