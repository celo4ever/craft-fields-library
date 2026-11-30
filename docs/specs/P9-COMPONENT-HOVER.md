# P9 · Component hover

Record of the phase that lets a node react to the pointer on its **component** as well as on itself. Branch `component-hover` (plugin and site), from `figma-import`.

## 1. Why

**What P7's `hover:` covers.** P7's hover is the element's own: `hover:` applies while the pointer is on that element.

**What a Figma hover variant is.** `State = Hover` describes the whole component under the pointer. In Services (Ilumnia):
- the card shows its background image;
- the title, on the left, turns white while the pointer is on the description, on the right.

With `hover:` on the title, the title would turn white only under the pointer, so the card would show a dark image behind a black title.

**What CSS does.** CSS has the pattern: `.card:hover .title`, Tailwind's `group` and `group-hover:`.

**What the builders do:**
- Framer has it natively: a component's Hover variant changes every layer while the component is hovered.
- Webflow has it through Interactions.
- Divi 5 has it through Interactions: a trigger on one element and an effect on another.
- Elementor has no native setting (custom CSS or add-ons).

**The owner's decision** (2026-10-19): the Hover tab gets a choice per node, "Activates on: This element | The component".

## 2. The contract

### 2.1 Registry (P1)

**The state.** `states.php` gains `groupHover`: prefix `group-hover/fl:`, label "Component hover". Every group that takes `hover` also takes `groupHover`.
- Style keys follow the canonical order of `Registry::styleKeys()`: `base`, the breakpoints, `hover`, `groupHover`, then `<bp>:hover` and `<bp>:groupHover`.
- Both compilers apply its prefix like any state's, so the parity fixture covers it.

**The group class.** `system.componentGroup` is `group/fl`, the named group the state's prefix names.
- The name is fixed and never `group`, so it never meets the `group` a library preset uses in `extra`.

**The display.** `display.stateTriggers` maps a state key to `{tab, label}`, its tab and its choice there:
- `hover`: `{tab: hover, label: This element}`;
- `groupHover`: `{tab: hover, label: The component}`.

A state without an entry is a tab of its own. Like all display metadata, it is out of `Registry::hash()`.

### 2.2 Where it applies

**Allowed:** modules and globals.

**Refused** (`SettingsValidator`, error `state_not_allowed`): a section or a style preset.
- **A section** holds modules: a section root with the group would turn every module's component hover into the section's.
- **A style preset** is drawn inside whichever component uses it, so its root is not the component's.

### 2.3 Rendering

**The root gets the group class.** `NodeClasses` adds `system.componentGroup` to the variant root's classes when any node of the settings has a `groupHover` (or `<bp>:groupHover`) value, or an extra token with the state's variant (an Advanced class, `md:group-hover/fl:…`, read by `Registry::variants()`), or a `stateRefs` key whose state is `groupHover` (P10). The editor's `compileNodeClasses()` does the same.
- **No change for existing presets.** No stored preset has such a value, so no HTML changes.
- **The root itself.** The root's own hover already is the component's. A `groupHover` value never styles the root, since `group-hover/fl:` is a descendant selector. So the root has no choice and uses `hover`: the importer writes the root's changes there, and the editor offers to move a root's stray `groupHover` values back to This element.

**CSS.** `group/fl` has no CSS rule: it is a `CssVerifier` marker. `group-hover/fl:*` tokens are safelisted like any other.

### 2.4 Editor (P4, P7)

**The tabs** are Base | Hover. The Hover tab of a module's or global's node (not the root) has a segmented control above its rows: "Activates on: This element | The component".
- **What the choice is.** It is the edit state: `hover` or `groupHover`.
- **What it shows.** It shows the node's data: The component when the node has a `groupHover` value, else This element. With no hover value yet, the editor remembers the choice per node until the first value.
- **A switch with values.** Switching one way or the other moves every value of the node to the other state, `hover` ⇄ `groupHover` per breakpoint (the command `moveState`), as one undo step. A node's hover is either the element's or the component's.

**Preview.** While the edit state is `groupHover`, the frame forces hover on the variant root instead of the selected node.
- In the frame, `@custom-variant hover` already counts the force attribute, so `group-hover/fl:` compiles to `&:is(:where(.group\/fl):is(:hover, [data-fl-force-hover]) *)` (Tailwind 4.3.0, the frame runtime's version) and follows it.
- A test pins that rule.

**The Advanced box.** On the Hover tab it edits the classes of the chosen state without their prefix (`group-hover/fl:` in The component).

**What stays the element's.** The hover animations (`hoverEffect`, `linkHoverEffect`) and the hover background image remain the element's own. The default transition of a first hover value applies in both states.

### 2.5 The Figma importer

Translate (I4b part 2) writes a module's hover variant as follows:
- the root's changes as `hover`;
- every other node's as `groupHover`, instead of the `translate.hover.group` report.

A button's style change stays reported: a button keeps one style preset.

## 3. Verification

**Pest:**
- the registry: state, groups, system, display and its validation;
- both compilers through the regenerated `compile-vocabulary.json`;
- the Parser;
- `NodeClasses` (root class);
- `SettingsValidator` (refused categories);
- the render goldens, which are unchanged;
- the importer's modules and goldens.

**Vitest:**
- the panel model (the choice, the tab);
- `moveState`;
- `compileNodeClasses`;
- the force-hover target.

**Also:**
- typecheck and the editor bundle;
- Playwright, read-only;
- a write spec for choosing The component, setting a colour, saving and reloading, between `db.sh snapshot` and `db.sh restore`.

**The site:** `css/verify` 0 missing and `project-config/diff` clean.

## 4. Record

**The editor half** (branch `component-hover-editor`, an agent, merged into `component-hover`):
- `store/editState.ts` groups the registry states into tabs through `stateTriggers`. A registry without them keeps one tab per state.
- `panels/StateChoice.vue` is the "Activates on" control (`[data-fl-state-choice]`, buttons `[data-choice]` with `aria-pressed`). It shows on a module's or global's node below the root, where an allowed group takes `groupHover`.
- `view.state` is the resolved state, among the states the node can edit (`panels/model.ts` `editableStates`, which the panel's tabs read too): from the node's data, else the choice remembered per node.
- `moveState(nodeId, from, to)` is one undoable command. It moves the style keys and rewrites the extra tokens' variant.
- The preview forces the root, and `compileNodeClasses()` adds the root group.
- The Advanced box, `extraConflicts` and `customTokens` read state variants through the registry prefix, which `group-hover/fl` needed.
- The default transition applies in both states. Labels name "Component hover".

**Found on the merge** (both fixed):
- §2.3 wrongly said a root's `groupHover` value applies; the root uses `hover`.
- An Advanced class `group-hover/fl:…` alone did not give the root its group: `NodeClasses` and `usesComponentHover()` now count extra tokens with the state's variant.

**Tests:**
- Pest 1496 and Vitest 7183 (59 files) pass, and so does the typecheck.
- Playwright: the read-only suite (103) passes, and so do the write specs (47, between `db.sh snapshot` and `db.sh restore`), with the new `V-write-component-hover.spec.ts`. On CTA text-center's title, that spec chooses The component, sees the root forced and the title white in the frame, then saves and reloads, finding the value under `groupHover`. It switches back to This element and finds the value under `hover`.
- `css/verify` reports 0 missing, and `project-config/diff` is clean.
