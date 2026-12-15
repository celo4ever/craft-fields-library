# Survey: know the design before touching it

The step before any node is created or moved. Its output is a written file, `SURVEY.md` (the session's scratchpad), read again at every later step so nothing gets missed — what is already there, what is missing, what will need adapting. Skipping it is only for a file with nothing to survey (truly empty).

A design that already has a well-organised tree and a clear layout is not a reason to skip the survey — it is exactly the case where a rushed structuring pass does the most damage: nothing visibly forces a slow, careful read, so the risk is building on impression instead of on what is actually there. The survey is what turns "this looks mostly fine" into a list of concrete facts to build from.

Two passes, written down, not just thought through.

## Pass 1 — visual read

A few lines, from looking at the whole file (renders, not yet component internals):

- **Read the whole page that holds the frame you were given**, not only the frame's own tree. A layer that belongs to the section can be drawn beside it or over it on the page: the Editor style guide's new landing drew its glass nav pill over the hero card, outside the frame the job named, and a survey of the frame alone missed it. List every such layer with the section it belongs to.

- What it is: a landing page, a dashboard, a marketing site, a style guide…
- Its overall rhythm: dense or airy, how sections alternate light/dark, image-heavy or text-heavy.
- The section list, in reading order, each with a one-line description.

## Pass 2 — technical read, entering each element

Not a glance at the render: open each candidate section in Figma and read its actual layers, the same way this step's own technical read already queries REST JSON and instance overrides. First, once for the whole file, not per section: list every existing Text Style and variable by name (`getLocalTextStylesAsync`, `getLocalVariablesAsync`) — a file's own template may already ship styles or variables named `h1`, `body-md`, `caption` before this job creates any, and a later lookup by name is nondeterministic between an old one and a new one of the same name (`plugin-api.md`). Then, per section (or per repeated component, when a page is mostly one kind of block):

- **Current structure**: frame, group, or instance already? Auto layout or absolute positions? Any component already, or all loose layers?
- **Text composition**: plain run, or built from several runs (a heading made of two text layers so one word can carry a letter effect, a styled word inside an otherwise plain title)? Anything that needs a mark in its layer name (a heading level, `#nav`/`#footer`) that is not there yet?
- **Assets** (the asset pass, `docs/figma/MEDIA-ASSETS.md`): every image, video, logo, illustration, icon and drawing the section shows, one row each in its «Assets» table, found with `listAssets` (`snippets.js`) and checked against the render. Decide for each whether it is **content**, which an editor changes per entry, or **decoration**, the same on every page, and how the design must declare that:
  - **content** is a layer with an image or video fill: it imports as a media field that takes an image or a video (REST reads a video fill as an image, so both are one slot). A stand-in drawn where the media goes (a gradient box, a grey rectangle, a play button on a frame) declares nothing: give the layer an image fill, its poster or a sample, by hand, since the MCP uploads no image (`interpret.media.undeclared`, checklist row 54). Keep a play button the design shows: it is the video's control. A **video** declares itself (C17): its play button's prototype is On click → Play video on the media layer, outside which the button lies (Figma refuses the action from inside it), and it plays as a player; a video with no control is marked `#video` in its name (`Media #video`), and it plays as a loop. REST sees a video fill as its poster, and the Plugin API cannot set one, so a video the file holds stays where it is (clone the layer to move it);
  - **decoration** is an icon component (`CMS: icon`, one colour, C15) for a small glyph, or vectors and fills drawn in the design for anything else;
  - **one image** for what only makes sense baked (a device mockup, whose screen is its image field; a multi-layer illustration), instead of rebuilt layer by layer.
- **Spacing**: does it already sit on the 4px grid, or will it need rounding? Does each section already carry the space above it, or is that air sitting elsewhere?
- **Buttons and links**: how many, which look(s), whether the same style repeats across sections (one shared Button set) or each is bespoke.
- **Contract gaps**: what the section is missing against `DESIGN-CONTRACT.md` today — no `Breakpoint` variant, no Mobile version, buttons not yet declared (`CMS: button`), no landmark mark, raw colours instead of bound variables. This is the inventory of work, not a judgement — write what is missing, not how bad it is.

## The template

```markdown
# Survey — <Context>

## Visual read
- What it is: …
- Rhythm: …
- Sections, in order: 1. … 2. … 3. …

## Per-section technical read

### <Section name>
- Structure: …
- Text: …
- Assets:

  | Layer | Kind | Content or decoration | Declared as | To do |
  |---|---|---|---|---|
  | … | image, video, logo, illustration, icon or drawing | … | image fill, video fill, icon, vectors, stand-in | … |

- Spacing: …
- Buttons / links: …
- Contract gaps: …

(repeat per section)

## Cross-cutting notes
- Design maturity: close to contract-ready, or a flat mockup needing full structuring?
- Shared elements across sections: …
- Assets to export as images (not rebuilt): …
- Risks — things not to miss once building starts: …

## Notes to the designer
(`designer-notes.md`: every rule, M1–M7, T1–T5, B1–B2, a row each difference or «none»)

| # | Where | The design | The default | Note |
|---|---|---|---|---|
| M1 | Card / Service › Hover | Smart animate 300 ms, ease out | Fast, 120 ms (100–150 ms) | Kept as designed. |
| M2 | none | | | |
```

## A worked example (the "Web" landing, 2026-11)

```markdown
# Survey — Web

## Visual read
- What it is: a marketing landing page for the plugin itself (hero, product panels, features, a dark
  "Figma → Craft" teaser, pricing, a closing CTA, footer).
- Rhythm: light throughout except one dark teaser section; generous spacing; two full-width product
  illustration panels reused at different points.
- Sections, in order: 1. Nav 2. Hero (headline + 2 buttons + product panel) 3. Entries showcase
  (3 feature articles + product panel again) 4. Dark teaser (headline + 1 link + video placeholder)
  5. Pricing (2 cards, each with a feature checklist) 6. Closing CTA (headline + arrow button)
  7. Footer.

## Per-section technical read

### Hero
- Structure: one frame, auto-layout, no components yet — loose text and image layers.
- Text: headline is a single run (no letter-effect split); body paragraph plain.
- Media / icons: the product panel below the headline is a hand-drawn CP mockup — bake as one
  image, do not rebuild its interior layer by layer.
- Spacing: close to the 4px grid already.
- Buttons / links: 2 buttons side by side, same visual style — will need one shared Button set
  (`CMS: button`) built once in `Base`, reused here and in every later section.
- Contract gaps: no `Breakpoint` variant, no Mobile version at all (single 1068px frame); no
  button set declared.

### Pricing
- Structure: two card frames, auto-layout, not yet components. They share a shape (title,
  description, a bulleted checklist, a button) but not a look: Basic has a dark title and an
  outline button, Premium a blue title and a filled one. Two cards on different Style options
  (`Style=Default`, `Style=Featured`), not a list: a list's items share one style (`contract.list`,
  checklist row 32).
- Text: titles and descriptions plain; checklist rows are short labels, one per line.
- Media / icons: each checklist row has a checkmark glyph — make it an `Icon / Check` component
  (`CMS: icon`), not a one-off vector per row, since 8 rows across 2 cards repeat it.
- Spacing: card padding and inter-row gap both look grid-aligned; confirm the exact px once bound.
- Buttons / links: one button per card, in two styles (Outline on Basic, Filled on Premium) — two
  variants of the shared Button set, not a second set.
- Contract gaps: no components yet; whether the two plans become two named components (a fixed
  count) or must scale as one set is a Scope & Plan decision for the owner (checklist row 32),
  taken before Structure builds them; no Mobile version.

## Cross-cutting notes
- Design maturity: a flat mockup — well-organised tree and layout, but zero Figma components,
  zero declared button/link/icon sets, zero Breakpoint variants. Full structuring pass needed, not
  a light regularisation.
- Shared elements across sections: one Button set used in Hero, the dark teaser, Pricing (×2, two
  of its styles) and the closing CTA — build it once in `Base`, never per-section.
- Assets to export as images (not rebuilt): the product CP mockup panel (2 appearances, same
  image); the teaser's video placeholder frame.
- Risks: 2 buttons in Hero, 1 in the teaser, 2×1 in Pricing, 1 in the closing CTA — 6 button
  instances total across the page; the per-component match-check (`verification.md`) must confirm
  all 6 exist after structuring, not just that "a button" renders somewhere.
```

That last risk line is not hypothetical: an earlier pass through this same page lost one button during structuring, caught only by chance, well after the fact. A survey that counts repeated elements up front gives the later match-check something concrete to count against.

## Scope & Plan (step 2)

The survey's two passes answer "what is in this file." Scope & Plan answers a different question: **does what's in this file actually cover what was asked, and if so, exactly what will this job produce?** That question belongs to the owner, not to the preparer's judgement — a gap between the two is never closed by building something plausible.

Write it as a table, one row per unit this job would import (a section, a global, a style set):

```markdown
## Scope & Plan

Requested: <restate what the owner asked for, in their own words>

| Unit | Found in the file | Maturity | In scope |
|---|---|---|---|
| <Nav (global)> | <Yes — one composed frame, no components yet> | <flat mockup> | <Yes> |
| <Pricing (module)> | <No — nothing in the file resembles this> | — | <Mismatch> |

Mismatches: <none, or the numbered list put to the owner, each with exactly what's missing>
Confirmed: <pending owner confirmation, or the date/note once answered>
```

Two outcomes, and only two:

- **Every row matches.** State it plainly ("every unit requested is present, ready to structure") and move to Structure — bounded to exactly this table's rows, nothing else.
- **A row doesn't match.** Stop. Do not build a substitute, do not interpret the request more loosely to make it fit, do not treat "the file doesn't have it" as license to design it. Put each mismatch to the owner as a numbered decision — the same discipline `SKILL.md`'s Record and report uses at the end, moved here, before any work starts instead of after. Wait for the answer before touching Structure.

### A worked mismatch (the generic case behind "components only, no mockup")

```markdown
## Scope & Plan — Example Co.

Requested: "Import the Example Co. marketing site from this file" (five sections: Nav, Hero,
Features, Pricing, Footer).

| Unit | Found in the file | Maturity | In scope |
|---|---|---|---|
| Button style (Primary/Secondary) | Yes — one component set, `CMS: button` already declared | Contract-ready | Yes |
| Icon set | Yes — 6 icon components, `CMS: icon` declared | Contract-ready | Yes |
| Nav | Not found — no composed frame anywhere in the file | — | Mismatch |
| Hero | Not found | — | Mismatch |
| Features | Not found | — | Mismatch |
| Pricing | Not found | — | Mismatch |
| Footer | Not found | — | Mismatch |

Mismatches:
1. The file holds a button and icon component library only — no page section is composed
   anywhere. "Import the marketing site" cannot be satisfied from this file as it stands.
   Options: (a) scope this job down to the button/icon library only, imported as style presets,
   with the five sections built some other way; (b) the owner supplies or points to a file that
   actually composes the five sections; (c) something else. Which one?

Confirmed: pending owner confirmation.
```

Nothing gets structured until that question is answered. If the owner answers (a), the job proceeds with a two-row plan (Button style, Icon set), and Structure never opens an `Items` or `Sections` page at all — a small, complete job, not a failed big one.
