# templates/<variant>.twig

One Twig template per variant, shared by the site and the editor's preview. It is the component's structure: what goes inside what, hard-coded; every look (colour, spacing, size, layout values) comes from the preset through the node classes. Contract: the plugin's `docs/specs/P3-CONTRACTS.md`; the library's own templates (the plugin's `src/components/*/templates/`) are worked examples.

## The context

| Variable | What it is |
|---|---|
| `c` | the node classes: `fl.attrs(c, id)`, `c.tag(id)`, `c.visible(id)` |
| `p` | the props, resolved: the block's content on the site, the placeholders and samples in the preview |
| `t`, `o`, `r` | the manifest's toggles, options and refs, as the preset sets them |
| `s` | the preview states the editor turns on |
| `fl` | the plugin's helpers |
| `meta` | `blockId`, the mode, the component and preset |

Content comes **only** through `p`: never read `entry`, globals or `craft.*` in a component template, or the preview and the site would differ.

## Rules

- **Every element of a node renders through `fl.attrs(c, '<id>')`.** It writes the preset's classes, and in the preview the editor's hooks; a static class the structure needs goes in its options: `fl.attrs(c, 'tabs', {class: 'overflow-x-auto', id: 'fl-tabs-' ~ meta.blockId})`.
- **A text writes its tag with `c.tag('<id>')`**, so the preset's «HTML tag» and the block's «Title tag» apply: `<{{ c.tag('title') }} {{ fl.attrs(c, 'title') }}>{{ p.title }}</{{ c.tag('title') }}>`.
- **Guard each part** with its visibility and its content, so a node hidden on every breakpoint and an empty field leave no empty element: `{% if c.visible('title') and p.title is not empty %}…{% endif %}`.
- **A rich text** renders as a `div` (`<div {{ fl.attrs(c, 'text') }}>{{ p.text }}</div>`): its value is HTML, already safe.
- **A list** loops over its prop: `{% for item in p.figures %}<div {{ fl.attrs(c, 'figure') }}>…{{ item.value }}…</div>{% endfor %}`, its container guarded by `p.figures|length > 0`.
- **Fragments** render through their partials under `_fl/_fragments/`, with the context passed on and `only`:
  - button: `{% include '_fl/_fragments/button.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'button', link: p.button} only %}`;
  - image: `{% include '_fl/_fragments/image.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'photo', asset: p.photo} only %}`;
  - heading: `{% include '_fl/_fragments/heading.twig' with {c: c, p: p, t: t, fl: fl, meta: meta, id: 'heading'} only %}`;
  - links: `{% include '_fl/_fragments/links.twig' with {c: c, fl: fl, meta: meta, id: 'menu', links: p.menu} only %}`;
  - form: `{% include '_fl/_fragments/form.twig' with {c: c, fl: fl, meta: meta, s: s, id: 'form', form: p.form} only %}`;
  - video (a player, a loop or a YouTube or Vimeo embed): `{% include '_fl/_fragments/video.twig' with {c: c, fl: fl, meta: meta, id: 'video', video: p.video, poster: p.videoPoster, captions: p.videoCaptions, mode: p.videoMode ?: 'player', link: p.videoLink} only %}`;
  - carousel controls, before the carousel's viewport: `{% include '_fl/_fragments/carousel-controls.twig' with {c: c, id: 'controls', fl: fl, t: t, count: p.slides|length} only %}`.
  Each partial's header lists its inputs.
- **Interactive behaviour** comes from the plugin's runtime through its `data-fl-*` hooks (the plugin's `resources/runtime/HOOKS.md`: tabs, accordions, carousels, the nav). Write no `<script>` in a component template. A behaviour of the component's own goes in the site's `src/js/app.js`, keyed to an attribute of the template, started on the document and on each `fl:render`, which the editor's preview sends to the block's new markup after every change (HOOKS.md §11). The event's target is the block's root, which may carry the attribute itself, so `start` checks it as well as what it holds: `function start(root) { if (root instanceof Element && root.matches('[data-counter]')) startCounter(root); root.querySelectorAll('[data-counter]').forEach(startCounter); }`, then `start(document); document.addEventListener('fl:render', (event) => start(event.target));`.
- **Tailwind classes** in the template are scanned by the site's CSS build (`_fl-sources.css`); a class only a preset gives is in the safelist `css/export` writes. A Brand text style is `fl-text-<slot>` (`fl-text-h2`: its size, weight, line height, font and letter spacing); write any other arbitrary font size as `[font-size:…]`, never `text-[var(…)]`, which Tailwind reads as a colour.

## Accessibility

The template owns the semantics the preset cannot: headings in order under the page's (a module's title is an `h2` under its Section's), a list of links or cards in reading order, buttons for actions and links for places, an image's alt from its asset. Check the page with the browser's accessibility tree, or the site's axe run where the project has one.
