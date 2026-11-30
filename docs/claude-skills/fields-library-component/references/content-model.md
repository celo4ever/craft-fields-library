# content-model.json

The Craft objects a block of the component holds: its entry type in the pages' Matrix field, its PresetField (the preset a block picks), one field instance per piece of content, and a Matrix field with its own entry type per list. The plugin's `PackageInstaller` applies the file through Craft's services, so Project Config records it; the package's migration runs it. Contract: the plugin's `docs/specs/P2-CONTRACTS.md` §1.5.

## Shape

```json
{
    "schema": "content-model@1",
    "engine": "modules",
    "group": "Custom",
    "entryType": {"handle": "keyFigures", "name": "Key figures"},
    "presetField": {"handle": "keyFiguresPreset", "name": "Key figures Style"},
    "fields": [
        {"kit": "headingTag", "field": "fl_heading_tag", "handle": "fl_heading_tag", "label": "Title tag"},
        {"kit": "text", "field": "fl_simpleLabel", "handle": "headline", "label": "Title"},
        {"kit": "richText", "field": "fl_simple_rich_text", "handle": "text", "label": "Text"},
        {"kit": "list", "field": "keyFiguresFigures", "label": "Figures"},
        {"kit": "link", "field": "fl_link", "handle": "button", "label": "Button"}
    ],
    "lists": [
        {
            "prop": "figures",
            "field": {"handle": "keyFiguresFigures", "name": "Key figures · Figures"},
            "entryType": {"handle": "keyFiguresFigure", "name": "Key figures · Figure"},
            "fields": [
                {"kit": "text", "field": "fl_simpleLabel", "handle": "value", "label": "Value"},
                {"kit": "text", "field": "fl_simpleLabel", "handle": "label", "label": "Label"}
            ]
        }
    ]
}
```

- `engine`: `modules` (inside a Section block), `sections` (a section of the page) or `globals` (a header or a footer, its content in a global set). For `modules` and `sections` it must equal the manifest's `craft.engine`; a global names a `globalSet` `{handle, name}` instead of `entryType`, and its manifest's `craft.global` is `<globalSet handle>.<presetField handle>` (category `globals`).
- `entryType.handle` and `presetField.handle` must equal the manifest's `craft.entryType` and `craft.presetField`. `components/create` names them after the handle in camelCase, without the plugin's `fl_` prefix.
- `group`: the group of the «New» menu. Keep `Custom` unless the site groups its own blocks otherwise.
- `fields`: the block's layout, in the order the editor sees it. `handle` is the name the template's props read (`source`), a Craft handle: a letter, then letters, digits or `_`. Craft reserves some (`title`, `link`, `url`, `type`, `status`, `slug`…): use `headline`, `linkField`.
- **Uids are optional.** Leave them out: the installer derives each from the package handle and the object's place, the same on every site and every install. Do not copy uids between packages.

## The kit

Every field is an instance of one of the plugin's bundled fields, so the package needs nothing the site lacks:

| `kit` | `field` | Content | A prop of type |
|---|---|---|---|
| `text` | `fl_simpleLabel` | a short text: a title, a label, a figure | `text` |
| `longText` | `fl_excerpt` | a plain paragraph | `text` |
| `richText` | `fl_simple_rich_text` | formatted text (CKEditor; plain text on a site without it) | `richText` |
| `inlineText` | `fl_inline_text` | a short text or a title with bold, italic, links or text marks, no paragraphs (the plugin's `docs/figma/TEXT-MARKS.md`) | `richText`, printed through `fl.inline()` |
| `link` | `fl_link` | one link with its label | `use: button` or `link` |
| `image` | `fl_image_video` | an image or a video | `asset` |
| `switch` | `fl_light_switch` | on or off | `text` read as a flag in the template |
| `headingTag` | `fl_heading_tag` | the «Title tag» of the main heading | none: the manifest's `heading` |
| `form` | `fl_form` | a form of the site's forms plugin | `form` |
| `poster` | `fl_image` | a video slot's poster, an image | `asset` |
| `captions` | `fl_video_captions` | a video slot's captions, one WebVTT file | `asset` |
| `videoMode` | `fl_video_mode` | a video slot's «Plays as»: a loop or a player | `text` |
| `videoLink` | `fl_video_link` | a video slot's YouTube or Vimeo link | `embed` |
| `animation` | `fl_animation` | an animated scene pasted from a design tool, drawn instead of an image slot's image (the plugin's `docs/specs/ANIMATIONS.md`) | `animation` |

- **A video slot** is an `image` field (the video) beside its `poster`, `captions`, `videoMode` and `videoLink` fields, which the `video` fragment renders (the plugin's `docs/figma/MEDIA-ASSETS.md`).
- **`headingTag`** always has the handle `fl_heading_tag`: the renderer reads it by that name. Keep it first when the component has a main heading.
- **A list** is a spec `{"kit": "list", "field": "<Matrix handle>", "label": "…"}` in the layout where it goes, plus its entry in `lists`. Its Matrix handle is global in Craft, so prefix it with the entry type (`keyFiguresFigures`). Its `fields` are the item's layout, and they may hold a list themselves; an inner list comes first in `lists`.

## After a change

`components/validate` says `site.migration` until `components/migration` writes the migration of the new content model; then back the database up and run `craft up`. Renaming a handle makes a new field instance (the old content stays in the old one): rename only before the component holds content.
