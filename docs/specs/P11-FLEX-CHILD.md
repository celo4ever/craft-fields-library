# P11 · Flex child controls

Record of the change that offers, in every component, how an element sits in its flex or grid parent. Branch `figma-import` (plugin and site), 2026-10-21.

## 1. Why

- **What they are.** Four registry groups set an element's behaviour inside its parent's layout: `flexGrow` (Grow: takes the free space, or Fill: shares it evenly), `flexShrink` (Don't shrink), `alignSelf` (Align this element) and `order` (first or last).
- **Why they were hidden.** P1 kept them `dormant`: compiled and parsed, never offered, because a library template fixes where its elements sit.
- **What changed.** The Figma importer writes them constantly: Figma's Fill container is Grow, a fixed or hugging child in a row is Don't shrink. Ilumnia's imports held 41 values (15 Grow, 25 Don't shrink, 1 Align), all listed as Inactive with «Not offered by the editor». Editors could clear them, never change them.
- **The owner's decision** (2026-10-21): «yo haría en todos los componentes, si es algo común y típico pues debe estar». They are offered in every component, the library's included.

## 2. The contract

### 2.1 Registry (P1)

- The four groups are no longer dormant. They move from `flex-grid` to a section of their own, `flex-child` («Flex child», after Flex / Grid), as builders show a flex child's settings.
- Their rules are unchanged: Grow and Don't shrink while the parent is a flex container (`containerDisplay` flex or inline), Align and Order while it is flex or grid (`visibleWhen.parent`). Their display (help, labels, values) existed already.
- No group is dormant any more; the mechanism stays (a dormant group's value is still listed as Inactive).

### 2.2 The parent's layout as rendered

A library template often makes a container flex itself (`entries` items: `flex flex-col`), so its settings leave `containerDisplay` unset and the rules could not see it.

- **The frame reports it.** The preview bridge posts `layout {displays: {<node id>: <computed display>}}` (protocol, frame → parent) whenever a node's computed display changes, as the preview renders it at the previewed width. It reads the nodes of the top-level component only (a nested render's are another preset's), and only after something that may change a display: a replace, a patch, the preview states or a resize (an explicit refresh too), never on a scroll or a transition.
- **The editor reads it** for a `parent` rule only: a parent's `containerDisplay` that its settings leave unset is read from the rendered display (`VisibilityContext.renderedDisplay`; flex, inline-flex → inline, grid and inline-grid → grid). Settings win over the render.
- **Never for a node's own rules.** A template-flex container does not offer its own Flex / Grid controls: they would compete with the template's fixed classes.

### 2.3 Editor

The Flex child section shows on any element whose parent lays out as flex or grid. Stored values (an import's Fill on a card) show there, marked where they are set, and nothing of these groups is Inactive any more.

## 3. Evidence

- Editor: Steps' card (imported, parent flex by its settings) offers all four at lg with Grow = Fill set there and Don't shrink inherited; Hero's titles column likewise; Entries' title (library, parent flex by its template only) offers all four, and Entries' item (parent a grid) Align and Order only. No console error.
- Pest 1620, vitest 8418 (visibleWhen's rendered fallback, the bridge's layout report, the protocol check, the panel), the read-only e2e (105), every write spec file on its own.
