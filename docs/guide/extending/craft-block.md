# A plain Craft block

Not every block needs presets. For a one-off, you can add an ordinary Craft entry type to the page builder, with its own fields and its own Twig template, and editors place it among the library's blocks like any other.

If you'd rather have Claude Code make the block, describe it. Its `fields-library-component` skill tells when a plain block is enough and when a component fits better. It needs the plugin's skills in your project, which the `skills/install` command adds, as [Set up once](../figma/setup.md#in-the-project) describes. For the note block on this page, ask:

```prompt
Add a plain Craft block called Note to the page builder, with one text field, lined up with the library's blocks.
```

## Choose a plain block or a component

A plain Craft block suits something one-off, with its own markup and nothing for the editor to style, such as an embed, a bespoke widget, or a block that shows a few fields your way. It has no presets and no editor, so its look is your template's. If people want to tune a block's look, make a component of your own instead. [A component of your own](own-component.md) shows how.

## 1. Make the entry type

A page holds its blocks in two Matrix fields. **Sections** holds the bands of the page, and **Modules** holds the blocks inside each section. Your entry type joins one of them.

1. In **Settings › Entry Types**, click **New entry type**. Give it a name and a handle, such as `note`, add its fields, and save it.
2. In **Settings › Fields**, open **Modules** for a block that goes inside a section, like a Hero, or **Sections** for a band of the page of its own.
3. In its **Entry Types** setting, click **Add Group** and name the group **Custom** (or use it, if the field has one already). Add your entry type to it, then save the field.

The library's entry types are in the **Library** group, so editors find yours apart, under **Custom**, in a section's **Modules**. These are ordinary Craft settings. Make them in the Control Panel, or in a migration if your project changes its fields that way, and they deploy through Project Config like any other field.

## 2. Write its template

Create a template named after the entry type's handle, `templates/_partials/entry/<handle>.twig`. It receives the block as the `entry` variable. For example, the `note` entry type's template prints its text inside the same gutter and content width as the library's blocks:

```twig
{# templates/_partials/entry/note.twig #}
<div class="px-[var(--fl-section-px)] max-w-[var(--fl-section-max)] mx-auto">
  <p class="text-sm">{{ entry.noteText }}</p>
</div>
```

Here `noteText` is a field of the `note` entry type. This is Craft's own partial template for the entry, the one the `entry.render()` method uses. Craft's `partialTemplatesPath` setting names its folder, which is `_partials` by default.

## How the block renders

When a page renders its blocks, a block that a Fields Library component renders, such as a Hero, uses that component and its preset. A block that no component renders uses its partial template instead, at either level:

- a block in **Modules** renders inside its section, among the library's modules, below the section's heading;
- a block in **Sections** renders as a band of the page, between the library's sections.

Without a partial template, the block renders nothing, rather than the title Craft would print in its place. With the `devMode` setting on, an HTML comment marks where it would be:

```html
<!-- fl: no component renders entry type note and it has no partial template -->
```

> [!NOTE]
> Craft also tries `templates/_partials/entry.twig` (or `templates/_partials/entry/index.twig`) for an entry type with no partial of its own. If your site has that file, every block no component renders uses it.

## Line it up with the library's blocks

Each of the library's blocks sets its side gutter and centres its content at the Brand's content width, and each section sets the space above it. A plain block has no preset to do that, so your template sets them, with the same classes the presets compile to:

| Your block is in | Classes on its outer element |
|---|---|
| **Modules** | `px-[var(--fl-section-px)] max-w-[var(--fl-section-max)] mx-auto`. The section around it gives the space above |
| **Sections** | The same, plus `pt-[var(--fl-section-py)]`, the space above a section on **Space above** |

The variables are the Brand's **Section padding-x**, **Content width** and **Section padding-y**, so your block follows a Brand change too. The site's CSS build reads every template under `templates/`, so the Tailwind classes in your partial are built with `npm run build`.
