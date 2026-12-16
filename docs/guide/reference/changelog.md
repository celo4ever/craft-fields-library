# Changelog

This page lists what each version of Fields Library brings. [Backward compatibility](compatibility.md) explains what a patch, a minor and a major version may change, so you know what an update can do before you run it.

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
