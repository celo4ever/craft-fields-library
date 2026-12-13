# Text marks: a word with its own style, editable

The direction the owner chose on 2026-11-11, after the home Hero's title lost the gradient of one of its words. Each
step gets its own implementation plan before any code. Roadmap: `imp-text-marks` (imports, first) and
`lib-text-marks` (the library's titles, after).

## What prompted it

The home Hero's title «Less setup. / More possibility.» (Editor style guide) paints «possibility.» with a linear
gradient whose stops are Brand colour variables: a fill override on characters 17 to 28. Rich text keeps only bold,
italic and links (I4e), so the importer warns (`interpret.text.mixed`) and the word takes the title's own colour on
the site.

What exists to build on:

- **A text with bold, italic or linked runs imports as rich text** (`fl_simple_rich_text`, CKEditor), and a heading
  prints it through `fl.inline()`, its paragraphs joined by `<br>`.
- **That field's CKEditor is the full one** (headings, lists, block quote, HTML embed), too much for a title.
- **The Brand mirrors the Figma foundations' variables and text styles**, not paint styles: a gradient has no home in
  it yet.
- **The HTML purifier** (`config/htmlpurifier/Default.json`) keeps no class on a `<span>`.

## Problem

How might a word a design paints in its own style (a colour, a gradient, a weight, a family) reach the CMS as a mark
an editor can move to other words, with its look defined once, in the Brand?

## Direction

Declare, don't deduce.

- **The Brand gains «Text marks».** Each mark has a name and a look: a colour or a gradient of Brand colours, and any
  text property a word may change (weight, family, size, decoration). `brand/export` writes one `.fl-mark-<slug>` rule
  per mark into `_fl-brand.css`, and a Brand file carries them.
- **Figma declares them.** A style named `Marks/<name>` applied to the word. `figma/foundations` turns each into a
  Brand mark. A word with a style of its own and no declared mark is a contract error naming its prepare step.
- **The import marks the same words.** The text becomes `…More <span class="fl-mark-<slug>">possibility.</span>`, so
  the block's content starts as the design shows it.
- **An inline-only editor for titles and short texts with marks**: bold, italic, link and «Styles ▾», with no heading,
  list or block, so no `<p>` lands inside an `<h1>`.
- **The editor moves a mark like bold.** The look stays the Brand's: an entry holds content, never a style.

## Assumptions to validate (in this order)

- [x] Figma's REST API reports which style a range of a text uses.
  - **The probe** (2026-11-11), in the Ilumnia copy and removed afterwards: a temporary text, a paint style
    `Marks/Probe` (a gradient) applied to «possibility.», and a text style `Marks/ProbeText` (Inter Bold) applied to
    «setup.». It was read with `GET /v1/files/<key>/nodes`.
  - **The style ids.** Each range's `styleOverrideTable` entry carries the style it uses: `inheritFillStyleId` beside
    its `fills`, and `inheritTextStyleId` beside its font properties.
  - **The names.** The response's `styles` map names each id with its type: `Marks/Probe` is `FILL`,
    `Marks/ProbeText` is `TEXT`.
  - **So a `Marks/<name>` style is a declaration the importer can read.** The snapshot already kept both the per-range
    ids and the `styles` map (`SnapshotBuilder::KEYS`).
- [x] CKEditor is the site's choice (2026-11-13, `docs/internal/records/LICENCES.md`): without it the inline text and the rich text are
      plain text, a marked word imports as its text (`DemoContent`), and the Brand page says the marks need CKEditor.
- [x] Craft's CKEditor takes the marks list from the plugin at run time. `craft\ckeditor\Field::EVENT_MODIFY_CONFIG` gives
      CKEditor's style dropdown one definition per mark, and the CP draws them (`fields\TextMarkEditor`, 2026-11-11). It
      shows as CKEditor's own «Styles» menu.
- [x] The purifier keeps exactly the `fl-mark-*` classes. On the inline text, `EVENT_MODIFY_PURIFIER_CONFIG` sets
      `Attr.AllowedClasses` to the marks' classes: a saved `class="evil big"` is gone, and `class="fl-mark-logo-light other"`
      keeps only its mark (2026-11-11).
- [x] `fl.inline()` prints an inline title with its spans and no `<p>` (the home's four marked texts).

## Scope

**Imports first** (`imp-text-marks`, done 2026-11-11, PLAN §42):

- Brand marks: the Brand page, `brand/export`, Brand files and `figma/foundations`.
- The contract rule and its prepare step.
- The inline field.
- The importer's translation.
- **The proof:** the home Hero shows «possibility.» as in Figma, and an editor can move the mark.

**The library after** (`lib-text-marks`, the owner's second step, done 2026-11-12, PLAN §43): the library's titles
(Hero, CTA, Section…) take the inline field and the marks, with no new node per preset, since the mark is the Brand's.

- **The headings' title and subtitle** of the 14 library components with a heading are inline texts
  (`fl_title_field` and `fl_subtitle_field` hold `fl_inline_text` under the same element uids, so stored titles
  stay). The heading fragment prints them through `fl.inline()`.
- **The Brand's own marks** (docs/specs/P4-BRAND.md §10): a site without Figma defines its marks on the Brand page's
  Typography tab (a colour stop or the Brand's gradient, weight, font, italic, decoration, case). The «Styles» menu
  lists them with the Figma foundations' marks.

## Not doing

- **Deducing a mark from its values.** It breaks D11 and would make a new «Mark 1» per import for one look.
- **A mark's own element** (`<em>`, `<strong>`, `<mark>`). The owner chose `<span>`: a mark is visual and says nothing
  to a screen reader.
- **A solid fallback for gradient marks.** The owner left it out. Known risk: neither axe nor the Brand's contrast check
  measures a word painted with a gradient.
- **A look per component.** A mark is the Brand's and looks the same everywhere.
- **Marks in the library's chips, card titles, tabs, FAQ questions and testimonials.** They are the plain text
  `fl_simpleLabel`, which also holds texts that must stay plain (a company's name, a phone number); a mark there would
  need a field per entry type, and is rare.
- **A size in the Brand's own marks.** A mark sits in a line; a Figma mark keeps its size.
- **A mark drawn on its own ground in the CP editor.** CKEditor draws every mark as the site does, on its white
  surface, so a mark made for a dark ground (Accent gradient on dark, PLAN §44) is faint there. The owner kept it so
  (2026-11-12): the site draws it on its ground, and a mark declaring its ground was declined.

## Answered questions

- **How do two Figma styles of one name make one mark?** A word may use a paint style for its colour and a text style for
  its weight. A paint style and a text style of the same `Marks/<name>` are one mark: the colour or gradient from the
  first, the font from the second. A run whose two styles name different marks is `contract.text_run` (2026-11-11,
  PLAN §42).
- **Does a link's underline need a mark?** Yes. Figma underlines a link as it makes it, but a link in a text takes the
  text's look on the site and no rule draws its line (Tailwind's preflight takes it off a link), so an underlined
  linked run is `contract.text_run`, whose message names the way: a text style `Marks/Link` with Underline in the
  text's font, its size bound to no variable, so the mark draws the line at the text's size. A link that changes its
  colour takes a paint style of the same name too (F14, 2026-12-13).
- **Does a word on a dark ground reuse a light ground's mark?** No. A mark's colours are the Brand's, the same on
  any ground, so words on a dark ground take a mark of their own. The home's Dark teaser paints «Craft components.»
  with `Marks/Accent gradient on dark` (primary 100 to 300), beside the Hero's `Marks/Accent gradient` (primary 500
  and 400) (2026-11-12, PLAN §44).
