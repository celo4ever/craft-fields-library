# Runtime DOM hooks

This document is normative. It defines the markup the component templates emit so that `resources/runtime/index.js` can drive it, including the fixes N6, N7, N10, K4, N12, N15 and N22 (P3-CONTRACTS §5.3, §8).

`tests/runtime/fixtures.js` builds its markup from this document, so the tests pin it.

## 0. Rules

1. **Hooks.** Templates emit exactly the hooks below, verbatim, and no others:
   - no `<script>` and no `on*` attribute;
   - no other `data-fl-*` attribute, except the editor hooks `fl.attrs` emits in preview only: `data-fl-node`, `data-fl-static`, `data-fl-component`, `data-fl-preset` and `data-fl-server` (P4-CONTRACTS §4.2).
2. **Valueless hooks.** A hook written without a value (`data-fl-faq-toggle`) is a bare attribute. Through `fl.attrs` it is passed as `true`. An empty value behaves the same.
3. **Initial state comes from the markup.**
   - Templates render the initial state listed for each hook, which on the site is always the closed state (for tabs, the start key shown, §9).
   - The runtime derives each element's starting state from that markup: a dropdown toggle's `aria-expanded`, a toggle target's `hidden` class, a FAQ button's `aria-expanded`.
4. **Ids.**
   - Every id a hook needs has the form `fl-<component>-<meta.blockId>-<part>[-<n>]`, where `n` is 1-based.
   - `meta.blockId` must be non-empty and unique on the page among blocks of the same component. It is the element id on the site and the renderer's counter in preview.
5. **Styles.** A hook element that also carries a node background passes its fixed inline style (FAQ `max-height: 0px;`) as the `style` param of `fl.attrs`, so that the renderer merges it with `--fl-bg` into a single `style` attribute.
6. **Owner.** Each section below names the v2 component and node that carry the hook, and the toggle, option or prop that sets it.

## 1. nav

Inputs: the options `o.openMode` (`hover` | `click`) and `o.mobileDropdowns` (`expand` | `flatten`), and the toggle
`t.ctaMobile`. `N` is `loop.index` of the item in `p.items`.

The runtime marks state and writes no look (docs/specs/P15-EVERY-VALUE.md): every element is a node, and what a state looks
like is its node's values in that state, which the editor's state tabs edit:

| Mark | Set on | State it styles |
|---|---|---|
| `data-fl-open` | a panel while open: a dropdown's `dropdownPanel`, the `mobileMenu`, a `mobileDropdownList` | without it, the panel's **Closed** look (`not-data-fl-open:`); its **Appearing** look (`motion-safe:starting:`) is the look it starts from as it shows |
| `aria-expanded="true"` | a toggle while what it opens is open: `dropdown`, `dropdownToggle`, `mobileToggle`, `mobileDropdown` | **Open** (`aria-expanded:`) on the toggle, and **Open · Its toggle** (`in-aria-expanded:`) on what sits in it: the chevrons, the hamburger's three bars |
| `data-fl-scrolled` | every nav past its **Scrolled after** (20 px by default) | the root's **Scrolled** look (`data-fl-scrolled:`), and an element's inside it (`in-data-fl-scrolled:`, **Its header**) |
| `data-fl-scroll-hidden` | every nav while the page scrolls down past its **Hide on scroll after** (80 px by default) | the root's **Hidden on scroll** look (`data-fl-scroll-hidden:`) |

### 1.1 Scrolling (node `nav`, or an imported nav's root)

| Attribute | Value | Emitted when |
|---|---|---|
| `data-fl-nav` | (boolean) | always: the runtime marks every nav as the page scrolls |
| `data-fl-nav-scrolled-after` | px, a whole number | always: the preset's option **Scrolled after** |
| `data-fl-nav-hide-after` | px, a whole number | always: the preset's option **Hide on scroll after** |

A nav that stays at the top is the root's **Position** (sticky, its top and its stack order), and its scroll looks are its
values; a nav that sets none stays as it is. A header imported from Figma with a `Scroll` property (DESIGN-CONTRACT C19)
carries the same three hooks on its root, from its presets' two options, and its import makes it sticky.

**Runtime behaviour** (on window scroll, passive): every `[data-fl-nav]` carries `data-fl-scrolled` past its
`data-fl-nav-scrolled-after` and `data-fl-scroll-hidden` while the page scrolls down past its `data-fl-nav-hide-after`
(20 px and 80 px where a nav gives no whole number), each read once when the runtime starts it. A nav whose computed position is `sticky` or `fixed` is
watched by one `ResizeObserver`: the page's root carries `scroll-padding-top` of the tallest such nav's height, rounded
up to a pixel, kept as the bar changes size and removed when none is left, so a jump to a section's anchor (§5) stops
below the bar. A hidden nav keeps its height, so the padding stays. The page's root also carries `--fl-header-offset`,
the same height but 0 while that nav hides on scroll (`data-fl-scroll-hidden`), which a sticky element's top «Below the
header» reads (§15); each change of it sends `fl:header-offset` on the document. The padding and the offset are the
measured values the nav runtime writes.

### 1.2 Desktop dropdown (nodes `dropdownItem`, `dropdownHeader`, `dropdownHeaderLink`, `dropdownToggle`, `dropdown`, `dropdownChevron`, `dropdownPanel`, `dropdownLink`)

There is one per dropdown item, with no `onclick`. It is an item of the desktop link list (`linkList`, a `<ul>`), so the
list holds only `<li>`.

```html
<li {dropdownItem} data-fl-dropdown="{o.openMode}">

  {# header without a link: the `dropdown` node is the toggle #}
  <button type="button" {dropdown} data-fl-dropdown-toggle aria-haspopup="true" aria-expanded="false">{label}<svg {dropdownChevron} data-fl-chevron aria-hidden="true">…</svg></button>

  {# header with a link: the `dropdownHeaderLink` beside a chevron-only `dropdownToggle` #}
  <div {dropdownHeader}>
    <a {dropdownHeaderLink}>…</a>
    <button type="button" {dropdownToggle} data-fl-dropdown-toggle aria-haspopup="true" aria-expanded="false" aria-label="{'Toggle submenu'|t}"><svg {dropdownChevron} data-fl-chevron aria-hidden="true">…</svg></button>
  </div>

  <div {dropdownPanel} data-fl-dropdown-panel>
    {dropdownLink × items}
  </div>
</li>
```

`{node}` is the node's attributes (`fl.attrs`): its classes, its preset's alone.

| Hook | Element | Value / initial state |
|---|---|---|
| `data-fl-dropdown` | the `dropdownItem` | `hover` or `click` (`o.openMode`). Any other value acts as `hover`. |
| `data-fl-dropdown-toggle` | the toggle `<button>` | It carries `aria-haspopup="true"` and `aria-expanded="false"`, plus, on the chevron-only button, `aria-label` = the translatable `Toggle submenu` (`fields-library` category). |
| `data-fl-chevron` | the `dropdownChevron` `<svg>`, drawn in `currentColor` (`nav/templates/_icons.twig`'s `chevron()` macro, shared with §1.4) | Its turn while open is its node's Open look. |
| `data-fl-dropdown-panel` | the `dropdownPanel` | Closed by default: no `data-fl-open`. |

**Runtime behaviour.** One controller handles both modes (N7). Opening sets the panel's `data-fl-open` and every
toggle's `aria-expanded="true"`; closing removes the mark and sets them to `false`.

| Event | `hover` | `click` |
|---|---|---|
| Mouse or pen enters / leaves the wrapper | opens / closes | — |
| Touch pointer enters | — | — |
| Keyboard focus enters / leaves the wrapper | opens / closes (N7) | — |
| Toggle activated by keyboard (Enter/Space) | toggles | toggles |
| Toggle tapped | toggles | toggles |
| Toggle clicked with a mouse | no-op: hover owns it | toggles |
| Click outside the wrapper | closes | closes |
| `Escape` | closes, and returns focus to the toggle if focus was inside | same |

### 1.3 Mobile menu (nodes `mobileBar`, `mobileCtaWrap`, `mobileToggle`, `barTop`, `barMiddle`, `barBottom`, `mobileMenu`)

| Hook | Element | Value / initial state |
|---|---|---|
| `data-fl-toggle` | the hamburger `<button type="button">`, the `mobileToggle` node | `fl-nav-{blockId}-menu`. A disclosure (N10): `aria-controls` = the menu id, `aria-expanded="false"` and `aria-label` = the translatable `Menu` (`fields-library` category), since it has no text. |
| `data-fl-bar` | the three bar `<span>`s inside it, `barTop`, `barMiddle`, `barBottom` | `1`, `2`, `3`, top to bottom. Their cross is each bar's Open · Its toggle look. |
| `id` | the `mobileMenu` node | `fl-nav-{blockId}-menu`. Closed by default: no `data-fl-open`. |

**Runtime behaviour:**
- A click on any `[data-fl-toggle]` flips its target's `data-fl-open` and the toggle's `aria-expanded` with it. A target
  that fades does so by its own values: its Appearing look (opacity 0) as it shows, and, closing, its Closed opacity with
  **Hide after: Transition**, which keeps it on screen until its transition has run; under reduced motion both are off.
  A pinned target never changes.
- A link to an anchor of the page followed from inside an open target closes it, its toggle's `aria-expanded` with it:
  written as one (`#pricing`), or as the page's own address with one (`/#pricing` on the Home, as a site-wide header
  writes it). The page then scrolls to what the link names once the target has closed, its transitions run, as §5
  scrolls, so it stops below the closed bar and not below the open menu. A link to a popup opens the popup (§18) over
  the target, which stays open behind it, so the focus goes back to the link when the popup closes; an Escape inside
  the popup is the popup's. A click that opens the link in another tab (§5) leaves the target open.
- Escape closes, as a disclosure does (WAI-ARIA): the innermost open target that holds the focus, or whose toggle has
  it, with the focus back on its toggle (a mobile dropdown's sub-list first, the menu on the next Escape); with the
  focus elsewhere, every open target, the focus left where it is. A pinned target never changes.
- The keyboard moving the focus from an open target or its toggle to an element outside both closes it, its toggle's
  `aria-expanded` with it, so it never stays open behind the focus: a sub-list when the focus moves on through the menu,
  the menu and its sub-lists when the focus leaves the menu. A focus a pointer moves (the click or tap a disclosure does
  not close on, within the dropdowns' pointer window), a focus that goes nowhere (`relatedTarget` null: the browser's
  own interface) and one moving into an open `dialog` (a popup opened from the menu, which gives the focus back to its
  opener) close nothing. A pinned target never changes. A toggle's target is therefore a panel; a disclosure in the
  page's flow that stays open as the focus moves on uses a script of its own or the FAQ's hook (§2).
- At `init`, every `data-fl-toggle` whose target exists gets `aria-expanded` from the target's `data-fl-open`, and
  `aria-controls` when a site's own template left it out (§1.4 too).

### 1.4 Mobile dropdowns (nodes `mobileDropdown`, `mobileDropdownChevron`, `mobileDropdownList`; only when `o.mobileDropdowns` is `expand` and the item is a dropdown)

With `flatten`, a dropdown renders no hook: it is its own link (`mobileLink`, its label link) or, without one, its
links (`mobileLink` each).

| Hook | Element | Value / initial state |
|---|---|---|
| `data-fl-toggle` | the `mobileDropdown` node, a `<button type="button">` named by its item's label | `fl-nav-{blockId}-sub-{N}`. A disclosure (N10): `aria-controls` = the sub-list id and `aria-expanded="false"`. |
| `data-fl-chevron` | the `mobileDropdownChevron` after the label, inside the button | It has no id. |
| `id` | the `mobileDropdownList` that follows the button | `fl-nav-{blockId}-sub-{N}`. It is unique per item (K4). Closed by default. |

**Runtime behaviour:** a click flips its own sub-list's `data-fl-open` and the button's `aria-expanded` with it.

### 1.5 Preview states (`editor.previewStates`, only when `meta.mode == 'preview'`)

| State in `s` | Template renders |
|---|---|
| `dropdownOpen` | On every desktop dropdown: the toggle(s) get `aria-expanded="true"`, the panel `data-fl-open`, and the wrapper `data-fl-pinned="dropdownOpen"`. |
| `mobileMenuOpen` | The menu gets `data-fl-open` and `data-fl-pinned="mobileMenuOpen"`; the hamburger `aria-expanded="true"`. |
| `mobileDropdownOpen` | Every sub-list gets `data-fl-open` and `data-fl-pinned="mobileDropdownOpen"`; its toggle `aria-expanded="true"`. |

- **`data-fl-pinned`.** Its value is the preview state that pinned the element, so the editor's frame unpins it only when
  that state goes off, whatever the component calls it (an imported menu's `menuOpen`). A pinned dropdown wrapper or
  toggle target keeps its rendered state: the runtime only syncs its toggles' `aria-expanded` at `init`, and ignores
  every hover, focus, click and `Escape` aimed at it.
- **In the editor.** A state is on while the selected node is one of the state's `reveals` (manifest
  `editor.previewStates`) or inside one, so selecting a dropdown link opens its dropdown (P7). A state tab (Open,
  Closed, Scrolled…) forces its mark on the selection, or on the toggle around it, and puts it back after.
- **On the site.** Templates never emit `data-fl-pinned` or an open state.

## 2. faqs (both variants)

Item `n` is 1-based over the whole list. In `two-columns`, the second column continues from `ceil(count/2) + 1`.

```html
<h3 {questionHeading} id="fl-faqs-{blockId}-heading-{n}">
  <button type="button" aria-expanded="false" aria-controls="fl-faqs-{blockId}-panel-{n}" {question} data-fl-faq-toggle>
    <span {questionText}>{question}</span>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" {questionIcon} aria-hidden="true"><path d="…"/><path {questionIconBar} d="…"/></svg>
  </button>
</h3>
<div {answerWrap} id="fl-faqs-{blockId}-panel-{n}" role="region" aria-labelledby="fl-faqs-{blockId}-heading-{n}" aria-hidden="true">
  <div {answerClip}>{answerInner › answer}</div>
</div>
```

`{node}` is the node's attributes (`fl.attrs`): its classes, its preset's alone.

| Hook | Node | Value / initial state |
|---|---|---|
| `data-fl-faq-toggle` | `question` (`<button type="button">`) | With `aria-expanded="false"` and `aria-controls` = the panel id. |
| `id` | `questionHeading`, an `<h3>` unless its preset chooses another level (P12) | `fl-faqs-{blockId}-heading-{n}` (N6) |
| `id` | `answerWrap` | `fl-faqs-{blockId}-panel-{n}` (N6), with `role="region"`, `aria-labelledby` = the heading id and `aria-hidden="true"`. Closed: no `data-fl-open`. |

- **The looks are the preset's** (docs/specs/P15-EVERY-VALUE.md):
  - the closed panel is its Closed look: one grid row of `0fr` and `invisible`;
  - the open one is its own look: a row of `1fr`, its content's height, which its transition reaches as it opens;
  - the reveal inside it (`answerClip`) has no margin and clips, so the row closes to nothing whatever spacing the answer
    has;
  - the icon's vertical bar hides by its Open look, which follows the question's `aria-expanded`, so the plus turns into
    a minus.
- **Runtime behaviour.** It is delegated, with one listener per page. A click flips the question's `aria-expanded`,
  the panel's `aria-hidden` and its `data-fl-open`. Items are independent (not exclusive).
- **Preview state.** `answersOpen` (`editor.previewStates`, revealed by the answer panel and what it holds) renders every
  answer open: the question `aria-expanded="true"`, the panel `aria-hidden="false"` and `data-fl-open`.

## 3. carousel and hero-carousel

| Component | Element | Hook |
|---|---|---|
| carousel | the root `<div class="relative">` inside the `wrapper` node | `data-fl-carousel="{tokens}"` |
| hero-carousel | the root `<div class="relative h-full">` (inside `absolute inset-0`) | `data-fl-carousel="fill {tokens}"` |

- **Tokens.** `{tokens}` lists the names of the toggles that are on, from `wrapAround autoPlay` in that order (an empty value is valid). Until plugin schema 2.12.0 it also listed `dots` and `arrows`, which the runtime never read: the controls it finds are the ones it wires.
- **Alignment and delay** (P15). `data-fl-carousel-align` is the preset's **Slide alignment** (`start`, `center` or `end`;
  `center` without one) and `data-fl-carousel-delay` its **Each slide shows for**, in milliseconds (3000 without a
  positive one).
- **`fill`.** This token is hero-carousel only and always present: the viewport and the track fill the root's height (`h-full`), and the dots sit inside it, above its bottom edge.
- **Structure.** The root (node `stage`) holds its controls, then `[data-fl-carousel-viewport]` (node `viewport`, which clips and shows the grab cursor, grabbing while pressed), whose one child is `[data-fl-carousel-track]` (node `track`, a flex row that lets the page scroll up and down; `aria-live`, `aria-atomic="false"`), whose children are the slides (node `cell`, which never shrink). These looks are the nodes' values, set in the shipped presets. The root is `role="region"` with `aria-roledescription="carousel"` and an `aria-label` (carousel: «Images», hero-carousel: «Background images»); each slide is `role="group"` with `aria-roledescription="slide"` and `aria-label="{n} of {total}"`, as the WAI-ARIA carousel pattern asks.
- **Loading** (1.8.0). On the site, each slide's image after the first carries its `srcset` and `src` as `data-fl-carousel-srcset` and `data-fl-carousel-src`, with its `sizes` and no `loading` or `fetchpriority`, so nothing of it downloads with the page. The first slide's image loads as any image where it sits: eagerly in the page's first block, fetched first there, and lazily below it. The preview renders every slide's image as it is.
- **Controls** (`_fragments/carousel-controls.twig`, the nodes of the `carouselControls` fragment, which a preset styles). Each is a direct child of the root with `data-fl-carousel-control`, rendered `hidden` (they work only with the runtime) and in this order, so the rotation control comes first in the tab sequence:
  - `rotation`, with autoPlay (node `controls.rotation`): a `<button>` whose `aria-label` names what pressing it does, from its `data-fl-label-stop` and `data-fl-label-start`, and which carries `data-fl-paused` while rotation is stopped: its Paused look, and its pause and play icons' (`controls.rotationPause`, `controls.rotationPlay`) Inside a paused control;
  - `prev` and `next`, where the nodes `controls.prev` and `controls.next` are visible: `<button>`s, each with its icon (`controls.prevIcon`, `controls.nextIcon`);
  - `dots`, where the node `controls.dots` is visible: a `<div>` holding one `<button>` per slide (node `controls.dotButton`, «Go to slide {n}»), the selected one `aria-current="true"`, each holding the mark `controls.dot`, whose state `currentSlide` (`in-aria-[current=true]:`) is the current slide's look.

  A preset gives each its look and its place (its shipped presets: white round arrows of 44 px at the picture's sides, the rotation control at its bottom left corner, dots of 10 px at 25 % and 100 % under it, or inside it in the hero carousel; their layer `z-10`, the hero's `z-20`, above its tint and its content), its focus ring, its Pressed and Disabled looks, and the 24 px target around each dot (WCAG 2.5.8), which also draws the dot's focus ring.

**Runtime behaviour** (`carousel.js`). With a library, it starts each root once: `EmblaCarousel(viewport, { loop: wrapAround, align: {its alignment}, containScroll: false }, plugins)`, with `Autoplay({ delay: {its delay}, playOnInit: false, stopOnInteraction: true, stopOnMouseEnter: false, stopOnFocusIn: false })` for autoPlay, and shows the controls.
- **Arrows and dots** scroll (a jump instead of a glide under reduced motion); without loop an arrow is `disabled` at its end. The controls show only while the carousel has somewhere to go (more than one scroll position, again after each re-initialisation): a single slide keeps them hidden.
- **Rotation** (WCAG 2.2.2): it starts unless the reader asks for reduced motion; it pauses while the pointer is over the carousel; it stops for good when focus enters the carousel (but on the rotation control), on a drag, an arrow or a dot, until the rotation control starts it again. It rotates only while the rotation control renders (`checkVisibility()`), so a preset that hides the control at a width stops the rotation there. The track's `aria-live` is `off` while it rotates, `polite` otherwise. All of it holds when the library re-initialises (a resize, which a width that shows or hides the control is).
- **Slides' images.** While the carousel is within half a viewport of the screen (an `IntersectionObserver` on its viewport, `rootMargin: '50% 0px'`, as a video loop's; always where the browser has none), the runtime moves the loading hooks of the slides it shows, the selected one and any other more than a pixel of which is inside the viewport (read from the layout whenever the library reports a change in view, `slidesInView`: its own list counts a slide edge to edge with the viewport), to `srcset` and `src` at once. Those of the slides beside them, one before and one after each, around the ends with loop, follow once the shown slides' images have loaded or failed. So the first slide, often the page's largest paint, has the bandwidth to itself, and a slide has loaded before an arrow, a dot or the rotation brings it in. Out of that distance nothing loads, even as it rotates. Each slide is one scroll position (the options group none), so the selected one is the slide shown.
- **Library.** The site passes `init(root, { EmblaCarousel, Autoplay })` (npm `embla-carousel` and `embla-carousel-autoplay`, MIT); the runtime keeps them for the document, so a later `init` without them (the preview frame's, the editor's after a server render) uses them. Without one, carousels stay uninitialised and their controls hidden, and every slide's image loads at once, as it does for a root without a viewport.
- **`destroyCarousels(root)`** stops every started carousel under root (its library instance, its listeners, its controls hidden again), so the editor can replace the markup.
- **`destroy(root = document)`** (`index.js`) tears down every timer, observer and carousel instance started under root (`carousel`, `countdown`, `popup`, `sticky`, `video`, `inline-submit`, `sizes`, `motion`, `hand-off`, `tabs`, `nav`) so markup can be replaced or removed cleanly; calling it again is safe, and `init(root)` can re-attach afterward.
- **On-demand loading** (`lazy.js`): optional async entry exporting `init(root, options)` and `destroy(root)`. It dynamically imports only the runtime modules whose hooks exist under `root` and runs teardown on the modules it loaded.

## 4. fx text-swap (button-style, link-style, and every node that references them)

- **No template work.** The compiler already emits the marker class `fx-text-swap` for the hover effect `text-swap` (`effects.php`). That class is the hook.
  `fl.attrs()` also writes it on a node whose motion role rolls (docs/specs/MOTION-SYSTEM.md §4): a menu link
  (`fl-role-nav-link`) or a link a Link style dresses (`fl-role-link`) while the Brand's Navigation and link hover is
  Counter (roll), a button a Button style dresses (`fl-role-button`) while its Button hover is; there the motion system's
  CSS moves the layers, not the value's classes.
- **At `init`:** the runtime wraps the element's content in an `out` layer and adds a copy of it, the `in` layer, which
  is `aria-hidden`: two `span[data-fl-fx-layer]`, structure with no look of their own.
- **Swap:** the value's own classes place and move them: the element clips, the `in` layer sits below it, and on hover
  the `out` layer slides up as far as the element is tall while the `in` layer slides in (350 ms, its curve). The
  runtime measures that height as the pointer or the focus enters, so a keyboard rolls a padded
  button's whole label too, and sets it as `--fl-fx-travel` on the element, the one inline value it writes there (N15).
- **Ownership:** templates never emit `data-fl-fx-layer`.

## 5. Smooth scroll (global)

- **No template work.** It covers every link to an anchor of the page, including fl link fragments: written as one
  (`<a href="#…">`), or as the page's own address with one (`/#…` on the Home). Origin, path and query all count, as for
  the browser, which loads any other address.
- **Matching fragment:** a click on a fragment that names an element id (raw or percent-decoded) is prevented and takes the page to where `block: 'start'` stops that element (`travel()`): at once when the visitor asks for reduced motion or the Brand's `--fl-sys-link-glide` is `0` (Values › Scroll, «Links to a Section glide»), gliding at the Brand's scroll pace while one is in force (§26), else in the browser's smooth scroll. The phone menu's links (§1) and a table of contents' (§17) go the same way. A Section's anchor is its id (`fl_anchor`), and the start sits below a sticky nav (§1.1), as for the browser's own jump to `/#anchor`.
- **Arriving** as the browser's own jump does, which the prevented click loses: the address takes the fragment (`history.pushState`, a new history entry), and the target takes the focus without scrolling again (`tabindex="-1"` added on a target that takes no focus), so the next Tab and a screen reader continue from it. After a pointer's click (a mouse, a pen, a finger: the click's `detail` above 0) the focus draws no ring (`focusVisible: false`), which WebKit would otherwise draw round the whole Section; from the keyboard the browser draws it, where the visitor now is. A table of contents' link (§17) arrives the same way.
- **Anything else** (`#`, an empty or unknown fragment) is left to the browser and never throws (N12).
- **A click that opens the link in another tab or window** is left to the browser when the link is written as an
  address (`/#…`): a button other than the main one, Alt, Ctrl, Meta or Shift held, or a `target` other than `_self`.
  A link written as a fragment alone (`#…`) is scrolled whatever the click, as before.
- **A click another handler already prevented** is left alone: a table of contents' link (§17) scrolls to its own line,
  and a link to a popup (§18) opens it.

## 6. Components without hooks

| Component | Why |
|---|---|
| entries | The link row (cards, portfolio) and the featured section CTA are links to the block's own link, rendered only with one, covered by §5 when the href is a fragment. |
| hero, cta, columns, content, feature, section (its default variant; its popup is §18), testimonials-card, footer, button-style, link-style | no behaviour (fx is covered by §4); a form inside one (form, footer) carries the forms adapter's inline submit hook (§12) |

## 7. CSS the runtime relies on

The runtime adds and removes these classes, so they must exist in the built CSS:

| Classes | Source scanned by Tailwind |
|---|---|
The nav and the FAQs add none (§1, §2): their open, closed and scroll looks are their presets' state classes, which
`css/export` and `css/verify` cover like any other preset class.

Everything else the runtime sets is an inline style, or an attribute:
- **Tabs (§9) add no class.** An inactive panel carries the `hidden` attribute. Tailwind's preflight rule `[hidden]:where(:not([hidden='until-found'])) { display: none !important; }` hides it over any display class the panel has.
- **The active look** comes from the template's `data-active` variants, which `css/export` and `css/verify` cover like any other preset class.
- **An inline submit (§12)** gets a custom property and an attribute value; the layout rule that reads them is the forms adapter's own stylesheet.
- **A pricing switch (§13)** adds no class either: it sets `hidden` on the prices and `aria-pressed` and `data-active` on its buttons, whose pressed look is the preset's `data-active` variants.
- **A motion played When in view (§19)** adds no class: it sets `data-fl-in-view`, which `resources/css/motion.css` reads,
  and a staggered item's place among those entering with it (`--fl-motion-index`), a count no designer chooses; that
  file gives a staggered item its place in the whole list where the runtime does not, and cancels a motion
  (`fl-motion-none`).
- **A popup (§18)** adds no class: it opens the dialog and sets `data-fl-open`. Two rules of `resources/css/popup.css`,
  which `css/export`'s sources import, are behaviour rather than a look:
  - while a popup is open as a modal the page keeps still, `:root:has(dialog[data-fl-popup][open]:modal) { overflow:
    hidden; scrollbar-gutter: stable }`;
  - the browser's own tint under a modal dialog is cleared, `dialog[data-fl-popup]::backdrop { background: transparent
    }`, so the overlay is the preset's background of the popup layer, as the editor's preview shows it.

## 8. Loading

Site (`src/js/app.js`):

```js
import EmblaCarousel from 'embla-carousel';
import Autoplay from 'embla-carousel-autoplay';
import { init as initFieldsLibrary } from '../../plugins/fields-library/resources/runtime/index.js';

const startFieldsLibrary = () => initFieldsLibrary(document, { EmblaCarousel, Autoplay });
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', startFieldsLibrary);
} else {
  startFieldsLibrary();
}
```

**It starts once the page's stylesheets apply.** A `<script type="module">` may run before a stylesheet linked after
it has applied: craft-vite prints an entry's script before its CSS, and WebKit then sometimes runs the module first. A
text-swap layer built then, or a box measured, takes its first style without the stylesheet, and its transitions play
from that unstyled start once the sheet arrives (a menu link's roll sliding by itself). So `init()` first looks for a
`<link rel="stylesheet">` for this medium, enabled, whose sheet has not applied yet; with one, it starts once each such
link has loaded or failed, or the window has loaded, whichever comes first. With none, as on nearly every load, it
starts at once, in the same call.

`init(root, options)` is idempotent. Call it again with the new root after inserting fl markup, so that carousels, text-swap, scroll navs, tab groups, marquees, inline submits and sticky elements are set up; the delegated handlers already cover the new markup.

**Preview frame:**
- publish `resources/runtime/` as a directory, because it is multi-file ES modules with relative imports;
- load the site's own build, whose `init` passes the runtime its carousel library;
- then run `<script type="module">import { init } from '<published>/index.js'; init(document);</script>`, which starts any carousel on the library the site's build gave.
- after each server render the editor's bridge starts the runtime on each new root and then dispatches `fl:render` on it, for the site's own script (§11).

## 9. tabs (components imported from a Figma set with an `Active` property)

- **Owner.** The library's Tabs (`src/components/tabs`, `docs/specs/TABS.md`), and the components the Figma importer builds from a section whose set has an `Active` property (plugin `docs/internal/figma/PLAN.md` §27, J6): Ilumnia's Steps, which activates on hover as its prototype declares (`data-fl-tabs-activate="hover"`).
- **Two shapes, one set of hooks:**
  - **Triggers with panels** (the library's Tabs, Ilumnia Steps): a tab list of triggers, each with one panel or more; only the active trigger's panels show. A key may also have a **header** over its panel, which turns the group into an accordion where the tab list does not render (below).
  - **Items** (Ilumnia Benefits): each item is its own trigger and holds its content, with no panel; CSS gives the active item its look (it fills the row).

`N` is `loop.index` of the item in its list. The **start key** is the first trigger's, unless the root names another with `data-fl-tabs-default`.

```html
{# triggers with panels #}
<div {root node} data-fl-tabs>
  <div {list node}>
    <button type="button" {trigger node} data-fl-tab="{N}" {data-active on the start key}>…</button>
  </div>
  <div {panel node} data-fl-tab-panel="{N}" {data-active on the start key, hidden on the others}>…</div>
</div>

{# triggers with panels and headers (the library's Tabs) #}
<div {root node} data-fl-tabs>
  <div {list node}>…the triggers…</div>
  <div {panels node}>
    <div {item node}>
      <h3 {header node}><button type="button" {header button node} data-fl-tab-header="{N}" {data-active on the start key}>…</button></h3>
      <div {panel node} data-fl-tab-panel="{N}" …>…</div>
    </div>
  </div>
</div>

{# items #}
<div {row node} data-fl-tabs data-fl-tabs-activate="hover">
  <div {item node} data-fl-tab="{N}" {data-active on the start key}>…</div>
</div>
```

| Hook | Element | Value / initial state |
|---|---|---|
| `data-fl-tabs` | the group root | Valueless. A trigger or panel belongs to the closest root above it, so groups nest, and an element that is itself a root belongs to the group around it. |
| `data-fl-tabs-default` | the root (optional) | The key to start on when no trigger is rendered with `data-active`. A key that names no trigger is ignored. |
| `data-fl-tabs-activate` | the root (optional) | `hover` also activates on hover (below). Other tokens are ignored. |
| `data-fl-tab` | each trigger: a `<button type="button">`, or the item itself | Its key, unique in the group: a later trigger with the same key is ignored. The start key's trigger carries `data-active`. |
| `data-fl-tab-panel` | each panel (optional) | The key of its trigger. A key may have several panels (a text and a media in two columns). The start key's panels carry `data-active`, and every other panel carries `hidden`. A panel whose key names no trigger, and the hook on a trigger, are ignored. |
| `data-fl-tab-header` | each header (optional): a `<button type="button">` inside the heading over its panel, never inside the panel | The key of its trigger; the first header of a key counts, and one whose key names no trigger is ignored. The start key's header carries `data-active`. |

**Template rules:**
1. **The tab list.** The triggers share a container that holds no panel: the list node, or the root for items. The runtime gives it `role="tablist"` unless the markup gives it a role. A container that also holds panels gets none, so templates keep triggers and panels apart.
2. **Initial state.** Templates render the start state (the table above), so nothing moves before the runtime runs.
3. **Ids are optional.**
   - The runtime keeps the ids the markup gives and generates the missing ones: `{base}-tab-{n}` and `{base}-panel-{n}`, then `{base}-panel-{n}-{m}` for the m-th panel of a key (m from 2).
   - `n` is the trigger's 1-based position, and the base is the root's id, else `fl-tabs-{k}` (k counted per document).
   - It appends `-2`, `-3`… when the document already holds an id.
4. **An item that is its own trigger** becomes a `tab`, and a tab's content is its accessible name (ARIA: its children are presentational). So such an item holds text and media only, never a link, a button or a form field. An item that needs one keeps a trigger of its own (its title as a button, say) and puts the rest in a panel.
5. **The accordion.** Where the tab list does not render and the headers do, the group is an accordion. A preset makes it so with the two nodes' visibility per breakpoint (P8): the list hidden below a breakpoint and the headers visible only there. A template guards the headers with `c.visible()`, not the list, so a preset that hides the list everywhere is an accordion at every width.
6. **The fade.** A panel that fades in carries `motion-safe:starting:opacity-0`, and its preset's opacity transition times it, so a visitor who asks for reduced motion sees the panel at once.
7. **Styling.** The runtime sets no class and no inline style. The active look is CSS on `data-active`:
   - `data-active:` on a trigger or panel;
   - `has-data-active:` on an element around a trigger;
   - `group-data-active/{name}:` on an element inside one.

   The last two also match the elements of a group nested inside, so a group that holds another styles its own elements with `data-active:` only.

**Runtime behaviour.** At `init`, each group shows one key:
- the first trigger rendered with `data-active`;
- else `data-fl-tabs-default`;
- else the first trigger.

A group already shown keeps its key, so `init` again changes nothing. A group renders in one of two modes, read from what the browser renders: **tabs** while a trigger renders, else **accordion** while a header does (the WAI-ARIA accordion pattern, with one panel always open, so both modes share the shown key). The runtime watches each group's tab list (`ResizeObserver`) and wires the group again when it changes size, so a breakpoint that switches the mode or the list's direction keeps the shown key. Showing a key sets these attributes on the group's elements, writing only those that change:

| Element | Active | Inactive | Always |
|---|---|---|---|
| tab list | | | `role="tablist"` unless the markup gave one; in tabs mode `aria-orientation="vertical"` while its flex direction is a column |
| trigger | `aria-selected="true"`, `tabindex="0"`, `data-active` | `aria-selected="false"`, `tabindex="-1"` | `role="tab"`, an `id`, and `aria-controls` = its panels' ids when it has panels |
| header | `aria-expanded="true"`, `aria-disabled="true"` (the open panel cannot close), `data-active` | `aria-expanded="false"` | an `id` (`{base}-header-{n}`), `aria-controls` = its panels' ids |
| panel | `data-active` | `hidden` | an `id`; in tabs mode `role="tabpanel"`, `aria-labelledby` = its trigger's id, and `tabindex="0"` when its first content (an element that takes focus, else text or media) takes no focus, as the WAI-ARIA tabs pattern asks; in accordion mode `role="region"`, `aria-labelledby` = its header's id and no tabindex of the runtime's. A tabindex the markup set is kept. |

| Event | Effect |
|---|---|
| Click or tap on a trigger, or on anything inside it | Shows its key. With nested groups, every trigger around the target shows its own. |
| Click, tap, `Enter` or `Space` on a header | Shows its key (the button's own click). Arrow keys are left alone: an accordion's headers are in the tab sequence. |
| `ArrowRight` / `ArrowDown` on a trigger | Moves focus to the next rendered trigger, wrapping, and shows its key. |
| `ArrowLeft` / `ArrowUp` | The same with the previous trigger. Left and Right swap under `dir="rtl"`. |
| `Home` / `End` | The same with the first / last rendered trigger. |
| `Enter` / `Space` on a trigger that is not a `<button>` | Shows its key. A `<button>`'s own click does it. |
| A mouse or pen moves over a trigger, in a group with `data-fl-tabs-activate="hover"`, while `(hover: hover)` matches | Shows its key. Focus does not move, and leaving keeps the key. A touch pointer never hovers. |

- **Automatic activation.** The panels are already in the page, so showing one has no latency, and the WAI-ARIA tabs pattern recommends that the selection follows focus in that case.
- **Keys.** They act only while the trigger itself has focus and no Alt, Ctrl or Meta is held, so the content inside an item and the browser's shortcuts keep theirs. A handled key's default action is prevented.
- **Both arrow pairs** work whatever the list's direction, so a list that is a row at one breakpoint and a column at another needs nothing; the runtime tells assistive technology which pair fits through `aria-orientation`, as the list lays out.
- **Arrow keys, `Home` and `End` skip a trigger the browser does not render**, for example one hidden at this width (`display: none`, per-node visibility), so focus never lands on a trigger nobody sees.
- **Markup inserted after `init`** works on its first click, key or hover; `init` on it shows its start state at once.
- **The CP editor's preview** uses three exports: `shownTab(group)` and `showTab(group, key)` keep the shown tab across a server render, and `revealTab(el)` shows the panels around a selected element that no panel shows.

## 10. video (a video slot: the `video` fragment, `_fragments/video.twig`)

Two more videos are loops of this fragment, with its pause control (WCAG 2.2.2): a video an image node shows (`_fragments/image.twig`, a field that takes videos such as `fl_image_video`), inside a box that takes the node's classes, its id `fl-{component}-{blockId}-{node}[-{key}]` (`key` the item's index where the node repeats: Tabs' `media`, Features › grid's `image`); and a block's background video (`_fragments/background-video.twig`), a decorative layer (`aria-hidden`, no name), its id `fl-{component}-{blockId}-background`, its control at the block's bottom-right corner.

Every element the fragment draws is a node of the slot, whose look is the preset's (P15): the video `{node}`, a loop's pause control `{node}.pause` and its icons `{node}.pauseIcon` and `{node}.resumeIcon` (which show by `data-fl-paused`), an embed's poster `{node}.still`, its play control `{node}.play` and its icon `{node}.playIcon`, and the provider's player `{node}.frame`. A loop needs its pause control: a slot without a `{node}.pause` node plays its video as a player. A template may draw that control apart from its video: the fragment's `part` draws `video` (everything but the control) or `pause` (the control alone), and the runtime finds a control by its `aria-controls` wherever it is in the page, as an imported box laid under its parent's content needs (its control drawn after that content, docs/figma/CONTRACTS.md §8).

The slot's media node renders one `<video>` with an id of its own, or, for a YouTube or Vimeo link, one embed box. A video's mode, `player` or `loop`, comes from the block's «Plays as» field, else from the design (`docs/figma/MEDIA-ASSETS.md`); an embed always plays as a player, and an uploaded video wins over a link. Without a video or a link, the fragment renders the poster (else the sample) as an `<img>` instead, and no hook.

```html
<!-- player -->
<video {media node} id="fl-{component}-{blockId}-{node}" data-fl-video="player" [data-fl-video-layer] src="{video}"
       [data-fl-video-sources='[{"src": …, "type": "video/mp4; codecs=\"…\"", "width": …, …}, …]']
       [poster="{poster}"] [data-fl-video-poster="{url} 480w, {url} 768w, …" data-fl-video-ratio="{width / height}"] controls preload="none" playsinline>
  <track kind="captions" src="{captions}" label="Captions" default>
</video>
<button type="button" {play control node} data-fl-video-play aria-controls="fl-{component}-{blockId}-{node}"
        aria-label="Play video">{the design's drawing}</button>

<!-- loop: nothing loads with the page; the runtime gives it its source as it nears the viewport -->
<video {media node} id="fl-{component}-{blockId}-{node}" data-fl-video="loop" data-fl-video-src="{video}"
       [data-fl-video-sources='[…]'] [poster="{poster}"] [data-fl-video-poster="{url} 480w, {url} 768w, …" data-fl-video-ratio="{width / height}"]
       muted loop playsinline preload="none" tabindex="-1"></video>
<button type="button" {pause node} data-fl-video-pause aria-controls="fl-{component}-{blockId}-{node}" aria-pressed="false"
        aria-label="{Pause video, or Pause background video for a block's background}" hidden>
  <svg … {pause icon node} aria-hidden="true">{pause}</svg>
  <svg … {resume icon node} aria-hidden="true">{play}</svg>
</button>

<!-- embed: nothing of the provider loads until played -->
<div {media node} id="fl-{component}-{blockId}-{node}" data-fl-video="embed" data-fl-video-src="{player URL}"
     data-fl-video-title="{label, else “YouTube video”}" [data-fl-video-layer]>
  <img {still node} alt="">  <!-- the poster -->
  <button type="button" {play node} data-fl-video-play aria-controls="fl-{component}-{blockId}-{node}"
          aria-label="Play video" hidden><svg {play icon node} aria-hidden="true">…</svg></button>
  <template data-fl-video-frame><iframe {frame node}></iframe></template>  <!-- the provider's player, put in on play -->
</div>
```

| Hook | Element | Value / initial state |
|---|---|---|
| `data-fl-video` | the `<video>` | `player` or `loop`. A player has `src`, `controls` and `preload="none"`, so without the runtime it is a native player that loads nothing until played. A loop has `muted loop playsinline preload="none"` and no `src` or `autoplay`, which would override `preload` and download every loop with the page, seen or not: its source is its `data-fl-video-src`, which the runtime loads as it nears the viewport. A loop has `tabindex="-1"`: a video without native controls is no keyboard stop (Firefox makes one of it, which does nothing there), its pause control being its control; a video with native controls always is one. Its `width` and `height` (unless its slot sizes it: a layer) are the video's, else its poster's, which is its frame, so its box has its size before anything loads; Craft records no size for an uploaded video, so a loop with neither takes its size as it loads, half a viewport before it shows. Its `id` is `fl-{component}-{blockId}-{node}`, its node id's dots as dashes; a video with no node of its own (a slot's layer) takes its slot's name instead. |
| `data-fl-video-layer` | a player that is its slot's layer: an imported container's video, under the design's overlay that holds the play control | Valueless. A layer loop has none, and its node lets clicks through under **Playing as a loop** (`data-[fl-video=loop]:pointer-events-none`), so they reach what is over it. |
| `data-fl-video-play` | the slot's play control, a `<button type="button">`: the design's own drawing, or an embed's `{node}.play` inside its box | `aria-controls` = the video's or the embed's id and `aria-label="Play video"`. The design's is rendered only in player mode and, on the site, only with a video or a link. An embed's own is rendered where the design draws none, `hidden`, since it works only with the runtime. |
| `data-fl-video-src` | an embed's box (`data-fl-video="embed"`), or a loop | An embed's: the provider's player URL in its privacy mode, playing at once: `https://www.youtube-nocookie.com/embed/{id}?autoplay=1&rel=0&playsinline=1[&start=]` or `https://player.vimeo.com/video/{id}?autoplay=1&dnt=1[&h=][#t=]` (`render\views\EmbedView`); the box holds the poster. A loop's: its video file's URL. |
| `data-fl-video-sources` | a loop or a player whose video has renditions beside it (1.9.0) | The video and its renditions, the files of its folder named `<name>.<av1\|h264>-<width>.mp4` (`docs/guide/reference/videos.md`), as a JSON array: for each, `src`, `type` (`video/mp4; codecs="…"`, the exact codecs of its header: `avc1.PPCCLL`, `av01.P.LLT.DD`), `width` and `height` in pixels, `bitrate` in bits a second and `framerate`. Only files that start at once (their header before their media) and hold the codec their name says. None where the video has no rendition: it plays its one file. |
| `poster` | a loop or a player | Only where its block loads eagerly (the page's first content block, a global, a single component, and not hidden on some breakpoint: `fl.imageLoading()`, `docs/specs/PERFORMANCE.md`), so the first screen shows it before any script; the poster's `src()`. Elsewhere none, so no poster downloads with the page. |
| `data-fl-video-poster` | a loop with a poster, or a player with one its block loads lazily | The poster's candidates, as a `srcset`: `{url} {width}w` joined by `, ` (`AssetView::srcset()`), or one URL where Craft does not transform it. |
| `data-fl-video-ratio` | a video with `data-fl-video-poster` whose poster's size is known | The poster's width over its height, to four decimals: how wide its picture draws where it covers its box. |
| `data-fl-video-title` | an embed's box | The iframe's `title`: the slot's label, else «YouTube video» or «Vimeo video». |
| `data-fl-video-pause` | the pause control, the fragment's `{node}.pause` (`<button type="button">`); a slot's layer draws it dark and round (`size-10 rounded-full bg-black text-white`) | `aria-controls` = the video's id, `aria-pressed="false"`, `aria-label="Pause video"`, and `hidden`, since it works only with the runtime. Rendered only in loop mode with a video. |

**Runtime behaviour.**
- **At `init`:**
  - A player whose play control is in the document loses `controls`, so the design's control starts it, and gets `tabindex="-1"`, so it is no keyboard stop before it plays; a `tabindex` its markup gives it stays as it is. Without a play control it keeps the native controls.
  - A player with `data-fl-video-sources` or `data-fl-video-poster` is watched by the same observer, and readied the first time it comes near (below); where the browser has no observer, at once. With `preload="none"` nothing loads until it plays.
  - An embed that holds no iframe yet shows its play controls (they lose `hidden`).
  - A loop's pause controls lose `hidden`. Under `prefers-reduced-motion: reduce` they get `aria-pressed="true"`. The loop is watched (an `IntersectionObserver`, half a viewport beyond it above and below); where the browser has none, it starts at once.
  - Calling `init` again changes nothing.
- **A player near the viewport, the first time:** it takes its poster from its `data-fl-video-poster` candidates as a loop does (below), and with `data-fl-video-sources` gets as its `src` the source chosen for it (below), unless the visitor has started it already. It is then watched no more. A player in a panel hidden when the page starts (a tab not active, a closed popup) comes near only once the panel shows, so it chooses for the box it then has.
- **A loop near the viewport:**
  - One its pause control holds paused (the visitor's, or reduced motion's) shows a still: its poster, downloading no video; else its first frame, its `data-fl-video-src` as `src` with `preload="metadata"`, for which Firefox and WebKit download the whole file.
  - Any other gets its poster, its `data-fl-video-src` as `src`, and plays.
  - **A video with `data-fl-video-sources`** plays the source chosen for it, once, instead of its `data-fl-video-src`: of each codec, the narrowest at least as wide as its picture draws times the screen's density, at most 2 (its box's width, or under `object-fit: cover` the wider of that and its box's height times the source's width over its height), else the widest. AV1 where `navigator.mediaCapabilities.decodingInfo()` finds that source supported, smooth and power-efficient, so a device without AV1 hardware does not decode it in software; else H.264 where `canPlayType()` plays it; else AV1 where it plays that; else its `data-fl-video-src`. A loop that leaves the viewport, or is paused, while its source is chosen does not play.
  - Its poster is the narrowest of its `data-fl-video-poster` candidates at least as wide as its picture draws times the screen's density, at most 2: its box's width, or under `object-fit: cover` the wider of that and its box's height times its `data-fl-video-ratio`. The widest where none is, or where a picture that covers its box has no ratio. A loop with no poster takes it; one whose page gave it a poster takes it, once decoded, only where the poster stays its still (paused, or a `play()` the browser refused), since while it plays the video soon covers it.
  - Out of reach it pauses, its control unchanged, and plays again when it comes back unless its control was pressed meanwhile.
- **Events:**

  | Event | Effect |
  |---|---|
  | Click, `Enter` or `Space` on a play control | The control gets `hidden`. Its video gets `controls`, loses the `tabindex` the runtime gave it (so the keyboard reaches its controls again once focus leaves: a `tabindex` of -1 would keep them out of the Tab order in every engine), plays and takes focus. An embed gets one `<iframe>` over its poster: `src` its `data-fl-video-src` (https only), `title` its `data-fl-video-title`, `allow="autoplay; encrypted-media; fullscreen; picture-in-picture"`, `allowfullscreen`, `referrerpolicy="strict-origin-when-cross-origin"`, a copy of the one its `<template data-fl-video-frame>` holds (its look its `{node}.frame` node's; a plain iframe where it holds none), and it takes focus. A slot with `data-fl-video-layer` also hides every other child of its box (the design's overlay), so nothing covers its player. |
  | Click, `Enter` or `Space` on a pause control | Its video pauses (`aria-pressed="true"` and `data-fl-paused`), or plays again when it was paused (`aria-pressed="false"`, no `data-fl-paused`), its source loaded first where it has not loaded yet (a loop under reduced motion). |

- **The pause control's name stays «Pause video»,** or «Pause background video» for a block's background video, so a block with both tells its two controls apart (the template names it; WCAG 2.4.6). `aria-pressed` says whether it is paused, as the WAI-ARIA toggle-button pattern asks, so the runtime holds no text.
- **Its icon follows the control's `data-fl-paused`**, so the runtime adds no class. Where the control is a node of its own, as in a library image slot that takes a video (the image fragment's `{node}.video.pause`, with `{node}.video.pauseIcon` and `{node}.video.resumeIcon`), those are its icons' values, Inside a paused control; a control with no node of its own (an import's slot layer, a block's background video) keeps the fragment's fixed classes, `group-aria-pressed:`.

## 11. The preview's server render (`fl:render`)

A site's own component can have a script of its own (a counter, a map, a gallery), in the site's build (`src/js/app.js`), which the preview frame loads once. After a change in the editor, the frame swaps the component's markup for the server's new render, so the elements that script set up are gone. The frame's bridge (`resources/editor/src/frame/bridge.ts`, `replace()`) tells it about the new ones:

- **When:** after each server render in the editor's preview, never on the first paint (the site's build starts there as on the page) and never on the site, where no markup is swapped.
- **On what:** each root element of the new markup gets a `CustomEvent` named `fl:render` that bubbles, so one listener on the document hears every one, and `event.target` is the root.
- **In what order:** the markup is in place, the editor's pinned preview states and forced hover are applied, the runtime has started on the root (§8: carousels, tabs, the nav) and each tab group shows the tab it showed before. The page's scroll is restored and the frame's height measured after the event, so a height the script changes at once counts.
- **Errors:** a listener that throws does not stop the swap; its error goes to the frame's console, as any script error.
- **The old markup** is removed with no event. What the script started on it that outlives an element (a timer, an observer, a listener on the window, a map) keeps running until it stops itself: it can check `element.isConnected`, which is false once its element is gone. This happens only in the preview.

The script starts on the document, then on each new root:

```js
// Every [data-counter] in root, root itself included: the event's root is the block's own element.
function start(root) {
  if (root instanceof Element && root.matches('[data-counter]')) startCounter(root);
  root.querySelectorAll('[data-counter]').forEach(startCounter);
}
start(document);
document.addEventListener('fl:render', (event) => start(event.target));
```

## 12. Inline submit (a form's submit at the end of its last row)

A newsletter on one line puts its submit beside its last field. The submit lines up with that field's control from the forms plugin's breakpoint, and stays put when an error shows under the field. The label above the field and the field's height follow the Brand and the preset, so the runtime measures the offset (`resources/runtime/inline-submit.js`).

- **Owner:** the forms adapter, never a template. `forms\FormieParts` puts the hook on Formie's `rowSubmitButton` slot, the form fragment's `rowButtons` part, whether or not the preset styles it.
- **`data-fl-form-inline`** (valueless) on the submit's wrapper, a child of the row that holds the field:
  - **What the runtime measures:** the first text input, select or text area the browser renders in the nearest field before the wrapper (past one the forms plugin hides, such as an enhanced select's native one), and the wrapper's `button` or `input[type=submit]`, each against the wrapper's own top, which its padding never moves.
  - **What it sets:** `--fl-form-inline-offset` on the wrapper, the padding that centres the button on that control (never below 0), and the hook's value `placed`.
  - **When it measures again:** when one of the row's other children or the button changes size (a breakpoint, a font, an error under the field, a field shown or hidden), which the offset never resizes, and once the document's fonts are ready. After a size change it measures on the next animation frame, once for any number of changes: an offset set while the browser delivers sizes would resize the row's ancestors too late for another observer of them to hear of it, a ResizeObserver loop error (the editor's preview measures its block).
  - **What it leaves alone:** a row with no such control, a wrapper with no button, and a wrapper the preset aligns otherwise than to the row's top (centred or at its end): it stays unplaced, the alignment the preset's.
- **The layout** is the adapter's stylesheet (`forms\FormieTheme::styles()`), in the forms plugin's theme layer, from Formie's 40rem. A row whose wrapper is `placed` aligns its items to the start, so the field is never stretched to the button's height, and the wrapper takes the offset as its top padding. A preset's own `rowButtons` classes are utilities and still win over it. Without the runtime nothing is `placed`, and the form keeps the forms plugin's own layout.

## 13. pricing (the cards variant's billing switch)

A pricing block shows each plan's monthly price, and where its preset shows the billing switch, a visitor may show the yearly prices instead (`resources/runtime/pricing.js`; plugin `docs/specs/PRICING.md`).

- **Owner:** the component `pricing`, variant `cards` (`templates/cards.twig`, `_plan.twig`), only where the preset shows the node `switch` (`c.visible('switch')`). Without it the block carries none of these hooks and draws the monthly prices.
- **`data-fl-pricing`** (valueless) on the variant root.
- **`data-fl-pricing-switch`** (valueless) on the node `switch`, a `role="group"` named «Billing period». It renders `hidden`, so a page without the runtime shows no control that does nothing; the runtime removes `hidden` once it has set the block up.
- **`data-fl-pricing-period="monthly|yearly"`** on each of the switch's two `<button type="button">` (node `switchButton`): the pressed one carries `aria-pressed="true"` and `data-active`, the other `aria-pressed="false"`. On the site the monthly one is pressed; the editor's preview state `yearly` presses the yearly one.
- **`data-fl-pricing-price="monthly|yearly"`** on each price row of a plan with a yearly price: its monthly row (nodes `pricing`, `featuredPricing`) and its yearly row (`yearlyPricing`, `featuredYearlyPricing`), the row of the period not pressed `hidden`. A plan with no yearly price has one row and no hook, so it keeps its price on both sides.
- **Initial state:** read from the markup, the button whose `aria-pressed` is `true` (else the first).
- **On a press** (a click, or Enter or Space on the focused button): the pressed button and its prices show, the others are hidden. Focus stays on the button; the change is announced through `aria-pressed`.
- **Scope:** a block's buttons drive only the prices of that block.

## 14. marquee (the moving blocks' pause control)

Brands › Scroll and the Testimonials scroll and vertical variants move on their own: their tracks loop a marquee of their preset's (Effects › Animation, `animate-marquee-x` or `-y` at its Loop duration and Direction), over a list the template renders twice (the brands edge fades are the wrapper's mask, `fadeLeft` and `fadeRight`). WCAG 2.2.2 (level A) asks that a visitor can pause content that moves on its own for more than five seconds, so each strip has a pause control (`resources/runtime/marquee.js`; the CSS in `resources/css/animations.css`; plugin `docs/specs/A11Y.md` §7).

- **Owner:** the components `brands` (variant `scroll`) and `testimonials` (variants `scroll` and `vertical`), each with the `marqueeControl` fragment (`_fragments/marquee-control.twig`), its node `marquee.pause`, which a preset styles.
- **`data-fl-marquee`** (rendered empty) on the variant root: the strip's scope. The runtime sets it to `playing` or `paused`.
- **`data-fl-marquee-track`** (valueless) on each moving node: `track` (Brands), `track` and `trackReverse` (Testimonials › Scroll), `col1`–`col3` (Testimonials › Vertical).
- **`data-fl-marquee-control`** (valueless) on the pause control, a `<button type="button">` named «Pause animation» with `aria-pressed="false"`, rendered `hidden`, since it works only with the runtime, and left out where its node is hidden at every width. While pressed it also carries `data-fl-paused`, which its icons' looks follow (`marquee.pauseIcon`, `marquee.playIcon`, Inside a paused control: the pause icon while it plays, the play icon while it is paused). Its place is its node's values: it sits at the strip's right end (Brands, in a box around the wrapper, whose mask would fade it), at the second row's bottom-right corner (Testimonials › Scroll) and at the columns' bottom-right corner (Testimonials › Vertical).
- **The CSS** pauses every track of a marquee, and runs them only while the marquee is `playing`. So a strip stands still without the runtime.
- **Runtime behaviour.**
  - At `init` each control shows, pressed when the visitor asks for reduced motion (`prefers-reduced-motion: reduce`).
  - A marquee is `playing` once `init` started it, unless its control is pressed, a mouse or pen is over it, focus is inside it on anything but its control, or, with the control left out, the visitor asks for reduced motion; else `paused`. A touch passes over it; its control pauses it.
  - A preset that hides the control, at a width or at every width, keeps the strip moving there (the owner's choice, 2026-11-24): hiding it is a look. That preset no longer meets WCAG 2.2.2 there, since a keyboard or touch visitor has no way to stop it; the shipped presets show the control.
  - The runtime tracks the pointer (`pointerover`, `pointerout`) and the focus (`focusin`, `focusout`) itself: a CSS rule pairing `:hover` with `:has()` kept a strip running under the pointer in Safari.
  - A press (a click, or Enter or Space on the focused control) flips `aria-pressed` and `data-fl-paused` and sets the marquee's state; focus stays on the control.
  - Running `init` again keeps a control's pressed state, the visitor's choice.
  - **Loop copies.** At `init`, the second rendering of each track's list (its second half, when equal to the first)
    gets `aria-hidden="true"`, and whatever takes the focus inside it, or inside a track its template marks
    `aria-hidden` (the Testimonials scroll's reverse row, which repeats the first), gets `tabindex="-1"`: assistive
    technology and the keyboard meet each item once. Not `inert`, so the copies keep their hover looks.

## 15. Sticky elements (any element a preset makes sticky)

Any element can stick: its **Position** is sticky, at some width, with a top or a bottom inset. While it sticks the runtime marks it, and the preset styles that mark: its **Stuck** look, and its children's **Inside a stuck element** look (`resources/runtime/sticky.js`; plugin `docs/specs/STICKY.md`).

- **Owner:** any node of any component whose preset sets `position: sticky` at some breakpoint.
- **`data-fl-sticky`** (valueless) on that element, written by `fl.attrs` from its settings (`NodeClasses::isSticky()`), on the site and in the preview. No template writes it.
- **`data-fl-stuck`** (valueless), set by the runtime while it sticks. The Stuck look is `data-fl-stuck:`, the look inside it `in-data-fl-stuck:`.
- **A top inset «Below the header»** reads `--fl-header-offset` (§1.1), so the element sticks under a sticky header, and rises with it while the header hides on scroll; a transition on its top animates that.
- **Runtime behaviour.**
  - At `init` each sticky element is observed once by an `IntersectionObserver` whose area is the viewport cut 1 px inside the element's computed top (or bottom, for one stuck to the bottom), and stretched far past the other side, so an element below the fold counts as inside it. The element carries `data-fl-stuck` while that line cuts it and the page has scrolled away from where its own place is that line: past the top for one stuck to the top, short of the page's end for one stuck to the bottom. So a header at the top of the page is not stuck until the page scrolls, and a bar stuck to the bottom of a page's end is not stuck there.
  - The window's scroll (passive) marks again the elements their line cuts, since they stay cut while the page scrolls and no observer reports it.
  - An element whose computed position is not sticky at the current width, or that has no top or bottom, is unmarked and not observed.
  - A resize, and a change of the header's offset (`fl:header-offset`), observe every sticky element again at its new line.
  - Running `init` again observes only new sticky elements.
- **Without the runtime** the element sticks all the same; only its Stuck look waits for the mark.


## 16. countdown (a Countdown block)

A Countdown counts down to its block's «Ends at» and marks itself ended at zero; the preset styles that mark: its **Ended**
look, and its children's **Inside an ended countdown** look (`resources/runtime/countdown.js`; plugin
`docs/specs/COUNTDOWN.md`).

- **Owner:** the Countdown component (`src/components/countdown/templates/default.twig`).
- **`data-fl-countdown`** (valueless) on the block's root, with **`data-fl-countdown-end`**, its end as an ISO time in
  UTC. Without an end the block carries neither, and nothing counts.
- **`data-fl-countdown-unit`** (`days`, `hours`, `minutes` or `seconds`) on each unit's number, inside a `role="timer"`
  group, which assistive technology does not announce on every change. The server writes the time left at render time;
  a preset may hide any unit, and the runtime writes only those that render.
- **`data-fl-ended`** (valueless) on the root once it has ended: set by the template when the end had passed at render
  time, else by the runtime at zero. The Ended look is `data-fl-ended:`, the look inside it `in-data-fl-ended:`.
- **`data-fl-countdown-control`** on its pause control (WCAG 2.2.2), the `marqueeControl` fragment's button
  (`_fragments/marquee-control.twig` with `hook: 'countdown'`), named «Pause countdown», `aria-pressed`. It renders
  `hidden` and is left out once ended; pressed, it carries `data-fl-paused`, the mark its Paused look and its icons'
  Inside a paused control look style, as §14's.
- **Runtime behaviour.**
  - At `init` each countdown with a readable end runs once: its pause control shows, and its units show the time left
    (the days as they are, the hours, minutes and seconds padded to two digits), now and each time the time left drops
    a whole second.
  - Where no days unit renders (a preset hides it, at a width or at every width), the hours count every hour left
    (79 for 3 days 7 hours), on the server too when the days unit is hidden at every width.
  - At zero it marks the root `data-fl-ended`, hides the pause control and stops. A countdown taken off the page (a
    preview's server render) stops at its next tick.
  - Pressing the pause control stops it; pressing it again shows the time left at once and runs on.
  - Running `init` again starts only new countdowns.
- **Without the runtime** the block shows the time left at render time, and its pause control stays hidden.

## 17. toc (a Table of contents block)

A Table of contents lists the page's Sections that have an Anchor and marks the link to the one in view; the preset
styles that mark: its link's **Current** look (`resources/runtime/toc.js`, which shares how it finds the current link,
`current-section.js`, with the menu's links, §27; plugin `docs/specs/TOC.md`).

- **Owner:** the Table of contents component (`src/components/toc/templates/default.twig`), its links from the
  `sections` resolver (`render\resolvers\SectionsResolver`).
- **`data-fl-toc`** (valueless) on its `<nav>`, named «On this page».
- **`data-fl-toc-link`** (valueless) on each link, whose `href` is `#<anchor>`, the Section's id.
- **`aria-current="true"`** on the link to the Section in view, set by the runtime. The Current look is
  `aria-[current=true]:`.
- **Runtime behaviour.**
  - Each index has a line: the header's height while it shows (the root's `scroll-padding-top`, §1.1, which stays at that
    height while the header hides on scrolling down), plus the height of the sticky element holding it while it is
    sticky (a Section on the Sticky bar preset), plus 8 px. A Section followed upwards, which brings the header back,
    so lands just below the bar; one followed downwards, with the header hidden, lands lower, never under the bar.
  - On scroll (passive, once per frame), resize and load, the link to the last Section whose top has reached a reading
    line, a fifth of the viewport below its line, is marked, and no other. None is marked while the first Section is
    below it. So a header that hides on scrolling down, which moves the line up, never marks the Section before the one
    followed. A Section that doesn't render at the width (`checkVisibility()`) counts as never reached, and once the page
    is scrolled to its bottom the last Section that renders is marked, though a short one's top never reaches the line.
    An index taken off the page is no longer tracked.
  - A click on its link scrolls that Section's top to its line, smoothly unless reduced motion is asked for. It is
    handled at capture and prevented, so the page's general smooth scroll (§5), which leaves a prevented click alone,
    does not also run and land the Section under the bar, while the page's other click handlers (the nav closing its
    open dropdowns) still do. It then arrives as §5 does: the address takes the fragment and the Section the focus.
  - Running `init` again tracks only new indexes.
- **Without the runtime** each link jumps to its Section, and none is marked.

## 18. popup (the Section's popup variant)

A popup is a Section drawn as a native dialog, a layer above the page out of its flow (`resources/runtime/popup.js`;
plugin `docs/specs/POPUPS.md`). The runtime opens it as a modal and marks it open; its preset styles both looks, Closed and
Appearing.

- **Owner:** the Section's popup template (`src/components/section/templates/popup.twig`): on a page, a Section on a
  Popup preset; site-wide, the Sections of «Library · Popups» (`fl.sitePopups()`).
- **`data-fl-popup`** (valueless) on its `<dialog>`, whose id is the Section's anchor, else
  `fl-section-<blockId>-popup` (§0.4), and whose name is its title's words (`aria-label`), else «Popup».
- **Its options**, from its preset, on the dialog:

  | Hook | Values | Without a valid one |
  |---|---|---|
  | `data-fl-popup-opens` | `link` (a link only), `delay`, `scroll`, `exit` | a link only |
  | `data-fl-popup-delay` | seconds, a whole number | 5 |
  | `data-fl-popup-depth` | the scroll depth in %, a whole number | 50 |
  | `data-fl-popup-shows` | `always`, `session`, `days` | every page view |
  | `data-fl-popup-days` | days between two showings, a whole number | 7 |

- **`data-fl-popup-close`** (valueless) on its Close button, the first element of its panel, so `showModal()` focuses it.
- **`data-fl-open`** on the dialog and on its element children (its panel) while it is open, set by the runtime. Closed
  is its absence (`not-data-fl-open:`), and Appearing is `@starting-style`.
- **Runtime behaviour.**
  - **Opening by a link.** A click on a link whose fragment is a popup's id opens it, and is prevented, so the smooth
    scroll (§5) leaves it alone. Any other open popup closes first. The link is kept, to get the focus back (WebKit
    does not focus a clicked link); for any other opening, what had focus.
  - **Opening by address.** A popup opens when the runtime sets it up while the page's address names it, and on every
    `hashchange` to its id.
  - **Closing:**
    - its Close button;
    - a click on the dialog itself, outside its panel, when the press began there too (a text selection that ends
      outside does not close it);
    - Escape, the dialog's own `cancel`.

    - a link inside it to an element of the page, before the page's smooth scroll (§5) takes the visitor there.

    The dialog's `close` event takes both marks off, whatever closed it, and gives the focus back to what opened it,
    unless the focus already moved to the page (a link to the page arrived there).
  - **Only where it shows.** A popup its preset hides at the width (Visible on, on the dialog itself) is closed again
    at once after `showModal()`, since a modal that doesn't show leaves the page inert; such an opening counts no
    showing for its frequency. A popup taken off the page never opens.
  - **Automatic triggers.** After its delay, at its scroll depth (a passive scroll listener, once per frame; on a page
    too short to scroll, once it has loaded), or when
    the pointer leaves the page by its top edge (`mouseout` with no related target at `clientY` 0). Each fires once per
    page, never while another popup is open, only when its frequency allows it, and never on a page Craft renders for a
    preview (`x-craft-live-preview` or `x-craft-preview` in the address).
  - **Frequency.** `session` keeps a showing in `sessionStorage`, and `days` keeps a timestamp in `localStorage`, under
    `fl-popup:<id>`. Only an automatic opening counts, so a link always opens it. Storage the browser refuses lets it
    show, once per page.
  - **Pinned.** A popup with `data-fl-pinned` (the editor's preview renders it open, not modal) is left alone.
  - Running `init` again sets up only new popups.
- **Without the runtime** a popup stays closed, and its links do nothing.

## 19. motion (an element a preset gives a Motion played When in view)

A preset gives any element a Brand motion (plugin `docs/specs/MOTION.md`): its keyframes and its `fl-motion-<slug>` utility
are the Brand's (`_fl-brand.css`), its timing the preset's variables. Most motions play as the page loads and need no
hook, nor does one played **With the scroll**, which the scroll drives in CSS alone (`fl-scroll-linked`,
`resources/css/motion.css`). One played **When in view** waits for the visitor to scroll to it
(`resources/runtime/motion.js`).

- **Owner:** `fl.attrs()`, on any element whose preset sets its Plays to When in view (`NodeClasses::playsInView()`),
  as it marks a sticky element (§15).
- **`data-fl-motion`** (valueless) on that element.
- **`data-fl-in-view`** on it once it has first scrolled into view (a sixth of it showing, above the viewport's lowest
  tenth), set by the runtime, which then stops watching it. Without an IntersectionObserver it is set at once.
- **`data-fl-motion-ready`** on the root element once the runtime runs.
- **`--fl-motion-index`**, inline, on a staggered item as it comes into view: one its preset's Stagger gives a
  `fl-motion-stagger-*` class, or one that enters with the Brand's Reveal on scroll (`fl-role-media`, `fl-role-block`;
  plugin `docs/specs/MOTION-SYSTEM.md`), whose rules step by the item's Stagger, else the Brand's `--fl-stagger`. Its
  value is its place, from 0, among those the same observer report finds entering with it, in the page's order: for a
  preset's Stagger, the items of its list; for the Brand's reveal, every such part, as a row of cards holds one
  picture in each card. A list scrolled to partway starts at its first visible item and the items past the Brand's stagger span start together
  (`min(index × step, --fl-stagger-span)`). It is the one custom property the runtime writes for a motion; the
  stylesheet's place in the whole list (`:nth-child`) stays for a motion played on load and for a page without the
  runtime.
- **CSS the runtime relies on** (`resources/css/motion.css`, §7): `:root[data-fl-motion-ready]
  .fl-motion-on-view:not([data-fl-in-view])` holds the motion at its first keyframe. So a page without the runtime plays
  every motion on load, and none ever stays hidden. The stylesheet may start a motion before the runtime runs (a deferred
  module on a slow network): the runtime takes one the observer first finds out of view back to its start
  (`getAnimations()`, `currentTime` 0), where the paused state holds it; one already in view plays on.
- **Reduced motion** needs no runtime: a motion's utility plays only under `prefers-reduced-motion: no-preference`.
- Running `init` again sets up only new elements.


## 20. animation (a block's animation in an image slot)

A block's Animation field holds a scene pasted from a design tool, its HTML and its CSS (plugin
`docs/specs/ANIMATIONS.md`), which an image slot that takes one draws instead of the image (`_fragments/image.twig`). Its
CSS animations move on their own, so the scene has the pause control WCAG 2.2.2 asks for
(`resources/runtime/animation.js`).

- **Owner:** the image fragment, on the slots that take an animation (`'animation' => true`: Hero, Content and CTA's
  image, Features' showcase and items, Tabs' and Timeline's media), with the nodes `{node}.animation` (the capsule) and
  the `marqueeControl` fragment's under it, `{node}.animation.pause` and its icons, which a preset styles.
- **The box:** the slot's node `{node}`, a `<div>` holding the capsule and its control.
- **`data-fl-animation`** (rendered empty) on the capsule, which holds the scene in a declarative shadow root
  (`<template shadowrootmode="open">` with its `<style>` and its HTML in `<div class="fl-scene">`, the scene's root), so
  its CSS stays in and the page's stays out; the scene's CSS never names the host, and the capsule's own rules sit in
  a cascade layer declared first (`@layer fl-capsule`), whose `!important` outranks the scene's. The
  runtime sets it to `playing` or `paused`. With a description it is `role="img"` named by it; else `aria-hidden`.
- **`data-fl-animation-control`** (valueless) on the pause control beside the capsule in the box, the marquee's
  control (§14) named «Pause animation», rendered `hidden` and left out where its node is hidden at every width. While
  pressed it carries `data-fl-paused`, which its icons' looks follow.
- **The capsule's own rules** (`animation\Snippet::CAPSULE_CSS`, before the scene's): `contain: layout paint` on the
  host, so nothing the scene draws escapes its box; every animation inside paused while the capsule is `paused`; and,
  under `prefers-reduced-motion: reduce`, paused until it is `playing`. So a scene plays without the runtime, except
  for a visitor who asks for less motion.
- **Runtime behaviour.**
  - At `init` each capsule is attached: one the HTML parser attached stays, and one inserted without it (a server
    render the editor puts in its frame) still holds its template, which becomes its shadow root.
  - Each control shows, pressed when the visitor asks for reduced motion; the capsule is `paused` while its control is
    pressed, else `playing`. With the control left out, it is `paused` under reduced motion, else `playing`.
  - A click or a key on the control flips it. Running `init` again keeps the visitor's choice.
- **`data-fl-animation-trigger`** (`hover` or `item`) on a capsule whose preset plays it on hover (its **Animation
  plays**, the group `sceneTrigger`, plugin `docs/specs/ANIMATIONS.md`), and **`data-fl-animation-item`** (valueless) on
  the item (a manifest node marked `item`) that holds one set to `item`. Both are written by `fl.attrs`.
  - **Where the visitor's pointer hovers and no reduced motion is asked for:**
    - its control stays hidden and the capsule is `paused`;
    - it is `playing` while the pointer or the focus is on its trigger: the capsule itself for `hover`, its item for
      `item`, or the capsule where it sits in no item;
    - it turns `paused` once both have left. Running `init` again keeps a scene whose trigger is still engaged playing.
  - **Elsewhere** (no pointer that hovers, or reduced motion), it behaves as a capsule without the attribute.

## 21. media (an element that draws a picture or a video under its content)

A control that sits over a photo or a video draws its keyboard ring in two tones there, since no single ink holds on every pixel of a picture: the **Focus over an image** look (`mediaFocus`, `src/controls/states.php`), which the shipped button and link styles give the media ring (`Registry::MEDIA_RING`). It answers a mark on the element that draws the picture. The runtime neither sets nor reads it.

- **Owner:** the element of a block whose background is an image or a video (the `background` param of `fl.attrs`), an element whose preset gives it a background image that resolves to an asset, and a node its manifest declares `media` (a hero carousel's section, under which its slides pass, and an import's node that draws the photo or video its buttons sit on, docs/figma/CONTRACTS.md §4). The `<img>` that draws a block's background image (`_fragments/background-video.twig`) is the picture itself and takes none.
- **`data-fl-media`** on that element, written by `fl.attrs` (`NodeClasses::drawsMedia()`), on the site and in the preview: `video` where the block's background is a video, `image` for any other picture (a declared `media` node's included, whatever its pictures are). No template writes it. The look answers either value.
- **The look** is `[[data-fl-media][data-fl-media]_&]:focus-visible:`: the mark named twice, so its rule outranks by specificity the element's own Focus look and a style after the first's (`not-first:focus-visible:`), in whatever order the CSS writes them.
- **With a background video** (`backgroundVideo`, `data-[fl-media=video]:`) reads the `video` value on the element itself: a preset gives the block's content room there (its **Bottom padding**), so the background video's pause control at the bottom right never lies over a picture, a text or a button (`docs/specs/A11Y.md`). The manifest offers it on that element in `editor.states`: Content's and Hero's `section`, CTA's `card`, the Section's `section` and a popup's `panel`. A block that draws a divider at its bottom lifts the background video's pause control above the divider's box (its **Bottom** past the divider's height by the control's own inset), so the control lies over the video it controls.
- **Every control inside** the element counts as over the picture, a card that paints its own ground in front of it included; the two-tone ring holds there too.

## 22. hand-off (a Section whose colours come from the Section before)

A Section preset's **Color from the Section before** (the group `handOff`, plugin `docs/specs/MOTION.md`) gives the
Section the background and the text colours of the Section before it until its top crosses the middle of the screen,
where they change to its own over the Brand's page duration (`resources/css/motion.css`), and back on the way up.
CSS cannot read another element's colours, so the renderer names them (`render\HandOff`).

- **Owner:** `fl.attrs()`, on the root of a page Section whose preset sets the group (`NodeClasses::handsOff()`), with
  its class `fl-hand-off`.
- **`data-fl-before`** on that root: the Background tone of the Section before (`page`, `tinted`, `dark` or `brand`), or
  `none` when there is no colour to hand on. That is the case when either Section paints a picture, a video or a
  gradient, when the block before is one no component draws, and for a popup.
  - The page's first Section takes neither the class nor the attribute: no Section is before it.
  - A Section drawn alone (the editor's preview) hands off from the page.
- **`--fl-before-bg`** and **`--fl-hand-switch`**, inline on that root, unless it is `none`:
  - `--fl-before-bg` is the background of the Section before.
  - `--fl-hand-switch` is the share of the change, 0.01 to 0.99, at which the texts switch, where the texts of both
    tones read best on the blended background.
  - Each also as `-sm`, `-md`, `-lg` or `-xl` at a width where it changes.
- **`data-fl-hand`** on that root, set by the runtime (`resources/runtime/hand-off.js`), unless it is `none`:
  - `own` while its top is above the middle of the viewport, `before` while it is below.
  - Its first report marks `own` every Section whose top is above the bottom of the viewport, so nothing on screen
    changes as the page loads; from then on the middle rules.
  - The observer's root reaches far above the viewport, so a jump to an anchor that passes a whole Section still
    reports it.
- **CSS the runtime relies on** (`resources/css/motion.css`, `grounds.css`):
  - `.fl-hand-off[data-fl-hand="before"]` takes the background before and the ink tokens of the tone before
    (`--fl-before-ink-*`). The nine ink tokens are registered colours (`@property`), so a transition can time them.
  - Under `prefers-reduced-motion: no-preference`, the background changes over `--fl-duration-page`, linear, and the
    inks switch at once after `--fl-duration-page × --fl-hand-switch` into its own colours, `× (1 − --fl-hand-switch)`
    back.
  - Without the runtime, or without an IntersectionObserver, no Section carries `data-fl-hand` and each shows its own
    colours. Under reduced motion the change at the middle is instant.
- Running `init` again sets up only new Sections.

## 23. cursor (a cursor label)

A carousel viewport's or a card link's **Cursor label** (the group `cursorLabel`, plugin `docs/specs/MOTION.md`) names
a label the page's cursor layer shows by a mouse pointer over it, saying what a drag or a click there does. The layer
is a Section on a **Cursor label** preset (the Section's `cursor` variant), placed once in Library · Popups; its look is
that preset's.

- **Owner:** `fl.attrs()`, on a node whose preset sets the group (`NodeClasses::cursorLabel()`), with its marker class
  `fl-cursor-drag` or `fl-cursor-view`, and the Section's `cursor` template for the layer.
- **`data-fl-cursor`** on that node: the label's name, `drag` (a carousel's viewport) or `view` (a card's link as a
  whole, plugin `docs/specs/CARD-LINK.md`).
- **`data-fl-cursor-layer`** on the layer's root, **`data-fl-cursor-label`** on its label, which carries each label's
  text, translated by the template, as **`data-fl-cursor-text-<name>`** (`data-fl-cursor-text-drag`,
  `data-fl-cursor-text-view`). The runtime holds no text of its own.
- **`data-fl-card-link`** on a card's link as a whole: an empty link laid over its card, named by the card's title
  (`aria-labelledby`). The Entries templates write it; the editor's canvas looks through it to the card's content.
- **Set by the runtime** (`resources/runtime/cursor.js`), at most once a frame, while a mouse is over a node with
  `data-fl-cursor` and not over a text, a form field or a control inside it (`p`, `h1`–`h6`, `li`, `blockquote`,
  `figcaption`, `label`, `input`, `select`, `textarea`, `button`, `a`, an editable element; the node itself is never
  one, so a card's link names its own click):
  - **`--fl-cursor-x`** and **`--fl-cursor-y`**, inline on the layer: the pointer's place in the viewport, in px;
  - the label's text, from its `data-fl-cursor-text-<name>`;
  - **`data-fl-open`** on the layer and on its label, removed when the pointer leaves the node, the page or its mouse
    use.
  - Never under `prefers-reduced-motion: reduce`, nor on a device that does not match `(hover: hover) and (pointer:
    fine)`, nor for a touch or a pen. A scroll reads again what lies under a still pointer.
  - In a browser without the `translate` property, which could not move the layer, nothing is bound.
  - A layer with `data-fl-pinned` (the editor's preview, which renders it shown) is left alone.
- **CSS the runtime relies on** (`resources/css/motion.css`):
  - `[data-fl-cursor-layer]` stands at `translate: var(--fl-cursor-x) var(--fl-cursor-y)`;
  - while it carries `data-fl-open`, and the visitor has not asked for reduced motion, it follows over
    `--fl-duration-fast`, `--fl-ease-out`; closed, it moves at once, so it opens where the pointer is.
  - The preset places the layer (fixed at the top left, letting every click through) and fades the label (its Closed
    look).
- Without the runtime, or without a layer on the page, nothing shows; the system cursor is never changed.

## 24. sizes (a picture that covers a box taller than its sizes reckon)

An `<img>`'s `sizes` is a bound of the width it is drawn at, read from its preset (`render/SlotWidths.php`,
`docs/specs/PERFORMANCE.md` §4). A picture that covers its box (`object-fit: cover`) is drawn as wide as the box's height
times its ratio. Where the preset gives that height as a share of the viewport's (a height in vh, a fixed box, or a box
whose height nothing states, such as a Section's background behind its text, reckoned as the viewport's), the bound
holds only while the box is no taller than that share. A Section of long text over a photo is taller on a phone, and
draws the photo wider than its `sizes`.

- **Owner:** the image fragment and the background fragment (`_fragments/image.twig`, `_fragments/background-video.twig`),
  from `fl.imageSizes()`'s `cover` (`SlotWidths::of()`), on an `<img>` with a srcset.
- **`data-fl-cover-ratio`** on that `<img>`: its file's width over its height, to 4 decimals. No other image carries it.
- **Set by the runtime** (`resources/runtime/sizes.js`), once the page is laid out and again whenever the `<img>`'s box
  changes size (a font, a breakpoint, a turned phone), through one ResizeObserver per document:
  - it measures the width the picture is drawn at, the wider of its box's width and its box's height times the ratio,
    its scale counted (`getBoundingClientRect()`);
  - it reads the slot its `sizes` give: the length of the first entry whose media condition matches, as
    `SlotLength::css()` writes it, a rem being 16 px as `SlotWidths` reckons it;
  - where the drawing is wider than that slot, **`sizes`** becomes the drawing's width in whole px, so the browser,
    which selects a srcset's file again when `sizes` changes, takes the file the drawing needs: before its one request
    where it loads lazily, as one more file where it was already loading. Anywhere else nothing is touched, so an image
    whose `sizes` cover its drawing loads what it did.
  - A box of 0 (hidden on this breakpoint) and a `sizes` it cannot read are left alone. An `<img>` the page removes
    (the editor's preview, on each server render) is no longer watched.
- Without the runtime, or without ResizeObserver, `sizes` stays the server's.

## 25. progress (the Brand's scroll indicator)

The Brand's **Scroll indicator** (plugin `docs/specs/MOTION-SYSTEM.md` §5, §7.1) draws how far the page has scrolled: a
1px line or a bar under the header, a side rail, or a percentage. Its look is the Brand's (`_fl-brand.css`, the
`fl-sys-progress` rules); the runtime gives it the measure (`resources/runtime/progress.js`).

- **Owner:** `RenderEngine::renderGlobal()`, after the first global of the request that is a header (it holds
  `data-fl-nav`, §1), while the Brand's Scroll indicator is 1px line, Bar, Side rail or Percentage. With it on Auto
  or None, nothing is drawn.
- **`data-fl-scroll-progress`** (valueless) on the indicator, `<div class="fl-sys-progress" aria-hidden="true">`,
  holding `<span class="fl-sys-progress-fill">`, or for the percentage
  **`data-fl-scroll-percent`** on `<span class="fl-sys-progress-text">00%</span>`.
- **`--fl-scroll-progress`**, inline, on the indicator: the page's scroll over the height it can scroll, from `0.0000`
  at its top to `1.0000` at its bottom (0 for a page that cannot scroll), written by the runtime as the page loads, and
  on each scroll and resize, once per frame. It is a measure, like the header's height (§1), which no designer chooses.
- **The percentage's text** is the same measure in whole percents of at least two digits, `00%` to `100%`.
- **A press on the indicator** scrolls the page at once to the share of its height under the pointer (a primary
  button), and a drag follows it, with **`data-fl-dragging`** on the indicator until the press ends. Only the side rail
  standing in for the browser's scrollbar takes the pointer (its Brand rules, `BrandMotionSystem::RAIL_SCROLLBAR`);
  every other indicator lets it through, so the runtime binds every one alike.
- Without the runtime the indicator stays at its start: an empty line, `00%`.

## 26. pace (the Brand's scroll speed)

The Brand's **Scroll speed** (plugin `docs/specs/MOTION-SYSTEM.md` §5, §7.3) is Native, Gentle smoothing or With
inertia. For the last two the Brand writes **`--fl-sys-pace`** on the root, a share between 0 and 1 (its value
`paceSmooth` or `paceInertia`), inside its `prefers-reduced-motion: no-preference` query, so a visitor who asks for reduced motion
never has it. The runtime (`resources/runtime/pace.js`) reads it on the root as a glide starts, and needs no markup.

- A turn of the mouse wheel is prevented and moves where the page heads by its delta (a line counted 16 px, a page the
  viewport's height), within the page; each frame then scrolls the page that share of the way left, and lands once it is
  less than 0.6 px away.
- It takes only a vertical turn of a wheel where the pointer is fine (`(pointer: fine)`). Touch, keys, a pinch (Ctrl), a
  sideways scroll (Shift), a wheel over an element that can still scroll that way, an open dialog and a locked page (the
  root's overflow hidden, as an open popup leaves it, §18) stay the browser's.
- A scroll it did not make (find in the page, a script), a pointer pressed (a link to a Section, the scrollbar), a key,
  a touch or the visitor asking for reduced motion ends the glide where the page stands, so every jump to a Section
  (§17, the smooth scroll) and the keyboard work as without it.
- A link to a Section of the page (§5) glides there the same way (`glideTo()`), to where `block: 'start'` stops it,
  unless the Brand's `--fl-sys-link-glide` is `0`, which lands it at once.
- Without `--fl-sys-pace`, or without the runtime, the wheel is the browser's.

## 27. current (a menu link the Brand marks as the current one)

The Brand's **Navigation hover** (plugin `docs/specs/MOTION-SYSTEM.md` §5, §7.4) draws its underline, centred line,
dot or solid block on a menu link while it is hovered, focused or current. The runtime marks which one is current
(`resources/runtime/current-section.js`, which the table of contents shares, §17).

- **Owner:** `fl.attrs()`, on an element whose preset gives it the part **Menu link** (`hoverRole` `nav-link`, the
  class `fl-role-nav-link`), while the Brand's Navigation hover is Underline, Centred line, Active dot or Solid block.
- **`data-fl-current`** (valueless) on that element.
- **`aria-current="true"`** on the menu's link to the Section in view: of the links of one nav (`<nav>`) to a Section
  of this page, written `#<id>` or as the page's address with it (`/#faq` on the Home, as a site-wide header writes
  it), the link to the last Section whose top has reached the line below the header, as a table of contents' (§17); the
  runtime removes it from the nav's other such links, and moves it on each scroll and resize, once per frame.
- **`aria-current="page"`** on a link to this page itself (its origin and path, no fragment), set once as the page
  loads; a link that already carries `aria-current` keeps it. A link to another page is left alone.
