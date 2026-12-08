# Shape dividers on the Section (2026-11-25)

Phase 2 of the Divi sprint (popups, sticky on any element, shape dividers, countdown, timeline and table of contents,
built for v1 after `docs/internal/roadmap/DIVI-STUDY-2026-11.md`). Plugin schema 2.21.0.

## What was missing

Divi's sections take a divider: a shape at the top or bottom edge, such as a wave, a slant or a curve, in a colour,
height and number of repeats, flipped, in front of or behind the content. A band then ends in a wave instead of a
straight line. No group painted a shape, and the Section had no element for one.

## What it does

- **Two elements.** The Section has **Divider top** and **Divider bottom** (`dividerTop`, `dividerBottom`).
  - Each is an empty `<div aria-hidden="true">` that its values draw. The template writes it only while it shows
    (`c.visible()`), so a preset that hides them renders the same HTML as before.
  - Both start hidden, with these values:
    - placed absolute across the band at its edge;
    - the stack order −10: over the background video, which comes before them, and behind the content;
    - pointer events none;
    - 40 px tall, 64 px from `md`;
    - white, a `wave`.
  - The top one is mirrored upside down, so its shape hangs from the top edge.
  - Their profile, `section:divider`, offers Shape, Repeat, the background colour, opacity, the height and both
    mirrors, beside the universal place, stack order and visibility. No other element takes a shape.
- **Twelve shapes, the plugin's own** (`controls\Shapes`, the one source). Each is SVG markup in a 1200 × 120 box,
  filled toward the bottom edge and stretched to the element.
  - The shapes: Slant, Triangle, Off-centre triangle, Arrow, Curve, Off-centre curve, Wave, Layered waves (by
    opacity), Mountains, Zigzag, Clouds and Steps.
  - Each is a utility, `fl-shape-<slug>`, whose mask is the shape. The element's background colour shows through the
    mask, so the colour is any `bgColor`: the palette, the Brand's, an ink surface or a gradient.
  - `css\SourceList` writes the utilities into the site's generated `_fl-sources.css`, with an `@source inline` that
    compiles all twelve, as `grounds.css` does for its tones. So the preview frame draws a shape before a preset
    using it is saved. They cost the site's CSS about 2 KB gzipped.
- **Two groups.**
  - **Shape** (`shape`): pills, one shape at every breakpoint, as the background tone. The editor draws each as a
    wide swatch of the shape in the text colour (`DisplayBuilder::preview()`, `widgets/preview.ts`), its name
    the button's.
  - **Repeat** (`shapeRepeat`): 1 to 6, per breakpoint. It is `[--fl-shape-repeat:N]`, which the shape's
    `mask-size` divides the width by.
  - Both are in a panel section of their own, **Shape**, first in the panel.
- **The rest is existing groups:**
  - the flip: Mirror sideways and Mirror upside down;
  - the arrangement: the stack order, −10 behind the content and 10 in front of it;
  - the height: `imageHeight`.
- **Stored presets.** `presets\DividersUpgrade`, migration-only (`m261125_002400_fl_section_dividers`, in
  `SettingsUpgrades::SINCE['2.21.0']` for older preset files), gives every stored Section preset the two nodes:
  - their starting values, frozen as the manifest's on 2026-11-25;
  - hidden.

  So either draws as a new preset's does once an editor shows it. The shipped Section files hold the same, so
  `presets/install` reads them as unchanged. Its `safeDown()` refuses; the rollback is the snapshot
  `pre-section-dividers`.
- **One new shipped preset.** **Band: Dark, Wave** (`band-dark-wave`) is Band: Dark with both dividers shown. That
  makes 9 Section presets and 80 shipped presets.

## Not built

- A shape on any other element, such as an image cut into a wave: only the Section's dividers take Shape.
- A shape of the site's own, such as an uploaded SVG.
- A shape per breakpoint: the height and the repeat are responsive, the shape is not.
- The Figma importer translating a divider: a Figma design's shape stays a vector.
- Animated dividers.

## Verification

- **Pest:**
  - `tests/Controls/ShapesTest.php`:
    - twelve valid SVG data URIs;
    - one utility each and the inline source, carried by `_fl-sources.css`;
    - the groups and their compile;
    - only `section:divider` offers Shape;
    - the swatch previews.
  - `tests/Presets/DividersUpgradeTest.php`:
    - the upgrade adds the missing nodes only;
    - each 2.20.0 shipped file becomes its 2.21.0 file;
    - the manifest's starting values equal the frozen ones;
    - the migration declares 2.21.0 and refuses to go down.
  - `tests/Render/DividersTest.php`:
    - the profile;
    - no divider where hidden, in both modes;
    - shown dividers as decorative layers at their edges, in order.
  - The goldens: the 8 Section presets byte-identical, and new ones for Band: Dark, Wave.
- **Vitest:** the twelve swatches (`tests/widgets/choice.test.ts`) and the node and listing pins.
- **The fixture site:**
  - after `craft up` and `presets/install` (one added, the rest unchanged), `/fixture-kit`'s HTML is identical but
    for its asset hashes and a form token;
  - `css/verify` reports 0 missing, its data URLs accepted.
- **Browser:** `tests/e2e/specs/S-dividers.spec.ts`, read-only, 45 of 45 in Chromium, Firefox and WebKit over five
  runs. On the guide's live preview of Band: Dark, Wave at 1280 and 375 px:
  - each divider spans the band at its edge and its height;
  - the wave's crest is white and the band shows above its trough, read from pixels;
  - the editor offers the twelve swatches and six repeats on a divider, and a pick redraws it in the frame.
- **The owner's review:** a contact sheet of the twelve shapes, top and bottom, on Band: Dark. It moved Layered waves
  to three smooth waves out of phase.

## The Section presets in two groups (2026-11-26, plugin schema 2.23.0)

The owner found the Section grid confusing beside Divi's (four spacing presets and five bands) and chose two groups
(the presets grid, `presets/listing.ts` `sectionGroups()`): **Default**, a Section on the page's background, and
**Band**, one whose root paints a background of its own (a Background tone other than Page, or a colour with no tone).

- **Default:** None, Space above, Space above wide (renamed from «Space above: None / Default / Wide»), Sticky bar.
- **Band:** Wave band (`band-dark-wave`, renamed, Divider top now hidden) and **Slant band** (`band-slant`, new: the
  grey tone, `neutral-100`, Divider bottom a white Slant). Each ends in its shape at its bottom edge only.
- **Folded** (`m261126_002600_fl_section_presets`, `services\ContentMove`, drafts and revisions included): Compact →
  Space above; Light and Grey → Slant band; Dark and Brand → Wave band. A folded preset a site edited, or made its
  Section default, stays as the site's own. On fields-library-web Light and Grey read as edited only because phase 6's install
  had written the popup options into them; unused, they were deleted by hand.
- **Counts:** 9 Section presets, 89 shipped.
- **Evidence:** `SectionPresetsTest` (the fold, the targets' names, the dividers), the goldens (5 removed, Wave band's
  top divider gone, Slant band's new), `SectionBandsTest` and the layout contract on the two bands, `S-dividers` (each
  band's shape at its bottom only, read from pixels on the guide's live previews at 1280 and 375 px).
