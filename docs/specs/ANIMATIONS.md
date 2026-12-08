# Animations (plan and record, 2026-11-26)

## Why

The owner asked (2026-11-26) to paste an animated scene made in Claude Design into a card or a box of a block, to show
how something works: the study artifact's palette of chips that light up one by one (`.viz .pal .pchip`) was the
example. That is a closed piece, HTML and its CSS, drawn inside its own box. It is not a motion of the block's own
elements, which the Brand's motions cover (`MOTION.md`).

The owner decided:
- **Where it lives:** it is the content of each block, pasted in the entry as an image is chosen, so each card may
  have its own; the preset decides where it goes and how big.
- **Its colours:** each colour of the scene, a CSS variable such as `--struct`, is shown with its value at paste, and
  the person chooses a Brand colour for it or keeps it as it came.

The demo artifact the owner approved the plan on: `4YVXKmvBgK1wQtdXn27dZd`.

## Contract (normative)

What a scene is, which the guide's request to Claude Design asks for word for word, the field checks, and the
corpus and the bench measure (below). The source declares; the plugin translates and says what it left out.

A scene is:
- **HTML boxes and text, inline SVG, or both,** with one or more `<style>`:
  - HTML: `div`, `span`, `p`, `b`, `strong`, `i`, `em`, `small`, `code`, `kbd`, lists, `h2`–`h6`, `br`, `hr`; a page's
    other containers become boxes and its inline elements text.
  - SVG: the elements and attributes of the allowlist Craft applies to uploaded SVGs (enshrined/svg-sanitize), but:
    - a link (its drawing kept), an image, a font, a style element (its CSS read with the scene's) and SVG's own
      animations;
    - copies, `use` and `marker` (and the `marker-*` attributes and properties), whose copies of copies multiply what
      a browser draws: a scene draws each shape itself;
    - a focus stop or a role (`tabindex`, `role`), since the capsule is decorative, and a namespaced attribute but
      `xlink:href`.

    Added: `clipPathUnits`, `primitiveUnits`, `transform-origin` and `transform-box`, standard attributes the list
    lacks.
  - On any element: `class`, `id` (one word that starts with a letter), `aria-hidden="true"`, a `style`.
- **Animated with CSS** `@keyframes` and transitions, not SVG animations (`animate`, `set`) and not script, so the
  capsule's pause control and reduced motion stop it.
- **Coloured through CSS variables on `:root`,** so the Brand can stand in for them; a scene that sets its colours
  directly is drawn, and the field says the Brand cannot stand in.
- **Self-contained:** no script, event attribute, frame, image, media, form, font, link to load or page tag; its
  references (`href`, `url()` in an attribute or the CSS) reach only an id of its own.
- **Its CSS:** rules, `@keyframes`, `@media`, `@supports`, `@container` and `@layer`, three deep at most, a selector or
  a condition with parentheses and brackets eight deep at most; no `:host` rule; no `!important` in a style attribute;
  no animation on a part the pause cannot reach (any pseudo-element but `::before` and `::after`, such as `::marker`
  or `::first-letter`), whose other declarations stay.
- **At most 64 KB** as the plugin writes it back (compact: a rule a line, no indentation); a paste may hold 128 KB,
  the CSS of other scenes and comments included.

**The report:** the field lists each breach in a sentence, by a stable code (`Snippet::ISSUES`), in this order:

| Code | What was left out |
|---|---|
| `script` | scripts, and CSS that runs code (`expression()`, `behavior`) |
| `event` | event attributes (`onclick`…) |
| `frame` | frames and embedded objects |
| `media` | images, video, audio, canvases |
| `form` | form fields |
| `link` | links: their text or drawing is kept |
| `external` | anything loaded from outside: `<link>`, `url()`, `@import`, `@font-face`, `href` to another file |
| `page` | page tags (`meta`, `base`) |
| `at-rule` | other at-rules, and a layer that would join the capsule's |
| `host` | a rule on the scene's box (`:host`) |
| `important` | `!important` in a style attribute |
| `nesting` | blocks nested more than three deep, selectors and conditions more than eight |
| `smil` | SVG animations |
| `reuse` | SVG copies: `use`, `marker` and the references to markers |
| `part-motion` | an animation on a part the pause cannot reach (`::marker`, `::first-letter`…) |
| `font` | SVG fonts |
| `unknown` | any other element |
| `unused` | CSS the scene does not use (information) |
| `dark-theme` | the dark theme: the site is light (information) |

Beside them: «too long» with the sizes, and «no colours» when the scene lists no colour variable.

## Design

### The sanitizer (`animation\Snippet`)

A snippet is HTML and its `<style>`, as Claude Design gives a standalone illustration. One reader, on the server, reads
it and writes it back; nothing is copied. The field, the API's preview and the renderer share it.

- **HTML:** PHP's HTML5 parser (`Dom\HTMLDocument`), walked with an allowlist.
  - Kept: what the contract lists, HTML boxes and text and SVG from Craft's allowlist (`AllowedTags`,
    `AllowedAttributes`, read once), each name from the lists and each value escaped as the walker writes it.
  - A page's other containers (`section`, `article`, `figure`, `h1`…) become boxes and its inline elements (`a`,
    `button`, `label`…) text; an SVG link's drawing is kept without the link.
  - Gone with their content: scripts, frames, objects, images, media, canvases, forms and their fields, page tags,
    templates and anything not in the lists; every `on*` attribute; an SVG `href` that is not `#id`, and any value with
    a `url()` to anything but `#id`, or `javascript:`.
- **CSS:** read rule by rule.
  - Kept: rules whose selector a block cannot leave, `@keyframes` (prefixed too), `@media`, `@supports`, `@container`
    and `@layer`, nested three deep at most (deeper ones go whole, so reading stays linear in the paste).
  - Gone: `@import`, `@font-face`, every other at-rule, every `url()` but `url(#id)`, `src()`, `image()`,
    `image-set()` and `element()`, `expression()`, `behavior` and `-moz-binding`, and any value with a brace, `<`, `@`,
    `!` (but a closing `!important`), an escape, a comment or `javascript:`; the sheet ends where a comment never
    closes, as a browser reads it.
  - The page's `:root`, `html` and `body` become the scene's root, `.fl-scene`, a box the capsule draws the scene's HTML
    in (`Snippet::sceneHtml()`), and the dark theme goes (`prefers-color-scheme: dark` and `data-theme` rules): the
    site is light.
  - **The scene reaches no further than its root:** a selector that names the capsule's `:host` goes, so the scene
    cannot undo the capsule's containment. The capsule's own rules sit in a cascade layer the sheet declares first
    (`@layer fl-capsule`): an `!important` of an earlier layer outranks every `!important` after it, the scene's own
    included, whatever its specificity, so a scene keeps its `!important` (the study's browser scene times its URLs
    with them) and still cannot undo the pause. A style attribute's `!important` comes before any layer in the
    cascade, so it goes; and a scene's `@layer` named `fl-…` goes, since it would join the capsule's.
  - The written CSS holds no `<`, so it cannot close the `<style>` it is printed in; the HTML is the writer's own,
    escaped, so it cannot close the `<template>`.
- **Only what the scene uses** (owner, 2026-11-26, after a paste of a larger scene said it was too long): Claude
  Design exports a page's whole style sheet with each scene, so the sanitizer keeps a rule only when the subject of one
  of its selectors, the compound it styles, matches an element of the scene (`Dom\HTMLDocument::querySelector()` on
  the scene in its root), its parts, states and functional pseudo-classes taken away first (`::before`, `:hover`,
  `:is(…)`…, which static markup cannot show or a linear test cannot read), and keeps one it cannot test. Only the
  subject is tested, which costs one pass over the scene, where a whole selector's combinators make the DOM backtrack
  (the second security review, below); it keeps a few rules more (Grow's golden 1.4 KB more). A stored scene is read
  back without trimming it again; an at-rule block that keeps nothing goes, and a `@keyframes` stays only while a kept rule or a
  style attribute names it in an `animation`. The removed list then says «unused CSS». Measured on the study artifact:
  its palette scene pasted with the page's whole style sheet, 42.5 KB, keeps 3.8 KB (10 ms); the whole page, 74.8 KB,
  keeps 56.6 KB, where it was over the limit before.
- **Colours:** the colour variables of the top-level rules of the scene's root, in order, each with its first value.
- **Size:** a paste may hold 128 KB; what it keeps, 64 KB (`MAX_BYTES`), so a stored value always reads back. Over
  either, it keeps nothing and says which and how big (`tooLong: {what, bytes, limit}`), which the input shows in KB:
  «Once cleaned, the scene is 69 KB; an animation keeps up to 64 KB.» The limits stay: each scene is written whole into
  the page it shows on.
- **The value:** `{schema: 'fields-library-animation@1', html, css, colors: [{var, value, brand}], label}`.

### The field (`fields\AnimationField`, kit `fl_animation`)

- **Its value** is only ever what the sanitizer writes: `normalizeValue()` reads it again on every load and save, from
  what the input posts (`{paste, label, colors: {var: slug}}`) or from storage.
- **Its input**, the editor build's `animation` entry:
  - the paste box;
  - the scene's preview in a shadow root, as `POST fields-library/api/animation/parse` reads it, a chosen colour by the
    Brand colour's value (the CP holds no Brand variables);
  - what the sanitizer left out;
  - a row per colour: its swatch, its variable, the Brand's colours in the plugin's select (`animation\BrandColors`:
    each active stop under its group, the named colours, white and black), or **Keep its colour**;
  - **Description**, for screen readers; empty, the scene is decorative;
  - **Remove**.

  It posts under the names Craft gave the fallback's fields, the paste box and the description, which it hides and
  disables. Without the editor build those two are the input.
- **The API** reads and writes nothing else, so any CP user who edits content may call it, logged in and with Craft's
  CSRF token.

### Where it draws (the image slots)

- **The slots:** the image fragment's `animation: true`, on the image of Hero, Content and CTA, Features' showcase and
  its items, and Tabs' and Timeline's media. It adds:
  - `<slot>.animation`, the capsule, which fills the slot's box (block, full size, the box's corners);
  - the `marqueeControl` fragment's nodes under it, `<slot>.animation.pause` and its icons, at the box's bottom-right
    corner, which a preset styles (P15).

  The box takes `position: relative` to place the control, as a video slot does.
- **The props:** one of type `animation` per slot (`visualAnimation`, `showcaseAnimation`, `items.animation`,
  `tabs.animation`, `events.animation`), from `fl_animation`, read by `render\views\AnimationView`. A scene is a
  block's content, which no preset previews: in the editor's preview the slot shows its sample, and an animation prop
  needs no placeholder. It declares no `node`: its value comes with the block, so reading it costs no query.
- **The markup:** the slot's box holds the capsule, `<div data-fl-animation>` with `<template shadowrootmode="open">`,
  its `<style>` and HTML, and the pause control. The shadow root keeps the scene's CSS in and the page's out, and the
  Brand's variables reach inside because custom properties inherit. With a description the capsule is `role="img"`
  named by it, else `aria-hidden`.
- **The capsule's own rules** (`Snippet::CAPSULE_CSS`), before the scene's: `contain: layout paint`, so nothing it
  draws escapes its box, a fixed element included; every animation paused while it is `paused`; and paused under
  `prefers-reduced-motion: reduce` until it is `playing`. Then the scene's CSS, then a rule on `.fl-scene` giving each
  colour the Brand stands in for its Brand variable. The scene cannot style the host, so these hold.
- **Its place in the box:** the capsule fills the slot's box and centres the scene down it (a column, centred), so a
  scene shorter than the box sits in its middle; both are its node's values.
- **Its size is the slot's** (2026-11-26, after the owner's review): Feature Grid and Feature Row draw a card's image
  as an icon (56 and 48 px), where a scene cannot be read, so Features ships **Illustrated Cards**: two columns from
  `md`, each card's picture across it on a 16:9 stage (`ink-surface`, the Brand's `md` radius, `contain`), the text
  and button to its left. The fixture's scene cards use it.

### The runtime (`resources/runtime/animation.js`, `HOOKS.md` §20)

- It attaches the capsule where a page was inserted without the HTML parser (the editor's server renders), whose
  declarative template stays a template.
- It shows the pause control, pressed under reduced motion, and marks the capsule `playing` or `paused`; a click or a
  key flips it, and starting again keeps the visitor's choice.
- Without the runtime a scene plays, but for a visitor who asks for less motion, and its control stays hidden.

### When a scene plays (2026-11-29)

The owner asked for scenes that play on hover, set in the preset editor, for the release.

- **The style group `sceneTrigger`** («Animation plays», section Motion, not responsive, no states) is offered on the
  capsule `{slot}.animation` alone (`ImageFragment` adds it to its controls), so on every animation slot, the library's
  and an import's.
  - **Unset:** the scene always plays, as before.
  - **`hover`** («On hover»): while the pointer is on the scene.
  - **`item`** («On its item's hover»): while the pointer or the focus is on the card that holds it. Where the scene
    sits in no item, it plays on its own hover.
- **Its classes are markers.** `fl-scene-on-hover` and `fl-scene-on-item-hover` have no rule (`CssVerifier::MARKERS`).
  `fl.attrs` writes the hooks the runtime reads from the value, as it does for a motion played When in view:
  - `data-fl-animation-trigger` on the capsule;
  - `data-fl-animation-item` on the item that holds one set to `item` (`NodeClasses::sceneTrigger()`,
    `triggersScenes()`).

  A scene left unset renders as before, so no stored preset and no golden moved.
- **The runtime** waits for the pointer only where the visitor has one that hovers and asks for no reduced motion.
  There the scene stands still, its pause control hidden, and plays while its trigger is engaged (delegated
  `pointerover`/`pointerout` and `focusin`/`focusout`). It pauses where it is when both leave.
  - **No hovering pointer** (phones, tablets): it loops with its control, as when unset (owner, 2026-11-29).
  - **Reduced motion:** it starts paused with its control pressed, as when unset, and a hover does not play it.

### Content model and stored presets (plugin schema 2.24.0)

- **The field:** the site migration `m261126_000008_fl_animation` created `fl_animation` and placed it after the image
  of Hero, Content, CTA and Features in their Media tab, and of a tab, a timeline event and a feature item. The install
  bundle carries it, and the kit names it (`PackageModel::KIT['animation']`), so an import can place it.
- **The stored presets:** `m261126_002700_fl_animation_slots` gave every stored preset of those variants the slots'
  nodes with their starting values, and the slot's box its place where it set none (`AnimationSlotsUpgrade`, frozen,
  migration-only, `SettingsUpgrades::SINCE['2.24.0']`). On fields-library-web it upgraded 22 presets, and `presets/install
  --dry-run` then found every shipped preset unchanged. The shipped files carry the nodes.
- **The goldens:** the same but for the Features cards' image, which takes `relative`.

### Compact writing (2026-11-26)

A scene is written into each page that shows it, so it is written back compactly: a rule on one line, a block's
rules on lines of their own, no indentation, and the indentation between elements as one line break (it renders the
same). Grow, the owner's 77.5 KB paste, kept 71.5 KB written back with indentation and 57.3 KB compact, of which no
byte is lost to the drawing. A scene also keeps only the custom properties it reads, directly or through another, so
its colour list holds its own colours (the study's scenes: 39 → 8-12).

### The corpus and the fidelity bench (2026-11-26)

- **The corpus** (`tests/fixtures/animation/corpus/<name>/`, `scene.html` and `scene.json`):
  - the study artifact's nine scenes, each with the page's whole style sheet (`_study-page.css`, stored once), as a
    person copies one;
  - the owner's Grow;
  - three scenes written to the contract for what the others lack: `css-shapes`, `text-typing` and
    `svg-gradient-mask` (a clip path, a mask, a gradient and a `use`).

  Each `scene.json` declares its source, the codes it should raise, and, while it misses one, the cause («known»).
- **`CorpusTest`:**
  - each scene is accepted;
  - it reads back the same;
  - it raises its codes;
  - it writes back as its golden (`expected.html`, `FL_UPDATE_GOLDENS=1`).
- **`tests/e2e/scripts/animation-bench.mjs`** (host, Node 26 and PHP 8.5, from `tests/e2e`; `--save` writes the
  baseline):
  - each scene drawn as pasted and in its capsule (as `image.twig` writes it), in a 640 px box;
  - its animations frozen at 0, 25, 50 and 75 % of the original's longest;
  - the pixels that differ beyond anti-aliasing (24/255 in a channel) counted against `bench.json`.

  It exits 1 when a scene is no longer accepted, or differs more at any instant.
- **What it found on its first run:**
  - Grow too long and its wipe lost;
  - `svg-gradient-mask`'s references lost;
  - the study's browser scene timing its URLs with `!important`, which the first security fix dropped (1455 px).

  All three now draw identically at every instant; all 13 scenes do.

## What was decided along the way

- **The pause control is the marquee's** (the `marqueeControl` fragment, `data-fl-animation-control`), the control
  Brands and Countdown already share, rather than the video loop's.
- **Reduced motion stills a scene until the visitor plays it**, instead of turning its animations off: the control
  then works. A scene's own reduced-motion rule, such as the palette's, still wins.
- **The guard on template looks** (`NoTemplateLooksTest`) lets a `<style>` that prints a view and nothing else: it holds
  a block's content, not a look of the template.
- **The picker and the animation input share one wrapper watcher** (`resources/editor/src/shell/wrappers.ts`).
- **The input's entry** is a page entry of its own, 36.9 KB gzipped; its budget is 41 KB by the rule, which the owner approved (2026-11-26).

## The security review (2026-11-26)

An independent review of the sanitizer, the field, the API, the capsule and the runtime, with probes in Chromium,
Firefox and WebKit, found no way to run a script or to leave the `<style>` or the `<template>`: 20 mXSS payloads came
back clean. It found three problems, all fixed the same day, each with its test:

- **A scene could leave its capsule and cover the page**, on the site and in the CP's preview, with its own
  `:host { contain: none }` or `position: fixed !important`. Fixed: the scene's root is `.fl-scene`, no selector may name
  `:host`, and no declaration keeps `!important` (`SnippetTest`, «what keeps a scene in its capsule»; `S-animation`'s
  overlay card stays in its box).
- **Nested at-rules made a short paste cost seconds and memory** (8,000 `@media` in 80 KB exhausted 256 MB). Fixed:
  three levels at most, the rest skipped whole; the same 8,000 now read in milliseconds.
- **A scene's `!important` could override the pause and reduced motion** (WCAG 2.2.2, 2.3.1). First fixed by dropping
  every `!important`; the fidelity bench then showed a real scene that needs its own (the study's browser scene), so
  the capsule's rules moved to a cascade layer declared first, which outranks any `!important` of the scene's rules,
  and only a style attribute's `!important` goes.

Hardening it also asked for: `src()` and `element()` refused, a comment fragment refused in a value, and a colour's
variable checked again when the capsule writes it.

## The second security review (2026-11-26)

A fresh independent review of the contract's changes (Craft's SVG allowlist, ids and local references, the cascade
layer, the compact writer, the trimming, the codes), with probes in Chromium, Firefox and WebKit, found again no way
to run a script, to leave the `<style>` or the `<template>`, to load anything from outside or to reach outside the
shadow root (18 mXSS payloads; `url(#id)` and `href="#id"` aimed at the page's ids paint nothing in all three engines).
The cascade layer held against every way it tried to raise a scene's priority (unlayered and layered `!important`,
`all: revert`, `revert-layer`, the `animation` shorthand, a transition, a style attribute). It found availability
problems instead, each fixed with its test (`SnippetTest`, «the second security review»):

- **The trimming could cost seconds of CPU on every page view** (high): `querySelector` backtracks on descendant
  combinators, and a kept rule was tested again on every read; 650 bytes cost 3.5 s, 1,000 nested `div`s past the
  time limit. Fixed: only a selector's subject is tested, and a stored value is not trimmed again (the same paste:
  milliseconds).
- **Copies of copies froze every visitor's tab** (high), and the entry's own editor: six levels of ten `use` in under
  2 KB passed 60 s in each engine, and nested `marker`s grew tenfold per level. Fixed: `use` and `marker` are left out
  (`reuse`), which also closes the next finding's `use` clones.
- **Selectors nested thousands deep crashed Chromium and WebKit tabs** (high, already there before the contract).
  Fixed: a selector or an at-rule's condition nests eight deep at most (`nesting`).
- **The pause did not stop some parts** (medium; WCAG 2.2.2, 2.3.1): `::marker`, `::first-letter` and the scroll
  markers kept moving in some engine, as did `use` clones. Fixed: a part's animation is left out (`part-motion`); the
  capsule's own selectors are not widened, since an engine that does not know one pseudo-element drops the whole rule.
- **An SVG `tabindex` put a focus stop inside the decorative capsule** (low). Fixed: no `tabindex` or `role`, and no
  namespaced attribute but `xlink:href` (`xml:id` skipped the id check, escaped and inert).
- **A scene's `!important` on a colour variable could keep its colour against the Brand's** (information): the Brand's
  colours are now written in the capsule's layer, `!important`, and a colour declared `!important` is still listed.

## Not built

- SVG's own animations (SMIL): the contract asks for CSS, which the pause control stops.
- SVG copies (`use`, `marker`): their cost grows with each level of copies, so a scene draws each shape.
- Firefox and WebKit in the bench (Chromium first, as figma-bench started).
- A component of the site's own built from pasted HTML: that is an HTML importer, like Figma's, and needs its own study.
- Scripts or files from outside in a scene (fonts, images by URL).
- An animation in the preset, the same in every block: the owner chose content.
- An animation in the preset editor's preview: a preset previews its sample image.
- A scene that plays on the whole component's hover: the scene's own hover and its card's cover the library's slots.
- Rewinding a scene when the pointer leaves: it pauses where it is.

## Verification

- **Pest:** the sanitizer (`tests/Animation/SnippetTest.php`: the palette scene whole and read back the same, each
  element and rule kept or removed, the host, the colours, the size, what cannot close its style or template), the
  Brand colours, the API, the field (`tests/Fields/AnimationFieldTest.php`), the rendering
  (`tests/Render/AnimationTest.php`), the upgrade (`tests/Presets/AnimationSlotsUpgradeTest.php`), the components'
  trees and props, the install bundle, the goldens and the pinned API answers.
- **Vitest:** the input (`resources/editor/tests/animation/animation.test.ts`: names, data, colours, preview, paste,
  errors, remove, restore) and the runtime (`tests/runtime/animation.test.js`).
- **Browser:** `S-animation` on the fixture site's `/fixture-animation`: each scene in its own capsule, the chosen colour
  by the Brand's variable, the page's styles out, the chips 0.6 s apart, the pause control by pointer and keyboard,
  reduced motion, the review's overlay held in its card, and the field in the entry editor.
