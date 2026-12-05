# Motion

The Brand holds the motions a preset can give an element, as it holds the colours and text styles. Because every preset picks from the same set, a site moves in one way: a change to **Rise** here changes every card that rises. You can tune the library's motions and add your own, by hand or from the CSS a design tool exports.

## The library's motions

The Brand's **Motion** tab lists the library's seventeen motions first: entrances such as **Fade in**, **Rise** and **Typing**, attention seekers such as **Wiggle** and **Shake**, and loops such as **Pulse** and **Float**. Each row shows the motion's name, a specimen and its timing. Click **Play** on a row to play its specimen.

You can change a library motion but not remove it, because a preset that names it would otherwise lose its motion. Each row has these fields:

- **Name** is the name the preset editor shows. The motion's class, shown under it, never changes, so renaming a motion keeps every preset that uses it.
- **Duration (ms)** is how long one run lasts.
- **Easing** is how it speeds up and slows down, such as `ease-out` or `cubic-bezier(0.2, 0.8, 0.2, 1)`.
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
