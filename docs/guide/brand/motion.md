# Motion

The Brand holds the motions a preset can give an element, as it holds the colours and text styles. Because every preset picks from the same set, a site moves in one way: a change to **Rise** here changes every card that rises. You can tune the library's motions and add your own, by hand or from the CSS a design tool exports.

## Timing

The **Timing** card at the top of the **Motion** tab holds the durations and curves your site moves at. A preset's transition, and a motion, can follow one of these tokens instead of a number of their own. Change a token here, and everything that follows it changes with it.

- **Fast** is for what a person starts, such as a hover or a press. The library's value is 120 ms. A focus ring takes no timing: it appears at once.
- **Base** is for a change of state, such as a tab becoming active or a panel opening. The library's value is 220 ms.
- **Slow** is for something that appears, such as an entrance. The library's value is 450 ms.
- **Page** is for a change that spans the screen: a page transition, which [Page transitions](#page-transitions) turns on, and a Section taking over from the [colours of the Section before](../presets/motion.md#color-from-the-section-before). The library's value is 300 ms.
- **Ease out** and **Ease in and out** are the two curves. **Ease out** starts quickly and settles into place, `cubic-bezier(0.22, 1, 0.36, 1)` in the library, for what appears or answers a person. **Ease in and out** speeds up and slows down evenly, `cubic-bezier(0.65, 0, 0.35, 1)`, for what moves from one place to another, such as a tab's underline.
- **Stagger** is the delay between the items of a list, 60 ms in the library. **Stagger span** is the longest the whole list may take to start, 400 ms in the library: the items past it start together.

A duration is a whole number of milliseconds, from 0 to 5000. A curve is `linear`, `ease`, `ease-in`, `ease-out`, `ease-in-out` or a `cubic-bezier()`. A token you change shows **Use the library's**, which takes it back to the library's value. The Brand saves only the tokens you change, so if the library improves a value, your site gets the new one for every token you left alone.

## Page transitions

Under the Timing card, **Page transitions** has one switch, **Crossfade between the site's pages**. With it on, the page a visitor opens fades in over the one they leave, at the **Page** duration and the **Ease out** curve, instead of appearing at once. The site stays a site of separate pages: nothing else changes, and nothing loads in the background.

- **Browsers:** Chrome and Edge 126, Safari 18.2 and Firefox 162 crossfade. An older browser opens the page as before.
- **Reduced motion:** a visitor who has asked their system to reduce motion gets no fade.
- **Where it applies:** the site's own pages, from the CSS the site builds. The preset editor's preview never crossfades.

The whole page fades, its header and footer included. The switch is off until you turn it on. With it on, open your pages on a phone and check they still appear quickly.

## The library's motions

The Brand's **Motion** tab lists the library's twenty motions first: entrances such as **Fade in** and **Rise**, attention seekers such as **Wiggle** and **Shake**, loops such as **Pulse** and **Float**, **Typing**, which reveals a text a step at a time, and the three parallax motions, **Parallax 5%**, **Parallax 10%** and **Parallax 15%**, which a preset plays [with the scroll](../presets/motion.md#parallax). Each row shows the motion's name, a specimen and its timing. Click **Play** on a row to play its specimen.

The entrances follow the Brand's **Slow** duration and **Ease out** curve, and the attention seekers **Slow** and **Ease in and out**, so a change to the Timing card moves them all. **Pop** keeps a curve of its own that overshoots a little, which is what it is for. The loops keep their own durations, each ending within five seconds, and **Typing** keeps its own timing, 1.6 s in 24 steps. A parallax follows the scroll, not its timing: its **Slow** and **Linear** apply only if a preset plays it as the page loads or in view.

You can change a library motion but not remove it, because a preset that names it would otherwise lose its motion. Each row has these fields:

- **Name** is the name the preset editor shows. The motion's class, shown under it, never changes, so renaming a motion keeps every preset that uses it.
- **Duration from** says where the duration comes from: the motion's own number, or one of the Brand's **Fast**, **Base** and **Slow** durations from the Timing card.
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
