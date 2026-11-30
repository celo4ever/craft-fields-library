# presets/*.json

The component's shipped presets: one file per look, installed into Project Config by the package's migration (and later by `presets/install`, which adds new ones and updates the ones nobody changed in the CP). Contract: the plugin's `docs/specs/P2-CONTRACTS.md` §2. The library's presets (the plugin's `src/components/*/presets/`) are worked examples.

## Shape

```json
{
    "handle": "row",
    "name": "Row",
    "variant": "default",
    "sortOrder": 1,
    "isDefault": true,
    "settings": {
        "nodes": {
            "section": {"style": {"containerDisplay": "flex", "flexDirection": "column", "gap": "lg", "paddingX": "section", "maxWidth": "section", "centerX": "auto"}},
            "figures": {"style": {"containerDisplay": "grid", "gridCols": {"base": "2", "md": "4"}, "gap": "md"}},
            "value": {"style": {"textSize": "h1", "textColor": "ink-accent-strong"}}
        },
        "toggles": {},
        "options": {},
        "refs": {},
        "samples": {}
    }
}
```

- The file name is the preset's handle; its uid is derived from the component and the handle unless the file gives one.
- **One preset is the default** (`isDefault`): a block that picks none renders with it.
- A node with no settings renders with no classes: give every node the look it needs, as the library's presets do.
- **A block lines up with the page.** Its root takes the Brand's gutter and content width, `"paddingX": "section", "maxWidth": "section", "centerX": "auto"`, and nothing inside it adds another side margin; a component of the sections engine also carries the space above it, `"paddingTop": "section"`. Where a background or a track must span the screen, the root spans it with the background and an element inside it takes the three. The element that holds the content never paints a background: above the content width, it would stop there, as the library's nav and footer did until they gained their «Container». This is the library's layout contract (the plugin's `docs/specs/LAYOUT.md`): without it the block's content starts somewhere else than the nav's and the next block's.

## Values

`nodes.<id>.style` maps a style group to a value key of the control registry, never a raw class. The groups a node takes depend on its tag (its profile); the values are the registry's, many of them the Brand's tokens, so a preset follows the site's Brand:

- **spacing** (`gap`, `paddingX`, `paddingTop`, `paddingAll`, `marginTop`…): `xs`, `sm`, `md`, `lg`, `xl`, `2xl`, and for the paddings `section`, the Brand's section spacing;
- **type**: `textSize` (`display`, `h1`, `h2`, `h3`, `body-lg`, `body-md`, `body-sm`, `caption`) is one of the Brand's text styles, which brings its size, weight, line height, font and letter spacing; give `fontWeight` (`normal`, `medium`, `semibold`, `bold`) or `lineHeight` (`none`, `tight`, `relaxed`) only where the design differs from the style, since a value of the node's own wins over the Brand's;
- **colour** (`textColor`, `bgColor`, `borderColor`): `white`, `black`, every Brand scale stop, `primary-50` to `primary-900`, `neutral-…`, `secondary-…` and the extra colours, and the ink tokens, which follow the band the block sits in (a Section's Background tone, the plugin's `docs/specs/LAYOUT.md`): `ink-strong`, `ink`, `ink-body`, `ink-soft`, `ink-muted`, `ink-accent`, `ink-accent-strong`, and for `bgColor` also `ink-surface` and `ink-surface-accent`. On the page each is the stop the library used before (`ink-accent-strong` is `primary-600`); the library's presets draw every text, border and hover surface with them, so a block stays readable inside a dark or brand band: do the same;
- **layout**: `containerDisplay` (`block`, `flex`, `grid`, `none`…), `flexDirection`, `alignItems`, `gridCols` (`1`–`5`);
- **box**: `borderRadius` (`none`, `sm`, `md`, `lg`, `xl`…), `borderWidth` (`none`, `thin`, `medium`, `thick`), `boxShadow`.

The full list, per group, is the plugin's `schemas/controls.json` (`groups.<group>.values[].value`). `components/validate` names any value a group does not have: `[preset.invalid_value] presets/row.json: settings.nodes.label.style.lineHeight: Unknown value "normal"`.

## Breakpoints and states

- A value may be one key or a map per breakpoint, `base`, `sm`, `md`, `lg`, `xl`, each from its width up: `{"base": "2", "md": "4"}`.
- The same map takes states: `hover`, `itemHover` (on a node inside an `item`), `groupHover` (the component's hover), with or without a breakpoint (`"md:hover"`). A hover needs a transition (`transition`, `transitionDuration`) to animate.

## After a change

A preset file changed after the install reaches the site through `ddev craft fields-library/presets/install` (it skips a preset someone changed in the CP), then `css/export` and the CSS build. Usually the faster path is the CP editor, where the change shows as it is made.
