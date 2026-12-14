# Release Notes for Fields Library

> **Compatibility.** Fields Library follows Semantic Versioning: [Backward compatibility](docs/guide/reference/compatibility.md) says what each kind of version may change.

## Unreleased

### Added
- **The keyboard focus gets the hover's looks.** In the preset editor's **Focus** tab, **The item** styles an element while its card, or anything in the card, has the focus, and a button inside it can take another style preset there; in a button or link style, **The button** moves or colours the style's icon while the button has the keyboard focus. Each is the twin of the same choice under **Hover**, and a hover animation now plays on the keyboard focus too ([Hover](docs/guide/presets/hover.md#keyboard-focus)).
- **Every element a visitor can focus may draw a focus ring.** A button or a link of any block, a tab of the Tabs block and a table of contents link included, now takes **Focus** and **Pressed**, a popup takes **Focus** (Firefox lets the keyboard reach a popup that scrolls), and so do a tab panel and the comparison table's scroll area, which the keyboard reaches when they hold nothing focusable or scroll. A component's own node does the same when its manifest marks it `focusable`. Every element a visitor can focus takes **Outline style**, **Outline width**, **Outline offset** and **Outline colour**. **Outline offset**, until now **Outline inset**, also draws the outline outside the box with a gap, as a focus ring does.
- **Scale, rotation and movement on Focus and Pressed,** and Scale at **97 %**, so a button can shrink a little while it's pressed.
- **The Brand's timing.** The Brand's **Motion** tab opens with a **Timing** card: the durations **Fast**, **Base** and **Slow**, the curves **Ease out** and **Ease in and out**, and the list delays **Stagger** and **Stagger span**, written to your Brand CSS as `--fl-duration-fast` and the like. A preset's transition takes them as **Duration** › **Brand fast**, **Brand base** or **Brand slow** and **Easing** › **Brand ease out** or **Brand ease in and out**, and a motion can follow them too, so a change on the card reaches everything that follows it. The library's values are today's numbers, so nothing changes on a site until you change one ([Motion](docs/guide/brand/motion.md#timing)).
- **Transition › Only what changes.** It animates only the properties the element's states change, such as its colour or its scale, instead of all of them.
- **Stagger at 60 and 80 ms,** beside 50 to 300 ms.
- **`fields-library/brand/motion`** prints the Brand's timing, its motions and what each moving part does under reduced motion, as JSON, for a script that checks a site's motion ([`brand/motion`](docs/guide/reference/commands.md#brand-motion)).

### Changed
- **The default Brand sets its headings tighter, with a letter spacing for each size.** Display takes a line height of 1 and -0.025em, Heading 1 1.08 and -0.02em, Heading 2 1.1 and -0.015em, Heading 3 1.15 and -0.01em, and running text and captions keep 1.6 at no letter spacing; sizes, weights and colours are as they were. A site whose Brand was never saved takes them at its next build (`npm run build`). A saved Brand keeps its own values ([Typography](docs/guide/brand/typography.md)).
- **Every shipped element a visitor can focus shows one focus ring, with its hover look.** A visitor who moves through the page with the Tab key now sees a 2 px outline in the ground's accent ink, 2 px outside the element (inside it in a row that scrolls sideways, which would clip it), on every button, link, tab, tab panel, field and control of the shipped presets, and just inside the edge of a popup, which Firefox lets the keyboard reach when it scrolls, and of the comparison table's scroll area, together with the element's hover look; a card's hover look shows on the card's focus too. The carousel's arrows and dots, the pause controls and the FAQ's question drew a box-shadow ring, which a system's high-contrast mode removes, so they showed no focus there: they now draw the same outline. A button style also shrinks to 97 % while pressed. `presets/install` brings it to the shipped presets nobody has edited ([Hover](docs/guide/presets/hover.md#keyboard-focus)).
- **The shipped presets balance their headings.** A title's lines come out of even length, with no word alone on its last line (**Line balance** › **Balance**); a one-line title doesn't change, and a longer one never takes an extra line. `presets/install` brings it to the shipped presets nobody has edited.
- **The first state value you set starts a transition timed for its state.** A hover, focus or press look starts **Only what changes** at **Brand fast** with **Brand ease out**; a change of state, such as an active tab, an open panel or a stuck header, at **Brand base**; something that appears at **Brand slow**. Until now each started a transition of every property over 200 ms. A position, such as the first item, and an error start none, since they never animate. A Figma import times its states the same way, and keeps a prototype's own duration and easing ([Hover](docs/guide/presets/hover.md)).

### Fixed
- **A video player in a tab or a popup that opens later plays the file its box needs.** A player with renditions chose its file as the page started, when a player in a closed tab, accordion or popup measured nothing, so it played the narrowest rendition however wide it then showed. It now chooses the first time it comes near the viewport, shown ([Videos](docs/guide/reference/videos.md)).
- **A video player below the first block loads its poster as it comes into view.** Its poster downloaded with the page wherever the player was, as a loop's no longer does since 1.5.0. It is now in the page only in the first block, and elsewhere the runtime takes, as the player nears the viewport, the poster its box needs on that screen.

## 1.9.4 - 2026-12-14

### Changed
- **A visitor who asks for reduced motion sees a preset's changes at once.** A hover look, a panel that opens and the nav that hides as the page scrolls ran their preset's transition whatever the visitor's system asked. A preset's transitions and the hover animations now run only for visitors who don't ask for reduced motion (WCAG 2.3.3), as Appearing and Hide after already did ([Hover](docs/guide/presets/hover.md)). Build your site's CSS after updating (`npm run build`), as [After updating the plugin](docs/guide/getting-started/deploying.md#after-updating-the-plugin) says: the transitions' classes changed, so until that build no preset transition runs at all, and `css/verify` lists the classes the CSS lacks.

## 1.9.3 - 2026-12-13

### Changed
- **An import says how a Figma link keeps its underline.** Figma underlines a link as you make it, and the import refused that underline with `contract.text_run`, whose message said a text keeps links, so the way out was unclear. On your site a link in a text takes the text's look, with no line, so its underline is a text mark: the message now names it, a text style `Marks/Link` with Underline in the text's font ([Messages](docs/guide/figma/messages.md)).

### Fixed
- **A Figma icon from a team library imports with its drawing.** The importer drew every icon from its component, which for a library's icon lives in the library's file, so Figma returned no drawing and the build stopped, telling you to pull again, which never helped. It now draws such an icon from one of its instances in your file, choosing one drawn as its component draws it, and `contract.icon` says when every instance is hidden or none is drawn that way. An icon declared with `role: icon` in an import's `overrides.json` now gets its drawing too ([Messages](docs/guide/figma/messages.md)).
- **A Figma webhook whose check fails for a moment is retried.** The site answers Figma before it checks the file, so Figma never sends the event again, and a check that failed (Figma's rate limit, an error on Figma's side, no answer) left the import line behind until the next edit or a **Check Figma** by hand. It now tries again 1, 5 and 30 minutes later through Craft's queue, or after the wait Figma asks for. A refusal, such as an expired token, is logged and not retried ([Reviewing imports](docs/guide/figma/reviewing.md)).

## 1.9.2 - 2026-12-13

### Fixed
- **A Figma import keeps a fixed height inside a column.** A layer of fixed height inside a vertical auto layout, such as a screenshot in a device frame, could shrink on the page where its column has a set height, since CSS shrinks what Figma never does: Area's iPad screen drew 409 px high where Figma has 453. It now keeps its height, as a child of fixed or hugging width already did in a row. A component imported or built again from this version gets it ([How the importer translates](docs/guide/figma/translation.md)).
- **A second component set with the same name in one Figma file is refused, whatever its styles.** `figma/styles` refused a set named like one it had already imported from the same file only when the two shared a style option. One whose options all differed dropped the first set's styles from `map.json`. It now refuses it in every case, and an import refuses a button or link instance of another set with the imported set's name, which it would have drawn with the imported set's style ([Messages](docs/guide/figma/messages.md)).
- **`skills/install` updates the skills your project never changed.** Run again after a plugin update, it kept every skill file that differed from the plugin's, so an update reached a project only with `--force`, which also replaced the files the project had changed. It now tells them apart: a file that is a version the plugin shipped takes the new one, and a file your project changed is kept, which `--dry-run` lists. Nothing is written in your project to know it, so a project that installed the skills with an earlier version gets this too ([`skills/install`](docs/guide/reference/commands.md#skills-install)).
- **A motion that plays When in view waits for the visitor, even on a slow connection.** The stylesheet holds it at its first keyframe only once the page's script has run. When the script arrived late, a motion below the fold had already played through before anyone scrolled to it. The script now takes such a motion back to its start, so it plays as it scrolls into view.
- **`figma/doctor` says when Verify can't measure.** Its Verify line read `ok` without Playwright, and only Verify itself said it rendered but did not measure. It now warns when the site's `node_modules` lacks `@playwright/test`, with the two commands that add it and where each runs ([Importing by hand](docs/guide/figma/by-hand.md)).
- **The `figma-import` skill works in a project without git.** It names the files to copy aside with the database backup, since there is no branch to go back to, and where Playwright and its browser are installed in a DDEV project.

## 1.9.1 - 2026-12-12

### Changed
- **`figma/demo` fills its page with the design's own images.** Its images were the import's preview copies, at most 1440 px wide and compressed, so a full-width image looked soft on a 2× screen. They are now the images as Figma gives them, from the import's last pull; where that pull isn't on the machine, or the design was pulled again without building it, the command says so and uses the preview copies. Running it again now puts each image in place of the one it uploaded before, where it used to keep the first ([Console commands](docs/guide/reference/commands.md#figma-demo)).

## 1.9.0 - 2026-12-12

### Added
- **Videos in the size and codec each screen needs.** A video can have renditions beside it, files in its folder named `<name>.<av1|h264>-<width>.mp4`, such as `reel.h264-1440.mp4` beside `reel.mp4`. The page lists the video and its renditions as its sources, the runtime hook `data-fl-video-sources`, and the runtime plays the narrowest one at least as wide as the video is drawn at the screen's density, up to 2: in AV1 where the device decodes it in hardware, which `navigator.mediaCapabilities` reports as power-efficient, else in H.264. A phone no longer downloads the file a 2× laptop needs. A rendition counts only when its file starts at once (its header before its media) and holds the codec its name says. A video with no renditions plays its one file, as before ([Videos sharp on every screen](docs/guide/reference/videos.md)).
- **`fields-library/media/check`** lists each video with its renditions and reports every file Craft cannot read and every rendition that breaks the naming contract: one with no video beside it, a file that is not an MP4 or does not start at once, another codec or width than its name says, or another length or shape than its video's. It exits with an error when it finds one ([Console commands](docs/guide/reference/commands.md)).

### Changed
- **A video's `width` and `height` come from its file.** Craft records no size for an uploaded video, so a video took its poster's. An MP4 whose header comes first now gives its own, read once and cached until the file changes, so its box has its size before anything loads, and the right shape where its poster has another.

## 1.8.0 - 2026-12-11

### Changed
- **Split Showcase and Featured + Grid frame their image at 3:2.** Their image column took the height of the file it showed, so no image size could be worked out for it and a phone loaded the widest file: 3000 px for an image drawn 1440 px wide at 3x. The column is now 3:2, at least as high as before (20rem on Split Showcase, 300 px on Featured + Grid's phones); from md, Featured + Grid's image still runs as high as the text beside it, up to 640 px. A 3:2 image looks as it did. `presets/install` brings the change to the copies of these presets nobody has edited.
- **The editor calls a block's background layer «Background media».** It draws the block's background image or video; it was named «Background video».
- **An image in a centred section loads the width its place needs.** A section or grid centred with no width of its own, as most shipped presets' are, left its images at the screen's width, so a card loaded the file a full-width image would. Such a box is now read as at most its column and its max width, the Brand's content width included: a Blog cards image at 1280 px on a 2× screen loads 1024 px instead of 2560, and the images of Content, CTA, Entries, Features, Tabs and Timeline load the width of their column. Where a width inside such a box is a fraction of it, as a column half its width, those images keep the screen's width, so no layout changes.

### Fixed
- **An image loads a file wide enough for its box when the box has a minimum height, or an aspect ratio in a grid.** The image's `sizes` left a box's minimum height out, and took a grid box with an aspect ratio as stretched to its cell, where CSS aligns it to the start: where the box came out taller or wider than that, the image was drawn wider than its `sizes` said and could load a file too narrow for the screen. No shipped preset had such a box; a site's own preset could.
- **A carousel's hidden slides no longer download with the page.** In the page's first block every image loaded at once, so a hero carousel's slides all downloaded with the first one, the page's largest paint: on a slow phone, nine slides painted the first after 17.6 seconds. Each slide's image after the first now carries its `src` and `srcset` as the runtime hooks `data-fl-carousel-src` and `data-fl-carousel-srcset`, and the runtime loads it as the carousel is about to show it: the slides in view at once, once the carousel is within half a screen of the window, and the slides beside them once those have loaded. A template of the site's own that prints a carousel's images keeps loading them all.

## 1.7.0 - 2026-12-11

### Added
- **`fl.imageSizes()` and `fl.drawsBackgroundImage()`** in component templates: the `sizes` of an `<img>` and the widest it is drawn at, read from its preset, and whether a block's background layer draws the block's background image as an `<img>`. The image and background fragments use them, and a template of a site's own can too ([Twig](docs/guide/reference/twig.md)).

### Changed
- **Images keep their detail on every screen.** Each image is delivered as WebP at quality 95 when its file is a JPEG, a photo, and at 98 otherwise, where Craft's default is 82: in a screenshot, quality 82 visibly blurred the text. With Imagick, Craft's usual image driver, the WebP keeps the colour of text and fine lines (libwebp's sharp YUV). The quality was measured to keep every image of a 14-image test set indistinguishable from the original when the two are flipped in place. Images are delivered up to 3840 px wide, as wide as a full-width image on a 2× screen, where they stopped at 2560, and an image only slightly wider than a size is delivered at its own width instead. The files weigh about twice what they did at quality 82.
- **Each image transform has a new name.** Craft makes every width again on its first request. The files of the old ones stay in each volume's transforms folder, in folders without the quality in their name, such as `_1440xAUTO_crop_center-center_none`, and can be deleted.
- **Each image loads the width its place needs.** An image's `sizes` was the screen's whole width, so a card, a column or a logo loaded the file a full-width image would. It is now the widest the image is drawn at on each breakpoint, read from its preset (its width, its column, its container), and the widths it is delivered at stop at the first that fills that on a 2× screen: the header's logo loads 480 px at most. Where a preset leaves a width to its content, as a section centred with no width of its own does, the image keeps the screen's width, so no layout changes, and so does an image that covers a box whose height its content sets, so it is never blurred.
- **A block's background image loads the width its place needs.** An entry's background image on a Section, a Hero, a CTA or Content was a CSS background: one file, the widest, downloaded with the page wherever the block sat. Where the block draws it once over its box (its **Image size** `cover` or `contain`, with no repeat), it is now an image in the block's background layer, where a background video plays: it takes a srcset and the sizes of its box, loads lazily below the page's first block, and in the first block is fetched first, as the page's largest image. Its size, position and corners stay the block's, and on a preset whose block also has a gradient of its own the image now shows over it, as a video does, where the gradient hid it. A repeating or `auto`-sized background, a preset's own background image and its hover image stay CSS backgrounds, and so does the entry's image in a template or background fragment the site overrides. The image's position, and its corners under a border, are classes the site's CSS gets on its next build: until then a position other than the centre draws it centred, and a bordered block's corners draw as before.

### Fixed
- **A field never takes a handle Craft 5.12.6 reserves.** Craft 5.12.6 reserves `from`, `groupBy`, `having`, `indexBy`, `join`, `params`, `select`, `selectOption`, `union` and `withQueries`, so it refuses a field with one of those handles. A Figma import and Structure mode now rename them as they do Craft's other reserved handles (an element called «Select» becomes `selectField`), on every Craft 5, so a component made on an earlier Craft keeps working when the site updates.
- **A pressed button in the editor keeps its look under the pointer.** A pill, a preview toolbar button or an «Activates on» choice just pressed took the hover's light background, or its grey text, while the pointer stayed on it, so a pressed pill's white label could not be read until the pointer left.

## 1.6.0 - 2026-12-10

### Added
- **`install/frontend` sets up the dev server and a build without a database.** The starter's `config/vite.php` and `vite.config.js` use Vite's dev server in development while `VITE_DEV_SERVER` is true, on the port of the page's scheme under DDEV, and in a DDEV project the command also writes `.ddev/config.vite.yaml`, which starts the dev server with the project and turns it on. The starter's `package.json` gains `build:deploy`, which runs Vite alone on the committed files for a host that builds before the database can be reached. On a site that already has these files, the command lists what each one lacks.
- **The header's `companyName` and `siteName` props**, the text of its home link where the site has no logo. A template override of the header can print them.

### Fixed
- **The header's home link has a name before the site has a logo.** With no logo in **Globals › Library · Company**, the library's header left its link to the home page empty, which screen readers announce as a bare link and accessibility checkers report on every page (WCAG 2.4.4). It now shows the company's name, as the footer's copyright does, or, until that is filled in, the site's name from Craft's sites settings. A site with a logo sees no change.

## 1.5.0 - 2026-12-10

### Added
- **Two runtime hooks for a loop's poster.** `data-fl-video-poster` lists the poster's sizes, as a `srcset` does, and `data-fl-video-ratio` gives the poster's ratio, so the runtime picks the poster a loop's box needs on each screen. The video fragment prints them, so a site's own template that includes it gets them with no change.

### Fixed
- **A looping video downloads only when a visitor scrolls near it.** A loop used to start downloading with the page, every loop on it whether or not anyone scrolled to it, since a video that plays by itself ignores how it was asked to preload. Now the runtime loads a loop as it comes within half a screen of the viewport, plays it, and pauses it out of view. A loop's poster is in the page only in the first block; elsewhere it downloads with its loop, at the size the loop's box needs on that screen, where it was always 1024 px wide, and the first block's gives way to that one wherever it stays on screen (under reduced motion, or where the browser does not play the loop). A visitor who asks for reduced motion sees the poster and downloads no video until playing it; a loop with no poster shows its first frame instead, for which Firefox and Safari download its file. A site's own template that includes the video fragment needs no change.
- **A video with a poster has its size before it loads.** Craft records no width or height for an uploaded video, so a video's box measured 300 × 150 px until its file or poster arrived, and then grew. It now takes its poster's size, the poster being its frame.

## 1.4.0 - 2026-12-07

### Added
- **Delete an imported preset, or remove whole imports, from the Imports pages.** On a Figma file's page, each import's actions menu deletes one of its presets but the default, and removes the import; «Remove imports…» removes every component imported from the file. A deleted imported preset leaves its import for good (`overrides.json` drops it and the import is built again), so a later import no longer brings it back, and the presets grid's Delete… does the same for an imported preset. A removal runs what `figma/remove` runs, asks for the password first, and removes nothing while content or another preset uses one of the imports, listing what uses it.

## 1.3.0 - 2026-12-06

### Added
- **Standard names for an imported component's style options.** The design contract lists the usual names for a style option, each the look its preset gives (Transparent and Solid, Light, Dark and Brand, Default and Featured, Compact and Spacious, Left, Centered and Right). The plan notes an option that is none of them (`contract.style_name`, a note that does not stop the import), since the option becomes its preset's name in the Control Panel.
- **A Figma header that sheds the space above its bar once scrolled imports as it scrolls.** When a header's Scrolled variant has a smaller top padding than its Top one, as a header laid over the first section draws the space above its bar, the import moves the header up by the difference once the page has scrolled, so the bar shows at its Scrolled height. Until now the padding stayed as at the top, with a warning. Any other padding change once scrolled is the warning `translate.scroll.padding`.

### Fixed
- **Renaming a style option in Figma keeps its preset.** A re-import used to build a new preset for the renamed option and leave the old one stored, so presets piled up and what used the old one stopped following Figma. Now the preset keeps its uid and takes the new name, and the default preset's new name reaches the Control Panel too. A name the site gave the preset in the Control Panel stays.
- **No flash of unstyled page while the dev server runs.** The front-end starter's layout loads the stylesheet from the dev server before its script, whose CSS arrives only once it runs; the installation guide shows the line for an existing layout.
- **The dev server reloads when some presets do not compile.** `css/export` writes the site's CSS sources and exits with an error when a preset does not compile, such as one using a token the Brand lacks. `fieldsLibraryDev()` reported the whole export as failed and kept the old CSS; it now reloads the page and names those presets in a warning.
- **Presets from git reach the site's CSS while the dev server runs.** `fieldsLibraryDev()` also exports once `craft up` applies a change that came through git (a pull, a checkout), which it used to export before the change reached the database.

## 1.2.0 - 2026-12-05

### Added
- **A saved value shows on the site without a build while you develop.** The Vite helper `fieldsLibraryDev()`, which the front-end starter adds to `vite.config.js`, exports the presets, the Brand and the page templates again whenever they change, so with the dev server running (`npm run dev`) a value saved in the editor reaches the site's CSS and the page reloads by itself. The installation guide's «Develop with the dev server» sets it up, DDEV's included; production still builds with `npm run build`.

### Changed
- **The `figma-prepare` skill learns how to move a header over the first section.** The space above the bar goes into the header's top padding, the page composition's header to the page's top, a menu panel under the bar to the header's new bottom, and a Scrolled variant that keeps the bar without that space is drawn on the site by a Move Y in its Scrolled look.

### Fixed
- **`figma-verify` measures a header laid over the first section.** A header that leaves the page's flow (`CMS: overlay`, fixed or absolute) rendered in a box of no height, so Verify found nothing to shoot and stopped; it now shoots and measures the header as it does any component.

## 1.1.0 - 2026-12-05

### Added
- **An imported header is a nav, wherever it comes from.** Every imported global with a `#nav` or `#header` mark has the library nav's scroll behaviours: the **Scrolled after** and **Hide on scroll after** options and the **Scrolled** and **Hidden on scroll** looks in the editor, so it can stick, change and slide away as the page scrolls without its design declaring a `Scroll` property. The guide's «Make a nav stick, change and hide» shows how.
- **A Figma header can lie over the first section.** The line `CMS: overlay` in a header's set description, or in one variant's for that style alone, imports the header out of the page's flow, at the top of the page and above it, as a transparent header over a hero needs. With a `Scroll` property it stays at the top as the page scrolls. The design contract's rule C21 describes it.
- **A group in Figma can be a link.** A frame with the prototype **On click → Open link**, such as a logo made of a mark and a name or a card, imports as one link around its content, with a link field of its own that each list item fills apart. The design contract's rule C20 and the error `contract.link` (a link around a button or another link) describe it. A button's **Open link** URL becomes its preview.
- **Figma's Glass imports as its lit edge.** A layer with Glass draws a thin white inner edge, brightest at the top left, the look measured nearest to Glass's own render, with the note `translate.effect.glass`; its frost and refraction, which Figma's REST API does not give, are not drawn. Until now the import left Glass out.
- **A search box in the preset editor's panel.** Type a setting's name, such as `padding` or `colour`, and the panel shows only the settings that match, each in its section and open.
- **Imported headers that react to scroll.** A Figma header with a `Scroll` property (`Top`, `Scrolled`) imports as a header that stays at the top of the page and takes its Scrolled look once the page has scrolled; the line `CMS: hide-on-scroll` also hides it while the page scrolls down. Both distances are options of each preset, as on the library's Nav. The design contract's rule C19 and step S12 say how to declare it.

### Changed
- **Craft CMS 5.12.3 or later is required.** Craft 5.11 could not be installed with the plugin anyway: Composer blocks its Twig version for security advisories.
- **The `figma-prepare` skill learns five lessons from a real landing.** It surveys the whole page around the frame it is given; declares what the importer cannot draw (such as a noise effect) as the nearest look it can, measured against Figma's render, instead of dropping it; gives a card's background image to the card's own frame; binds every padding to its exact value; and knows two Figma behaviours of frames with no fill and of bound paints in instances. Run `fields-library/skills/install` again to update a project's copy.
- **Review problems read in plain words.** Each problem of an import's review leads with what's wrong and what to do, in the user guide's words for its code, then where it is. Its code and the importer's own message wait under **Details**. The copied report, Claude Code's review and the comment sent to Figma lead with the same words.

### Fixed
- **Claude Code's connection to the import reviews survives a database restart.** The `fields-library/mcp` server checks its database connection before each request and opens it again when the database dropped it, as a restored snapshot does, instead of answering every later call with an error.
- **An import's check no longer reads a false difference from an image still loading.** `figma-verify` and «Check automatically» wait until every image, a lazy one included, is loaded and decoded before they shoot.
- **A text style at a weight outside 400–700 loads its weight.** A Google font drawn at 200 or 900 by a text style or a text mark now loads that weight, in a request of its own, instead of drawing at the nearest one.
- **An icon-only link or button style from Figma, such as a GitHub link, no longer draws its hidden label.** A «Label» the set hides is drawn at size 0 with no gap, so the link keeps its name for screen readers.
- **Importing a Figma set's button or link styles again keeps your changes.** A style you changed in the editor since its import is skipped, with a warning, instead of being reset; `presets/import --overwrite` replaces it anyway.
- **An imported component's other styles keep their icons' drawings.** A header's second style (such as a solid bar) drew both its menu icons at once, since its preset lacked the drawings' elements.
- **An imported video marked `#video` on a shape plays as a loop,** with its pause control, as one on a frame does; it played as a player with native controls.
- **An imported image stretched across its frame no longer draws at its own size.** It spans its parent, so the page no longer scrolls sideways; insets the design gave it are reported (`translate.image.stretch`), with the fix in Figma.
- **An imported box with a background image keeps its rounded corners.** The image now follows the box's radius, as Figma draws it, instead of covering the corners square.
- **The phone menu closes on Escape.** The Nav's phone menu and its dropdowns, and an imported header's menu, close on Escape and give the focus back to their button, as a disclosure should.
- «Make a template from this page» leaves the page's disabled Sections and blocks out of the template. A page that has some is left free, with a notice, since a page that follows a template holds exactly its Sections and blocks.

## 1.0.0 - 2026-12-01

The first public version.

### Added
- **A library of 24 components with 90 presets:** Hero, Hero carousel, CTA, Columns, Content, Entries, Features, Carousel, FAQs, Brands, Testimonials, Form, Tabs, Pricing, Timeline, Countdown and Table of contents; the Section, which also opens as a popup; the Nav and the Footer; and the button, link, testimonial card and rich text styles. Editors add blocks and choose a preset for each; the preset decides the look.
- **The preset editor:** every value a component renders is editable, at five screen sizes, with hover and the other states (focus, active, open, stuck, even item, after the first…), per-element visibility, HTML tags, undo and redo, and a live preview, alone or in context on a page.
- **The Brand:** colours with generated scales, fonts with metric-matched fallbacks, the type scale, spacing, corners, text marks and 17 motions, written to CSS variables every preset reads; Brand files export and import a whole Brand, and a contrast check flags texts below WCAG AA.
- **Page templates:** a page made of Sections and blocks, each on a preset. A page can follow a template, so its editors fill content while the template keeps its structure, and a template's changes reach the pages that follow it, on save and on deploy.
- **Components of your own:** build one in the editor with Structure mode, or in code with `fields-library/components/create`; customise a library component by wrapping, ejecting or forking its template.
- **The Figma importer:** Claude Code imports a Figma component as a Craft block with its fields and presets, checks it against the design and brings it to a review line, where problems go back to Figma or the preset editor.
- **Motion and animations:** elements fade, rise or wiggle as they load, scroll into view or are hovered, and a block can show an animated scene pasted from Claude Design; the strips, carousels, videos and scenes that keep moving have a pause control, and nothing moves for a visitor who asks for reduced motion.
- **Forms through Formie,** shown by the Form block and the newsletter footer in the Brand's look, and compatibility with SEOmatic, which keeps every SEO feature.
- **Accessibility:** every shipped preset meets WCAG 2.2 AA as axe measures it, and the tabs, accordion, carousel, popup and menu follow the WAI-ARIA patterns.
- **Deploying through Project Config:** presets, templates and the Brand travel with your deploys, the design tools are read-only where admin changes are off, and `craft up` upgrades stored data on every environment.
- **A backward compatibility promise** for the Twig functions, commands, settings, file formats, front-end runtime and Brand CSS a site builds on.
- **Licensing:** free to try in development; on a production domain without a valid licence, the design tools are read-only while the site and its content keep working.
