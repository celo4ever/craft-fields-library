# Notes to the designer: motion and type

Where a design's prototype or text styles differ from the plugin's defaults, the job writes a note to the designer. It never changes the design for it.

- **The design wins.** The importer keeps a prototype's own duration and curve (plugin `docs/figma/DESIGN-CONTRACT.md`), and the Brand mirrors the file's text styles, so a note is the only place a difference shows.
- **One difference, one note.** Each says where it is, what the design does, what the default is, and «Kept as designed.»: «Card / Service › Hover: Smart animate 300 ms, ease out. The plugin's default for a hover is Fast, 120 ms (100–150 ms). Kept as designed.»
- **A note never stops the job.** It is no Scope & Plan mismatch, no «not met» line and never one of the owner's decisions. It goes into `SURVEY.md`'s «Notes to the designer» table (`survey.md`) and into the report's fourth list (SKILL.md, Record and report).
- **Every rule below runs on every set the survey reads**, and a rule that finds nothing writes «none» in the table, so the read is recorded, not assumed.

## The plugin's default timing

The durations and curves a site moves at. A site's Brand can change each one (the Brand's **Motion** tab, **Timing**). A design is compared with these defaults, and a project's own Brand with their ranges (B1).

| Token | Default | Range for a design | For |
|---|---|---|---|
| Fast | 120 ms | 100–150 ms | a hover or a press |
| Base | 220 ms | 200–300 ms | a change of state: a tab, a menu, a disclosure or a popup opening |
| Slow | 450 ms | 300–500 ms | what appears: an entrance or an attention motion |
| Page | 300 ms | 250–400 ms | a page transition, when the site's Brand turns them on: the page opened fading in over the one left |
| Ease out | `cubic-bezier(0.22, 1, 0.36, 1)` | the same curve to 2 decimals | what appears or answers a person: a hover, a press, a popup opening |

The importer (Fields Library 1.19.0) does not yet translate Figma's Ease out to this curve: `EASE_OUT` becomes the control's `out`, Tailwind's `cubic-bezier(0, 0, 0.2, 1)` (`States.php:33`), and no Figma easing reaches `brand-out`. Measure the curve on the site after an import with a prototype, and report the gap rather than editing the stored presets (a client site's buttons and Steps' tabs, 2026-12-28).
| Ease in and out | `cubic-bezier(0.65, 0, 0.35, 1)` | the same curve to 2 decimals | what moves from one place to another and stays: a tab, a menu, a disclosure |
| Stagger | 60 ms | 50, 60 or 80 ms | the delay between a list's items |
| Stagger span | 400 ms | at most 400 ms | the longest a list takes to start: the items past it start together |

The motion defaults beyond the tokens:

- **A page change** is a crossfade at 300 ms (250–400 ms), when a project turns page changes on.
- **Nothing that answers or appears runs longer than 600 ms.** A loop, a stepped reveal such as typing, and a scroll-linked effect have no such ceiling.
- **A loop ends within 5 s, or has a pause control** (WCAG 2.2.2; plugin `docs/specs/MOTION.md`).
- **The curves:** never an ease in for what appears; linear only for progress, scrubbing or a spin; an overshoot only in an attention motion chosen on purpose.
- **A section's motion that starts by itself** (an attention motion or a loop): at most one per section, and none in the page's first section, whose content is the page's first paint (plugin `docs/specs/MOTION.md`).
- **A parallax** moves a picture 5, 10 or 15 % of its height inside a frame that clips, following the scroll: on pictures and decoration only, never on text and never in the page's first section, and it is its section's one standout motion.
- **A colour hand-off** between two sections: the lower one shows the upper one's background and text colours until its top crosses the middle of the screen, then changes to its own over the Page duration, its texts switching where both read best. Both sections need a solid background colour (no picture, video or gradient); it is the lower section's one standout motion, and the page's first section takes none.
- **A cursor label** follows a mouse pointer: «Drag» over a carousel, which drags anywhere, and «View» over a card linked as a whole, which a click anywhere opens. One look for the whole site, the Cursor label preset's, by default white on the primary colour. Not over a picture or a card that opens nothing as a whole, and never on a touch screen; it is its section's one standout motion (plugin `docs/specs/MOTION.md`, `docs/specs/CARD-LINK.md`).
- **A card on hover** zooms its picture to 1.04 at Base and colours its title at Fast. It never lifts or takes a shadow: a shadow is a floating panel's and the featured plan's (plugin `docs/specs/LAYOUT.md`).
- **A press** shrinks a button to 97 % at Fast.

## The default Brand's type

The text styles a site without a Brand of its own draws with. The larger a heading, the tighter its lines and letters; running text keeps its natural spacing. Every style is upright, in one family.

| Style | Size | Line height | Letter spacing |
|---|---|---|---|
| `display` | 72 px | 1 | `-0.025em` |
| `h1` | 48 px | 1.08 | `-0.02em` |
| `h2` | 36 px | 1.1 | `-0.015em` |
| `h3` | 24 px | 1.15 | `-0.01em` |
| `body-lg` | 18 px | 1.6 | `0em` |
| `body-md` | 16 px | 1.6 | `0em` |
| `body-sm` | 14 px | 1.6 | `0em` |
| `caption` | 12 px | 1.6 | `0em` |

## How to read the design

Two read-only blocks of `snippets.js` read every set the survey reads, in one `use_figma` call (`plugin-api.md`, Prototype, and Text and component properties), so every note comes from the same data:

- **`listMotion(ids)`** lists the prototype: one row per action of each reaction on a variant or a layer in it, a nested instance's own included (a menu's toggle, C16).
  - `trigger`: the trigger's type, with `delayMs` or `timeoutMs` when it has one.
  - `navigation`: `CHANGE_TO`, `OVERLAY`, `SWAP`, `NAVIGATE`, `SCROLL_TO`, or the type of an action that goes to no node (`BACK`, `CLOSE`, `URL`); `null` for a trigger left with no action, a leftover to report beside the notes (`plugin-api.md`, Prototype).
  - `to`: where it goes.
  - `changes`: the variant properties a `CHANGE_TO` changes, each from and to: `{ State: ['Default', 'Hover'] }`.
  - `role`: what the action is, by the table below.
  - `transition`: its type, `null` for Instant, which has no timing to compare. `ms` is its duration, and `curve` its easing, with `bezier` (a custom curve's four numbers) or `spring` (a custom spring's mass, stiffness and damping) beside it.
- **`listType(ids)`** lists the file's local text styles: their `family`, `fontStyle`, `italic` and `case`, and per Font Size mode (`design-rules.md`, Type) their `size`, `lineHeight` as a ratio of that size and `letterSpacing` in em.
  - `kind` is `heading` for a style a `#h1`–`#h6` layer of the sets uses, its `marks` naming them, `mark` for a `Marks/` style, and `body` for any other.

### The role of an action

The first row that fits gives an action its role. A hover's or a press's change back to the default look (a `MOUSE_LEAVE` to `State=Default`) is the hover's or the press's own, so M1 times it, not M2. What starts by itself is read from the trigger, `AFTER_TIMEOUT` (M3), whatever its role, and M5 and M6 read every transition.

| Role | An action has it when | Its notes |
|---|---|---|
| `press` | a `CHANGE_TO` changes `State` with `Pressed` on either side | M1 |
| `hover` | a `CHANGE_TO` changes `State` with `Hover` on either side | M1 |
| `state` | any other `CHANGE_TO`: `Active`, `Menu=Open`, a tab, or a destination outside the sets read | M2 |
| `popup` | an `OVERLAY`, or a `SWAP` of one popup for another | M2 |
| `page` | a `NAVIGATE` | M4 |
| `null` | any other action: `SCROLL_TO`, `BACK`, `CLOSE`, `URL`, or none | none of its own |

## Motion notes

| # | Finds | A note when | The default it follows |
|---|---|---|---|
| M1 | each hover or press: an action whose role is `hover` or `press`, its change back included | its duration is outside Fast's range | Fast |
| M2 | each change of state: an action whose role is `state` or `popup` | its duration is outside Base's range | Base |
| M3 | what starts by itself: an `AFTER_TIMEOUT` reaction, a layer marked `#video`, counted per section in page order | the page's first section has one, or a section has more than one | a section's motion that starts by itself |
| M4 | each page change: an action whose role is `page`, with a transition | it is not a `DISSOLVE` within the page change's range | a page change |
| M5 | every transition's duration | it passes 600 ms | the 600 ms ceiling |
| M6 | every transition's curve | a hover, a press or a popup opening is not `EASE_OUT`, or a change of state on a tab, a menu or a disclosure is not `EASE_IN_AND_OUT` (a `CUSTOM_CUBIC_BEZIER` equal to the token's curve to 2 decimals counts as it). The note says why for an `EASE_IN` (never for what appears), a `LINEAR` (only for progress, scrubbing or a spin) and an overshoot, `*_BACK`, `BOUNCY` or `CUSTOM_SPRING` (only in an attention motion chosen on purpose) | Ease out, Ease in and out, the curves |
| M7 | each card's `State=Hover` variant (C9) | it adds or changes a `DROP_SHADOW` against its default variant | a card on hover |

## Type notes

Each per version, at that version's Font Size mode.

| # | Finds | A note when | The default it follows |
|---|---|---|---|
| T1 | every text style of the version | two of them are within 2 px of each other in size and differ in nothing else: weight, line height, letter spacing, family and case | `design-rules.md`, Intent: near-duplicates and off-scale values are reported |
| T2 | each section's `#h2` and the `#h3` of a card in it | the card's `#h3` is as large as the section's `#h2`, or larger | `design-rules.md`, Type: headings declare their level, the page's outline |
| T3 | every heading style | it is italic | the default Brand's type: every style upright |
| T4 | the heading styles, ordered by size | a larger one has a taller line height, or a looser letter spacing, than a smaller one | the default Brand's type: the larger, the tighter |
| T5 | the families of the heading styles, and of the body styles | the headings use more than one family, or the body styles do | the default Brand's type: one family |

## Brand notes

Where the project has the plugin, read its Brand with `php craft fields-library/brand/motion` (`ddev craft …` in DDEV). Only what the site sets is noted: a token with `set: false` and a motion with `source: library` are the plugin's own values.

| # | Finds | A note when | The default it follows |
|---|---|---|---|
| B1 | each `timing` token with `set: true` | its `ms` is outside the token's range, or its `curve` is not the token's to 2 decimals | the plugin's default timing |
| B2 | each motion with `source: own` or `changed` | an `entrance` or `attention` motion's `duration.ms` is outside Slow's range; any motion that plays once runs past 600 ms; an `entrance` eases in; a motion's `iterations` is `infinite`, or its `totalMs` passes 5000 | Slow, the 600 ms ceiling, the curves, a loop |
