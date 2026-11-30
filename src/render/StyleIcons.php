<?php

namespace celo4ever\fieldslibrary\render;

// The drawings of a button or link style's icon element (P13: the 'icon' option of button-style and link-style,
// which names the drawing of their «Icon» node). They ship with the plugin, in src/components/_fragments/icons/, so
// a style icon never depends on the site's files; each draws with currentColor at 1em. The icon option also takes
// a drawing of its own (its manifest's 'custom' => 'svg'): an SVG kept in the preset, as the Figma importer reads a
// button's icon (C15), sanitized to shapes in currentColor at its own size (custom()). Pure: it reads those files.
/** @internal */
final class StyleIcons
{
    // The option values that name an icon (unknown values draw nothing).
    public const NAMES = ['arrow-right', 'arrow-up-right', 'chevron-right'];

    // What a custom icon may hold: shapes and their grouping, nothing that runs, links or loads.
    private const ELEMENTS = ['svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'clipPath'];

    private const ATTRIBUTES = [
        'viewBox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit',
        'stroke-dasharray', 'stroke-dashoffset', 'fill-rule', 'clip-rule', 'clip-path', 'opacity', 'fill-opacity', 'stroke-opacity',
        'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'points', 'transform', 'id',
    ];

    // An attribute value: numbers, words, colours and a reference to an id of the drawing, never a URL.
    private const VALUE = '/^(?:url\(#[A-Za-z][\w-]*\)|[#\w\s.,%:()\-]*)$/D';

    /** @var array<string, string> name => markup */
    private static array $markup = [];

    // Pre:  none
    // Post: returns the inline SVG of icon $name, or of the custom icon $name is (custom()); '' when it is neither
    public static function markup(mixed $name): string
    {
        if (is_string($name) && str_starts_with($name, '<svg')) {
            return self::custom($name) ?? '';
        }
        if (!is_string($name) || !in_array($name, self::NAMES, true)) {
            return '';
        }

        return self::$markup[$name] ??= trim((string) file_get_contents(dirname(__DIR__) . '/components/_fragments/icons/' . $name . '.svg'));
    }

    // Pre:  $svg is an SVG document, or anything
    // Post: returns it as a custom icon's canonical markup: the root an <svg> with a viewBox, its own width and
    //       height in px (else the viewBox's), aria-hidden and not focusable; only ELEMENTS and ATTRIBUTES kept,
    //       each value matching VALUE; one line. Null when it is no such SVG, or holds anything else (a script, an
    //       image, a link, an event handler, a style, a foreign element): a stored preset's icon is always clean
    public static function custom(mixed $svg): ?string
    {
        if (!is_string($svg) || !str_starts_with(ltrim($svg), '<svg') || strlen($svg) > 20000) {
            return null;
        }
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $document->documentElement : null;
        if (!$root instanceof \DOMElement || $root->localName !== 'svg' || !preg_match('/^\s*[\d.]+[\s,]+[\d.]+[\s,]+([\d.]+)[\s,]+([\d.]+)\s*$/', $root->getAttribute('viewBox'), $box)) {
            return null;
        }
        $width = preg_match('/^[\d.]+$/', $root->getAttribute('width')) === 1 ? $root->getAttribute('width') : $box[1];
        $height = preg_match('/^[\d.]+$/', $root->getAttribute('height')) === 1 ? $root->getAttribute('height') : $box[2];
        $inner = '';
        foreach ($root->childNodes as $child) {
            $markup = self::element($child);
            if ($markup === null) {
                return null;
            }
            $inner .= $markup;
        }
        $attributes = ['xmlns' => 'http://www.w3.org/2000/svg', 'width' => $width, 'height' => $height, 'viewBox' => preg_replace('/\s+/', ' ', trim($root->getAttribute('viewBox')))];
        foreach (['fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin'] as $name) {
            if ($root->hasAttribute($name)) {
                if (preg_match(self::VALUE, $root->getAttribute($name)) !== 1) {
                    return null;
                }
                $attributes[$name] = $root->getAttribute($name);
            }
        }

        return '<svg' . self::attributes($attributes) . ' aria-hidden="true" focusable="false">' . $inner . '</svg>';
    }

    // Pre:  $node is a node of a custom icon's drawing
    // Post: returns its canonical markup ('' for whitespace or a comment), or null when it is no allowed element
    //       with allowed attributes and values
    private static function element(\DOMNode $node): ?string
    {
        if ($node instanceof \DOMText || $node instanceof \DOMComment) {
            return trim($node->textContent) === '' || $node instanceof \DOMComment ? '' : null;
        }
        if (!$node instanceof \DOMElement || !in_array($node->localName, self::ELEMENTS, true) || $node->localName === 'svg') {
            return null;
        }
        $attributes = [];
        foreach ($node->attributes as $attribute) {
            if (!in_array($attribute->name, self::ATTRIBUTES, true) || preg_match(self::VALUE, $attribute->value) !== 1) {
                return null;
            }
            $attributes[$attribute->name] = $attribute->value;
        }
        $inner = '';
        foreach ($node->childNodes as $child) {
            $markup = self::element($child);
            if ($markup === null) {
                return null;
            }
            $inner .= $markup;
        }

        return "<{$node->localName}" . self::attributes($attributes) . ($inner === '' ? '/>' : ">{$inner}</{$node->localName}>");
    }

    // Pre:  $attributes maps attribute names to values
    // Post: returns them as markup, each value escaped, in their order
    private static function attributes(array $attributes): string
    {
        return implode('', array_map(static fn (string $name, string $value): string => ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES | ENT_XML1) . '"', array_keys($attributes), $attributes));
    }
}
