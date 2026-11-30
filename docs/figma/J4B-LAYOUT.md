# J4b: layout by declaration

> **Superseded in part by the one path (PLAN §27, 2026-10-21).** Every file is now read by its declarations, so there is no measured path for other files, and an unbound padding or gap decides no value. The rest of this record stands.

> **Superseded in part by the unified Brand's phase 6 (docs/specs/BRAND-TOKENS.md §8, 2026-11-21).** A padding or gap bound to a spacing variable is now the Brand's token of that variable (`space-24`, `lg`), so §1's «never a Brand spacing token» no longer holds: a Brand edit moves the import. A padding under a border CSS draws inside the box keeps the length §1 describes (`translate.spacing.inset`). CONTRACTS §4 is current.

Part of D11's J4 (PLAN §27). J4a read the colours and the text styles. J4b reads what the layout declares:
- the spacing variables (§1–2);
- the −1 gap of shared borders (§3, DESIGN-CONTRACT §3);
- locked aspect ratios, minimum and maximum sizes, and rows that scroll sideways (§4–5);
- grids and Scale texts (§6–7);
- what a real pull showed: per-version paint (§8).

## 1. Spacing by variable

When the snapshot comes from the foundations' Figma file, Translate reads each padding and gap through the variable it is bound to. Normalize keeps those ids in the layout's `variables` (CONTRACTS §3).

- **A bound side** takes its variable's length. The value is the Tailwind step that measures it exactly (`space/16` → `4`), or else the exact length (`space/412` → `412px`).
  - It is never a Brand spacing token. The owner can retune a Brand token on the Brand page, but the Figma variable is a fixed length.
  - A group that covers several sides needs every one of them bound: `paddingAll` all four, `paddingY` the top and the bottom, `paddingX` the left and the right.
- **An unbound side**, or one bound to a variable that is not in the foundations, is the error `contract.token` (C4 · S2), and no value is decided. A 0 needs no variable.

## 2. Exact lengths in the registry

The seven padding groups and the three gap groups take exact lengths (`custom: {kind: length}`, I3B-EXACT-VALUES.md):
- the templates are `p-[{v}]`, `px-[{v}]`, `py-[{v}]`, `pt-[{v}]`, `pr-[{v}]`, `pb-[{v}]`, `pl-[{v}]`, `gap-[{v}]`, `gap-x-[{v}]` and `gap-y-[{v}]`;
- the reason is the Tailwind scale, which stops at 96 (384 px), while a Figma spacing variable can be longer (Ilumnia has `space/412`).

The margins take none, because no Figma layout measures a margin.

In the editor:
- the box model widget gets the exact-value input, after the linked value's select and under each side's select, as the corner radius widget has it;
- the gap groups get it through the segmented widget.

No stored preset changes: none of them uses an exact spacing. Only the registry hash changes, so the exported schemas are regenerated.

## 3. Shared borders

Figma draws shared borders as full borders on every item with a gap of −1 px. CSS has no negative gap, so the new group `sharedBorders` ("Shared borders", section flex-grid, responsive, on every profile with `gap`) overlaps the children through negative space:

| Value | Classes |
|---|---|
| `none` | `space-x-0 space-y-0` |
| `row` | `-space-x-px space-y-0` |
| `column` | `space-x-0 -space-y-px` |

Each value cancels the other axis, so a column on Mobile can become a row on Desktop (`-space-y-px lg:-space-x-px lg:space-y-0`). A wider breakpoint without the overlap takes `none` (RESET).

Translate:
- turns a −1 gap into `sharedBorders` along the layout's direction, for any file (rule `layout.shared_borders`);
- reports any other negative gap as `translate.gap.negative` and leaves it out.

## 4. Aspect ratio and sizes

- **Aspect ratio.** A node whose ratio Figma locks (`targetAspectRatio`, Normalize's `size.aspect`) gets `aspectRatio`:
  - the registry value (square, video, 4/3, 18/12) when it draws the node's height within the tolerance at the node's width;
  - else the exact ratio: `aspectRatio` takes exact ratios now (`aspect-[{v}]`, three decimals; 780 × 880 → `0.886`).

  Its height then follows its width, so the fixed height a shape or a container would take (`imageHeight`, `minHeight`) is left out. This is how the Benefits items and 07's image scale with the page.
- **Sizes.** Figma's minimum and maximum width and maximum height become `minWidth`, `maxWidth` and `maxHeight`: the nearest value within tolerance, else the exact length. Its minimum height becomes `minHeight` when the height is not fixed, since a fixed height already is the minimum.
  - A button's bounds belong to its style preset, so they are left out.
  - A wider breakpoint without a bound takes the group's neutral value: `auto` for the minimums, `none` for the maximums, `auto` for the ratio (RESET).
- **Vocabulary.** It now measures `min-w-<n>` and the aspect classes.

## 5. Rows that scroll sideways

Figma declares a scrolling frame per version (`overflowDirection`, Normalize's `layout.scroll`: x, y or both). The registry's `overflow` clips at every breakpoint, so a new group, `overflowX` ("Horizontal overflow": Visible, Scroll; responsive, on every profile with `overflow`), carries it:
- **The row.** A layout that scrolls sideways is `overflowX` `auto`, and `visible` at a wider breakpoint that does not scroll (RESET). Its clipping there is no cut, so it gives no `overflow: hidden`.
- **The children.** The children of a scrolling row keep their widths: `flexShrink` `shrink-0` and their exact width (`sizing.scroll`). CSS would otherwise squeeze them into the box. `flexShrink` has no neutral value, so `shrink-0` stays at wider breakpoints. It is harmless there, because a filling child still grows, and since J8 it does not warn: every child that hugs or keeps a fixed width along a row takes `shrink-0` anyway (J8-FIDELITY.md §5).
- **Vertical scrolling** has no group yet: `translate.overflow.vertical`.

## 6. Scale texts: a size that follows the component

A text Figma scales with its parent (an absolute layer whose horizontal constraint is Scale, such as Ilumnia's footer wordmark) keeps its proportion at every width. A fixed size cannot do that: the Desktop wordmark, 318 px, is wider than the footer at 1024 px.

- **The group.** `textScale` ("Fluid size", on every profile with `textSize`) sizes a text as a share of the component's width. Its values are 5, 10, 15, 20 and 25 %, and it takes exact values of a new kind, `cqw` (`[font-size:22.08cqw]`).
- **The size container.** A `cqw` value needs a size container, so the variant root takes `system.sizeContainer` (`@container`) whenever a node sets `textScale` or holds an Advanced class in a container unit. The component group (P9) works the same way. In PHP this is `NodeClasses`, in TS `compileNodeClasses()`, and the preview patches the root when the condition changes.
  - It is added only then, for two reasons: size containment would collapse a root that shrinks to its content, and it would hold the fixed descendants of a nav overlay.
  - The safelist carries `@container` with the other system classes, and css/verify finds its rule.
- **Translate.** A Scale text gets `textScale`: its size over the root's width at each breakpoint, `88 / 390` → `22.56cqw` and `318 / 1440` → `22.08cqw` (rule `text.scale`). It gets no `textSize`, in either path; a declared text keeps its `textStyle`.
  - Its box needs no width or height of its own: Build already places a Scale layer with percentage insets, so the box scales with its parent.
  - Translate used to give it its fixed Figma width as well, which defeated those insets. It no longer does, for any absolute layer scaled on that axis.
- **The reference is the parent (2026-10-21).** The share is over the text's **parent**'s content width, and Build makes that parent a size container (`@container`; the root keeps its system class). The insets are percentages of the parent and the size a share of the parent, so both follow one width. Before, the size was over the root's content box while the insets were percentages of the root's padding box: they agreed only at the design widths, and Ilumnia's wordmark slid off the content between them (27 px at 1024) and overflowed the root's fixed height above 1440. The design contract now asks for a reference frame (C13), and `contract.scale` warns of a parent with side padding or without a locked ratio.

## 7. Grids

Every grid in Ilumnia has equal columns (`repeat(n,minmax(0,1fr))`, which is `grid-cols-n` exactly) and rows that hug (`repeat(n,fit-content(100%))`, CSS's auto rows). Its children span one cell each, in order. Translate:
- **The grid.** It sets `containerDisplay` `grid` and `gridCols` with the count. The count used to go through the length path, which measures no count, so no import ever had it. A count the registry lacks (it has 1 to 5) is `translate.grid.columns`.
- **The gaps.** The column gap becomes `gapX` and the row gap `gapY`, by variable (§1). A flex layout that is a grid in another version gaps by axis too, so every version sets the same groups.
- **The hairline.** A 1 px gap is the hairline of a grid drawn over its border colour (DESIGN-CONTRACT §3, 08's Laptop cards). It needs no variable.
- **Other tracks** are `translate.grid.tracks`, and the grid keeps equal columns.
- **Children.** Figma's cells (Normalize's `size.grid`) are checked against the auto placement: a span, or a cell out of order, is `translate.grid.placement`.
  - A child that fills its cell needs nothing, since a grid stretches its children.
  - A fixed width is the exact width.
  - A fixed height is the container's minimum height, or the shape's height, unless an aspect ratio gives it.

## 8. The real-data pass: per-version paint

A pull and plan of two prepared Ilumnia sets, the Footer and 08 Pricing, from the owner's copy, showed what the synthetic tests could not. 08 paints per version: on Laptop the Build and Maintain cards are Flat over the border colour, a grid with 1 px gaps, while Desktop and Mobile give each card its own border. The registry kept fills, borders, radii, shadows, colours and fits at one value for every breakpoint, so 08 lost its Laptop look (17 `translate.responsive.fixed_group` warnings).

- **Responsive paint (D6).** The groups Translate decides per version are now responsive, as I2 opened the layout groups:
  - `textColor`, `textTransform`, `bgColor`;
  - the radius and its four corners;
  - `borderWidth`, `borderSide`, `borderStyle`, `borderColor`;
  - `boxShadow`, `opacity`, `blur`, `backdropBlur`, `objectFit`.

  Those that take hover take it per breakpoint too (`md:hover`), as the engines and the editor's scope already allow. The groups that remain fixed are behaviours (hover effects, transitions, cursor, the button style groups, z-index, centring) and `overflow`, the clip.
- **Neutral values.** `flexGrow` gets `none` (`flex-initial`, CSS's initial flex), so a column that fills on Mobile and hugs on Desktop says so. `objectFit` resets to `fill`, the CSS initial value. `borderSide` keeps none: a `border-0` reset would fight a full border set at the same breakpoint.
- **Quieter plans.** A value kept from a narrower breakpoint that draws nothing where it stays no longer warns: a grid's columns on a layout that is no grid there, a flex direction or wrap on a grid, a border colour on a version with no border.
- **Result.** The Footer plans with one warning, its background image (J6). 08 Pricing went from 28 warnings to 1: a stroke on three sides, which `borderSide` cannot draw.

## 9. Review fixes (2026-10-20)

An independent review of J4a–J4c found these, each now fixed and tested:
- **The fluid size's base.** `cqw` measures the size container's content box, so `textScale` divides by the root's width less its side padding. The real Footer, with 40 px sides, had drawn its Desktop wordmark at 300 px instead of 318.
- **`textScale` values.** They are keyed `5cqw` to `25cqw`, the exact values they equal, so an exact `10cqw` is the value `10cqw` (I3b X4). The button and link profiles no longer take the group: a style preset's root is the button, which a size container would collapse.
- **A hover-only layer** keeps its own opacity per breakpoint under the component hover (`lg:groupHover`). The opacity became responsive in J4c, and this case had broken then.
- **Scroll and clip.**
  - Next to `overflow: hidden`, `overflow-x: visible` computes to auto, so a scrolling row that clips at a wider version stops scrolling as `hidden`, a new `overflowX` value.
  - Only a horizontal scroll is exempt from the clip, and the clip measures every item of a list, not only its first.
  - A scrolling frame without auto layout keeps its scroll.
  - Parser R2 counts only `overflow-y-*` as structural now, since `overflow-x-*` is the `overflowX` group.
- **A negative gap between wrapped lines** is the warning `translate.gap.negative`, never a `contract.token` asking for an impossible variable.
- **Grids.** A child after a list is placed by the list's items, and a hugging child keeps its size (`w-fit`, `self-start`).
- **The hover probe** carries its version's modes and position, so a declared text's or a Scale text's hover raises no spurious warning.
- **Foundations.**
  - A size missing a mode's value is an import error.
  - A Desktop mode beside a Laptop one applies from `xl`.
  - An unknown explicit mode falls back to the default mode's breakpoint.
  - A declared size with no value in a mode warns and takes the measured size.
