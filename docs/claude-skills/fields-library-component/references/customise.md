# Customising a component in code

A component of the library, or an import, almost fits, but its markup needs a change: an element more, an attribute, another structure. Four levels, each heavier than the one before and each keeping fewer of the plugin's updates. Take the lightest that does the job. Contract: the plugin's `docs/specs/P2-CONTRACTS.md` §1.6 and `docs/specs/P3-CONTRACTS.md` §1.

| Level | Changes | How | Keeps the plugin's updates |
|---|---|---|---|
| 1 · Preset | The look: colours, spacing, visibility, extra classes | The CP editor (its Advanced box for free classes) | All |
| 2 · Wrap | Markup around the original, or in the places it declares | `components/wrap <component> [<variant>]` | All, while its blocks stay declared |
| 3 · Eject | A variant's whole markup | `components/eject <component> [<variant>]` | The manifest and presets; not the template |
| 4 · Fork | Manifest, templates and presets: the component becomes the site's | `components/fork <component>` | None; `check` says what changed |

An import's source of truth is Figma: correct it there, or through its `overrides.json`, and re-import before you customise it. Wrap and eject work on an import too; `figma/detach <handle>` is its level 4 (the importer stops rebuilding it; it records where the import came from in `figma.origin.json`, and refuses while the import's Brand is not the active one or its `figma.lock.json` cannot be read).

A wrapped, ejected or overridden variant renders with every prop read. A fork keeps each prop's `node` (the elements the site checks before it reads that prop, plugin `docs/specs/P2-CONTRACTS.md` §1.2): a fork that draws a prop elsewhere updates its `node` or removes it.

## Wrap: blocks the original declares

A site file at `templates/_fl/<component>/templates/<variant>.twig` replaces that variant's template. A wrap extends the original through the template root `_fl-original`, which resolves the component's own template past that site file, and fills the blocks the variant declares (the manifest's `variants.<variant>.blocks`):

- `before` and `after`: empty, first and last inside the root element;
- `item`: the content of each repeated element of a list (a card, a column, a logo), inside that element; inside it, `item` and `loop` are the loop's.

```twig
{% extends '_fl-original/columns/templates/default.twig' %}
{% block before %}{{ parent() }}<p class="text-sm">Prices include VAT</p>{% endblock %}
{% block item %}{{ parent() }}<span class="badge">#{{ loop.index }}</span>{% endblock %}
```

- `components/wrap` writes this file with every declared block holding `{{ parent() }}`, so it renders as the original until you edit it.
- A block receives the original's context: `c`, `p`, `t`, `o`, `r`, `s`, `fl`, `meta`. Content still comes only through `p`.
- Twig rules for a template that extends another: no markup outside blocks, and a block never inside an `if` or a `for` (put the condition inside the block).
- The nav declares no blocks (its markup is an embed), nor do the style components: eject or fork them.

## Eject: a copy of the template

`components/eject` copies the template the component renders today into `templates/_fl/<component>/templates/<variant>.twig`, under a one-line header saying where it came from, and keeps the original it copied in `fields-library/originals/<component>/`. Edit the copy freely, but keep `fl.attrs(c, '<id>')` on every element of the manifest: the editor selects and styles elements through them. `components/check` names any the copy no longer renders.

## Fork: the whole component

`components/fork` copies the component's folder (manifest, templates, presets with their uids) into the site's components folder, where it wins the handle, and keeps its originals. The pages' content and the stored presets keep working: same handle, same entry type, same preset uids (`presets/install --dry-run` lists them unchanged). Its Craft objects stay the library's, so `components/migration` and `components/remove` refuse a fork; edit its files and check them with `components/validate`.

## Check

`ddev craft fields-library/components/check [<component>]` lists every customised component with its marks (own, detached, fork, ejected, wrapped, override; detached: an import `figma/detach` made the site's own), then what needs looking at:

- an original changed since it was copied: it prints the `diff -u` that shows what the plugin changed (run it from the project root);
- a wrap filling a block its original no longer declares;
- an ejected copy missing elements of its original;
- a site template with no record of its original (`override`): make it a wrap, or eject the original again.

It exits non-zero when something needs looking at, so it can run in CI. The CP marks the same on the component's card, its preset grid and its editor.

## Going back

Delete what the command wrote: the site template (`templates/_fl/<component>/…`) for a wrap or an eject, the fork's folder (`fields-library/components/<component>`), and in both cases `fields-library/originals/<component>`. A detached import does not go back: import it again under another handle.
