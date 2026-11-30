# J6: tabs from a set with an `Active` property

Part of D11's J6 (PLAN §27): «a section with an `Active` property becomes a tabs component with runtime JS (the owner's approved proposal)». The runtime is done (`resources/runtime/tabs.js`, HOOKS.md §9). This document is the importer's side.

## 1. What Figma declares (the prepared Ilumnia sets)

The rule is DESIGN-CONTRACT's tabs rule, as `figma-prepare/references/design-rules.md` states it: one section with an `Active` variant property that changes only visibility and the selected look. Each option is a tab, in option order.

| Set | Options | Triggers | Panels |
|---|---|---|---|
| Steps (291:1214) | Discover, Design, Develop | `Body/Selector row/<option>`: three `Card / Step` instances. Each is `State=Selected` in its own option and `State=Default` in the others: black fill, white texts. | `Body/Panels/Panel / <option>`: three `Phase panel` instances, each visible in its own option only. |
| Benefits (265:194), **out of scope** (owner, 2026-10-20: a pinned scroll sequence, not tabs: the screen stays fixed while the scroll advances through the three screens) | Modular, Easy, Grow | `Aside/Navigation/Benefit label` ×3 (matched by rank). Each is `State=Active` in its own option: white label and marker instead of grey. | `Background / <option>` (absolute) and `Items/Item / <option>`, each visible in its own option only; `Aside/Content/Logo`, visible in Easy only. |

These are the only differences between the options (a Desktop diff of every layer; the Mobile and Tablet options are built the same way).

## 2. Decisions

| # | Topic | Decision |
|---|---|---|
| T1 | Which sets | A variant property named `Active` (or `Tab`) makes the set a tabs component. Its options are the tabs, and key k is option k (1-based). It is a role, like Breakpoint and State: it gives no style presets (I4i). |
| T2 | The tree | Each version is the union of its options' layers, in the order of the first option's whole tree (its hidden layers included), so the panels keep Figma's order. A layer visible in every option is ordinary. A layer visible in one option only is that tab's **panel**: its outermost layer is marked, and its descendants belong to it. A layer visible in some options but not all is reported (`interpret.tabs.panel`), and kept as the first such option's panel. A layer hidden in the first option and kept as a panel is not reported as left out. |
| T3 | Triggers | A layer present in every option whose instance variant differs in exactly one option is that option's **trigger** (Steps' cards, Benefits' labels). With two options every trigger swaps variants, so the triggers are taken in tab order: the selected variant is the one the first trigger has in the first option. Its base look is taken from an option where it is inactive. Its look in its own option is its **active** look, recorded like a hover (I4b), for it and for its descendants. |
| T4 | The active look | Two new registry states, both given to every group that takes `hover`: `active`, with prefix `data-active:`, for the trigger itself (the runtime sets `data-active` on it); and `activeTab`, with prefix `in-data-active:`, for the trigger's descendants. Translate decides them as it decides the hover. The editor shows them in an «Active» tab, which only tabs components get, as only modules and globals get the component hover (P9). `SettingsValidator` (`state_not_allowed`) and the editor's `changeProblem` refuse an active look value on a component without tabs. |
| T5 | Lists | Triggers that are instances of one component are a list (C6, J5), as are panels that are. When the triggers and the panels are both lists with one item per option (Steps), they are **one** list prop: an entry is a tab, holding the trigger's fields and the panel's, and the template loops over it twice. Otherwise the panels are fixed nodes keyed by their option (Benefits), and only the triggers are a list. |
| T6 | Build | The root (or the nearest node holding every trigger and panel) gets `data-fl-tabs`. A trigger gets `data-fl-tab`: the list's `loop.index`, else its option index. A panel gets `data-fl-tab-panel` the same way. The template renders the start state: tab 1's trigger and panels carry `data-active`, and every other panel carries `hidden`. Triggers that are not `<button>`s keep their tag: the runtime adds `role="tab"` and the keyboard. |
| T7 | Activation | Declared by the triggers' prototype (DESIGN-CONTRACT C12), not decided here: an interaction that changes the set to one of its variants on `Mouse enter` or `While hovering` is hover (`data-fl-tabs-activate="hover"`), one on `On click` or `On press` is click; click and the keyboard always work. Its animation is `tabs.transition` {type, ms, easing, fade}: Translate times the active look with it (the registry's nearest duration, the easing's closest `transitionEase`), and a dissolve or smart animate fades the shown panel in (the panel's opacity transition, and Build's `motion-safe:starting:opacity-0`, at once under reduced motion since 2026-11-03). No such interaction: click, and the warning `interpret.tabs.activation`. Until 2026-10-21 the importer did not read the prototype and this row left hover to the owner; Steps' prototype said hover all along. |
| T8 | Editor preview | A node inside an inactive panel shows when it is selected. Built on 2026-11-03 in the frame, from the markup rather than a preview state (`docs/specs/TABS.md` §3): selecting an element only a closed panel holds opens it, and the tab a person opens stays open across server renders. |

## 3. Steps

1. **Registry** (T4): the two states, the groups that take them, the Active tab in the editor, the compilers and the parser, with tests in PHP and TS.
2. **Interpret** (T1–T3): the role, the union tree per version, panels and triggers, the active look. Done: on Steps, the cards are a trigger list of 3 (base `State=Default`, the active fill and texts recorded) and the phase panels a panel list of 3 keyed Discover, Design, Develop.
3. **Translate** (T4): active values under `active` and `activeTab`, the transition as for a hover. Done: Steps' cards take `data-active:bg-…` and their texts `in-data-active:text-…`.
4. **Model** (T5): the merged list when triggers and panels correspond. Done: the trigger list becomes «Tabs» (`fl_<snake>_tabs`, item type `fl_<snake>_tab_item`), holding each tab's trigger and panel fields; a panel field whose label a trigger field has is named after the panel («Phase panel title»); the prop has `tabs {trigger, panel, list}`.
5. **Build** (T6): the hooks and the start state. Done: `data-fl-tabs` on the closest node holding every trigger and panel, `data-fl-tab` and `data-fl-tab-panel` keyed by `loop.index`, `data-active` on the first, `hidden` on the other panels, both templates looping over the one list; `editor.tabs: true`. The reveal preview states (T8) are not needed for list panels: the editor shows the first item, the template.
6. **Verify**: done (activation since T7's fix: Steps activates on hover with a 300 ms ease-out dissolve, read from its prototype). Interpret records each other tab's images (`source.tabImages`), and `figma-verify` shoots the render with each tab active (the state the runtime leaves: its trigger and panels `data-active`, the other panels `hidden`) against that option's image. A panel list's items 2…n have no box in the default version. Steps: 94/94 nodes, Desktop 1.32 % per tab; live, the runtime gives the roles, click and the arrow keys.

## 4. Open decisions for the owner

1. ~~Benefits' labels: activate on hover as well as on click?~~ Not a decision: the prototype declares it (T7).
2. ~~The panels take `tabindex="0"`, as the WAI-ARIA example does: one more tab stop, even when the panel holds links.~~ Decided on 2026-11-03 by the WAI-ARIA rule itself: a panel is a tab stop only when its first content takes no focus (`docs/specs/TABS.md` §2).
