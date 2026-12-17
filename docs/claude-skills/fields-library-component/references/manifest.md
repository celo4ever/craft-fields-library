# component.php

A PHP file that returns the component's manifest: data only, no logic. The plugin's `ManifestLoader` validates it, and `components/validate` prints its errors with their path (`[manifest.unknown_key] component.php: colour`). Contract: the plugin's `docs/specs/P2-CONTRACTS.md` §1. The library's own components (the plugin's `src/components/*/component.php`) are worked examples of every key.

## Keys

```php
return [
    'handle' => 'key-figures',          // the folder's name
    'name' => 'Key figures',            // shown in the CP
    'description' => 'A row of figures, each a value and a label.', // optional: one sentence on what it shows
    'category' => 'modules',            // modules, sections or globals: the engine's
    'settingsVersion' => 1,
    'craft' => ['entryType' => 'keyFigures', 'engine' => 'modules', 'presetField' => 'keyFiguresPreset', 'global' => null],
    'heading' => 'title',               // the node of the main heading, whose tag a block's «Title tag» chooses
    'props' => [ … ],
    'variants' => ['default' => ['label' => 'Default', 'nodes' => [ … ]]],
    'editor' => ['previewStates' => [], 'repeat' => ['prop' => 'figures', 'default' => 4, 'min' => 1, 'max' => 8]],
];
```

`samples`, `toggles`, `options` and `refs` are optional; keep a component to one variant unless two need different markup (a different structure, not a different look: looks are presets).

## Props: the content contract

Each prop reads one field of the block (`source`, the field's handle in `content-model.json`) and has what the editor previews: a `placeholder`, or a `sample` for an image.

```php
'title' => ['type' => 'text', 'label' => 'Title', 'source' => 'headline', 'placeholder' => 'Key figures'],
'text' => ['type' => 'richText', 'label' => 'Text', 'source' => 'text', 'placeholder' => 'A short text.'],
'button' => ['use' => 'button', 'source' => 'button', 'label' => 'Button', 'placeholder' => ['label' => 'Learn more', 'url' => '#']],
'photo' => ['type' => 'asset', 'label' => 'Photo', 'source' => 'photo', 'sample' => 'photo'],
'figures' => [
    'type' => 'blocks', 'label' => 'Figures', 'source' => 'keyFiguresFigures',
    'placeholder' => [['value' => '98%', 'label' => 'Customer satisfaction'], ['value' => '24/7', 'label' => 'Support']],
],
'figures.value' => ['type' => 'text', 'label' => 'Value', 'source' => 'value'],
'figures.label' => ['type' => 'text', 'label' => 'Label', 'source' => 'label'],
```

- **A list** is a `blocks` prop whose `source` is the list's Matrix handle, and its sub-props `<list>.<key>` read the fields of one item. The list's placeholder objects give the sub-props their preview, keyed by sub-prop.
- **An image** (`asset`) names a `sample`, declared under `samples` (`'samples' => ['photo' => ['label' => 'Photo']]`); a person picks the preview image in the editor's «Preview content». Without one the preview shows a neutral placeholder.
- **A prop that reads a relation** (an image, a list, links, a form) may name the node that draws it, `'node' => 'photo'`: on the site it is then not read while a preset hides that node, or a node around it, on every breakpoint. Name the innermost node that holds everything the prop changes, including a wrapper the template draws only when the prop has content, and leave it out when the prop also changes markup outside that node (plugin `docs/specs/P2-CONTRACTS.md` §1.2).
- **A button or link** uses the `button` fragment (`use`), which gives the node its button style (the site's button style presets) and the editor's «Style» choice.

## Nodes: the elements the editor styles

Each node is one element of the template: an `id` (camelCase, unique in the variant), a `label` (shown in the editor's tree) and a `tag`. The tag gives the node its control profile: a text tag (`h1`–`h6`, `p`, `span`) gets the typography controls, `div` the layout ones.

```php
['id' => 'section', 'label' => 'Key figures', 'tag' => 'div', 'children' => [
    ['id' => 'title', 'label' => 'Title', 'tag' => 'h2'],
    ['id' => 'text', 'label' => 'Text', 'tag' => 'p'],
    ['id' => 'figures', 'label' => 'Figures', 'tag' => 'div', 'children' => [
        ['id' => 'figure', 'label' => 'Figure', 'tag' => 'div', 'item' => true, 'children' => [
            ['id' => 'value', 'label' => 'Value', 'tag' => 'p'],
            ['id' => 'label', 'label' => 'Label', 'tag' => 'p'],
        ]],
    ]],
    ['use' => 'button', 'id' => 'button', 'label' => 'Button'],
]],
```

- **The root** is `section` by convention. A module's root renders as a `div` (the Section block is the `<section>`); a section's renders as a `<section>`.
- **A rich text** is a `p` node (typography controls) that the template renders as a `div`, since its content holds paragraphs.
- **`item`** marks a list's repeated element (a card): the nodes inside it may change on the item's hover.
- **`hidden`** starts a node hidden in a new preset; every node has its own «Visible on» per breakpoint.
- **`focusable`** marks a node the template puts in the tab order with a `tabindex` (a scroll area, a panel): it takes the Focus look and the focus ring, as a button or a link does.
- **`media`** marks a node that always draws a picture or a video under its content (a slideshow behind a heading): it carries `data-fl-media`, so the buttons over it take their **Focus › Over an image** look, the two-tone ring in a shipped style. A node whose background image or video comes from the block or its preset needs no mark.
- **Fragments** (`use`): `heading` (a chip, title, subtitle and description from a ContentBlock), `button`, `image`, `links`, `form`, `video` (a video slot: the video, its pause and play controls) and `carouselControls` (a carousel's rotation control, arrows and dots). A fragment expands into its own nodes; the plugin's `src/manifest/fragments/` say which params each takes.

## The editor

`editor.repeat` names the list the editor's preview repeats and how many items a person may try. `editor.previewStates` lists states the preview can show (a menu open); a simple component has none.
