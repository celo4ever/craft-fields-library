# Verification: evidence, not a look

A prepared Desktop must render as before, and a new version must hold its range. Both are shown with numbers and pixel diffs; a screenshot that "looks the same" is not evidence.

Two tiers. The per-component match-check below runs constantly, right after each component, and catches a wrong or missing element while it is still one undo away. The rest of this file — the "before" diff, the scripts, range checks, the contract check — runs per section and once over the whole file, and catches drift the per-component check is too coarse to see (a sub-pixel move, a hover state nobody re-opened). Neither replaces the other: the per-component check is cheap and constant, the full diff is occasional and exact.

## Per-component match-check (every component, right after building it)

Never batch this to the end. Build one component, check it, fix what fails, only then move to the next — a defect found after ten more components were built on top of it costs ten times as much to trace.

**This is a fixed procedure with a fixed output, not a judgement call.** It does not depend on noticing, remembering or feeling thorough — it depends on filling a table with literal values, the same six rows, every component, every time, whether the component is the first of the job or the hundredth. A run that skips a row is an incomplete run, visible as an incomplete row, regardless of what the person or agent running it believed at the time. "I checked it", "it looks right" and "that one's fine" are not entries — a cell holds the value actually read, or the row is blank and the check has not happened. This was written after a real session filled in "measured by eye", "looks about right" and plain blanks for exactly the rows below, four times, each one caught only because the owner asked "is this really the same?" again; the table exists so that asking again is never what finds the gap.

### First, a screenshot — but it does not close the check

Screenshot the new component (`get_screenshot`, or `frender.py`) next to the matching region of `<Context> / Archive`. Useful for spotting something grossly wrong before spending time on the table, and worth keeping as a visual record — but a screenshot comparison alone is exactly the kind of check that lets a real gap through, because a layered gradient, 0 spacing instead of 12, or a left-aligned element 154px off centre all "look right" at a glance. The table below is mandatory regardless of how the screenshot looks.

### Zero: list every layer, before checking anything

A category is checked against a **layer**, not against "the component" in the abstract — "Sizes: yes"
decided by reading one text node's font size, in a component that also has an icon and a frame with its
own corner radius, is not what it looks like: it is one layer checked and two not checked, wearing the
same tick as if all three had been. This is exactly how a real session's Closing CTA table passed, twice —
"Sizes" was satisfied by the paragraph's letter-spacing, the icon's own size was never in it — and a
missing scale constraint on the icon sat underneath an unread row for two more rounds, found only by being
told a third time to look again.

So before a single category is checked, list every visible layer the component has — source and built, by
node id and name, flat, including icons and decorative frames, not only the layer with the text in it:

```markdown
Layers: 32:336 Paragraph (text) · 32:338 Icon button (frame) · 32:339 Arrow (icon instance) → vector
```

**A perceived "image" or "mockup" area is two layers until its own parent is checked, not one.** A screenshot
or a device mockup reads as a single flat visual unit, and it is tempting to list it as one layer with one
image fill — but the source frequently wraps it in its own full-width card: a decorative background (a
gradient, a tint) sized to the section's content width, with the mockup inset a fixed amount inside it. A
real session built Hero's and Entries' product screenshots as a single frame matching the *inner* mockup's
own size (871 px, 807 px) and never built the *outer* card (961 px, its own two-stop gradient) wrapping it
at all — every number the match-check read for that one frame was correct, because the frame it read from
was never the whole layer to begin with. Before listing an image/mockup area as one layer, read its real
`node.parent` in the source: if that parent's own width is wider than the image and it carries a fill of its
own (not `[]`), that parent is a second layer on the list, with its own Fills/Sizes/Spacing/Position row —
not a padding number folded into the image's own frame. A parent with no fill (a purely organisational
group) is not a layer to add; the distinguishing question is always "does this ancestor paint something",
never "is there an ancestor".

That list is what the table below gets checked *against*. A layer left off this list at the start is a
layer no category reaches, by construction.

### The table

Write this into `LOG.md`, one table per component, before moving to the next. A row is one category
checked against one layer from the list above — a component with three layers and a category that applies
to all three gets three rows for that category, not one:

```markdown
### <component name> — match-check

Layers: <id> <name> · <id> <name> · <id> <name> ...

| # | Category | Layer | Source (value) | Built (value) | Match |
|---|---|---|---|---|---|
| 1 | Text | | | | |
| 2 | Count | | | | |
| 3 | Fills | | | | |
| 4 | Sizes | | | | |
| 5 | Spacing | | | | |
| 6 | Position/alignment vs. top-level frame | | | | |
```

Add a row for every layer a category genuinely applies to; skip a layer for a category only when that
category plainly does not exist on it (a frame with no text has no Text row), and even then prefer `n/a`
over silently omitting the row — the same rule as before, now applied per layer instead of once per
component. `Match` is `yes` only when the two values are identical, or `reg` with a one-line regularisation
note (a logged rounding, ≤ 2 px per the Hard Rules' tolerance). Anything else is `no`, and the
component is not done. A blank cell means that layer's check in that category was not done.

### What each category is, as a fixed step — not an impression

1. **Text.** Read `node.characters` on the source node and on the built node. Paste both strings into the table. `yes` only for an exact character match.
2. **Count.** Count the source's repeated children (`node.findAll(...)`, or the number already on record in `SURVEY.md`'s per-section notes) and the built node's the same way. Two numbers in the table.
3. **Fills.** Read `node.fills` (and `node.effects` where present) on **every visible layer on the list above**, source and built — backgrounds, decorative shapes, icons, anything behind the main content included, not only the layer that is the obvious point of the component. A fill this step did not query with `use_figma` is a fill this check did not do, whatever a screenshot looks like.
4. **Sizes.** On **every layer on the list that has a size-bearing property** — `fontSize`/`fontName` on text, `cornerRadius`/`strokeWeight` on a frame or vector, `width`/`height` on an icon's own vector, not just its frame. A resized icon instance's *frame* reporting the right size proves nothing about its *vector*, which can stay pinned at its original size inside that frame with no error raised — read the vector itself, every time an icon is used anywhere other than its own canonical size. On every image or media-fill layer specifically, read `layoutSizingHorizontal`/`Vertical` and whether `lockAspectRatio()` is set, not only the literal width/height: a layer built with a one-time `.resize()` to the source's own width at the breakpoint just built reads as a numeric match here while staying frozen at that exact pixel width on every other breakpoint — the defect three components repeated in one session before it was caught, each time only at Versions, after this check had already passed them. Numbers (and the sizing mode) in the table, per layer, not an impression of scale.
5. **Spacing.** Every sibling gap: the auto-layout frame's `itemSpacing` and padding properties directly where the node already uses auto-layout, or the measured `x`/`y` delta between siblings where it does not yet. Both sides' numbers in the table. Never a round number chosen because it "looks about right", and never left at whatever a newly created auto-layout frame defaults to (0) without reading what the source actually uses.
6. **Position/alignment.** For every layer on the list whose size does not fill its container: read its `x`/`y` relative to the nearest ancestor that exists on **both** the source and the build — normally the top-level section or global, found by walking up from each node until a shared ancestor is reached. Record both coordinates and which ancestor they were read against. Comparing one node's position inside its own wrapper against another node's position inside a *different* wrapper produces numbers that can look comparable and are not — this is the row a real session got wrong by doing exactly that. Separately, state the alignment itself in words (centred / start / end) for both sides: Figma's auto-layout silently defaults an unset `counterAxisAlignItems`/`primaryAxisAlignItems` to start, so an unset property is a guess standing in for a fact, not a default worth trusting.

### A layer the Survey never named is a defect of its own

If, while listing layers for this table, a visible layer turns up that is not in `SURVEY.md` and is not
something the build just added on purpose — stop before checking anything else and confirm it against the
source: a shape that "looks like it should be there" (a border on a button, a circle around an icon,
because similar components elsewhere in the file have one) is exactly how a fabricated layer gets built —
query that specific node's own `fills`/`strokes`/`effects` before adding anything that was not explicitly
read, never because the pattern is common elsewhere in the file.

### Re-checks

If asked to verify again, or if any row comes back `no`, refill **every row for every layer**, not only the
cell that failed — a second gap in the same table means the first pass's method skipped a layer or a
category, not that the component had exactly one mistake. Keep the first table in `LOG.md` alongside the
corrected one; the gap stays on record either way.

## The "before"

- **Work in a copy and keep the original untouched.** The same node ids then render the design as it was, at any time: render the id in the original file and in the copy, and diff.
- **A variant no page shows** (a Hover state): place a temporary instance with the same content and size in both files, compare, delete. Do it for every component's hover variant after binding variables, not only the section's: Services' card hover lost its overlay's opacity unnoticed.
- **After a restructure that moves things** (the page margin into the component), compare the content box: crop the copy where the content now starts (`aligndiff.py <orig> <copy> 40`).

## The scripts (`scripts/`, pure Python, no dependencies; run with `python3 -I`)

| Script | Use |
|---|---|
| `frender.py [--env .env] <fileKey> <outdir> <prefix> <id> …` | renders nodes at scale 1 through the REST images API, many per call (token from `FIGMA_TOKEN` or the nearest `.env`, never printed) |
| `pngdiff.py a.png,b.png …` | differing pixels (channel delta > 24) and their bounding box; "identical" is the goal |
| `aligndiff.py orig.png copy.png <ox> [<oy>]` | the diff with the copy offset, plus the best shift within ±2 px: tells a 1 px move from a real change |
| `banddiff.py orig.png copy.png [band] [shift]` | a tall page band by band, each with its best vertical shift: shows where sections moved and by how much |
| `pngcrop.py a.png b.png out.png x0 y0 x1 y1` | the same box from both, stacked, and the diff clusters by row band: to look at a difference |
| `side.py out.png a.png b.png …` | renders side by side (yours next to a reference, or the range columns) |
| `shrink.py in.png out.png <k>` | downscale before reading an image back (tall pages, wide rows) |

## Reading a diff

- **Identical, or a best shift of ±1–2 px** with no residual: a rounding or regularisation. Log it.
- **A residual at the best shift:** crop and look (`pngcrop.py`), then read the numbers.
- **Numbers say why.** Read both nodes from REST (size, padding, line height, alignment, visibility, run overrides) and compare. Examples:
  - a 1 px vertical move came from a line height turned from 140.8 px into 110 %;
  - a 2 px move came from a 54 → 56 padding.
- **Video and animated fills** differ frame to frame; judge their areas by eye.
- **Overflowing content renders outside the box**: a render wider than the node means something overflows (a fixed child in a narrower instance).

## Range checks

- **The importer checks the range too** (`figma-verify`'s range check): every version's range ends, against its design width, for sideways scrolling, a node leaving its parent and siblings running into each other. A design that passes in Figma at the design widths can still fail between them: a fixed width that a direction change left behind (the Footer's «Top» at 1236 px), or a scaled layer in a padded parent.

- **Look for what a fixed height cuts** at the narrow end of each range: at 1024 a text wraps to more lines than at 1440, and a card with a fixed height and Clip content cuts its last layer (Ilumnia's first service card cut its button; the card was an instance whose height had been fixed by an override). Hug it.
- **Look for what a maximum leaves empty** above the design width: render the section wider than 1440 (1905 px) and check that nothing stops short of its row.
- **Check the content width** at the same 1905 px: the frame bound to `content-width` is that wide (its `width` reads the variable's value), centred in the section (equal space either side, ±1 px), its background still across the whole row, and the margin inside it; at the design width it is as wide as before. Record the four numbers (frame width, left and right space, root width) per section.

- **Square boxes** (`checkBoxes`, `snippets.js`): nothing sticks out of its parent or sits off its row's line but the crops and break-outs the design shows. The importer's plan reports the in-flow and off-centre cases as `contract.box`; a box that matches between Figma and the render (`figma-verify`) is still wrong when Figma's own box sticks out.

- **The `<Context> / QA` page** (`workspace-layout.md`): one row per section, one column per width, fresh instances of the version under test, each labelled `<section> · <width> px`.
  - Mobile: 360, 390, 767 (and 1023 when it serves up to 1023).
  - Tablet: 768, 1023.
  - Laptop: 1024, 1279.
  - Desktop: 1024 (and 1440), and 1905 for the content width.
- **Unclip the QA frames**, or descenders and overflow get cut and look like bugs.
- **Read every column** after rendering (`frender.py` the rows, `shrink.py`, then Read). What to look for:
  - text that wraps where Desktop does not;
  - cut or overlapping content;
  - cards of different heights in a row;
  - empty bands;
  - things that stay small at the wide end of the range.
- **What Figma cannot show** is noted next to it, not "fixed":
  - a Scale-constrained text does not grow its font in Figma;
  - a scrolling row shows its items cut.

## Contract check

Before reporting, scan every prepared set (`checkContract` in `snippets.js`):
- frames without auto layout, and groups;
- own texts without a property or without a text style;
- solid fills and strokes without a colour variable;
- paddings and gaps without a spacing variable (the gap under space-between is ignored, so set it to 0);
- a rounded corner without a number variable of the Radius collection (`contract.token`; this session's own `checkContract` script never checked `cornerRadius` binding at all, and a button's corner radius reached the importer's own `figma/styles` before the gap was caught — check every rounded corner, not only fills, spacing and gradients);
- fixed sizes with decimals;
- masks and blend modes, which the CMS does not draw.

Check by hand that each button and link set has its `CMS: button` or `CMS: link` line, a set named like one that is not its `CMS: container` line, and each icon component its `CMS: icon` line (the snippet reads no main component's description). Check by hand too that every item of a header's, a footer's or a menu panel's menu is an instance of the Text link set, whatever its name: the importer stops only a run of loose texts that share one name (`contract.list`) and a component named like a link (`interpret.button.unmapped`); texts named after their labels («Home», «About») and an item component named «Item» pass unseen, so this hand check is the gate.

Run `checkBoxes` too: besides the layers out of square, it lists a variant whose drawing reaches past its set's frame (`outside its set`) and one Figma has never drawn (`not drawn`, no render bounds: the pull then reads its PNG from its top-left and every diff of it is offset). A menu panel (C16) is a `break-out` and `off-centre` by design.

Report what remains and why (a −1 border gap is not a token).

- **REST renders are RGBA, and `pngdiff.py` compares RGB**, so a transparent pixel reads as black. Flatten both on white first (`side.py`, `shrink.py` and `banddiff.py` flatten on their own). A section that paints no fill renders transparent almost everywhere: a diff near 100 % on it is this, not the design.
- **A render grows with shadows and overflow.** Crop it at the blur's offset before diffing.
- **Dry-run a design system the site's Brand was not loaded from.** Run the importer's pure modules on the host with that file's foundations export and a scratch map (`schema: figma-map@1`) before loading its Brand: the plans, the style sets and the contract check, with no site write.
