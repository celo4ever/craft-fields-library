# Motion

The Brand's **Motion** tab sets how your site moves. At its top, the [motion system](#the-site-s-motion-system) makes nine choices for the whole site, such as how the headline enters and how the links and buttons answer the pointer, and plays each on a mock of your site before you save. Each choice holds its values under its options, and the rhythm holds the site's timing too. **Preset motions**, folded at the bottom of the tab, holds the motions a preset can give an element, as the Brand holds the colours and text styles. Because every preset picks from the same set, a site moves in one way: a change to **Rise** here changes every card that rises. You can tune the library's motions and add your own, by hand or from the CSS a design tool exports.

## The site's motion system

The tab's left column lists the nine choices, each a row of options with **Auto** first. Beside its name, the choice reads the option in force: on **Auto**, **Your timing** for the rhythm and **As today** for the others, and **Custom** for a rhythm whose values you changed. Point at a choice and the mock of your site on the right brings that piece into focus; choose an option and the mock plays it. **Overview** shows the whole mock again, and **Replay** plays the piece once more. The mock shows your site's name, its header's first links, its home page's headline, and a button and a link, in the Brand's fonts and colours, and moves with the same CSS your site gets.

| Choice | What it moves | Options |
|---|---|---|
| **Rhythm and base curve** | the durations, delays, distances and curves the other choices move at | Unhurried and soft, Quiet and minimal, Lively and rhythmic, Mechanical and dry |
| **Navigation and link hover** | how the header's links, and every link a Link style dresses, answer the pointer; the header's links also mark the page or the Section the visitor is on | Underline, Centred line, Dimming, Active dot, Solid block, Counter (roll) |
| **Button hover** | how every button a Button style dresses answers the pointer | Lift, Fill, Invert, Counter (roll), Arrow nudge |
| **Headline entrance** | how the page's headline appears | Letter by letter, Word by word, Clean block, Mask / curtain, Plain fade |
| **Scroll indicator** | how far down the page the visitor is | None, 1px line, Bar, Side rail, Percentage |
| **Scroll speed** | how the page follows a mouse wheel | Native, Gentle smoothing, With inertia |
| **List interaction** | how a list's cards answer the pointer | Dim the rest, Soft tint, Shift, Static |
| **Reveal on scroll** | how pictures and blocks appear as the visitor scrolls to them | Subtle zoom, Soft rise, Opacity only, Scale on scroll, No animation |
| **Transition between views** | how one page gives way to the next | Crossfade, Slide, Curtain, Instant |

**Auto** keeps your site as it is. On the rhythm it follows your [Timing](#timing). On every other choice it adds nothing: the header's links and your Link and Button styles keep their own hover, the headline and the blocks show at once, and the wheel scrolls as the browser does. **Transition between views** on Auto keeps the crossfade between pages a Brand turned on before this tab had the choice, and none for a Brand that didn't. So a site that updates the plugin moves as before until you pick.

The choices move the elements a preset gives a part, such as **Headline** or **Menu link**, as [Motion](../presets/motion.md#a-part-in-the-brand-s-motion-system) explains. The library's presets give theirs. Give your own presets and your imports theirs in the preset editor.

Links and buttons need no part. Every link a Link style dresses follows **Navigation and link hover**, and every button a Button style dresses follows **Button hover**, your imports' included. To keep a style's own hover, give it a [hover animation](../presets/hover.md#hover-animations) of its own in the preset editor, or **None** for no animation: that style, and every link or button it dresses, then ignores the Brand's choice.

- **Headline entrance:** **Letter by letter** and **Word by word** split the headline into pieces that rise one after another, and a screen reader still reads it as one phrase. The headline plays in the page's first Section too, from the first paint; further down, it waits until it's seen.
- **Reveal on scroll:** **Soft rise** and **Opacity only** move pictures and blocks, **Subtle zoom** and **Scale on scroll** pictures only, and a block then shows at once. A picture or a block waits until it scrolls into view, but never in the page's first Section, so its first picture is never held back. Those that come into view together appear one after another in the page's order, such as the pictures of a row of cards, each a [**Stagger step**](#timing) after the one before it, and none waits longer than the **Stagger span**. An element's own **Stagger** in its preset sets its step instead, and its [**Enters as**](../presets/motion.md#a-part-in-the-brand-s-motion-system) chooses whether a card appears whole or only its picture does. **Scale on scroll** follows the scroll in Chrome and Edge 115, Safari 26 and Firefox 159; an older browser shows the picture at rest.
- **Navigation and link hover:** in the header, **Underline**, **Centred line**, **Active dot** and **Solid block** also mark the link to the page being viewed and, of the header's links to the page's Sections, the one to the Section in view. **Counter (roll)** rolls each link's text up into a copy of itself. **Dimming** dims the header's other links, and a link elsewhere on the page dims itself; it answers only a pointer that hovers, as **List interaction** does. **Underline** and **Centred line** draw their line in place of a Link style's own underline while it shows, so a link never shows two and its underline still marks it at rest. **Solid block** spaces the header's links by its **Block padding**, 3px 6px by default; a link elsewhere keeps its place, its block drawn around its text.
- **Button hover:** **Lift** raises the button, 2 px by default. **Fill** fills it with **Ink** from the left and turns its label **Paper**. **Invert** turns it **Ink** with a **Paper** label. **Counter (roll)** rolls its label as the links' does. **Arrow nudge** moves its icon forward, 4 px by default; a button without an icon doesn't move, and the library's Button styles hide theirs: [show the style's **Icon**](../presets/style-presets.md#give-a-button-an-icon) for its buttons to nudge. Each plays on the keyboard focus too. A Button hover takes the place of a style's own **Move X** and **Move Y**, on the button and its icon, while the button is hovered or focused, its **Pressed** move included: the button and its icon move only as the Brand chooses, so a button no longer slips from under a pointer coming slowly from below. To keep a style's own move, give the style a [hover animation](../presets/hover.md#hover-animations), or **None**.
- **List interaction:** **Dim the rest**, **Soft tint** and **Shift** answer a pointer that hovers, such as a mouse or a trackpad. On a phone, a tap leaves the list as it was.
- **Scroll indicator:** it sits with the header on every page, and screen readers skip it. The side rail shows from a tablet's width up, and there it stands in for the browser's scrollbar: the scrollbar hides, and a click on the rail scrolls the page to that point while dragging it scrolls along. The wheel, the trackpad, the keyboard and touch scroll as before, and the rail takes a click across at least 24 px, however thin it is drawn. To keep the browser's scrollbar beside the rail, turn off **Hide the browser's scrollbar** under **Scroll indicator**, beside the rail's **Rail width**, **Rail height**, **Rail inset** and **Rail radius**. **Rail radius** rounds the rail's ends and its fill's: 0, the default, keeps them square, and half the **Rail width** or more rounds them fully. The Motion tab's preview shows the rail as the site does from a tablet's width up. Its colours are there too: **Ink**, its fill, and **Rule**, its track.
- **Scroll speed:** **Gentle smoothing** and **With inertia** glide the page as a mouse wheel or a trackpad scrolls it. Touch, the keyboard, a pinch, a box under the pointer that can still scroll and an open popup scroll as the browser does, and a word found in the page lands as without it. A link to a Section of the page glides there at the same speed; with **Native** or **Auto**, the browser smooths it. To land there at once instead, turn off **Links to a Section glide** under **Scroll speed**. On **Auto**, the wheel scrolls as the browser does.
- **Transition between views:** the page a visitor opens comes in over the one they leave, its header and footer included. The site stays a site of separate pages: nothing else changes, and nothing loads in the background. Chrome and Edge 126, Safari 18.2 and Firefox 162 play it, from the CSS the site builds and the switch [`fl.brandFonts()`](../reference/twig.md#fl-brandfonts) prints first in your layout's `<head>`; an older browser opens the page at once, and the preset editor's preview never plays it. Once it's on, open your pages on a phone and check they still appear quickly.
- **Reduced motion:** a visitor who has asked their system to reduce motion sees every element in its final place, with nothing moving, and the page scrolls as the browser does.

### Each choice's values

Under its options, each choice shows the values the option you chose moves with, and only those: with **Active dot**, the dot's size, its distance and its colour; with **Fill**, the two colours it draws with. **Rhythm and base curve** shows the curve and the hover and entrance times every choice shares, and folded under them, the [Timing tokens](#timing). A colour is one of the Brand's, and a value another chosen choice uses too says so, **Also used by** and that choice, since changing it changes both. Change a value and the mock plays the choice again, once you stop typing.

A curve offers four named curves above its field: **Ease out**, which starts quickly and settles; **Ease in-out**, which speeds up and slows down evenly; **Expressive**, a quicker start and a longer settle; and **Overshoot**, which runs a little past the end and back. Click one to use it, or type a `cubic-bezier()` of your own in the field.

The rhythm sets the durations, delays, curves and distances, and changing one of those makes the rhythm read **Custom**; the line, the dot, the indicator, the buttons and the colours keep their own values until you change them. Once you change one, each choice offers its values back, **Use the defaults**, and the rhythm **Use the rhythm's**. A rhythm value another choice shows, such as **Letter step**, goes back with that choice's **Use the defaults**. Choosing a rhythm again takes back its own values and keeps the others you changed.

The Brand saves only the choices that aren't **Auto** and the values you changed. To see a change on the site, save, then build the site's CSS, as for [a motion](#paste-css-from-a-design-tool).

## Timing

**Timing tokens**, folded under **Rhythm and base curve**, hold the durations and curves your site moves at. A preset's transition, and a motion, can follow one of these tokens instead of a number of their own. Change a token here, and everything that follows it changes with it.

- **Fast** is for what a person starts, such as a hover or a press. The library's value is 120 ms. A focus ring takes no timing: it appears at once.
- **Base** is for a change of state, such as a tab becoming active or a panel opening. The library's value is 220 ms.
- **Slow** is for something that appears, such as an entrance. The library's value is 450 ms.
- **Page** is for a change that spans the screen: the crossfade between pages that **Transition between views** keeps on Auto, and a Section taking over from the [colours of the Section before](../presets/motion.md#color-from-the-section-before). The library's value is 300 ms.
- **Ease out** and **Ease in and out** are the two curves. **Ease out** starts quickly and settles into place, `cubic-bezier(0.22, 1, 0.36, 1)` in the library, for what appears or answers a person. **Ease in and out** speeds up and slows down evenly, `cubic-bezier(0.65, 0, 0.35, 1)`, for what moves from one place to another, such as a tab's underline. Each offers the four named curves too.
- **Stagger step** is the delay between the items of a list, 60 ms in the library. **Stagger span** is the longest the whole list may take to start, 400 ms in the library: the items past it start together.

A duration is a whole number of milliseconds, from 0 to 5000. A curve is `linear`, `ease`, `ease-in`, `ease-out`, `ease-in-out` or a `cubic-bezier()`. A token you change shows **Use the library's**, which takes it back to the library's value. The Brand saves only the tokens you change, so if the library improves a value, your site gets the new one for every token you left alone.

## The library's motions

**Preset motions**, folded at the bottom of the **Motion** tab, lists the library's twenty motions first: entrances such as **Fade in** and **Rise**, attention seekers such as **Wiggle** and **Shake**, loops such as **Pulse** and **Float**, **Typing**, which reveals a text a step at a time, and the three parallax motions, **Parallax 5%**, **Parallax 10%** and **Parallax 15%**, which a preset plays [with the scroll](../presets/motion.md#parallax). Each row shows the motion's name, a specimen and its timing. Click **Play** on a row to play its specimen.

The entrances follow the Brand's **Slow** duration and **Ease out** curve, and the attention seekers **Slow** and **Ease in and out**, so a change to **Timing** moves them all. **Pop** keeps a curve of its own that overshoots a little, which is what it is for. The loops keep their own durations, each ending within five seconds, and **Typing** keeps its own timing, 1.6 s in 24 steps. A parallax follows the scroll, not its timing: its **Slow** and **Linear** apply only if a preset plays it as the page loads or in view.

You can change a library motion but not remove it, because a preset that names it would otherwise lose its motion. Each row has these fields:

- **Name** is the name the preset editor shows. The motion's class, shown under it, never changes, so renaming a motion keeps every preset that uses it.
- **Duration from** says where the duration comes from: the motion's own number, or one of the Brand's **Fast**, **Base** and **Slow** durations from **Timing**.
- **Duration (ms)** is how long one run lasts. While the motion follows a Brand duration, this field shows the Brand's value and you can't type in it. Choose **Its own** in **Duration from** to set a number again.
- **Easing** is how it speeds up and slows down, such as `ease-out` or `cubic-bezier(0.2, 0.8, 0.2, 1)`. **Brand ease out** and **Brand ease in and out** follow the Brand's curves.
- **Repeats** is how many times it runs, from **Once** to **Forever**.
- **Keyframes** holds the motion's CSS keyframes, one per line.

A preset can still set its own duration, easing and repeats for one element, as [Motion](../presets/motion.md) explains. The values here are the ones it starts from.

## Add a motion

Under **The Brand's own motions**, click **+ Add motion**. The new motion is a fade, and you change its name, timing and keyframes like any other row. For example, a soft glow:

```css
from { opacity: .6; filter: blur(2px) }
to { opacity: 1; filter: none }
```

Each keyframe is `from`, `to` or a percentage. A motion can animate opacity, transform, translate, scale, rotate, filter, clip-path, background-position, letter-spacing, color, background-color and box-shadow, with plain values and the Brand's colour variables, such as `var(--fl-primary-500)`. Keyframes with anything else, such as a `url()` or another property, stay in the box with a message, and the motion keeps its last valid keyframes. So a motion can only move the element it's on.

## Paste CSS from a design tool

A design tool such as Claude Design exports an animation as CSS. Paste it under **Paste CSS** and click **Add the motions**. Each `@keyframes` rule becomes a motion, named after the rule, and an `animation` that names it gives the motion its duration, easing and repeats. For example, this CSS adds a motion named **Glow pulse** that lasts 1200 ms, eases in and out, and repeats twice:

```css
@keyframes glow-pulse {
  0%, 100% { opacity: .6 }
  50% { opacity: 1 }
}
.badge { animation: glow-pulse 1.2s ease-in-out 2; }
```

A message under the button says how many motions were added, and names any rule it left out because its keyframes animate something a motion can't.

To see a change on the site, save, then build the site's CSS with `npm run build`, or reload the page while the [dev server](../getting-started/installation.md#develop-with-the-dev-server) runs.
