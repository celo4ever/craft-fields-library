# Rich text

The look of a long text: its paragraphs, headings, lists, quotes and links.

It's a style, a look a template of the site shows its content in. The library ships it with 1 preset.

## Presets

These are the presets the plugin ships. On the docs website each one is drawn live, with the plugin's default Brand and sample content.

### Article

Article is the default preset. A template that names no Rich text preset of its own shows its content in it.

<!-- fl:preview rich-text-style/article specimen -->

## Use it on a page

A style isn't added to a page. A template of the site renders it with the entry it reads its content from, as the starter's post template shows a post's body:

```twig
{{ fl.renderPreset('rich-text-style', null, {source: entry}) }}
```

Without a preset it takes the default one. Pass a preset's uid to show another.

## Change how it looks

To change a look, open **Fields Library › Presets › Rich text** and edit one of its presets, or duplicate one to make a look of your own. Every text a template shows in a preset follows it. [The presets grid](../presets/grid.md) shows how to duplicate a preset, and [The editor](../presets/editor.md) how to change one.
