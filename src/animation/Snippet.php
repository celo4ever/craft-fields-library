<?php

namespace celo4ever\fieldslibrary\animation;

use enshrined\svgSanitize\data\AllowedAttributes;
use enshrined\svgSanitize\data\AllowedTags;

/**
 * An animated scene pasted from a design tool (docs/specs/ANIMATIONS.md): its HTML and its CSS, the way Claude Design gives
 * a standalone illustration. Both are read and written back, never copied: what the reader does not understand, or what
 * could run, link or load from outside, does not pass.
 *
 * - The HTML is read by PHP's HTML5 parser and walked with an allowlist: boxes and text, with their classes, ids,
 *   aria-hidden and a style attribute of safe declarations. A page's other containers become boxes and its inline
 *   elements text; scripts, frames, images, media, forms and the like go with their content, a link becomes text, an
 *   event attribute goes.
 * - Inline SVG keeps the elements and attributes of the allowlist Craft applies to uploaded SVGs (enshrined's), but what
 *   the scene contract leaves out (SVG_LEFT_OUT); its references (href, url()) reach only ids of the scene's own.
 * - The CSS is read rule by rule: selectors that a block cannot leave, declarations with no url(), src(), image(),
 *   element() or expression(), and the at-rules a scene draws with (@keyframes, @media, @supports, @container, @layer),
 *   nested three deep at most. The page's root, html and body become the scene's root, a box of the capsule's own
 *   (SCENE_CLASS, sceneHtml()), and its dark theme goes: the site is light.
 * - The scene reaches no further than that root: no selector of it names the capsule's host, and no declaration of it is
 *   !important, so the capsule's own rules (its containment, its pause) always hold.
 * - Only the CSS the scene uses is kept: a rule whose selector matches none of its elements, whatever state or part it
 *   styles, and a @keyframes nothing names go, so a scene pasted with its page's whole style sheet keeps its own.
 * - The scene's colours are the colour variables of its root, listed with their values for the Brand to stand in for.
 *
 * Both are pure, so the field, the API's preview and the renderer share the one reader.
 *
 * @internal
 */
final class Snippet
{
    public const SCHEMA = 'fields-library-animation@1';

    // A scene is a small piece: what it keeps, its HTML and CSS as written back, stays well under this. A paste may hold
    // twice as much, comments and spacing that do not pass included, so a stored value always reads back.
    public const MAX_BYTES = 65536;

    // The scene's root: the box the capsule draws its HTML in, which the page's root, html and body become.
    public const SCENE_CLASS = 'fl-scene';

    // How deep at-rules nest in a scene: @media, @supports and @keyframes inside each other take three.
    private const MAX_DEPTH = 3;

    // What a selector styles beyond its element, which a scene's static markup cannot show: its parts and its states.
    private const DYNAMIC = '/::?(?:before|after|first-line|first-letter|marker|placeholder|selection|backdrop|file-selector-button|cue|part|slotted)(?:\([^)]*\))?|::?[a-z-]*(?:hover|focus|focus-visible|focus-within|active|visited|link|any-link|target|checked|disabled|enabled|indeterminate|default|valid|invalid|in-range|out-of-range|required|optional|read-only|read-write|placeholder-shown|autofill|fullscreen|playing|paused|popover-open|open|closed)(?![\w-])(?:\([^)]*\))?/i';

    // What every capsule adds before its scene: its containment, so nothing it draws escapes its box, not even a fixed
    // element; and its pause (resources/runtime/HOOKS.md §20): still while the runtime marks it paused, and, for a reader
    // who asks for less motion, until they play it. Its size and corners are its node's look. They sit in a cascade
    // layer the sheet declares first: an !important of an earlier layer outranks every !important after it, the scene's
    // unlayered ones and its own layers' included, whatever their specificity, so a scene keeps its !important and cannot
    // undo the pause with it.
    public const CAPSULE_LAYER = 'fl-capsule';
    public const CAPSULE_CSS = "@layer fl-capsule {\n"
        . ":host { contain: layout paint; }\n"
        . ":host([data-fl-animation=\"paused\"]) *, :host([data-fl-animation=\"paused\"]) *::before, :host([data-fl-animation=\"paused\"]) *::after { animation-play-state: paused !important; }\n"
        . "@media (prefers-reduced-motion: reduce) {\n"
        . ":host(:not([data-fl-animation=\"playing\"])) *, :host(:not([data-fl-animation=\"playing\"])) *::before, :host(:not([data-fl-animation=\"playing\"])) *::after { animation-play-state: paused !important; }\n"
        . "}\n"
        . "}";

    // The elements a scene keeps as they are.
    private const KEPT = ['div', 'span', 'p', 'b', 'strong', 'i', 'em', 'small', 'code', 'kbd', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'h5', 'h6', 'br', 'hr'];

    // A page's inline elements, kept as text; any other element of the page (section, article, figure, h1…) is a box.
    private const AS_TEXT = ['button', 'label', 'a', 'abbr', 'mark', 'sup', 'sub', 'time', 'var', 'samp', 's', 'u', 'del', 'ins', 'q', 'cite', 'legend', 'caption'];

    // What goes with its content, by the name the removal list gives it.
    private const DROPPED = ['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'img', 'picture', 'video', 'audio', 'source', 'track', 'canvas', 'map', 'area', 'form', 'input', 'select', 'textarea', 'option', 'link', 'meta', 'base', 'template', 'noscript', 'dialog', 'math', 'portal'];

    // The report's codes (docs/specs/ANIMATIONS.md § Contract), in the order the field lists their sentences: what a scene
    // may not hold, then what it does not need.
    public const ISSUES = ['script', 'event', 'frame', 'media', 'form', 'link', 'external', 'page', 'at-rule', 'host', 'important', 'nesting', 'smil', 'reuse', 'part-motion', 'font', 'unknown', 'unused', 'dark-theme'];

    // What the reader meets => the report's code; an event attribute (on…) is 'event', another at-rule 'at-rule', any
    // other element 'unknown'.
    private const CODES = [
        'script' => 'script', 'noscript' => 'script', 'template' => 'script', 'expression()' => 'script', 'behavior' => 'script', '-moz-binding' => 'script',
        'iframe' => 'frame', 'frame' => 'frame', 'frameset' => 'frame', 'object' => 'frame', 'embed' => 'frame', 'applet' => 'frame', 'portal' => 'frame',
        'img' => 'media', 'picture' => 'media', 'video' => 'media', 'audio' => 'media', 'source' => 'media', 'track' => 'media', 'canvas' => 'media', 'map' => 'media', 'area' => 'media', 'image' => 'media',
        'form' => 'form', 'input' => 'form', 'select' => 'form', 'textarea' => 'form', 'option' => 'form', 'dialog' => 'form',
        'anchor' => 'link',
        'link' => 'external', 'url()' => 'external', '@import' => 'external', '@font-face' => 'external',
        'meta' => 'page', 'base' => 'page',
        ':host' => 'host', '!important' => 'important', 'nesting' => 'nesting', 'smil' => 'smil', 'reuse' => 'reuse', 'part motion' => 'part-motion', 'font' => 'font',
        'unused CSS' => 'unused', 'dark theme' => 'dark-theme',
    ];

    // What the scene contract leaves out of Craft's SVG allowlist, by what the reader records: a link (its drawing kept,
    // as an HTML link's text is), an image, a font, a style element (its CSS is read with the scene's) and SVG's own
    // animations, which the pause control cannot stop (a scene animates with CSS).
    private const SVG_LEFT_OUT = [
        'a' => 'anchor', 'image' => 'image', 'style' => 'style',
        'font' => 'font', 'glyph' => 'font', 'glyphref' => 'font', 'altglyph' => 'font', 'altglyphdef' => 'font', 'altglyphitem' => 'font', 'hkern' => 'font', 'vkern' => 'font', 'tref' => 'font',
        'animate' => 'smil', 'animatecolor' => 'smil', 'animatemotion' => 'smil', 'animatetransform' => 'smil', 'set' => 'smil', 'mpath' => 'smil',
        // A copy of a copy multiplies what a browser draws by each level (the second review: six levels of ten uses, under
        // 2 KB, froze every engine), so a scene draws each shape itself.
        'use' => 'reuse', 'marker' => 'reuse',
    ];

    // How deep parentheses and brackets nest in a selector or an at-rule's condition: deeper ones crash some engines.
    private const MAX_SELECTOR_DEPTH = 8;

    // A part of an element whose motion the capsule's pause cannot reach: any pseudo-element but ::before and ::after.
    private const PART = '/::(?!(?:before|after)(?![\w-]))|:(?:first-letter|first-line)(?![\w-])/i';

    // Standard SVG attributes Craft's list lacks that an animated scene draws with; their values are read as any other
    // drawing attribute's.
    private const SVG_ADDED_ATTRIBUTES = ['clippathunits', 'primitiveunits', 'transform-origin', 'transform-box'];

    // An id the scene may give an element and reference: one word that starts with a letter.
    private const ID = '[A-Za-z][\w.:-]*';

    // A reference to an id of the scene's own, in a value: url(#id), quoted or not.
    private const LOCAL_URL = '/url\(\s*(["\']?)#' . self::ID . '\1\s*\)/i';

    /** @var array<string, true>|null Craft's SVG elements, lowercase, less SVG_LEFT_OUT */
    private static ?array $svgTags = null;

    /** @var array<string, true>|null Craft's SVG attributes, lowercase */
    private static ?array $svgAttributes = null;

    // The at-rules whose block a scene draws with.
    private const AT_BLOCKS = '/^(?:media|supports|container|layer|(?:-webkit-|-moz-)?keyframes)$/';

    private const SELECTOR = '/^[a-zA-Z0-9_\-.#:>+~*()\[\]="\' |^$%,]+$/';
    private const PROPERTY = '/^(?:--[A-Za-z0-9_-]+|-?[a-z][a-z0-9-]*)$/';
    private const COLOR = '/^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\(.*\)|white|black|transparent)$/i';

    // Pre:  none
    // Post: returns {html, css, colors: [{var, value}], removed, tooLong}: the paste's HTML and the CSS of its <style>
    //       elements its scene uses, each as the reader writes it back; the colour variables of its root in order; the
    //       report's codes of what did not pass (ISSUES), each once, in the order met; and tooLong null, or, with nothing else, {what,
    //       bytes, limit} for a paste over twice MAX_BYTES ('paste') or a scene that keeps more than MAX_BYTES ('scene');
    //       with $trim false, the CSS the scene does not use is kept (a stored scene, trimmed when it was pasted)
    public static function parse(string $paste, bool $trim = true): array
    {
        $tooLong = static fn (string $what, int $bytes, int $limit): array => ['html' => '', 'css' => '', 'colors' => [], 'removed' => [], 'tooLong' => ['what' => $what, 'bytes' => $bytes, 'limit' => $limit]];
        if (strlen($paste) > 2 * self::MAX_BYTES) {
            return $tooLong('paste', strlen($paste), 2 * self::MAX_BYTES);
        }
        $removed = [];
        $html5 = new \Masterminds\HTML5();
        $document = $html5->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $paste . '</body></html>');
        $css = '';
        $styles = [];
        foreach ($document->getElementsByTagName('style') as $style) {
            $styles[] = $style;
        }
        foreach ($styles as $style) {
            $css .= $style->textContent . "\n";
            $style->parentNode?->removeChild($style);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        $html = '';
        foreach ($body->childNodes ?? [] as $node) {
            $html .= self::node($node, $removed);
        }
        $html = trim($html);
        $nodes = self::rules(self::uncomment($css), $removed);
        $nodes = $trim ? self::used($nodes, $html, $removed) : $nodes;
        $css = implode("\n", array_map(static fn (array $node): string => self::write($node), $nodes));
        if (strlen($html) + strlen($css) > self::MAX_BYTES) {
            return $tooLong('scene', strlen($html) + strlen($css), self::MAX_BYTES);
        }

        return ['html' => $html, 'css' => $css, 'colors' => self::colors($nodes), 'removed' => self::codes($removed), 'tooLong' => null];
    }

    // Pre:  $input is {html, css, colors?: [{var, brand}], label?}, as a field posts or stores it; $trim false for a stored
    //       value, whose CSS was trimmed when it was pasted
    // Post: returns {schema, html, css, colors: [{var, value, brand}], label}: html and css read again (parse()), each
    //       colour of the scene with the Brand colour slug the input gave its variable, or null, and the label as plain
    //       text; null when the HTML keeps no element
    public static function value(array $input, bool $trim = true): ?array
    {
        $parsed = self::parse((string) ($input['html'] ?? '') . "\n<style>\n" . (string) ($input['css'] ?? '') . "\n</style>", $trim);
        if (!str_contains($parsed['html'], '<')) {
            return null;
        }
        $brands = [];
        foreach (is_array($input['colors'] ?? null) ? $input['colors'] : [] as $color) {
            $brand = is_array($color) ? ($color['brand'] ?? null) : null;
            if (is_array($color) && is_string($color['var'] ?? null) && is_string($brand) && preg_match('/^[a-z0-9][a-z0-9-]*$/', $brand) === 1) {
                $brands[$color['var']] = $brand;
            }
        }

        return [
            'schema' => self::SCHEMA,
            'html' => $parsed['html'],
            'css' => $parsed['css'],
            'colors' => array_map(static fn (array $color): array => $color + ['brand' => $brands[$color['var']] ?? null], $parsed['colors']),
            'label' => mb_substr(trim(strip_tags((string) ($input['label'] ?? ''))), 0, 300),
        ];
    }

    // Pre:  $value is value()'s; $brandVar(slug) returns the CSS variable of a Brand colour, or null for one the Brand
    //       does not hold
    // Post: returns the capsule's style sheet: CAPSULE_CSS, the scene's CSS, then a rule on the scene's root giving each
    //       colour the Brand stands in for its Brand variable, !important in the capsule's layer, so it outranks the
    //       scene's own value, !important or not
    public static function capsuleCss(array $value, \Closure $brandVar): string
    {
        $mapped = [];
        foreach ($value['colors'] ?? [] as $color) {
            $variable = is_string($color['brand'] ?? null) ? $brandVar($color['brand']) : null;
            if (is_string($color['var'] ?? null) && preg_match('/^--[A-Za-z0-9_-]+$/', $color['var']) === 1 && is_string($variable) && preg_match('/^--[a-z0-9-]+$/', $variable) === 1) {
                $mapped[] = "{$color['var']}: var({$variable}) !important;";
            }
        }

        return implode("\n", array_filter([
            self::CAPSULE_CSS,
            (string) ($value['css'] ?? ''),
            $mapped === [] ? '' : '@layer ' . self::CAPSULE_LAYER . " {\n." . self::SCENE_CLASS . ' { ' . implode(' ', $mapped) . " }\n}",
        ], static fn (string $part): bool => $part !== ''));
    }

    // Pre:  $value is value()'s
    // Post: returns the scene's HTML in its root, the box the capsule draws it in
    public static function sceneHtml(array $value): string
    {
        return '<div class="' . self::SCENE_CLASS . '">' . (string) ($value['html'] ?? '') . '</div>';
    }

    // Pre:  $node is a node of the parsed paste; $removed collects the names of what does not pass
    // Post: returns the node as the allowlist writes it: an element kept, made a box or text, or gone with its content;
    //       text escaped; comments gone
    private static function node(\DOMNode $node, array &$removed): string
    {
        if ($node instanceof \DOMText) {
            $text = (string) $node->textContent;
            // Indentation between elements renders as the one space a line break does: written as that line break.
            if (trim($text) === '' && str_contains($text, "\n")) {
                return "\n";
            }

            return htmlspecialchars($text, ENT_NOQUOTES | ENT_HTML5);
        }
        if (!$node instanceof \DOMElement) {
            return '';
        }
        $localName = $node->localName ?? $node->tagName;
        $name = strtolower($localName);
        $svg = $node->namespaceURI === 'http://www.w3.org/2000/svg';
        if ($svg && $name === 'a') {
            $removed[] = 'anchor';
            $inner = '';
            foreach ($node->childNodes as $child) {
                $inner .= self::node($child, $removed);
            }

            return $inner;
        }
        if ($svg && isset(self::SVG_LEFT_OUT[$name])) {
            $removed[] = self::SVG_LEFT_OUT[$name];

            return '';
        }
        if ($svg && !isset(self::svgTags()[$name]) || in_array($name, self::DROPPED, true)) {
            $removed[] = $name;

            return '';
        }
        $tag = match (true) {
            $svg, in_array($name, self::KEPT, true) => $localName,
            in_array($name, self::AS_TEXT, true) => 'span',
            default => 'div',
        };
        if ($name === 'a') {
            $removed[] = 'anchor';
        }
        $attributes = '';
        foreach ($node->attributes as $attribute) {
            $attributeName = strtolower($attribute->nodeName ?? $attribute->name);
            if (str_starts_with($attributeName, 'on')) {
                $removed[] = $attributeName;
                continue;
            }
            $value = match (true) {
                $attributeName === 'class' => trim(preg_replace('/\s+/', ' ', $attribute->value) ?? ''),
                $attributeName === 'id' => preg_match('/^' . self::ID . '$/', $attribute->value) === 1 ? $attribute->value : null,
                $attributeName === 'aria-hidden' => $attribute->value === 'true' ? 'true' : null,
                $attributeName === 'style' => self::declarations($attribute->value, $removed),
                $svg && ($attributeName === 'href' || $attributeName === 'xlink:href') => self::localReference($attribute->value, $removed),
                $svg && str_starts_with($attributeName, 'marker') => self::reuse($removed),
                $svg && isset(self::svgAttributes()[$attributeName]) => self::svgValue($attribute->value, $removed),
                default => null,
            };
            if ($value !== null && $value !== '') {
                $written = match (true) {
                    $attributeName === 'xlink:href' => 'href',
                    $svg => $attribute->localName,
                    default => $attributeName,
                };
                $attributes .= " {$written}=\"" . htmlspecialchars($value, ENT_QUOTES | ENT_HTML5) . '"';
            }
        }
        if (in_array($tag, ['br', 'hr'], true)) {
            return "<{$tag}{$attributes}>";
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $inner .= self::node($child, $removed);
        }

        return "<{$tag}{$attributes}>{$inner}</{$tag}>";
    }

    // Pre:  $raw are the names the reader recorded
    // Post: returns their report codes (CODES; an event attribute 'event', another at-rule 'at-rule', any other element
    //       'unknown'), each once, in the order met
    private static function codes(array $raw): array
    {
        $codes = [];
        foreach ($raw as $name) {
            $codes[] = match (true) {
                isset(self::CODES[$name]) => self::CODES[$name],
                str_starts_with($name, 'on') => 'event',
                str_starts_with($name, '@') => 'at-rule',
                default => 'unknown',
            };
        }

        return array_values(array_unique($codes));
    }

    // Pre:  none
    // Post: returns Craft's SVG allowlist's elements, lowercase, less what the scene contract leaves out
    private static function svgTags(): array
    {
        return self::$svgTags ??= array_diff_key(array_fill_keys(array_map('strtolower', AllowedTags::getTags()), true), self::SVG_LEFT_OUT, ['#text' => true]);
    }

    // Pre:  none
    // Post: returns Craft's SVG allowlist's attributes, lowercase, and SVG_ADDED_ATTRIBUTES, without a focus stop or a
    //       role (the capsule is decorative unless described), nor a namespaced one but xlink:href, which the walker
    //       writes as href
    private static function svgAttributes(): array
    {
        $names = array_filter(
            array_map('strtolower', AllowedAttributes::getAttributes()),
            static fn (string $name): bool => !in_array($name, ['tabindex', 'role'], true) && preg_match('/^(?:xml|xmlns)|^xlink:(?!href$)/', $name) !== 1,
        );

        return self::$svgAttributes ??= array_fill_keys([...$names, ...self::SVG_ADDED_ATTRIBUTES], true);
    }

    // Pre:  $removed collects the names of what does not pass
    // Post: records 'reuse' (an SVG marker reference, whose markers the scene does not keep) and returns null
    private static function reuse(array &$removed): null
    {
        $removed[] = 'reuse';

        return null;
    }

    // Pre:  $removed collects the names of what does not pass
    // Post: returns an SVG link to an id of the scene's own ('#id'), or null for any other, recorded as 'url()'
    private static function localReference(string $value, array &$removed): ?string
    {
        if (preg_match('/^#' . self::ID . '$/', trim($value)) === 1) {
            return trim($value);
        }
        $removed[] = 'url()';

        return null;
    }

    // Pre:  $removed collects the names of what does not pass
    // Post: returns an SVG drawing attribute's value, or null when it would reach outside the scene: a url() to anything
    //       but an id of its own, recorded as 'url()', or a script
    private static function svgValue(string $value, array &$removed): ?string
    {
        if (preg_match('/javascript:/i', $value) === 1) {
            return null;
        }
        if (preg_match('/url\s*\(/i', preg_replace(self::LOCAL_URL, '', $value) ?? $value) === 1) {
            $removed[] = 'url()';

            return null;
        }

        return $value;
    }

    // Pre:  none
    // Post: returns $css without its comments, and cut where a comment never closes, as a browser reads it
    private static function uncomment(string $css): string
    {
        $css = preg_replace('#/\*.*?\*/#s', '', $css) ?? '';
        $open = strpos($css, '/*');

        return $open === false ? $css : substr($css, 0, $open);
    }

    // Pre:  $removed collects the names of what does not pass
    // Post: returns the rules $css holds, as written back: each a rule ['rule', selectors, declarations] or a block
    //       at-rule ['at', name, prelude, children]; the page's root, html and body as the scene's root; what does not
    //       pass gone
    private static function rules(string $css, array &$removed): array
    {
        $i = 0;

        return self::block($css, $i, 0, $removed);
    }

    // Pre:  $i points into $css at the start of a block's contents: the sheet's at $depth 0, else an at-rule's, after
    //       its '{', $depth at-rules deep
    // Post: returns the rules up to the block's closing '}' (consumed) or the end, $i past them; an at-rule deeper than
    //       MAX_DEPTH is skipped whole, so reading and writing stay linear in the paste
    private static function block(string $css, int &$i, int $depth, array &$removed): array
    {
        $nested = $depth > 0;
        $nodes = [];
        $length = strlen($css);
        while (true) {
            while ($i < $length && ctype_space($css[$i])) {
                $i++;
            }
            if ($i >= $length) {
                return $nodes;
            }
            if ($css[$i] === '}') {
                $i++;
                if ($nested) {
                    return $nodes;
                }
                continue;
            }
            if ($css[$i] === '@') {
                preg_match('/@([A-Za-z-]+)/A', $css, $match, 0, $i);
                $name = strtolower($match[1] ?? '');
                $i += strlen($match[0] ?? '@');
                [$prelude, $end] = self::until($css, $i, ['{', ';']);
                if ($end !== '{') {
                    $removed[] = '@' . $name;
                    continue;
                }
                $prelude = trim(preg_replace('/\s+/', ' ', $prelude) ?? '');
                if ($depth >= self::MAX_DEPTH || self::depth($prelude) > self::MAX_SELECTOR_DEPTH) {
                    self::skip($css, $i);
                    $removed[] = 'nesting';
                    continue;
                }
                // A layer of the scene's may not join the capsule's, whose !important must outrank the scene's.
                $capsuleLayer = $name === 'layer' && preg_match('/(?:^|[\s,.])fl-/i', $prelude) === 1;
                if ($capsuleLayer || preg_match(self::AT_BLOCKS, $name) !== 1 || preg_match('/[{};<\\\\@]|url\s*\(/i', $prelude) === 1) {
                    self::skip($css, $i);
                    $removed[] = '@' . $name;
                    continue;
                }
                $children = self::block($css, $i, $depth + 1, $removed);
                if (preg_match('/prefers-color-scheme\s*:\s*dark/i', $prelude) === 1) {
                    $removed[] = 'dark theme';
                    continue;
                }
                if ($children !== []) {
                    $nodes[] = ['at', $name, $prelude, $children];
                }
                continue;
            }
            // At the top a '}' is part of a selector, which it makes invalid; in a block it closes the block.
            [$selector, $end] = self::until($css, $i, $nested ? ['{', '}'] : ['{']);
            if ($end === '}') {
                return $nodes;
            }
            if ($end !== '{') {
                return $nodes;
            }
            [$body] = self::until($css, $i, ['}']);
            $rule = self::rule($selector, $body, $removed);
            if ($rule !== null) {
                $nodes[] = $rule;
            }
        }
    }

    // Pre:  $text is a selector or an at-rule's condition
    // Post: returns how deep its parentheses and brackets nest, outside strings
    private static function depth(string $text): int
    {
        $depth = 0;
        $deepest = 0;
        $quote = null;
        foreach (str_split($text) as $char) {
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(' || $char === '[') {
                $deepest = max($deepest, ++$depth);
            } elseif (($char === ')' || $char === ']') && $depth > 0) {
                $depth--;
            }
        }

        return $deepest;
    }

    // Pre:  $removed collects the names of what does not pass
    // Post: returns ['rule', selectors, declarations] for a selector list a block cannot leave and that nests at most
    //       MAX_SELECTOR_DEPTH deep, the page's root, html and body as the scene's root, and a theme selector's or one
    //       naming the capsule's host gone; a part's animation (PART) left out; null for none, or when no declaration
    //       passes
    private static function rule(string $selector, string $body, array &$removed): ?array
    {
        $selector = trim(preg_replace('/\s+/', ' ', $selector) ?? '');
        if ($selector === '' || preg_match(self::SELECTOR, $selector) !== 1) {
            return null;
        }
        if (str_contains($selector, 'data-theme')) {
            $removed[] = 'dark theme';

            return null;
        }
        // The host is the capsule's: a scene that styles it could undo its containment and its pause.
        if (preg_match('/:host/i', $selector) === 1) {
            $removed[] = ':host';

            return null;
        }
        if (self::depth($selector) > self::MAX_SELECTOR_DEPTH) {
            $removed[] = 'nesting';

            return null;
        }
        $selector = preg_replace('/(?<![\w.#:-])(?:html|body)(?![\w-])|:root(?![\w-])/i', '.' . self::SCENE_CLASS, $selector) ?? $selector;
        $declarations = self::declarationList($body, $removed);
        if (preg_match(self::PART, $selector) === 1) {
            $still = array_values(array_filter($declarations, static fn (array $d): bool => !str_starts_with($d[0], 'animation')));
            if ($still !== $declarations) {
                $removed[] = 'part motion';
                $declarations = $still;
            }
        }

        return $declarations === [] ? null : ['rule', $selector, $declarations];
    }

    // Pre:  $nodes are rules()'; $html is the scene's HTML as written back; $removed collects the names of what does not pass
    // Post: returns $nodes without what the scene does not use, 'unused CSS' recorded when anything goes: a rule whose
    //       selectors match none of its elements in its root, an at-rule block left empty, a @keyframes that no kept
    //       declaration nor style attribute names in an animation, and a custom property nothing reads
    private static function used(array $nodes, string $html, array &$removed): array
    {
        $html5 = new \Masterminds\HTML5();
        $document = $html5->loadHTML('<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div class="' . self::SCENE_CLASS . '">' . $html . '</div></body></html>');
        $root = $document->getElementsByTagName('body')->item(0)?->firstChild;
        $elements = $root instanceof \DOMElement ? self::collectElements($root) : [];
        $kept = self::matched($nodes, $elements);
        preg_match_all('/animation(?:-name)?:\s*([^;"]+)/i', $html, $inline);
        $names = self::animationNames($kept, $inline[1]);
        $kept = self::read(self::named($kept, $names), $html);
        if ($kept !== $nodes) {
            $removed[] = 'unused CSS';
        }

        return $kept;
    }

    // Pre:  $root is the scene wrapper element
    // Post: returns $root and all descendant DOMElements in document order
    /**
     * @return list<\DOMElement>
     */
    private static function collectElements(\DOMElement $root): array
    {
        $list = [$root];
        foreach ($root->getElementsByTagName('*') as $child) {
            $list[] = $child;
        }

        return $list;
    }

    // Pre:  $nodes are rules()'; $elements are the scene's elements including its root
    // Post: returns the rules whose selector list matches an element of $elements, and the at-rules that keep one; keyframes
    //       blocks as they are, which named() keeps or not
    /**
     * @param list<\DOMElement> $elements
     */
    private static function matched(array $nodes, array $elements): array
    {
        $kept = [];
        foreach ($nodes as $node) {
            if ($node[0] === 'at') {
                if (str_ends_with($node[1], 'keyframes')) {
                    $kept[] = $node;
                    continue;
                }
                $children = self::matched($node[3], $elements);
                if ($children !== []) {
                    $kept[] = ['at', $node[1], $node[2], $children];
                }
                continue;
            }
            if (self::matches($elements, $node[1])) {
                $kept[] = $node;
            }
        }

        return $kept;
    }

    // Pre:  $selectors is a rule's selector list, as rule() writes it; $elements are the scene's elements
    // Post: returns whether one of its selectors' subject, the compound it styles, its parts, states and functional
    //       pseudo-classes taken away, matches an element of $elements; true for one the matcher cannot test, so nothing
    //       is lost to the matcher's limits. Only the subject is tested, in one linear pass without backtracking.
    /**
     * @param list<\DOMElement> $elements
     */
    private static function matches(array $elements, string $selectors): bool
    {
        $i = 0;
        while ($i < strlen($selectors)) {
            [$selector] = self::until($selectors, $i, [',']);
            $static = preg_replace(self::DYNAMIC, '', $selector) ?? $selector;
            do {
                $static = preg_replace('/:[\w-]+\([^()]*\)/', '', $static, -1, $count) ?? '';
            } while ($count > 0);
            $parts = preg_split('/\s*[\s>+~]\s*/', trim($static)) ?: [];
            $subject = trim((string) end($parts));
            if ($subject === '' || $subject === '*') {
                if ($elements !== []) {
                    return true;
                }
                continue;
            }
            $parsed = self::parseCompound($subject);
            if ($parsed === null) {
                return true;
            }
            foreach ($elements as $element) {
                if (self::elementMatches($element, $parsed)) {
                    return true;
                }
            }
        }

        return false;
    }

    // Pre:  $subject is a trimmed compound CSS selector
    // Post: returns {tag, ids, classes, attrs, pseudos} or null when $subject contains unsupported syntax
    private static function parseCompound(string $subject): ?array
    {
        $pos = 0;
        $len = strlen($subject);
        $tag = null;
        $ids = [];
        $classes = [];
        $attrs = [];
        $pseudos = [];

        if ($pos < $len && $subject[$pos] === '*') {
            $tag = '*';
            $pos++;
        } elseif (preg_match('/\G([a-zA-Z][a-zA-Z0-9_-]*)/', $subject, $m, 0, $pos) === 1) {
            $tag = strtolower($m[1]);
            $pos += strlen($m[0]);
        }

        while ($pos < $len) {
            if (preg_match('/\G#([a-zA-Z0-9_-]+)/', $subject, $m, 0, $pos) === 1) {
                $ids[] = $m[1];
                $pos += strlen($m[0]);
            } elseif (preg_match('/\G\.([a-zA-Z0-9_-]+)/', $subject, $m, 0, $pos) === 1) {
                $classes[] = $m[1];
                $pos += strlen($m[0]);
            } elseif (preg_match('/\G:(first-child|last-child|only-child|first-of-type|last-of-type)\b/i', $subject, $m, 0, $pos) === 1) {
                $pseudos[] = strtolower($m[1]);
                $pos += strlen($m[0]);
            } elseif (preg_match('/\G\[\s*([a-zA-Z_:][a-zA-Z0-9_.:-]*)\s*(?:(\^=|\$=|\*=|~=|\|=|=)\s*(?:"([^"]*)"|\'([^\']*)\'|([^\]\s]+))(?:\s+([iIsS]))?)?\s*\]/', $subject, $m, 0, $pos) === 1) {
                $attrs[] = [
                    'name' => strtolower($m[1]),
                    'op' => $m[2] ?? '',
                    'value' => ($m[3] ?? '') !== '' ? $m[3] : (($m[4] ?? '') !== '' ? $m[4] : ($m[5] ?? '')),
                    'ci' => isset($m[6]) && strtolower($m[6]) === 'i',
                ];
                $pos += strlen($m[0]);
            } else {
                return null;
            }
        }

        return ['tag' => $tag, 'ids' => $ids, 'classes' => $classes, 'attrs' => $attrs, 'pseudos' => $pseudos];
    }

    // Pre:  $parsed is parseCompound()'s non-null result
    // Post: returns whether $element satisfies tag, ids, classes, attribute matchers and structural pseudos
    private static function elementMatches(\DOMElement $element, array $parsed): bool
    {
        if ($parsed['tag'] !== null && $parsed['tag'] !== '*' && strtolower($element->localName ?? $element->tagName) !== $parsed['tag']) {
            return false;
        }
        foreach ($parsed['ids'] as $id) {
            if ($element->getAttribute('id') !== $id) {
                return false;
            }
        }
        if ($parsed['classes'] !== []) {
            $have = preg_split('/\s+/', trim($element->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($parsed['classes'] as $class) {
                if (!in_array($class, $have, true)) {
                    return false;
                }
            }
        }
        foreach ($parsed['attrs'] as $attr) {
            if (!$element->hasAttribute($attr['name'])) {
                return false;
            }
            if ($attr['op'] === '') {
                continue;
            }
            $actual = $element->getAttribute($attr['name']);
            $expected = $attr['value'];
            if ($attr['ci']) {
                $actual = strtolower($actual);
                $expected = strtolower($expected);
            }
            $ok = match ($attr['op']) {
                '=' => $actual === $expected,
                '~=' => in_array($expected, preg_split('/\s+/', trim($actual), -1, PREG_SPLIT_NO_EMPTY) ?: [], true),
                '|=' => $actual === $expected || str_starts_with($actual, $expected . '-'),
                '^=' => $expected !== '' && str_starts_with($actual, $expected),
                '$=' => $expected !== '' && str_ends_with($actual, $expected),
                '*=' => $expected !== '' && str_contains($actual, $expected),
                default => false,
            };
            if (!$ok) {
                return false;
            }
        }
        foreach ($parsed['pseudos'] as $pseudo) {
            if (!self::matchesPseudo($element, $pseudo)) {
                return false;
            }
        }

        return true;
    }

    // Pre:  $pseudo is one of first-child, last-child, only-child, first-of-type, last-of-type
    // Post: returns whether $element satisfies that structural pseudo-class among its element siblings
    private static function matchesPseudo(\DOMElement $element, string $pseudo): bool
    {
        $tag = strtolower($element->localName ?? $element->tagName);
        $hasPrev = false;
        $hasNext = false;
        $hasPrevType = false;
        $hasNextType = false;
        for ($s = $element->previousSibling; $s !== null; $s = $s->previousSibling) {
            if ($s instanceof \DOMElement) {
                $hasPrev = true;
                if (strtolower($s->localName ?? $s->tagName) === $tag) {
                    $hasPrevType = true;
                    break;
                }
            }
        }
        for ($s = $element->nextSibling; $s !== null; $s = $s->nextSibling) {
            if ($s instanceof \DOMElement) {
                $hasNext = true;
                if (strtolower($s->localName ?? $s->tagName) === $tag) {
                    $hasNextType = true;
                    break;
                }
            }
        }

        return match ($pseudo) {
            'first-child' => !$hasPrev,
            'last-child' => !$hasNext,
            'only-child' => !$hasPrev && !$hasNext,
            'first-of-type' => !$hasPrevType,
            'last-of-type' => !$hasNextType,
            default => false,
        };
    }

    // Pre:  $nodes are matched()'s; $inline the values of the scene's style attributes' animation declarations
    // Post: returns the identifiers the animation and animation-name declarations of the kept rules and $inline name
    private static function animationNames(array $nodes, array $inline): array
    {
        $values = $inline;
        $walk = static function (array $nodes) use (&$walk, &$values): void {
            foreach ($nodes as $node) {
                if ($node[0] === 'at') {
                    if (!str_ends_with($node[1], 'keyframes')) {
                        $walk($node[3]);
                    }
                    continue;
                }
                foreach ($node[2] as [$name, $value]) {
                    if ($name === 'animation' || $name === 'animation-name') {
                        $values[] = $value;
                    }
                }
            }
        };
        $walk($nodes);
        preg_match_all('/-?[A-Za-z_][\w-]*/', implode(' ', $values), $words);

        return array_flip($words[0]);
    }

    // Pre:  $nodes are named()'s; $html the scene's HTML as written back
    // Post: returns $nodes without the custom properties that no kept declaration, keyframe or style attribute reads,
    //       directly or through another custom property that is read, and without a rule or block that leaves empty
    private static function read(array $nodes, string $html): array
    {
        $declared = [];
        $reads = [];
        $walk = static function (array $nodes) use (&$walk, &$declared, &$reads): void {
            foreach ($nodes as $node) {
                if ($node[0] === 'at') {
                    $walk($node[3]);
                    continue;
                }
                foreach ($node[2] as [$name, $value]) {
                    if (str_starts_with($name, '--')) {
                        $declared[$name][] = $value;
                    } else {
                        $reads[] = $value;
                    }
                }
            }
        };
        $walk($nodes);
        $vars = static fn (string $value): array => preg_match_all('/var\(\s*(--[\w-]+)/', $value, $m) > 0 ? $m[1] : [];
        $used = [];
        $queue = array_merge($vars($html), ...array_map($vars, $reads));
        while ($queue !== []) {
            $name = array_pop($queue);
            if (isset($used[$name])) {
                continue;
            }
            $used[$name] = true;
            foreach ($declared[$name] ?? [] as $value) {
                array_push($queue, ...$vars($value));
            }
        }
        $prune = static function (array $nodes) use (&$prune, $used): array {
            $kept = [];
            foreach ($nodes as $node) {
                if ($node[0] === 'at') {
                    $children = $prune($node[3]);
                    if ($children !== []) {
                        $kept[] = ['at', $node[1], $node[2], $children];
                    }
                    continue;
                }
                $declarations = array_values(array_filter($node[2], static fn (array $d): bool => !str_starts_with($d[0], '--') || isset($used[$d[0]])));
                if ($declarations !== []) {
                    $kept[] = ['rule', $node[1], $declarations];
                }
            }

            return $kept;
        };

        return $prune($nodes);
    }

    // Pre:  $nodes are matched()'s; $names animationNames()'
    // Post: returns $nodes with each keyframes block $names does not hold gone, and an at-rule it leaves empty
    private static function named(array $nodes, array $names): array
    {
        $kept = [];
        foreach ($nodes as $node) {
            if ($node[0] === 'at' && str_ends_with($node[1], 'keyframes')) {
                if (isset($names[$node[2]])) {
                    $kept[] = $node;
                }
                continue;
            }
            if ($node[0] === 'at') {
                $children = self::named($node[3], $names);
                if ($children !== []) {
                    $kept[] = ['at', $node[1], $node[2], $children];
                }
                continue;
            }
            $kept[] = $node;
        }

        return $kept;
    }

    // Pre:  $removed collects the names of what does not pass
    // Post: returns a style attribute's declarations that pass, written 'name: value; …', none !important: a style
    //       attribute's !important comes before any cascade layer, so the capsule's could not outrank it
    private static function declarations(string $style, array &$removed): string
    {
        return implode('; ', array_map(static fn (array $d): string => "{$d[0]}: {$d[1]}", self::declarationList($style, $removed, false)));
    }

    // Pre:  $removed collects the names of what does not pass; $important says whether a declaration keeps its
    //       !important (a rule's, which the capsule's layer outranks) or loses it (a style attribute's, recorded)
    // Post: returns [[name, value]] of $body's declarations that pass: a known property form, and a value with no url(),
    //       src(), image(), image-set(), element(), expression(), comment, script, escape or markup; behavior and
    //       -moz-binding never pass
    private static function declarationList(string $body, array &$removed, bool $important = true): array
    {
        $declarations = [];
        $i = 0;
        while ($i < strlen($body)) {
            [$declaration] = self::until($body, $i, [';']);
            $colon = strpos($declaration, ':');
            if ($colon === false) {
                continue;
            }
            $name = trim(substr($declaration, 0, $colon));
            $value = trim(preg_replace('/\s+/', ' ', substr($declaration, $colon + 1)) ?? '');
            $plain = preg_replace('/\s*!\s*important$/i', '', $value) ?? $value;
            $marked = $plain !== $value;
            if ($marked && !$important) {
                $removed[] = '!important';
            }
            $value = $plain;
            $name = str_starts_with($name, '--') ? $name : strtolower($name);
            if (preg_match(self::PROPERTY, $name) !== 1 || $value === '') {
                continue;
            }
            if (in_array($name, ['marker', 'marker-start', 'marker-mid', 'marker-end'], true)) {
                $removed[] = 'reuse';
                continue;
            }
            if (in_array($name, ['behavior', '-moz-binding'], true)) {
                $removed[] = $name;
                continue;
            }
            if (preg_match('/url\s*\(|src\s*\(|image(?:-set)?\s*\(|element\s*\(/i', preg_replace(self::LOCAL_URL, '', $value) ?? $value) === 1) {
                $removed[] = 'url()';
                continue;
            }
            if (preg_match('/expression\s*\(/i', $value) === 1) {
                $removed[] = 'expression()';
                continue;
            }
            if (preg_match('/[{}<\\\\@!]|javascript:|\/\*|\*\//i', $value) === 1) {
                continue;
            }
            $declarations[] = [$name, $marked && $important ? "{$value} !important" : $value];
        }

        return $declarations;
    }

    // Pre:  $i points into $css just after a block's '{'
    // Post: $i is past the block's closing '}', the blocks it holds skipped with it, or at the end
    private static function skip(string $css, int &$i): void
    {
        $depth = 1;
        while ($depth > 0) {
            [, $end] = self::until($css, $i, ['{', '}']);
            if ($end === '') {
                return;
            }
            $depth += $end === '{' ? 1 : -1;
        }
    }

    // Pre:  $i points into $css
    // Post: returns [the text up to the first of $stops outside strings, brackets and parentheses, the stop met or ''
    //       at the end], $i past the stop
    private static function until(string $css, int &$i, array $stops): array
    {
        $start = $i;
        $depth = 0;
        $quote = null;
        $length = strlen($css);
        for (; $i < $length; $i++) {
            $char = $css[$i];
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(' || $char === '[') {
                $depth++;
            } elseif (($char === ')' || $char === ']') && $depth > 0) {
                $depth--;
            } elseif ($depth === 0 && in_array($char, $stops, true)) {
                $i++;

                return [substr($css, $start, $i - 1 - $start), $char];
            }
        }

        return [substr($css, $start), ''];
    }

    // Pre:  $node is one of rules()'
    // Post: returns it as CSS, compact, since a scene is written whole into each page that shows it: a rule on one line,
    //       a block at-rule's rules each on a line of their own between its opening and closing lines, no indentation
    private static function write(array $node): string
    {
        if ($node[0] === 'rule') {
            return "{$node[1]} { " . implode(' ', array_map(static fn (array $d): string => "{$d[0]}: {$d[1]};", $node[2])) . ' }';
        }

        return "@{$node[1]} {$node[2]} {\n" . implode("\n", array_map(static fn (array $child): string => self::write($child), $node[3])) . "\n}";
    }

    // Pre:  $nodes are rules()'
    // Post: returns [{var, value}] of the colour variables the top-level rules of the scene's root declare, each its first
    //       value, in order
    private static function colors(array $nodes): array
    {
        $colors = [];
        foreach ($nodes as $node) {
            if ($node[0] !== 'rule' || $node[1] !== '.' . self::SCENE_CLASS) {
                continue;
            }
            foreach ($node[2] as [$name, $value]) {
                $value = preg_replace('/\s*!important$/', '', $value) ?? $value;
                if (str_starts_with($name, '--') && !isset($colors[$name]) && preg_match(self::COLOR, $value) === 1) {
                    $colors[$name] = ['var' => $name, 'value' => $value];
                }
            }
        }

        return array_values($colors);
    }
}
