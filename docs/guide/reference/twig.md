# Twig functions

When you write a site template of your own, or customise a component's template, the `fl` variable gives you the functions Fields Library renders with. It's available in every Twig template, and each kind of template uses it differently. Site templates render a page's blocks and globals with it. Component templates turn an element into HTML attributes, inline an SVG or an icon, and work with rich text and forms. Your layout prints the Brand's font tags and the site's favicon.

## In site templates

These functions render Fields Library content into a page. They're the ones you need outside a component's own template, in `_layout.twig`, `_page.twig` or any template of your own.

### `fl.renderBlocks(blocks, options)`

The `fl.renderBlocks` function renders every block of a Matrix field in order, such as a page's sections or the modules inside one section. The starter's `_page.twig` template prints a whole page with it:

```twig
{{ fl.renderBlocks(entry.fl_sections_engine ?? []) }}
```

If no component renders a block, such as an entry type of your own, the block renders through its partial template, `_partials/entry/<handle>.twig`. Without one, it prints nothing. [A plain Craft block](../extending/craft-block.md) shows how to write that template.

The optional `options` are the ones `fl.renderPreset` takes, below, and each block gets them.

### `fl.renderBlock(block, options)`

The `fl.renderBlock` function renders one block, a single Matrix entry, rather than a whole field. Use it when you hold one entry of your own and want it rendered as `fl.renderBlocks` would render it:

```twig
{{ fl.renderBlock(block) }}
```

A `null` block renders nothing. Its optional `options` are `fl.renderPreset`'s, plus `preset`, a preset or its uid, to render the block in another preset than the one its field holds.

### `fl.renderGlobal(component, options)`

The `fl.renderGlobal` function renders a global component: the library's `'nav'` or `'footer'`, or one imported from Figma, such as `'home-nav'`. It reads the content and the chosen preset from the global set the component is bound to. The starter's layout renders the header with it:

```twig
{% if globalComponents.nav %}{{ fl.renderGlobal(globalComponents.nav) }}{% endif %}
```

### `fl.siteGlobals()`

The `fl.siteGlobals` function returns the header and footer every page shows, as `{nav, footer}`. They're the global components chosen in **Fields Library › Settings**, or in `globals` in `config/fields-library.php`, and the library's `nav` and `footer` by default. The starter's layout merges a page template's own `globalComponents` over them, so one page can show another header or footer, or none (`false`):

```twig
{% set globalComponents = fl.siteGlobals()|merge(globalComponents ?? {}) %}
```

### `fl.sitePopups()`

The `fl.sitePopups` function prints what **Library · Popups** in **Globals** holds: the site-wide popups, each a section on a Popup preset, and the label a section on the **Cursor label** preset shows by the mouse over a carousel or a card linked as a whole. It prints them while **Site-wide popups** is on in **Fields Library › Settings**, or `sitePopups` in `config/fields-library.php`, and nothing otherwise. A popup stays closed until a link to its anchor or its preset's trigger opens it. The starter's layout prints them after the footer, and a page template sets `sitePopups` to `false` to leave them out on its page, the cursor label with them:

```twig
{% if sitePopups ?? true %}{{ fl.sitePopups() }}{% endif %}
```

### `fl.richText(value, c, node)`

The `fl.richText` function prints a rich text field the way the components print one, for a template of your own such as a post's. CKEditor's HTML comes out as it is. On a site without CKEditor, the field contains plain text, and each of its paragraphs comes out escaped, in a `<p>`. An empty field prints nothing.

To show a long text in the Brand, render it in a Rich text style instead (Presets › Styles › Rich text), whose elements each take their own look: its paragraphs, headings, lists, quotes and links. The starter's post template prints the post's body in the default one, reading the entry's rich text field:

```twig
{{ fl.renderPreset('rich-text-style', null, {source: entry}) }}
```

For example, the plain text `First <b>line</b>`, a blank line and `Second` prints:

```html
<p>First &lt;b&gt;line&lt;/b&gt;</p><p>Second</p>
```

In a component's own template, pass its node classes `c` too, and each element of the text, every paragraph, heading, list, quote and link, takes the classes of its node. That's how the Rich text style's template prints its text:

```twig
{{ fl.richText(p.text, c) }}
```

The optional `node` names the element whose children hold the text's elements, such as a card's `description`, so one component can style a text of its own the same way.

### `fl.renderPreset(component, preset, options)`

The `fl.renderPreset` function renders one component directly, by its handle and a preset. The preset is a preset object, its uid, or `null` for the component's default. It reads its content from the element you pass in `source`, as the post template above does, and without one it reads none. Use it to show a style with an entry's text, or to preview a preset on a page of your own, outside the normal content flow:

```twig
{{ fl.renderPreset(preview.component, null, {mode: 'preview', variant: preview.variant, settings: preview.settings}) }}
```

It takes the same `options` as the renderer, such as `source`, the entry or global it reads its content from, `mode` (`'site'` or `'preview'`), `variant`, `settings` to preview settings that aren't saved yet, and `states` to force preview states on.

## In component templates

These functions belong in a component's own template, `templates/<variant>.twig`, or in a wrap or an eject of one. They turn a node id, from the template's `c` parameter (its node classes), into real markup.

### `fl.attrs(c, nodeId, attrs)`

The `fl.attrs` function prints every attribute of one element: the classes its preset compiles, the `style` its background image needs, and any other attribute you pass, escaped and in order. For example, the heading fragment prints the Hero's title with `fl.attrs(c, 'heading.title')`, and on the Split preset the site gets:

```html
<h1 class="fl-text-h2 md:fl-text-h1 lg:fl-text-h1 font-semibold text-[var(--fl-ink)]">
```

The library's own templates and fragments pass no class, because every look is a preset's value. A template of your own, such as a wrap or a component you wrote, can still pass one in `class`, and it's added to the preset's:

```twig
<div {{ fl.attrs(c, 'card', {class: 'js-counter'}) }}>
```

If your template adds a class that the preset also compiles, pass that class string or list in `without`, and the preset's copy is left out.

It also writes the hooks the runtime and a preset's states read:

- `data-fl-media` on an element that draws a picture or a video under its content: one you pass the block's `background`, as the library's templates do, one whose preset gives it a background image, or one its manifest marks `media`. **Focus** › **Over an image** and **With a background video** read it.
- `data-fl-before`, and the colours of the Section before in `style`, on a Section whose preset turns on **Color from the Section before**.
- `data-fl-cursor` on a carousel's viewport whose preset sets a **Cursor label**.

The `fl.cls` function writes none of these, so print those elements with `fl.attrs`.

### `fl.cls(c, nodeId)`

The `fl.cls` function returns only an element's classes, without the rest of its attributes. Use it when the classes go inside a `class` attribute you write yourself:

```twig
<span class="{{ fl.cls(c, 'heading.title') }}">
```

On the Hero's Split preset, it prints `fl-text-h2 md:fl-text-h1 lg:fl-text-h1 font-semibold text-[var(--fl-ink)]`.

### `fl.svg(c, nodeId, asset, attrs)`

The `fl.svg` function inlines an SVG asset's markup. It merges the attributes `fl.attrs` would give the node into the SVG's own, so the node's classes, such as a colour, reach the `<svg>` element itself:

```twig
{{ fl.svg(c, id, asset, {role: label != '' ? 'img' : null}) }}
```

It renders nothing when the asset has no SVG markup.

### `fl.styleIcon(c, nodeId)`

A button or link node takes its look from a Button style or Link style preset, and that style may have an icon. The `fl.styleIcon` function returns that icon, already classed, or `null` when the style has no icon. The button and link fragments use it to render the icon after the label:

```twig
{% set icon = fl.styleIcon(c, id) %}
{% if icon %}{{ icon.svg }}{% endif %}
```

### `fl.formParts(c, nodeId)`

The `fl.formParts` function returns the styled parts of a form node, such as its rows, fields, labels, buttons and messages, in the shape a forms plugin's adapter expects, so the adapter can put a preset's classes on its own markup. It's used when a Form module or an imported form renders, not in an ordinary component template:

```twig
{% set html = form.html(fl.formParts(c, id), fl.formSample(s ?? [], id)) %}
```

### `fl.formSample(states, nodeId)`

The `fl.formSample` function returns the sample state a form node's preview should show: invalid, sent, or `null` for its normal state. It reads the template's active preview states, `s`:

```twig
{{ fl.formSample(s ?? [], id) }}
```

### `fl.icon(name)`

The `fl.icon` function inlines a site icon from `web/assets/icons/`, for an icon your own template hard-codes rather than one that a component's content or style chooses. Pass the file's name with its `.svg` extension:

```twig
{{ fl.icon('arrow-right.svg') }}
```

Any other name prints nothing.

### `fl.imageLoading(c, nodeId, candidate)`

The `fl.imageLoading` function returns how one `<img>` should load, as `{loading, fetchpriority}`, from where it sits on the page. The first image of the page's first content block gets `fetchpriority` `high` and loads eagerly, with no `loading` attribute. An image further down the page, or one hidden at some breakpoint, gets `loading` `lazy`. Call it once per image you render, in page order:

```twig
{% set loading = fl.imageLoading(c, id) %}
<img {{ fl.attrs(c, id, {loading: loading.loading, fetchpriority: loading.fetchpriority}) }}>
```

For an icon, such as a chip's, pass `false` as `candidate`, so it never takes the page's first-image priority from the photo that matters.

### `fl.imageSizes(c, nodeId, asset, dims)`

The `fl.imageSizes` function returns the `sizes` of one `<img>` and the widest it is drawn at, as `{sizes, widest, cover}`, read from its preset: on each screen size, the widest its width, its column or its container lets it be. Pass `widest` to the asset's `srcset()` and `src()`, so the image is delivered up to the width that fills it on a 2× screen and no wider. Where the preset leaves the width to the content, `sizes` is `100vw` and `widest` is empty, so every width is offered. If the image's **Image fit** is **Contain** and its height is set in px or rem, `sizes` is that height times the file's ratio instead, the widest the picture is drawn, and `widest` stays empty. Pass `false` as `dims` when the `<img>` doesn't carry its asset's width and height.

An image that covers a box whose height the preset doesn't state, such as a Section's background behind its text, is drawn as wide as that box's height allows, which the server can only reckon from the screen's height. A Section with a lot of text is taller than the screen on a phone, and draws its picture wider than that. For such an image `cover` holds the file's width over its height. Pass it as `data-fl-cover-ratio`, and once the page is laid out the runtime raises `sizes` to the width the picture is really drawn at, so the browser loads the file it needs ([runtime hooks](runtime.md#pictures-that-cover-a-tall-box)):

```twig
{% set slot = fl.imageSizes(c, id, asset) %}
{% set srcset = asset.srcset(slot.widest) %}
<img {{ fl.attrs(c, id, {src: asset.src(slot.widest), srcset: srcset, sizes: srcset ? slot.sizes : null, alt: asset.alt, width: asset.width, height: asset.height, data: srcset and slot.cover ? {'fl-cover-ratio': slot.cover} : {}}) }}>
```

### `fl.drawsBackgroundImage(c, nodeId)`

The `fl.drawsBackgroundImage` function tells a block's background layer, **Background media** in the preset editor, the element where a background video plays, whether it draws the block's background image. It's true where the block covers or fits its box with the image once: its **Image size** is `cover` or `contain`, with no repeat. The layer then draws the image as an `<img>` that loads like any other, and `fl.attrs` gives that `<img>` the block's image size, position and corners when you pass it the `background`. Where it's false, the block paints the image itself, as the CSS background `fl.attrs` writes on it. The background fragment draws it this way:

```twig
{% if background and background.hasImage() and fl.drawsBackgroundImage(c, id) %}
  {% set slot = fl.imageSizes(c, id, background.image, false) %}
  <img {{ fl.attrs(c, id, {background: background, src: background.image.src(slot.widest), srcset: background.image.srcset(slot.widest), sizes: slot.sizes, alt: '', data: slot.cover ? {'fl-cover-ratio': slot.cover} : {}}) }}>
{% endif %}
```

### `fl.link(url, label)`

The `fl.link` function wraps a URL you hard-code in a template, rather than one that comes from content, so it renders through the same link fragment as any other link. For example, the nav's logo links to the home page this way:

```twig
{% include '_fl/_fragments/link.twig' with {c: c, fl: fl, meta: meta, id: 'logoLink', link: fl.link('/'), asset: p.logo, imageId: 'logo'} only %}
```

It returns `null` for an empty URL.

### `fl.plain(value)`

The `fl.plain` function returns a rich text's words as plain text, for a place where its tags can't go, such as a link's label or an `aria-label`. Its tags are left out, a line break or a paragraph's end becomes a space, and its entities are decoded, so Twig escapes the result once. The Table of contents labels each link with its Section's title this way:

```twig
{{ fl.plain(item.label) ?: item.anchor }}
```

An empty value returns an empty string.

### `fl.inline(richText)`

A heading can only hold inline text, but its title is a rich text field. The `fl.inline` function turns a rich text value into inline markup for such an element:

```twig
<h2 {{ fl.attrs(c, 'title') }}>{{ fl.inline(p.title) }}</h2>
```

When the rich text is only paragraphs, their contents are joined with `<br>`. For example, the two paragraphs `<p>Web for <strong>growing</strong></p>` and `<p>teams</p>` print:

```html
Web for <strong>growing</strong><br>teams
```

Anything else, such as a list or a quote, is kept as it is, and an empty value prints nothing.

> [!WARNING]
> `fl.inline` prints what you pass it as HTML, a plain string included. Pass it a rich text field's value, such as a component's title, or a string you wrote yourself, never text a visitor typed: escape that first with Twig's `e` filter.

### `fl.inlineIn(richText, c, node)`

The `fl.inlineIn` function prints a text as `fl.inline` does, for the element of the node `node`. When that node plays the headline in its preset (Motion › Enters as › Headline) and the Brand's Headline entrance is Letter by letter or Word by word, it splits the text for that entrance: each letter or word in its own element, hidden from assistive technology beside a copy of the whole text, so a screen reader reads the heading as one phrase. Use it for a heading of your own that a preset can make the page's headline:

```twig
<h1 {{ fl.attrs(c, 'title') }}>{{ fl.inlineIn(p.title, c, 'title') }}</h1>
```

In any other node, or while the Headline entrance is anything but **Letter by letter** or **Word by word**, it prints exactly what `fl.inline` prints. The warning above applies to it too.

### `fl.pricingTable(plans)`

The `fl.pricingTable` function turns a Pricing block's plans into the rows of a comparison table, `{plans, groups}`. You need it only when you wrap or eject the Comparison template of Pricing:

```twig
{% set table = fl.pricingTable(p.plans) %}
```

Each group has a `label`, or `null`, and its `rows`. Each row has a feature's `label` and one cell per plan, `{value, included}`. A feature a plan doesn't list, or marks **Not included**, isn't included in that plan's cell. The groups and rows keep the order in which the plans first name them.

### `fl.socialNetwork(slug)`

The **Network** field of the Company global stores a network's value, such as `instagram` or `linkedin`. The `fl.socialNetwork` function returns that network as `{label, icon}`, where `label` is the network's name and `icon` an inline `<svg>` in `currentColor`, hidden from screen readers. The footer draws the icon through its `socialImage` element and the label in its `socialLabel` element, which its presets show to screen readers only, so a screen reader names the link:

```twig
{% set network = fl.socialNetwork(item.network ?? null) %}
{% if network %}{{ fl.svg(c, 'socialImage', network.icon) }}<span {{ fl.attrs(c, 'socialLabel') }}>{{ network.label }}</span>{% endif %}
```

It returns `null` for an empty or unknown value, which is a link set to **Other**, so your template shows the link's own icon instead.

## In layouts

### `fl.brandFonts()`

The `fl.brandFonts` function prints the Brand's font tags: a stylesheet link for each font you host yourself, then the Google Fonts preconnects and the stylesheet request for the rest. While the Brand plays a transition between pages (**Transition between views** on the Motion tab, or on **Auto** the crossfade an earlier **Page transitions** turned on), it prints that transition's switch first, as a short `<style>`: Chrome finds the switch on the page arriving only when it comes before the page's stylesheets, and otherwise often opens the page with no transition. Put it in your layout's `<head>`, before any stylesheet, and nowhere else, because a page loads its fonts once:

```twig
<head>
  {{ fl.brandFonts() }}
</head>
```

For a Brand whose fonts are all from Google Fonts, such as this website's DM Sans, it prints:

```html
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&amp;display=swap">
```

With a transition between pages on, it prints this first:

```html
<style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
```

### `fl.favicon()`

The `fl.favicon` function prints the site's icon tags from the **Favicon** field of **Library · Company**. Put it in your layout's `<head>`, after `fl.brandFonts()`:

```twig
<head>
  {{ fl.brandFonts() }}
  {{ fl.favicon() }}
</head>
```

An SVG or an ICO prints as it is, as the tab's icon. Any other image prints as two tags, a 32 px tab icon and a 180 px home-screen icon (`apple-touch-icon`), each a square PNG Craft makes from it. With no favicon picked, it prints nothing. The starter's layout includes it, and the `install/frontend` command tells you when your own layout lacks it.
