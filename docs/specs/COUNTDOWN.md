# Countdown (record, 2026-11-26)

Phase 4 of the Divi sprint (popups, sticky on any element, shape dividers, countdown, timeline and table of contents,
built for v1 after `docs/internal/roadmap/DIVI-STUDY-2026-11.md`).

## Why

Divi ships a Countdown Timer: the days, hours, minutes and seconds left until a moment, for a launch or a sale, and
what shows once it has passed. Fields Library had no such module, and no field that holds a date and a time.

## The owner's decision: WCAG 2.2.2

A countdown updates itself every second beside other content, and on a marketing page it is not essential. So it meets
2.2.2 as the moving blocks do (`A11Y.md` §7):
- **A pause control** beside the numbers, which every shipped preset shows. Pressed, the numbers stand still; released,
  they catch up at once.
- **A preset may hide it.** It then no longer meets 2.2.2, as the marquees.

## The content model

One block, no list. The site migration is `m261126_000002_fl_countdown_module`, and the install bundle carries the same
model. Its layout follows the entry editor's rule: one «Content» tab.

| Entry type | Fields |
|---|---|
| `fl_countdown_module` «Countdown» | Preset (`fl_countdown_dropdown`), the heading (`fl_section_titles`), **Ends at** (`fl_date_time`, required, «in the site's time zone»), **Message when it ends** (`fl_simpleLabel` as `endedText`), Button (`fl_link`), Title tag |

`fl_date_time` is the kit's new date field: a Craft Date field with a date and a time, in 5-minute steps, in the site's
time zone and stored in UTC.

## The date prop

A new prop type, `date`, resolves to `render\views\DateView`:
- `site()` reads a Date field's value;
- `fromPlaceholder()` reads a time from now (`+3 days 7 hours 25 minutes`), so the preview always counts down, or a
  moment;
- `iso()` gives the UTC ISO time the runtime reads;
- `parts()` gives the time left at render time: the days as they are, the hours, minutes and seconds padded to two
  digits, and zero in every unit once it has ended;
- `ended()` says whether that moment has passed.

The render time comes from the engine's clock (`RenderEngine` `$clock`, the current time when none is given). The tests
freeze it (`RenderHarness::clock()`), so a countdown's golden renders the same every run.

## The component

`src/components/countdown/`: one variant, `default`.

- `section`, the runtime's block (`data-fl-countdown`, `data-fl-countdown-end`, and `data-fl-ended` when it had ended
  at render time)
  - `heading`
  - `clock`
    - `units` (`role="timer"`)
      - `daysUnit`, `hoursUnit`, `minutesUnit` and `secondsUnit`, each holding its number (`data-fl-countdown-unit`)
        and its label
    - `countdown.pause`: the `marqueeControl` fragment, placed inline
  - `message`: only with a text
  - `button`

- **Hiding units.** Each unit is a node of its own, so a preset may hide the seconds; the runtime updates the units
  that render.
- **The pause control** is the moving blocks' fragment. Its template now takes the runtime's hook and the control's
  name as include parameters, defaulting to the marquee's, and its `place` now replaces the starting values where they
  share a group. Brands' and Testimonials' markup is byte-identical (their goldens unchanged).
- **Labels.** «Days», «Hours», «Minutes», «Seconds» and «Pause countdown» are in the translation catalogue.

## The message is published with the page

The runtime shows «Message when it ends» at zero, so the server renders it into the page from the start, hidden by its preset's Ended look until then. Its help says so, so that nothing secret goes in it (launch decision 10, `SECURITY-REVIEW-LAUNCH-2026-11.md` B1; site migration `m261127_000001_fl_countdown_message_help`, the install bundle). Rendering it only once ended would need the runtime to fetch it, or to reload the page, at zero: a mechanism this Low finding doesn't call for.

## The Ended states

`ended` («Ended», `data-fl-ended:`) and `inEnded` («Inside an ended countdown», `in-data-fl-ended:`) join the runtime
states.

- **Groups:** every group that takes the others takes them.
- **Nodes:** a node takes them where the manifest's `editor.states` names it (the section, and inside it the heading,
  clock, units, message and button).
- **In the editor:** their tab is **Ended**, «Activates on: This element | Its countdown», and the preview forces the
  mark (`frame/bridge.ts`).

## The runtime

`resources/runtime/countdown.js`, `HOOKS.md` §16:
- each countdown runs once;
- it shows its pause control;
- it writes the time left now and each time it drops a whole second, just past the edge, so a unit never shows a
  second too many;
- at zero it marks the block ended, hides the control and stops.

## The presets

Each meets the layout contract, and its texts draw in their own type and ink tokens. A preset's element that holds the
content paints no background, so a band behind a countdown is its Section's (`band-*`).

- **Boxes** (the default): each unit a card, its number large in tabular figures over its label in small capitals; the
  pause control after them.
- **Inline:** large numbers in a row, a thin rule between units.
- **Banner:** the heading at the left and the clock and button at the right from `md`.

**Phones.** On a phone the four units keep one row: smaller numbers and padding, and labels without extra spacing.

**Ended look, in all three:** the clock goes (`inEnded` display none) and the message shows.

## Not built

- Evergreen countdowns, which start per visitor.
- A countdown to a moment read from an entry, such as an event's date.
- Hiding the whole block once it ends: a preset hides what it wants through the Ended look.
- Redirecting when it ends.

## Verification

- **Pest:**
  - `tests/Render/DateViewTest.php`;
  - `tests/Manifest/Components/CountdownTest.php`;
  - `tests/Render/Components/CountdownTest.php`:
    - the hooks, the end in UTC and the time left at render time;
    - the timer and the labels;
    - the pause control hidden, named and unpressed;
    - a countdown already ended marked by the server, without a control;
    - the message only with a text;
  - the Ended states in the registry pins;
  - the three presets' goldens; every other golden unchanged, the marquees' included;
  - the content model counts.
- **Vitest:** `tests/runtime/countdown.test.js`, with fake timers:
  - the first write and each whole second;
  - the end, its mark and the stop;
  - pause and resume catching up;
  - a hidden unit;
  - init twice;
  - an ended or unreadable block.
- **fields-library-web:** after `craft up` (snapshot `pre-countdown-module`) and `presets/install` (three added), the Home is
  identical but for its asset hashes; `css/verify` reports 0 missing.
- **The fixture site:** reset from clean and seeded, with a running and an ended Countdown on `/fixture-motion`.
- **Browser:** `tests/e2e/specs/S-countdown.spec.ts`, 45 of 45 in Chromium, Firefox and WebKit over five runs:
  - the running countdown ticks;
  - its pause control stops and resumes it, by pointer and by keyboard;
  - the ended one is marked by the server, its message shown, its units and control not.
- **The owner's review:** screenshots of the three presets running and ended at 1280 and 375 px. Boxes and Inline
  wrapped to three and one units on a phone, and now keep one row.
