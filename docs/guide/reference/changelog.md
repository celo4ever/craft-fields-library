# Changelog

This page lists what each version of Fields Library brings. [Backward compatibility](compatibility.md) explains what a patch, a minor and a major version may change, so you know what an update can do before you run it.

## 1.22.0 — 2026-12-31

Faster control panel usage and asset visibility lookups, clean runtime teardown and optional on-demand module loading, and strict runtime type-checking in CI. Nothing needs to run after updating.

- **Fast local E2E runner.** Added `tests/e2e/scripts/fast-suite.sh` for diff-aware local Chromium checks with seed-stamp reuse (`--smoke` and `--reseed` options); `release-suite.sh` remains the release gate.
- **Simplified Vite setup.** A new `resources/build/vite-plugin.js` helper combines `publishedAssets()` and `fieldsLibraryDev()` into `fieldsLibrary()`, alongside `fieldsLibraryServer()`, and `fields-library/install/frontend` exports the initial `_fl-*` CSS files automatically. Existing sites using the separate helpers continue to work unchanged.
- **Custom text styles and spacing/radius tokens in Brand UI.** Add, rename (while unsaved) and remove custom text styles, spacing tokens and border radius tokens directly from the Typography and Spacing tabs without Figma; library tokens and reserved names stay protected.
- **PHP 8.3 support.** Rich-text node styling and animation snippet sanitization now use `masterminds/html5` instead of PHP 8.4's `\Dom\HTMLDocument`, so Fields Library runs on PHP 8.3, 8.4 and 8.5.
- **Runtime teardown and on-demand loading.** `resources/runtime/index.js` now exports `destroy(root)` to stop timers, observers and carousels cleanly before DOM replacement, and the preview frame calls it when re-rendering while loading the runtime as a separate chunk. An optional `resources/runtime/lazy.js` entry dynamically imports only the runtime modules whose hooks appear under `root`.
- **Batched asset visibility and preset usage queries.** CP previews check unseen asset UIDs in a single batch query via `ViewableAssetSource` / `CraftCollaborators::assets()`, and `Usage` batches root element descriptions and reuses owner chains and template scans across a component's presets grid.
- **Runtime type-checking and dev dependency fixes.** `npm run typecheck:runtime` enforces strict `checkJs` across `resources/runtime/` and `tests/runtime/` in CI, and dev overrides for `minimatch`, `glob`, `ws` and `semver` clear all `npm audit` advisories.

## 1.21.0 — 2026-12-30

Simpler Preset Editor and Brand Motion defaults, safer Page template updates with open drafts, smaller Brand CSS and package footprint, and tighter PHP ↔ TypeScript editor parity. Nothing needs to run after updating.

- **Preset Editor Essential / Advanced mode and explicit Hover trigger.** The settings panel opens in **Essential** mode with core layout, spacing, typography, colour, border and hover sections behind a persistent **Essential | Advanced** toggle. Hidden settings surface through a clickable count badge, search still reaches every property, the active **Hover** trigger stays visible in the tab label, and switching between nodes with different triggers shows an inline notice.
- **Curated Brand Motion personalities and Side rail defaults.** The Motion tab opens with five one-click personalities (**Auto**, **Editorial**, **Minimal**, **Dynamic**, **Precise**) verified across light and dark grounds, with the nine individual behaviour controls folded under **Customize in detail** (opened automatically for custom configurations). **Side rail** keeps the browser scrollbar visible by default (`railScrollbar: 0`) and notes that it shows from 768 px up.
- **Safer Page template updates with open drafts.** Non-destructive template changes (adding or reordering slots, or changing presets) now save while linked pages have open drafts and return a warning to review them; destructive changes refuse only when a draft edits a removed slot. On deploy, validation runs once per external apply across only the templates that changed.
- **Smaller Brand CSS, schemas and Composer package.** Brand CSS no longer emits an unconditional `@source inline` list for every responsive `fl-text-*` variant while keeping all `@utility fl-text-<slug>` definitions. `schemas/manifests.json` deduplicates repeated node group lists (`8.7 MB` → `488 KB`), `schemas/controls.json` separates editor-only display metadata into `schemas/controls-display.json`, and the Composer archive omits non-runtime tooling, specs and Figma authoring docs (`-4.6 MB`).
- **Editor parity, undo history and Figma tooling.** Client-side command validation enforces safe custom SVG options, `stuck`/`inStuck` rules and `extra` class checks, and canonicalisation preserves unknown keys to match PHP. Templates and Structure editors coalesce rapid edits within 400 ms into a single undo step, Brand dirty checks use structural comparison, `fidelity.js` supports CSS Color 4 `none` channels, more colour formats, explicit backdrops and nested `color-mix()` shadows, and `shoot.mjs` validates PNG headers while reusing a single Chromium page.

## 1.20.1 — 2026-12-30

Line breaks from Twig's `|nl2br` filter stay rendered as `<br>` inside `fl.inline()` and `fl.inlineIn()`. Nothing needs to run after updating.

- **Line breaks from `|nl2br` in headings and inline text.** Plain-text headings and copy passed through Twig's `|nl2br` filter (including imported component templates) keep bare `<br>` line breaks and pre-escaped HTML entities without double-encoding, while raw HTML tags and attributes remain escaped.

## 1.20.0 — 2026-12-29

Security, accessibility, Brand contrast and font loading, front-end scroll and motion, and Figma sync reliability fixes across the plugin, plus updated Figma skills. Nothing needs to run after updating.

- **Updated Figma Claude skills.** `figma-prepare` and `figma-import` incorporate lessons from a client site import (styling placed forms in presets, linking text logos home, baseline-aligned rows, card-foot buttons, pinned scroll tabs, responsive tablet button sizes and flattened transparent renders for band diffs); run `skills/install` to update untouched copies in your project.
- **Stricter permissions and output sanitising.** Creating a page from Page links now requires Craft's `createEntries` permission for the target section, and Templates, Usage and Page links only expose element titles and Control Panel links that the current user can view. `fl.inline()` and `fl.inlineIn()` now escape plain strings, `fl.svg()` sanitises raw SVG markup, Figma downloads allow only HTTPS Figma and S3 hosts with redirects disabled and a size cap, `Icons::normalize()` returns re-serialised XML, and Brand `@font-face` rules validate `url()` values.
- **Readable motion looks on dark grounds.** **Navigation and link hover: Invert**, **Button hover: Fill** and **Invert**, and **Scroll indicator: Percentage** stay legible on dark grounds, and the Motion tab's preview includes a dark band ([Motion](../brand/motion.md#the-site-s-motion-system)).
- **Brand fonts, page transitions and safer saves.** Google Fonts requests omit unsupported weights and include the `ital` axis when italic styles or marks are configured; returning **Transition between views** to **Auto** clears any stale page transition flag; saving a Brand writes atomically with version checks; and Brand editor audits, contrast requests, font measurement cleanup and Motion preview checks are fixed.
- **Smoother front-end scrolling, accessibility and listener cleanup.** The smooth-scroll wheel listener attaches only when `--fl-sys-pace` is active, normalises for 120 Hz displays and avoids double inertia on trackpads. Cursor listeners bind only when a cursor layer is present, split-headline animations rewind descendant animations, cloned text-swap layers drop duplicate IDs, closed FAQ panels receive `inert`, `#anchor` links respect modifier keys and middle-clicks, popups prune disconnected nodes and cancel pending timers, sticky elements debounce `resize` with `requestAnimationFrame`, and video tracking stays scoped per document.
- **Faster Figma sync and resilient Control Panel actions.** Import catalog hashes are cached by file modification time and size, webhook syncs run on Craft's queue outside PHP-FPM, line syncs use a per-file lock and cooldown, Review and Preset actions guard `aria-disabled` buttons against double clicks and wrap async work in `try/finally`, and the Control Panel API client reads the CSRF token dynamically with `AbortSignal` and structured error handling.
- **Safer preset upgrades, Content Move and package removal.** Preset upgrade warnings cover every `SettingsUpgrades` key, Content Move runs in a database transaction, and package removal checks global-set deletion failures before removing files.

## 1.19.0 — 2026-12-26

The Brand's side rail can round its ends, the Motion tab shows it, and the Figma import checks that a phone menu's links take their whole row. Nothing needs to run after updating, and your rail looks as before until you set its radius.

- **Rail radius.** Under **Scroll indicator**, **Side rail** gains **Rail radius**: half the **Rail width** or more rounds the rail's ends fully, its fill's too. See [Motion](../brand/motion.md#the-site-s-motion-system).
- **The preview shows the rail.** The Motion tab's preview draws the side rail as your site does from a tablet's width up.
- **The chosen option stays legible** when the pointer is over it.
- **Phone menus with whole rows.** The Figma import warns when a link in a phone menu is only as wide as its text, or the menu leaves gaps between links, so a tap beside the text opens nothing. Give each link its whole row in Figma: Fill width, a Fixed height of its line plus the gap (44 px for a 24 px line and a 20 px gap), and no gap between links ([Preparing a design](../figma/preparing.md), step 11). A link's Fixed height, wherever it sits, now comes in as its minimum height.

## 1.18.1 — 2026-12-26

Two fixes to the Brand's **Button hover** and its **Counter (roll)**. Nothing needs to run after updating.

- **No more flicker.** With a Button hover picked, a Button style's own **Move X** or **Move Y** gives way to the Brand's while the button is hovered, focused or pressed, and a lifted button keeps the pointer it rose from, so a button stays under a pointer coming slowly from below, and its icon moves only as the Brand chooses. To keep a style's own move, give the style a hover animation, or **None**. See [Motion](../brand/motion.md#the-site-s-motion-system).
- **Counter (roll) rolls the whole label** of a button or a menu link on a keyboard focus, and on the Motion tab's mock, where the first label stayed half in view.

## 1.18.0 — 2026-12-26

The Brand's motion system decides how your links and buttons answer the pointer, and each choice keeps its values under its options.

Nothing needs to run after updating. With **Navigation and link hover** and **Button hover** on **Auto**, your links and buttons look as before. If your Brand already picks a **Navigation hover**, the links your Link styles dress follow it from this version too. To keep a style's own hover, give it a hover animation, or **None**.

- **Navigation hover is now Navigation and link hover.** It moves every link a Link style dresses, as well as the header's links. Outside the header, **Dimming** dims the link the pointer is on, and **Underline** and **Centred line** draw their line in place of the style's own underline while it shows; at rest the underline still marks the link. See [Motion](../brand/motion.md#the-site-s-motion-system).
- **Button hover is new.** It moves every button a Button style dresses: **Lift**, **Fill**, **Invert**, **Counter (roll)** or **Arrow nudge**. Its values, how far a button lifts and how far its arrow moves, sit under it.
- **The Brand decides, a style may keep its own.** A Button or Link style without a hover animation follows the Brand's choice, your imports' included. To keep a style's own hover, give it an animation in the preset editor, or the new **None** for no animation. See [Hover animations](../presets/hover.md#hover-animations).
- **Each choice shows its values under its options,** only those the option you chose moves with, and the **Values** fold is gone. The shared curve and times, and the **Timing tokens**, sit under **Rhythm and base curve**. Change a value and the mock plays the choice again once you stop typing. See [Each choice's values](../brand/motion.md#each-choice-s-values).
- **Four named curves** sit above every curve field: **Ease out**, **Ease in-out**, **Expressive** and **Overshoot**. You can still type a `cubic-bezier()` of your own.

## 1.17.0 — 2026-12-25

The Brand's motion system, refined: cards appear one after another, the side rail stands in for the browser's scrollbar, and a link to a Section glides at your scroll speed.

Nothing needs to run after updating.

- **Pictures and blocks that come into view together appear one after another,** in the page's order, such as the pictures of a row of cards. Each waits the Brand's **Stagger step** after the one before it, and none waits longer than the **Stagger span**. An element's own **Stagger** in its preset sets its step instead. See [Motion](../brand/motion.md#the-site-s-motion-system).
- **The side rail stands in for the browser's scrollbar.** From a tablet's width up, with the **Scroll indicator** on **Side rail**, the browser's scrollbar hides. A click on the rail scrolls the page to that point, and a drag scrolls along. The rail answers the pointer across at least 24 px, however thin it is drawn. To keep the scrollbar, turn off **Hide the browser's scrollbar** in **Values** › **Indicator**. While the rail is dragged it carries the runtime hook `data-fl-dragging`. See [Front-end runtime hooks](runtime.md#the-brand-s-motion-system).
- **A link to a Section glides there at your scroll speed.** With **Gentle smoothing** or **With inertia**, the page glides as the mouse wheel does. With **Native** or **Auto**, the browser smooths it, as before. To land at once instead, turn off **Links to a Section glide** in **Values** › **Scroll**. The phone menu's links and a table of contents' work the same way.
- **In Safari, a Section a link takes you to no longer shows a focus ring after a click.** The focus still moves there, so the next Tab and a screen reader continue from it. From the keyboard, the ring still shows where you are.
- **In Safari, a menu link's rolling text no longer slides by itself as the page loads.** The runtime now waits for your stylesheets before it starts. See [Start the runtime](runtime.md#start-the-runtime).

## 1.16.1 — 2026-12-25

In Safari 18, an icon or a logo of a fixed height beside a card's text no longer pushes that text out of the card.

Nothing needs to run after updating.

- **An image of a fixed height that contains its picture keeps its box's width in Safari 18.** When the box around such an image took its width from its content, the image's `sizes` was `100vw`, and Safari 18 widened the box to the window. The text beside it then moved out of view, and the row showed empty. The image's `sizes` is now its height times its file's ratio, the widest it is drawn. Safari 18 then lays the row out as Chrome and later Safari versions already did. Their layout doesn't change, and every browser may now load a smaller file for such an image, as wide as its picture is drawn rather than as wide as the window. The image's **Image fit** is **Contain**, and its height is set in px or rem. See [`fl.imageSizes`](twig.md#fl-imagesizes-c-nodeid-asset-dims).

## 1.16.0 — 2026-12-25

The site's motion system: eight choices on the Brand's **Motion** tab set how the whole site moves, played on a mock of your site as you pick them.

Nothing needs to run after updating: with every choice on **Auto**, your site moves as before. To use the motion system, run `presets/install`, which gives the library's presets their parts. A preset you edited keeps it as it was: give its elements their part in the editor. Then rebuild each import with `figma/plan` and `figma/build`, so its headline can enter letter by letter.

- **The site's motion system.** The Brand's **Motion** tab offers eight choices:
  - the rhythm;
  - how the header's links answer the pointer;
  - how the headline enters;
  - a scroll indicator;
  - the scroll speed;
  - how a list's cards answer the pointer;
  - how pictures and blocks appear as the page scrolls;
  - how one page gives way to the next.

  Each choice plays on a mock of your site, in your Brand's fonts and colours, with the CSS your site gets. **Values** holds every number and colour it moves with, the Brand's **Timing** first. See [Motion](../brand/motion.md#the-site-s-motion-system).
- **A part for an element of a preset.** Under **Motion**, an element names its part:
  - **Enters as:** **Headline**, **Picture** or **Block**;
  - **Answers the pointer as:** **List item** or **Menu link**.

  The part says which choices move the element. Once the Brand picks an option other than **Auto**, that choice styles the element, even over its preset's own look. Leave the part empty to keep the preset's look. See [A part in the Brand's motion system](../presets/motion.md#a-part-in-the-brand-s-motion-system).
- **A headline can enter letter by letter or word by word,** in the page's first Section too, and a screen reader still reads it as one phrase. A template prints such a headline with [`fl.inlineIn()`](twig.md#fl-inlinein-richtext-c-node).
- **Transition between views replaces the Page transitions switch.** It plays a crossfade, a slide or a curtain between your pages, or none. On **Auto** it keeps what you had: a crossfade if **Page transitions** was on.
- **The motions move to the end of the Motion tab.** The motions a preset plays, the Brand's own and **Paste CSS** sit under **Preset motions**, folded at the end of the tab, and every one keeps its value.
- **Three runtime hooks** for the scroll indicator and the menu's current link: `data-fl-scroll-progress`, `data-fl-scroll-percent` and `data-fl-current`. See [Front-end runtime hooks](runtime.md#the-brand-s-motion-system).
- **A transition between pages comes in reliably in Chrome.** [`fl.brandFonts()`](twig.md#fl-brandfonts) prints the transition's switch first in your layout's `<head>`. Before, Chrome often opened the next page without the transition. This also fixes the earlier **Page transitions** crossfade.

## 1.15.0 — 2026-12-24

New looks for a preset: a list's other items can dim around the one the visitor points at, an element inside a header can change once the page has scrolled, a glass surface can saturate what shows through it, what an opening panel holds can settle into place, and a background can repeat as a texture. A link from the phone menu to a Section closes the menu and stops below the bar.

Nothing needs to run after updating.

- **Another item hovered: dim a list's other items.** An item of a list, such as a card, has an **Another item hovered** tab. Set its **Opacity**, such as 60 %, and the other items fade while the visitor points at one; the one under the pointer keeps its own look. Pointing at the block's heading or between the items fades none, and neither does a tap on a phone. See [Dim the other items](../presets/hover.md#dim-the-other-items).
- **A look inside a scrolled header.** An element inside a nav, the library's or an imported header, gets the **Scrolled** tab, set to **Its header**: its own look once the page has scrolled, such as a bar inside the header that turns solid. See [Make a nav stick, change and hide](../presets/editor.md#make-a-nav-stick-change-and-hide).
- **Background saturation, beside Background blur.** Under **Effects**, a glass surface can make what shows through it more vivid, such as 140 %. An exact percentage now goes past 100 % wherever CSS allows it: only **Opacity** stops there.
- **Scale takes an exact percentage**, such as 101.8 % for a slight hover zoom, beside its steps. A picture that zooms still loads at its zoomed width, so it stays sharp.
- **Overshoot, a curve for a transition.** **Easing** has **Overshoot**, which runs a little past the end and back, so what a panel holds can settle into place as the panel opens. A height that grows with **Rows** stops at its content, so it never overshoots. See [The Hover tab](../presets/hover.md#the-hover-tab).
- **A background repeats in tiles of an exact size**, for a texture such as a grid of dots or lines. **Image size** takes an exact size in px, which repeats the background in squares of that size, and a gradient's stops take a position in px, so a 1px dot or line keeps its hard edge. **Image size**, **Image position** and **Image repeat** now show on an element whose background is a gradient.
- **A radial glow centred on a point.** A gradient written into a preset by hand may be a circle at a point, such as `radial-gradient(circle_at_92%_8%,var(--fl-primary-500)_0%,transparent_60%)`, which reaches the box's farthest corner at any width. Until now a radial gradient needed its two radii, so a round glow stayed round at one width only.
- **A link from the phone menu to a Section closes the menu and stops below the bar.** A link written with the page's address, such as `/#pricing` on the home page, the way a header on every page writes it, left the phone menu open. From a menu that opens inside the bar, the Section stopped as far below the bar as the open menu was tall. Now the menu closes, and the page scrolls once it has closed, smoothly unless the visitor asks for reduced motion. See [Front-end runtime hooks](runtime.md#nav).

## 1.14.2 — 2026-12-23

A part a rebuilt import adds under one of its elements, such as the pause button of a frame's background video, now reaches a preset you edited.

Nothing needs to run after updating. The next time you rebuild an import (`figma/plan` and `figma/build`), its `figma.lock.json` also lists its parts; nothing else in the package changes unless the design did.

- **A part a rebuilt import adds under one of its elements reaches a preset you edited.** `presets/install` gave a preset you edited the elements a changed design adds, but not the parts the importer adds under an element. Since 1.14.0 a frame's background video has played with a pause button, which a preset you had edited showed with no look of its own.
  - The build now lists such parts as new, and `presets/install` gives each one its look from the new design and keeps everything you set (`complete`).
  - A part the import already had stays as you left it, styled or cleared.
  - An import you rebuilt with 1.14.0 or 1.14.1 already has the pause button, so this doesn't reach a preset you had edited by then: give its **Pause control** a look in the editor. See [Import a changed design](../figma/updating.md#what-a-new-import-keeps).

## 1.14.1 — 2026-12-22

An imported frame's background video and its pause button are hidden in a version where the content over the frame hides it whole.

After updating, rebuild each component you imported with a frame whose fill is an image under content that covers it (`figma/plan` and `figma/build`), and install what the build lists.

- **An imported frame's background video and its pause button are hidden where the content over the frame hides it whole.** A footer whose opaque panel fills it on phones showed the pause button over the panel there, for a video nobody could see.
  - In such a version, the video and its button are now hidden, and the video neither loads nor plays.
  - The content hides the frame when an opaque layer with square corners covers it: laid over the frame, or as the only layer in the flow over the frame (the frame's own, or its parent's for a frame laid under the content after it), when that box has no padding and the layer stretches across it and fills it.
  - A component you imported before needs `figma/plan` and `figma/build` again, which change only its presets. The install skips a preset you edited: set **Visible on** under its **Background image** and **Pause control** yourself. See [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).

## 1.14.0 — 2026-12-22

An Entries card can be one link to its entry, and the cursor label can say «View» over it. A video in an imported frame's background plays as a loop with a pause button, and each imported image in a list pauses its own video.

1.14.0 is the first version since 1.0.0 that changes the plugin's schema, from 2.27.0 to 2.28.0, so prepare the update ([After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin)):
- Before you update, `php craft project-config/diff` must report nothing. Apply or write what it lists first.
- Set the plugin's licence key as an environment variable, so a key Craft fetches during `craft up` goes into `.env` and not into Project Config.
- If `craft up` stops because Fields Library «is installed with schema version of 2.28.0 while 2.27.0 was expected», run `php craft project-config/write`, then `php craft up`.

After updating, run `presets/install`, so Portfolio Grid takes its linked tiles if you haven't edited it. Then rebuild each component you imported with a frame whose fill is an image, or with images in a list (`figma/plan` and `figma/build`). A site that translates the plugin's texts adds «View».

- **An Entries card can be one link to its entry.** A click anywhere on the card, its picture, its title or the space between, opens the entry, and a screen reader names the link by the card's title.
  - Each card has a new element, **Card link** (**Featured card link** on the featured card): an empty link laid over the card, its focus ring drawn inside the card's edge in black with a white band.
  - **Portfolio Grid** now ships with its tiles linked so. **Blog Cards** and **Featured + Grid** keep «Read more» and offer the link hidden.
  - An Entries preset can give its **Card link** the cursor label **View**, which then shows by the mouse pointer over the card.
  - The update's migration gives your Entries presets the link, hidden, so they draw as before. See [Link a card as a whole](../presets/editor.md#link-a-card-as-a-whole).
- **A video in an imported frame's background plays as a loop behind its content.** A frame whose fill is an image takes a video there too, which played as a player under the frame's content, where no click reached it.
  - It now plays as a silent loop, with a pause button above the content at the frame's bottom right, or at its bottom left where the frame holds a picture or a video of its own.
  - A frame laid under the content after it has its button beside that content, so nothing covers it.
  - `figma-verify` puts a video in each frame's background on the page where it checks the pause buttons' rings.
  - A component you imported before needs `figma/plan` and `figma/build` again, and a preset of it you edited needs a look for the pause button. See [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).
- **Each imported image in a list pauses its own video.** Every item gave its video the same id, so each item's pause button paused the first item's video. Each item's video now has an id of its own. A component you imported before needs `figma/plan` and `figma/build` again, which change only its template.

## 1.13.1 — 2026-12-21

An imported button or link over a photo or a video draws its ring as the media ring there. `figma-verify` checks the pause button of every imported image. A video inside a list's item stops the import with a message, not a PHP error. A part that a changed design adds reaches the presets you edited. The dark Nav and the featured entry's button show their focus ring.

After updating, run `presets/install`. Then rebuild each component you imported before with a button or a link over a photo or a video (`figma/plan` and `figma/build`), and run `figma/keyboard-looks` for the presets you edited.

- **An imported button or link over a photo or a video draws the media ring there.** The import drew its photos and videos as layers that marked nothing, so a button kept its style's accent ring, which can vanish on the picture's colours, and the style's **Focus** › **Over an image** look never applied.
  - The import now marks the frame that draws the photo or video, when every button inside it sits on it in every version, through a translucent overlay too.
  - A link there draws the media ring itself.
  - A button on a solid panel over the photo keeps its style's ring.
  - A component you imported before needs `figma/plan` and `figma/build` again, which change only its `component.php` for a button. See [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).
- **`figma-verify` checks the pause button of an imported image or looping video.** Any image you import can hold a video, which plays as a loop with a pause button at its bottom right.
  - `figma/render` now renders the component a second time with a video in each image and loop.
  - `figma-verify` moves the keyboard focus through their pause buttons and checks each ring as it checks the others.
  - See [`figma/render`](commands.md#figma-render).
- **A video inside a list's item stops the import with a message.** A `#video` mark or a Play video prototype inside an item of a list made `figma/plan` and `figma/build` stop with a PHP error. The plan now reports `contract.video`, which names the layer and the list. For a video in each item, an image layer is enough: it takes a video. See [`contract.video`](../figma/messages.md#contract-video).
- **A part that a changed design adds reaches the presets you edited.** `presets/install` leaves an edited preset as it is, so a part that a new import added, such as a badge or a video's pause button, had no look there.
  - The build now lists such parts, and `presets/install` gives each one its look from the new design in every preset you edited before that import. Everything you set stays.
  - A preset you duplicated in the Control Panel is listed as `incomplete`, for you to finish in the editor.
  - It starts with your first import after updating. See [What a new import keeps](../figma/updating.md#what-a-new-import-keeps).
- **The dark Nav and the featured entry's button show their focus ring.**
  - Nav › **Links Right Dark** drew your Brand's accent ring on its dark bar, and Entries › **Featured + Grid** drew it on a box painted that same accent.
  - The bar now takes the Background tone **Dark**, and the featured box **Brand**, so their rings show.
  - `presets/install` updates a shipped preset you haven't edited. On one you edited, or a preset of your own made from one, set **Background tone** yourself: **Dark** on **Nav**, or **Brand** on **Featured**.

## 1.13.0 — 2026-12-18

Your pages can crossfade into each other, a picture can move inside its frame as the page scrolls, a Section can take over in the colours of the Section before it, and a label can follow the mouse over a carousel. A button or a link over a photo or a video can draw a look of its own there, and the shipped button and link styles draw the two-tone media ring over a picture. After updating, run `presets/install` and build your site's CSS, as [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin) shows: the shipped presets you haven't edited take the new looks and fixes, and the new Cursor label preset is added. Rebuild each component you imported from Figma before 1.13.0 with `figma/plan <handle>` and `figma/build <handle>`, which changes only its `component.php`. Then run [`presets/keyboard-looks`](../presets/hover.md#give-your-own-presets-the-keyboard-looks) for the presets you made and the shipped ones you edited, and [`figma/keyboard-looks`](../figma/updating.md#give-older-video-controls-the-media-ring) for what you imported from Figma. If either lists a component to rebuild first, rebuild it, install what the build lists, and run both again. A preset you made from a shipped one takes the fixes below by hand, and a site that translates the plugin's texts adds «Pause background video» and «Drag». A site that builds the front-end runtime into its own bundle builds it again. A page cache, such as Craft's `{% cache %}` tag or Blitz, keeps serving the old pages until you clear it.

- **Focus over an image.** A button or a link over a photo or a video can draw a keyboard look of its own there. In the preset editor it's **Focus** › **Over an image**, and it applies to everything inside an element that draws a picture or a video under its content: a block's background image or video, an element whose preset gives it a background image, and a hero carousel, whose slides pass under its content. That element carries `data-fl-media`, and a component of your own marks such an element with the node key `media` ([Your own component](../extending/own-component.md)). A link style now shows a **Shadow** group, which draws the two-tone ring's white band. See [Keyboard focus](../presets/hover.md#keyboard-focus).
- **With a background video.** A block with a background video can look different while it has one, playing or paused: in the preset editor it's the state **With a background video** of the element the video fills (a Content, Hero or Section's root, a CTA's card, a popup's panel), and only its **Bottom padding** takes it.
- **Your site's pages can crossfade into each other.** The Brand's **Motion** tab has a **Page transitions** card, off until you turn it on: the page a visitor opens then fades in over the one they leave, at the new **Page** duration of the Timing card (300 ms). Chrome and Edge 126, Safari 18.2 and Firefox 162 crossfade, and any other browser opens the page as before. A visitor who asks for reduced motion gets no fade. The motion system's [Transition between views](../brand/motion.md#the-site-s-motion-system) has since taken it over.
- **A picture can move inside its frame as the page scrolls.** A preset's **Plays** has a new value, **With the scroll**, and the Brand gains three motions for it, **Parallax 5%**, **Parallax 10%** and **Parallax 15%**, which move a picture that much of its height inside a frame that clips with **Overflow: Clip**. The preset editor's **Motion** section names a box around it that would hold it still. The image asks for a larger file, so it stays sharp. Chrome and Edge 115, Safari 26 and Firefox 159 follow the scroll; any other browser shows the picture still, as does a visitor who asks for reduced motion. See [Parallax](../presets/motion.md#parallax).
- **A Section can take over in the colours of the Section before it.** Turn on **Color from the Section before** in the Motion section of a Section preset. The Section then shows the background and text colours of the Section above it until its top crosses the middle of the screen, and changes to its own over the Brand's **Page** duration; scrolling back up changes it back. It needs a solid background colour on both Sections. A visitor who asks for reduced motion sees the change at once.
- **A label can follow the mouse over a carousel, saying it can be dragged.** Add a Section on the new **Cursor label** preset to **Library · Popups**, then set **Cursor label** to **Drag** on a Carousel or Hero carousel preset's **Viewport**, in its Motion section. The label «Drag» follows a mouse or a trackpad over that carousel, never on a touch screen or for a visitor who asks for reduced motion, and it stays away from the slides' texts, buttons and links. «Drag» is translated like the plugin's other words. See [A cursor label](../presets/motion.md#a-cursor-label).
- **The shipped button and link styles draw the media ring over a photo or a video.** On a plain ground a button still draws your Brand's accent ring, but over a picture it now draws a black outline with a white band against it, as a carousel's and a video's controls do. A shipped style you haven't edited takes it with `presets/install`. `presets/keyboard-looks` gives it to a style you made or edited, unless the style draws a focus ring of its own or already has a look under **Over an image**, and `figma/keyboard-looks` to the styles you imported from Figma.
- **A block's background video no longer has its pause control covered by the picture's.** Eight shipped presets now keep 60 px clear at the bottom while a background video shows, and Section › **Slant band** and **Wave band** draw their video's control above their divider. A shipped preset you haven't edited takes these with `presets/install`. For a preset of your own, give the element the video fills a **Bottom padding** under **With a background video**, and raise the background video's pause control above a divider you draw at the bottom, with its **Bottom** under **Position**.
- **A carousel's dots can be clicked when another Section follows it.** The Standard carousel's dots hung below its block, where the next Section took their clicks and covered their focus ring. Standard's **Carousel** element now has **Bottom padding** 9 (36 px), so the carousel is 36 px taller. A preset of your own whose dots sit below the slides takes the same padding.
- **A background video's pause control has a name of its own: «Pause background video».** A block with a background video and a video in its picture had two buttons named «Pause video», which a screen reader could not tell apart. A video in a picture keeps «Pause video». If your site translates the plugin's texts, add `'Pause background video' => '…'` to its `translations/<language>/fields-library.php`. A template of your own that writes these controls keeps its text.
- **A Hero carousel's slides can be dragged and swiped.** Its Overlay took the pointer, so a drag or a swipe never reached the carousel. The Overlay now lets the pointer through in a new Hero carousel and in Cinematic and Full screen. On a preset of your own, set the Overlay's **Pointer events** to **None**.
- **The media ring of a play button drawn over a video sits inside it where its box would cut a ring drawn outside.** `presets/keyboard-looks` and `figma/keyboard-looks` now put it on the side the import draws it, and `figma/keyboard-looks` moves a media ring 1.12.0 drew outside such a button; its dry run lists the move. See [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).
- **An imported link or control that reaches the edge of a box that clips gets its focus ring inside, from `presets/keyboard-looks` too.** Every control the importer rings now declares its ring's side in the component, and the command reads it. A component imported before this version declares it once you rebuild it with `figma/plan` and `figma/build`.
- **`figma/keyboard-looks` and `presets/keyboard-looks` see a component you imported from Figma before 1.12.0.** `figma/keyboard-looks` lists each one whose component needs rebuilding first, and gives the media ring to those of a rebuilt component. It also gives the media ring to the pause button of a picture's video that such an import left without a ring. `presets/keyboard-looks` leaves such a component's presets as they are and lists the commands that rebuild it. If you ran `presets/keyboard-looks` on 1.12.0, rebuild the component, then run `figma/keyboard-looks` and `presets/keyboard-looks` again: they replace that ring with the media ring, the first on the component's own presets and the second on the presets you made of it. See [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).
- **The pause button of a scrolling Brands strip draws the media ring.** The logos pass under it, and your Brand's accent ring could vanish on a logo's colours. A shipped Scroll preset you haven't edited takes it with `presets/install`, and `presets/keyboard-looks` gives it to a preset you made from it. See [Keyboard focus](../presets/hover.md#keyboard-focus).
- **The Brand page's contrast check no longer gets stuck on a preset whose picture moves with the scroll.** **Check every preset**, the import review's **Check automatically** and `figma-verify` now measure an animation the scroll drives where the scroll leaves it, and still wait for one that runs on a clock.
- **A picture that covers a Section taller than the screen loads a file as sharp as it is drawn.** A Section with a lot of text is taller than the screen on a phone, so it drew its background picture wider than the file it loaded. Once the page is laid out, the runtime now raises the image's `sizes` to the width it is drawn at. A template of your own passes `fl.imageSizes()`'s new `cover` the same way. See [Twig reference](twig.md#fl-imagesizes-c-nodeid-asset-dims).

## 1.12.0 — 2026-12-17

A control over a photo, a video or an animation draws a focus ring in two tones, one of which always shows, and `presets/keyboard-looks` gives your own presets the keyboard looks. The phone menu closes when the keyboard leaves it, and a carousel's row of dots no longer catches a click. A Figma import can declare the background tone of a frame, and its checks warn where a focus ring would vanish. After updating, run `presets/install` and build your site's CSS, as [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin) shows: the shipped presets you haven't edited take the new looks, and their classes are missing until that build. Then run [`presets/keyboard-looks`](../presets/hover.md#give-your-own-presets-the-keyboard-looks) for the presets you made and the shipped ones you edited, and [`figma/keyboard-looks`](../figma/updating.md#give-older-video-controls-the-media-ring) for the video controls of the components you imported from Figma earlier. A page cache, such as Craft's `{% cache %}` tag or Blitz, keeps serving the old pages until you clear it.

- **A control over a photo, a video or an animation draws its focus ring in two tones.** Your Brand's accent ring can match a photo's colours and disappear there. A carousel's arrows, dots and pause button, and the pause button of a video, a background video and an animation, now draw a black outline with a white band against it, and one of the two always shows. In a high-contrast mode the system drops the band and keeps the outline. A shipped preset you haven't edited takes the ring with `presets/install`. See [Keyboard focus](../presets/hover.md#keyboard-focus).
- **`presets/keyboard-looks` gives your own presets, and the shipped presets you edited, the keyboard looks the shipped presets have.** An update leaves the presets you made and the shipped ones you edited as you saved them, so they kept the focus looks they had. The command adds to each one the looks it lacks: the focus ring, the hover's look while an element has the keyboard focus, and a button style's press. Every value you set stays, and an element that draws a focus ring of its own keeps it. It replaces only the rings the plugin wrote, exactly as it wrote them: the old `#1199ff` box shadow that versions before 1.10.0 wrote on carousel controls and pause buttons, and the Brand's ring that 1.10.0 to 1.11.0 wrote on a control over a photo, a video or an animation, which takes the two-tone ring. Nothing changes until you run it, and `--dry-run` lists each ring it would replace with `~`. See [Give your own presets the keyboard looks](../presets/hover.md#give-your-own-presets-the-keyboard-looks).
- **A carousel's row of dots no longer catches a click meant for what lies under it.** The row spans the carousel's width above the slides, so in the Hero carousel's **Full screen** a click or a tap on the centre of the rotation control, or on a slide's own link under the row, reached the row and did nothing. The row now lets a click through, and only its dots take one. They stay reachable with the keyboard. In a preset you made from **Full screen**, or one you edited, set **Pointer events** to **None** on its **Dots** and to **Auto** on its **Dot target**, as [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin) shows.
- **The phone menu, its sub-lists and any panel a `data-fl-toggle` opens close when the keyboard moves the focus out of them.** Tabbing past the phone menu's last link left it open behind the page. A click or a tap elsewhere, and a popup opened from the menu, still leave it open. A component of your own that uses `data-fl-toggle` for a disclosure in the page's flow now closes the same way: give it a script of its own, or the FAQ's hook. See [Front-end runtime hooks](runtime.md#nav).
- **A box shadow under Focus appears at once, as an outline does.** A box shadow faded in on the keyboard focus when its element had a transition, so a ring made of one showed late and faint. It now appears at once in every Focus state.
- **A preset you edited to exactly what a newer version ships is recorded as shipped again, so later updates reach it.** `presets/install` and a new import skip a preset edited since it was installed, so your edit wins. One whose settings are already the new version's is now adopted, unchanged, instead of being skipped for good. The install's log names each preset it skips or adopts, with its reason. See [`presets/install`](commands.md#presets-install).
- **A Figma frame can declare its background tone, and the plan warns where a focus ring would vanish.** A file's variable collection `Ground` is read with its foundations. Its modes are your Brand's tones, `Page`, `Tinted`, `Dark` and `Brand`, and its colour variables are the inks named after them. A frame that sets its `Ground` mode is imported on that tone, so its texts and its focus rings take the tone's inks. Before any browser, the plan warns `contract.ground` on a frame whose fill the focus ring of its tone reads on under 3:1, naming the tones that would fix it, and `translate.ground.versions` when its versions set different tones. [`brand/grounds`](commands.md#brand-grounds) prints your Brand's inks per tone, from which Claude Code's `figma-prepare` builds the collection. See [Preparing](../figma/preparing.md#foundations) and [When an import stops](../figma/messages.md#warnings-about-the-design-s-rules).
- **`figma-verify` and the bench check that each keyboard focus ring can be seen on what it sits on.** A ring can match your Brand's in every way and still vanish: your Brand's accent drawn on a navy band reads 1.29:1. At each version's width, Verify now photographs every element the keyboard reaches, focused and at rest. A ring holds when it reads 3:1 along 90 % of each side, against the colour under it at rest or, in its own colour, against the colours beside it (WCAG 2.2's non-text contrast and focus appearance). One that doesn't is a `focus.contrast` problem, naming each side's share and what the ring sits on, with its fix. **Check automatically** can't photograph its preview, so it leaves these to `figma-verify`. See [Importing by hand](../figma/by-hand.md) and [When an import stops](../figma/messages.md#problems-from-measuring).
- **An imported component's video controls draw the two-tone focus ring too.** An import gave the pause and play buttons of a video, and a play button drawn over it, your Brand's accent ring, which can match the picture. A new import gives them the black outline with its white band, and the plan no longer warns `contract.ground` about what they sit on. A component of your own whose video comes from `use: video` starts its pause and play buttons with it too. `figma-verify` and **Check automatically** check that ring on them. `figma/keyboard-looks` now also replaces the Brand's ring an earlier import gave them, and only that ring. A component built before this version is listed with the `figma/plan` and `figma/build` commands that rebuild it first. See [Give older video controls the media ring](../figma/updating.md#give-older-video-controls-the-media-ring).
- **`figma-verify` stops with a message when a render's page doesn't load within 30 seconds,** as it does for a font that didn't load, instead of failing with a timeout error. The page waits for its fonts and stylesheets, so a request that stalled on the network held it. Check your connection, then run it again. See [Importing by hand](../figma/by-hand.md).

## 1.11.0 — 2026-12-16

A click no longer leaves a card or a FAQ question looking hovered, a form's options show the focus ring, a Figma import gets the library's keyboard focus and its check measures every focus ring, a looping video is no longer a stop for the Tab key in Firefox, and the preset editor's preview works without internet access. After updating, run `presets/install` and build your site's CSS, as [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin) shows: the shipped presets you haven't edited take the new looks, and the focus looks compile to new classes, which are missing until that build. To give the button and link styles you imported from Figma earlier the focus ring, run [`figma/keyboard-looks`](../figma/updating.md#give-older-button-and-link-styles-the-keyboard-focus). A page cache, such as Craft's `{% cache %}` tag or Blitz, keeps serving the old pages until you clear it.

- **A click no longer leaves a card or a FAQ question looking hovered.** **Focus › The item** and **Focus › Something inside** applied while anything in the card or the box had the focus, so in Chrome, Edge and Firefox a click on a card's link or a FAQ's question kept the hover look after the pointer had left. They now apply only while the keyboard focus is on the card or inside the box, as in the Entries preset **Portfolio grid** and the FAQ preset **Accordion**. The item's classes use a variant the plugin adds to your CSS through `_fl-sources.css`, which your build already imports. See [Keyboard focus](../presets/hover.md#keyboard-focus).
- **A form's checkbox, radio and agree options show the focus ring.** Formie hides the real checkbox or radio and draws its box beside the option's text, so its keyboard focus showed only as Formie's shadow, which a system's high-contrast mode drops. An **Option** now has **Focus › Its control**, its look while its checkbox or radio, or a link in its text, has the keyboard focus, and the Form presets and the footers with a form draw the Brand's focus ring there. See [Formie](../integrations/formie.md#focus-errors-and-disabled).
- **A FAQ question's focus ring follows its card's rounded corners.** In the FAQ preset **Two columns** the question fills its card, so its ring drew square corners past the card's rounded ones. The question now takes the card's corner radius. A ring follows its element's corners, so give an element that fills a rounded box the box's **Border radius** too, as [Keyboard focus](../presets/hover.md#keyboard-focus) says.
- **A Figma import gets the library's keyboard focus.** A design draws no keyboard-focus look, so the import gives each component the one the library's presets have. What the pointer changes, the keyboard changes too. Links, the menu and play buttons, tabs and scroll areas show the Brand's focus ring. It's drawn on the inside within a scroll area or where an element reaches the edge of a frame that clips it, and it follows a rounded frame's corners where an element fills that frame. A button shows its style preset's ring, which the styles `figma/styles` makes now have, with a press for a button style; `figma/keyboard-looks` gives them to the styles you imported earlier. Each value it adds is a decision of the plan, `keyboard.twin` or `keyboard.ring`. An import made before keeps its looks until you import it again. See [What a design becomes](../figma/translation.md#keyboard-focus-comes-from-the-library).
- **`figma-verify` and the bench check each keyboard focus ring.** At each version's width, Verify tabs through the import and checks every element the keyboard reaches against the Brand's focus ring: its style, width, offset and colour, the corners of a rounded box it fills, and that nothing clips it, rounded corners included. It prints a `focus` line beside `looks`, and `verify/fidelity.json` holds each ring. See [Importing by hand](../figma/by-hand.md).
- **Check automatically checks each keyboard focus ring.** On an import's review page, after it measures the boxes and looks, your browser moves the keyboard focus through the import at each version's width, as the Tab key does, and checks every element it reaches against your Brand's focus ring. A ring whose style, width, offset, colour or corners differ is a `focus.ring.off` problem, and a ring a box or the side of the screen cuts off is a `focus.cut` problem. `figma/check` records the same problems from `figma-verify`'s report. An import made before this version has no ring until you import it again, so its next check lists a `focus.ring.off` problem for each element a visitor can focus. See [Review an import](../figma/reviewing.md) and [Problem messages](../figma/messages.md).
- **`figma/keyboard-looks` gives the button and link styles you imported earlier the keyboard looks.** Importing a `figma/styles` file again updates only the styles you haven't edited, so an edited style kept no focus ring. The command adds to each button and link style `figma/styles` imported the looks it lacks: your Brand's focus ring, its hover's look while it has the keyboard focus, and a button's press. Every value you set stays, a focus look of your own included. Nothing changes until you run it, and `--dry-run` lists what each style would gain. See [Give older button and link styles the keyboard focus](../figma/updating.md#give-older-button-and-link-styles-the-keyboard-focus).
- **A Figma import's check no longer reads a web font that didn't load as a problem.** When a font the render asks for doesn't load, its text draws in a fallback font and looks like a layout problem. `figma-verify` now measures nothing, names the font and its URL, exits with code 69 and keeps the last measurement; **Check automatically** says which font didn't load and records nothing. Check your connection, then run it again. See [Importing by hand](../figma/by-hand.md) and [Review an import](../figma/reviewing.md).
- **A preset built on a saved Brand waits for it everywhere.** While another Brand is active, a preset whose values that Brand lacks but a Brand saved in `fields-library/brands/` has, such as an import you detached from a second design system, now waits for its Brand in `presets/install` and `components/validate`, as it did in `css/export`, and the preset editor says so when you open it, as it did for an import. `presets/install` refused such a preset as invalid, and `components/validate` counted each of its values as a problem. A value no saved Brand has is still an error. See [Work with a second design system](../figma/updating.md#work-with-a-second-design-system).
- **A looping video is no longer a stop for the Tab key in Firefox.** Firefox gave the keyboard focus to a video without its native controls, which did nothing there, showed the browser's own ring and, inside a rounded card, had it cut. A loop's pause button is its control, and the Tab key now goes straight to it, in a library block's video, a Section's background video and an import's.
- **A video that plays from its design's play button keeps its controls within reach of the keyboard.** Before it plays, the Tab key goes to the play button, not to the video. Once it has played, a visitor who moved on can come back to its pause, volume and full screen with the Tab key, which no browser allowed before. See [Video](runtime.md#video).
- **The preset editor's preview no longer needs internet access.** Its Tailwind compiler, which draws a preset's classes before your site's build has them, now comes from the plugin itself, the same file cdn.jsdelivr.net served. Offline, the preview still draws a preset's looks; only a Brand's Google fonts need the internet. See [Installation](../getting-started/installation.md).
- **The `figma-prepare` skill notes where a design's motion and type differ from the plugin's defaults.** Two tested blocks, `listMotion` and `listType`, read the prototype's actions and timing and the text styles. The skill compares them with the plugin's default timing and type, or the Brand's own where the project has the plugin, and lists each difference as a note to the designer in a fourth list of its report, never a change. [`skills/install`](commands.md#skills-install) updates a copy you haven't edited. See [What Claude Code can and can't do](../figma/claude-code.md).

## 1.10.1 — 2026-12-16

A header or a popup's panel with nothing to animate no longer animates every change, and a focus ring shows at once. Build your site's CSS after updating, as [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin) shows: the transitions of the elements a visitor can focus changed class, and until that build they transition every property. A page cache, such as Craft's `{% cache %}` tag or Blitz, keeps serving the old pages until you clear it.

- **An element with nothing to animate no longer animates every change.** The Nav presets **Links Center**, **Links Right**, **Links Right Dark** and **Links Right Light**, and **Popup: Full screen**'s panel, have **Transition › Only what changes** with a duration while their states change nothing, so the browser animated any change on them over the Brand's base duration. Such an element now takes no transition until a state look, such as **Scrolled** or **Closed**, gives it one.
- **A focus ring shows at once, at its full size and in its colour.** Since 1.10.0 a button, link or field reached with the Tab key grew its ring over the Brand's fast duration, from the text colour, 3 px wide and touching the element, to the accent, 2 px wide and 2 px outside it. A ring's width and offset now change at once, and its colour fades only between two looks of a state the keyboard focus doesn't set, such as **Hover**. See [Keyboard focus](../presets/hover.md#keyboard-focus).

## 1.10.0 — 2026-12-15

Everything moves at one timing your Brand sets, every element a visitor reaches with the Tab key shows the same focus ring, and the default Brand sets its headings tighter. After updating, run `presets/install` and build your CSS, as [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin) shows: the shipped presets you haven't edited take the new looks, and your CSS needs their new classes and the Brand's timing.

- **The Brand's timing.** The Brand's **Motion** tab opens with a **Timing** card: three durations, **Fast** (120 ms), **Base** (220 ms) and **Slow** (450 ms), two curves, **Ease out** and **Ease in and out**, and a list's **Stagger** and **Stagger span**. A motion's **Stagger** offers **Brand**, which follows the Brand's step, and 60 and 80 ms beside 50 to 300 ms. A transition takes them as **Brand fast** or **Brand ease out**, and so do the library's motions, so a change on the card changes the pace of the whole site. A value you set keeps yours. See [Motion](../brand/motion.md#timing).
- **Transitions animate only what changes, at their state's timing.** **Transition › Only what changes** animates only what the element's states change, such as its colour or its scale. The first state value you set starts one: a hover, focus or press at **Brand fast**, a change of state such as an open panel at **Brand base**, something that appears at **Brand slow**. The shipped presets move the same way, and a popup opens at **Brand base** and closes at **Brand fast**: a transition's **Duration** and **Easing** take the **Closed** look for what closes. A hover imported from Figma with no prototype moves at **Fast** with **Ease out**. See [Hover](../presets/hover.md).
- **The library's motions follow the Brand's timing.** Entrances run at **Slow** with **Ease out**, attention seekers at **Slow** with **Ease in and out**, and the loops keep their own pace. A staggered list counts from the first item the visitor sees, and no item waits longer than the **Stagger span**, so the rest of a long list starts together. A motion you edited keeps your values.
- **Every element a visitor can focus shows one focus ring.** A visitor who moves through the page with the Tab key sees a 2 px outline in the ground's accent ink, 2 px outside the element, or just inside it where an edge would clip it, in a row that scrolls sideways, in a popup and in the comparison table's scroll area, together with the element's hover look. It stays in a system's high-contrast mode, which removed the box-shadow rings the carousel's controls, the pause controls and the FAQ's question drew. A button style shrinks to 97 % while pressed. A new preset starts with the ring, and so does a block shown with no preset or in another variant than its preset's; a preset you edited keeps its own looks, so give it the ring in its **Focus** tab. See [Hover](../presets/hover.md#keyboard-focus).
- **The keyboard focus gets the hover's looks.** The preset editor's **Focus** tab has the twin of each hover choice: **The item** for a card, **The button** for a style's icon, and **Something inside** for a box whose button or link has the focus, such as a FAQ's question box. A button in a card takes **Style preset while focused**, and a hover animation plays on the keyboard focus too. Every button, link, tab and table of contents link takes **Focus** and **Pressed**, with scale, rotation and movement, and a tab panel, a popup and the comparison table's scroll area take **Focus**; an element of your own component does when its manifest marks it `focusable` (see [A component of your own](../extending/own-component.md)). **Outline inset** is now **Outline offset**, and also draws the outline outside the box with a gap.
- **The default Brand sets its headings tighter.** Display and Headings 1 to 3 take a tighter line height and a letter spacing for their size, and running text keeps 1.6. A Brand you saved keeps its own values. See [Typography](../brand/typography.md).
- **The shipped presets balance their headings,** so a title's lines come out of even length, with no word alone on its last line.
- **`brand/motion`** prints the Brand's timing, its motions and what each moving part does under reduced motion, as JSON, for a script that checks your site's motion. See [`brand/motion`](commands.md#brand-motion).
- **A video player in a tab or a popup that opens later plays the file its box needs,** and a player below the first block loads its poster as it comes into view. See [Videos](videos.md).

## 1.9.4 — 2026-12-14

A preset's transitions run only for visitors who don't ask for reduced motion. Build your site's CSS after updating: until you do, no preset transition runs.

- **A visitor who asks for reduced motion sees a preset's changes at once.** A hover look, a panel that opens and the nav that hides as the page scrolls ran their preset's transition whatever the visitor's system asked. They now run only for visitors who don't ask for reduced motion (WCAG 2.3.3), as the **Appearing** look and **Hide after** already did. See [Hover](../presets/hover.md).
- **Build your site's CSS after updating.** The transitions' classes changed, so until `npm run build` runs, no preset transition runs at all, and `css/verify` lists the classes your CSS lacks. See [After updating the plugin](../getting-started/deploying.md#after-updating-the-plugin).

## 1.9.3 — 2026-12-13

An import says how a Figma link keeps its underline, an icon from a Figma team library imports with its drawing, and a Figma webhook whose check fails for a moment is retried.

- **An import says how a Figma link keeps its underline.** Figma underlines a link as you make it, and the import refused that underline with `contract.text_run` without saying how to keep it. On your site a link in a text takes the text's look, with no line, so its underline is a text mark. The message now names it: a text style `Marks/Link` with Underline, in the text's font. See [When an import stops](../figma/messages.md).
- **An icon from a team library imports with its drawing.** The importer drew every icon from its component. A library's icon has its component in the library's file, so Figma returned no drawing and the build stopped. It now draws such an icon from one of its instances in your file, one drawn as its component draws it. `contract.icon` says when every instance is hidden or none is drawn that way. See [When an import stops](../figma/messages.md).
- **A Figma webhook whose check fails for a moment is retried.** When Figma's rate limit, an error on Figma's side or a lost connection failed a webhook's check, the import line stayed behind until the next edit or a **Check Figma**. The site now tries again 1, 5 and 30 minutes later through Craft's queue, or after the wait Figma asks for. A refusal, such as an expired token, is logged and not retried. See [Review an import](../figma/reviewing.md).

## 1.9.2 — 2026-12-13

A Figma import keeps a fixed height inside a column, `skills/install` updates the skills you never changed, and a motion that plays When in view waits for the visitor on a slow connection too.

- **A fixed height stays fixed inside a column.** A layer of fixed height inside a vertical auto layout, such as a screenshot in a device frame, could shrink on the page where its column has a set height, because CSS shrinks what Figma never does. It now keeps its height, as it already did in a row. A component gets this when you import or build it again. See [How the importer translates](../figma/translation.md).
- **A second component set with one name in a Figma file is refused.** `figma/styles` refused a set named like one it had already imported from the same file only when the two shared a style option. When none matched, it dropped the first set's styles from `map.json`. It now refuses the second set in every case. An import also refuses a button or link instance of another set with the imported set's name, which it would have drawn with the imported set's styles. Rename one of the two sets in Figma. See [Messages](../figma/messages.md).
- **`skills/install` updates the skills your project never changed.** Run again after an update, it kept every skill file that differed from the plugin's, so an update needed `--force`, which also replaced the files you had changed. Now a file you never changed takes the new version, and a file you changed is kept, which `--dry-run` lists. A project that installed the skills with an earlier version gets this too. See [`skills/install`](commands.md#skills-install).
- **A motion that plays When in view waits for the visitor on a slow connection too.** When the page's script arrived late, a motion below the fold had already played through before anyone scrolled to it. It now goes back to its start and plays as it scrolls into view. See [Motion](../presets/motion.md).
- **`figma/doctor` says when Verify can't measure.** It warns when your project lacks `@playwright/test`, with the two commands that add it and where each runs. See [Importing by hand](../figma/by-hand.md).
- **The `figma-import` skill works in a project without git.** It names the files to copy aside with the database backup, and where Playwright and its browser go in a DDEV project. Run `skills/install` to get it.

## 1.9.1 — 2026-12-12

`figma/demo` shows a design's images as sharp as Figma has them.

- **`figma/demo` uses the design's own images.** Its images were the import's preview copies, at most 1440 px wide and compressed, so a full-width image looked soft on a retina screen. They're now the images as Figma gives them, from the import's last pull. If that pull isn't on your machine, or you pulled the design again without building it, the command says so and uses the preview copies. Running it again replaces each image it uploaded before, so a picture you changed in the design reaches the page. See [`figma/demo`](commands.md#figma-demo).

## 1.9.0 — 2026-12-12

Each screen plays a video in the size and the format it needs, so a phone no longer downloads the file a retina laptop needs.

- **Video renditions.** Give a video smaller or lighter files beside it, named after it, such as `reel.h264-1440.mp4` and `reel.av1-1440.mp4` beside `reel.mp4`. Each visitor's browser plays the narrowest one that's sharp at the size the video is drawn on their screen, in AV1 where the device decodes it in hardware and in H.264 elsewhere. A video without renditions plays its one file, as before. [Videos sharp on every screen](videos.md) gives the naming rule and the ffmpeg commands that make them.
- **`media/check`.** The new [`media/check`](commands.md#media-check) command lists each video with its renditions and reports a file that breaks the naming rule, such as one whose name says AV1 and which holds H.264, or one whose header comes after its media. It exits with an error, so a deploy script can stop on it. A file like that never reaches a visitor: the page leaves it out.
- **A video's size comes from its file.** Craft records no width or height for an uploaded video, so a video took its poster's. An MP4 now gives its own, so its box has the right shape before anything loads, even where its poster has another.

## 1.8.0 — 2026-12-11

More images load only the file their place needs, and a carousel's hidden slides wait until they're about to show.

- **Split Showcase and Featured + Grid frame their image at 3:2.** Their image column took the height of the image it showed, so the site couldn't tell how wide the image is drawn and a phone loaded the widest file. The column is now 3:2 and at least as high as before. In Featured + Grid, from tablets up, the image still runs as high as the text beside it, up to 640 px. A 3:2 image looks as it did. The `presets/install` command, which you run [after updating the plugin](../getting-started/deploying.md#after-updating-the-plugin), brings the change to the copies of these presets you haven't edited.
- **Images in boxes with a minimum height load a file wide enough.** An image covering a box with a minimum height, or a grid box with an aspect ratio, could load a file too narrow for the screen. Its sizes now count both.
- **A carousel's hidden slides wait until they're about to show.** A hero carousel at the top of a page downloaded all its slides with the first, so on a slow phone the first slide took seconds longer to appear. Now only the first slide loads with the page, and each of the others loads just before the carousel shows it. If you print a carousel's images in a template of your own, see [the runtime's hooks](runtime.md#carousel-and-hero-carousel).
- **«Background media».** In the preset editor, a block's background layer, which draws its background image or video, was called «Background video».
- **Images in centred sections load the width of their column.** A section or grid centred with no width of its own left its images at the screen's width, so a card loaded the file a full-width image would. A blog card at 1280 px on a 2× screen now loads 1024 px instead of 2560. Where a column inside such a section is a fraction of its width, its images keep the screen's width, so no layout changes.

## 1.7.0 — 2026-12-11

Images stay sharp on every screen, and each loads only the width its place needs.

- **Sharper images.** Images are delivered as WebP at quality 95 for a photo and 98 for anything else, where Craft's default of 82 blurred the text of a screenshot. With Imagick, text and fine lines keep their colour. A full-width image is delivered up to 3840 px wide, enough for a 2× screen. The files weigh about twice what they did.
- **New names for the image sizes.** Craft makes each image's sizes again on its first request. The old files stay in each volume's transforms folder, in folders without the quality in their name, and you can delete them.
- **Each image loads the width its place needs.** A card, a column or a logo no longer loads the file a full-width image would. Its sizes are read from its preset: its width, its column, its container. The widths it's delivered at stop at the first one that fills it on a 2× screen, so the header's logo loads 480 px at most.
- **Background images load like any other image.** A block's background image that covers or fits its box once is now an image in the block's background layer. It loads the width the block needs, lazily below the page's first block, and first in the first block. On a preset whose block also has a gradient, the image now shows over it, as a video does. A background image position other than the centre, and a bordered block's corners, take effect after the site's next CSS build.
- **Field handles Craft 5.12.6 refuses.** Craft 5.12.6 reserves ten more handles, such as `select` and `from`. A Figma import and Structure mode now rename them, on every Craft 5, so a component made today keeps working when you update Craft.
- **Pressed buttons stay readable.** In the preset editor, a pill, a preview toolbar button or an «Activates on» choice you just pressed keeps its pressed look while the pointer stays on it.
- **Two new Twig functions** for a component template of your own: [`fl.imageSizes`](twig.md#fl-imagesizes-c-nodeid-asset-dims) and [`fl.drawsBackgroundImage`](twig.md#fl-drawsbackgroundimage-c-nodeid).

## 1.6.0 — 2026-12-10

A new site starts with the dev server ready, and its header is accessible before it has a logo.

- **`install/frontend` sets up the dev server.** In development the starter's Vite config uses the dev server while `VITE_DEV_SERVER` is true, and in a DDEV project the command also writes `.ddev/config.vite.yaml`, so the dev server starts with the project. The starter's `package.json` gains `build:deploy`, a build that needs no database, for a host that builds before it can reach one. On a site that already has these files, the command lists what each one lacks. See [Develop with the dev server](../getting-started/installation.md#develop-with-the-dev-server).
- **The header's home link has a name before the site has a logo.** With no logo in **Globals › Library · Company**, the link to the home page was empty, which screen readers announce as a bare link. It now shows the company's name, or until that is filled in the site's name. A template override of the header gets both as the `companyName` and `siteName` props.

## 1.5.0 — 2026-12-10

A page with looping videos loads faster and shows them sharp.

- **A loop downloads only when a visitor scrolls near it.** Before, every loop on a page and its poster downloaded with the page, seen or not. Now a loop loads as it comes within half a screen of the window, plays, and pauses out of view. A visitor who asks for reduced motion sees its poster and downloads no video until they press play.
- **A loop's poster is as sharp as its box needs.** In the page's first block the poster comes with the page, so the first screen shows it at once. Further down it loads with its loop, at the size the loop's box takes on that screen, where it used to be 1024 px wide. [Video](runtime.md#video) lists the two hooks that carry its sizes, `data-fl-video-poster` and `data-fl-video-ratio`.
- **A video with a poster has its size before it loads.** Craft records no width or height for an uploaded video, so its box grew once the file arrived. It now takes its poster's size from the start.

## 1.4.0 — 2026-12-07

You can now delete what an import brought from the Imports pages.

- **Delete an imported preset for good.** On a Figma file's page, each import's **…** menu deletes any of its presets but the default, and **Delete…** in its grid does the same. The import is built again without it, so importing the design again doesn't bring it back. See [Delete a preset of an import](../figma/updating.md#delete-a-preset-of-an-import).
- **Remove whole imports.** **Remove import…** in the same menu removes one, and **Remove imports…** at the top of the page removes every component imported from the file. Craft asks for your password first, and nothing is removed while content or another preset uses one of them: the dialog lists what does. See [Remove an import](../figma/updating.md#remove-an-import).

## 1.3.0 — 2026-12-06

Imported presets keep their place when a design changes, and the dev server keeps up with your work.

- **Standard names for imported presets.** An option of a component's `Style` property becomes its preset's name, so the design contract now lists the usual names, each the look it gives: Transparent or Solid, Light, Dark or Brand, Default or Featured, Compact or Spacious, Left, Centered or Right. The plan notes an option that is none of them, and the import goes on.
- **Renaming a style option in Figma keeps its preset.** The preset keeps its place and takes the new name, the default one included, so what uses it keeps it and no old preset is left behind. A name you gave a preset in the Control Panel stays.
- **A header laid over the first section imports as it scrolls.** When its `Scrolled` variant drops the space above the bar, the site moves the header up by that space once the page scrolls, so the bar shows at its scrolled height. Before, you had to set that move by hand.
- **The dev server, steadier:** no flash of unstyled page while it runs, presets that reach the site through git show once `craft up` applies them, and a preset that doesn't compile is named in a warning while the page still reloads.

## 1.2.0 — 2026-12-05

While you build a site, a value you save shows on it without a build.

- **No build while you develop.** With Vite's dev server running, saving a preset, the Brand or a page template exports them again for the site's CSS and reloads the page, so a value no preset used before shows at once. The front-end starter adds the plugin's `fieldsLibraryDev()` to `vite.config.js` and a `dev` script. [Develop with the dev server](../getting-started/installation.md#develop-with-the-dev-server) sets it up, DDEV's included. Production still builds with `npm run build`.
- **The `figma-verify` tool measures a header laid over the first section.** A header with `CMS: overlay` left the page's flow, so the tool found nothing to shoot and stopped; it now measures it as any component.
- **The `figma-prepare` skill learns how to move a header over the first section:** where the space above the bar goes, and what a Scrolled variant that sheds it needs on the site.

## 1.1.0 — 2026-12-05

Imports from Figma read more of a design, the editor finds a setting by its name, and reviews speak plainly. It requires Craft CMS 5.12.3 or later.

- **Search in the editor.** Type a setting's name, such as `padding` or `colour`, in **Search properties**, and the panel shows only the settings that match. [The editor](../presets/editor.md) explains it.
- **Headers from Figma that react to the page.** A header with a `Scroll` property stays at the top of the page and takes its Scrolled look once the page scrolls, and the line `CMS: hide-on-scroll` also hides it while the page scrolls down. The line `CMS: overlay` lays a header over the page's first section, such as a transparent bar over a hero. [How a design becomes a component](../figma/translation.md) explains both.
- **Every imported header is a nav.** Like the library's Nav, it can stick to the top, change once the page has scrolled and slide away while the page scrolls down, set in the preset editor whatever its design declares. [Make a nav stick, change and hide](../presets/editor.md#make-a-nav-stick-change-and-hide) shows how.
- **A group in Figma can be a link.** A frame with the prototype **On click → Open link**, such as a logo with its name or a card, becomes one link around its content, with a link field of its own.
- **Figma's Glass imports as its lit edge,** the thin white line it draws around a frosted surface. Its frost isn't drawn, since Figma doesn't give its settings.
- **Review problems in plain words.** Each problem of a review says what's wrong and what to do, with its code under **Details**, on the review page, in the copied report, for Claude Code and in the comment sent to Figma. [Review an import](../figma/reviewing.md) shows it.
- **Importing a set's buttons and links again keeps your edits.** A style you changed in the editor since its import is kept, with a warning, and the `--overwrite` option of `presets/import` replaces it anyway.
- **Craft CMS 5.12.3 or later.** Craft 5.11 couldn't be installed with the plugin anyway, since Composer blocks its Twig version for security advisories.
- **Fixes.**
  - The phone menu closes on Escape and gives the focus back to its button.
  - From Figma:
    - a video marked `#video` on a shape plays as a loop;
    - an image stretched across its frame spans it instead of overflowing the page;
    - a box keeps its rounded corners over its background image;
    - a header's second style draws only its own icons;
    - an icon-only link, such as GitHub's, no longer draws its hidden label.
  - A text style or a text mark at a weight outside 400–700, such as 200, loads that weight.
  - **Check automatically** waits for every image before it measures.
  - Claude Code's connector keeps working after the database restarts.
  - **Make a template from this page** leaves the page's disabled Sections and blocks out.

## 1.0.0 — 2026-12-01

The first public version.

- **A library of 24 components with 90 presets.** Editors add blocks such as a Hero, Features, Pricing or a Table of contents, and choose a preset for each, which decides its look. [The components](../components/overview.md) shows each one with its presets.
- **The preset editor.** Every value a component renders is editable, at five screen sizes, with hover and the other states, per-element visibility and a live preview, alone or with the page around it. [The editor](../presets/editor.md) explains it.
- **The Brand.** Colours, fonts, the type scale, spacing, corners, text marks and motions are set once and every preset reads them, and a contrast check flags texts below WCAG AA. [Colours](../brand/colours.md) starts the Brand section.
- **Page templates.** A template is a page of Sections and blocks, each on a preset, and a page can follow one, so its editors fill content while the template keeps its structure. [Page templates](../presets/templates.md) and [Linked pages](../presets/linked-pages.md) explain them.
- **Components of your own.** Build one in the editor, element by element, or in code, and customise a library component's template when a preset is not enough. [Build a component in the editor](../extending/structure-mode.md) starts there.
- **The Figma importer.** Claude Code imports a Figma component as a block with its fields and presets, checks it against the design and brings it to a review line. [Import from Figma](../figma/overview.md) explains it.
- **Motion and animations.** Elements can fade, rise or wiggle as they load, scroll into view or are hovered, and a block can show an animated scene from Claude Design. Strips, carousels, videos and scenes that keep moving have a pause control, and nothing moves for a visitor who asks for reduced motion. [Motion](../presets/motion.md) explains it.
- **Forms and SEO.** The Form block shows a Formie form in the Brand's look, and SEOmatic keeps every SEO feature. [Formie](../integrations/formie.md) and [SEOmatic](../integrations/seomatic.md) explain how they work together.
- **Accessibility.** Every shipped preset meets WCAG 2.2 AA as axe measures it, and tabs, accordions, carousels, popups and the menu follow the WAI-ARIA patterns.
- **Deploying.** Presets, templates and the Brand travel in Project Config with your deploys, and `craft up` upgrades stored data on every environment. [Deploying](../getting-started/deploying.md) explains it.
- **Backward compatibility and licensing.** Updates keep what your site builds on, as [Backward compatibility](compatibility.md) promises, and a production site without a valid licence keeps working while its design tools are read-only.
