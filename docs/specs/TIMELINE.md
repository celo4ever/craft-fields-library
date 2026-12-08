# Timeline (record, 2026-11-26)

Phase 3 of the Divi sprint (popups, sticky on any element, shape dividers, countdown, timeline and table of contents,
built for v1 after `docs/internal/roadmap/DIVI-STUDY-2026-11.md`).

## Why

Divi 5.5.2 ships a Timeline: a vertical run of events along a line, each with a date, a title, a text and optionally an
image and a button, on one side or alternating left and right. Fields Library had no such module. Building one from the
Features or Content blocks loses the line, the markers and the alternation.

## The content model

Every field is an instance of a kit field, as Tabs' are. The site migration is `m261126_000001_fl_timeline_module`, and
the install bundle carries the same model. The layouts follow the entry editor's rule: one «Content» tab.

| Entry type | Fields |
|---|---|
| `fl_timeline_module` «Timeline» | Preset (`fl_timeline_dropdown`), the heading (`fl_section_titles`), Events (`fl_timeline_events`, cards, «New event»), Title tag |
| `fl_timeline_event` «Event» | When (required, «A date, a year or a step»), Title, Text, Image (an image or a video), Button |

**When is a text.** The editor writes it as visitors read it (`2016`, `March 2024`, `Step 1`), so the module never
formats a date.

## The component

`src/components/timeline/`: one variant, `default`. The events are an ordered list along a decorative line:

- `section`
  - `heading`
  - `events`
    - `track`: the line
    - `list` (`ol`)
      - `event` (`li`, `item`)
        - `marker`
        - `when`
        - `card`
          - `title`
          - `text`
          - `media`
          - `button`

- The line and the markers are `aria-hidden`, and the list reads in order.
- An event's empty field renders no element.
- The title's tag is its preset's.
- The editor repeats the events, 3 by default, 1 to 12.

## The even item looks

Alternation needs a list item's look on even positions, and the look of what an even item holds (its marker on the
other side of the line). Two states join `first` and `last` (`src/controls/states.php`):

- **Even item**, `even`, `even:`: a node the manifest marks `item` takes it (`Registry::POSITION_STATES`).
- **In an even item**, `inEven`, `group-even/item:`: a node inside an item takes it, as it takes the item hover
  (`Registry::ITEM_STATES`). The item becomes the named group `group/item` where a node inside it uses one.

**Groups.** They are taken by the groups that lay a list out:
- the paddings, margins and border widths;
- `flexDirection`, `justifyContent`, `alignItems`, `alignSelf`, `order` and `colStart`;
- `textAlign`;
- the insets;
- `translateX`.

**In the editor.** They share the tab **Even item**, with «Activates on: This element | Its item». The tab shows only
on a node that can take one of them, and the preview forces nothing, since its second item is even. Any list can
alternate with them, Features' cards for one.

## The presets

Each meets the layout contract, and its texts and line draw with the ink tokens, so a Timeline reads inside a dark
band.

- **One side** (the default):
  - the events in a centred column of `3xl`;
  - the line at the left, each marker centred on it by the same inset and `translateX(-50%)`;
  - when, title, text, image and button stacked.
- **Alternating:** from `md`, on the full content width:
  - the line at the centre;
  - each event half the width;
  - odd ones on the left, right-aligned, their marker at their right edge (`right: 0`, `translateX(50%)`);
  - even ones on the right (`md:even:ml-auto`, left-aligned), their marker at their left edge
    (`md:group-even/item:left-0`).

  On phones it is One side.
- **Compact:**
  - a centred column of `2xl`;
  - when in a 96 px column, right-aligned;
  - the line and markers at its edge;
  - the title and text beside it;
  - no image.

## Not built

- A horizontal timeline.
- An icon per event in its marker.
- Events read from a channel's entries.
- Odd-specific states: the base look is the odd items'.
- A line drawn as the page scrolls.

## Verification

- **Pest:**
  - `tests/Controls/EvenStatesTest.php`: the states, their groups, the compile, the validator's rules and the item's
    group;
  - `tests/Manifest/Components/TimelineTest.php`: the wiring, the tree, the props and the presets;
  - `tests/Render/Components/TimelineTest.php`:
    - the ordered list in order, the line and markers hidden from assistive technology;
    - no element for an empty field;
    - the title tag;
    - Alternating's classes;
  - the goldens of the three presets, every other golden unchanged;
  - the content model counts.
- **Vitest:** the offering of the two states, the item's group, the preview forcing nothing, and the tab lists.
- **fields-library-web:**
  - after `craft up` (snapshot `pre-timeline-module`) and `presets/install` (three added), the Home is identical but
    for its asset hashes;
  - `css/verify` reports 0 missing.
- **The fixture site:** reset from clean and seeded, with a Timeline on Alternating with four events on
  `/fixture-kit`.
- **Browser:** `tests/e2e/specs/S-timeline.spec.ts`, 30 of 30 in Chromium, Firefox and WebKit over five runs, at
  1280 and 375 px:
  - the events read in order;
  - each marker is centred on the line within 1.5 px;
  - from md, odd events lie left of the line and even ones right of it;
  - on phones, every event lies right of it.
- **The owner's review:** screenshots of the three presets at 1280 and 375 px.
  - One side, first drawn on the full content width, made each image nearly 700 px tall.
  - It and Compact now centre a readable column; Alternating keeps both halves.
