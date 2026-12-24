# The motion system

The Brand's **motion system** is eight site-wide choices — the rhythm, how the menu answers the pointer, how the headline
enters, the scroll indicator, the scroll speed, how a list answers the pointer, how blocks appear on scroll and how one
page gives way to the next — made on the Brand page's Motion tab, which shows each choice playing on a mock of the site
before it is saved. What is chosen there is what the site does: the Brand writes the CSS, the presets declare which of
their nodes play which part (a **role**), and the runtime adds what CSS cannot do alone.

It translates a motion configurator's prototype (its step «Movimiento e interacciones»): its eight groups, their options,
the rhythm table and the preview's camera. Where the prototype's preview and its exported CSS disagreed, the preview's
numbers are kept (§9).

With every choice on **Auto**, the site is exactly what it was before: no role class has a rule and no runtime piece
starts. A site that upgrades changes only when someone picks.

## 1. The choices

`motionSystem` in the Brand model: eight keys, each `auto` by default and stored only when it is something else.

| Key | Options (id) | Auto |
|---|---|---|
| `rhythm` | `soft`, `quiet`, `lively`, `crisp` | the site's Timing tokens (§2.2) |
| `navHover` | `underline`, `centerline`, `opacity`, `dot`, `invert`, `roll` | the nav preset's own hover: no rule |
| `titleEntrance` | `chars`, `words`, `rise`, `clip`, `fade` | no entrance |
| `scrollIndicator` | `none`, `hairline`, `bar`, `rail`, `percent` | none |
| `scrollPace` | `instant`, `smooth`, `inertia` | native (`instant`); Auto never picks inertia |
| `listHover` | `dim`, `tint`, `slide`, `none` | none |
| `scrollReveal` | `zoom`, `rise`, `fade`, `scrub`, `none` | none |
| `viewTransition` | `fade`, `slide`, `curtain`, `instant` | the Brand's `pageTransition`: on = `fade`, off = `instant` |

`pageTransition` (a bool since 1.3.0) stays readable in Brand files `fields-library-brand@2`. A stored `viewTransition`
wins over it, and saving a `viewTransition` writes `pageTransition` to match (`fade|slide|curtain` = true, `instant` =
false), so an older reader of the file still gets a crossfade or none.

## 2. The values

`motionValues` in the Brand model: every number and colour the system's CSS uses, each editable on the Motion tab
(P15). A value is stored only when it differs from what the rhythm gives.

### 2.1 Names, units and validity

| Key | Unit | Valid | CSS variable |
|---|---|---|---|
| `ease` | curve | a keyword or `cubic-bezier()` with x in 0–1 (`BrandTiming::valid()`) | `--fl-sys-ease` |
| `curtainEase` | curve | as `ease` | `--fl-sys-curtain-ease` |
| `enterMs` | ms | int 0–5000 | `--fl-sys-enter` |
| `navMs` | ms | int 0–5000 | `--fl-sys-nav` |
| `leaveMs` | ms | int 0–5000 | `--fl-sys-leave` |
| `frameMs` | ms | int 0–5000 | `--fl-sys-frame` |
| `charDelayMs` | ms | int 0–200 | `--fl-sys-char-delay` |
| `charOffset` | em | 0–2, two decimals | `--fl-sys-char-offset` |
| `frameScale` | factor | 1–1.5, two decimals | `--fl-sys-frame-scale` |
| `dimOpacity` | factor | 0–1, two decimals | `--fl-sys-dim` |
| `progressPx` | px | int 1–12 | `--fl-sys-progress` |
| `slidePx` | px | int 0–40 | `--fl-sys-slide` |
| `scrollShiftPx` | px | int 0–80 | `--fl-sys-shift` |
| `lineThickness` | px | 0.5–8, one decimal | `--fl-sys-line` |
| `centerLineThickness` | px | 0.5–8, one decimal | `--fl-sys-line-center` |
| `lineOffset` | px | int 0–24 | `--fl-sys-line-offset` |
| `dotSize` | px | int 2–16 | `--fl-sys-dot` |
| `dotOffset` | px | int 0–24 | `--fl-sys-dot-offset` |
| `blockPadding` | px pair | `<y>px <x>px`, ints 0–32 | `--fl-sys-block-padding` |
| `invertMs` | ms | int 0–2000 | `--fl-sys-invert` |
| `rollHeight` | em | 1–2, two decimals | `--fl-sys-roll-height` |
| `hairlineOpacity` | factor | 0–1, two decimals | `--fl-sys-hairline-opacity` |
| `railWidth` | px | int 1–12 | `--fl-sys-rail-width` |
| `railHeight` | px | int 24–400 | `--fl-sys-rail-height` |
| `railInset` | px | int 0–64 | `--fl-sys-rail-inset` |
| `percentInset` | px | int 0–64 | `--fl-sys-percent-inset` |
| `percentSize` | px | int 10–24 | `--fl-sys-percent-size` |
| `paceSmooth` | factor | 0.02–1, three decimals | `--fl-sys-pace` (with `smooth`) |
| `paceInertia` | factor | 0.02–1, three decimals | `--fl-sys-pace` (with `inertia`) |
| `ink` | colour | a colour pick (below) | `--fl-sys-ink` |
| `paper` | colour | a colour pick | `--fl-sys-paper` |
| `surface` | colour | a colour pick | `--fl-sys-surface` |
| `tint` | colour | a colour pick | `--fl-sys-tint` |
| `rule` | colour | a colour pick | `--fl-sys-rule` |

A **colour pick** is a colour the Brand draws (a stop such as `neutral-900`, a named colour, `white` or `black`) or an
ink token (`ink-strong`, `ink`, …, `ink-surface`, `ink-surface-accent`, which follow the Background tone they sit on),
with an optional `/<alpha>` of 1–99, as a Background tone's ink is written (`BrandGrounds::parse()`). It compiles to the
colour's variable, in a `color-mix()` with transparent at its alpha.

### 2.2 What each rhythm gives

The rhythm table is the prototype's, whole: its five fields that its preview never read (leave, letter delay, letter
offset, image scale, dimming) are the source here. Progress, slide and shift, which the prototype computed, are its
values at each rhythm's own quick preset.

| Value | `soft` | `quiet` | `lively` | `crisp` | Auto |
|---|---|---|---|---|---|
| `ease` | `cubic-bezier(0.215, 0.61, 0.355, 1)` | `cubic-bezier(0.25, 0.46, 0.45, 0.94)` | `cubic-bezier(0.16, 1, 0.3, 1)` | `cubic-bezier(0.4, 0, 0.2, 1)` | Timing `easeOut` |
| `curtainEase` | `cubic-bezier(0.5, 0, 0, 1)` | `cubic-bezier(0.4, 0, 0.2, 1)` | `cubic-bezier(0.22, 1, 0.36, 1)` | `cubic-bezier(0.4, 0, 0.2, 1)` | Timing `easeInOut` |
| `navMs` | 600 | 380 | 320 | 180 | Timing `fast` |
| `enterMs` | 600 | 420 | 480 | 240 | Timing `slow` |
| `leaveMs` | 300 | 220 | 200 | 140 | `round(slow / 2)` |
| `frameMs` | 1500 | 900 | 850 | 500 | `slow × 2` |
| `charDelayMs` | 25 | 16 | 20 | 10 | `round(stagger × 0.4)` |
| `charOffset` | 0.4 | 0.2 | 0.45 | 0.25 | soft's |
| `frameScale` | 1.04 | 1.02 | 1.05 | 1.02 | soft's |
| `dimOpacity` | 0.5 | 0.42 | 0.48 | 0.35 | soft's |
| `progressPx` | 3 | 3 | 3 | 3 | 3 |
| `slidePx` | 9 | 9 | 9 | 9 | 9 |
| `scrollShiftPx` | 22 | 20 | 21 | 21 | soft's |

Auto's proportions (leave half the entrance, a reveal twice it, a letter's delay two fifths of the list stagger) are the
prototype's own across its four rhythms. With the library's Timing they give ease `cubic-bezier(0.22, 1, 0.36, 1)`,
curtain `cubic-bezier(0.65, 0, 0.35, 1)`, nav 120, enter 450, leave 225, frame 900, letter delay 24.

The other values do not follow the rhythm. Their defaults are the prototype preview's: line 2px, centred line 1.5px,
line offset 2px, dot 4px at 5px, block padding `3px 6px`, invert 160ms, roll height 1.3em, hairline opacity 0.5, rail
3×82px at 10px, percent at 12px in 12px type (§9), pace 0.16 and 0.075, ink `ink-strong`, paper `white`, surface `ink-surface`, tint
`ink-accent`, rule `ink-muted/25`.

`BrandMotionSystem::values($model)` returns every value effective for a model: the rhythm's (or Auto's), then the stored
ones over it. Editing a value on the Motion tab stores it; the rhythm's readout then says «Custom». Picking a rhythm
again clears the stored rhythm values (not the others).

## 3. Storage and files

- Project Config `fieldsLibrary.brand.motionSystem` (only the keys not `auto`) and `fieldsLibrary.brand.motionValues`
  (only the values that differ). No migration and no schema bump: both are absent on every site until someone picks.
- `BrandValidator::motionSystem()` refuses an unknown key or option, and `motionValues()` an unknown key or a value
  outside §2.1, each with its path (`motionSystem.navHover`, `motionValues.dimOpacity`).
- `BrandFile` carries both whole; `changes()` reports «Motion system: <key> <from> → <to>» and «Motion values: <n>
  changed».
- `BrandMotionReport` (`fields-library-brand-motion@1`) adds `system` (the eight effective choices) and `systemValues`
  (§2.1's keys); it removes nothing.

## 4. Roles

A preset says which of its nodes play which part of the system, with two groups in the Motion section of
`src/controls/groups/effects.php`:

| Group | Values → class | Meaning |
|---|---|---|
| `entranceRole` | `headline` → `fl-role-headline`, `media` → `fl-role-media`, `block` → `fl-role-block` | the node enters as the headline, as a picture, as a block |
| `hoverRole` | `item` → `fl-role-item`, `nav-link` → `fl-role-nav-link` | the node answers the pointer as a list item, as a menu link |

Neither is responsive or takes a state. `NodeClasses::role($node)` returns `{entrance, hover}` (each a value or null).

**Shipped presets** set them: `headline` on the heading title of every Hero and Hero carousel preset; `media` on every
module's image node outside the first block's (the rule below drops it there); `block` on each Section's heading wrapper
and on card roots; `item` on every node the manifest marks `item`; `nav-link` on the nav's desktop links (`link`,
`dropdown`, `dropdownHeaderLink`). A site's own presets and imports take them in the preset editor, or a site migration.

**The page's first block** (`RenderEngine::withoutEntrances()`) keeps `headline` — its entrance is CSS that plays at first
paint and its LCP is measured (§10) — and drops `media` and `block`, so the first picture is never held back.

**The server's part** for a node with a role, when the Brand's choice needs it:
- `headline` with `titleEntrance` `chars` or `words`: `fl.inline($html, c, node)` splits the text (§6); with any
  entrance, outside the first block, `fl.attrs()` writes `data-fl-motion` (§5.2).
- `media` or `block` with `scrollReveal` other than `none`/Auto: `fl.attrs()` writes `data-fl-motion` (the When in view
  hook, HOOKS.md §19), so `motion.js` marks it `data-fl-in-view`; `scrub` writes no hook (a view timeline drives it).
- `nav-link` with `navHover` `roll`: `fl.attrs()` writes `data-fl-roll`, for which `fx.js` builds its two text layers.
- A link to the current page takes `aria-current="page"` (the link fragment), for `dot`, `underline`, `centerline` and
  `invert`, which draw on `[aria-current]` as on `:hover`.

## 5. The CSS

`BrandMotionSystem::css($model)` writes, after the motions in `_fl-brand.css` (`BrandCss::build()`):
1. a `:root` rule with every `--fl-sys-*` of §2.1 but `--fl-sys-pace`;
2. the rules of each chosen option below, and nothing for Auto, `none`, `instant` (pace) or a choice whose rules are
   empty;
3. all of it inside `@media (prefers-reduced-motion: no-preference)`, except the indicator's look (it does not move),
   so reduced motion leaves every element in its final state with no transition, no delay and no hold.

`resources/editor/src/brand/css.ts` `motionSystemCss(model)` writes the same text, byte for byte
(`tests/fixtures/brand/motion-system-css.json`: every key × option, held by Pest and Vitest).

### 5.1 Navigation hover (`.fl-role-nav-link`)
```css
/* underline | centerline */
.fl-role-nav-link { position: relative; }
.fl-role-nav-link::after {
  content: ""; position: absolute; left: 0; right: 0; bottom: calc(var(--fl-sys-line-offset) * -1);
  height: var(--fl-sys-line); /* centerline: var(--fl-sys-line-center) */
  background: currentColor; transform: scaleX(0);
  transform-origin: 0 50%; /* centerline: 50% 50% */
  transition: transform var(--fl-sys-nav) var(--fl-sys-ease);
}
.fl-role-nav-link:hover::after, .fl-role-nav-link:focus-visible::after, .fl-role-nav-link[aria-current]::after { transform: scaleX(1); }

/* opacity: the other links of the same nav */
.fl-role-nav-link { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease); }
[data-fl-nav]:has(.fl-role-nav-link:hover) .fl-role-nav-link:not(:hover) { opacity: var(--fl-sys-dim); }

/* dot */
.fl-role-nav-link { position: relative; }
.fl-role-nav-link::after {
  content: ""; position: absolute; left: 50%; bottom: calc(var(--fl-sys-dot-offset) * -1);
  width: var(--fl-sys-dot); height: var(--fl-sys-dot); margin-left: calc(var(--fl-sys-dot) / -2);
  border-radius: 50%; background: var(--fl-sys-tint); transform: scale(0);
  transition: transform var(--fl-sys-nav) var(--fl-sys-ease);
}
.fl-role-nav-link:hover::after, .fl-role-nav-link:focus-visible::after, .fl-role-nav-link[aria-current]::after { transform: scale(1); }

/* invert */
.fl-role-nav-link { padding: var(--fl-sys-block-padding); transition: background-color var(--fl-sys-invert) linear, color var(--fl-sys-invert) linear; }
.fl-role-nav-link:hover, .fl-role-nav-link:focus-visible, .fl-role-nav-link[aria-current] { background-color: var(--fl-sys-ink); color: var(--fl-sys-paper); }

/* roll: fx.js's layers (data-fl-fx-layer="out" | "in") inside [data-fl-roll] */
.fl-role-nav-link[data-fl-roll] { display: inline-flex; align-items: flex-start; height: var(--fl-sys-roll-height); line-height: var(--fl-sys-roll-height); overflow: hidden; }
.fl-role-nav-link[data-fl-roll] > [data-fl-fx-layer] { display: block; height: var(--fl-sys-roll-height); transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }
.fl-role-nav-link[data-fl-roll]:hover > [data-fl-fx-layer], .fl-role-nav-link[data-fl-roll]:focus-visible > [data-fl-fx-layer] { transform: translateY(-100%); }
```
Only the chosen option's block is written. `invert`'s colours are the `ink` and `paper` picks; a dark header sets them.

### 5.2 Headline entrance (`.fl-role-headline`)
Each plays once, at first paint, as an animation (no class to wait for):
```css
@keyframes fl-sys-up { from { opacity: 0; transform: translateY(var(--fl-sys-from)); } }
@keyframes fl-sys-clip { from { clip-path: inset(100% 0 0 0); transform: translateY(10px); } }

/* chars */  .fl-role-headline .fl-sys-c { display: inline-block; --fl-sys-from: calc(var(--fl-sys-char-offset) * 1em);
             animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; animation-delay: calc(var(--fl-i) * var(--fl-sys-char-delay)); }
/* words */  .fl-role-headline .fl-sys-w { display: inline-block; --fl-sys-from: 0.32em;
             animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; animation-delay: calc(var(--fl-i) * var(--fl-sys-char-delay) * 2.4); }
/* rise */   .fl-role-headline { --fl-sys-from: 16px; animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; }
/* clip */   .fl-role-headline { animation: fl-sys-clip var(--fl-sys-enter) var(--fl-sys-curtain-ease) both; }
/* fade */   .fl-role-headline { --fl-sys-from: 4px; animation: fl-sys-up var(--fl-sys-enter) var(--fl-sys-ease) both; }
```
`.fl-sys-w` words keep `white-space: nowrap` so a word never breaks inside.

A headline outside the page's first block waits until it is seen, as a When in view motion does (HOOKS.md §19): the
server writes `data-fl-motion` on it, and
```css
:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]),
:root[data-fl-motion-ready] .fl-role-headline[data-fl-motion]:not([data-fl-in-view]) :is(.fl-sys-c, .fl-sys-w) { animation-play-state: paused; }
```
In the first block it carries no hook and plays at first paint.

### 5.3 Scroll indicator
Rendered with the site header (§7.1). Its look is written outside the reduced-motion query; only the fill's transition
is inside it.
```css
.fl-sys-progress { position: fixed; z-index: 60; pointer-events: none; }
/* bar | hairline */
.fl-sys-progress { top: 0; left: 0; right: 0; height: var(--fl-sys-progress); /* hairline: 1px */ }
.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-tint); /* hairline: var(--fl-sys-ink); opacity: var(--fl-sys-hairline-opacity) */
  transform-origin: 0 50%; transform: scaleX(var(--fl-scroll-progress, 0)); }
/* rail */
.fl-sys-progress { right: var(--fl-sys-rail-inset); top: 50%; width: var(--fl-sys-rail-width); height: var(--fl-sys-rail-height); transform: translateY(-50%); background: var(--fl-sys-rule); }
.fl-sys-progress-fill { display: block; height: 100%; background: var(--fl-sys-ink); transform-origin: 50% 0; transform: scaleY(var(--fl-scroll-progress, 0)); }
/* percent */
.fl-sys-progress { right: var(--fl-sys-percent-inset); bottom: var(--fl-sys-percent-inset); padding: 2px 5px;
  font: var(--fl-sys-percent-size)/1 ui-monospace, monospace; font-variant-numeric: tabular-nums;
  background: var(--fl-sys-paper); color: var(--fl-sys-ink); border: 1px solid var(--fl-sys-rule); opacity: 0.85; }
/* inside the motion query */
.fl-sys-progress-fill { transition: transform 120ms var(--fl-sys-ease); }
```
The rail is hidden below `md`, as the prototype's text asks.

### 5.4 Scroll speed
`smooth` and `inertia` write, inside the motion query, `:root { --fl-sys-pace: var(--fl-sys-pace-<smooth|inertia>); }`
with the value itself, which `pace.js` reads (§7.3); `instant` writes nothing. `scroll-behavior` is left as it is: the
runtime's anchor scroll (`scroll.js`) is already smooth, and a CSS smooth scroll would fight the glide.

### 5.5 List interaction (`.fl-role-item`)
```css
/* dim */   .fl-role-item { transition: opacity var(--fl-sys-nav) var(--fl-sys-ease); }
            :where(*):has(> .fl-role-item:hover) > .fl-role-item:not(:hover) { opacity: var(--fl-sys-dim); }
/* tint */  .fl-role-item { transition: background-color var(--fl-sys-nav) var(--fl-sys-ease); }
            .fl-role-item:hover { background-color: var(--fl-sys-surface); }
/* slide */ .fl-role-item { transition: transform var(--fl-sys-nav) var(--fl-sys-ease); }
            .fl-role-item:hover { transform: translateX(var(--fl-sys-slide)); }
/* none */  nothing
```

### 5.6 Reveal on scroll (`.fl-role-media`, `.fl-role-block`)
Held only once the runtime is ready, so a page without it shows everything:
```css
/* zoom: pictures */
:root[data-fl-motion-ready] .fl-role-media:not([data-fl-in-view]) { opacity: 0; transform: scale(var(--fl-sys-frame-scale)); }
.fl-role-media { transition: opacity var(--fl-sys-frame) var(--fl-sys-ease), transform var(--fl-sys-frame) var(--fl-sys-ease); }
/* rise: pictures and blocks */
:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block):not([data-fl-in-view]) { opacity: 0; transform: translateY(var(--fl-sys-shift)); }
:is(.fl-role-media, .fl-role-block) { transition: opacity var(--fl-sys-frame) var(--fl-sys-ease), transform var(--fl-sys-frame) var(--fl-sys-ease); }
/* fade: pictures and blocks */
:root[data-fl-motion-ready] :is(.fl-role-media, .fl-role-block):not([data-fl-in-view]) { opacity: 0; }
:is(.fl-role-media, .fl-role-block) { transition: opacity var(--fl-sys-frame) var(--fl-sys-ease); }
/* scrub: pictures, with the scroll */
@supports (animation-timeline: view()) {
  .fl-role-media { animation: fl-sys-scrub linear both; animation-timeline: view(); animation-range: cover 4vh cover 76vh; }
}
@keyframes fl-sys-scrub { from { transform: scale(0.64); opacity: 0.68; } to { transform: scale(1); opacity: 1; } }
/* none: nothing */
```
A browser without view timelines shows `scrub`'s pictures at rest. `zoom` holds only pictures; blocks enter only with
`rise` and `fade`, as in the prototype.

### 5.7 Transition between pages
```css
@view-transition { navigation: auto; }
/* fade */    ::view-transition-old(root) { animation: var(--fl-sys-leave) var(--fl-sys-ease) both fl-sys-out; }
              ::view-transition-new(root) { animation: var(--fl-sys-enter) var(--fl-sys-ease) both fl-sys-in; }
/* slide */   ::view-transition-old(root) { animation: var(--fl-sys-leave) var(--fl-sys-ease) both fl-sys-out-up; }
              ::view-transition-new(root) { animation: var(--fl-sys-enter) var(--fl-sys-ease) both fl-sys-in-up; }
/* curtain */ ::view-transition-old(root) { animation: none; }
              ::view-transition-new(root) { animation: var(--fl-sys-enter) var(--fl-sys-curtain-ease) both fl-sys-curtain; }
@keyframes fl-sys-out { to { opacity: 0; } }
@keyframes fl-sys-in { from { opacity: 0; } }
@keyframes fl-sys-out-up { to { opacity: 0; transform: translateY(-20px); } }
@keyframes fl-sys-in-up { from { opacity: 0; transform: translateY(calc(var(--fl-sys-shift) * 0.65)); } }
@keyframes fl-sys-curtain { from { clip-path: inset(100% 0 0 0); } }
```
`instant` writes nothing. With `viewTransition` set, `BrandCss::PAGE_TRANSITION` is not written (one rule set, never
two).

## 6. The split headline

`FlHelper::inline($html, ?NodeClasses $c = null, ?string $node = null)`: when `$c->role($node)['entrance'] === 'headline'`
and the Brand's `titleEntrance` is `chars` or `words`, the inline text is written twice:
```html
<span class="fl-sys-split" aria-hidden="true"><span class="fl-sys-w"><span class="fl-sys-c" style="--fl-i:0">M</span>…</span> …</span><span class="fl-sys-sr">Move unhurried</span>
```
- Text nodes only are split; an element inside (a Brand mark's `<span>`, `<em>`, `<br>`) keeps its place, its own
  letters split inside it. The index runs across the whole headline, spaces not counted (the prototype's).
- `words` writes the `.fl-sys-w` spans with `--fl-i` and no `.fl-sys-c`.
- `.fl-sys-sr` (plugin `resources/css/motion.css`) is the visually hidden copy assistive technology reads; the split is
  hidden from it, so the heading's accessible name is the phrase.
- The heading fragment passes `c` and the node; `resources/editor/src/brand/split.ts` writes the same markup for the
  Motion tab's mock (`tests/fixtures/brand/headline-split.json`).

## 7. The runtime

### 7.1 The indicator
`RenderEngine::renderGlobal()` appends, after the global the settings name as the header, when `scrollIndicator` is
`hairline`, `bar`, `rail` or `percent`:
```html
<div class="fl-sys-progress" data-fl-scroll-progress aria-hidden="true"><span class="fl-sys-progress-fill"></span></div>
```
(`percent`: `<span class="fl-sys-progress-text">0%</span>` in place of the fill).

### 7.2 `progress.js` (HOOKS.md §25)
For each `[data-fl-scroll-progress]`: on scroll and resize (passive, one write per frame) it sets
`--fl-scroll-progress` (0–1, the page's scroll over its scrollable height) on the element, and the percent text
(`00%`–`100%`, two digits). It is a measurement (`NoRuntimeLooksTest` MECHANISMS).

### 7.3 `pace.js` (HOOKS.md §26)
It reads `--fl-sys-pace` on `<html>`: the Brand writes it, inside the motion query, only for `smooth` (the value
`paceSmooth`) and `inertia` (`paceInertia`), so a site whose layout changes nothing gets it, and a visitor who asks for
reduced motion never has it. It re-reads it when that preference changes.
- Each frame `current += (target − current) × pace`, stopping under 0.6px.
- Only a wheel with a fine pointer (`(pointer: fine)`), never touch, keys or a pinch (`ctrlKey`), and never when the
  wheel's target or an ancestor can still scroll that way, a dialog is open or the page is scroll-locked.
- Off under `prefers-reduced-motion: reduce`, watched live.
- Any scroll it did not make (an anchor, find-in-page, the keyboard, a script) ends the glide and re-reads the position.

### 7.4 The menu's current Section
`toc.js`'s current-Section observer moves to `resources/runtime/current-section.js`, which both use. For a
`.fl-role-nav-link` whose link is `#<id>` or `<this page>#<id>`, it sets `aria-current="true"` on the link to the Section
in view and removes it from the others.

### 7.5 Roll
`fx.js` builds its two text layers for `[data-fl-roll]` as for `.fx-text-swap` (the in layer `aria-hidden`).

## 8. The Motion tab

`MotionTab.vue` leaves `SINGLE_TABS` and takes two columns, as the prototype's step.

**Left, `MotionSystem.vue`:** an eyebrow «Motion», the title «Motion and interactions», the lead «Choosing each
behaviour brings the camera to that exact piece and plays a live demo.»; then eight groups, each a label, a readout
(«Auto: <resolved>» or the option's label) and a `role="radiogroup"` of `role="radio"` chips, «Auto» first, every chip a
tab stop, `aria-checked` in step. Hovering or focusing a group highlights it (surface background, 2px ink bar on its
left) and aims the camera; clicking a chip sets it, aims and plays the zone's demo (the rhythm replays the headline once
and aims at the overview). Under them a **Values** fold (§2.1, the colour picks as Brand colour menus), then the
existing Timing, motions and Paste CSS.

**Right, `MotionStage.vue`:** the prototype's stage: a dotted studio background, a bar with «Focus» and the zone's name,
«Overview» (`aria-pressed`; «Back to focus») and «Replay»; a miniature browser (chrome with the site's host, viewport
`min(560px, 100vh − 196px)`, at least 360px) in an iframe holding the mock: a sticky nav (the site's name and its
header's first four link labels, the first current), the headline (the Home's first, or the site's name), a picture,
the ratio bar, three figures, a showcase picture, three rows, three cards, a quote and a footer. The iframe gets the
draft's `motionSystemCss()` and the Brand's fonts and colours (`liveFrame.ts`), and its nodes carry the role classes and
hooks the site's would. Overlays: the indicator, the viewfinder (four 9px corners, 1.5px, 0.55 opacity). A bottom strip
lists the resolved choices and the five colour picks.

- **The camera** (`zone`: overview, nav, title, progress, scroll, rows, frame, viewport): parts not in focus go to
  opacity 0.22 over 320ms; the viewfinder moves to the part (6px around it) over 420ms; the viewport scrolls to it. No
  zoom (the prototype's camera never zoomed).
- **Demos** (timings the prototype's): headline — the split replayed (remove, reflow, replay after 30ms); nav — the
  second link hovered, then the third, `step = clamp(navMs + 260, 380, 720)`, cleared at `2·step + 120`; rows — rows 1,
  2, 3 at `step = clamp(navMs + 280, 420, 780)`; progress — the fill sweeps 1250ms (0.02 → 1 at 75% → 0.68) and then
  follows the scroll again (the prototype's bar stopped); scroll — glide to 56% of the mock and back at 1450 / 1050 /
  680ms by pace; reveal — the picture held and released after 60ms; scrub — the showcase scrolled from 92% to 24% of the
  viewport; transition — a same-document view transition in the iframe to a «<site> · New view» view and back, with the
  §5.7 rules.
- **Texts:** `GET api/brand/motion-sample` → `{name, host, links[4], headline}`: the site's name and host, the header's
  first four link labels and the Home's first headline (plain text), each with a fallback («Home», «Work», «Approach»,
  «Contact»).
- **Store:** `setMotionChoice(key, option)`, `setMotionValue(key, value)`, `resetMotionValues(keys)`, each through
  `edit()`; components never write the draft.
- **Labels:** §11.

## 9. Where the prototype disagreed with itself

| Item | Preview | Export | Kept |
|---|---|---|---|
| Letter offset | fixed 0.45em | the rhythm's | the rhythm's (the table is the source) |
| Word delay | letter delay × 2.4 | × 2.2 | × 2.4 |
| Underline, dot offset | 2px, 5px | 4px, 8px | 2px, 5px |
| Invert | 3px 6px, 160ms linear | 4px 8px, min(nav, 160) | 3px 6px, 160ms (both values) |
| Roll | 1.3em, nav time | 1.25em, at least 260ms | 1.3em, nav time |
| List and reveal times | the full time | capped 380/280/260, 820/750 | the full time |
| Scrub | 0.64 → 1, 0.68 → 1, 96% → 24% of the view | 0.68, 0.72, entry 0% – cover 48% | the preview's |
| Hairline | opacity 0.5 | 0.35 | 0.5 |
| Rail | 3 × 82px | computed from progress | 3 × 82px |
| Percent | 10px type, 12px inset | 12px, 20px | 12px type (10px is below a legible size on a site), 12px inset |
| Page change | a veil over an unchanged page | the new page enters | the new page enters (a real transition), the preview demoing it |

## 10. Checks

- Pest: `tests/Brand/MotionSystemTest.php` (values per rhythm and Auto, validation, storage only when set, the CSS of every
  key × option against the fixture, `pageTransition` kept in step), `tests/Render/MotionRolesTest.php` (role classes,
  hooks, the split markup and its accessible copy, the first block keeping headline and dropping media and block,
  `aria-current="page"`), `tests/Brand/BrandMotionReportTest.php` (the new keys).
- Vitest: the parity of `motionSystemCss()` and `split.ts` with the fixtures; the store actions; the Motion tab (chips,
  readouts, focus, Values).
- Runtime: `tests/runtime/progress.test.js`, `pace.test.js`, `current-section.test.js`; `progress.js` in
  `NoRuntimeLooksTest`'s MECHANISMS.
- Browser: `S-motion-system` — every option of a fixture Brand renders and plays in Chromium and WebKit; reduced motion
  leaves every element still and in place; with inertia an anchor lands, the keyboard scrolls and a found word is
  reached.
- With every choice on Auto, `_fl-brand.css` and every page are what they were (goldens unchanged but the role classes).

## 11. Labels

| Prototype | Motion tab |
|---|---|
| Ritmo y curva base | Rhythm and base curve |
| Pausado y suave (esta web) · Silencioso y mínimo · Vivo y rítmico · Mecánico y seco | Unhurried and soft · Quiet and minimal · Lively and rhythmic · Mechanical and dry |
| Hover en navegación | Navigation hover |
| Subrayado · Línea centrada · Tenuidad · Punto activo · Bloque seco · Contador (roll) | Underline · Centred line · Dimming · Active dot · Solid block · Counter (roll) |
| Entrada de titular | Headline entrance |
| Letra a letra · Por palabras · Bloque limpio · Máscara / cortina · Fundido seco | Letter by letter · Word by word · Clean block · Mask / curtain · Plain fade |
| Indicador de scroll | Scroll indicator |
| Ninguno · Línea 1px · Barra · Raíl lateral · Porcentaje | None · 1px line · Bar · Side rail · Percentage |
| Velocidad del scroll | Scroll speed |
| Nativo · Suave leve · Con inercia | Native · Gentle smoothing · With inertia |
| Interacción en listas | List interaction |
| Atenuar resto · Tinte suave · Desplazamiento · Estático | Dim the rest · Soft tint · Shift · Static |
| Aparición al hacer scroll | Reveal on scroll |
| Zoom sutil · Subida suave · Solo opacidad · Escala al scroll · Sin animación | Subtle zoom · Soft rise · Opacity only · Scale on scroll · No animation |
| Transición entre vistas | Transition between views |
| Crossfade · Deslizamiento · Cortina · Instantáneo | Crossfade · Slide · Curtain · Instant |
| Auto: … | Auto: … (behaviours: «As today»; rhythm: «Your timing») |
| Enfoque · Vista general · Volver al foco · Reproducir | Focus · Overview · Back to focus · Replay |
