# A card linked as a whole (2026-12-18)

Roadmap #447, for the version after 1.13.0. It follows the cursor label (#369 4A, `MOTION.md`), whose «View» waited
for a card a click anywhere opens. Plugin schema 2.28.0.

## What was missing

An Entries card linked to its entry only through its button, «Read more» or «View project». Portfolio Grid hides that
button, so its tiles linked nowhere, while their picture dimmed under the pointer as if they did. A visitor expects a
card of a list of posts or projects to open its page from anywhere on it: its picture, its title, the space between.

## What it does

- **One element per card.** Each Entries card has a **Card link** (`link`): the item of Cards, Portfolio and Featured's
  grid. Featured's card has its own, **Featured card link** (`featuredLink`).
  - An empty `<a>`, the card's last element, a sibling of its content, never wrapping it. The template writes it inside
    `{% block item %}`, so a site template that overrides the block owns its card whole.
  - Its `href` is the entry's URL (`item.url.attrs()`), so a middle click, a new tab and the context menu work as on
    any link.
  - It carries `data-fl-card-link`, which the editor's canvas reads (below).
- **Named by the card's title.** The link holds no text: `aria-labelledby` names the title's id, which the template
  writes on the title only while the link draws: `fl-entries-<blockId>-title-<n>` (`fl-entries-<blockId>-featured-title`
  on Featured's card), as the FAQs name their headings.
  - A screen reader reads one link per card, named by its title, never the whole card's texts as one name (WCAG
    2.4.4, 4.1.2). The name is the visible title (2.5.3), and a page translator translates it with the title, which an
    `aria-label` would miss.
  - An entry with no title or no URL draws no link.
- **Its starting look** (the manifest's `initial`, `component.php`'s `$cardLink`): position absolute, inset 0, its
  corners `inherit`, the card's own at every breakpoint and after any edit.
  - The last positioned element of the card, it lies over the card's content, Portfolio's title and category laid over
    the picture included, so a click anywhere on the card follows it.
  - Hidden in a new preset (`'hidden' => true`, P8).
- **Its focus ring is drawn inside the card's edge** (`focusRing: 'media-inside'`, `Registry::MEDIA_RING['inside']`):
  a 2 px black outline along the inside of the edge and a white band 2 px wide within it (the inset box shadow's 4 px,
  under the outline).
  - The card clips with Overflow hidden, which cuts a ring drawn outside.
  - The edge runs over the picture and over the card's ground, where no single ink holds 3:1, so the ring is the two
    tones 21:1 apart (C40). In forced colours the outline stays.
  - KeyboardLooks reads the declared ring as it does every control's (`KeyboardLooksUpgrade::facts()`: inside, media).
- **Hover and focus are the card's.** The pointer and the keyboard focus on the link are on the card: the card's Item
  hover looks apply, and their Item focus twins (`fl-focus-visible-within`) as the link takes the focus. Nothing new
  draws them.
- **One tab stop per card** where the card's button is hidden. Shown, the button is a second link to the same page,
  the preset's choice. It lies under the link, so a click on it follows the link, to the same place.
- **A control that keeps its own click** lies above the link: **Position** relative and a **Stack order** above it.
  The library's cards hold none; a site template's card may.

## It draws only where it covers its card

`NodeClasses::covers($id)` holds when the link's position is absolute at base and at every breakpoint it sets, and its
card's is set at base and is never static. The templates draw the link only then, and the title's id with it.

- **Why:** an absolute link in an unpositioned card covers the nearest positioned ancestor, the Section, with the last
  card's link taking every click on it. A link that is not absolute is an empty, ringless tab stop in the card's flow.
- **Failing closed** draws the card as before.
- A new preset positions the card (`position: relative`): Portfolio's already did, Cards', Featured's grid items and
  Featured's card (`featuredWrapper`) gained it.

## The shipped presets

- **Portfolio Grid shows the link** (the owner, 2026-12-17): its tiles open their project from anywhere on them, their
  button still hidden.
- **Blog Cards and Featured + Grid keep «Read more»** and state the link hidden with its starting look, their cards
  positioned, so showing it is one switch.
- None sets a Cursor label: the site chooses.

## The cursor label «View»

The Cursor label group (`cursorLabel`, `MOTION.md`) gains **View** (`view`, marker `fl-cursor-view`).

- **Where it is true:** over a card's link as a whole, where a click anywhere opens the card. The profile `card:link`
  (`tag:a`'s groups and `cursorLabel`) offers it, beside the carousel's viewport (`carousel:viewport`). The group has no
  list of values per profile, so each offers both names; the help says where each is true.
- **The words:** the layer's template translates «View» into `data-fl-cursor-text-view`, as «Drag».
- **The runtime** (`cursor.js`, HOOKS.md §23): the hook itself is never quiet. It stays away from a text, a form field
  or a control inside the hook, and over a card the pointer is on the link, the hook, whose click the label names. A
  control raised above the link lies outside it, so the label closes there.

## The editor's canvas looks through it

The link lies over the card, so a click on the card in the preview would always select the link. The frame
(`resources/editor/src/frame/bridge.ts`, `hooks.ts`'s `pickedAt()`) takes instead the topmost element beneath a
`data-fl-card-link` element at the pointer (`elementsFromPoint()`), for a click and for the hover outline; a pointer
moving over the link picks again at most once a frame, since it stays on one element, and the
hover outline changes only when the picked node does. The tree selects the link itself, and
with nothing beneath, a click selects it.

## Stored presets (plugin schema 2.28.0)

`m261218_003200_fl_entries_card_link` gives every stored Entries preset of Cards, Portfolio and Featured each card link
it lacks, hidden with its starting look (`CardLinkUpgrade::VALUES`, frozen), and its card `position: relative` where it
sets none, so it draws as before. A stored preset that lacked the node would otherwise show it (absent is shown), as
for 2.14.0's added nodes and 2.18.0's marquee control.

- It runs once, through `ConfigRewrite`, writing Project Config only while the files are below 2.28.0; an import of a
  preset file of an earlier schema takes it (`SettingsUpgrades::SINCE`).
- A stored Portfolio Grid unmodified since install takes the link hidden, and presets/install then brings the shipped
  file's shown link, a shipped design change.
- `safeDown()` refuses, naming the snapshot `pre-entries-card-link`. The version that carries it goes out as a beta
  first, on the canary.

## What it does not build

- **Other cards.** Feature, Columns, Pricing, Timeline and Tabs carry a link per item from content, a call to action
  with its own label, not «open this card». Testimonials, Brands and the Carousel's slides link nowhere. Each is a card
  of its own if wanted.
- **A link wrapping the card:** controls nested in a link are invalid, and the whole card would be its name.
- **A scripted card click** that would leave the card's texts selectable: the known cost of a covering link is that a
  mouse cannot select them.
- **A list of Cursor label values per profile.**
- **A Cursor label set by a shipped preset.**

## Checks

- **Render** (`tests/Render/Components/EntriesTest.php`, «a card linked as a whole»): one empty last link per card to
  its entry, named by its title's id, unique across two lists on a page, no link in a link; Featured's card; the hidden
  link drawing what the card drew before; no link with a static card, a card not placed, a link not absolute at one
  breakpoint, or an entry with no title or no URL; every shipped preset that shows it.
- **The cursor label** (`tests/Render/CursorLabelTest.php`, `tests/runtime/cursor.test.js`): `view` on a card's link,
  the two offering profiles, the hook itself never quiet.
- **The canvas** (`resources/editor/tests/frame/bridge.test.ts`): a click and a move over the link pick the node
  beneath, and the link with nothing beneath.
- **The upgrade** (`tests/Presets/CardLinkUpgradeTest.php`) and the manifest (`tests/Manifest/Components/EntriesTest.php`).
- **In browsers** (the tests session's specs on the E2E fixture site): a click anywhere on a linked card follows it, a
  Tab reaches one link per card named by its title with its ring inside the edge, a raised control keeps its click,
  and «View» shows over the card and not over that control.
