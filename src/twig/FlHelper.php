<?php

namespace celo4ever\fieldslibrary\twig;

use Craft;
use craft\elements\Asset;
use craft\helpers\Html;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\brand\Brand;
use celo4ever\fieldslibrary\brand\BrandMotionSystem;
use celo4ever\fieldslibrary\controls\Compiler;
use celo4ever\fieldslibrary\forms\FormProvider;
use celo4ever\fieldslibrary\presets\Preset;
use celo4ever\fieldslibrary\render\Favicon;
use celo4ever\fieldslibrary\render\HeadlineSplit;
use celo4ever\fieldslibrary\render\HtmlAttributes;
use celo4ever\fieldslibrary\render\views\BackgroundView;
use celo4ever\fieldslibrary\render\NodeClasses;
use celo4ever\fieldslibrary\render\RenderEngine;
use celo4ever\fieldslibrary\render\RichTextNodes;
use celo4ever\fieldslibrary\render\TrustedHtml;
use celo4ever\fieldslibrary\render\SiteReader;
use celo4ever\fieldslibrary\render\views\AssetView;
use celo4ever\fieldslibrary\render\views\LinkView;
use celo4ever\fieldslibrary\render\views\PricingTable;
use celo4ever\fieldslibrary\social\Networks;
use Twig\Markup;

// The 'fl' Twig helper (P3-CONTRACTS §2.4).
// - Site templates: fl.renderBlocks(entries), fl.renderBlock(entry), fl.renderGlobal('nav'|'footer'),
//   fl.renderPreset(component, preset, options), mirroring the renderer; fl.richText(value) prints a rich text field
//   as the components do (a post's body); fl.siteGlobals() gives the header and footer the settings choose.
// - Component templates: fl.attrs(c, nodeId, {...}) and fl.cls(c, nodeId); fl.svg(…) inlines an SVG
//   asset with the same attributes; fl.link(url, label) wraps a hard-coded href as a LinkView;
//   fl.styleIcon(c, nodeId) gives the icon element of the node's style (P13; the button and link fragments draw it);
//   fl.formParts(c, nodeId) gives the parts of a form node for the forms plugin's adapter to draw, and
//   fl.formSample(s, nodeId) the state the preview shows it in;
//   fl.icon(name) inlines a site icon (assets/icons/<name>, its name with .svg); fl.inline(richText) gives a rich text's
//   paragraphs joined by <br>, for a heading; fl.imageLoading() tells the image fragment how an <img> loads where
//   it sits in the page, and fl.imageSizes() the sizes of its slot; fl.drawsBackgroundImage() tells the background
//   fragment whether its layer draws the block's background image as an <img>.
// - Layouts: fl.brandFonts() prints the brand font <link> tags (Brand v2).
//
// Preview-mode hooks (P4-CONTRACTS §4.2), on every element of a node and never on the site:
// - data-fl-node: the node id;
// - data-fl-static: the static tokens the template passed, after the node's motion role classes (roleHooks()), so
//   the editor can rebuild the class as these plus freshly compiled tokens (PV2);
// - data-fl-component and data-fl-preset: on the elements of the variant's top-level nodes, so hooks of a
//   nested render (testimonials → card) are scoped to their own component (PV4);
// - data-fl-server: when the class cannot be rebuilt that way, because the template reads the node's
//   classes (manifest editor.serverNodes), fl.attrs was told to drop tokens ('without') or the element is a
//   background layer's <img>, whose fit is its holder's, so a style change takes a server render (PV5).
//
// The engine is built on first use, so registering the global costs nothing on pages that never render
// a component.
final class FlHelper
{
    // Pre:  $engine returns the request's RenderEngine
    // Post: nothing is built until a render method is called
    public function __construct(private readonly \Closure $engine)
    {
    }

    // Pre:  $blocks yields Matrix entries or their ItemViews (a query or collection is read with all())
    // Post: as RenderEngine::renderBlocks()
    public function renderBlocks(mixed $blocks, array $options = []): Markup
    {
        return $this->engine()->renderBlocks($blocks, $options);
    }

    // Pre:  none
    // Post: as RenderEngine::renderBlock(); null renders nothing
    public function renderBlock(?object $block, array $options = []): Markup
    {
        return $block === null ? new Markup('', 'UTF-8') : $this->engine()->renderBlock($block, $options);
    }

    // Pre:  none
    // Post: as RenderEngine::renderGlobal()
    public function renderGlobal(string $component, array $options = []): Markup
    {
        return $this->engine()->renderGlobal($component, $options);
    }

    // Pre:  none
    // Post: as RenderEngine::renderPreset()
    public function renderPreset(string $component, Preset|string|int|null $preset = null, array $options = []): Markup
    {
        return $this->engine()->renderPreset($component, $preset, $options);
    }

    // Pre:  $c is the template's NodeClasses (or null for an element with no node); $attrs may hold
    //       'class' (static tokens), 'style', 'without' (compiled tokens to drop: a space-separated string
    //       or a list, PV3), 'background' (the block's BackgroundView) and any other attribute
    // Post: returns the attribute string of the element: class = the node's compiled classes minus the
    //       'without' tokens, plus the static tokens (deduplicated); style = the node's --fl-bg variables
    //       plus the given style; in preview mode the hooks of the class comment; every other attribute
    //       escaped ('without' and 'background' are never rendered). 'class' and 'style' come first unless $attrs
    //       places them; null, false and empty class/style are omitted. A background image binds to the node as its
    //       --fl-bg variable, unless the node's background layer draws it (RenderEngine::bgLayer()); on that layer's
    //       <img> it gives the holder's fit, position and corners in place of the layer's own. An element that draws a
    //       picture or a video under its content (a background image or video of the block's, or NodeClasses::drawsMedia())
    //       takes data-fl-media, "video" for the block's background video and "image" otherwise; the layer's <img> not
    public function attrs(?NodeClasses $c, ?string $id, array $attrs = []): Markup
    {
        return new Markup(HtmlAttributes::render($this->attributeMap($c, $id, $attrs)), 'UTF-8');
    }

    // Pre:  none
    // Post: returns node $id's compiled class string ('' without a node)
    public function cls(?NodeClasses $c, ?string $id): string
    {
        return $c === null || $id === null ? '' : $c->get($id);
    }

    // Pre:  $asset is an SVG AssetView, or an <svg> drawing's markup such as a social network's icon (null renders
    //       nothing)
    // Post: returns the inline SVG with the attributes attrs() would give its node, the class merged into the SVG's own
    //       (fix K5); raw strings that are not AssetView or Markup are sanitized via Html::svg(); '' when the markup is
    //       unavailable
    public function svg(?NodeClasses $c, ?string $id, AssetView|\Stringable|string|null $asset, array $attrs = []): Markup
    {
        $svg = match (true) {
            $asset instanceof AssetView => $asset->svgMarkup(),
            $asset instanceof Markup => (string) $asset,
            $asset === null => '',
            default => self::sanitizeRawSvg((string) $asset),
        };
        if ($svg === '') {
            return new Markup('', 'UTF-8');
        }

        return new Markup(HtmlAttributes::onSvg($svg, $this->attributeMap($c, $id, $attrs)), 'UTF-8');
    }

    // Pre:  none
    // Post: returns sanitized SVG markup for a raw <svg> string via Craft's Html::svg(), or '' when it is not an <svg>
    //       markup string (so Html::svg() never resolves it as a file path) or Craft's sanitizer rejects/throws on it
    private static function sanitizeRawSvg(string $raw): string
    {
        if ($raw === '' || stripos($raw, '<svg') === false) {
            return '';
        }
        try {
            $sanitized = Html::svg($raw, true, false);
        } catch (\Throwable) {
            return '';
        }

        return stripos($sanitized, '<svg') === false ? '' : $sanitized;
    }

    // Pre:  none
    // Post: returns the icon element of the style that dresses node $id (P13, NodeClasses::styleIcon()) as
    //       ['svg' => Markup]: its drawing with its classes on its <svg> (a flex item that keeps its size is the icon
    //       node's own value), and, for a style's own icon node, the attributes attrs() gives a node (the editor's hooks
    //       in preview); null when the style draws no icon
    public function styleIcon(?NodeClasses $c, ?string $id): ?array
    {
        $icon = $c === null || $id === null ? null : $c->styleIcon($id);
        if ($icon === null) {
            return null;
        }
        $attributes = $icon['own'] ? $this->attributeMap($c, NodeClasses::STYLE_ICON, []) : ['class' => $icon['classes']];

        return ['svg' => new Markup(HtmlAttributes::onSvg($icon['svg'], $attributes), 'UTF-8')];
    }

    // Pre:  none
    // Post: returns the parts of form node $id (manifest\fragments\FormFragment) as FormProvider::render() takes them:
    //       each part node '$id.<part>' with its compiled classes and, in preview mode, the editor's hooks a node's
    //       element carries, which the forms plugin's adapter puts on that part's markup; a part with neither is left out
    public function formParts(?NodeClasses $c, ?string $id): array
    {
        if ($c === null || $id === null) {
            return [];
        }
        $parts = [];
        foreach (FormProvider::PARTS as $part) {
            $node = "{$id}.{$part}";
            if (!$c->has($node)) {
                continue;
            }
            $dress = ['classes' => $c->get($node), 'attributes' => $c->hooks() ? $this->hooks($c, $node, '', false) : []];
            if ($dress['classes'] !== '' || $dress['attributes'] !== []) {
                $parts[$part] = $dress;
            }
        }

        return $parts;
    }

    // Pre:  none
    // Post: returns {label, icon} of the social network $slug names (social\Networks::get()), its icon an inline <svg>
    //       as Markup; null for no network, so the template shows the link's own icon
    public function socialNetwork(mixed $slug): ?array
    {
        $network = Networks::get($slug);

        return $network === null ? null : ['label' => $network['label'], 'icon' => new Markup($network['icon'], 'UTF-8')];
    }

    // Pre:  $plans is a pricing block's plans prop (p.plans)
    // Post: returns its comparison table: the plans, and their features as rows grouped by feature group, a cell per
    //       plan (render\views\PricingTable::of()); an absent prop is no plans
    public function pricingTable(mixed $plans): array
    {
        return PricingTable::of(is_iterable($plans) ? $plans : []);
    }

    // Pre:  $states are the template's active preview states (s)
    // Post: returns the state form node $id previews in (FormFragment's preview states): FormProvider::SAMPLE_INVALID
    //       while '<id>Invalid' is on, SAMPLE_SENT while '<id>Sent' is, else null
    public function formSample(mixed $states, string $id): ?string
    {
        $states = is_array($states) ? $states : [];

        return match (true) {
            in_array("{$id}Invalid", $states, true) => FormProvider::SAMPLE_INVALID,
            in_array("{$id}Sent", $states, true) => FormProvider::SAMPLE_SENT,
            default => null,
        };
    }

    // Pre:  none
    // Post: returns the inline markup of the site icon assets/icons/<$name>, as RenderEngine::icon()
    public function icon(mixed $name): Markup
    {
        return new Markup($this->engine()->icon($name), 'UTF-8');
    }

    // Pre:  $classes and $nodeId are the image's node classes and node id, when it has a node; $candidate false for an
    //       icon
    // Post: as RenderEngine::imageLoading(), the image partly hidden when its node is (NodeClasses::partlyHidden())
    public function imageLoading(?NodeClasses $classes = null, ?string $nodeId = null, bool $candidate = true): array
    {
        return $this->engine()->imageLoading($classes !== null && $nodeId !== null && $classes->partlyHidden($nodeId), $candidate);
    }

    // Pre:  $classes and $nodeId are the image's node classes and node id, when it has a node; $dims whether the <img>
    //       carries its asset's width and height
    // Post: as RenderEngine::imageSizes(); ['sizes' => '100vw', 'widest' => null, 'cover' => null] for an image without a
    //       node
    public function imageSizes(?NodeClasses $classes, ?string $nodeId, AssetView $asset, bool $dims = true): array
    {
        return $classes !== null && $nodeId !== null ? $this->engine()->imageSizes($classes, $nodeId, $asset, $dims) : ['sizes' => '100vw', 'widest' => null, 'cover' => null];
    }

    // Pre:  $classes and $nodeId are a background layer's node classes and node id (the backgroundVideo fragment's)
    // Post: returns whether that layer draws the block's own background image as an <img> (RenderEngine::bgLayer() of the
    //       node that holds it), which the background fragment then renders; false where that node paints it as its
    //       CSS background
    public function drawsBackgroundImage(?NodeClasses $classes, ?string $nodeId): bool
    {
        return $this->layerOf($classes, $nodeId) !== null;
    }

    // Pre:  none
    // Post: returns the Brand's head tags: first, while a view transition is in force, its opt-in inline
    //       (BrandMotionSystem::optIn()); then the font tags of Brand v2 (BrandFonts::tags(), docs/specs/P4-BRAND.md §6),
    //       a stylesheet link per 'link' font, then the Google Fonts preconnects and request; empty Markup when none
    public function brandFonts(): Markup
    {
        $brand = Brand::service();

        return new Markup(implode("\n", array_filter([BrandMotionSystem::optIn($brand->current()), $brand->fontTags()])), 'UTF-8');
    }

    // Pre:  none
    // Post: returns the site's icon tags (Favicon::tags()) from the Company global's Favicon, its raster sizes Craft's
    //       PNG transforms of it; empty Markup without that global, field or asset
    public function favicon(): Markup
    {
        $set = Craft::$app->getGlobals()->getSetByHandle(Favicon::GLOBAL_SET);
        $asset = $set?->getFieldLayout()?->getFieldByHandle(Favicon::FIELD) !== null ? $set->getFieldValue(Favicon::FIELD)?->one() : null;
        if (!$asset instanceof Asset) {
            return new Markup('', 'UTF-8');
        }
        $png = static fn (int $size): ?string => $asset->getUrl(['width' => $size, 'height' => $size, 'mode' => 'crop', 'format' => 'png']);

        return new Markup(Favicon::tags((string) $asset->getMimeType(), (string) $asset->getUrl(), $png), 'UTF-8');
    }

    // Pre:  none
    // Post: returns a LinkView for a hard-coded href (the nav logo's '/'), or null for an empty URL
    public function link(?string $url, ?string $label = null): ?LinkView
    {
        return LinkView::fromUrl($url, $label);
    }

    // Pre:  $value is rich text (CKEditor field data, Markup or a string of HTML), plain text, or null
    // Post: returns its words as plain text, for Twig to escape: its tags left out (a line break or a paragraph's end a
    //       space), its entities decoded and its runs of space one, trimmed; '' for none. A link's label reads a title so,
    //       since the title's own links and marks must not nest in it (a Table of contents, docs/specs/TOC.md)
    public function plain(mixed $value): string
    {
        $html = is_string($value) || $value instanceof \Stringable ? (string) $value : '';
        $text = html_entity_decode(strip_tags((string) preg_replace('#<br\s*/?>|</p>#i', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    // Pre:  $html is rich text (CKEditor field data or other Markup), plain text (including Twig's `|nl2br` output), or null
    // Post: returns it as inline Markup for an element that holds only phrasing content (a heading): when it
    //       is Markup holding only paragraphs, their contents joined by <br>; any other Markup (a list, a quote)
    //       as it is; any non-Markup string escaped so plain text cannot inject HTML while keeping bare `<br>` /
    //       `<br />` line breaks from Twig's `|nl2br` and avoiding double-encoding existing entities; empty Markup
    //       for null or blank text
    public function inline(mixed $html): Markup
    {
        if (!$html instanceof Markup) {
            $plain = is_string($html) || $html instanceof \Stringable ? trim((string) $html) : '';

            return new Markup(self::escapeInlineString($plain), 'UTF-8');
        }
        $text = trim((string) $html);
        if (preg_match('#^(?:<p(?:\s[^>]*)?>.*?</p>\s*)+$#s', $text) === 1 && preg_match('#<(?!/?(?:p|a|strong|b|em|i|u|s|span|br|code|sub|sup|mark|small)\b)#i', $text) !== 1) {
            $text = (string) preg_replace(['#^<p(?:\s[^>]*)?>#', '#</p>$#', '#</p>\s*<p(?:\s[^>]*)?>#'], ['', '', '<br>'], $text);
        }

        return new TrustedHtml($text, 'UTF-8');
    }

    // Pre:  $plain is a non-Markup string (plain text, or Twig's `|nl2br` output whose text was pre-escaped by Twig
    //       before inserting `<br />` line breaks)
    // Post: returns HTML-escaped text with bare `<br>`/`<br/>`/`<br />` line breaks preserved as `<br>` and existing
    //       HTML entities not double-encoded; every other tag (including `<br` with attributes) is escaped
    private static function escapeInlineString(string $plain): string
    {
        $parts = preg_split('/<br\s*\/?>/i', $plain);
        if ($parts === false) {
            return htmlspecialchars($plain, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
        }

        return implode('<br>', array_map(
            static fn (string $part): string => htmlspecialchars($part, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false),
            $parts,
        ));
    }

    // Pre:  as inline(); $c and $id are the node the text is printed in, or null
    // Post: returns inline($html), split for the Brand's Headline entrance (HeadlineSplit) when node $id enters as the
    //       headline and that entrance is letter by letter or word by word (docs/specs/MOTION-SYSTEM.md §6)
    public function inlineIn(mixed $html, ?NodeClasses $c, ?string $id): Markup
    {
        $text = (string) $this->inline($html);
        $mode = $c !== null && $id !== null && $c->has($id) && $c->role($id)['entrance'] === 'headline' ? $this->engine()->motionChoices()['titleEntrance'] : null;

        return in_array($mode, HeadlineSplit::MODES, true) ? new Markup(HeadlineSplit::split($text, $mode), 'UTF-8') : new Markup($text, 'UTF-8');
    }

    // Pre:  none
    // Post: returns the header and footer every page shows, {nav, footer}: the global components the settings name in
    //       'globals' (BaseFields::siteGlobals(): the settings page, or config/fields-library.php), the library's by
    //       default; a layout merges a page's own over it
    public function siteGlobals(): array
    {
        return BaseFields::siteGlobals();
    }

    // Pre:  none
    // Post: returns the site-wide popups every page holds (RenderEngine::renderSitePopups(), docs/specs/POPUPS.md) while the
    //       settings show them (BaseFields::sitePopups()); nothing otherwise
    public function sitePopups(): Markup
    {
        return BaseFields::sitePopups() ? $this->engine()->renderSitePopups() : new Markup('', 'UTF-8');
    }

    // Pre:  $value is a rich text field's value: CKEditor's HTML, a plain text (a site without CKEditor) or null; $c is a
    //       Rich text style's NodeClasses, or a component's whose text node $node holds the text's elements as its
    //       children ('<node>.list'), or null
    // Post: returns it as a component prints a rich text (SiteReader::richText()): HTML as it is, a plain text as escaped
    //       paragraphs; empty Markup for none. With $c, each element of the text is its node's (RichTextNodes), under
    //       $node's id when one is given: its class the node's classes and its own, and in preview mode the editor's
    //       hooks, as fl.attrs() gives an element. A list in an item takes its list's node where $c has none of its own
    public function richText(mixed $value, ?NodeClasses $c = null, ?string $node = null): Markup
    {
        $html = SiteReader::richText($value);
        if ($html === null || $c === null) {
            return $html ?? new Markup('', 'UTF-8');
        }
        $prefix = $node === null ? '' : "{$node}.";

        return new TrustedHtml(RichTextNodes::apply((string) $html, function (string $part, string $own) use ($c, $prefix): ?array {
            $id = $prefix . $part;
            if (!$c->has($id) && isset(RichTextNodes::NESTED_OF[$part])) {
                $id = $prefix . RichTextNodes::NESTED_OF[$part];
            }

            return $c->has($id) ? array_diff_key($this->attributeMap($c, $id, ['class' => $own]), ['style' => true]) : null;
        }), 'UTF-8');
    }

    // Pre:  as attrs()
    // Post: returns the ordered attribute map attrs() renders
    private function attributeMap(?NodeClasses $c, ?string $id, array $attrs): array
    {
        $node = $c !== null && $id !== null && $c->has($id);
        $without = self::tokens($attrs['without'] ?? null);
        $background = $attrs['background'] ?? null;
        unset($attrs['without'], $attrs['background']);
        $image = $background instanceof BackgroundView && $background->hasImage() ? $background : null;
        $layer = $image !== null ? $this->layerOf($c, $id) : null;
        if ($layer !== null) {
            // The background layer's <img> takes its holder's fit, position and corners in place of its own; the editor
            // renders it on the server, since they are another node's values.
            $attrs['class'] = HtmlAttributes::classes(isset($attrs['class']) ? (string) $attrs['class'] : '', $layer['class']);
            $without = [...$without, ...self::tokens($layer['without'])];
        } elseif ($image !== null && ($c === null || $id === null || $this->engine()->bgLayer($c, $id) === null)) {
            // A block's own background image binds to its variable, a static token as a template's would be, unless the
            // node's background layer draws it.
            $attrs['class'] = HtmlAttributes::classes(isset($attrs['class']) ? (string) $attrs['class'] : '', $image->binding());
            $attrs['style'] = HtmlAttributes::style(isset($attrs['style']) ? (string) $attrs['style'] : '', (string) $image->cssVars());
        }
        $compiled = $node ? $c->get($id) : '';
        if ($without !== []) {
            $compiled = implode(' ', array_diff(self::tokens($compiled), $without));
        }
        $role = $node ? $this->roleHooks($c, (string) $id) : ['motion' => false, 'class' => '', 'current' => false];
        // The role's classes come from the Brand and the node's style, not from the node's own settings, so the editor
        // keeps them as it keeps a template's: with the static tokens it rebuilds the class from (PV2).
        $static = HtmlAttributes::classes($role['class'], isset($attrs['class']) ? (string) $attrs['class'] : '');
        $class = HtmlAttributes::classes($compiled, $static);
        $style = HtmlAttributes::style($node ? $c->bgStyle($id) : '', isset($attrs['style']) ? (string) $attrs['style'] : '');
        // A Section whose colours come from the Section before: the band it starts from, which the renderer carries
        // (render\HandOff, docs/specs/MOTION.md).
        $handOff = $node && $c->handsOff((string) $id) ? $this->engine()->handOff($c, (string) $id) : null;
        if ($handOff !== null) {
            $style = HtmlAttributes::style($style, $handOff['style']);
        }

        $map = [];
        if (!array_key_exists('class', $attrs)) {
            $map['class'] = $class;
        }
        if (!array_key_exists('style', $attrs)) {
            $map['style'] = $style;
        }
        foreach ($attrs as $name => $value) {
            $map[(string) $name] = match ((string) $name) {
                'class' => $class,
                'style' => $style,
                default => $value,
            };
        }
        // An element that draws a picture or a video under its content, which Focus over an image answers (states.php),
        // valued "video" for the block's background video, whose pause control a state may place, and "image" for any
        // other picture, a declared media node's included whatever its pictures are; the layer that draws a block's
        // background image is the picture itself.
        if ($layer === null) {
            $video = $background instanceof BackgroundView && $background->hasVideo();
            if ($video || ($background instanceof BackgroundView && $background->hasImage()) || ($node && $c->drawsMedia((string) $id))) {
                $map['data-fl-media'] = $video ? 'video' : 'image';
            }
        }
        // A sticky element's hook, which the runtime marks while it sticks (resources/runtime/HOOKS.md §15).
        if ($node && $c->isSticky((string) $id)) {
            $map['data-fl-sticky'] = true;
        }
        if ($handOff !== null) {
            $map['data-fl-before'] = $handOff['data-fl-before'];
        }
        // An element whose motion plays once it scrolls into view, which the runtime marks then (HOOKS.md §19).
        if ($node && ($c->playsInView((string) $id) || $role['motion'])) {
            $map['data-fl-motion'] = true;
        }
        // A menu link the runtime marks aria-current for the Brand's navigation hover (HOOKS.md §27).
        if ($role['current']) {
            $map['data-fl-current'] = true;
        }
        // A scene that plays on hover, and the item whose hover plays it, which the runtime reads (HOOKS.md §20).
        $trigger = $node ? $c->sceneTrigger((string) $id) : null;
        if ($trigger !== null) {
            $map['data-fl-animation-trigger'] = $trigger;
        }
        if ($node && $c->triggersScenes((string) $id)) {
            $map['data-fl-animation-item'] = true;
        }
        // The label the page's cursor layer shows by a mouse pointer over it, which the runtime reads (HOOKS.md §23).
        $cursor = $node ? $c->cursorLabel((string) $id) : null;
        if ($cursor !== null) {
            $map['data-fl-cursor'] = $cursor;
        }
        if ($node && $c->hooks()) {
            $map = [...$map, ...$this->hooks($c, (string) $id, $static, $without !== [] || $layer !== null)];
        }

        return $map;
    }

    // Pre:  $c has node $id
    // Post: returns what node $id's motion system role needs as the Brand chooses (docs/specs/MOTION-SYSTEM.md §4):
    //       {motion: it waits for the view as a When in view motion does (HOOKS.md §19): a picture the reveal holds
    //       (zoom, rise, fade), a block it holds (rise, fade), a headline that enters outside the page's first block;
    //       class: the marker of a link or button a style dresses (fl-role-link, fl-role-button: no stored value
    //       compiles it), and 'fx-text-swap' for a menu link, link or button the roll answers, the marker for which the
    //       runtime builds its two text layers; current: whether the runtime marks it aria-current when it links to the
    //       page or the Section in view (HOOKS.md §27), for a menu link a hover that draws the current link answers}
    private function roleHooks(NodeClasses $c, string $id): array
    {
        $role = $c->role($id);
        if ($role['entrance'] === null && $role['hover'] === null) {
            return ['motion' => false, 'class' => '', 'current' => false];
        }
        $choices = $this->engine()->motionChoices();
        $motion = match ($role['entrance']) {
            'media' => in_array($choices['scrollReveal'], ['zoom', 'rise', 'fade'], true),
            'block' => in_array($choices['scrollReveal'], ['rise', 'fade'], true),
            'headline' => $choices['titleEntrance'] !== BrandMotionSystem::AUTO && !$this->engine()->atFirstPaint(),
            default => false,
        };

        $menu = $role['hover'] === 'nav-link';
        $dressed = in_array($role['hover'], ['link', 'button'], true);
        $roll = match ($role['hover']) {
            'nav-link', 'link' => $choices['navHover'] === 'roll',
            'button' => $choices['buttonHover'] === 'roll',
            default => false,
        };

        return [
            'motion' => $motion,
            'class' => trim(($dressed ? 'fl-role-' . $role['hover'] : '') . ($roll ? ' fx-text-swap' : '')),
            'current' => $menu && in_array($choices['navHover'], ['underline', 'centerline', 'dot', 'invert'], true),
        ];
    }

    // Pre:  as attrs()
    // Post: returns RenderEngine::bgLayer() of the node that holds node $id when $id is the layer it names, else null
    private function layerOf(?NodeClasses $c, ?string $id): ?array
    {
        $holder = $c !== null && $id !== null ? ($c->ancestors($id)[0] ?? null) : null;
        $layer = $holder === null ? null : $this->engine()->bgLayer($c, $holder);

        return $layer !== null && $layer['id'] === $id ? $layer : null;
    }

    // Pre:  $c is in preview mode and has node $id; $static are the static tokens its element carries; $dropped is
    //       whether attrs() drops compiled tokens of it or gives it another node's values (a background layer's <img>)
    // Post: returns the editor's hooks of the node's element (the class comment): its id, its static tokens, whether
    //       a style change takes a server render, and the component and preset of a top-level node
    private function hooks(NodeClasses $c, string $id, string $static, bool $dropped): array
    {
        $hooks = ['data-fl-node' => $id, 'data-fl-static' => HtmlAttributes::classes($static)];
        if ($dropped || $c->isServerNode($id)) {
            $hooks['data-fl-server'] = true;
        }
        if ($c->isRoot($id)) {
            $hooks['data-fl-component'] = $c->component();
            $hooks['data-fl-preset'] = $c->presetUid();
        }

        return $hooks;
    }

    // Pre:  $value is null, a space-separated token string or a list of tokens
    // Post: returns its distinct non-empty tokens in order
    private static function tokens(mixed $value): array
    {
        $list = is_array($value) ? implode(' ', array_map('strval', $value)) : (string) $value;

        return array_values(array_unique(Compiler::splitTokens($list)));
    }

    // Pre:  $element is the current element (or null to inspect the matched element); $labelFormat is 'code' or 'name';
    //       $fallbackLabels are placeholder labels (e.g. ['EN', 'ES']) used in preview or single-site setups
    // Post: returns LinkView[] for enabled sites in the current site's group (or all enabled sites if the group has
    //       only one), each carrying hreflang="<lang>" and aria-current="true" on currentSite
    public function languageLinks(?object $element = null, ?string $labelFormat = 'code', array $fallbackLabels = []): array
    {
        $app = class_exists(Craft::class, false) ? Craft::$app : null;
        if ($app === null || !$app->has('sites')) {
            return self::previewLanguageLinks($fallbackLabels);
        }
        $sitesService = $app->getSites();
        $currentSite = $sitesService->getCurrentSite();
        $sites = $sitesService->getSitesByGroupId((int) $currentSite->groupId);
        if (count($sites) < 2) {
            $all = $sitesService->getAllSites();
            if (count($all) >= 2) {
                $sites = $all;
            }
        }
        if (count($sites) < 2 && $fallbackLabels !== []) {
            return self::previewLanguageLinks($fallbackLabels);
        }
        if ($element === null && $app->has('urlManager')) {
            $matched = $app->getUrlManager()->getMatchedElement();
            $element = is_object($matched) ? $matched : null;
        }
        $elementId = $element !== null && isset($element->id) ? (int) $element->id : null;

        $links = [];
        foreach ($sites as $site) {
            $url = null;
            if ($element !== null && $elementId !== null && method_exists($element, 'find')) {
                $elementClass = $element::class;
                $localized = $elementClass::find()->id($elementId)->siteId((int) $site->id)->one();
                if (is_object($localized) && method_exists($localized, 'getUrl')) {
                    $candidate = $localized->getUrl();
                    $url = is_string($candidate) && $candidate !== '' ? $candidate : null;
                }
            }
            $url ??= (string) ($site->getBaseUrl() ?? '');
            if ($url === '') {
                continue;
            }
            $lang = (string) $site->language;
            $hreflang = self::normalizeHreflang($lang);
            $label = $labelFormat === 'name'
                ? (string) $site->name
                : strtoupper((string) explode('-', $lang)[0]);
            $attrs = ['hreflang' => $hreflang];
            if ((int) $site->id === (int) $currentSite->id) {
                $attrs['aria-current'] = 'true';
            }
            $links[] = new LinkView($url, $label, null, $attrs);
        }

        return $links;
    }

    // Pre:  $labels are short preview labels such as ['EN', 'ES']
    // Post: returns preview LinkViews with href="#", lowercase hreflang, and the first marked aria-current="true"
    private static function previewLanguageLinks(array $labels): array
    {
        $links = [];
        foreach (array_values($labels) as $i => $raw) {
            $label = trim((string) $raw);
            if ($label === '') {
                continue;
            }
            $attrs = ['hreflang' => self::normalizeHreflang($label)];
            if ($i === 0) {
                $attrs['aria-current'] = 'true';
            }
            $links[] = new LinkView('#', $label, null, $attrs);
        }

        return $links;
    }

    // Pre:  $language is a BCP-47 tag or site language string
    // Post: returns it with lowercase primary subtag (e.g. 'en', 'es', 'es-ES')
    private static function normalizeHreflang(string $language): string
    {
        $parts = explode('-', trim($language));
        if ($parts[0] === '') {
            return 'en';
        }
        $parts[0] = strtolower($parts[0]);

        return implode('-', $parts);
    }

    // Pre:  none
    // Post: returns the request's engine
    private function engine(): RenderEngine
    {
        return ($this->engine)();
    }
}
