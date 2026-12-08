# Drawing a live page into the design file

Use this when the job asks for a site's page to be drawn in Figma as it is live, such as a landing built in the CMS from library blocks that no Figma set holds. The goal is a design a designer can work from: editable auto-layout frames, the file's variables and text styles, and repeated rows as components. It is a page composition, not import sets, so it adds no `CMS:` declarations and nothing goes to the importer. The Home of fields-library-web was the first one (2026-11-30): ten blocks at 1440 and 390 px, every block the live page's height.

## Where it goes

The drawing goes on `<Context> / Pages`, the workspace's one optional page (`workspace-layout.md`). It holds one frame per version, named `<Page> — Desktop` and `<Page> — Mobile`, side by side. Each frame is a vertical auto-layout stack at its width, with its «Font Size» mode set explicitly, and holds one frame per block. The page holds no component set. The import line lists every `COMPONENT_SET` it finds (`figma/sync`), so repeated rows are plain components.

## The pipeline

Four scripts in `scripts/`, each reading the previous one's files:

| Script | Does |
|---|---|
| `live-page-extract.mjs <url> <width> <out>` | Runs Playwright with reduced motion. For each block of the page it writes a layout tree to `tree-<width>.json`: auto-layout direction, gaps, padding and alignment as the page draws them, the texts with their runs and Brand classes, the inline SVG icons, and the image sources. Each scene and each gradient background is captured as an image. `live-<width>.png` holds the whole page. |
| `live-page-pack.py <out> <width> <page> <frame> <mode> <blocks> [names]` | Prepends the chosen blocks' specification to `live-page-build.js`. The result is one `use_figma` script of at most 50,000 characters: two to four blocks per call. |
| `live-page-build.js` | Builds each block into the version frame. Colours, paddings, gaps and radii are bound to the variables of the exact value, and texts to a text style when every value matches. The Brand's text marks go to their `Marks/` styles. It returns each block's built and live height and the image layers to fill. |
| `live-page-compare.mjs <out> <width> [names]` | Compares a scale-1 render of the version frame (`figma-<width>.png`) with the live page, block by block, as the share of pixels that differ. It also writes a side-by-side sheet. |

The images reach the file through `upload_assets` with `nodeIds`: the scenes, the content images, and the gradient backgrounds captured with their descendants hidden. Each is POSTed to the layer the builder made for it.

## The record

The record is three things:
- each block's built height against its live height, which must match within a pixel;
- the comparison's share of differing pixels per block (here 0.6–2.7 % at 1440 and 1.9–6.7 % at 390, all text antialiasing);
- a read-back of each frame:
  - node counts by type;
  - the image layers;
  - the font families;
  - solid paints without a variable (0);
  - children outside their parent's content box (0).

## What cost time, and the rule each gave

- **Order is the page's, not the DOM's.**
  - CSS `order` and reversed directions move children. A price card's list came before its button in the DOM and after it on the page.
  - **Rule:** sort the children by their drawn position.
- **Auto margins.**
  - `mx-auto` centres a column's children whatever `align-items` says, and `ml-auto` pushes a last item to the end.
  - **Rule:** read both from the measured boxes. A column whose children are all full-width or centred gets CENTER. A two-item row whose last item touches the end gets SPACE_BETWEEN.
- **Wrapped rows.**
  - Items centred in height have different tops, so equal tops is no test of a row.
  - **Rule:** two items are on one row when their vertical ranges overlap.
- **Text beside an icon.**
  - An `<a>` with a text node and an SVG is a container.
  - **Rule:** keep its direct text nodes as texts. A walk of `children` alone drops them.
- **Figma draws a text a hair wider than the browser.**
  - With the same Geist, a line measured at 554 px wrapped in Figma.
  - **Rule:** a one-line text is auto width, never FILL, and the button or row around it hugs. A text whose line breaks are all explicit (`<br>`) is auto width too. Only a text of several wrapped lines takes a fixed width.
- **Strokes inside the padding.**
  - `figma.createAutoLayout()` counts strokes in the layout.
  - **Rule:** the extractor already adds the border to the padding, so set `strokesIncludedInLayout = false`.
- **Variable modes while building.**
  - A frame built before it is appended to the version frame resolves the default mode, so texts are measured at Desktop sizes.
  - **Rule:** set the version's mode on each frame while building, and clear it once the block sits in its version frame.
- **Components.**
  - A run of siblings of one structure becomes one main component and its instances, shared across the block. The structure covers padding, gap, fills, borders, radii, text colour, weight, size and line height.
  - **Rule:** never make a component of a frame that already holds one. Figma moves the inner main component to the page's root.
  - **Rule:** an instance's text keeps its main component's auto width. Where an override needs several lines, give that text FILL and auto height, and only there: a one-line text that overflows by a pixel is its parent's width to hug.
- **Images in instances.**
  - `upload_assets` only targets plain node ids, not instance sublayers (`I1:2;3:4`).
  - **Rule:** items that hold an image stay frames.
- **WebP.**
  - Figma accepts a WebP upload but cannot read its size, and the layer stays empty.
  - **Rule:** convert to PNG first (`sips -s format png`).
- **Gradients and `color-mix()`.**
  - **Rule:** do not approximate them. Capture the element's background with its descendants hidden, and fill the frame with it.
- **Nothing to delete.**
  - The owner approves every deletion.
  - **Rule:** build so that no step leaves a node to remove. Test the builder on the smallest block first, and fix in place.

## Foundations first

Draw the page on foundations that are the site's: `figma/foundations --dry-run` reads 0 rows that differ. A design file may also hold another design system's collections, such as the CMS editor's own style guide.
- **Rule:** export only the site's collections, filtered inside the `use_figma` call. Figma then computes the fingerprint over what is written.
- **Rule:** never filter the file afterwards, since the command refuses a file whose content is not the one fingerprinted.
- **Rule:** when a type change resizes the sets, grow each set around its variants and run `checkBoxes` again.
