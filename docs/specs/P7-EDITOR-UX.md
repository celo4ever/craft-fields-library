# P7 · Editor UX: the Hover tab, compact labels, the specimen canvas and the new style groups

Written in P7, from 2026-10-19 on. Owner request: the editor should feel familiar to people who use Figma, Framer or Webflow. Branch `editor-ux` in both repos; tag `v2-p7`.

**Rollback:**
- the DDEV snapshot `pre-editor-ux`, together with the code of tag `v2-p6`;
- `pre-p7-hover-model`: the snapshot taken right before the migration.

## 1. Owner decisions

| Topic | Decision |
|---|---|
| Hover | **One model.** The panel has two tabs, Base \| Hover, and nothing else switches state. The Hover tab holds:<br>- every property that takes a hover value;<br>- the hover animation;<br>- the transition;<br>- the hover background image;<br>- an Advanced box for hover classes.<br>Scale, lift, fade and smooth become property values, and the migration keeps the rendered classes. |
| Nav preview states | **No toolbar buttons.** The editor opens a dropdown or the mobile menu while something inside it is selected. |
| Per-property chips | **A compact label**, as in Webflow: coloured when the value is set here or inherited. It has a reset and a popover listing the values per breakpoint. |
| New attributes | **Added:**<br>- effects and transforms;<br>- size and clipping;<br>- border and background.<br>**Left out:**<br>- typography;<br>- absolute position and offsets, which stay structural and are hard-coded in templates;<br>- blend modes. |
| Button and link style icons | **Wired:** the preview shows them, and so does every site button or link that takes the style. |
| Outlines | Off when the editor opens. |
| Logo size | The Nav and Footer logos take a typical logo size by default (owner feedback after the first review). |
| Moving the preview | Grab and drag like Figma, over the preview too (owner request after the merge). |

## 2. Findings (evidence → fix)

| # | Finding | Evidence | Fix |
|---|---|---|---|
| H1 | Hover animation `smooth` duplicated the transition | `smooth` was `transition-all duration-200`, and Transition and Duration also emit `transition-*` and `duration-*` | `smooth` is gone. The transition belongs to the Transition section |
| H2 | Animation `none` turned off the chosen transition | `none` was `transition-none`, emitted next to `transition-colors` | `none` is a value of `transition` |
| H3 | `lift` clashed with Shadow | `lift` carried `hover:shadow-lg`, the hover value of `boxShadow` | `lift` becomes move Y −0.5 and shadow lg, both on hover |
| H4 | Button style and Link style had no transition controls | Their explicit `controls` lists lacked `transition*` | Both lists gain the transition groups and the P7 effects |
| H5 | The style options Icon and Icon position did nothing | No template read them, and only `web/assets/icons/arrow-right.svg` existed | Plugin icons, `fl.styleIcon()` and the fragments' `_label.twig` (§6) |
| H6 | The Button style preview was cut at the top | An inline `<a>` with `py-4` sat at the top of a white page | The fragment's `inline-flex items-center`, as on the site, and the specimen frame (§5) |
| H7 | A background image always forced cover, center and no-repeat | The registry's system bundle `bgImage` | The background groups replace those defaults (§3) |
| H8 | The Nav logo showed huge in the preview | The logo image had no node and took no class, so it rendered at its own size: 1200×800 for the neutral placeholder, and any large logo on the site too | A `logo` node in the Nav (every variant) and the Footer, with size controls. The shipped presets set it to 48 px high and auto width, about the site's logo (47 px), §6b |

## 3. Registry

### Hover groups

| Change | Groups |
|---|---|
| Kept | `hoverEffect` (fill-slide, icon-slide, text-swap) and `linkHoverEffect` (underline-slide, underline-rise, icon-slide, text-swap) |
| Removed from the animation bundles | `transition-all duration-200`, the element's own transition |
| Removed | `imageHoverEffect` |
| New hover state | `boxShadow`, `opacity`, `blur`, `backdropBlur`, `scale`, `rotate`, `translateX` and `translateY` |
| Hover state kept | `bgColor`, `textColor`, `borderColor` and `textDecorationColor` |
| Transition | `transition` gains `none`. New `transitionEase` and `transitionDelay`, which show only while a transition animates, as `transitionDuration` does |

### Sections

- New sections:
  - `effects`: opacity, shadow, blur, background blur;
  - `transform`: scale, rotate, move X/Y;
  - `hover-effect`: the old `hover` section;
  - `transition`.
- `display.stateSections` = `{hover: ['hover-effect', 'transition']}` names the sections that show only in the Hover tab. P9 adds `groupHover: ['transition']` and `display.stateTriggers`, which put the component hover in the same tab as its "Activates on: The component" choice (docs/specs/P9-COMPONENT-HOVER.md).
- `display.bgSlots` gains `state`: the hover image sits in Background, in the Hover tab.

### New groups

| Block | Groups |
|---|---|
| Effects | `opacity` (0–100), `blur` and `backdropBlur` (none to 3xl), and `boxShadow` with new values xl, 2xl and inner. `boxShadow` moves from Border to Effects |
| Transform | `scale` (0–150), `rotate` (−180–180), and `translateX` and `translateY` on the spacing scale, with negatives, ½ and full |
| Size and clipping | `minWidth`, `maxHeight` and `overflow` (visible, hidden, auto, scroll; "Clip content" in Figma). The text profiles (h1–h4, p) gain width, height and max width; the a and button profiles gain width and height |
| Border | `borderStyle` (solid, dashed, dotted, double). `borderRadius` adds none, xl, 2xl and 3xl and becomes the `all` slot of a new box-model domain, `radius`, whose four corner groups are `borderRadiusTopLeft`, `borderRadiusTopRight`, `borderRadiusBottomRight` and `borderRadiusBottomLeft` |
| Background | `bgSize`, `bgPosition` (a 3×3 focal grid) and `bgRepeat`. With `display.groups.<g>.requiresBg` they show only on a node that has a background image |

### Rules

- **Profiles** (`profiles.php`): the P7 groups are appended after the R3 groups by fixed joining rules, written once in that file and mirrored in `RegistryDataTest`.
- **Explicit lists:** Button style, Link style and the Footer social icon gain the P7 groups. The Nav dropdown panel loses `+boxShadow`, which `tag:div` now holds.
- **Compilers:** both leave out a `bgImage` bundle token that the `match` of a group the node emits accepts. The compile fixture pins the case.
- **Parser:** plain `overflow-*` is no longer structural; `overflow-x-*` and `overflow-y-*` still are.
- **Labels:**
  - Rounding becomes Radius;
  - Hover animation becomes Animation;
  - Link hover animation becomes Link animation;
  - Transition duration becomes Duration.

## 4. Data: `m261019_000300_fl_hover_model`

`presets\HoverModelUpgrade` holds the mapping, which is also the test oracle (`HoverModelUpgradeTest`):

| Before | After |
|---|---|
| `none` | `transition: none` |
| `smooth` | `transition: all`, `transitionDuration: 200` |
| `scale` | `scale: {hover: 105}` and the transition |
| `lift` | `translateY: {hover: -0.5}`, `boxShadow: {hover: lg}` and the transition |
| `fade` | `opacity: {hover: 80}` and the transition |
| `fill-slide`, `icon-slide` (both groups) | kept, plus the transition they carried |

How the mapping applies:
- **Same tokens.** Every row compiles to the same token set as the bundle it replaces.
- **Precedence.** A node's own `transition` and `transitionDuration` win, and so do the keys a node already sets on a scoped map.
- **Idempotent.** Upgrading a second time changes nothing.

What the migration does:
- **Scope.** It rewrites `fieldsLibrary.componentPresets.*.*` in Project Config while the files are below schema 2.2.0. The handlers update the DB cache.
- **Validation.** Settings are canonicalized, and so validated. If any preset fails, nothing is written.
- **`shippedHash`.** An unmodified preset gets the hash of its upgraded settings, which equals the hash of the upgraded shipped file, so `presets/install --dry-run` reports it unchanged.
- **Rollback.** `safeDown()` refuses.
- **Import.** Since 2.3.0 the upgrade is the first of `SettingsUpgrades`, so import and validate upgrade a preset exported before it too (warning `hover_model_upgraded`).

Result on this site:
- 10 presets upgraded: 7 button-style (`smooth`) and 3 link-style (`smooth`);
- `project-config/diff` clean;
- `presets/install --dry-run` reports 65 unchanged;
- render goldens unchanged.

## 5. Editor

- **Panel tabs** (`panels/model.ts` › `buildPanel`):
  - the toolbar holds the breakpoint tabs and **Base | Hover**;
  - the Hover tab is disabled with a tooltip when the node has nothing to set on hover (`editableStates`: a group that takes the state or sits in a section it owns, the transition alone being none; a style preset for it; a background slot of it), and the panel then edits Base; the view store resolves the edit state once with that rule, so the preview forces hover only on a node the panel edits on hover;
  - the Base tab leaves out the `stateSections`;
  - the Hover tab keeps the groups that take hover (rows at hover) and its own sections (rows at base);
  - a Hover badge and row mark count only hover values.
- **Default transition** (`rowCommand`, `combine`): a node that sets no transition gets `transition: all` and `transitionDuration: 200` with its first hover value or animation, in the same undo step.
- **Compact label** (`PropertyLabel`, `ROW_CONTEXT`):
  - GroupRow provides the row context and WidgetFrame shows it, so the widgets did not change;
  - the label has an accent tint when the value is set at the edited scope and an amber tint (`--fl-ed-inherited`) when it is inherited;
  - a reset clears a value set here;
  - the values popover lists every stored key to jump to, and copies the class;
  - the "All sizes" and "Custom" notes stay next to the label;
  - `BreakpointChips` is removed.
- **Advanced box per tab** (`panels/stateExtra.ts`): Hover shows and edits the `hover:` tokens without the prefix, and Base shows and edits the rest. Both write the one `extra`.
- **Corner radius** (`CornerRadius`, `widgets/corners.ts`): one radius, or one per corner, with a toggle. Splitting copies the value to the corners; joining takes the first corner's value.
- **Nav preview states** (`store/view.ts`):
  - `previewStates` follows the selection: a manifest `editor.previewStates[].reveals` names the nodes that open a state, and selecting one of them, or anything inside, turns the state on;
  - the computed keeps its array identity while the states do not change;
  - Nav reveals:
    - `dropdownOpen` ← `dropdownPanel`;
    - `mobileMenuOpen` ← `mobileMenu`;
    - `mobileDropdownOpen` ← `mobileDropdownLink`.
- **Outlines:** `view.annotations` starts `false`.
- **Specimen canvas:**
  - `PreviewController::isSpecimen()` is true for the `styles` category (Button style, Link style and Testimonials card);
  - `frame.twig` then renders a transparent page that centres the markup (flex, wrap, 24px gap, 48px padding, `min-height: 100vh`);
  - PreviewPane drops the white stage and its shadow, and draws a dotted canvas;
  - the toolbar switches the canvas between light and dark (`view.canvasTone`).

## 6. Style icons

- **Files:** `src/components/_fragments/icons/{arrow-right,arrow-up-right,chevron-right}.svg`, at 1em and in `currentColor`, read through `render\StyleIcons`.
- **Reading the options:** `NodeClasses::styleOptions(id)` gives the options of the node's effective style ref. A style component's own node gives the preset's options. `fl.styleIcon(c, id)` exposes them to templates.
- **Drawing:**
  - `_fragments/_label.twig` draws the icon on its side and prints the label alone, byte for byte, when there is no icon;
  - `button.twig` and `link.twig` use it whenever a template passes a label and no `inner`;
  - the Entries buttons now pass `label:` instead of a plain-text `inner:`, so they take the icon too;
  - the Nav center CTA and the Footer newsletter button keep their own arrow, because they pass `inner`.

## 6b. Logo size

- **Nodes.** The Nav (every variant) and the Footer have a `logo` image node. It carries the `logo` sample marker, which used to sit on `logoGroup` and `logoCol`.
- **Controls.**
  - Nav: height, width, max width, fit, opacity, scale and the transition groups.
  - Footer: height, width, max width, fit, opacity and bottom margin.
- **Rendering.** The image takes only its own node classes, never the link's (N18). The link fragment gets `imageId: 'logo'`, and the footer's image fragment `id: 'logo'`.
- **Presets.** The 10 shipped Nav and Footer presets set `logo: {imageHeight: 12, imageWidth: auto}` (`h-12 w-auto`, 48 px high). `presets/install` updated the 10 unmodified presets on this site after a snapshot (`pre-p7-logo`).
- **Result.** The site logo goes from 47 px to 48 px, and the preview placeholder shrinks from 1200×800 to 72×48.

## 6c. Moving the preview like Figma

- **Camera.** The canvas is a free surface (`overflow: hidden`). The stage sits at a pan offset (`translate`) instead of a scroll position (`preview/camera.ts`, pure). At least 80 px of it always stays in view, so it is never lost.
- **Drag:**
  - the background, as before;
  - anywhere, over the frame too, while Space is held (with the pointer over the preview) or with the hand tool (toolbar, H on, V off);
  - with the middle button.

  A shield covers the frame while the hand is active, so a click selects nothing. A drag that starts inside the frame is followed through the frame's own pointer events, which the browser keeps sending there until the button is released.
- **Wheel and trackpad:**
  - a plain wheel or two-finger scroll moves the stage, and Shift moves it sideways;
  - Ctrl or Cmd with the wheel, or a pinch, zooms towards the pointer: the stage point under it stays under it.
- **Home view:** the stage centred at the top. It is reached by a double click on the background, Ctrl/Cmd+0, Shift+1 and a breakpoint change. Until the canvas is moved, the view follows size changes.
- **Keys:** they act while the pointer is over the preview or the key comes from it, and only while the focus is on no control (the page, the canvas or the frame): a focused button, select or link keeps Space, H, V and the zoom keys, and a text field always keeps them.

## 6d. The palette (2026-10-28)

- **The design's colours first.** A Brand with Figma foundations names each of its colours as its Figma variable: `FigmaFoundations::colorNames()` gives `c-<slug>` → «Dividers / Divider 1».
  - The site's registry takes those names into its display through `CraftTokenSets::labels()`, `RegistryBuilder::build($sources, $tokenSets, $tokenLabels)` and `DisplayBuilder`: each such token's label, and the provenance `design`.
  - The values, the classes and the hash do not change.
  - The colour widgets (ColorDots, Stroke) offer those colours first, in the Figma file's order. The rest (the Brand's scales, white, transparent) fold under «More colours (n)», open while the shown value is one of them (`widgets/palette.ts`, `splitPalette()`). Superseded by §6g: the colour list names them in its groups.
  - A Brand without Figma foundations names nothing, and its palette is one list as before.
- **Every colour group has its swatches.** `DisplayBuilder::swatch()` reads `outline-` too, so Outline color paints its values. Since the outline groups (2026-10-24) they had been blank.

## 6e. The Typography section (2026-11-25)

The owner found the section unacceptable: **Text size** drew one «Aa» tile per value at its own size (34 tiles from 10 to 90 px on fields-library-web's Brand), **Weight** drew four more, **Line height** and **Letter spacing** a button per text style value, and **Text style** listed every style at its base size whatever the breakpoint. On the fixture site's Brand (42 text styles) the section was 7687 px tall on the Hero's title; it is 1905 px now, most of it the colours. The layout follows Divi 5's text group (one field per property, a design variable picked from a list, the inherited value shown in grey), keeping every value.

- **Text size** is a select (`display/groups.php`) with its exact px input. The Brand's sizes are listed under their text style, each named by its breakpoint (`Heading 1` › `Desktop · 56px`), Tailwind's Small and Base before them. `DisplayBuilder::styleParts()` gives each such token of `textSize`, `lineHeight` and `letterSpacing` its style's name as `group` and its `breakpoint` (`TokenSets::override()` reads `<style>--<bp>`); the select and the segmented widget's list read them through `layout.ts` (`headedOptions()`, `headedText()`).
- **Line height** and **Letter spacing** keep their named values as buttons; the text styles' values go to a select «Text styles» beside them, whatever their number (`splitOptions()`).
- **Weight** is a strip of named weights (`segmented`), no sample text.
- **Text style** sizes each style at the edited breakpoint, else the nearest narrower one it sets, else its base (`widgets/typeStyle.ts`, `styleValue()`), and folds to the style it shows, own or inherited, the others behind «Show all (n)» (`aria-expanded`), as the colour widget folds its palette.
  - 2026-11-27: it folds while the element shows no style too, to a «No text style» line and «Show all», since an element with none (Brands › Scroll's track) listed every style of the Brand (42 on the fixture's) and read as the widget before this pass.
- **What the text style gives.** A row of Text size, Weight, Line height or Letter spacing that sets and inherits nothing names the node's text style and its value at the edited breakpoint beside its label (`Heading 1 · 48px`; `GroupRowModel.textStyle`, `RowContext.fromStyle`, `styleHint()`), and Text size's empty choice reads «From the text style».
- The registry's values, classes and hash do not change: only `display` does, so no stored preset is rewritten.

## 6f. The plugin's select (2026-11-25)

The owner asked for a select of the plugin's own: every choice list was a native `<select>`, whose open menu the OS draws, so no heading, detail column, inherited mark or search could be styled, and Text size's 84 entries on the fixture Brand had no way to be searched.

- **`presets/ui/SelectMenu.vue`** (the logic in `presets/ui/selectMenu.ts`, pure: rows, filter, moves, typeahead, placement) replaces the 26 native selects of the CP's Vue pages: the panel's select, list and unit selects, the option field (the HTML tag), the preview content's form and the zoom; the Brand page's gradient, preview, font, ground, mark and type style selects; the presets pages' variant, copy and review filter; the import line's target, element and breakpoint. The field's `PresetPicker` keeps its own combobox over Craft's select, and the pages Craft draws (the create form, the settings) keep theirs.
- **The pattern is `PresetPicker`'s** (WAI-ARIA): a button (`aria-haspopup="listbox"`) named by its label and the value it shows (`aria-labelledby` both), Enter and Space its own press, ↑ and ↓ open it on the chosen row; a listbox of rows (`role="option"`, a heading's rows a `role="group"`), each a label and a muted detail; from eleven options a search box first (a combobox with `aria-activedescendant`); the arrows, PageUp and PageDown, Home and End move, Enter picks, Tab picks and moves on, Escape closes back on the button, typing jumps to a row; a press outside closes. The popup is fixed from the trigger's box, below or above where there is room, and placed again on scroll and resize, so no scrolling panel clips it.
- **What it shows:** the empty choice (`emptyLabel`: «From the text style», «The text's», «Every breakpoint») picks null; the value that shows through is marked «inherited» and dims the trigger; a stored value no option names stays listed. A line page restores focus to the control inside a keyed wrapper (`line/focus.ts`).
- **Where it opens** (2026-11-26): its popup is a manual popover in the top layer, placed from the trigger's box, so it opens by its button inside Craft's slideout too, whose panel (`will-change: transform`, `container-type: inline-size`) made a `position: fixed` popup open off to the side (the owner's test of the Animation field's colours); without popovers it stays fixed from the same box.
- **Its weight:** about 3 KB gzipped on each page that loads it (the editor 132.5 → 135.2 KB, the Brand page 79.8 → 82.8, the presets pages 80.8 → 84.0); the owner raised the three limits by the rule (+10 %) to 149, 88 and 92 KB (PERFORMANCE.md).

## 6g. The colour list (2026-11-27)

The owner found the colour widget unpleasant to look at. Each of the 21 colour properties drew 52 to 59 dots inline in the panel, unnamed until hovered. On fields-library-web's Brand, 10 of them painted nothing (the secondary accent's stops, with the accent off) and six were white or translucent white on the white panel. Meanwhile the colours that follow the background, which the shipped presets use, came last, behind «More colours».

A study of current editors (artifact `P58mfxNPSc6Hj7GRBfZZVo`: Figma, Webflow, WordPress, Shopify and Squarespace, Radix and Material 3) found one pattern:
- a closed field showing the swatch and its name;
- a list with headings, names and a search;
- the intent first and the raw scale after;
- nothing that does not apply.

The owner took its recommendations.

**The widget is a SelectMenu** (`ColorDots.vue`). The registry's kind stays `colorDots`, since the groups are part of `Registry::hash()`.
- **Its trigger** shows the colour set at the scope, else the one showing through, dimmed, with its swatch and name.
- **«No colour»** clears, and names the colour showing through, as the select widget's empty choice does.
- **The list** is up to 420 px tall, with «Search colours».
- **The stroke's colour** (`StrokeWidget.vue`) is the same list.

**Its groups** (`widgets/colourMenu.ts`, `colourOptions()`) are read from each value's display swatch and the Brand's variables:
- **Follows the background:** an ink's swatch is its page tone's variable, detailed with what it takes there (`neutral / 900`).
- **Each Brand scale:** a strip of cells headed by the scale, each stop detailed with its hex.
- **Single colours:** `--fl-c-…`, by their Brand names (`navy / bg`).
- **Fixed colours:** white, black, the registry's literals (the translucent whites over a photo), a custom gradient, and a stored value the group does not offer.

**What paints nothing is not offered.** A value whose Brand variable the Brand does not write, such as a scale it switched off, is left out. The exception is the value shown, which stays among the fixed colours as «Off in the Brand».

**SelectMenu learned three things,** opt-in through its options' data, so its other callers draw as before:
- **An option's swatch:** a chip in its row and on the trigger, over a checkerboard so white and translucent colours read.
- **Strip sections:** a heading's stops drawn as cells, each still an option in the rows' order. The heading names the active cell, else the chosen one, and the cells list as rows while searching.
- **A `maxHeight`.**

**Left out:**
- **A contrast line:** the picker cannot know the background the element ends up on, and the Brand page's Contrast check measures the rendered presets.
- **Filtering by each Figma variable's scope:** a roadmap item. The Home file scopes nearly every colour `ALL_FILLS`, so today it would hide nothing.

**Also:**
- **Retired:** `palette.ts` and its fold.
- **Unchanged:** the registry's values, classes, display and hash.
- **The bundle** (budgets in brackets): the editor 141.5 → 141.9 KB (149), the Brand page 86.6 → 87.2 (88), the presets pages 87.0 → 87.6 (92).

## 6h. The settings panel review (2026-11-28)

After the colour list, the owner asked for every option of the preset editor to be reviewed and improved where it is worth it. The study (artifact `9D4HxcNAfBrgmAXk7YrhXK`) walked the 189 groups on 18 kinds of element and ranked 17 improvements; the owner took all of them, in three waves.

**Wave 1: names, units and what shows.**
- **Every value named, every number with its unit.** 45 groups showed raw keys (`pre-wrap`, `1/2`, `dvh`) or bare numbers. They now read as people say them: skew in degrees, offsets and stroke widths in px, a line clamp in lines, spans in columns, an indent in em. Two rows no longer both read «Vertical alignment»: the inline one is «Inline alignment». «Centre» is «Center».
- **The inks are named** in every colour group, the form theme's, the SVG paint's and the hover fill's included: they had been nameless in those groups, whose classes set a colour into a variable.
- **One vocabulary for time:** Motion's duration and delay and a transition's delay take an exact duration in ms, as the transition's duration does. The hover animation's «Animation duration» and «Animation easing» are «Duration» and «Easing». «Ease in-out» is «Ease in and out».
- **A follow-up shows only with what it follows.**
  - Motion's six timings show while the element plays a motion, at any breakpoint or state: a new condition value, `'*'` (any value but none), in `Registry::checkCondition()` and `core/visibleWhen.ts`.
  - «Play the motion» shows only then too.
  - Manifest options take `visibleWhen` (`{option: {name: [values]}}` or `{toggle: {name: [states]}}`, validated by `ManifestLoader`). A popup's Delay shows only with Opens «After a delay», its Scroll depth with «On scroll», its Days between with Shows «Once every few days». A carousel's slide time shows only with Autoplay on.
- **A text style's line height and letter spacing show their value** (`0.85`, `-0.05em`): `DisplayBuilder::cssVar()` reads Tailwind's variable shorthand, and the editor details an option with its variable's CSS value when that is no length (`WidgetOption.cssValue`).
- **The form theme's Brand colours show through.** A display key `fallback` names what the plugin draws while the preset sets none (`FormieTheme::cssVars()`). The widgets show it as the value showing through, «from the Brand», instead of «No colour».
- **Small things:**
  - a section whose every row applies at every breakpoint says «All sizes» once, at its head;
  - a select whose group has a None of its own names its empty choice «Not set»;
  - the box sides' selects drop «(inherited)», which their dashed trigger and the caption already say;
  - Opacity keeps its quarters as buttons (display `buttons`).

**Wave 2: the long widgets.**
- **Size and Basis** drew 172 and 176 inline buttons: their values had no px. Size, Basis, Row spacing and the insets now read the spacing scale (`DisplayBuilder::PX_GROUPS`, `SPACING_UTILITY`). The sized widget, which Basis now uses too, draws one row of chips, the keywords then the shares, and one line with a select of the fixed sizes and the exact input.
- **The scale menus** list the Brand's tokens first, by size, under «Brand spacing» or «Brand radius», then the scale under «Scale» (`scaleOptions()` in `ListSelect` and `SelectWidget`). A px detail its label already says is dropped (`70px`, not `70px · 70px`).
- **Form theme:** its Text style lists like the element's, by name, folded to the one in use; its Corners are a named select (None, Small, Medium, Large, Full).

**Wave 3: what applies, the styles, the order.**
- **A universal group shows only where it styles something.** A display key `tags` limits a row to the tags it applies to: a list's marker, marker position and indent to `ul`, `ol`, `li` (and an indent to `blockquote`); an SVG's paint to `svg` and its shapes; a table's layout and borders to `table`; the inline alignment to inline elements and table cells. A node that already stores a value keeps the row, so nothing hides. Validation and `allowedGroups` do not change.
- **The style picker** groups its presets as the CP grid does. With two components, each lists under its name («Button styles», «Link styles»). An import's styles list under «Imported · <file>», from the editor page's new `styleOrigins` (`PresetsCpController::styleOrigins()`). The list folds to the style picked, the one rendering and each default, the others behind «Show all (n)». Each radio is disabled while read-only, not the fieldset, so the list still opens.
- **Typography, Border and Effects in the order people look for.** A new display file, `display/sectionLayout.php`, gives each section its order and the headings of its runs:
  - **Typography:** the type (style, size, weight, italic, colour, alignment), then spacing and case, «Underline», «Text flow» and «Lists»;
  - **Border:** «Outline» and «Stroke» after the border;
  - **Effects:** «Loop» and «SVG paint» after the shadow and blurs.

  The registry refuses a layout that misses one of its section's groups, so a new group cannot fall under the wrong heading unseen. A run keeps its heading when the group that opens it does not show.
- **A developer's properties under «More».** Will change, Containment, Size container, Isolation, Text selection, Touch gestures, Place items, Justify items and Place content (display `advanced`) close their section under «More (n)». It is open while one of them holds a value; that is where grid alignment's overlapping controls went.
- **The alignment icons turn with their axis.** They are drawn along a column's cross axis. Align items' icons turn a quarter where the element lays out as a row or a grid, and Align self's where its parent does (display `crossAxis`, the row's `turned`).
- **The options draw as the style groups' buttons** (`ChoiceButton`).

**Left out:** an alignment matrix widget (the overlapping grid controls went under «More» instead), and hover animations on elements that are no button.

**Unchanged:**
- the stored presets and the CSS, but for the exact values the three timing groups may now take;
- the goldens;
- the registry's hash, but for those three groups' custom kinds, the follow-up conditions and the renamed labels.

**The bundle:** the editor 142.0 → 143.7 KB (149); the Brand page and the presets pages unchanged.

**Measured again** on the study's 20 panels, at 1440 px with every section open, on the fixture site:
- **Size:** 1078 → 148 px, 176 → 11 buttons.
- **Basis:** 1076 → 118 px, 172 → 7 buttons.
- **The style picker:** 1362 → 319 px.
- **Form theme:** 2095 → 1054 px, short of the study's 900. Four of its colours carry a help line (a roadmap item).
- **Rows that cannot apply:** list, table and SVG rows 9 → 0 on every box, heading and image. The inline alignment stays on inline elements.
- **Motion's six timings:** 6 → 0 on an element without a motion.
- **Unitless numbers:** 2,834 → 258, all ordinals now (an order, a span, a layer).
- **Height:** the 20 panels 181,818 → 130,508 px in all (−28 %), the tallest 14,327 → 9,733.

## 7. Verification

- **Pest:**
  - the whole suite;
  - `RegistryDataTest`, with a P7 layer that compiles every replaced v1 value through the upgrade;
  - `HoverModelUpgradeTest`;
  - `SpecimenTest`;
  - the style icon cases of `ButtonStyleTest`;
  - goldens: only the Button style previews change (`inline-flex items-center`), and Link style only in attribute order.
- **Vitest:** the whole suite, including the panel tabs, `PropertyLabel`, corners, `stateExtra`, `rowCommand`, the derived preview states and the specimen pane; `vue-tsc` clean.
- **Playwright:** read-only and write specs, updated for the tabs, the compact label, the selection-driven nav states, outlines off and the specimen.
- **CSS:** `ddev npm run build`, then `fields-library/css/verify`: 0 missing.
