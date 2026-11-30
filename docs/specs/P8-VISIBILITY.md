# P8 · Visibility per element: no more "Whole preset" switches

Written in P8, 2026-10-19. Owner request: in Columns · Feature row, the Visibility section offered "Show icon" and "Show button" whatever element was selected, as a "Whole preset" block; selecting the Chip should show the Chip's own visibility, and hiding the icon should mean selecting the icon and hiding it. Branch `node-visibility` in both repos.

**Rollback:** the DDEV snapshot `pre-node-visibility`, together with the code before the branch (plugin `a64cca8`, site `37b112e`).

## 1. Owner decisions

| Topic | Decision |
|---|---|
| The control | **Visible on: one chip per breakpoint** (Base, sm, md, lg, xl), each with an eye. A chip shows or hides the element at that breakpoint alone, so hiding it on mobile only, or on desktop only, is one click, as Divi's "Disable on" or Framer's per-breakpoint Visible. |
| The tree | **An eye on every layer**, as in Figma, acting on the breakpoint being previewed. A layer hidden there is dimmed with a closed eye. |
| Opacity | **Next to Visible on, in Visibility**, as Figma's Layer section and Framer's Styles. It keeps its hover value. |
| Settings that are not visibility | They belong to the element they act on (the carousel options on the slider, sticky on the nav, the icon on the button style) and show only while it is selected. |

## 2. Findings (evidence → fix)

| # | Finding | Evidence | Fix |
|---|---|---|---|
| V1 | The panel offered every manifest toggle and option on every node | `buildPanel` put them in their section in the Base tab, with or without a node (`panels/model.ts`), under a "Whole preset" caption | Toggles, options and refs name the nodes they belong to (`node`) and show only there (§4) |
| V2 | No element could be hidden on its own | No registry group was in the Visibility section; `containerDisplay: none` existed on 8 of 17 profiles and shared its slot with flex or grid | The `visibility` group, on every node (§3) |
| V3 | 31 of the 45 toggles were node gates | A gate removed a node and its subtree through `c.visible()`; the link lived on the node (`gate`, heading `childGates`) | The gates became the visibility of their nodes; the migration keeps the HTML (§5) |
| V4 | Hiding at a breakpoint needs no knowledge of the node's display | `hidden md:flex` would need the node's own display to show it again | Range classes with `!important` (§3) |
| V5 | The lg tab previewed xl values | The lg preview width was 1280 px, the xl min-width, so `xl:` classes applied on the lg tab | lg previews at 1024 px; the registry refuses a preview width outside its breakpoint's range |
| V6 | The load-more guard hid a wrapper that was not a node | `{% if c.visible('loadMore') %}<div class="mt-10 text-center">` in the three entries templates | The wrapper is the `loadMoreRow` node |

Checked in Tailwind 4.3.0, the site's: `hidden!`, `max-md:hidden!`, `md:max-lg:hidden!` and `lg:hidden!` compile to `display: none !important` inside their media query. Without `!`, `hidden` loses to `inline-flex` (same variant, alphabetical order).

## 3. Registry

- **`visibility`** (`groups/effects.php`, before `opacity`): label "Visible on", section `visibility`, widget `visibility`, values `visible` (blank class, the neutral value) and `hidden` (`hidden!`), responsive.
- **Two group keys:**
  - `ranges`: the value per breakpoint compiles to one token per run of breakpoints sharing a value other than the neutral one, under the run's range. Validation: responsive, no states, no box model, exactly one neutral value (blank class) and at least one other.
  - `universal`: `ManifestLoader::allowedGroups()` appends the group to every node, explicit `controls` lists included (after its own groups).
- **Compile** (`Compiler::rangeTokens()`, `compile.ts rangeTokens()`, token for token): each breakpoint takes the value set at it or below it (neutral below base); a run starts with the first breakpoint's prefix unless it starts at base and ends with `max-<next>:` unless it reaches the last breakpoint.

  | Value | Classes |
  |---|---|
  | `hidden` | `hidden!` |
  | `{md: hidden}` | `md:hidden!` |
  | `{base: hidden, md: visible}` | `max-md:hidden!` |
  | `{md: hidden, lg: visible}` | `md:max-lg:hidden!` |
  | `{base: hidden, sm: visible, md: hidden, lg: visible, xl: hidden}` | `max-sm:hidden! md:max-lg:hidden! xl:hidden!` |

- **Canonical form:** the normalizer (PHP and TS) keeps only the keys where the value changes, so each set of hidden breakpoints has one stored value; a neutral scalar is dropped.
- **Parser:** a range group has whole-value candidates, one per assignment that emits tokens, so every compiled set parses back to its canonical value.
- **Fixture:** `compile-vocabulary.json` holds the 32 assignments of `visibility` and three normalize cases.
- **Opacity** moves to the Visibility section.

## 4. Manifests, renderer and editor

**Manifests:**
- **Gone:** the 31 gate toggles, the node key `gate`, and the fragment parameters `gate` and `childGates` (Heading, Button, Image, Links). The heading fragment takes `hidden`, the parts a new preset starts hidden.
- **`node`** on toggles, options and refs: one id or a list, by default the variant roots; each id must belong to some variant (`unknown_node`). The toggle's default section is now `default`.
- **`hidden`** on nodes: a new preset (CP create with no source, the no-preset render) starts with it hidden. Used by the content subtitle, the entries load-more row and the featured section CTA, which were the three toggles off by default.

| Setting | Owner nodes |
|---|---|
| carousel dots, arrows, wrapAround, autoPlay | `wrapper` (the slider) |
| hero-carousel, the same four | `section` |
| nav sticky, hideOnScroll, bgOnScroll | `nav` (the root) |
| nav openMode, dropdownAnimation | `dropdown`, `dropdownPanel` |
| nav ctaMobile ("Show in the mobile bar") | `cta` |
| footer social, socialBottom ("Show in the logo column", "Show in the bottom bar") | `socialIcon` |
| section spacing | `section` |
| button-style and link-style icon, iconPosition | `button`, `link` |
| testimonials card (ref) | `section` and the nodes holding the cards: `container`, `track`, `trackReverse`, `grid`, `col1`–`col3` |

**Renderer:** `c.visible(id)` is true unless the node's visibility hides it on every breakpoint; a template that guarded a gated node now leaves it out the same way, so the site HTML of every page is byte-identical. A node hidden only on some breakpoints renders with its range classes.

**Editor:**
- **Panel:** toggles, options and refs only on their nodes, as ordinary rows; no "Whole preset" caption; no settings without a selection.
- **`VisibilityChips`:** edits the whole value through `setGroupValue` (one undo step per click); the label's reset clears the group.
- **Notice:** "hidden on <breakpoint>" with Show it here, or "inside X, which is hidden" with Select it.
- **Tree:** `hiddenMap()` replaces `gateMap()`; each row has an eye (`data-action="visibility"`) shown on hover and always on a hidden row, disabled when read-only. The focused row's eye is the next tab stop after it, and its name says the action (`Show …`, `Hide …`) with no pressed state.
- **Presets listing:** the section grid's With/Without heading switch reads the visibility of the `heading` node.

## 5. Data

- **`VisibilityUpgrade`:** the gate map frozen from the manifests at schema 2.2.0 (component → variant → toggle → nodes; `loadMore` → `loadMoreRow`). A gate that was off hides its nodes in the preset's variant; every gate leaves the toggles, also one whose variant has no node for it (feature list and split `button`, entries portfolio `description`).
- **Migration `m261019_000400_fl_node_visibility`** (schema 2.3.0) through `ConfigRewrite`, the loop it now shares with `m261019_000300_fl_hover_model`. On this site it upgraded 47 presets, every one still unmodified; `presets/install --dry-run` reports 65 unchanged. The P7 migration also applies the visibility upgrade to what it rewrites, since the current manifests no longer know the gates. `safeDown()` refuses.
- **Shipped presets:** the 47 JSON files with gates are upgraded the same way.
- **Import and validate** upgrade a payload exported before P8 and say so (warning `visibility_upgraded`).

## 6. Verification

- Pest 1344, Vitest 4149, vue-tsc clean.
- Render goldens: the site output is unchanged; the preview output of the two entries presets that show "Load more" gains the `loadMoreRow` hooks.
- The HTML of `/`, `/engine`, `/section`, `/fl-showcase` and `/modular` is byte-identical before and after the migration.
- Playwright: read-only 104/104 (every variant: settings reachable only from their nodes, a node hidden on every breakpoint from its chips and back), write 46/46 (every variant: a node hidden on tablet only, saved, reloaded, its `md:max-lg:hidden!` kept, restored); then `db.sh restore`, `project-config/write` and a clean `project-config/diff`.
- `css/verify`: 0 missing (the safelist gains `hidden!`).
