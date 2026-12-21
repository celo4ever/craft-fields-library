# A component of your own

When your site needs a block the library doesn't have, you can write it as a component of your own. It gets its own fields, template and presets, and once it's installed, it works exactly like a library component. Editors add it to pages, and you style it in the preset editor with the Brand's values. The steps below build one, a store list that shows each store's city and opening hours.

If your block is made only of content, such as titles, texts, images, buttons and lists, you can build it in the editor instead, without writing its files, as [Build a component in the editor](structure-mode.md) shows.

If you'd rather have Claude Code build it, describe the block you need. Its `fields-library-component` skill knows every file of a package, tells when a block should be a component and when a plain Craft block, and checks its work with the `components/validate` command. It needs the plugin's skills in your project, which the `skills/install` command adds, as [Set up once](../figma/setup.md#in-the-project) describes. For the store list, ask:

```prompt
Make a store list block for this site, where each store has a city and opening hours. Build it as a component with presets.
```

> [!NOTE]
> The commands are written for `php craft`. In a DDEV project, run them as `ddev craft` and `ddev npm`.

A component of your own suits a block you reuse and whose look people will want to tune, such as a stats row, a store list or a team grid. Before you write one, check the two lighter options. If a library component almost fits and only its markup needs a change, [customise it](customising.md) instead. If the block is a one-off with nothing to style, a [plain Craft block](craft-block.md) is enough.

## 1. Create it

The `components/create` command writes a starting package and the migration that installs it. Give it a handle named after the block's job, in lower-case words joined by hyphens, and the name editors see:

```bash
php craft fields-library/components/create store-list --name="Store list"
```

It lists each file it writes:

```text
  new component.php
  new templates/default.twig
  new presets/default.json
  new content-model.json
  new migrations/m261124_061147_fl_component_store_list.php
Created the component 'store-list' in /var/www/html/fields-library/components/store-list.
Next: edit it and check it with `php craft fields-library/components/validate store-list`; to install it, back the database up, run `php craft up`, then `php craft fields-library/css/export` and the site's CSS build.
```

A handle another component already has is refused. By default, the component is a module, which goes inside a section. If your block needs the full width of the page, make it a section instead with the `--engine` option:

```bash
php craft fields-library/components/create store-list --name="Store list" --engine=sections
```

The result already works, with a title, a text, a button and one preset, so you could install it straight away. You'll change four files in its folder, `fields-library/components/store-list/`, and the `componentsPath` setting of `config/fields-library.php` can move that folder:

| File | What it contains |
|---|---|
| `content-model.json` | The block's fields, in the order an editor sees them |
| `component.php` | What each element shows, and the elements the editor selects and styles |
| `templates/default.twig` | The markup |
| `presets/*.json` | The presets it ships, one file each |

The migration in your site's `migrations/` folder creates the entry type and its fields, and installs the presets.

## 2. Shape the content

Each field in the `content-model.json` file is an instance of a field the plugin bundles, under a name of your own. Because the fields are the plugin's, the package installs on any Fields Library site. A field reads like this:

```json
{"kit": "text", "field": "fl_simpleLabel", "handle": "headline", "label": "Title"}
```

These are the fields you can use:

| `kit` | `field` | Contains |
|---|---|---|
| `text` | `fl_simpleLabel` | A short text, such as a title, a label or a figure |
| `longText` | `fl_excerpt` | A plain paragraph |
| `richText` | `fl_simple_rich_text` | Formatted text |
| `inlineText` | `fl_inline_text` | A title or a short text with bold, italic, links or the Brand's text marks, and no paragraphs |
| `link` | `fl_link` | A link and its label, shown as a button or a link |
| `image` | `fl_image_video` | An image or a video |
| `poster` | `fl_image` | A video's poster image |
| `captions` | `fl_video_captions` | A video's captions, one WebVTT file |
| `videoMode` | `fl_video_mode` | **Plays as**, whether a video plays as a player or as a silent loop |
| `videoLink` | `fl_video_link` | A YouTube or Vimeo link for a video |
| `switch` | `fl_light_switch` | On or off |
| `headingTag` | `fl_heading_tag` | The block's **Title tag**. Keep `fl_heading_tag` as its handle |
| `form` | `fl_form` | A form of your forms plugin |
| `animation` | `fl_animation` | An animated scene pasted from a design tool, drawn instead of an image slot's image |

A store list needs a list of stores, each with its own fields, and a list takes two entries in `content-model.json`. First, add the list among the block's fields, after the text:

```json
{"kit": "list", "field": "storeListStores", "label": "Stores"}
```

Next, describe its items under `lists`, after `fields`. Give the list the prop the template reads, its Matrix field, its item's entry type and the item's fields:

```json
"lists": [
    {
        "prop": "stores",
        "field": {"handle": "storeListStores", "name": "Store list · Stores"},
        "entryType": {"handle": "storeListStore", "name": "Store list · Store"},
        "fields": [
            {"kit": "text", "field": "fl_simpleLabel", "handle": "city", "label": "City"},
            {"kit": "text", "field": "fl_simpleLabel", "handle": "hours", "label": "Opening hours"}
        ]
    }
]
```

Both handles start with the block's entry type, `storeList`, because Craft shares field handles across the whole site.

A few more rules apply:

- A field's `handle` is the name the manifest reads. Craft reserves some names, such as `title`, `link` and `url`, so write `headline` instead.
- Leave out uids. The package derives the same ones on every site.

> [!WARNING]
> Once blocks hold content, don't rename a field's handle. A new handle makes a new field, and the editors' content stays behind in the old one.

## 3. Declare it and write its template

The `component.php` file returns plain PHP data that tells the plugin what content the component shows, and which elements the editor can select and style.

- **Props** are the content. Each prop reads one field, named by its handle in `source`, and has a `placeholder` that the editor's preview shows.
- **Elements** are listed in `variants.default.nodes`. Each has an `id`, the `label` the editor's tree shows, and a `tag`. A text tag (`h1`–`h6`, `p`, `span`) gives the element the type controls, and a `div` the layout ones. `heading` names the element whose tag the **Title tag** field chooses. Mark `focusable` an element your template or script puts in the tab order with a `tabindex`, such as a panel or a scroll area, so a preset can give it a **Focus** look and a focus ring, as it can a button or a link. Mark `media` an element that always draws a picture or a video under its content, such as a slideshow behind a heading, so the buttons over it take their **Focus** › **Over an image** look; an element whose background image or video comes from the block or its preset is marked by the plugin itself when your template prints it with `fl.attrs`, passing a block's background in `background`, as the library's templates do.
- **A list** is a prop of type `blocks` whose `source` is its Matrix field. Each field of its items is a prop named after it, such as `stores.city`.
- **A prop that reads an image, a list or a global** can name, in `node`, the elements that render it. While a preset hides all of them on every screen size, the site skips reading it. Name every element that shows it, or leave `node` out. Text props need none.

For the store list, add the list and the fields of its items to `props`, after `text`:

```php
'stores' => [
    'type' => 'blocks',
    'label' => 'Stores',
    'source' => 'storeListStores',
    'node' => ['stores'],
    'placeholder' => [
        ['city' => 'Bristol', 'hours' => 'Mon–Sat, 9:00–18:00'],
        ['city' => 'Leeds', 'hours' => 'Mon–Fri, 10:00–19:00'],
        ['city' => 'Glasgow', 'hours' => 'Tue–Sun, 10:00–17:00'],
    ],
],
'stores.city' => ['type' => 'text', 'label' => 'City', 'source' => 'city'],
'stores.hours' => ['type' => 'text', 'label' => 'Opening hours', 'source' => 'hours'],
```

Then add the elements that show them to `variants.default.nodes`, after the text. The `store` element is marked `item`, so a preset can give a store a hover look of its own:

```php
[
    'id' => 'stores',
    'label' => 'Stores',
    'tag' => 'div',
    'children' => [
        [
            'id' => 'store',
            'label' => 'Store',
            'tag' => 'div',
            'item' => true,
            'children' => [
                ['id' => 'city', 'label' => 'City', 'tag' => 'h3'],
                ['id' => 'hours', 'label' => 'Opening hours', 'tag' => 'p'],
            ],
        ],
    ],
],
```

The template holds the structure only, and every look comes from the preset. It reads the content from `p`, never from `entry` or `craft.*`, so the editor's preview, which has no entry, renders exactly what the site renders. Add the loop after the text, in `templates/default.twig`:

```twig
{% if c.visible('stores') and p.stores|length > 0 %}
    <div {{ fl.attrs(c, 'stores') }}>
        {% for store in p.stores %}
            <div {{ fl.attrs(c, 'store') }}>
                {% if c.visible('city') and store.city is not empty %}<{{ c.tag('city') }} {{ fl.attrs(c, 'city') }}>{{ store.city }}</{{ c.tag('city') }}>{% endif %}
                {% if c.visible('hours') and store.hours is not empty %}<{{ c.tag('hours') }} {{ fl.attrs(c, 'hours') }}>{{ store.hours }}</{{ c.tag('hours') }}>{% endif %}
            </div>
        {% endfor %}
    </div>
{% endif %}
```

- The `fl.attrs` function gives an element its preset's classes. Put it on every element the manifest declares, because the editor selects elements through it.
- The `c.tag` function writes a text's tag, so the preset's **HTML tag** and the block's **Title tag** apply.
- The `c.visible` function and an empty check leave out an element that's hidden everywhere or has no content.
- Write no `<script>`. Tabs, accordions and carousels come from the plugin's front-end runtime.

With the placeholder's three stores, the preview renders this markup. The preset doesn't style the new elements yet, so they have no classes:

```html
<div>
    <div>
        <h3>Bristol</h3>
        <p>Mon–Sat, 9:00–18:00</p>
    </div>
    <div>
        <h3>Leeds</h3>
        <p>Mon–Fri, 10:00–19:00</p>
    </div>
    <div>
        <h3>Glasgow</h3>
        <p>Tue–Sun, 10:00–17:00</p>
    </div>
</div>
```

A component that needs a script of its own, such as a counter or a map, keeps it in your site's `src/js/app.js` file, keyed to an attribute of its template (`data-counter`). Start it on the page, and again on each `fl:render` event. The editor's preview sends that event to the block's new markup after every change, so the script works in the preview as it does on the site. The event's target is the block's own element, which may carry the attribute itself:

```js
// Every [data-counter] in root, root itself included: the event's root is the block's own element.
function start(root) {
  if (root instanceof Element && root.matches('[data-counter]')) startCounter(root);
  root.querySelectorAll('[data-counter]').forEach(startCounter);
}
start(document);
document.addEventListener('fl:render', (event) => start(event.target));
```

The library's own components, in the plugin's `src/components/` folder, are worked examples of every key, and of the shared parts a template includes, such as the button.

## 4. Give it looks

Each file in `presets/` is one preset, named after its handle. One of them sets `"isDefault": true`, and a new block uses it, with its **Preset** reading **Default · <its name>**. A style is a control's value, never a class, so it follows the Brand:

```json
"title": {"style": {"textStyle": "h3", "fontWeight": "bold", "lineHeight": "tight", "textColor": "neutral-900"}}
```

Give the outer element `"paddingX": "section", "maxWidth": "section", "centerX": "auto"`, the Brand's gutter and its content width, so the block lines up with the nav and the library's blocks. The plugin's `schemas/controls.json` file lists every value of every control.

## 5. Check it

The `components/validate` command checks each file against your site, and renders every preset the way the editor previews it, so a template error shows up here too:

```bash
php craft fields-library/components/validate store-list
```

Right after you add the list, it asks for a migration, because the content model changed:

```text
  [site.migration] content-model.json: No migration installs this content model: run `php craft fields-library/components/migration store-list`.
store-list: 1 problem(s).
```

The `components/migration` command writes the new migration and deletes the old one, because a package keeps a single migration, for its current fields:

```bash
php craft fields-library/components/migration store-list
```

It prints:

```text
  new migrations/m261124_061221_fl_component_store_list.php
  removed migrations/m261124_061147_fl_component_store_list.php
Next: back the database up and run `php craft up`.
```

Run the check again, and it ends with `store-list: valid.` When a file is wrong, the check names each problem with its file and place:

```text
  [preset.invalid_value] presets/default.json: settings.nodes.title.style.textStyle: Unknown value "huge" for group 'textStyle'.
store-list: 1 problem(s).
```

## 6. Install it

1. Back up the database.
2. Run `php craft up`. The migration creates the entry type and its fields, and installs the presets.
3. Run `npm run build`, then the `css/verify` command, which must report 0 missing.

For the store list, `php craft up` prints:

```text
*** applying m261124_061221_fl_component_store_list
    > saved the field storeListPreset
    > saved the entry type storeListStore
    > saved the list field storeListStores
    > saved the entry type storeList
    > added storeList to fl_modules_engine, in the group «Custom»
    > presets: {"add":1}
*** applied m261124_061221_fl_component_store_list (time: 0.118s)
```

Its presets are then in **Fields Library › Presets**, under **Custom**, marked **Own**. On a page, open **Custom** in a section's **Modules** tab, or click **New section** under **Sections** for a section, and you'll find the block there. Commit the package, the migration and `config/project/`, and deploy them as [Deploying](../getting-started/deploying.md) describes.

Once it's installed, its presets belong to the editor. A preset file you add or change later reaches the site with the `presets/install` command, which never overwrites a preset someone has changed.

## Remove it

To remove the component, back up the database and run the `components/remove` command:

```bash
php craft fields-library/components/remove store-list
```

After you confirm, it takes the presets, the entry type and its fields out of Craft, then deletes the package's migrations and folder. It refuses while a page, a draft or a global set still holds one of its blocks, whichever preset the block picked, because deleting the entry type would delete those blocks too. It also refuses while another preset points at one of its presets.

The check sees only the site it runs on. When you deploy the removal, `craft up` checks each other environment the same way: while its content holds one of the component's blocks, it refuses to delete the entry type, changes nothing and names the pages. Remove those blocks there, then run `craft up` again.

When the component has sample images, the removal also writes a migration, `m…_fl_remove_<handle>.php` with the handle's hyphens as underscores, that deletes them on every other environment. Commit it with the rest, and `craft up` runs it where you deploy.

> [!WARNING]
> The package's folder and migrations are deleted for good. Commit the folder first if you might want it back.

