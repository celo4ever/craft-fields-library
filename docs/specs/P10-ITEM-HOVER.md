# P10 · Item hover

Record of the phase that lets a node react to the pointer on the **item** around it: a card of a list, or any card with a hover of its own. Branch `figma-import` (plugin and site), 2026-10-21.

## 1. Why

**What P7 and P9 cover.** P7's `hover:` is the element's own. P9's component hover (`group-hover/fl:`) follows the pointer on the whole component.

**What a card's own hover is.** Ilumnia's Services list holds three cards, instances of «Card / Service», whose set has a `State=Hover` variant: the card shows a dark background, its texts turn white and its button turns light. Each card reacts on its own. With P9, hovering one card would turn all three; with `hover:` on each text, the title would turn white only under the pointer.

**What CSS does.** A named group per item: `group/item` on the card, `group-hover/item:` on what is inside it.

**The owner's report** (2026-10-21): «falta el hover de services, el cual el fondo cambia». The importer read only the section's own `State=Hover` (C9), not a card's.

## 2. The contract

### 2.1 Registry (P1)

- **The state.** `states.php` gains `itemHover`, prefix `group-hover/item:`, label "Item hover", after `hover`. Every group that takes `hover` takes it, as it takes `groupHover`.
- **The group class.** `system.itemGroup` is `group/item`, a `CssVerifier` marker like `group/fl`.
- **The display.** `stateTriggers.itemHover` is `{tab: hover, label: The item}`, so the Hover tab reads "Activates on: This element | The item | The component"; `stateSections.itemHover` is the transition.
- **Container states.** `Registry::CONTAINER_STATES` are `itemHover` and `groupHover`, the states of a node's item and component. `Registry::stateRefKeys()` lists their style keys, alone or with a breakpoint.
- **A style per state** (`stateRefs`, owner 2026-10-21: «debe mandar el componente botón»). A styled node's look is always its style presets', never values of its own: its appearance values stay replaced in every state. While its item or component is hovered it may take another preset: node settings `stateRefs {<container state key>: <preset uid>}` (`lg:itemHover` → Button · Light). Both compilers (`Compiler::stateRefTokens()`, `compile.ts`) emit that preset's appearance tokens under the key's prefix (`lg:group-hover/item:bg-white`), after the base preset's; where the base preset has a state value the other lacks (Dark's own hover), the other's base value takes it too, so the base never shows through. A first version (the same day) let a styled node keep its own colours under a container state; the owner rejected it, since the button component must rule, and it was removed.

### 2.2 Manifest (P2)

A node may say `'item' => true`: it hovers as one, a list's item or a card. `ComponentDefinition::itemOf()` (TS `itemLookup()`) gives the closest item strictly above a node.

- **Allowed:** a node inside an item. **Refused** (`SettingsValidator` and the editor's `changeProblem`, error `state_not_allowed`): the item itself (`group-hover/item:` never styles the group's own element; its own hover is `hover`) and a node in no item.

### 2.3 Rendering

`NodeClasses` (and the editor's `compileNodeClasses()`) adds `system.itemGroup` to an item when a node inside it has an `itemHover` value at any breakpoint, an Advanced class with the state's variant, or a `stateRefs` key of the item hover (`NodeClasses::usesState()`, TS `usesState()`), so a button whose only hover is its preset's still follows its card. The preview patches the items when the condition changes.

### 2.4 Editor

- The Hover tab offers The item on a node inside an item (`ChoiceContext.inItem`), or on a node that holds item hover values, so they can be moved or cleared. Switching moves the values in one undo step (`moveState`, unchanged).
- While the edit state is The item, the frame forces hover on the selection's item (`forceHoverNode`).
- A styled node (a button with a preset) is offered The item and The component even with no group taking them, and there its section «Style preset while hovered» picks its `stateRefs` preset for the edit state at the previewed breakpoint (`setStateRef`); «Keep its own style» clears it. Its appearance groups stay replaced by its presets everywhere. A node holding a hover style holds that state (`holdsState`), and `moveState` moves it with the values.
- The choice strip wraps below its label when three choices need the row.
- **Help (owner, 2026-10-21: «poco intuitivo»).** An information button next to "Activates on" opens a small looping animation per choice (`StateChoiceHelp`, scenes from `panels/stateHelp.ts`): a section of two cards, a pointer, the edited element outlined in each card; This element lights it under the pointer, The item in the card the pointer is in, The component in every card. The choice in use is marked; reduced motion shows the end state.

## 3. The Figma importer

The design contract (DESIGN-CONTRACT C9): a component an instance uses may have a `State=Hover` sibling (the same other properties). Its prototype `While hovering → Change to` that sibling gives the animation.

- **Extract** fetches the sets of the components the section uses and keeps each hover sibling as `snapshot.itemHovers {<component id>: {nodeId, name, image, tree, interactions}}`, with its PNG, and names the components it uses.
- **Interpret** marks every instance of such a component, other than a button or link (their hover is their style preset's), as an item. Hidden layers that the hover variant shows are kept: their look is the hover variant's (an instance may override a hidden layer's look, which never shows: Services' cards overrode their overlay opaque), their content the instance's (a card's background image is a field of each card). From the widest version with a hover variant:
  - the item root has `item {breakpoint, figmaId, transition?}`;
  - a layer shown only on hover has `itemHoverOnly`;
  - every other layer the hover changes has `itemHover` (the look diff; for a button, the component variant it is swapped to);
  - `source.itemHoverImages` names the hover variant's PNG.
- **Translate** writes the item hover from the hover variant's breakpoint up: the item's own change under `hover`, the others' under `itemHover` (`lg:itemHover`), a hover-only layer as opacity 0 → 100, timed by the prototype (`prototype.transition`). A button the hover swaps to another variant of its component takes, under that state, the style preset `map.json` maps that variant to (`stateRefs`, rule `map.component`), timed by the prototype; unmapped, the warning `translate.hover.style` asks to map it. The import never invents a look: what the hover variant does not swap stays the button's style.
- **Build** marks the item `'item' => true` in the manifest. A node that first exists at a wider breakpoint gets its first insets without a breakpoint prefix (it is hidden below), so a hover-only image covers its card (`inset-0 w-full h-full`).
- **Verify** shoots the first item with the pointer on it, laid out at its hover variant's width, against that variant's PNG.

## 4. Evidence (Ilumnia Services)

- Verify: 94/105 node boxes, the range clean, the hovered card 4.07 % of pixels off its hover variant (text edges), its background image showing through the 72 % overlay as in the original.
- Live at 1440 and 1024: the hovered card's title is white, its background image shows, its button turns Button · Light (`stateRefs` `lg:itemHover`); 300 ms ease out; no console error.
- Editor: Service button at lg, Hover, The item: «Style preset while hovered» = Button · Light.
- Editor: Card Service › Title at lg, Hover: This element | **The item** | The component; the preview shows the cards hovered.
- Pest 1620, vitest 8415, the read-only e2e, the component-hover write spec; the bench unchanged but for services' hover (−1.62 %).

## 5. After the first (2026-11-30)

The QA round's decision 3 (`docs/internal/roadmap/QA-2026-11-30.md`). A list of buttons took one style, so a CTA's two buttons
were both Primary. A styled list item now takes another style preset for every item after the first. The first
button keeps its style and the ones after it take the second, so a single button stays Primary.

- **Registry:**
  - the position state `notFirst`, prefix `not-first:`, label «After the first» (`states.php`,
    `Registry::POSITION_STATES`);
  - `Registry::REF_STATES`: the states a style preset applies under, the container hovers and `notFirst`;
    `stateRefKeys()` reads it.
  - `last` was the owner's first idea and was not built: a list of one button would have turned that button the second
    style.
- **Settings:** `stateRefs: {notFirst: <uid>}`, alone or with a breakpoint, only on a node the manifest marks `item`
  (`SettingsValidator`, the editor's `commands/validate.ts`). The compilers write the preset's appearance under
  `not-first:`, its own hover under `not-first:hover:`, as they do for a hover's preset (`stateRefTokens()`).
- **Manifests:**
  - the button fragment takes `item` (`ButtonFragment`), and the buttons of CTA, Hero and Hero carousel, drawn once
    per link of their row, are marked item;
  - Content's are not: they share their column with the heading, so `not-first:` would match every one of them.
- **Editor:**
  - a styled item's tab «After the first» holds «Style preset after the first», the same picker and cascade as a
    hover's (`panels/StyleSections.vue`, `panels/model.ts`), with the note «while it comes after the first item of
    its list»;
  - the preview needs no forcing: the position applies by itself.
- **Shipped presets:**
  - CTA's four presets and Hero › Centered and Full screen give the buttons after the first the style Secondary;
  - Hero's row no longer centres its buttons on the cross axis, so the bordered Secondary and the borderless Primary
    are as tall, 42 px, as CTA's;
  - Hero carousel keeps its buttons as they are. Its texts sit on a darkened picture, where Secondary and Ghost take
    the page's inks, and the one style that reads there at AA, Outline Dark, is of the large size.
- **Evidence:**
  - `tests/Render/AfterFirstTest.php` and `resources/editor/tests/core/afterFirst.test.ts`, failing before the change;
  - the parity fixture's `notFirst` cases;
  - the goldens, Pest 4089 and Vitest 32718;
  - V-editor-variants for the four components in Chromium and WebKit, 8 of 8, and H-write-a11y-presets, 2 of 2;
  - measured on the fixture site: both buttons 42 px, the second transparent with the accent's text and border, its
    hover Secondary's;
  - in the editor, CTA › Text Center's button: the tab, Secondary picked, Ghost picked and previewed, and undo back to
    the same classes, with no page error.
