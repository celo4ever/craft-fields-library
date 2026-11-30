# The layout contract of the shipped presets

Every page built from the library's presets has one gutter, one content width and one vertical rhythm, so a new site looks finished before anyone styles it. `tests/Presets/LayoutContractTest.php` holds the rule over the shipped presets.

## The rule

1. **A block's side margin is the Brand's.** A block's outer element spans the screen and takes `paddingX: section` (`--fl-section-px`, the Brand's «Section padding-x»).
2. **Its content is at most the Brand's content width and centred.** The element that holds it takes `maxWidth: section` (`--fl-section-max`, the Brand's «Content width», 1280 px by default) and `centerX: auto`.
3. **No other element adds an outer side margin.** Cards and items keep their own inner padding.
4. **The vertical rhythm is the Section's.** Each section carries the space above it: None 0, Space above `section` (`--fl-section-py`, the Brand's «Section padding-y», 80 px), Space above wide `2xl` (128 px); Compact (`lg`, 32 px) folded into Space above in 2.23.0. A heading shows only with text, so no preset hides it: the four «Vertical: … · No Title» presets folded into these in 2.17.0. A section's heading follows rules 1 and 2. A band (Band: Light, Grey, Dark and Brand) paints its background across the screen and carries `section` above and below it, so its blocks sit inside the colour.
5. **The Nav and the Footer follow rules 1 to 3**, so their content lines up with the page's. Their outer element spans the screen and paints the bar, and their «Container» holds the content.

The gutter, the cap and the centring always sit on one element, so every block's content starts at the same place: on a 1440 px screen with the default Brand, 104 px from each side (the 1280 px cap less the gutter). Where a block has no full-width background, that element is its outer one. Where its background or a track spans the screen (the Hero, the Hero carousel, the Nav, the Footer, the edge tracks below), the outer element spans it with the background and the element inside it takes all three. The element that holds the content never paints a background: above the content width, a background there stops at it.

## Declared exceptions

- **Tracks that run edge to edge** (Brands › Scroll, Testimonials › Scroll, Carousel › Film Strip and Hero Slide) keep their track full width; only their heading follows rules 1 and 2.
- **Nav's Links Right Light and Links Right Dark** keep their pre-layout-contract styles — real, shipped varieties (renamed from Ilumnia Light/Dark, 2026-11-05), just never migrated to this contract.

## Surfaces and corners

Every shipped preset draws its cards, panels, pictures, fields and buttons the same way (owner, 2026-11-29), so blocks from different components sit together on one page. `tests/Presets/SurfaceContractTest.php` holds every shipped preset to it, and a preset of the site's own follows it to look as finished.

| Role | Corners | Surface at rest |
|---|---|---|
| A card, a panel, a list's box (a question, a feature, a plan, a count's unit) | `lg` | white, `borderWidth: thin`, `borderColor: neutral-200`, `ground: page`, no shadow |
| A panel that floats (a nav dropdown, a centred popup) | `lg` | the card's, and `boxShadow: lg` |
| The featured plan | `lg` | the card's, its border `medium` in `ink-accent`, and `boxShadow: lg` |
| A picture or a video | `lg`, `inherit` in a box that rounds it, or none where it fills a card to the card's edge and the card clips it (`overflow: hidden` at `lg`) | none |
| A field (input, select, textarea) | `md` | the form theme's |
| A button style, a chip, a badge | `full` | the style's own |
| What meets the screen's edge: a band, the nav bar, the footer, a side or full-screen popup | none | the band's |

- **The corners are the Brand's.** `md` and `lg` are its radius tokens (`--fl-radius-md`, `--fl-radius-lg`), 8 px and 12 px in the default Brand, so a site rounds or squares every preset at once from **Brand › Spacing**.
- **A card in a dark or brand band is the same light card**, as the layout contract's tones already make it: it takes `page`, and its texts read on white.
- **A hover may add a surface** to an element that has none at rest (an Accordion question, a logo tile); at rest, an element either has none or has the card's.

### Declared exceptions

- **Named looks keep their fill and border and take the corners:** Testimonials card › Dark and Gradient, Entries › Portfolio Grid's tiles, Entries › Featured + Grid's featured panel, and Pricing › Detailed's dark featured plan.
- **Pictures the size of an icon** (Features › Feature Grid and Feature Row) take no corners.
- **Edge to edge:** Carousel › Hero Slide's pictures, the Footer's picture, which fills its panel, and the Section's side and full-screen popups.
- **Lines that are type, not surfaces:** a border on one side only, such as a rich text's quote rule, the tabs' underline, the comparison table's rows and Countdown › Inline's separators. The lists drawn in boxes (Accordion and Two Columns' questions, Numbered List's features) are held to the card.

## Why

Before this contract every preset carried its own side margin (the nav 24 to 128 px, the Hero 48 px, Features 32 px, the CTA none, the footer 16 px), none capped its width, and a Section added at most 64 px above it. A page built from the defaults looked uneven, and the user guide's home page tutorial showed it.

The contract's values are the Brand's: `section` for the padding and for `maxWidth` (the «Section padding-x» and the «Content width» of its Layout card), and `auto` for `centerX`. Until 2026-11-10 the cap was Tailwind's `7xl`, 1280 px, the content width's default: a preset a site edited before keeps `7xl`, which draws the same. A Figma import takes the cap where its design declares it (2026-11-11): the frame that holds its content has its maximum width bound to the foundations' `content-width`, which `figma/foundations` makes the Brand's «Content width», so it translates to `maxWidth: section` (docs/figma/DESIGN-CONTRACT.md C8). As here, that frame carries the page margin; an import keeps its design's margin per version, so imports and library blocks share the box, not always the text's edge.

Until 2026-11-11 the footer also shipped four «Spacious — Horizontal» presets (None, Compact, Default and Wide), declared exceptions. Each was Spacious with a side gutter of its own (0, 16, 32 or 64 px), no cap and a top padding of 64 px at every width. Inside the contract the gutter is the Brand's, so all that set them apart was the top padding: the owner folded them into Spacious. The 2.10.0 migration `m261111_001300_fl_horizontal_footers` moves the content that used them to Spacious and deletes them; one a site edited, or made the footer's default, stays as the site's own preset.

The bands (2026-11-13, `pe-section-backgrounds`) are the Section's root with a background (`neutral-50`, `neutral-100`, `neutral-900`, `primary-600`) and a Background tone (`ground`: tinted, tinted, dark, brand). The tone (`fl-ground-<tone>`, `resources/css/grounds.css`) sets the ink tokens (`--fl-ink-*`) for all the band holds: the shipped presets draw every text, border, hover surface and Carousel dot that sits on the page with those tokens, which on the page are the stops they used before, so a block inside a band stays readable (axe `color-contrast`, every module in each band under two Brands at 375 and 1280 px, the form in its error state and Formie's own widgets included: no failure) and outside one draws as before (every element of every shipped preset and page measured against the version before: identical, the moving marquees aside). A card that paints its own light background takes the tone `page`, which brings the tokens back.

Until 2026-11-11 the Nav and the Footer had no element inside their outer one, so it took the gutter, the cap and the layout together with the background. On a screen wider than the content width, the white of Footer › Spacious and Nav › Links Left and Links Right stopped at it (x 320 to 1600 at 1920 px on a coloured page), and so did the background a sticky nav takes on scroll. Both now have a «Container»: the 2.11.0 migration `m261111_001400_fl_inner_container` moves to it, in every stored nav and footer preset, the groups that lay the content out (every padding, the display, flex and grid groups, the width, its centring and the heights), so each draws as before up to the content width (`presets\InnerContainerUpgrade`). Carousel › Minimal and Standard were the only modules under the root rule with a background of their own: they lost their white, so the page or the Section shows behind them as behind every other module.
