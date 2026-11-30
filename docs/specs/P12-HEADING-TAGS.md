# P12: the HTML tag of a text, chosen per preset and per block

Owner decision (2026-10-21): a text's HTML tag (h1 to h6, or a paragraph) must be choosable, because search engines and screen readers read the page's outline from it, and choosing it must never change the typography. The tag is chosen in the preset, and each block can change its component's main heading, so one Hero is the H1 on the home and an H2 on another page without a second preset.

## 1. The rules

- **A text that can take another tag** is a manifest node whose tag is `h1`–`h6` or `p` and whose child nodes, if it has any, are phrasing elements (`ComponentDefinition::PHRASING_TAGS`: a link, a button, a span, an image…), which every one of those tags may hold: the FAQ question's heading (`questionHeading`) holds its toggle button. Its choices are `h1`–`h6` and `p` (`ComponentDefinition::TEXT_TAGS`). A `div` (rich text, whose paragraphs cannot sit inside a `p` or a heading), a link, a list item or a wrapper of blocks keeps its tag. `ComponentDefinition::choosableText()` is the rule; the editor's `core/manifest.ts` `tagChoices()` is its twin, and a Pest test keeps their phrasing lists equal.
- **The tag is semantics only.** A node's allowed groups are its manifest profile's, whatever tag it takes, so the panel, the stored style and the compiled classes stay the same. Tailwind's preflight gives every heading and paragraph the same reset (inherited size and weight, no margin), and they are all blocks: what a text looks like comes from its own classes only.
- **The preset** stores a node's tag as `settings.nodes.<id>.tag`, only when it differs from the manifest's (canonical form).
- **The block.** A manifest names its main heading (`heading`, a node id). A module's or section's entry has the bundled field `fl_heading_tag` («Title tag»: From the preset, H1–H6), which, when set, replaces that node's tag for that block. Globals have no block, so their preset decides.
- **What renders:** the block's tag, else the preset's, else the manifest's (`NodeClasses::tag()`). Templates write every choosable text as `<{{ c.tag(id) }} …>…</{{ c.tag(id) }}>`.
- **Preview** (the editor) has no block: it shows the preset's tag.

## 2. The importer (C7)

Figma has no HTML tags, so a layer declares its tag in its name: `Title #h2`, `Card title #h3` (`#h1`–`#h6`, `#p`, `#div`). The mark is stripped from the node's id and label, and is the same in every version (C2). An unmarked text is a paragraph (a rich text a `div`, a linked text its `a`). The importer no longer makes the largest text the `h2`. The main heading is the first node with the highest level declared. A component that declares no heading plans with the info `interpret.heading.none`.

## 3. Pieces

| Piece | Change |
|---|---|
| Registry | `tag:h5` and `tag:h6` profiles, the same groups as `tag:h1`–`tag:h4` |
| Manifest | `heading` (top level); the loader checks it names a choosable text |
| Settings | node key `tag`: PHP validator, canonicalizer and JSON Schema; TS canonicalize, validate and types |
| Render | `NodeClasses::tag()` resolves block > preset > manifest; `withTags()` gives a block its own; `RenderEngine` reads `fl_heading_tag` from a site block |
| Templates | every choosable text through `c.tag()`; the shipped goldens stay byte-identical |
| Content model | the field `fl_heading_tag` (Dropdown), on the Section block, the 11 library modules and every imported module; in `src/install/content-model.json` |
| Editor | an «HTML tag» select in a choosable text's Base tab (command `setNodeTag`, undo and redo) |
| Importer | Interpret's tags from the marks only; Build writes the manifest's `heading`, the templates' `c.tag()` and the field in the content model |
| Figma | the prepared copy's headings marked; the designers' skills and rules page say how |
